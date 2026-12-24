<?php

declare(strict_types=1);

namespace App\Tests\Integration\Controller;

use App\Entity\AcademicYear;
use App\Entity\CentreSettingValue;
use App\Entity\Communication;
use App\Entity\CommunicationMethod;
use App\Entity\CommunicationResult;
use App\Entity\DailyNote;
use App\Entity\DailyNoteType;
use App\Entity\EducationalCentre;
use App\Entity\GlobalSettingValue;
use App\Entity\Group;
use App\Entity\IncidentBehavior;
use App\Entity\IncidentReport;
use App\Entity\IncidentReportObservation;
use App\Entity\LocationOption;
use App\Entity\LocationOptionCategory;
use App\Entity\PersonName;
use App\Entity\Course;
use App\Entity\SettingDefinition;
use App\Entity\SettingType;
use App\Entity\SettingFile;
use App\Entity\Student;
use App\Entity\Teacher;
use App\Entity\TeacherSettingValue;
use App\Tests\Integration\ControllerTestCase;
use Mpdf\Mpdf;
use Mpdf\Output\Destination;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

class IncidentReportControllerTest extends ControllerTestCase
{
    use ClockSensitiveTrait;

    private int $nextReportNumber = 0;
    private static int $scenarioCounter = 0;
    // ── index ─────────────────────────────────────────────────────────────────

    public function testIndexIsAccessibleToAnyTeacher(): void
    {
        [$teacher, $centre] = $this->makeScenario();
        $this->loginAs($teacher, $centre);

        $this->client->request('GET', '/partes');

        self::assertResponseIsSuccessful();
    }

    public function testIndexWithoutCentreRedirectsToSelection(): void
    {
        $teacher = $this->makeTeacher('no.centre');
        $this->persist($teacher);
        $this->loginAs($teacher);

        $this->client->request('GET', '/partes');

        self::assertResponseRedirects();
        self::assertStringContainsString('/centro', (string) $this->client->getResponse()->headers->get('Location'));
    }

    public function testIndexRedirectsUnauthenticated(): void
    {
        $this->client->request('GET', '/partes');

        self::assertResponseRedirects();
        self::assertStringContainsString('login', (string) $this->client->getResponse()->headers->get('Location'));
    }

    // ── new ───────────────────────────────────────────────────────────────────

    public function testNewGetRendersFormWithBehaviors(): void
    {
        [$teacher, $centre] = $this->makeScenario();
        $this->loginAs($teacher, $centre);

        $this->client->request('GET', '/partes/nuevo');

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('form');
        self::assertSelectorExists('input[name="behaviors[]"]');
    }

    public function testNewPostCreatesOneReportPerStudent(): void
    {
        [$teacher, $centre, $group, $student, $behavior] = $this->makeScenario();
        $location = $this->makeLocation($centre);
        $this->loginAs($teacher, $centre);

        $crawler = $this->client->request('GET', '/partes/nuevo');
        $token   = $crawler->filter('[name="_token"]')->first()->attr('value');

        $studentPair = $student->getId()->toRfc4122() . '::' . $group->getId()->toRfc4122();

        $this->client->request('POST', '/partes/nuevo', [
            '_token'             => $token,
            'students'           => [$studentPair],
            'behaviors'          => [$behavior->getId()->toRfc4122()],
            'location_id'        => $location->getId()->toRfc4122(),
            'occurred_at'        => (new \DateTimeImmutable())->format('Y-m-d\TH:i'),
            'description'        => '<p>Incidente de prueba.</p>',
            'expelled_from_class' => '0',
        ]);

        self::assertResponseRedirects();
        $redirectLocation = (string) $this->client->getResponse()->headers->get('Location');
        self::assertStringStartsWith('/partes/creados?ids=', $redirectLocation);

        $this->em->clear();
        $reports = $this->em->getRepository(IncidentReport::class)->findAll();
        self::assertCount(1, $reports);
        self::assertSame($student->getId()->toRfc4122(), $reports[0]->getStudent()->getId()->toRfc4122());
    }

    public function testNewPostWithTwoStudentsCreatesTwoReports(): void
    {
        [$teacher, $centre, $group, $student, $behavior] = $this->makeScenario();
        $student2 = (new Student(new PersonName('Pedro', 'López')))->setStudentId('NIE-002')->addGroup($group);
        $this->persist($student2);
        $locationOpt = $this->makeLocation($centre);
        $this->loginAs($teacher, $centre);

        $crawler = $this->client->request('GET', '/partes/nuevo');
        $token   = $crawler->filter('[name="_token"]')->first()->attr('value');

        $pair1 = $student->getId()->toRfc4122() . '::' . $group->getId()->toRfc4122();
        $pair2 = $student2->getId()->toRfc4122() . '::' . $group->getId()->toRfc4122();

        $this->client->request('POST', '/partes/nuevo', [
            '_token'      => $token,
            'students'    => [$pair1, $pair2],
            'behaviors'   => [$behavior->getId()->toRfc4122()],
            'location_id' => $locationOpt->getId()->toRfc4122(),
            'occurred_at' => (new \DateTimeImmutable())->format('Y-m-d\TH:i'),
            'description' => '<p>Incidente múltiple.</p>',
        ]);

        self::assertResponseRedirects();
        $location = (string) $this->client->getResponse()->headers->get('Location');
        self::assertStringStartsWith('/partes/creados?ids=', $location);
        self::assertCount(2, explode(',', substr($location, strlen('/partes/creados?ids='))));

        $this->em->clear();
        self::assertCount(2, $this->em->getRepository(IncidentReport::class)->findAll());
    }

    public function testNewGetWithFromDailyNotesLocksStudentField(): void
    {
        [$teacher, $centre, $group, $student] = $this->makeScenario();
        $student->addGroup($group);
        $this->flush();
        $this->loginAs($teacher, $centre);

        $studentPair = $student->getId()->toRfc4122() . '::' . $group->getId()->toRfc4122();

        $crawler = $this->client->request('GET', '/partes/nuevo?studentId=' . $student->getId()->toRfc4122() . '&groupId=' . $group->getId()->toRfc4122() . '&fromDailyNotes=1');

        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('select#students-select');
        self::assertSelectorExists('input[type="hidden"][name="students[]"][value="' . $studentPair . '"]');
        self::assertSelectorExists('input[type="hidden"][name="from_daily_notes"][value="1"]');
    }

    // ── Selección rápida de estudiantes ──────────────────────────────────────

    public function testNewShowsQuickSelectionWithAllGroupsWhenTeacherHasNone(): void
    {
        [$teacher, $centre, $group] = $this->makeScenario();
        $this->loginAs($teacher, $centre);

        $this->client->request('GET', '/partes/nuevo');

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('[data-controller="quick-selection"]');
        self::assertSelectorExists('[data-controller="quick-selection"] button[data-group-id="' . $group->getId()->toRfc4122() . '"]');
        // Sin grupos propios no hay nada que plegar: no hay botón «Otros» y los demás grupos están a la vista.
        self::assertSelectorNotExists('[data-quick-selection-target="othersButton"]');
        self::assertSelectorNotExists('[data-quick-selection-target="others"].hidden');
    }

    public function testNewQuickSelectionFoldsOtherGroupsBehindOthersButton(): void
    {
        [$teacher, $centre, $group] = $this->makeScenario();
        $other = (new Group())->setName('1ºB')->setCourse($group->getCourse());
        $this->persist($other);
        $group->addTutor($teacher);
        $this->flush();
        $this->loginAs($teacher, $centre);

        $this->client->request('GET', '/partes/nuevo');

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('[data-quick-selection-target="othersButton"]');
        self::assertSelectorExists('[data-quick-selection-target="others"].hidden button[data-group-id="' . $other->getId()->toRfc4122() . '"]');
        self::assertSelectorNotExists('[data-quick-selection-target="others"] button[data-group-id="' . $group->getId()->toRfc4122() . '"]');
    }

    private function quickSelectionDefinition(): SettingDefinition
    {
        $definition = (new SettingDefinition())->setKey('display.quick_student_selection')->setType(SettingType::Boolean)
            ->setCategory('settings.category.display')->setDefaultValue('true')
            ->setGlobalScope(true)->setCentreScope(true)->setTeacherScope(true);
        $this->persist($definition);

        return $definition;
    }

    public function testQuickSelectionIsOnByDefault(): void
    {
        $this->quickSelectionDefinition();
        [$teacher, $centre] = $this->makeScenario();
        $this->loginAs($teacher, $centre);

        $this->client->request('GET', '/partes/nuevo');

        self::assertSelectorExists('[data-controller="quick-selection"]');
    }

    public function testQuickSelectionCanBeSwitchedOffForACentre(): void
    {
        $definition         = $this->quickSelectionDefinition();
        [$teacher, $centre] = $this->makeScenario();
        $this->persist((new CentreSettingValue())->setDefinition($definition)->setCentre($centre)->setValue('false'));
        $this->loginAs($teacher, $centre);

        $this->client->request('GET', '/partes/nuevo');

        self::assertSelectorNotExists('[data-controller="quick-selection"]');
    }

    public function testTeacherCanSwitchQuickSelectionBackOnOrOffForThemselves(): void
    {
        $definition         = $this->quickSelectionDefinition();
        [$teacher, $centre] = $this->makeScenario();
        // El centro la tiene activada y el docente la desactiva para sí mismo.
        $this->persist(
            (new CentreSettingValue())->setDefinition($definition)->setCentre($centre)->setValue('true'),
            (new TeacherSettingValue())->setDefinition($definition)->setTeacher($teacher)->setValue('false'),
        );
        $this->loginAs($teacher, $centre);

        $this->client->request('GET', '/partes/nuevo');

        self::assertSelectorNotExists('[data-controller="quick-selection"]');
    }

    public function testQuickSelectionSwitchedOffGloballyAppliesToEveryone(): void
    {
        $definition = $this->quickSelectionDefinition();
        $this->persist((new GlobalSettingValue())->setDefinition($definition)->setValue('false'));

        [$teacher, $centre] = $this->makeScenario();
        $this->loginAs($teacher, $centre);
        $this->client->request('GET', '/partes/nuevo');

        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('[data-controller="quick-selection"]');
        // El buscador sigue ahí.
        self::assertSelectorExists('select#students-select');
    }

    public function testNewDoesNotShowQuickSelectionWhenStudentIsLocked(): void
    {
        [$teacher, $centre, $group, $student] = $this->makeScenario();
        $student->addGroup($group);
        $this->flush();
        $this->loginAs($teacher, $centre);

        $this->client->request('GET', '/partes/nuevo?studentId=' . $student->getId()->toRfc4122() . '&groupId=' . $group->getId()->toRfc4122() . '&fromDailyNotes=1');

        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('[data-controller="quick-selection"]');
    }

    public function testGroupStudentsEndpointListsStudentPairsOfTheGroup(): void
    {
        [$teacher, $centre, $group, $student] = $this->makeScenario();
        $student->addGroup($group);
        $this->flush();
        $this->loginAs($teacher, $centre);

        $this->client->request('GET', '/partes/buscar-alumnos/grupo/' . $group->getId()->toRfc4122());

        self::assertResponseIsSuccessful();
        self::assertSame([[
            'value'     => $student->getId()->toRfc4122() . '::' . $group->getId()->toRfc4122(),
            'label'     => 'García, Ana',
            'secondary' => '1ºA',
        ]], json_decode((string) $this->client->getResponse()->getContent(), true));
    }

    public function testGroupStudentsEndpointReturnsNothingForAnotherCentresGroup(): void
    {
        [$teacher, $centre] = $this->makeScenario();
        [, , $foreignGroup, $foreignStudent] = $this->makeScenario();
        $foreignStudent->addGroup($foreignGroup);
        $this->flush();
        $this->loginAs($teacher, $centre);

        $this->client->request('GET', '/partes/buscar-alumnos/grupo/' . $foreignGroup->getId()->toRfc4122());

        self::assertResponseIsSuccessful();
        self::assertSame([], json_decode((string) $this->client->getResponse()->getContent(), true));
    }

    // ── contexto del estudiante en el formulario ──────────────────────────────

    /** @return array<string, mixed> */
    private function studentContext(Student $student): array
    {
        $this->client->request('GET', '/partes/contexto-alumno/' . $student->getId()->toRfc4122());
        self::assertResponseIsSuccessful();

        return json_decode((string) $this->client->getResponse()->getContent(), true);
    }

    public function testHeaderOffersHelpLinkedToTheManualSectionOfTheScreen(): void
    {
        [$teacher, $centre] = $this->makeScenario();
        $this->loginAs($teacher, $centre);

        $this->client->request('GET', '/partes/nuevo');

        self::assertSelectorExists('header a[href$="/04-convivencia-profesorado.html#registrar-un-nuevo-parte"][target="_blank"]');
    }

    public function testNewFormOffersADraftKeyedByTeacherAndCentreAndLogoutPurgesDrafts(): void
    {
        [$teacher, $centre] = $this->makeScenario();
        $this->loginAs($teacher, $centre);

        $this->client->request('GET', '/partes/nuevo');

        $expected = 'gestconv:draft:incident:' . $teacher->getId()->toRfc4122() . ':' . $centre->getId()->toRfc4122();
        self::assertSelectorExists('form[data-controller~="draft"][data-draft-key-value="' . $expected . '"][data-draft-posted-value="false"]');
        self::assertSelectorExists('[data-draft-target="banner"].hidden');
        self::assertSelectorExists('a[data-action="click->draft-clear#purge"][data-draft-clear-prefix-value="gestconv:draft:"]');
    }

    public function testDraftRetentionDefaultsToTwentyFourHoursAndFollowsThePlatformSetting(): void
    {
        [$teacher, $centre] = $this->makeScenario();
        $this->loginAs($teacher, $centre);

        // Sin definición ni valor: el plazo por defecto, nunca «desactivado».
        $this->client->request('GET', '/partes/nuevo');
        self::assertSelectorExists('form[data-controller~="draft"][data-draft-ttl-hours-value="24"]');

        $definition = (new SettingDefinition())->setKey('display.draft_retention_hours')->setType(SettingType::Integer)
            ->setCategory('settings.category.display')->setDefaultValue('24')->setMinValue(0)->setMaxValue(168)
            ->setGlobalScope(true)->setCentreScope(false)->setTeacherScope(false);
        $this->persist($definition, (new GlobalSettingValue())->setDefinition($definition)->setValue('6'));

        $this->client->request('GET', '/partes/nuevo');
        self::assertSelectorExists('form[data-draft-ttl-hours-value="6"]');
    }

    public function testEveryPageIncludingLoginCarriesTheRetentionForTheGlobalDraftSweep(): void
    {
        // Sin sesión: la limpieza de borradores caducados también corre en la pantalla de inicio de sesión.
        $this->client->request('GET', '/login');
        self::assertSelectorExists('body[data-draft-retention-hours="24"]');

        $definition = (new SettingDefinition())->setKey('display.draft_retention_hours')->setType(SettingType::Integer)
            ->setCategory('settings.category.display')->setDefaultValue('24')->setMinValue(0)->setMaxValue(168)
            ->setGlobalScope(true)->setCentreScope(false)->setTeacherScope(false);
        $this->persist($definition, (new GlobalSettingValue())->setDefinition($definition)->setValue('3'));

        $this->client->request('GET', '/login');
        self::assertSelectorExists('body[data-draft-retention-hours="3"]');
    }

    public function testDraftsAreSwitchedOffWithZeroHours(): void
    {
        $definition = (new SettingDefinition())->setKey('display.draft_retention_hours')->setType(SettingType::Integer)
            ->setCategory('settings.category.display')->setDefaultValue('24')->setMinValue(0)->setMaxValue(168)
            ->setGlobalScope(true)->setCentreScope(false)->setTeacherScope(false);
        $this->persist($definition, (new GlobalSettingValue())->setDefinition($definition)->setValue('0'));
        [$teacher, $centre] = $this->makeScenario();
        $this->loginAs($teacher, $centre);

        $this->client->request('GET', '/partes/nuevo');

        // El controlador sigue puesto para borrar el borrador que hubiera, pero con 0 horas no guarda nada.
        self::assertSelectorExists('form[data-controller~="draft"][data-draft-ttl-hours-value="0"]');
    }

    public function testDraftIsNotOfferedWhenTheStudentIsLocked(): void
    {
        [$teacher, $centre, $group, $student] = $this->makeScenario();
        $student->addGroup($group);
        $this->flush();
        $this->loginAs($teacher, $centre);

        $this->client->request('GET', '/partes/nuevo?studentId=' . $student->getId()->toRfc4122() . '&groupId=' . $group->getId()->toRfc4122() . '&fromDailyNotes=1');

        self::assertSelectorNotExists('[data-draft-target="banner"]');
    }

    public function testCreatedPageClearsTheDraftOfThatTeacherAndCentre(): void
    {
        [$teacher, $centre, $group, $student, $behavior] = $this->makeScenario();
        $student->addGroup($group);
        $report = $this->makeReport($student, $group, $teacher, $behavior);
        $this->loginAs($teacher, $centre);

        $this->client->request('GET', '/partes/creados?ids=' . $report->getId()->toRfc4122());

        $expected = 'gestconv:draft:incident:' . $teacher->getId()->toRfc4122() . ':' . $centre->getId()->toRfc4122();
        self::assertSelectorExists('[data-controller="draft-clear"][data-draft-clear-key-value="' . $expected . '"]');
    }

    public function testFormEmbedsTheStudentContextBlock(): void
    {
        [$teacher, $centre] = $this->makeScenario();
        $this->loginAs($teacher, $centre);

        $this->client->request('GET', '/partes/nuevo');

        self::assertSelectorExists('[data-controller="student-context"][data-student-context-select-id-value="students-select"]');
    }

    public function testFormEmbedsTheStudentContextBlockForALockedStudent(): void
    {
        [$teacher, $centre, $group, $student] = $this->makeScenario();
        $student->addGroup($group);
        $this->flush();
        $this->loginAs($teacher, $centre);

        $this->client->request('GET', '/partes/nuevo?studentId=' . $student->getId()->toRfc4122() . '&groupId=' . $group->getId()->toRfc4122() . '&fromDailyNotes=1');

        self::assertSelectorExists('[data-controller="student-context"][data-student-context-initial-value*="' . $student->getId()->toRfc4122() . '"]');
    }

    public function testStudentContextCountsRecentReportsAndSeriousOnesTheViewerCanSee(): void
    {
        [$teacher, $centre, $group, $student, $behavior] = $this->makeScenario();
        $student->addGroup($group);
        $group->addTutor($teacher);
        $this->makeReport($student, $group, $teacher, $behavior);
        $old = $this->makeReport($student, $group, $teacher, $behavior);
        $old->setOccurredAt(new \DateTimeImmutable('-60 days'));
        $this->flush();
        $this->loginAs($teacher, $centre);

        $data = $this->studentContext($student);

        self::assertTrue($data['related']);
        self::assertSame(1, $data['recentReports'], 'El parte de hace 60 días queda fuera del último mes.');
        self::assertSame(0, $data['recentSerious']);
        self::assertFalse($data['hasActiveSanction']);
        self::assertSame([], $data['notes']);
    }

    public function testStudentContextDoesNotLeakReportsOrSanctionsToAnUnrelatedTeacher(): void
    {
        [$author, $centre, $group, $student, $behavior] = $this->makeScenario();
        $student->addGroup($group);
        $this->makeReport($student, $group, $author, $behavior);
        $stranger = $this->makeTeacher('stranger.' . uniqid('', false));
        $this->persist($stranger);
        $this->flush();
        $this->loginAs($stranger, $centre);

        $data = $this->studentContext($student);

        self::assertFalse($data['related'], 'No debe dar a entender que el estudiante no tiene partes a quien no puede verlos.');
        self::assertSame(0, $data['recentReports']);
        self::assertSame(0, $data['recentSerious']);
        self::assertFalse($data['hasActiveSanction']);
    }

    public function testStudentContextShowsActiveSanctionToCentreAdminButNotToAnUnrelatedTeacher(): void
    {
        [$admin, $centre, $group, $student, $behavior] = $this->makeScenario();
        $student->addGroup($group);
        $centre->addAdmin($admin);
        $report   = $this->makeReport($student, $group, $admin, $behavior);
        $sanction = (new \App\Entity\Sanction())
            ->setAcademicYear($centre->getActiveAcademicYear())
            ->setStudent($student)
            ->setGroup($group)
            ->setRegisteredBy($admin)
            ->setDetails('Detalle.')
            ->setNoMeasureApplied(false)
            ->setEffectiveFrom(new \DateTimeImmutable('-1 day'))
            ->setEffectiveTo(new \DateTimeImmutable('+3 days'));
        $this->persist($sanction);
        $report->setSanction($sanction);
        $this->flush();
        $this->notifySanction($sanction, $centre, $admin);
        $this->loginAs($admin, $centre);

        $data = $this->studentContext($student);

        self::assertTrue($data['hasActiveSanction']);
        self::assertSame((new \DateTimeImmutable('+3 days'))->format('d/m/Y'), $data['sanctionUntil']);
    }

    public function testStudentContextListsActiveNotesByType(): void
    {
        [$teacher, $centre, $group, $student] = $this->makeScenarioWithTwoNotes();
        $this->loginAs($teacher, $centre);

        $data = $this->studentContext($student);

        self::assertSame([['type' => 'Retraso a primera hora', 'count' => 2]], $data['notes']);
    }

    public function testStudentContextOmitsNotesWhenTheNotesSectionIsDisabled(): void
    {
        [$teacher, $centre, , $student] = $this->makeScenarioWithTwoNotes();
        $definition = (new SettingDefinition())->setKey('features.daily_notes')->setType(SettingType::Boolean)
            ->setCategory('settings.category.features')->setDefaultValue('true')->setGlobalScope(true)->setCentreScope(true);
        $this->persist($definition, (new CentreSettingValue())->setDefinition($definition)->setCentre($centre)->setValue('false'));
        $this->loginAs($teacher, $centre);

        $data = $this->studentContext($student);

        self::assertSame([], $data['notes']);
    }

    /** @return array{0: Teacher, 1: EducationalCentre, 2: Group, 3: Student} */
    private function makeScenarioWithTwoNotes(): array
    {
        [$teacher, $centre, $group, $student] = $this->makeScenario();
        $student->addGroup($group);
        $year = $centre->getActiveAcademicYear();
        $type = (new DailyNoteType())->setEducationalCentre($centre)->setName('Retraso a primera hora')->setPosition(0);
        $this->persist($type);
        $this->persist(
            (new DailyNote())->setAcademicYear($year)->setStudent($student)->setGroup($group)->setType($type)->setRegisteredBy($teacher),
            (new DailyNote())->setAcademicYear($year)->setStudent($student)->setGroup($group)->setType($type)->setRegisteredBy($teacher),
        );

        return [$teacher, $centre, $group, $student];
    }

    public function testStudentContextOfAnotherCentresStudentIsEmpty(): void
    {
        [$teacher, $centre] = $this->makeScenario();
        [, , $foreignGroup, $foreignStudent] = $this->makeScenario();
        $foreignStudent->addGroup($foreignGroup);
        $this->flush();
        $this->loginAs($teacher, $centre);

        self::assertSame([], $this->studentContext($foreignStudent));
    }

    public function testNewPostWithFromDailyNotesDeactivatesActiveNotesAndShowsCountOnCreatedPage(): void
    {
        [$teacher, $centre, $group, $student, $behavior] = $this->makeScenario();
        $location = $this->makeLocation($centre);
        $year     = $centre->getActiveAcademicYear();

        $type  = (new DailyNoteType())->setEducationalCentre($centre)->setName('Retraso a primera hora')->setPosition(0);
        $this->persist($type);
        $note1 = (new DailyNote())->setAcademicYear($year)->setStudent($student)->setGroup($group)->setType($type)->setRegisteredBy($teacher);
        $note2 = (new DailyNote())->setAcademicYear($year)->setStudent($student)->setGroup($group)->setType($type)->setRegisteredBy($teacher);
        $this->persist($note1, $note2);

        $this->loginAs($teacher, $centre);

        $crawler = $this->client->request('GET', '/partes/nuevo?studentId=' . $student->getId()->toRfc4122() . '&groupId=' . $group->getId()->toRfc4122() . '&fromDailyNotes=1');
        $token   = $crawler->filter('[name="_token"]')->first()->attr('value');

        $studentPair = $student->getId()->toRfc4122() . '::' . $group->getId()->toRfc4122();

        $this->client->request('POST', '/partes/nuevo', [
            '_token'              => $token,
            'students'            => [$studentPair],
            'behaviors'           => [$behavior->getId()->toRfc4122()],
            'location_id'         => $location->getId()->toRfc4122(),
            'occurred_at'         => (new \DateTimeImmutable())->format('Y-m-d\TH:i'),
            'description'         => '<p>Incidente de prueba.</p>',
            'expelled_from_class' => '0',
            'from_daily_notes'    => '1',
        ]);

        self::assertResponseRedirects();
        $location = (string) $this->client->getResponse()->headers->get('Location');
        self::assertStringContainsString('deactivatedNotes=2', $location);

        $this->em->clear();
        self::assertFalse($this->em->find(DailyNote::class, $note1->getId())->isActive());
        self::assertFalse($this->em->find(DailyNote::class, $note2->getId())->isActive());

        $crawler = $this->client->request('GET', $location);
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('Se han desactivado 2 notas diarias', $crawler->filter('body')->text());
    }

    public function testCreatedPageListsReports(): void
    {
        [$teacher, $centre, $group, $student, $behavior] = $this->makeScenario();
        $report = $this->makeReport($student, $group, $teacher, $behavior);
        $this->loginAs($teacher, $centre);

        $this->client->request('GET', '/partes/creados?ids=' . $report->getId()->toRfc4122());

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', $student->getName()->getLastName());
        self::assertSelectorExists('a[href="/partes/' . $report->getId()->toRfc4122() . '"]');
    }

    public function testCreatedPageWithUnknownIdsRedirectsToIndex(): void
    {
        [$teacher, $centre] = $this->makeScenario();
        $this->loginAs($teacher, $centre);

        $this->client->request('GET', '/partes/creados?ids=00000000-0000-0000-0000-000000000000');

        self::assertResponseRedirects('/partes');
    }

    public function testNewPostWithNoStudentsShowsError(): void
    {
        [$teacher, $centre, , , $behavior] = $this->makeScenario();
        $this->loginAs($teacher, $centre);

        $crawler = $this->client->request('GET', '/partes/nuevo');
        $token   = $crawler->filter('[name="_token"]')->first()->attr('value');

        $this->client->request('POST', '/partes/nuevo', [
            '_token'      => $token,
            'students'    => [],
            'behaviors'   => [$behavior->getId()->toRfc4122()],
            'description' => '<p>Test.</p>',
        ]);

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'estudiante');
    }

    public function testNewPostWithNoBehaviorsShowsError(): void
    {
        [$teacher, $centre, $group, $student] = $this->makeScenario();
        $this->loginAs($teacher, $centre);

        $crawler = $this->client->request('GET', '/partes/nuevo');
        $token   = $crawler->filter('[name="_token"]')->first()->attr('value');

        $pair = $student->getId()->toRfc4122() . '::' . $group->getId()->toRfc4122();

        $this->client->request('POST', '/partes/nuevo', [
            '_token'      => $token,
            'students'    => [$pair],
            'behaviors'   => [],
            'description' => '<p>Test.</p>',
        ]);

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'conducta');
    }

    public function testNewPostIgnoresGroupFromAnotherCentre(): void
    {
        [$teacher, $centre, , , $behavior] = $this->makeScenario();
        [, , $otherGroup, $otherStudent] = $this->makeScenario();
        $location = $this->makeLocation($centre);
        $this->loginAs($teacher, $centre);

        $crawler = $this->client->request('GET', '/partes/nuevo');
        $token   = $crawler->filter('[name="_token"]')->first()->attr('value');

        $pair = $otherStudent->getId()->toRfc4122() . '::' . $otherGroup->getId()->toRfc4122();

        $this->client->request('POST', '/partes/nuevo', [
            '_token'              => $token,
            'students'            => [$pair],
            'behaviors'           => [$behavior->getId()->toRfc4122()],
            'location_id'         => $location->getId()->toRfc4122(),
            'description'         => '<p>Test.</p>',
            'expelled_from_class' => '0',
        ]);

        // El par estudiante/grupo de otro centro se descarta: no se crea ningún
        // parte y se vuelve al formulario con un error.
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('main', 'Se ha quitado de la lista algún estudiante');

        $this->em->clear();
        self::assertCount(0, $this->em->getRepository(IncidentReport::class)->findAll());
    }

    public function testNewPostRejectsAStudentWhoIsNotInTheGroupWithoutRevealingTheirName(): void
    {
        [$teacher, $centre, $group, $student, $behavior] = $this->makeScenario();
        $foreign = (new Student(new PersonName('Zoraida', 'Ajena')))->setStudentId('NIE-AJENA');
        $this->persist($foreign);
        $location = $this->makeLocation($centre);
        $this->loginAs($teacher, $centre);
        $groupId = $group->getId()->toRfc4122();

        foreach (['otro centro' => $foreign->getId()->toRfc4122(), 'id mal formado' => 'no-es-un-id'] as $case => $studentId) {
            $token = $this->client->request('GET', '/partes/nuevo')->filter('[name="_token"]')->first()->attr('value');
            // Junto a otro válido: no se crea solo el de este, que pasaría inadvertido.
            $this->client->request('POST', '/partes/nuevo', [
                '_token'      => $token,
                'students'    => [$student->getId()->toRfc4122() . '::' . $groupId, $studentId . '::' . $groupId],
                'behaviors'   => [$behavior->getId()->toRfc4122()],
                'location_id' => $location->getId()->toRfc4122(),
                'description' => '<p>Test.</p>',
            ]);

            self::assertResponseIsSuccessful($case);
            $html = (string) $this->client->getResponse()->getContent();
            self::assertStringContainsString('Se ha quitado de la lista algún estudiante', $html, $case);
            self::assertStringContainsString($student->getId()->toRfc4122() . '::' . $groupId, $html, $case);
            self::assertStringNotContainsString('Zoraida', $html, $case);
        }

        $this->em->clear();
        self::assertCount(0, $this->em->getRepository(IncidentReport::class)->findAll());
    }

    public function testNewPostRejectsAFutureDate(): void
    {
        self::mockTime('2026-10-05 10:00:00');
        [$teacher, $centre, $group, $student, $behavior] = $this->makeScenario();
        $location = $this->makeLocation($centre);
        $this->loginAs($teacher, $centre);
        $token = $this->client->request('GET', '/partes/nuevo')->filter('[name="_token"]')->first()->attr('value');
        $post  = fn (string $at) => $this->client->request('POST', '/partes/nuevo', [
            '_token'      => $token,
            'students'    => [$student->getId()->toRfc4122() . '::' . $group->getId()->toRfc4122()],
            'behaviors'   => [$behavior->getId()->toRfc4122()],
            'location_id' => $location->getId()->toRfc4122(),
            'occurred_at' => $at,
            'description' => '<p>Test.</p>',
        ]);

        foreach (['2026-10-05T10:01' => 'posteriores a las actuales', '2027-10-05T09:00' => 'posteriores a las actuales', 'tomorrow' => 'no son válidas'] as $at => $message) {
            $post($at);
            self::assertResponseIsSuccessful($at);
            self::assertSelectorTextContains('main', $message);
        }
        self::assertCount(0, $this->em->getRepository(IncidentReport::class)->findAll());

        $post('2026-10-05T10:00');
        self::assertResponseRedirects();
        self::assertCount(1, $this->em->getRepository(IncidentReport::class)->findAll());
    }

    public function testNewPostWithInvalidCsrfIsDenied(): void
    {
        [$teacher, $centre] = $this->makeScenario();
        $this->loginAs($teacher, $centre);

        $this->client->request('POST', '/partes/nuevo', [
            '_token'      => 'invalid-token',
            'description' => '<p>Test.</p>',
        ]);

        self::assertResponseStatusCodeSame(403);
    }

    public function testNewGetShowsTeacherFieldToCentreAdmin(): void
    {
        [$teacher, $centre] = $this->makeScenario();
        $cadmin = $this->makeTeacher('cadmin.new.fields');
        $this->persist($cadmin);
        $centre->addAdmin($cadmin);
        $this->flush();
        $this->loginAs($cadmin, $centre);

        $this->client->request('GET', '/partes/nuevo');

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('select[name="registered_by"]');
    }

    public function testNewGetDoesNotPreselectAdminWhoIsNotATeacherInActiveYear(): void
    {
        // Un administrador de centro que no imparte clase en el curso activo
        // (no está en AcademicYear::teachers) ve el desplegable de docente
        // vacío en lugar de aparecer preseleccionado él mismo: si guardara el
        // parte sin tocar el campo, ese valor no sería un docente válido.
        [$teacher, $centre] = $this->makeScenario();
        $cadmin = $this->makeTeacher('cadmin.new.notateacher');
        $this->persist($cadmin);
        $centre->addAdmin($cadmin);
        $this->flush();
        $this->loginAs($cadmin, $centre);

        $crawler = $this->client->request('GET', '/partes/nuevo');

        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('select[name="registered_by"] option[selected]');
    }

    public function testNewPostAsAdminWithoutTeacherRoleWithoutChoosingTeacherShowsError(): void
    {
        // Si ese mismo administrador guarda el parte sin elegir un docente
        // (porque el campo ya no viene preseleccionado con su propio
        // usuario), debe ver el error de docente inválido en vez de crear el
        // parte con un registered_by inválido.
        [$teacher, $centre, $group, $student, $behavior] = $this->makeScenario();
        $cadmin = $this->makeTeacher('cadmin.new.notateacher.post');
        $this->persist($cadmin);
        $centre->addAdmin($cadmin);
        $location = $this->makeLocation($centre);
        $this->flush();
        $this->loginAs($cadmin, $centre);

        $crawler = $this->client->request('GET', '/partes/nuevo');
        $token   = $crawler->filter('[name="_token"]')->first()->attr('value');

        $studentPair = $student->getId()->toRfc4122() . '::' . $group->getId()->toRfc4122();

        $this->client->request('POST', '/partes/nuevo', [
            '_token'      => $token,
            'students'    => [$studentPair],
            'behaviors'   => [$behavior->getId()->toRfc4122()],
            'location_id' => $location->getId()->toRfc4122(),
            'occurred_at' => (new \DateTimeImmutable())->format('Y-m-d\TH:i'),
            'description' => '<p>Sin docente elegido.</p>',
        ]);

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'docente');

        $this->em->clear();
        self::assertCount(0, $this->em->getRepository(IncidentReport::class)->findAll());
    }

    public function testNewGetHidesTeacherFieldFromRegularTeacher(): void
    {
        [$teacher, $centre] = $this->makeScenario();
        $this->loginAs($teacher, $centre);

        $this->client->request('GET', '/partes/nuevo');

        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('select[name="registered_by"]');
    }

    public function testNewPostAsCentreAdminAssignsChosenTeacher(): void
    {
        [$teacher, $centre, $group, $student, $behavior] = $this->makeScenario();
        $year = $group->getCourse()->getAcademicYear();

        $cadmin     = $this->makeTeacher('cadmin.new.assign');
        $newTeacher = $this->makeTeacher('new.teacher.assign');
        $this->persist($cadmin, $newTeacher);
        $centre->addAdmin($cadmin);
        $year->addTeacher($newTeacher);
        $location = $this->makeLocation($centre);
        $this->flush();
        $this->loginAs($cadmin, $centre);

        $crawler = $this->client->request('GET', '/partes/nuevo');
        $token   = $crawler->filter('[name="_token"]')->first()->attr('value');

        $studentPair = $student->getId()->toRfc4122() . '::' . $group->getId()->toRfc4122();

        $this->client->request('POST', '/partes/nuevo', [
            '_token'        => $token,
            'students'      => [$studentPair],
            'behaviors'     => [$behavior->getId()->toRfc4122()],
            'location_id'   => $location->getId()->toRfc4122(),
            'occurred_at'   => (new \DateTimeImmutable())->format('Y-m-d\TH:i'),
            'description'   => '<p>Registrado por otro docente.</p>',
            'registered_by' => $newTeacher->getId()->toRfc4122(),
        ]);

        self::assertResponseRedirects();
        self::assertStringStartsWith('/partes/creados?ids=', (string) $this->client->getResponse()->headers->get('Location'));

        $this->em->clear();
        $reports = $this->em->getRepository(IncidentReport::class)->findAll();
        self::assertCount(1, $reports);
        self::assertSame($newTeacher->getId()->toRfc4122(), $reports[0]->getRegisteredBy()->getId()->toRfc4122());
    }

    public function testNewPostAsRegularTeacherCannotChooseTeacher(): void
    {
        [$teacher, $centre, $group, $student, $behavior] = $this->makeScenario();
        $otherTeacher = $this->makeTeacher('other.new.assign');
        $this->persist($otherTeacher);
        $group->getCourse()->getAcademicYear()->addTeacher($otherTeacher);
        $location = $this->makeLocation($centre);
        $this->flush();
        $this->loginAs($teacher, $centre);

        $crawler = $this->client->request('GET', '/partes/nuevo');
        $token   = $crawler->filter('[name="_token"]')->first()->attr('value');

        $studentPair = $student->getId()->toRfc4122() . '::' . $group->getId()->toRfc4122();

        $this->client->request('POST', '/partes/nuevo', [
            '_token'        => $token,
            'students'      => [$studentPair],
            'behaviors'     => [$behavior->getId()->toRfc4122()],
            'location_id'   => $location->getId()->toRfc4122(),
            'occurred_at'   => (new \DateTimeImmutable())->format('Y-m-d\TH:i'),
            'description'   => '<p>Intento de asignación.</p>',
            'registered_by' => $otherTeacher->getId()->toRfc4122(),
        ]);

        self::assertResponseRedirects();
        self::assertStringStartsWith('/partes/creados?ids=', (string) $this->client->getResponse()->headers->get('Location'));

        $this->em->clear();
        $reports = $this->em->getRepository(IncidentReport::class)->findAll();
        self::assertCount(1, $reports);
        self::assertSame($teacher->getId()->toRfc4122(), $reports[0]->getRegisteredBy()->getId()->toRfc4122());
    }

    public function testNewPostWithInvalidTeacherIdShowsError(): void
    {
        [$teacher, $centre, $group, $student, $behavior] = $this->makeScenario();
        $cadmin = $this->makeTeacher('cadmin.new.invalid');
        $this->persist($cadmin);
        $centre->addAdmin($cadmin);
        $this->flush();
        $this->loginAs($cadmin, $centre);

        $crawler = $this->client->request('GET', '/partes/nuevo');
        $token   = $crawler->filter('[name="_token"]')->first()->attr('value');

        $studentPair = $student->getId()->toRfc4122() . '::' . $group->getId()->toRfc4122();

        $this->client->request('POST', '/partes/nuevo', [
            '_token'        => $token,
            'students'      => [$studentPair],
            'behaviors'     => [$behavior->getId()->toRfc4122()],
            'occurred_at'   => (new \DateTimeImmutable())->format('Y-m-d\TH:i'),
            'description'   => '<p>Test.</p>',
            'registered_by' => '00000000-0000-0000-0000-000000000000',
        ]);

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'docente');
    }

    // ── show ──────────────────────────────────────────────────────────────────

    public function testShowIsAccessibleToCreator(): void
    {
        [$teacher, $centre, $group, $student, $behavior] = $this->makeScenario();
        $report = $this->makeReport($student, $group, $teacher, $behavior);
        $this->loginAs($teacher, $centre);

        $this->client->request('GET', '/partes/' . $report->getId()->toRfc4122());

        self::assertResponseIsSuccessful();
    }

    public function testShowDisplaysLocation(): void
    {
        [$teacher, $centre, $group, $student, $behavior] = $this->makeScenario();
        $location = $this->makeLocation($centre, 'Patio');
        $report   = $this->makeReport($student, $group, $teacher, $behavior);
        $report->setLocation($location);
        $this->flush();
        $this->loginAs($teacher, $centre);

        $this->client->request('GET', '/partes/' . $report->getId()->toRfc4122());

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'Patio');
    }

    public function testShowDisplaysNotifyButtonWhenPendingAndAuthorized(): void
    {
        [$teacher, $centre, $group, $student, $behavior] = $this->makeScenario();
        $report = $this->makeReport($student, $group, $teacher, $behavior);
        $this->loginAs($teacher, $centre);

        $crawler = $this->client->request('GET', '/partes/' . $report->getId()->toRfc4122());

        self::assertResponseIsSuccessful();
        // Un enlace es la pastilla de estado y el otro el botón de notificar añadido junto a Editar/Eliminar.
        self::assertSame(2, $crawler->filter('a[href="/notificaciones/partes/' . $report->getId()->toRfc4122() . '/registrar"]')->count());
    }

    public function testShowHidesNotifyButtonWhenAlreadyNotified(): void
    {
        [$teacher, $centre, $group, $student, $behavior] = $this->makeScenario();
        $report = $this->makeReport($student, $group, $teacher, $behavior);
        $this->notifyReport($report, $centre, $teacher);
        $this->loginAs($teacher, $centre);

        $crawler = $this->client->request('GET', '/partes/' . $report->getId()->toRfc4122());

        self::assertResponseIsSuccessful();
        self::assertSame(1, $crawler->filter('a[href="/notificaciones/partes/' . $report->getId()->toRfc4122() . '/registrar"]')->count());
    }

    public function testShowHidesNotifyButtonWhenPrescribed(): void
    {
        [$teacher, $centre, $group, $student, $behavior] = $this->makeScenario();
        $report = $this->makeReport($student, $group, $teacher, $behavior);
        $report->setPrescribedAt(new \DateTimeImmutable());
        $this->flush();
        $this->loginAs($teacher, $centre);

        $crawler = $this->client->request('GET', '/partes/' . $report->getId()->toRfc4122());

        self::assertResponseIsSuccessful();
        self::assertSame(1, $crawler->filter('a[href="/notificaciones/partes/' . $report->getId()->toRfc4122() . '/registrar"]')->count());
    }

    public function testShowIsDeniedToUnrelatedTeacher(): void
    {
        [$teacher, $centre, $group, $student, $behavior] = $this->makeScenario();
        $other  = $this->makeTeacher('other.teacher');
        $report = $this->makeReport($student, $group, $teacher, $behavior);
        $this->persist($other);
        $this->loginAs($other, $centre);

        $this->client->request('GET', '/partes/' . $report->getId()->toRfc4122());

        self::assertResponseStatusCodeSame(403);
    }

    public function testPdfIsAccessibleToCreatorAndReturnsAPdfDocument(): void
    {
        [$teacher, $centre, $group, $student, $behavior] = $this->makeScenario();
        $report = $this->makeReport($student, $group, $teacher, $behavior);
        $this->loginAs($teacher, $centre);

        $this->client->request('GET', '/partes/' . $report->getId()->toRfc4122() . '/pdf');

        self::assertResponseIsSuccessful();
        self::assertSame('application/pdf', $this->client->getResponse()->headers->get('Content-Type'));
        self::assertStringContainsString('inline', (string) $this->client->getResponse()->headers->get('Content-Disposition'));
        self::assertStringStartsWith('%PDF-', (string) $this->client->getResponse()->getContent());
    }

    public function testPdfUsesCustomisedHeaderSettings(): void
    {
        [$teacher, $centre, $group, $student, $behavior] = $this->makeScenario();
        $report = $this->makeReport($student, $group, $teacher, $behavior);

        $defs = $this->em->getRepository(SettingDefinition::class);
        $this->persist(
            (new GlobalSettingValue())
                ->setDefinition($defs->findOneBy(['key' => 'reports.document_header']))
                ->setValue('<table><tbody><tr><td style="border: none"><p><em>{student_name} — nº {report_nr}</em></p></td><td><p>{page}/{pages}</p></td></tr></tbody></table>'),
            (new GlobalSettingValue())
                ->setDefinition($defs->findOneBy(['key' => 'reports.document_header_margin']))
                ->setValue('40'),
        );

        $this->loginAs($teacher, $centre);

        $this->client->request('GET', '/partes/' . $report->getId()->toRfc4122() . '/pdf');

        self::assertResponseIsSuccessful();
        self::assertSame('application/pdf', $this->client->getResponse()->headers->get('Content-Type'));
        self::assertStringStartsWith('%PDF-', (string) $this->client->getResponse()->getContent());
    }

    public function testPdfUsesCustomFooterSetting(): void
    {
        [$teacher, $centre, $group, $student, $behavior] = $this->makeScenario();
        $report = $this->makeReport($student, $group, $teacher, $behavior);

        $defs = $this->em->getRepository(SettingDefinition::class);
        $this->persist(
            (new GlobalSettingValue())
                ->setDefinition($defs->findOneBy(['key' => 'reports.document_closing']))
                ->setValue('<p>Generado en {city} el {current_date}</p>'),
        );

        $this->loginAs($teacher, $centre);

        $this->client->request('GET', '/partes/' . $report->getId()->toRfc4122() . '/pdf');

        self::assertResponseIsSuccessful();
        self::assertSame('application/pdf', $this->client->getResponse()->headers->get('Content-Type'));
        self::assertStringStartsWith('%PDF-', (string) $this->client->getResponse()->getContent());
    }

    public function testPdfStillGeneratesWithCentrePdfTemplateConfigured(): void
    {
        [$teacher, $centre, $group, $student, $behavior] = $this->makeScenario();
        $report = $this->makeReport($student, $group, $teacher, $behavior);

        $defs = $this->em->getRepository(SettingDefinition::class);
        $file = new SettingFile('hash-incident-template', $this->makeSinglePagePdfBytes(), 'application/pdf', 100);
        $this->persist(
            $file,
            (new CentreSettingValue())
                ->setDefinition($defs->findOneBy(['key' => 'reports.incident_pdf_template']))
                ->setCentre($centre)
                ->setValue('membrete.pdf')
                ->setFile($file),
        );

        $this->loginAs($teacher, $centre);

        $this->client->request('GET', '/partes/' . $report->getId()->toRfc4122() . '/pdf');

        self::assertResponseIsSuccessful();
        self::assertSame('application/pdf', $this->client->getResponse()->headers->get('Content-Type'));
        self::assertStringStartsWith('%PDF-', (string) $this->client->getResponse()->getContent());
    }

    public function testPdfIsDeniedToUnrelatedTeacher(): void
    {
        [$teacher, $centre, $group, $student, $behavior] = $this->makeScenario();
        $other  = $this->makeTeacher('other.teacher');
        $report = $this->makeReport($student, $group, $teacher, $behavior);
        $this->persist($other);
        $this->loginAs($other, $centre);

        $this->client->request('GET', '/partes/' . $report->getId()->toRfc4122() . '/pdf');

        self::assertResponseStatusCodeSame(403);
    }

    public function testPdfStillGeneratesOnceReportIsNotified(): void
    {
        // Once notified to the family, the PDF drops the "draft" watermark
        // (see PdfRenderer::render's $draftWatermark param); this just guards
        // that the render itself keeps working on that code path.
        [$teacher, $centre, $group, $student, $behavior] = $this->makeScenario();
        $report = $this->makeReport($student, $group, $teacher, $behavior);
        $this->notifyReport($report, $centre, $teacher);
        $this->loginAs($teacher, $centre);

        $this->client->request('GET', '/partes/' . $report->getId()->toRfc4122() . '/pdf');

        self::assertResponseIsSuccessful();
        self::assertStringStartsWith('%PDF-', (string) $this->client->getResponse()->getContent());
    }

    public function testShowIsAccessibleToCentreAdmin(): void
    {
        [$teacher, $centre, $group, $student, $behavior] = $this->makeScenario();
        $cadmin = $this->makeTeacher('cadmin.show');
        $report = $this->makeReport($student, $group, $teacher, $behavior);
        $this->persist($cadmin);
        $centre->addAdmin($cadmin);
        $this->flush();
        $this->loginAs($cadmin, $centre);

        $this->client->request('GET', '/partes/' . $report->getId()->toRfc4122());

        self::assertResponseIsSuccessful();
    }

    public function testShowDisplaysCommunicationHistory(): void
    {
        [$teacher, $centre, $group, $student, $behavior] = $this->makeScenario();
        $report = $this->makeReport($student, $group, $teacher, $behavior);
        $method = (new CommunicationMethod())
            ->setEducationalCentre($centre)
            ->setName('Llamada telefónica')
            ->setPosition(0)
            ->setActive(true);
        $communication = Communication::forIncidentReport(
            $report, $method, $teacher, new \DateTimeImmutable(), CommunicationResult::Notified, 'Habló con la madre.',
        );
        $this->persist($report, $method, $communication);
        $this->loginAs($teacher, $centre);

        $this->client->request('GET', '/partes/' . $report->getId()->toRfc4122());

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'Llamada telefónica');
        self::assertSelectorTextContains('body', 'Habló con la madre.');
    }

    public function testShowWithoutCommunicationsDisplaysEmptyHistory(): void
    {
        [$teacher, $centre, $group, $student, $behavior] = $this->makeScenario();
        $report = $this->makeReport($student, $group, $teacher, $behavior);
        $this->persist($report);
        $this->loginAs($teacher, $centre);

        $this->client->request('GET', '/partes/' . $report->getId()->toRfc4122());

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'Todavía no se ha registrado ninguna comunicación.');
    }

    public function testShowReturns404ForNonExistentReport(): void
    {
        [$teacher, $centre] = $this->makeScenario();
        $this->loginAs($teacher, $centre);

        $this->client->request('GET', '/partes/00000000-0000-0000-0000-000000000000');

        self::assertResponseStatusCodeSame(404);
    }

    // ── observations ─────────────────────────────────────────────────────────

    public function testShowDisplaysObservations(): void
    {
        [$teacher, $centre, $group, $student, $behavior] = $this->makeScenario();
        $report      = $this->makeReport($student, $group, $teacher, $behavior);
        $observation = new IncidentReportObservation($report, $teacher, new \DateTimeImmutable(), '<p>Se calmó tras hablar con él.</p>');
        $this->persist($observation);
        $this->loginAs($teacher, $centre);

        $this->client->request('GET', '/partes/' . $report->getId()->toRfc4122());

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'Se calmó tras hablar con él.');
    }

    public function testShowWithoutObservationsDisplaysEmptyState(): void
    {
        [$teacher, $centre, $group, $student, $behavior] = $this->makeScenario();
        $report = $this->makeReport($student, $group, $teacher, $behavior);
        $this->loginAs($teacher, $centre);

        $this->client->request('GET', '/partes/' . $report->getId()->toRfc4122());

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'Todavía no se ha registrado ninguna observación.');
    }

    public function testAddObservationCreatesIt(): void
    {
        [$teacher, $centre, $group, $student, $behavior] = $this->makeScenario();
        $report = $this->makeReport($student, $group, $teacher, $behavior);
        $this->loginAs($teacher, $centre);

        $reportId = $report->getId()->toRfc4122();
        $crawler  = $this->client->request('GET', '/partes/' . $reportId);
        $token    = $crawler->filter('form[action$="/observaciones"] [name="_token"]')->first()->attr('value');

        $this->client->request('POST', '/partes/' . $reportId . '/observaciones', [
            '_token' => $token,
            'text'   => '<p>Nueva observación.</p>',
        ]);

        self::assertResponseRedirects('/partes/' . $reportId);

        $this->em->clear();
        $observations = $this->em->getRepository(IncidentReportObservation::class)->findAll();
        self::assertCount(1, $observations);
        self::assertSame('<p>Nueva observación.</p>', $observations[0]->getText());
        self::assertSame($teacher->getId()->toRfc4122(), $observations[0]->getRegisteredBy()->getId()->toRfc4122());
        self::assertEqualsWithDelta((new \DateTimeImmutable())->getTimestamp(), $observations[0]->getRegisteredAt()->getTimestamp(), 5);
    }

    public function testAddObservationIgnoresClientSuppliedRegisteredAt(): void
    {
        [$teacher, $centre, $group, $student, $behavior] = $this->makeScenario();
        $report = $this->makeReport($student, $group, $teacher, $behavior);
        $this->loginAs($teacher, $centre);

        $reportId = $report->getId()->toRfc4122();
        $crawler  = $this->client->request('GET', '/partes/' . $reportId);
        $token    = $crawler->filter('form[action$="/observaciones"] [name="_token"]')->first()->attr('value');

        $this->client->request('POST', '/partes/' . $reportId . '/observaciones', [
            '_token'        => $token,
            'registered_at' => '2000-01-01T00:00',
            'text'          => '<p>Nueva observación.</p>',
        ]);

        self::assertResponseRedirects('/partes/' . $reportId);

        $this->em->clear();
        $observations = $this->em->getRepository(IncidentReportObservation::class)->findAll();
        self::assertCount(1, $observations);
        self::assertEqualsWithDelta((new \DateTimeImmutable())->getTimestamp(), $observations[0]->getRegisteredAt()->getTimestamp(), 5);
    }

    public function testAddObservationWithEmptyTextShowsError(): void
    {
        [$teacher, $centre, $group, $student, $behavior] = $this->makeScenario();
        $report = $this->makeReport($student, $group, $teacher, $behavior);
        $this->loginAs($teacher, $centre);

        $reportId = $report->getId()->toRfc4122();
        $crawler  = $this->client->request('GET', '/partes/' . $reportId);
        $token    = $crawler->filter('form[action$="/observaciones"] [name="_token"]')->first()->attr('value');

        $this->client->request('POST', '/partes/' . $reportId . '/observaciones', [
            '_token' => $token,
            'text'   => '',
        ]);

        self::assertResponseRedirects('/partes/' . $reportId);

        $this->em->clear();
        self::assertCount(0, $this->em->getRepository(IncidentReportObservation::class)->findAll());
    }

    public function testAddObservationIsDeniedToUnrelatedTeacher(): void
    {
        [$teacher, $centre, $group, $student, $behavior] = $this->makeScenario();
        $other  = $this->makeTeacher('other.observation');
        $report = $this->makeReport($student, $group, $teacher, $behavior);
        $this->persist($other);
        $this->loginAs($other, $centre);

        $this->client->request('POST', '/partes/' . $report->getId()->toRfc4122() . '/observaciones', [
            '_token' => 'any-token',
            'text'   => '<p>Intento no autorizado.</p>',
        ]);

        self::assertResponseStatusCodeSame(403);
    }

    public function testAddObservationWithInvalidCsrfIsDenied(): void
    {
        [$teacher, $centre, $group, $student, $behavior] = $this->makeScenario();
        $report = $this->makeReport($student, $group, $teacher, $behavior);
        $this->loginAs($teacher, $centre);

        $this->client->request('POST', '/partes/' . $report->getId()->toRfc4122() . '/observaciones', [
            '_token' => 'invalid-token',
            'text'   => '<p>Test.</p>',
        ]);

        self::assertResponseStatusCodeSame(403);
    }

    public function testEditObservationGetIsAccessibleToOwnerWithinOneHour(): void
    {
        [$teacher, $centre, $group, $student, $behavior] = $this->makeScenario();
        $report      = $this->makeReport($student, $group, $teacher, $behavior);
        $observation = new IncidentReportObservation($report, $teacher, new \DateTimeImmutable(), '<p>Observación.</p>');
        $this->persist($observation);
        $this->loginAs($teacher, $centre);

        $this->client->request('GET', '/partes/' . $report->getId()->toRfc4122() . '/observaciones/' . $observation->getId()->toRfc4122() . '/editar');

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('form');
    }

    public function testEditObservationPostSavesChanges(): void
    {
        [$teacher, $centre, $group, $student, $behavior] = $this->makeScenario();
        $report       = $this->makeReport($student, $group, $teacher, $behavior);
        $registeredAt = new \DateTimeImmutable('-10 minutes');
        $observation  = new IncidentReportObservation($report, $teacher, $registeredAt, '<p>Observación.</p>');
        $this->persist($observation);
        $this->loginAs($teacher, $centre);

        $observationId = $observation->getId()->toRfc4122();
        $url           = '/partes/' . $report->getId()->toRfc4122() . '/observaciones/' . $observationId . '/editar';
        $crawler       = $this->client->request('GET', $url);
        $token         = $crawler->filter('[name="_token"]')->first()->attr('value');

        $this->client->request('POST', $url, [
            '_token'        => $token,
            'registered_at' => (new \DateTimeImmutable('+1 day'))->format('Y-m-d\TH:i'),
            'text'          => '<p>Observación corregida.</p>',
        ]);

        self::assertResponseRedirects('/partes/' . $report->getId()->toRfc4122());

        $this->em->clear();
        $updated = $this->em->find(IncidentReportObservation::class, $observation->getId());
        self::assertNotNull($updated);
        self::assertSame('<p>Observación corregida.</p>', $updated->getText());
        self::assertSame($registeredAt->format('Y-m-d H:i'), $updated->getRegisteredAt()->format('Y-m-d H:i'));
    }

    public function testEditObservationGetHidesDateFieldForNonAdmin(): void
    {
        [$teacher, $centre, $group, $student, $behavior] = $this->makeScenario();
        $report      = $this->makeReport($student, $group, $teacher, $behavior);
        $observation = new IncidentReportObservation($report, $teacher, new \DateTimeImmutable(), '<p>Observación.</p>');
        $this->persist($observation);
        $this->loginAs($teacher, $centre);

        $crawler = $this->client->request('GET', '/partes/' . $report->getId()->toRfc4122() . '/observaciones/' . $observation->getId()->toRfc4122() . '/editar');

        self::assertResponseIsSuccessful();
        self::assertCount(0, $crawler->filter('input[name="registered_at"]'));
    }

    public function testEditObservationPostAsCentreAdminCanChangeDate(): void
    {
        [$teacher, $centre, $group, $student, $behavior] = $this->makeScenario();
        $cadmin      = $this->makeTeacher('cadmin.edit.observation.date');
        $report      = $this->makeReport($student, $group, $teacher, $behavior);
        $createdAt   = new \DateTimeImmutable('-2 hours');
        $observation = new IncidentReportObservation($report, $teacher, new \DateTimeImmutable('-2 hours'), '<p>Observación antigua.</p>', $createdAt);
        $this->persist($cadmin, $observation);
        $centre->addAdmin($cadmin);
        $this->flush();
        $this->loginAs($cadmin, $centre);

        $observationId = $observation->getId()->toRfc4122();
        $url           = '/partes/' . $report->getId()->toRfc4122() . '/observaciones/' . $observationId . '/editar';
        $crawler       = $this->client->request('GET', $url);
        self::assertCount(1, $crawler->filter('input[name="registered_at"]'));
        $token = $crawler->filter('[name="_token"]')->first()->attr('value');

        $newRegisteredAt = new \DateTimeImmutable('-1 hour');
        $this->client->request('POST', $url, [
            '_token'        => $token,
            'registered_at' => $newRegisteredAt->format('Y-m-d\TH:i'),
            'text'          => '<p>Observación corregida por admin.</p>',
        ]);

        self::assertResponseRedirects('/partes/' . $report->getId()->toRfc4122());

        $this->em->clear();
        $updated = $this->em->find(IncidentReportObservation::class, $observation->getId());
        self::assertNotNull($updated);
        self::assertSame($newRegisteredAt->format('Y-m-d H:i'), $updated->getRegisteredAt()->format('Y-m-d H:i'));
    }

    public function testEditObservationIsDeniedToOwnerAfterOneHour(): void
    {
        [$teacher, $centre, $group, $student, $behavior] = $this->makeScenario();
        $report      = $this->makeReport($student, $group, $teacher, $behavior);
        $createdAt   = new \DateTimeImmutable('-2 hours');
        $observation = new IncidentReportObservation($report, $teacher, new \DateTimeImmutable(), '<p>Observación antigua.</p>', $createdAt);
        $this->persist($observation);
        $this->loginAs($teacher, $centre);

        $this->client->request('GET', '/partes/' . $report->getId()->toRfc4122() . '/observaciones/' . $observation->getId()->toRfc4122() . '/editar');

        self::assertResponseStatusCodeSame(403);
    }

    public function testEditObservationIsDeniedToNonOwningTeacher(): void
    {
        [$teacher, $centre, $group, $student, $behavior] = $this->makeScenario();
        $other       = $this->makeTeacher('other.edit.observation');
        $report      = $this->makeReport($student, $group, $teacher, $behavior);
        $observation = new IncidentReportObservation($report, $teacher, new \DateTimeImmutable(), '<p>Observación.</p>');
        $this->persist($other, $observation);
        $this->loginAs($other, $centre);

        $this->client->request('GET', '/partes/' . $report->getId()->toRfc4122() . '/observaciones/' . $observation->getId()->toRfc4122() . '/editar');

        self::assertResponseStatusCodeSame(403);
    }

    public function testEditObservationIsGrantedToCentreAdminRegardlessOfAge(): void
    {
        [$teacher, $centre, $group, $student, $behavior] = $this->makeScenario();
        $cadmin      = $this->makeTeacher('cadmin.edit.observation');
        $report      = $this->makeReport($student, $group, $teacher, $behavior);
        $createdAt   = new \DateTimeImmutable('-2 hours');
        $observation = new IncidentReportObservation($report, $teacher, new \DateTimeImmutable(), '<p>Observación antigua.</p>', $createdAt);
        $this->persist($cadmin, $observation);
        $centre->addAdmin($cadmin);
        $this->flush();
        $this->loginAs($cadmin, $centre);

        $this->client->request('GET', '/partes/' . $report->getId()->toRfc4122() . '/observaciones/' . $observation->getId()->toRfc4122() . '/editar');

        self::assertResponseIsSuccessful();
    }

    public function testDeleteObservationIsGrantedToOwnerWithinOneHour(): void
    {
        [$teacher, $centre, $group, $student, $behavior] = $this->makeScenario();
        $report      = $this->makeReport($student, $group, $teacher, $behavior);
        $observation = new IncidentReportObservation($report, $teacher, new \DateTimeImmutable(), '<p>Observación.</p>');
        $this->persist($observation);
        $this->loginAs($teacher, $centre);

        $observationId = $observation->getId()->toRfc4122();
        $crawler       = $this->client->request('GET', '/partes/' . $report->getId()->toRfc4122());
        $token         = $crawler->filter('form[action$="/observaciones/' . $observationId . '/eliminar"] [name="_token"]')->first()->attr('value');

        $this->client->request('POST', '/partes/' . $report->getId()->toRfc4122() . '/observaciones/' . $observationId . '/eliminar', [
            '_token' => $token,
        ]);

        self::assertResponseRedirects('/partes/' . $report->getId()->toRfc4122());

        $this->em->clear();
        self::assertNull($this->em->find(IncidentReportObservation::class, $observation->getId()));
    }

    public function testDeleteObservationIsDeniedToOwnerAfterOneHour(): void
    {
        [$teacher, $centre, $group, $student, $behavior] = $this->makeScenario();
        $report      = $this->makeReport($student, $group, $teacher, $behavior);
        $createdAt   = new \DateTimeImmutable('-2 hours');
        $observation = new IncidentReportObservation($report, $teacher, new \DateTimeImmutable(), '<p>Observación antigua.</p>', $createdAt);
        $this->persist($observation);
        $this->loginAs($teacher, $centre);

        $this->client->request('POST', '/partes/' . $report->getId()->toRfc4122() . '/observaciones/' . $observation->getId()->toRfc4122() . '/eliminar', [
            '_token' => 'any-token',
        ]);

        self::assertResponseStatusCodeSame(403);
    }

    public function testDeleteObservationIsGrantedToCentreAdminRegardlessOfAge(): void
    {
        [$teacher, $centre, $group, $student, $behavior] = $this->makeScenario();
        $cadmin      = $this->makeTeacher('cadmin.delete.observation');
        $report      = $this->makeReport($student, $group, $teacher, $behavior);
        $createdAt   = new \DateTimeImmutable('-2 hours');
        $observation = new IncidentReportObservation($report, $teacher, new \DateTimeImmutable(), '<p>Observación antigua.</p>', $createdAt);
        $this->persist($cadmin, $observation);
        $centre->addAdmin($cadmin);
        $this->flush();
        $this->loginAs($cadmin, $centre);

        $observationId = $observation->getId()->toRfc4122();
        $crawler       = $this->client->request('GET', '/partes/' . $report->getId()->toRfc4122());
        $token         = $crawler->filter('form[action$="/observaciones/' . $observationId . '/eliminar"] [name="_token"]')->first()->attr('value');

        $this->client->request('POST', '/partes/' . $report->getId()->toRfc4122() . '/observaciones/' . $observationId . '/eliminar', [
            '_token' => $token,
        ]);

        self::assertResponseRedirects('/partes/' . $report->getId()->toRfc4122());

        $this->em->clear();
        self::assertNull($this->em->find(IncidentReportObservation::class, $observation->getId()));
    }

    public function testDeleteObservationIsDeniedToNonOwningTeacher(): void
    {
        [$teacher, $centre, $group, $student, $behavior] = $this->makeScenario();
        $other       = $this->makeTeacher('other.delete.observation');
        $report      = $this->makeReport($student, $group, $teacher, $behavior);
        $observation = new IncidentReportObservation($report, $teacher, new \DateTimeImmutable(), '<p>Observación.</p>');
        $this->persist($other, $observation);
        $this->loginAs($other, $centre);

        $this->client->request('POST', '/partes/' . $report->getId()->toRfc4122() . '/observaciones/' . $observation->getId()->toRfc4122() . '/eliminar', [
            '_token' => 'any-token',
        ]);

        self::assertResponseStatusCodeSame(403);
    }

    // ── edit ──────────────────────────────────────────────────────────────────

    public function testEditGetIsAccessibleToCreator(): void
    {
        [$teacher, $centre, $group, $student, $behavior] = $this->makeScenario();
        $report = $this->makeReport($student, $group, $teacher, $behavior);
        $this->loginAs($teacher, $centre);

        $this->client->request('GET', '/partes/' . $report->getId()->toRfc4122() . '/editar');

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('form');
    }

    public function testEditGetIsDeniedToUnrelatedTeacher(): void
    {
        [$teacher, $centre, $group, $student, $behavior] = $this->makeScenario();
        $other  = $this->makeTeacher('other.edit');
        $report = $this->makeReport($student, $group, $teacher, $behavior);
        $this->persist($other);
        $this->loginAs($other, $centre);

        $this->client->request('GET', '/partes/' . $report->getId()->toRfc4122() . '/editar');

        self::assertResponseStatusCodeSame(403);
    }

    public function testEditGetIsDeniedToCreatorOnceNotified(): void
    {
        [$teacher, $centre, $group, $student, $behavior] = $this->makeScenario();
        $report = $this->makeReport($student, $group, $teacher, $behavior);
        $this->notifyReport($report, $centre, $teacher);
        $this->loginAs($teacher, $centre);

        $this->client->request('GET', '/partes/' . $report->getId()->toRfc4122() . '/editar');

        self::assertResponseStatusCodeSame(403);
    }

    public function testEditGetIsAccessibleToCentreAdminOnceNotified(): void
    {
        [$teacher, $centre, $group, $student, $behavior] = $this->makeScenario();
        $cadmin = $this->makeTeacher('cadmin.edit.notified');
        $report = $this->makeReport($student, $group, $teacher, $behavior);
        $this->persist($cadmin);
        $centre->addAdmin($cadmin);
        $this->flush();
        $this->notifyReport($report, $centre, $teacher);
        $this->loginAs($cadmin, $centre);

        $this->client->request('GET', '/partes/' . $report->getId()->toRfc4122() . '/editar');

        self::assertResponseIsSuccessful();
    }

    public function testAddObservationIsAllowedToCreatorOnceReportIsNotified(): void
    {
        [$teacher, $centre, $group, $student, $behavior] = $this->makeScenario();
        $report = $this->makeReport($student, $group, $teacher, $behavior);
        $this->notifyReport($report, $centre, $teacher);
        $this->loginAs($teacher, $centre);

        $reportId = $report->getId()->toRfc4122();
        $crawler  = $this->client->request('GET', '/partes/' . $reportId);
        $token    = $crawler->filter('form[action$="/observaciones"] [name="_token"]')->first()->attr('value');

        $this->client->request('POST', '/partes/' . $reportId . '/observaciones', [
            '_token'        => $token,
            'registered_at' => (new \DateTimeImmutable())->format('Y-m-d\TH:i'),
            'text'          => '<p>Observación tras la notificación.</p>',
        ]);

        self::assertResponseRedirects('/partes/' . $reportId);

        $this->em->clear();
        self::assertCount(1, $this->em->getRepository(IncidentReportObservation::class)->findAll());
    }

    public function testEditPostSavesChanges(): void
    {
        [$teacher, $centre, $group, $student, $behavior] = $this->makeScenario();
        $report   = $this->makeReport($student, $group, $teacher, $behavior);
        $location = $this->makeLocation($centre);
        $this->loginAs($teacher, $centre);

        $reportId = $report->getId()->toRfc4122();
        $crawler  = $this->client->request('GET', '/partes/' . $reportId . '/editar');
        $token    = $crawler->filter('[name="_token"]')->first()->attr('value');

        $this->client->request('POST', '/partes/' . $reportId . '/editar', [
            '_token'      => $token,
            'behaviors'   => [$behavior->getId()->toRfc4122()],
            'location_id' => $location->getId()->toRfc4122(),
            'occurred_at' => (new \DateTimeImmutable())->format('Y-m-d\TH:i'),
            'description' => '<p>Descripción actualizada.</p>',
        ]);

        self::assertResponseRedirects('/partes/' . $reportId);

        $this->em->clear();
        $updated = $this->em->find(IncidentReport::class, $report->getId());
        self::assertNotNull($updated);
        self::assertSame('<p>Descripción actualizada.</p>', $updated->getDescription());
    }

    /** Si no se puede guardar, el formulario vuelve con lo que se había escrito, no con lo guardado (igual que al crearlo). */
    public function testEditPostThatFailsValidationKeepsWhatWasTyped(): void
    {
        [$teacher, $centre, $group, $student, $behavior] = $this->makeScenario();
        $report   = $this->makeReport($student, $group, $teacher, $behavior);
        $location = $this->makeLocation($centre);
        $this->loginAs($teacher, $centre);

        $reportId = $report->getId()->toRfc4122();
        $crawler  = $this->client->request('GET', '/partes/' . $reportId . '/editar');
        $token    = $crawler->filter('[name="_token"]')->first()->attr('value');

        // Sin conductas: no se puede guardar.
        $crawler = $this->client->request('POST', '/partes/' . $reportId . '/editar', [
            '_token'              => $token,
            'location_id'         => $location->getId()->toRfc4122(),
            'occurred_at'         => '2026-10-05T09:15',
            'description'         => '<p>Texto nuevo que no debe perderse</p>',
            'expelled_from_class' => 'yes',
            'assigned_tasks'      => 'Ejercicios del tema 3',
        ]);

        self::assertResponseIsSuccessful();
        self::assertSame('2026-10-05T09:15', $crawler->filter('#occurred_at')->attr('value'));
        self::assertStringContainsString('Texto nuevo que no debe perderse', (string) $crawler->filter('[name="description"]')->text(''));
        self::assertSame('Ejercicios del tema 3', trim($crawler->filter('#assigned_tasks')->text('')));
        self::assertCount(0, $crawler->filter('input[name="behaviors[]"][checked]'), 'La conducta que se desmarcó sigue desmarcada.');
    }

    public function testEditGetShowsReassignFieldsToCentreAdmin(): void
    {
        [$teacher, $centre, $group, $student, $behavior] = $this->makeScenario();
        $cadmin = $this->makeTeacher('cadmin.edit.fields');
        $report = $this->makeReport($student, $group, $teacher, $behavior);
        $this->persist($cadmin);
        $centre->addAdmin($cadmin);
        $this->flush();
        $this->loginAs($cadmin, $centre);

        $this->client->request('GET', '/partes/' . $report->getId()->toRfc4122() . '/editar');

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('select[name="registered_by"]');
        self::assertSelectorExists('select[name="student_group"]');
    }

    public function testEditGetHidesReassignFieldsFromCreator(): void
    {
        [$teacher, $centre, $group, $student, $behavior] = $this->makeScenario();
        $report = $this->makeReport($student, $group, $teacher, $behavior);
        $this->loginAs($teacher, $centre);

        $this->client->request('GET', '/partes/' . $report->getId()->toRfc4122() . '/editar');

        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('select[name="registered_by"]');
        self::assertSelectorNotExists('select[name="student_group"]');
    }

    public function testEditPostAsCentreAdminReassignsTeacherAndStudent(): void
    {
        [$teacher, $centre, $group, $student, $behavior] = $this->makeScenario();
        $year = $group->getCourse()->getAcademicYear();

        $cadmin      = $this->makeTeacher('cadmin.reassign');
        $newTeacher  = $this->makeTeacher('new.teacher.reassign');
        $newStudent  = (new \App\Entity\Student(new PersonName('Marta', 'Ruiz')))->setStudentId('NIE-REASSIGN');
        $this->persist($cadmin, $newTeacher, $newStudent);
        $centre->addAdmin($cadmin);
        $year->addTeacher($newTeacher);
        $newStudent->addGroup($group);
        $this->flush();

        $report   = $this->makeReport($student, $group, $teacher, $behavior);
        $location = $this->makeLocation($centre);
        $this->loginAs($cadmin, $centre);

        $reportId = $report->getId()->toRfc4122();
        $crawler  = $this->client->request('GET', '/partes/' . $reportId . '/editar');
        $token    = $crawler->filter('[name="_token"]')->first()->attr('value');

        $this->client->request('POST', '/partes/' . $reportId . '/editar', [
            '_token'        => $token,
            'behaviors'     => [$behavior->getId()->toRfc4122()],
            'location_id'   => $location->getId()->toRfc4122(),
            'occurred_at'   => (new \DateTimeImmutable())->format('Y-m-d\TH:i'),
            'description'   => '<p>Reasignado.</p>',
            'registered_by' => $newTeacher->getId()->toRfc4122(),
            'student_group' => $newStudent->getId()->toRfc4122() . '::' . $group->getId()->toRfc4122(),
        ]);

        self::assertResponseRedirects('/partes/' . $reportId);

        $this->em->clear();
        $updated = $this->em->find(IncidentReport::class, $report->getId());
        self::assertNotNull($updated);
        self::assertSame($newTeacher->getId()->toRfc4122(), $updated->getRegisteredBy()->getId()->toRfc4122());
        self::assertSame($newStudent->getId()->toRfc4122(), $updated->getStudent()->getId()->toRfc4122());
    }

    public function testEditPostAsCreatorCannotReassignTeacher(): void
    {
        [$teacher, $centre, $group, $student, $behavior] = $this->makeScenario();
        $otherTeacher = $this->makeTeacher('other.attempt.reassign');
        $this->persist($otherTeacher);
        $group->getCourse()->getAcademicYear()->addTeacher($otherTeacher);
        $this->flush();

        $report   = $this->makeReport($student, $group, $teacher, $behavior);
        $location = $this->makeLocation($centre);
        $this->loginAs($teacher, $centre);

        $reportId = $report->getId()->toRfc4122();
        $crawler  = $this->client->request('GET', '/partes/' . $reportId . '/editar');
        $token    = $crawler->filter('[name="_token"]')->first()->attr('value');

        $this->client->request('POST', '/partes/' . $reportId . '/editar', [
            '_token'        => $token,
            'behaviors'     => [$behavior->getId()->toRfc4122()],
            'location_id'   => $location->getId()->toRfc4122(),
            'occurred_at'   => (new \DateTimeImmutable())->format('Y-m-d\TH:i'),
            'description'   => '<p>Intento de reasignación.</p>',
            'registered_by' => $otherTeacher->getId()->toRfc4122(),
        ]);

        self::assertResponseRedirects('/partes/' . $reportId);

        $this->em->clear();
        $updated = $this->em->find(IncidentReport::class, $report->getId());
        self::assertNotNull($updated);
        self::assertSame($teacher->getId()->toRfc4122(), $updated->getRegisteredBy()->getId()->toRfc4122());
    }

    public function testEditPostWithInvalidTeacherIdShowsError(): void
    {
        [$teacher, $centre, $group, $student, $behavior] = $this->makeScenario();
        $cadmin = $this->makeTeacher('cadmin.invalid.teacher');
        $this->persist($cadmin);
        $centre->addAdmin($cadmin);
        $this->flush();

        $report   = $this->makeReport($student, $group, $teacher, $behavior);
        $this->loginAs($cadmin, $centre);

        $reportId = $report->getId()->toRfc4122();
        $crawler  = $this->client->request('GET', '/partes/' . $reportId . '/editar');
        $token    = $crawler->filter('[name="_token"]')->first()->attr('value');

        $this->client->request('POST', '/partes/' . $reportId . '/editar', [
            '_token'        => $token,
            'behaviors'     => [$behavior->getId()->toRfc4122()],
            'occurred_at'   => (new \DateTimeImmutable())->format('Y-m-d\TH:i'),
            'description'   => '<p>Test.</p>',
            'registered_by' => '00000000-0000-0000-0000-000000000000',
            'student_group' => $student->getId()->toRfc4122() . '::' . $group->getId()->toRfc4122(),
        ]);

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'docente');
    }

    // ── delete ────────────────────────────────────────────────────────────────

    public function testDeleteIsDeniedToCreator(): void
    {
        [$teacher, $centre, $group, $student, $behavior] = $this->makeScenario();
        $report = $this->makeReport($student, $group, $teacher, $behavior);
        $this->loginAs($teacher, $centre);

        $reportId = $report->getId()->toRfc4122();
        $crawler  = $this->client->request('GET', '/partes/' . $reportId);
        // The delete form is only shown to admins; use a raw POST to confirm denial
        $this->client->request('POST', '/partes/' . $reportId . '/eliminar', [
            '_token' => 'any-token',
        ]);

        self::assertResponseStatusCodeSame(403);
    }

    public function testDeleteIsGrantedToCentreAdmin(): void
    {
        [$teacher, $centre, $group, $student, $behavior] = $this->makeScenario();
        $cadmin = $this->makeTeacher('cadmin.delete');
        $report = $this->makeReport($student, $group, $teacher, $behavior);
        $this->persist($cadmin);
        $centre->addAdmin($cadmin);
        $this->flush();
        $this->loginAs($cadmin, $centre);

        $reportId = $report->getId()->toRfc4122();
        $crawler  = $this->client->request('GET', '/partes/' . $reportId);
        $token    = $crawler->filter('form[action$="/eliminar"] [name="_token"]')->first()->attr('value');

        $this->client->request('POST', '/partes/' . $reportId . '/eliminar', [
            '_token' => $token,
        ]);

        self::assertResponseRedirects('/partes');

        $this->em->clear();
        self::assertNull($this->em->find(IncidentReport::class, $report->getId()));
    }

    public function testNewPreloadsStudentFromQueryParams(): void
    {
        [$teacher, $centre, $group, $student] = $this->makeScenario();
        $group->addStudent($student);
        $this->flush();
        $this->loginAs($teacher, $centre);

        $this->client->request('GET', '/partes/nuevo', [
            'studentId' => $student->getId()->toRfc4122(),
            'groupId'   => $group->getId()->toRfc4122(),
        ]);

        self::assertResponseIsSuccessful();
        self::assertStringContainsString(
            $student->getId()->toRfc4122() . '::' . $group->getId()->toRfc4122(),
            (string) $this->client->getResponse()->getContent(),
        );
    }

    public function testSavingAReportKeepsItsDeactivatedBehaviors(): void
    {
        [$teacher, $centre, $group, $student, $behavior] = $this->makeScenario();
        $retired = (new IncidentBehavior())
            ->setEducationalCentre($centre)
            ->setCategory($behavior->getCategory())
            ->setName('Conducta retirada')
            ->setPosition(1)
            ->setActive(false);
        $this->persist($retired);
        $report = $this->makeReport($student, $group, $teacher, $behavior);
        $report->addBehavior($retired)->setLocation($this->makeLocation($centre));
        $this->flush();
        $this->loginAs($teacher, $centre);

        $url = '/partes/' . $report->getId()->toRfc4122() . '/editar';
        $this->em->clear();
        $crawler = $this->client->request('GET', $url);
        $values  = $crawler->filter('[name="description"]')->closest('form')?->form(null, 'POST')->getPhpValues() ?? [];
        $values['location_id'] = $report->getLocation()?->getId()->toRfc4122();
        $this->client->request('POST', $url, $values);

        self::assertResponseRedirects();
        $this->em->clear();
        self::assertCount(2, $this->em->find(IncidentReport::class, $report->getId())?->getBehaviors() ?? []);
    }

    public function testEditingAcceptsTheStudentItHadButNotAnotherOutsideTheGroup(): void
    {
        [$admin, $centre, $group, $student, $behavior] = $this->makeScenario();
        $centre->addAdmin($admin);
        $group->getAcademicYear()->addTeacher($admin);
        $foreign = (new Student(new PersonName('Zoraida', 'Ajena')))->setStudentId('NIE-AJENA');
        $this->persist($foreign);
        // Una fecha futura guardada antes de comprobarlo: se puede editar el resto sin tocarla.
        $report = $this->makeReport($student, $group, $admin, $behavior)->setLocation($this->makeLocation($centre))->setOccurredAt(new \DateTimeImmutable('2099-01-01 09:00:30'));
        $student->removeGroup($group);
        $this->flush();
        $this->loginAs($admin, $centre);

        $url    = '/partes/' . $report->getId()->toRfc4122() . '/editar';
        $token  = $this->client->request('GET', $url)->filter('[name="_token"]')->first()->attr('value');
        $values = [
            '_token'        => $token,
            'behaviors'     => [$behavior->getId()->toRfc4122()],
            'location_id'   => $report->getLocation()?->getId()->toRfc4122(),
            'occurred_at'   => '2099-01-01T09:00',
            'description'   => '<p>Corregido.</p>',
            'registered_by' => $admin->getId()->toRfc4122(),
        ];

        foreach ([$foreign->getId()->toRfc4122(), 'no-es-un-id'] as $studentId) {
            $this->client->request('POST', $url, $values + ['student_group' => $studentId . '::' . $group->getId()->toRfc4122()]);
            self::assertResponseIsSuccessful();
            self::assertSelectorTextContains('main', 'El estudiante seleccionado no es válido.');
        }

        $this->client->request('POST', $url, $values + ['student_group' => $student->getId()->toRfc4122() . '::' . $group->getId()->toRfc4122()]);
        self::assertResponseRedirects();
        $this->em->clear();
        self::assertSame('<p>Corregido.</p>', $this->em->find(IncidentReport::class, $report->getId())?->getDescription());
    }

    // ── helpers ──────────────────────────────────────────────────────────────

    /** Genera un PDF de una sola página válido, para usar como plantilla de fondo en los tests. */
    private function makeSinglePagePdfBytes(): string
    {
        $mpdf = new Mpdf(['tempDir' => sys_get_temp_dir()]);
        $mpdf->WriteHTML('<p>Membrete de prueba</p>');
        $content = $mpdf->Output('', Destination::STRING_RETURN);
        \assert(is_string($content));

        return $content;
    }

    /**
     * @return array{0: Teacher, 1: EducationalCentre, 2: Group, 3: Student, 4: IncidentBehavior}
     */
    private function makeScenario(): array
    {
        $suffix    = (string) ++self::$scenarioCounter;
        $teacher   = $this->makeTeacher('teacher.' . uniqid('', false) . $suffix);
        $centre    = (new EducationalCentre())->setCode('4' . str_pad($suffix, 7, '0', STR_PAD_LEFT))->setName('IES Test')->setCity('Sevilla');
        $year      = (new AcademicYear())->setName('2025-2026')->setEducationalCentre($centre);
        $course    = (new Course())->setName('DAW')->setAcademicYear($year);
        $group     = (new Group())->setName('1ºA')->setCourse($course);
        $student   = (new Student(new PersonName('Ana', 'García')))->setStudentId('NIE-' . uniqid('', false))->addGroup($group);
        $category  = (new \App\Entity\IncidentBehaviorCategory())
            ->setEducationalCentre($centre)
            ->setName('Contrarias')
            ->setSerious(false)
            ->setPosition(0);
        $behavior  = (new IncidentBehavior())
            ->setEducationalCentre($centre)
            ->setCategory($category)
            ->setName('Perturbación del normal desarrollo de las actividades')
            ->setPosition(0)
            ->setActive(true);

        $centre->setActiveAcademicYear($year);
        $this->persist($teacher, $centre, $year, $course, $group, $student, $category, $behavior);

        return [$teacher, $centre, $group, $student, $behavior];
    }

    private function makeTeacher(string $username): Teacher
    {
        return (new Teacher(new PersonName('Test', 'Teacher')))->setUsername($username);
    }

    private function makeLocation(EducationalCentre $centre, string $name = 'Aula'): LocationOption
    {
        $category = (new LocationOptionCategory())
            ->setEducationalCentre($centre)
            ->setName('General')
            ->setPosition(0);
        $this->persist($category);

        $location = (new LocationOption())
            ->setEducationalCentre($centre)
            ->setCategory($category)
            ->setName($name)
            ->setPosition(0)
            ->setActive(true);
        $this->persist($location);

        return $location;
    }

    private function makeReport(
        Student $student,
        Group $group,
        Teacher $creator,
        IncidentBehavior $behavior,
    ): IncidentReport {
        $academicYear = $group->getCourse()->getAcademicYear();

        $report = (new IncidentReport())
            ->setAcademicYear($academicYear)
            ->setNumber(++$this->nextReportNumber)
            ->setStudent($student)
            ->setGroup($group)
            ->setRegisteredBy($creator)
            ->setOccurredAt(new \DateTimeImmutable())
            ->setDescription('<p>Test.</p>')
            ->setExpelledFromClass(false);
        $report->addBehavior($behavior);

        $this->persist($report);

        return $report;
    }

    private function notifySanction(\App\Entity\Sanction $sanction, EducationalCentre $centre, Teacher $teacher): void
    {
        $method = (new CommunicationMethod())
            ->setEducationalCentre($centre)
            ->setName('Llamada telefónica')
            ->setPosition(0)
            ->setActive(true);
        $communication = Communication::forSanction(
            $sanction, $method, $teacher, new \DateTimeImmutable(), CommunicationResult::Notified,
        );
        $this->persist($method, $communication);

        $sanction->setNotifiedCommunication($communication);
        $this->flush();
    }

    private function notifyReport(IncidentReport $report, EducationalCentre $centre, Teacher $teacher): void
    {
        $method = (new CommunicationMethod())
            ->setEducationalCentre($centre)
            ->setName('Llamada telefónica')
            ->setPosition(0)
            ->setActive(true);
        $communication = Communication::forIncidentReport(
            $report, $method, $teacher, new \DateTimeImmutable(), CommunicationResult::Notified,
        );
        $this->persist($method, $communication);

        $report->setNotifiedCommunication($communication);
        $this->flush();
    }
}
