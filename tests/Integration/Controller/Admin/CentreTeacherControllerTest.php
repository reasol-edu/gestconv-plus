<?php

declare(strict_types=1);

namespace App\Tests\Integration\Controller\Admin;

use App\Entity\AcademicYear;
use App\Entity\Course;
use App\Entity\EducationalCentre;
use App\Entity\Group;
use App\Entity\GroupTeacher;
use App\Entity\PersonName;
use App\Entity\Teacher;
use App\Tests\Integration\ControllerTestCase;
use Symfony\Component\HttpFoundation\File\UploadedFile;

class CentreTeacherControllerTest extends ControllerTestCase
{
    // ── index ─────────────────────────────────────────────────────────────────

    public function testIndexIsAccessibleToAdmin(): void
    {
        [$admin, $centre, $year] = $this->makeCentreWithYear();
        $this->persist($admin, $centre, $year);
        $this->loginAs($admin);

        $this->client->request('GET', '/centro/' . $centre->getId()->toRfc4122() . '/docentes-curso');

        self::assertResponseIsSuccessful();
    }

    public function testIndexShowsEmailAndPendingEmailOfTeachers(): void
    {
        [$admin, $centre, $year] = $this->makeCentreWithYear();
        $with    = $this->makeTeacher('con.correo')->setEmail('con.correo@iesejemplo.es');
        $pending = $this->makeTeacher('cambiando')->setPendingEmail('nuevo@iesejemplo.es');
        $this->persist($admin, $centre, $year, $with, $pending);
        $centre->setActiveAcademicYear($year);
        $year->addTeacher($with);
        $year->addTeacher($pending);
        $this->flush();
        $this->loginAs($admin);

        $this->client->request('GET', '/centro/' . $centre->getId()->toRfc4122() . '/docentes-curso');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('table', 'con.correo@iesejemplo.es');
        self::assertSelectorTextContains('table', 'Pendiente de verificar: nuevo@iesejemplo.es');
        // La columna es visible siempre (la tabla se adapta a tarjetas en móvil con la etiqueta de cada celda).
        self::assertSelectorExists('table.table-cards td[data-label="Correo"]');
        self::assertSelectorNotExists('td.hidden');
    }

    public function testIndexIsAccessibleToEquipoDirectivo(): void
    {
        [$admin, $centre, $year] = $this->makeCentreWithYear();
        $directivo = $this->makeTeacher('directivo.1');
        $this->persist($admin, $centre, $year, $directivo);
        $centre->addAdmin($directivo);
        $this->flush();
        $this->loginAs($directivo);

        $this->client->request('GET', '/centro/' . $centre->getId()->toRfc4122() . '/docentes-curso');

        self::assertResponseIsSuccessful();
    }

    public function testIndexDeniesNonAdmin(): void
    {
        [$admin, $centre, $year] = $this->makeCentreWithYear();
        $teacher = $this->makeTeacher('teacher.1');
        $this->persist($admin, $centre, $year, $teacher);
        $this->loginAs($teacher);

        $this->client->request('GET', '/centro/' . $centre->getId()->toRfc4122() . '/docentes-curso');

        self::assertResponseStatusCodeSame(403);
    }

    // ── add ───────────────────────────────────────────────────────────────────

    public function testAddKnownUsernameAddsTeacherToYearAndRedirects(): void
    {
        [$admin, $centre, $year] = $this->makeCentreWithYear();
        $teacher = $this->makeTeacher('teacher.1');
        $this->persist($admin, $centre, $year, $teacher);
        $centre->setActiveAcademicYear($year);
        $this->flush();
        $this->loginAs($admin);

        $centreId = $centre->getId()->toRfc4122();
        $crawler  = $this->client->request('GET', '/centro/' . $centreId . '/docentes-curso');
        $token    = $crawler->filter('[name="_token"]')->first()->attr('value');

        $this->client->request('POST', '/centro/' . $centreId . '/docentes-curso/a%C3%B1adir', [
            '_token'   => $token,
            'username' => 'teacher.1',
        ]);

        self::assertResponseRedirects();
        self::assertStringContainsString('/docentes-curso', (string) $this->client->getResponse()->headers->get('Location'));
    }

    public function testAddKnownTeacherReplacingAnotherCopiesProfilesTutorshipsAndSubjects(): void
    {
        [$admin, $centre, $year] = $this->makeCentreWithYear();
        $old = $this->makeTeacher('sustituido.add');
        $new = $this->makeTeacher('sustituto.add');
        $course = (new \App\Entity\Course())->setName('1º ESO')->setAcademicYear($year);
        $group  = (new \App\Entity\Group())->setName('1ºB')->setCourse($course);
        $this->persist($admin, $centre, $year, $old, $new, $course, $group);
        $centre->setActiveAcademicYear($year);
        $year->addTeacher($old);
        $group->addTutor($old);
        $group->addTeacher($old, 'Lengua');
        $centre->addCounselor($old);
        $centre->addActivityCoordinator($old);
        $this->flush();
        $this->loginAs($admin);

        $centreId = $centre->getId()->toRfc4122();
        $crawler  = $this->client->request('GET', '/centro/' . $centreId . '/docentes-curso');
        self::assertSelectorExists('select[name="replaces"]');
        // El listado ya trae formularios con su propio token (retirar docente): se toma el del formulario de añadir.
        $token = $crawler->filterXPath('//form[.//input[@id="teacher-username"]]//input[@name="_token"]')->attr('value');

        $this->client->request('POST', '/centro/' . $centreId . '/docentes-curso/a%C3%B1adir', [
            '_token'   => $token,
            'username' => 'sustituto.add',
            'replaces' => $old->getId()->toRfc4122(),
        ]);

        self::assertResponseRedirects();
        $this->em->clear();
        $newAgain = $this->em->getRepository(\App\Entity\Teacher::class)->findOneBy(['username' => 'sustituto.add']);
        $centreNow = $this->em->find(\App\Entity\EducationalCentre::class, $centre->getId());
        $groupNow  = $this->em->find(\App\Entity\Group::class, $group->getId());
        self::assertTrue($centreNow->getCounselors()->contains($newAgain));
        self::assertTrue($centreNow->getActivityCoordinators()->contains($newAgain));
        self::assertTrue($groupNow->getTutors()->contains($newAgain));
        self::assertTrue($groupNow->hasTeacherSubject($newAgain, 'Lengua'));
    }

    public function testReplaceActionCopiesEverythingFromAnotherTeacherOfTheYear(): void
    {
        [$admin, $centre, $year] = $this->makeCentreWithYear();
        $old = $this->makeTeacher('sustituido.act');
        $new = $this->makeTeacher('sustituto.act');
        $course = (new \App\Entity\Course())->setName('1º ESO')->setAcademicYear($year);
        $group  = (new \App\Entity\Group())->setName('1ºC')->setCourse($course);
        $slot   = (new \App\Entity\TimeSlot())->setName('3ª')->setDayOfWeek(1)->setAcademicYear($year)
            ->setStartTime(new \DateTimeImmutable('10:00'))->setEndTime(new \DateTimeImmutable('11:00'));
        $this->persist($admin, $centre, $year, $old, $new, $course, $group, $slot);
        $centre->setActiveAcademicYear($year);
        $year->addTeacher($old);
        $year->addTeacher($new);
        $group->addTutor($old);
        $group->addTeacher($old, 'Biología');
        $slot->addGuard($old);
        $centre->addCommitteeMember($old);
        $this->flush();
        $this->loginAs($admin);

        $centreId = $centre->getId()->toRfc4122();
        // El listado ofrece «Sustituir» en cada docente.
        $crawler = $this->client->request('GET', '/centro/' . $centreId . '/docentes-curso');
        self::assertSelectorExists('a[href="/centro/' . $centreId . '/docentes-curso/' . $new->getId()->toRfc4122() . '/sustituir"]');

        $crawler = $this->client->request('GET', '/centro/' . $centreId . '/docentes-curso/' . $new->getId()->toRfc4122() . '/sustituir');
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('select[name="replaces"]');
        $token = $crawler->filter('form [name="_token"]')->first()->attr('value');

        // Sin elegir a nadie (o a sí mismo) no se hace nada.
        $this->client->request('POST', '/centro/' . $centreId . '/docentes-curso/' . $new->getId()->toRfc4122() . '/sustituir', [
            '_token' => $token, 'replaces' => $new->getId()->toRfc4122(),
        ]);
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'Elige un docente del curso distinto');

        $this->client->request('POST', '/centro/' . $centreId . '/docentes-curso/' . $new->getId()->toRfc4122() . '/sustituir', [
            '_token' => $token, 'replaces' => $old->getId()->toRfc4122(),
        ]);
        self::assertResponseRedirects();

        $this->em->clear();
        $newAgain = $this->em->getRepository(\App\Entity\Teacher::class)->findOneBy(['username' => 'sustituto.act']);
        $centreNow = $this->em->find(\App\Entity\EducationalCentre::class, $centre->getId());
        $groupNow  = $this->em->find(\App\Entity\Group::class, $group->getId());
        $slotNow   = $this->em->find(\App\Entity\TimeSlot::class, $slot->getId());
        self::assertTrue($centreNow->getCommitteeMembers()->contains($newAgain));
        self::assertTrue($groupNow->getTutors()->contains($newAgain));
        self::assertTrue($groupNow->hasTeacherSubject($newAgain, 'Biología'));
        self::assertTrue($slotNow->getGuards()->contains($newAgain));
    }

    public function testAReplacementIsShownInTheListAndEndedFromIt(): void
    {
        $w = $this->makeReplacement();

        $crawler = $this->client->request('GET', $w['url']);
        self::assertSelectorTextContains('[data-testid="replaced-by"]', 'Le sustituye ' . $w['new']->getName()->full());
        self::assertSelectorTextContains('[data-testid="replaces"]', 'Sustituye a ' . $w['old']->getName()->full());
        $endUrl = $w['url'] . '/' . $w['old']->getId()->toRfc4122() . '/terminar-sustitucion';
        self::assertSelectorExists('form.js-confirm-form[action="' . $endUrl . '"]');
        self::assertSelectorNotExists('a[href="' . $w['url'] . '/' . $w['old']->getId()->toRfc4122() . '/sustituir"]', 'quien está sustituido no sustituye');

        $this->client->submit($crawler->filter('form[action="' . $endUrl . '"]')->form());
        self::assertResponseRedirects($w['url']);
        $this->client->followRedirect();
        self::assertSelectorTextContains('body', 'Sustitución terminada');
        self::assertSelectorNotExists('[data-testid="replaced-by"]');

        $this->em->clear();
        $slot = $this->em->find(\App\Entity\TimeSlot::class, $w['slot']->getId());
        self::assertSame(['sustituido.fin'], array_values(array_map(static fn (Teacher $t): string => $t->getUsername(), $slot->getGuards()->toArray())));
    }

    public function testEndingAReplacementNeedsAValidTokenAndSomeoneReplaced(): void
    {
        $w   = $this->makeReplacement();
        $url = $w['url'] . '/' . $w['old']->getId()->toRfc4122() . '/terminar-sustitucion';

        $this->client->request('POST', $url, ['_token' => 'invalido']);
        self::assertResponseStatusCodeSame(403);

        // Dos pestañas abiertas: la segunda vez ya no hay nada que terminar.
        $form = $this->client->request('GET', $w['url'])->filter('form[action="' . $url . '"]')->form();
        $this->client->submit($form);
        $this->client->submit($form);
        $this->client->followRedirect();
        self::assertSelectorTextContains('body', 'no le sustituye nadie');
    }

    public function testATeacherCannotHaveTwoSubstitutesAndTheFormKeepsWhatWasTyped(): void
    {
        $w     = $this->makeReplacement();
        $other = $this->makeTeacher('otra.fin');
        $this->persist($other);
        $this->em->find(AcademicYear::class, $w['year']->getId())->addTeacher($other);
        $this->flush();

        $url  = $w['url'] . '/' . $other->getId()->toRfc4122() . '/sustituir';
        $form = $this->client->request('GET', $url)->filter('form[method="post"]')->last()->form();
        $this->client->request('POST', $url, ['_token' => $form->get('_token')->getValue(), 'replaces' => $w['old']->getId()->toRfc4122(), 'starts_on' => '2020-01-02', 'adopt' => '1']);

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'ya le sustituye ' . $w['new']->getName()->full());
        self::assertInputValueSame('starts_on', '2020-01-02');
        self::assertSelectorExists('input[name="adopt"][checked]');
        self::assertSelectorExists('select[name="replaces"] option[selected][value="' . $w['old']->getId()->toRfc4122() . '"]');

        $this->client->request('POST', $url, ['_token' => $form->get('_token')->getValue(), 'replaces' => $w['old']->getId()->toRfc4122(), 'starts_on' => 'ayer']);
        self::assertSelectorTextContains('body', 'Escribe una fecha válida');
    }

    public function testRemovingTheSubstituteFromTheYearEndsTheReplacement(): void
    {
        $w   = $this->makeReplacement();
        $url = $w['url'] . '/' . $w['new']->getId()->toRfc4122() . '/quitar';

        $this->client->submit($this->client->request('GET', $w['url'])->filter('form[action="' . $url . '"]')->form());

        $this->client->followRedirect();
        self::assertSelectorTextContains('body', 'También ha terminado la sustitución de ' . $w['old']->getName()->full());
        $this->em->clear();
        $slot = $this->em->find(\App\Entity\TimeSlot::class, $w['slot']->getId());
        self::assertCount(1, $slot->getGuards());
    }

    public function testRemovingTheMiddleOfAChainHandsTheReplacementOver(): void
    {
        $w    = $this->makeReplacement();
        $last = (new Teacher(new PersonName('Quim', 'Cuarto')))->setUsername('cuarto.fin');
        $this->persist($last);
        $this->em->find(AcademicYear::class, $w['year']->getId())->addTeacher($last);
        $this->flush();
        $page  = $w['url'] . '/' . $last->getId()->toRfc4122() . '/sustituir';
        $token = $this->client->request('GET', $page)->filter('form [name="_token"]')->first()->attr('value');
        $this->client->request('POST', $page, ['_token' => $token, 'replaces' => $w['new']->getId()->toRfc4122()]);
        self::assertResponseRedirects($w['url']);

        $url = $w['url'] . '/' . $w['new']->getId()->toRfc4122() . '/quitar';
        $this->client->submit($this->client->request('GET', $w['url'])->filter('form[action="' . $url . '"]')->form());

        $this->client->followRedirect();
        self::assertSelectorTextContains('body', 'Ahora Quim Cuarto sustituye directamente a ' . $w['old']->getName()->full());
        self::assertSelectorTextContains('[data-testid="replaced-by"]', 'Le sustituye Quim Cuarto');
        self::assertSelectorCount(1, '[data-testid="replaces"]');
    }

    public function testTheReplacementOfSomeoneWhoLeftIsEndedFromTheSubstitutesRow(): void
    {
        $w   = $this->makeReplacement();
        $url = $w['url'] . '/' . $w['old']->getId()->toRfc4122();
        $this->client->submit($this->client->request('GET', $w['url'])->filter('form[action="' . $url . '/quitar"]')->form());

        $crawler = $this->client->followRedirect();
        self::assertSelectorNotExists('[data-testid="replaced-by"]', 'ya no tiene fila');
        $form = $crawler->filter('form[action="' . $url . '/terminar-sustitucion"]');
        self::assertStringContainsString('Terminar la sustitución de ' . $w['old']->getName()->full(), $form->text());

        $this->client->submit($form->form());
        $this->client->followRedirect();
        self::assertSelectorTextContains('body', 'Sustitución terminada');
        self::assertSelectorNotExists('[data-testid="replaces"]');
    }

    public function testTheDateOfAReplacementIsCorrectedByRepeatingIt(): void
    {
        $w     = $this->makeReplacement();
        $page  = $w['url'] . '/' . $w['new']->getId()->toRfc4122() . '/sustituir';
        $token = $this->client->request('GET', $page)->filter('form [name="_token"]')->first()->attr('value');
        $post  = ['_token' => $token, 'replaces' => $w['old']->getId()->toRfc4122()];

        $this->client->request('POST', $page, $post + ['starts_on' => '2020-01-10']);
        $this->client->followRedirect();
        self::assertSelectorTextContains('body', 'Sustituye a ' . $w['old']->getName()->full() . ' desde el 10/01/2020');

        // La fecha de hoy, que es la que trae el formulario, no pisa la que ya tenía.
        $this->client->request('POST', $page, $post + ['starts_on' => \Symfony\Component\Clock\now()->format('Y-m-d')]);
        $this->client->followRedirect();
        self::assertSelectorTextContains('[data-testid="replaces"]', '10/01/2020');
    }

    public function testClearingTheChosenTeacherWhenRegisteringCancelsTheReplacement(): void
    {
        $w   = $this->makeReplacement();
        $url = $w['url'] . '/registrar?username=otro.nuevo&replaces=' . $w['new']->getId()->toRfc4122();
        $token = $this->client->request('GET', $url)->filterXPath('//form[.//*[@id="teacher-replaces"]]//input[@name="_token"]')->attr('value');

        $this->client->request('POST', $url, [
            '_token' => $token, 'first_name' => 'Otro', 'last_name' => 'Nuevo', 'username' => 'otro.nuevo',
            'active' => '1', 'auth_method' => 'external', 'replaces' => '',
        ]);

        self::assertResponseRedirects($w['url']);
        self::assertSame(1, $this->em->getRepository(\App\Entity\TeacherSubstitution::class)->count([]), 'solo la que ya había');
    }

    public function testAMalformedTeacherToReplaceIsIgnored(): void
    {
        $w = $this->makeReplacement();

        $this->client->request('GET', $w['url'] . '/registrar?replaces=abc');
        self::assertResponseIsSuccessful();
    }

    public function testActivatingAnotherYearEndsTheOpenReplacements(): void
    {
        $w = $this->makeReplacement();
        $this->em->clear();
        $centre = $this->em->find(AcademicYear::class, $w['year']->getId())->getEducationalCentre();
        $next   = (new AcademicYear())->setName('2025-2026')->setEducationalCentre($centre);
        $this->persist($next);
        $years = str_replace('/docentes-curso', '/cursos', $w['url']);

        $this->client->submit($this->client->request('GET', $years)->filter('form[action$="/' . $next->getId()->toRfc4122() . '/activar"]')->form());

        $this->client->followRedirect();
        self::assertSelectorTextContains('body', 'Han terminado 1 sustitución(es)');
        $this->em->clear();
        self::assertSame(0, $this->em->getRepository(\App\Entity\TeacherSubstitution::class)->count(['endedOn' => null]));
        self::assertCount(1, $this->em->find(\App\Entity\TimeSlot::class, $w['slot']->getId())->getGuards());
        self::assertSame('2025-2026', $this->em->find(EducationalCentre::class, $centre->getId())->getActiveAcademicYear()?->getName());
    }

    public function testDeletingAnAccountEndsItsReplacementsFirst(): void
    {
        $w      = $this->makeReplacement();
        $page   = '/admin/usuarios/' . $w['old']->getId()->toRfc4122();
        $slotId = $w['slot']->getId();

        $this->client->submit($this->client->request('GET', $page)->filter('form[action$="/eliminar"]')->form());

        $this->em->clear();
        self::assertNull($this->em->find(Teacher::class, $w['old']->getId()));
        self::assertCount(0, $this->em->find(\App\Entity\TimeSlot::class, $slotId)?->getGuards() ?? [1]);
    }

    /**
     * Un docente con una guardia al que otro sustituye, registrado desde la pantalla «Sustituir».
     *
     * @return array{url: string, year: AcademicYear, old: Teacher, new: Teacher, slot: \App\Entity\TimeSlot}
     */
    private function makeReplacement(): array
    {
        [$admin, $centre, $year] = $this->makeCentreWithYear();
        $old  = (new Teacher(new PersonName('Ana', 'Antigua')))->setUsername('sustituido.fin');
        $new  = (new Teacher(new PersonName('Nico', 'Nuevo')))->setUsername('sustituto.fin');
        $slot = (new \App\Entity\TimeSlot())->setName('3ª')->setDayOfWeek(1)->setAcademicYear($year)
            ->setStartTime(new \DateTimeImmutable('10:00'))->setEndTime(new \DateTimeImmutable('11:00'));
        $this->persist($admin, $centre, $year, $old, $new, $slot);
        $centre->setActiveAcademicYear($year);
        $year->addTeacher($old);
        $year->addTeacher($new);
        $slot->addGuard($old);
        $this->flush();
        $this->loginAs($admin);

        $url   = '/centro/' . $centre->getId()->toRfc4122() . '/docentes-curso';
        $page  = $url . '/' . $new->getId()->toRfc4122() . '/sustituir';
        $token = $this->client->request('GET', $page)->filter('form [name="_token"]')->first()->attr('value');
        $this->client->request('POST', $page, ['_token' => $token, 'replaces' => $old->getId()->toRfc4122()]);
        self::assertResponseRedirects($url);

        return ['url' => $url, 'year' => $year, 'old' => $old, 'new' => $new, 'slot' => $slot];
    }

    public function testReplaceActionRejectsATeacherOutsideTheYearAndABadToken(): void
    {
        [$admin, $centre, $year] = $this->makeCentreWithYear();
        $outsider = $this->makeTeacher('fuera.act');
        $new      = $this->makeTeacher('dentro.act');
        $this->persist($admin, $centre, $year, $outsider, $new);
        $centre->setActiveAcademicYear($year);
        $year->addTeacher($new);
        $this->flush();
        $this->loginAs($admin);

        $centreId = $centre->getId()->toRfc4122();
        // Un docente que no es del curso no se puede sustituir desde aquí…
        $this->client->request('GET', '/centro/' . $centreId . '/docentes-curso/' . $outsider->getId()->toRfc4122() . '/sustituir');
        self::assertResponseStatusCodeSame(404);

        // …y el token ha de ser válido.
        $this->client->request('POST', '/centro/' . $centreId . '/docentes-curso/' . $new->getId()->toRfc4122() . '/sustituir', [
            '_token' => 'invalido', 'replaces' => $outsider->getId()->toRfc4122(),
        ]);
        self::assertResponseStatusCodeSame(403);
    }

    public function testAddUnknownUsernameCarriesTheReplacedTeacherToTheRegisterForm(): void
    {
        [$admin, $centre, $year] = $this->makeCentreWithYear();
        $old = $this->makeTeacher('sustituido.reg');
        $this->persist($admin, $centre, $year, $old);
        $centre->setActiveAcademicYear($year);
        $year->addTeacher($old);
        $centre->addCommitteeMember($old);
        $this->flush();
        $this->loginAs($admin);

        $centreId = $centre->getId()->toRfc4122();
        $crawler  = $this->client->request('GET', '/centro/' . $centreId . '/docentes-curso');
        $token    = $crawler->filterXPath('//form[.//input[@id="teacher-username"]]//input[@name="_token"]')->attr('value');
        $this->client->request('POST', '/centro/' . $centreId . '/docentes-curso/a%C3%B1adir', [
            '_token'   => $token,
            'username' => 'nuevo.reg',
            'replaces' => $old->getId()->toRfc4122(),
        ]);
        self::assertResponseRedirects();
        $crawler = $this->client->followRedirect();

        // El formulario de registro llega con el docente sustituido ya elegido; al guardar, el nuevo hereda sus perfiles.
        self::assertSelectorExists('select[name="replaces"] option[selected][value="' . $old->getId()->toRfc4122() . '"]');
        $token = $crawler->filter('[name="_token"]')->first()->attr('value');
        $this->client->request('POST', '/centro/' . $centreId . '/docentes-curso/registrar', [
            '_token'      => $token,
            'first_name'  => 'Nuevo',
            'last_name'   => 'Registrado',
            'username'    => 'nuevo.reg',
            'auth_method' => 'external',
            'active'      => '1',
            'replaces'    => $old->getId()->toRfc4122(),
        ]);

        self::assertResponseRedirects();
        $this->em->clear();
        $created   = $this->em->getRepository(\App\Entity\Teacher::class)->findOneBy(['username' => 'nuevo.reg']);
        $centreNow = $this->em->find(\App\Entity\EducationalCentre::class, $centre->getId());
        self::assertNotNull($created);
        self::assertTrue($centreNow->getCommitteeMembers()->contains($created));
    }

    public function testAddUnknownUsernameRedirectsToRegister(): void
    {
        [$admin, $centre, $year] = $this->makeCentreWithYear();
        $this->persist($admin, $centre, $year);
        $centre->setActiveAcademicYear($year);
        $this->flush();
        $this->loginAs($admin);

        $centreId = $centre->getId()->toRfc4122();
        $crawler  = $this->client->request('GET', '/centro/' . $centreId . '/docentes-curso');
        $token    = $crawler->filter('[name="_token"]')->first()->attr('value');

        $this->client->request('POST', '/centro/' . $centreId . '/docentes-curso/a%C3%B1adir', [
            '_token'   => $token,
            'username' => 'desconocido',
        ]);

        self::assertResponseRedirects();
        self::assertStringContainsString('/registrar', (string) $this->client->getResponse()->headers->get('Location'));
    }

    public function testAddWithInvalidCsrfIsDenied(): void
    {
        [$admin, $centre, $year] = $this->makeCentreWithYear();
        $this->persist($admin, $centre, $year);
        $centre->setActiveAcademicYear($year);
        $this->flush();
        $this->loginAs($admin);

        $centreId = $centre->getId()->toRfc4122();
        $this->client->request('POST', '/centro/' . $centreId . '/docentes-curso/a%C3%B1adir', [
            '_token'   => 'token-invalido',
            'username' => 'teacher.1',
        ]);

        self::assertResponseStatusCodeSame(403);
    }

    // ── import ────────────────────────────────────────────────────────────────

    public function testImportGetRendersForm(): void
    {
        [$admin, $centre, $year] = $this->makeCentreWithYear();
        $this->persist($admin, $centre, $year);
        $centre->setActiveAcademicYear($year);
        $this->flush();
        $this->loginAs($admin);

        $this->client->request('GET', '/centro/' . $centre->getId()->toRfc4122() . '/docentes-curso/importar');

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('form');
    }

    public function testImportPostWithValidCsvShowsPreviewWithoutCreatingAnything(): void
    {
        [$admin, $centre, $year] = $this->makeCentreWithYear();
        $this->persist($admin, $centre, $year);
        $centre->setActiveAcademicYear($year);
        $this->flush();
        $this->loginAs($admin);

        $centreId = $centre->getId()->toRfc4122();
        $crawler  = $this->client->request('GET', '/centro/' . $centreId . '/docentes-curso/importar');
        $token    = $crawler->filter('[name="_token"]')->first()->attr('value');

        $tmpFile = tempnam(sys_get_temp_dir(), 'gestconv_test_');
        file_put_contents($tmpFile, "\"Empleado/a\",\"Usuario IdEA\"\n\"Garcia, Juan\",\"juan.garcia\"\n");
        $file = new UploadedFile($tmpFile, 'import.csv', 'text/csv', null, true);

        $this->client->request('POST', '/centro/' . $centreId . '/docentes-curso/importar', [
            '_token' => $token,
        ], ['csv' => $file]);

        // Ahora hay una vista previa: hasta confirmarla no se crea nada.
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'Garcia, Juan');
        $this->em->clear();
        self::assertNull($this->em->getRepository(Teacher::class)->findOneBy(['username' => 'juan.garcia']));

        @unlink($tmpFile);
    }

    public function testImportPostWithNoFileRendersFormAgain(): void
    {
        [$admin, $centre, $year] = $this->makeCentreWithYear();
        $this->persist($admin, $centre, $year);
        $centre->setActiveAcademicYear($year);
        $this->flush();
        $this->loginAs($admin);

        $centreId = $centre->getId()->toRfc4122();
        $crawler  = $this->client->request('GET', '/centro/' . $centreId . '/docentes-curso/importar');
        $token    = $crawler->filter('[name="_token"]')->first()->attr('value');

        $this->client->request('POST', '/centro/' . $centreId . '/docentes-curso/importar', [
            '_token' => $token,
        ]);

        self::assertResponseIsSuccessful();
    }

    public function testImportPostWithInvalidCsrfIsDenied(): void
    {
        [$admin, $centre, $year] = $this->makeCentreWithYear();
        $this->persist($admin, $centre, $year);
        $centre->setActiveAcademicYear($year);
        $this->flush();
        $this->loginAs($admin);

        $centreId = $centre->getId()->toRfc4122();
        $this->client->request('POST', '/centro/' . $centreId . '/docentes-curso/importar', [
            '_token' => 'token-invalido',
        ]);

        self::assertResponseStatusCodeSame(403);
    }

    // ── importAssignments ─────────────────────────────────────────────────────

    public function testImportAssignmentsGetRendersForm(): void
    {
        [$admin, $centre, $year] = $this->makeCentreWithYear();
        $this->persist($admin, $centre, $year);
        $centre->setActiveAcademicYear($year);
        $this->flush();
        $this->loginAs($admin);

        $this->client->request('GET', '/centro/' . $centre->getId()->toRfc4122() . '/docentes-curso/importar-asignaciones');

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('form');
    }

    public function testImportAssignmentsPostWithValidCsvRedirects(): void
    {
        [$admin, $centre, $year] = $this->makeCentreWithYear();
        $this->persist($admin, $centre, $year);
        $centre->setActiveAcademicYear($year);
        $this->flush();
        $this->loginAs($admin);

        $centreId = $centre->getId()->toRfc4122();
        $crawler  = $this->client->request('GET', '/centro/' . $centreId . '/docentes-curso/importar-asignaciones');
        $token    = $crawler->filter('[name="_token"]')->first()->attr('value');

        $tmpFile = tempnam(sys_get_temp_dir(), 'gestconv_test_');
        file_put_contents($tmpFile, "\"Unidad\",\"Profesor/a\",\"Materia\"\n\"DAW1A\",\"Garcia, Juan\",\"Matemáticas\"\n");
        $file = new UploadedFile($tmpFile, 'assignments.csv', 'text/csv', null, true);

        $this->client->request('POST', '/centro/' . $centreId . '/docentes-curso/importar-asignaciones', [
            '_token' => $token,
        ], ['csv' => $file]);

        self::assertResponseRedirects();
        self::assertStringContainsString('/docentes-curso', (string) $this->client->getResponse()->headers->get('Location'));

        @unlink($tmpFile);
    }

    public function testImportAssignmentsPostWithInvalidCsrfIsDenied(): void
    {
        [$admin, $centre, $year] = $this->makeCentreWithYear();
        $this->persist($admin, $centre, $year);
        $centre->setActiveAcademicYear($year);
        $this->flush();
        $this->loginAs($admin);

        $centreId = $centre->getId()->toRfc4122();
        $this->client->request('POST', '/centro/' . $centreId . '/docentes-curso/importar-asignaciones', [
            '_token' => 'token-invalido',
        ]);

        self::assertResponseStatusCodeSame(403);
    }

    public function testImportAssignmentsPostWithoutMateriaColumnRedirectsWithMissingColumnError(): void
    {
        [$admin, $centre, $year] = $this->makeCentreWithYear();
        $this->persist($admin, $centre, $year);
        $centre->setActiveAcademicYear($year);
        $this->flush();
        $this->loginAs($admin);

        $centreId = $centre->getId()->toRfc4122();
        $crawler  = $this->client->request('GET', '/centro/' . $centreId . '/docentes-curso/importar-asignaciones');
        $token    = $crawler->filter('[name="_token"]')->first()->attr('value');

        $tmpFile = tempnam(sys_get_temp_dir(), 'gestconv_test_');
        file_put_contents($tmpFile, "\"Unidad\",\"Profesor/a\"\n\"DAW1A\",\"Garcia, Juan\"\n");
        $file = new UploadedFile($tmpFile, 'assignments.csv', 'text/csv', null, true);

        $this->client->request('POST', '/centro/' . $centreId . '/docentes-curso/importar-asignaciones', [
            '_token' => $token,
        ], ['csv' => $file]);

        self::assertResponseRedirects('/centro/' . $centreId . '/docentes-curso/importar-asignaciones');

        @unlink($tmpFile);
    }

    public function testImportAssignmentsPostSkipsRowWhenTeacherAlreadyHasSubjectInGroup(): void
    {
        [$admin, $centre, $year] = $this->makeCentreWithYear();
        $course  = (new Course())->setName('DAW')->setAcademicYear($year);
        $group   = (new Group())->setName('DAW1A')->setCourse($course);
        $teacher = (new Teacher(new PersonName('Juan', 'Garcia')))->setUsername('garcia.juan');
        $group->addTeacher($teacher, 'Matemáticas');
        $this->persist($admin, $centre, $year, $course, $group, $teacher);
        $centre->setActiveAcademicYear($year);
        $this->flush();
        $this->loginAs($admin);

        $centreId = $centre->getId()->toRfc4122();
        $crawler  = $this->client->request('GET', '/centro/' . $centreId . '/docentes-curso/importar-asignaciones');
        $token    = $crawler->filter('[name="_token"]')->first()->attr('value');

        $tmpFile = tempnam(sys_get_temp_dir(), 'gestconv_test_');
        file_put_contents($tmpFile, "\"Unidad\",\"Profesor/a\",\"Materia\"\n\"DAW1A\",\"Garcia, Juan\",\"Matemáticas\"\n");
        $file = new UploadedFile($tmpFile, 'assignments.csv', 'text/csv', null, true);

        $this->client->request('POST', '/centro/' . $centreId . '/docentes-curso/importar-asignaciones', [
            '_token' => $token,
        ], ['csv' => $file]);

        self::assertResponseRedirects();

        $this->em->clear();
        $reloadedGroup = $this->em->getRepository(Group::class)->find($group->getId());
        self::assertCount(1, $reloadedGroup->getTeacherAssignments());

        @unlink($tmpFile);
    }

    // ── register ──────────────────────────────────────────────────────────────

    public function testRegisterGetRendersForm(): void
    {
        [$admin, $centre, $year] = $this->makeCentreWithYear();
        $this->persist($admin, $centre, $year);
        $centre->setActiveAcademicYear($year);
        $this->flush();
        $this->loginAs($admin);

        $this->client->request('GET', '/centro/' . $centre->getId()->toRfc4122() . '/docentes-curso/registrar');

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('form');
    }

    public function testRegisterPostCreatesTeacherAndRedirects(): void
    {
        [$admin, $centre, $year] = $this->makeCentreWithYear();
        $this->persist($admin, $centre, $year);
        $centre->setActiveAcademicYear($year);
        $this->flush();
        $this->loginAs($admin);

        $centreId = $centre->getId()->toRfc4122();
        $crawler  = $this->client->request('GET', '/centro/' . $centreId . '/docentes-curso/registrar');
        $token    = $crawler->filter('[name="_token"]')->first()->attr('value');

        $this->client->request('POST', '/centro/' . $centreId . '/docentes-curso/registrar', [
            '_token'      => $token,
            'first_name'  => 'Juan',
            'last_name'   => 'Garcia',
            'username'    => 'juan.garcia',
            'email'       => '',
            'password'    => 'secret123',
            'auth_method' => 'local',
            'active'      => '1',
        ]);

        self::assertResponseRedirects();
        self::assertStringContainsString('/docentes-curso', (string) $this->client->getResponse()->headers->get('Location'));
    }

    public function testRegisterPostWithInvalidCsrfIsDenied(): void
    {
        [$admin, $centre, $year] = $this->makeCentreWithYear();
        $this->persist($admin, $centre, $year);
        $centre->setActiveAcademicYear($year);
        $this->flush();
        $this->loginAs($admin);

        $centreId = $centre->getId()->toRfc4122();
        $this->client->request('POST', '/centro/' . $centreId . '/docentes-curso/registrar', [
            '_token'     => 'token-invalido',
            'first_name' => 'Juan',
            'last_name'  => 'Garcia',
            'username'   => 'juan.garcia',
        ]);

        self::assertResponseStatusCodeSame(403);
    }

    public function testRegisterPostWithEmptyFirstNameRendersFormAgain(): void
    {
        [$admin, $centre, $year] = $this->makeCentreWithYear();
        $this->persist($admin, $centre, $year);
        $centre->setActiveAcademicYear($year);
        $this->flush();
        $this->loginAs($admin);

        $centreId = $centre->getId()->toRfc4122();
        $crawler  = $this->client->request('GET', '/centro/' . $centreId . '/docentes-curso/registrar');
        $token    = $crawler->filter('[name="_token"]')->first()->attr('value');

        $this->client->request('POST', '/centro/' . $centreId . '/docentes-curso/registrar', [
            '_token'      => $token,
            'first_name'  => '',
            'last_name'   => 'Garcia',
            'username'    => 'juan.garcia',
            'password'    => 'secret123',
            'auth_method' => 'local',
        ]);

        self::assertResponseIsSuccessful();
    }

    // ── subjects ──────────────────────────────────────────────────────────────

    public function testImportAssignmentsOnlyUsesTeachersOfTheYearAndNeverGuessesBetweenNamesakes(): void
    {
        [$admin, $centre, $year] = $this->makeCentreWithYear();
        $teacher = fn (string $username, string $first, string $last): Teacher => (new Teacher(new PersonName($first, $last)))->setUsername($username);
        $daw     = (new Course())->setName('DAW')->setAcademicYear($year);
        $dam     = (new Course())->setName('DAM')->setAcademicYear($year);
        $dawA    = (new Group())->setName('A')->setCourse($daw);
        $damA    = (new Group())->setName('A')->setCourse($dam);
        $only    = (new Group())->setName('Único')->setCourse($daw);
        $juan    = $teacher('juan', 'Juan', 'García');
        $outside = $teacher('ajena', 'Rosa', 'Ajena');
        $twinA   = $teacher('ana.1', 'Ana', 'Repetida');
        $twinB   = $teacher('ana.2', 'Ana', 'Repetida');
        foreach ([$juan, $twinA, $twinB] as $t) {
            $year->addTeacher($t);
        }
        $this->persist($admin, $centre, $year, $daw, $dam, $dawA, $damA, $only, $juan, $outside, $twinA, $twinB);
        $centre->setActiveAcademicYear($year);
        $this->flush();
        $this->loginAs($admin);

        $url     = '/centro/' . $centre->getId()->toRfc4122() . '/docentes-curso/importar-asignaciones';
        $tmpFile = (string) tempnam(sys_get_temp_dir(), 'gestconv_test_');
        file_put_contents($tmpFile, implode("\n", [
            '"Unidad","Profesor/a","Materia","Curso"',
            '"A","García, Juan","Redes","DAM"',
            '"A","García, Juan","Bases","Otro"',
            '"Único","GARCÍA, JUAN","Lengua","DAW"',
            '"Único","Ajena, Rosa","Inglés","DAW"',
            '"Único","Repetida, Ana","Física","DAW"',
        ]) . "\n");
        $crawler = $this->client->request('GET', $url);
        $this->client->request('POST', $url, [
            '_token' => $crawler->filter('[name="_token"]')->first()->attr('value'),
        ], ['csv' => new UploadedFile($tmpFile, 'assignments.csv', 'text/csv', null, true)]);

        self::assertResponseRedirects();
        $this->em->clear();
        $subjects = fn (Group $g): array => array_map(
            static fn (GroupTeacher $a): string => $a->getTeacher()->getUsername() . ':' . $a->getSubject(),
            $this->em->find(Group::class, $g->getId())?->getTeacherAssignments()->getValues() ?? [],
        );
        self::assertSame([], $subjects($dawA));
        self::assertSame(['juan:Redes'], $subjects($damA));
        self::assertSame(['juan:Lengua'], $subjects($only));

        $this->client->followRedirect();
        self::assertSelectorTextContains('body', 'Docentes no encontrados en el curso: «Ajena, Rosa»');
        self::assertSelectorTextContains('body', 'con el mismo nombre: «A», «Repetida, Ana»');
        @unlink($tmpFile);
    }

    public function testSubjectsPageIsAccessibleToAdminAndShowsAssignments(): void
    {
        [$admin, $centre, $year] = $this->makeCentreWithYear();
        $teacher = $this->makeTeacher('teacher.1');
        $course  = (new Course())->setName('DAW')->setAcademicYear($year);
        $group   = (new Group())->setName('1ºA')->setCourse($course);
        $group->addTeacher($teacher, 'Matemáticas');

        $this->persist($admin, $centre, $year, $course, $group, $teacher);
        $centre->setActiveAcademicYear($year);
        $year->addTeacher($teacher);
        $this->flush();
        $this->loginAs($admin);

        $centreId  = $centre->getId()->toRfc4122();
        $teacherId = $teacher->getId()->toRfc4122();
        $this->client->request('GET', '/centro/' . $centreId . '/docentes-curso/' . $teacherId . '/materias');

        self::assertResponseIsSuccessful();
        $html = (string) $this->client->getResponse()->getContent();
        self::assertStringContainsString('Materias asignadas', $html);
        self::assertStringContainsString('Matemáticas', $html);
    }

    // ── remove ────────────────────────────────────────────────────────────────

    public function testRemoveRemovesTeacherFromYearAndRedirects(): void
    {
        [$admin, $centre, $year] = $this->makeCentreWithYear();
        $teacher = $this->makeTeacher('teacher.1');
        $this->persist($admin, $centre, $year, $teacher);
        $centre->setActiveAcademicYear($year);
        $year->addTeacher($teacher);
        $this->flush();
        $this->loginAs($admin);

        $centreId  = $centre->getId()->toRfc4122();
        $teacherId = $teacher->getId()->toRfc4122();
        $crawler   = $this->client->request('GET', '/centro/' . $centreId . '/docentes-curso');
        $token     = $crawler->filter('form[action$="/' . $teacherId . '/quitar"] [name="_token"]')->first()->attr('value');

        $this->client->request('POST', '/centro/' . $centreId . '/docentes-curso/' . $teacherId . '/quitar', [
            '_token' => $token,
        ]);

        self::assertResponseRedirects();
        self::assertStringContainsString('/docentes-curso', (string) $this->client->getResponse()->headers->get('Location'));
    }

    public function testRemoveWithInvalidCsrfIsDenied(): void
    {
        [$admin, $centre, $year] = $this->makeCentreWithYear();
        $teacher = $this->makeTeacher('teacher.1');
        $this->persist($admin, $centre, $year, $teacher);
        $centre->setActiveAcademicYear($year);
        $year->addTeacher($teacher);
        $this->flush();
        $this->loginAs($admin);

        $centreId  = $centre->getId()->toRfc4122();
        $teacherId = $teacher->getId()->toRfc4122();
        $this->client->request('POST', '/centro/' . $centreId . '/docentes-curso/' . $teacherId . '/quitar', [
            '_token' => 'token-invalido',
        ]);

        self::assertResponseStatusCodeSame(403);
    }

    // ── Helpers ───────────────────────────────────────────────────────────────

    /** @return array{0: Teacher, 1: EducationalCentre, 2: AcademicYear} */
    private function makeCentreWithYear(): array
    {
        $admin  = (new Teacher(new PersonName('Admin', 'User')))->setUsername('admin.1')->setAdmin(true);
        $centre = (new EducationalCentre())->setCode('41000001')->setName('IES Test')->setCity('Sevilla');
        $year   = (new AcademicYear())->setName('2024-2025')->setEducationalCentre($centre);

        return [$admin, $centre, $year];
    }

    private function makeTeacher(string $username): Teacher
    {
        return (new Teacher(new PersonName('Test', 'Teacher')))->setUsername($username);
    }
}
