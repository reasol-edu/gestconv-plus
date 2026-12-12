<?php

declare(strict_types=1);

namespace App\Tests\Integration\Controller\Admin;

use App\Entity\AcademicYear;
use App\Entity\EducationalCentre;
use App\Entity\GuardPost;
use App\Entity\PersonName;
use App\Entity\SanctionMeasure;
use App\Entity\SanctionMeasureCategory;
use App\Entity\Teacher;
use App\Tests\Integration\ControllerTestCase;
use Symfony\Component\HttpFoundation\File\UploadedFile;

class SanctionMeasureControllerTest extends ControllerTestCase
{
    // ── export ────────────────────────────────────────────────────────────────

    public function testExportReturnsJsonWithMeasures(): void
    {
        [$cadmin, $centre, , $measure] = $this->makeScenarioWithMeasure();
        $this->loginAs($cadmin);

        $this->client->request('GET', '/centro/' . $centre->getId()->toRfc4122() . '/sanciones/medidas/export');

        self::assertResponseIsSuccessful();
        $data = json_decode((string) $this->client->getResponse()->getContent(), true);
        self::assertSame($centre->getName(), $data['centre']);
        self::assertSame($measure->getName(), $data['categories'][0]['measures'][0]['name']);
    }

    public function testExportIsDeniedToNonAdmin(): void
    {
        [, $centre] = $this->makeScenario();
        $teacher = $this->makeTeacher('teacher.no.priv.export');
        $this->persist($teacher);
        $this->loginAs($teacher);

        $this->client->request('GET', '/centro/' . $centre->getId()->toRfc4122() . '/sanciones/medidas/export');

        self::assertResponseStatusCodeSame(403);
    }

    public function testIndexIsAccessibleToCentreAdminWithoutGlobalRoleAdmin(): void
    {
        [, $centre] = $this->makeScenario();
        $pureCentreAdmin = $this->makeTeacher('pure.cadmin.' . uniqid('', false));
        $centre->addAdmin($pureCentreAdmin);
        $this->persist($pureCentreAdmin);
        $this->loginAs($pureCentreAdmin);

        $this->client->request('GET', '/centro/' . $centre->getId()->toRfc4122() . '/sanciones/medidas');

        self::assertResponseIsSuccessful();
    }

    // ── import ────────────────────────────────────────────────────────────────

    public function testImportGetRendersForm(): void
    {
        [$cadmin, $centre] = $this->makeScenario();
        $this->loginAs($cadmin);

        $this->client->request('GET', '/centro/' . $centre->getId()->toRfc4122() . '/sanciones/medidas/import');

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('input[name="json"]');
    }

    public function testImportPostWithValidJsonCreatesMeasuresAndRedirects(): void
    {
        [$cadmin, $centre] = $this->makeScenario();
        $this->loginAs($cadmin);

        $centreId = $centre->getId()->toRfc4122();
        $crawler  = $this->client->request('GET', '/centro/' . $centreId . '/sanciones/medidas/import');
        $token    = $crawler->filter('[name="_token"]')->first()->attr('value');

        $file = $this->makeJsonUploadFile([
            'categories' => [
                ['name' => 'Expulsión', 'measures' => [
                    ['name' => 'Expulsión de 3 días', 'has_date_range' => true, 'active' => true],
                ]],
            ],
        ]);

        $this->client->request('POST', '/centro/' . $centreId . '/sanciones/medidas/import', [
            '_token' => $token,
        ], ['json' => $file]);

        self::assertResponseRedirects('/centro/' . $centreId . '/sanciones/medidas');

        $this->em->clear();
        $measures = $this->em->getRepository(SanctionMeasure::class)->findBy(['educationalCentre' => $centre->getId()]);
        self::assertCount(1, $measures);
        self::assertSame('Expulsión de 3 días', $measures[0]->getName());
    }

    public function testImportPostWithInvalidJsonShowsError(): void
    {
        [$cadmin, $centre] = $this->makeScenario();
        $this->loginAs($cadmin);

        $centreId = $centre->getId()->toRfc4122();
        $crawler  = $this->client->request('GET', '/centro/' . $centreId . '/sanciones/medidas/import');
        $token    = $crawler->filter('[name="_token"]')->first()->attr('value');

        $tmpFile = tempnam(sys_get_temp_dir(), 'gestconv_test_');
        file_put_contents($tmpFile, 'not json');
        $file = new UploadedFile($tmpFile, 'measures.json', 'application/json', null, true);

        $this->client->request('POST', '/centro/' . $centreId . '/sanciones/medidas/import', [
            '_token' => $token,
        ], ['json' => $file]);

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('div', 'JSON válido');
    }

    public function testImportPostWithReplaceExistingRemovesPreviousCategory(): void
    {
        [$cadmin, $centre, $oldCategory, $oldMeasure] = $this->makeScenarioWithMeasure();
        $this->loginAs($cadmin);

        $centreId = $centre->getId()->toRfc4122();
        $crawler  = $this->client->request('GET', '/centro/' . $centreId . '/sanciones/medidas/import');
        $token    = $crawler->filter('[name="_token"]')->first()->attr('value');

        $file = $this->makeJsonUploadFile([
            'categories' => [
                ['name' => 'Categoría nueva', 'measures' => [
                    ['name' => 'Medida nueva', 'has_date_range' => false, 'active' => true],
                ]],
            ],
        ]);

        $this->client->request('POST', '/centro/' . $centreId . '/sanciones/medidas/import', [
            '_token'           => $token,
            'replace_existing' => '1',
        ], ['json' => $file]);

        self::assertResponseRedirects('/centro/' . $centreId . '/sanciones/medidas');

        $this->em->clear();
        self::assertNull($this->em->find(SanctionMeasureCategory::class, $oldCategory->getId()));
        self::assertNull($this->em->find(SanctionMeasure::class, $oldMeasure->getId()), 'La medida antigua debe eliminarse en cascada junto con su categoría.');
        $categories = $this->em->getRepository(SanctionMeasureCategory::class)->findBy(['educationalCentre' => $centre->getId()]);
        self::assertCount(1, $categories);
        self::assertSame('Categoría nueva', $categories[0]->getName());
    }

    public function testImportIsDeniedToNonAdmin(): void
    {
        [, $centre] = $this->makeScenario();
        $teacher = $this->makeTeacher('teacher.no.priv.import');
        $this->persist($teacher);
        $this->loginAs($teacher);

        $this->client->request('GET', '/centro/' . $centre->getId()->toRfc4122() . '/sanciones/medidas/import');

        self::assertResponseStatusCodeSame(403);
    }

    // ── destino de expulsión ─────────────────────────────────────────────────

    public function testEditSetsTheReferralPostOfAMeasureWithDates(): void
    {
        [$cadmin, $centre, , $measure] = $this->makeScenarioWithMeasure();
        $room = $this->makePost($centre, 'Aula de convivencia', referrals: true);
        $this->loginAs($cadmin);

        $this->editMeasure($centre, $measure, ['has_date_range' => '1', 'referral_post_id' => $room->getId()->toRfc4122()]);

        $this->em->clear();
        $reloaded = $this->em->find(SanctionMeasure::class, $measure->getId());
        self::assertSame($room->getId()->toRfc4122(), $reloaded?->getReferralPost()?->getId()->toRfc4122());
    }

    public function testTheDestinationIsDroppedWhenTheMeasureNoLongerHasDates(): void
    {
        [$cadmin, $centre, , $measure] = $this->makeScenarioWithMeasure();
        $room = $this->makePost($centre, 'Aula de convivencia', referrals: true);
        $this->loginAs($cadmin);
        $this->editMeasure($centre, $measure, ['has_date_range' => '1', 'referral_post_id' => $room->getId()->toRfc4122()]);

        $this->editMeasure($centre, $measure, ['referral_post_id' => $room->getId()->toRfc4122()]);

        $this->em->clear();
        self::assertNull($this->em->find(SanctionMeasure::class, $measure->getId())?->getReferralPost());
    }

    public function testAPostThatIsNotADestinationOrBelongsToAnotherCentreIsIgnored(): void
    {
        [$cadmin, $centre, , $measure] = $this->makeScenarioWithMeasure();
        $other                          = (new EducationalCentre())->setCode('42' . substr(md5(uniqid('', true)), 0, 6))->setName('IES Otro')->setCity('Cádiz');
        $this->persist($other);
        $library                        = $this->makePost($centre, 'Biblioteca', referrals: false);
        $foreign                        = $this->makePost($other, 'Aula ajena', referrals: true);
        $this->loginAs($cadmin);

        $this->editMeasure($centre, $measure, ['has_date_range' => '1', 'referral_post_id' => $library->getId()->toRfc4122()]);
        $this->em->clear();
        self::assertNull($this->em->find(SanctionMeasure::class, $measure->getId())?->getReferralPost());

        $this->editMeasure($centre, $measure, ['has_date_range' => '1', 'referral_post_id' => $foreign->getId()->toRfc4122()]);
        $this->em->clear();
        self::assertNull($this->em->find(SanctionMeasure::class, $measure->getId())?->getReferralPost());
    }

    public function testTheEditFormOffersOnlyActiveDestinationsAndKeepsTheCurrentOne(): void
    {
        [$cadmin, $centre, , $measure] = $this->makeScenarioWithMeasure();
        $this->makePost($centre, 'Aula de convivencia', referrals: true);
        $inactive = $this->makePost($centre, 'Aula cerrada', referrals: true, active: false);
        $this->makePost($centre, 'Biblioteca', referrals: false);
        $measure->setHasDateRange(true)->setReferralPost($inactive);
        $this->persist($measure);
        $this->loginAs($cadmin);

        $crawler = $this->client->request('GET', '/centro/' . $centre->getId()->toRfc4122() . '/sanciones/medidas/' . $measure->getId()->toRfc4122() . '/editar');

        $options = $crawler->filter('select[name="referral_post_id"] option')->each(static fn ($o): string => trim($o->text()));
        self::assertContains('Aula de convivencia', $options);
        self::assertContains('Aula cerrada', $options, 'el destino actual se conserva aunque esté desactivado');
        self::assertNotContains('Biblioteca', $options);
    }

    public function testTheIndexShowsTheDestinationOfAMeasure(): void
    {
        [$cadmin, $centre, , $measure] = $this->makeScenarioWithMeasure();
        $room = $this->makePost($centre, 'Aula de convivencia', referrals: true);
        $measure->setHasDateRange(true)->setReferralPost($room);
        $this->persist($measure);
        $this->loginAs($cadmin);

        $crawler = $this->client->request('GET', '/centro/' . $centre->getId()->toRfc4122() . '/sanciones/medidas');

        self::assertStringContainsString('Destino: Aula de convivencia', $crawler->text());
    }

    public function testTheIndexQueryCountDoesNotGrowWithTheMeasuresThatHaveADestination(): void
    {
        [$cadmin, $centre, $category, $measure] = $this->makeScenarioWithMeasure();
        $measure->setHasDateRange(true)->setReferralPost($this->makePost($centre, 'Destino 0', referrals: true));
        $this->persist($measure);
        $this->loginAs($cadmin, $centre);
        $url = '/centro/' . $centre->getId()->toRfc4122() . '/sanciones/medidas';

        $withOne = $this->countQueries($url);
        // countQueries vacía el EntityManager: lo que sigue se vuelve a pedir por referencia.
        $centre   = $this->em->getReference(EducationalCentre::class, $centre->getId());
        $category = $this->em->getReference(SanctionMeasureCategory::class, $category->getId());
        self::assertNotNull($centre);
        self::assertNotNull($category);
        for ($i = 1; $i <= 7; $i++) {
            $this->persist((new SanctionMeasure())->setEducationalCentre($centre)->setCategory($category)->setName('Medida ' . $i)->setPosition($i)
                ->setHasDateRange(true)->setReferralPost($this->makePost($centre, 'Destino ' . $i, referrals: true)));
        }
        $withEight = $this->countQueries($url);

        self::assertLessThanOrEqual($withOne, $withEight, 'El listado de medidas consulta el destino de cada medida (N+1).');
    }

    // ── helpers ──────────────────────────────────────────────────────────────

    private function makePost(EducationalCentre $centre, string $name, bool $referrals, bool $active = true): GuardPost
    {
        $post = (new GuardPost())->setEducationalCentre($centre)->setName($name)->setAcceptsReferrals($referrals)->setActive($active);
        $this->persist($post);

        return $post;
    }

    /** @param array<string, string> $fields */
    private function editMeasure(EducationalCentre $centre, SanctionMeasure $measure, array $fields): void
    {
        $url   = '/centro/' . $centre->getId()->toRfc4122() . '/sanciones/medidas/' . $measure->getId()->toRfc4122() . '/editar';
        $token = $this->client->request('GET', $url)->filter('input[name="_token"]')->first()->attr('value');

        $this->client->request('POST', $url, [
            '_token' => $token, 'name' => $measure->getName(), 'category_id' => $measure->getCategory()->getId()->toRfc4122(), 'active' => '1',
        ] + $fields);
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

    /** @return array{0: Teacher, 1: EducationalCentre, 2: SanctionMeasureCategory} */
    private function makeScenarioWithCategory(): array
    {
        [$cadmin, $centre] = $this->makeScenario();
        $category          = (new SanctionMeasureCategory())->setEducationalCentre($centre)->setName('Sanciones')->setPosition(0);
        $this->persist($category);

        return [$cadmin, $centre, $category];
    }

    /** @return array{0: Teacher, 1: EducationalCentre, 2: SanctionMeasureCategory, 3: SanctionMeasure} */
    private function makeScenarioWithMeasure(): array
    {
        [$cadmin, $centre, $category] = $this->makeScenarioWithCategory();
        $measure                      = (new SanctionMeasure())
            ->setEducationalCentre($centre)
            ->setCategory($category)
            ->setName('Medida inicial')
            ->setPosition(0)
            ->setActive(true);
        $this->persist($measure);

        return [$cadmin, $centre, $category, $measure];
    }

    private function makeTeacher(string $username): Teacher
    {
        return (new Teacher(new PersonName('Test', 'Teacher')))->setUsername($username);
    }

    /** @param array<string, mixed> $data */
    private function makeJsonUploadFile(array $data): UploadedFile
    {
        $tmpFile = tempnam(sys_get_temp_dir(), 'gestconv_test_');
        file_put_contents($tmpFile, (string) json_encode($data));

        return new UploadedFile($tmpFile, 'measures.json', 'application/json', null, true);
    }
}
