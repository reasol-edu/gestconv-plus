<?php

declare(strict_types=1);

namespace App\Tests\Integration\Controller\Admin;

use App\Entity\AcademicYear;
use App\Entity\EducationalCentre;
use App\Entity\GuardCoverage;
use App\Entity\GuardCoverageKind;
use App\Entity\GuardPost;
use App\Entity\PersonName;
use App\Entity\SanctionMeasure;
use App\Entity\SanctionMeasureCategory;
use App\Entity\Teacher;
use App\Entity\TimeSlot;
use App\Tests\Integration\ControllerTestCase;
use Symfony\Component\HttpFoundation\File\UploadedFile;

class GuardPostControllerTest extends ControllerTestCase
{
    public function testIndexIsAccessibleToCentreAdminAndDeniedToTeacher(): void
    {
        [$cadmin, $centre] = $this->makeScenario();
        $this->loginAs($cadmin);
        $this->client->request('GET', $this->base($centre));
        self::assertResponseIsSuccessful();

        $teacher = (new Teacher(new PersonName('Test', 'Teacher')))->setUsername('plain.' . uniqid('', false));
        $this->persist($teacher);
        $this->loginAs($teacher);
        $this->client->request('GET', $this->base($centre));
        self::assertResponseStatusCodeSame(403);
    }

    public function testCentreHubLinksToThePosts(): void
    {
        [$cadmin, $centre] = $this->makeScenario();
        $this->loginAs($cadmin);

        $crawler = $this->client->request('GET', '/centro/' . $centre->getId()->toRfc4122());

        self::assertSame(1, $crawler->filter('a[href$="/puestos-guardia"]')->count());
    }

    public function testCreateAddsPostAtTheEndWithPeopleNeeded(): void
    {
        [$cadmin, $centre] = $this->makeScenarioWithPost();
        $this->loginAs($cadmin);

        $crawler = $this->client->request('GET', $this->base($centre));
        $token   = $crawler->filter('form[action$="puestos-guardia/nuevo"] [name="_token"]')->first()->attr('value');

        $this->client->request('POST', $this->base($centre) . '/nuevo', ['_token' => $token, 'name' => 'Patio', 'people_needed' => '3']);

        self::assertResponseRedirects($this->base($centre));
        $this->em->clear();
        $posts = $this->em->getRepository(GuardPost::class)->findBy(['educationalCentre' => $centre->getId()], ['position' => 'ASC']);
        self::assertSame(['Biblioteca', 'Patio'], array_map(static fn (GuardPost $p): string => $p->getName(), $posts));
        self::assertSame(3, $posts[1]->getPeopleNeeded());
        self::assertSame(1, $posts[0]->getPeopleNeeded());
    }

    public function testCreateCanMarkThePostAsAReferralDestination(): void
    {
        [$cadmin, $centre] = $this->makeScenario();
        $this->loginAs($cadmin);
        $crawler = $this->client->request('GET', $this->base($centre));
        $token   = $crawler->filter('form[action$="puestos-guardia/nuevo"] [name="_token"]')->first()->attr('value');

        $this->client->request('POST', $this->base($centre) . '/nuevo', ['_token' => $token, 'name' => 'Aula de reflexión', 'accepts_referrals' => '1']);
        $this->client->request('POST', $this->base($centre) . '/nuevo', ['_token' => $token, 'name' => 'Patio']);

        $this->em->clear();
        $posts = $this->em->getRepository(GuardPost::class)->findBy(['educationalCentre' => $centre->getId()], ['position' => 'ASC']);
        self::assertSame([true, false], array_map(static fn (GuardPost $p): bool => $p->acceptsReferrals(), $posts));
    }

    public function testEditTogglesTheReferralFlagAndTheListShowsIt(): void
    {
        [$cadmin, $centre, $post] = $this->makeScenarioWithPost();
        $this->loginAs($cadmin);
        $url     = $this->base($centre) . '/' . $post->getId()->toRfc4122() . '/editar';
        $crawler = $this->client->request('GET', $url);
        self::assertSame(2, $crawler->filter('input[name="accepts_referrals"]')->count(), 'dos tarjetas de opción');
        $token = $crawler->filter('[name="_token"]')->first()->attr('value');

        $this->client->request('POST', $url, ['_token' => $token, 'name' => 'Biblioteca', 'people_needed' => '1', 'active' => '1', 'accepts_referrals' => '1']);

        $this->em->clear();
        self::assertTrue($this->em->find(GuardPost::class, $post->getId())?->acceptsReferrals());
        $this->client->request('GET', $this->base($centre));
        self::assertStringContainsString('Destino de expulsión', (string) $this->client->getResponse()->getContent());
    }

    public function testEditWithoutTheReferralFieldKeepsTheFlag(): void
    {
        [$cadmin, $centre, $post] = $this->makeScenarioWithPost();
        $post->setAcceptsReferrals(true);
        $this->persist($post);
        $this->loginAs($cadmin);
        $url   = $this->base($centre) . '/' . $post->getId()->toRfc4122() . '/editar';
        $token = $this->client->request('GET', $url)->filter('[name="_token"]')->first()->attr('value');

        $this->client->request('POST', $url, ['_token' => $token, 'name' => 'Biblioteca', 'active' => '1']);

        $this->em->clear();
        self::assertTrue($this->em->find(GuardPost::class, $post->getId())?->acceptsReferrals());
    }

    public function testAPostCannotStopBeingADestinationWhileAMeasureUsesIt(): void
    {
        [$cadmin, $centre, $post] = $this->makeScenarioWithPost();
        $post->setAcceptsReferrals(true);
        $category = (new SanctionMeasureCategory())->setEducationalCentre($centre)->setName('Sanciones')->setPosition(0);
        $this->persist($post, $category);
        $this->persist((new SanctionMeasure())->setEducationalCentre($centre)->setCategory($category)->setName('Atención en el aula')->setHasDateRange(true)->setReferralPost($post));
        $this->loginAs($cadmin);
        $url   = $this->base($centre) . '/' . $post->getId()->toRfc4122() . '/editar';
        $token = $this->client->request('GET', $url)->filter('[name="_token"]')->first()->attr('value');

        $this->client->request('POST', $url, ['_token' => $token, 'name' => 'Biblioteca', 'active' => '1', 'accepts_referrals' => '0']);
        $crawler = $this->client->followRedirect();

        self::assertStringContainsString('hay medidas de sanción que apuntan a él', $crawler->text());
        $this->em->clear();
        self::assertTrue($this->em->find(GuardPost::class, $post->getId())?->acceptsReferrals());
    }

    public function testDeleteIsBlockedWhenAMeasureUsesThePostAsDestination(): void
    {
        [$cadmin, $centre, $post] = $this->makeScenarioWithPost();
        $post->setAcceptsReferrals(true);
        $category = (new SanctionMeasureCategory())->setEducationalCentre($centre)->setName('Sanciones')->setPosition(0);
        $this->persist($post, $category);
        $this->persist((new SanctionMeasure())->setEducationalCentre($centre)->setCategory($category)->setName('Atención en el aula')->setHasDateRange(true)->setReferralPost($post));
        $this->loginAs($cadmin);

        $id      = $post->getId()->toRfc4122();
        $crawler = $this->client->request('GET', $this->base($centre));
        $token   = $crawler->filter('form[action$="' . $id . '/eliminar"] [name="_token"]')->first()->attr('value');
        $this->client->request('POST', $this->base($centre) . '/' . $id . '/eliminar', ['_token' => $token]);

        $this->em->clear();
        self::assertNotNull($this->em->find(GuardPost::class, $post->getId()));
    }

    public function testImportWithoutTheReferralKeyKeepsTheFlagAndWithItSetsIt(): void
    {
        [$cadmin, $centre, $post] = $this->makeScenarioWithPost();
        $post->setAcceptsReferrals(true);
        $this->persist($post);
        $this->loginAs($cadmin);

        $this->importPosts($centre, ['posts' => [['name' => 'Biblioteca']]]);
        $this->em->clear();
        self::assertTrue($this->em->find(GuardPost::class, $post->getId())?->acceptsReferrals(), 'un fichero antiguo no toca la marca');

        $this->importPosts($centre, ['posts' => [['name' => 'Biblioteca', 'accepts_referrals' => false]]]);
        $this->em->clear();
        self::assertFalse($this->em->find(GuardPost::class, $post->getId())?->acceptsReferrals());

        $this->client->request('GET', $this->base($centre) . '/export');
        self::assertStringContainsString('"accepts_referrals": false', (string) $this->client->getResponse()->getContent());
    }

    public function testCreateWithInvalidCsrfIsDenied(): void
    {
        [$cadmin, $centre] = $this->makeScenario();
        $this->loginAs($cadmin);

        $this->client->request('POST', $this->base($centre) . '/nuevo', ['_token' => 'bad', 'name' => 'X']);

        self::assertResponseStatusCodeSame(403);
    }

    public function testEditChangesNamePeopleAndActive(): void
    {
        [$cadmin, $centre, $post] = $this->makeScenarioWithPost();
        $this->loginAs($cadmin);

        $url     = $this->base($centre) . '/' . $post->getId()->toRfc4122() . '/editar';
        $crawler = $this->client->request('GET', $url);
        $token   = $crawler->filter('[name="_token"]')->first()->attr('value');

        $this->client->request('POST', $url, ['_token' => $token, 'name' => 'Aula de convivencia', 'people_needed' => '0', 'active' => '0']);

        self::assertResponseRedirects($this->base($centre));
        $this->em->clear();
        $reloaded = $this->em->find(GuardPost::class, $post->getId());
        self::assertSame('Aula de convivencia', $reloaded?->getName());
        self::assertSame(0, $reloaded->getPeopleNeeded());
        self::assertFalse($reloaded->isActive());
    }

    public function testPeopleNeededIsClamped(): void
    {
        $post = (new GuardPost())->setPeopleNeeded(500);
        self::assertSame(GuardPost::MAX_PEOPLE, $post->getPeopleNeeded());
        self::assertSame(0, $post->setPeopleNeeded(-3)->getPeopleNeeded());
    }

    public function testDeleteRemovesPost(): void
    {
        [$cadmin, $centre, $post] = $this->makeScenarioWithPost();
        $this->loginAs($cadmin);

        $id      = $post->getId()->toRfc4122();
        $crawler = $this->client->request('GET', $this->base($centre));
        $token   = $crawler->filter('form[action$="' . $id . '/eliminar"] [name="_token"]')->first()->attr('value');

        $this->client->request('POST', $this->base($centre) . '/' . $id . '/eliminar', ['_token' => $token]);

        self::assertResponseRedirects($this->base($centre));
        $this->em->clear();
        self::assertNull($this->em->find(GuardPost::class, $post->getId()));
    }

    public function testDeleteIsBlockedWhenThePostHasRegisteredGuards(): void
    {
        [$cadmin, $centre, $post] = $this->makeScenarioWithPost();
        $year = $centre->getActiveAcademicYear();
        self::assertNotNull($year);
        $slot = (new TimeSlot())->setName('3ª')->setDayOfWeek(0)->setStartTime(new \DateTimeImmutable('10:15'))->setEndTime(new \DateTimeImmutable('11:10'))->setAcademicYear($year);
        $this->persist($slot);
        $this->persist((new GuardCoverage($slot, new \DateTimeImmutable('2026-12-14'), GuardCoverageKind::Post))->setGuardPost($post));
        $this->loginAs($cadmin);

        $id      = $post->getId()->toRfc4122();
        $crawler = $this->client->request('GET', $this->base($centre));
        $token   = $crawler->filter('form[action$="' . $id . '/eliminar"] [name="_token"]')->first()->attr('value');
        $this->client->request('POST', $this->base($centre) . '/' . $id . '/eliminar', ['_token' => $token]);

        $this->em->clear();
        self::assertNotNull($this->em->find(GuardPost::class, $post->getId()));
    }

    public function testImportReplaceKeepsThePostsInUse(): void
    {
        [$cadmin, $centre, $post] = $this->makeScenarioWithPost();
        $year = $centre->getActiveAcademicYear();
        self::assertNotNull($year);
        $slot = (new TimeSlot())->setName('3ª')->setDayOfWeek(0)->setStartTime(new \DateTimeImmutable('10:15'))->setEndTime(new \DateTimeImmutable('11:10'))->setAcademicYear($year);
        $unused = (new GuardPost())->setEducationalCentre($centre)->setName('Patio')->setPosition(1);
        $this->persist($slot, $unused);
        $this->persist((new GuardCoverage($slot, new \DateTimeImmutable('2026-12-14'), GuardCoverageKind::Post))->setGuardPost($post));
        $this->loginAs($cadmin);

        $path = tempnam(sys_get_temp_dir(), 'post');
        file_put_contents((string) $path, json_encode(['posts' => [['name' => 'Aula de convivencia']]], JSON_THROW_ON_ERROR));
        $crawler = $this->client->request('GET', $this->base($centre) . '/import');
        $token   = $crawler->filter('[name="_token"]')->first()->attr('value');
        $this->client->request('POST', $this->base($centre) . '/import', ['_token' => $token, 'replace_existing' => '1'], [
            'json' => new UploadedFile((string) $path, 'puestos.json', 'application/json', null, true),
        ]);

        $this->em->clear();
        $names = array_map(
            static fn (GuardPost $p): string => $p->getName(),
            $this->em->getRepository(GuardPost::class)->findBy(['educationalCentre' => $centre->getId()], ['position' => 'ASC']),
        );
        self::assertContains('Biblioteca', $names);           // en uso: se conserva
        self::assertNotContains('Patio', $names);             // sin uso: se sustituye
        self::assertContains('Aula de convivencia', $names);
        @unlink((string) $path);
    }

    public function testToggleActiveAndMove(): void
    {
        [$cadmin, $centre, $first] = $this->makeScenarioWithPost();
        $second = (new GuardPost())->setEducationalCentre($centre)->setName('Patio')->setPosition(1);
        $this->persist($second);
        $this->loginAs($cadmin);

        $crawler = $this->client->request('GET', $this->base($centre));
        $id2     = $second->getId()->toRfc4122();
        $up      = $crawler->filter('form[action$="' . $id2 . '/subir"] [name="_token"]')->first()->attr('value');
        $this->client->request('POST', $this->base($centre) . '/' . $id2 . '/subir', ['_token' => $up]);

        $this->em->clear();
        self::assertSame(0, $this->em->find(GuardPost::class, $second->getId())?->getPosition());
        self::assertSame(1, $this->em->find(GuardPost::class, $first->getId())?->getPosition());

        $crawler = $this->client->request('GET', $this->base($centre));
        $toggle  = $crawler->filter('form[action$="' . $id2 . '/activar"] [name="_token"]')->first()->attr('value');
        $this->client->request('POST', $this->base($centre) . '/' . $id2 . '/activar', ['_token' => $toggle]);

        $this->em->clear();
        self::assertFalse($this->em->find(GuardPost::class, $second->getId())?->isActive());
    }

    public function testExportAndImportRoundTripKeepsPeopleNeeded(): void
    {
        [$cadmin, $centre] = $this->makeScenarioWithPost();
        $this->loginAs($cadmin);

        $this->client->request('GET', $this->base($centre) . '/export');
        self::assertResponseIsSuccessful();
        $json = (string) $this->client->getResponse()->getContent();
        self::assertStringContainsString('Biblioteca', $json);
        self::assertStringContainsString('people_needed', $json);

        $payload = json_encode(['posts' => [['name' => 'Biblioteca', 'people_needed' => 2], ['name' => 'Patio', 'people_needed' => 4, 'active' => true]]], JSON_THROW_ON_ERROR);
        $path    = tempnam(sys_get_temp_dir(), 'post');
        file_put_contents((string) $path, $payload);

        $crawler = $this->client->request('GET', $this->base($centre) . '/import');
        $token   = $crawler->filter('[name="_token"]')->first()->attr('value');
        $this->client->request('POST', $this->base($centre) . '/import', ['_token' => $token], [
            'json' => new UploadedFile((string) $path, 'puestos.json', 'application/json', null, true),
        ]);

        self::assertResponseRedirects($this->base($centre));
        $this->em->clear();
        $posts = $this->em->getRepository(GuardPost::class)->findBy(['educationalCentre' => $centre->getId()], ['position' => 'ASC']);
        self::assertSame(['Biblioteca', 'Patio'], array_map(static fn (GuardPost $p): string => $p->getName(), $posts));
        self::assertSame([2, 4], array_map(static fn (GuardPost $p): int => $p->getPeopleNeeded(), $posts));
        @unlink((string) $path);
    }

    // ── helpers ──────────────────────────────────────────────────────────────

    /** @param array<string, mixed> $data */
    private function importPosts(EducationalCentre $centre, array $data): void
    {
        $path = tempnam(sys_get_temp_dir(), 'post');
        file_put_contents((string) $path, json_encode($data, JSON_THROW_ON_ERROR));
        $crawler = $this->client->request('GET', $this->base($centre) . '/import');
        $token   = $crawler->filter('[name="_token"]')->first()->attr('value');
        $this->client->request('POST', $this->base($centre) . '/import', ['_token' => $token], [
            'json' => new UploadedFile((string) $path, 'puestos.json', 'application/json', null, true),
        ]);
        @unlink((string) $path);
    }

    private function base(EducationalCentre $centre): string
    {
        return '/centro/' . $centre->getId()->toRfc4122() . '/puestos-guardia';
    }

    /** @return array{0: Teacher, 1: EducationalCentre} */
    private function makeScenario(): array
    {
        $cadmin = (new Teacher(new PersonName('Admin', 'Centre')))->setUsername('cadmin.' . uniqid('', false))->setAdmin(true);
        $centre = (new EducationalCentre())->setCode('41' . substr(uniqid('', false), 0, 6))->setName('IES Test')->setCity('Sevilla');
        $year   = (new AcademicYear())->setName('2025-2026')->setEducationalCentre($centre);
        $centre->setActiveAcademicYear($year);
        $centre->addAdmin($cadmin);
        $this->persist($cadmin, $centre, $year);

        return [$cadmin, $centre];
    }

    /** @return array{0: Teacher, 1: EducationalCentre, 2: GuardPost} */
    private function makeScenarioWithPost(): array
    {
        [$cadmin, $centre] = $this->makeScenario();
        $post              = (new GuardPost())->setEducationalCentre($centre)->setName('Biblioteca')->setPosition(0);
        $this->persist($post);

        return [$cadmin, $centre, $post];
    }
}
