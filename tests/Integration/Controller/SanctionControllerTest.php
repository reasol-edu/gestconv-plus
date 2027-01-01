<?php

declare(strict_types=1);

namespace App\Tests\Integration\Controller;

use App\Entity\AcademicYear;
use App\Entity\CentreSettingValue;
use App\Entity\Communication;
use App\Entity\CommunicationMethod;
use App\Entity\CommunicationResult;
use App\Entity\EmailDigestItem;
use App\Entity\EducationalCentre;
use App\Entity\GlobalSettingValue;
use App\Entity\Group;
use App\Entity\IncidentBehavior;
use App\Entity\IncidentBehaviorCategory;
use App\Entity\IncidentReport;
use App\Entity\IncidentReportObservation;
use App\Entity\PersonName;
use App\Entity\Course;
use App\Entity\GroupTeacher;
use App\Entity\Sanction;
use App\Entity\SanctionMeasure;
use App\Entity\SanctionMeasureCategory;
use App\Entity\SanctionTask;
use App\Entity\SettingDefinition;
use App\Entity\SettingFile;
use App\Entity\Student;
use App\Entity\Teacher;
use App\Entity\TeacherSubstitution;
use Mpdf\Mpdf;
use Mpdf\Output\Destination;
use App\Tests\Integration\ControllerTestCase;
use Symfony\UX\LiveComponent\Test\InteractsWithLiveComponents;

class SanctionControllerTest extends ControllerTestCase
{
    use InteractsWithLiveComponents;


    private int $nextReportNumber = 0;
    private static int $scenarioCounter = 0;

    // ── index ─────────────────────────────────────────────────────────────────

    public function testIndexIsAccessibleToAnyTeacher(): void
    {
        [$teacher, $centre] = $this->makeScenario();
        $this->loginAs($teacher, $centre);

        $this->client->request('GET', '/sanciones');

        self::assertResponseIsSuccessful();
    }

    public function testIndexQueryCountDoesNotGrowWithTheNumberOfSanctions(): void
    {
        [$admin, $centre, $group, $student, $behavior, $measure] = $this->makeScenario();
        $ids = [$admin->getId(), $student->getId(), $group->getId(), $behavior->getId(), $measure->getId()];
        // Tras clear() las entidades capturadas quedan desacopladas: se vuelven a obtener por id.
        $addSanction = function () use ($ids): void {
            $admin    = $this->em->find(Teacher::class, $ids[0]);
            $student  = $this->em->find(Student::class, $ids[1]);
            $group    = $this->em->find(Group::class, $ids[2]);
            $behavior = $this->em->find(IncidentBehavior::class, $ids[3]);
            $measure  = $this->em->find(SanctionMeasure::class, $ids[4]);
            \assert($admin instanceof Teacher && $student instanceof Student && $group instanceof Group && $behavior instanceof IncidentBehavior && $measure instanceof SanctionMeasure);
            $sanction = $this->makeSanction($admin, $student, $group, [$this->makeReport($student, $group, $behavior, $admin)]);
            $sanction->addMeasure($measure);
            $this->flush();
        };
        $addSanction();
        $this->loginAs($admin, $centre);

        $countQueries = function (): int {
            $this->em->clear();
            $this->client->enableProfiler();
            $this->client->request('GET', '/sanciones');
            self::assertResponseIsSuccessful();
            $profile = $this->client->getProfile();
            self::assertNotFalse($profile);
            /** @var \Symfony\Bridge\Doctrine\DataCollector\DoctrineDataCollector $db */
            $db = $profile->getCollector('db');

            return $db->getQueryCount();
        };

        $withOne = $countQueries();
        for ($i = 0; $i < 6; $i++) {
            $addSanction();
        }
        $withSeven = $countQueries();

        self::assertLessThanOrEqual($withOne, $withSeven, 'El listado ejecuta consultas por cada sanción (N+1).');
    }

    public function testShowQueryCountDoesNotGrowWithTheNumberOfTasksAndReports(): void
    {
        [$admin, $centre, $group, $student, $behavior] = $this->makeScenario();
        $ids      = [$admin->getId(), $student->getId(), $group->getId(), $behavior->getId()];
        $sanction = $this->makeSanction($admin, $student, $group);
        $sanctionId = $sanction->getId();
        $this->loginAs($admin, $centre);

        $addTaskAndReport = function (int $n) use ($ids, $sanctionId): void {
            $group    = $this->em->find(Group::class, $ids[2]);
            $teacher  = $this->makeTeacher('show.n1.' . $n);
            $this->persist($teacher);
            $group->addTeacher($teacher, 'Materia ' . $n);
            $this->flush();
            $groupTeacher = $group->getTeacherAssignments()->last();
            $sanction     = $this->em->find(Sanction::class, $sanctionId);
            $this->persist(new SanctionTask($sanction, $groupTeacher));

            $admin    = $this->em->find(Teacher::class, $ids[0]);
            $student  = $this->em->find(Student::class, $ids[1]);
            $behavior = $this->em->find(IncidentBehavior::class, $ids[3]);
            $report   = $this->makeReport($student, $group, $behavior, $admin);
            $report->setSanction($sanction);
            $this->flush();
        };

        $addTaskAndReport(1);
        $url     = '/sanciones/' . $sanctionId->toRfc4122();
        $withOne = $this->countQueries($url);
        for ($i = 2; $i <= 5; ++$i) {
            $addTaskAndReport($i);
        }
        $withFive = $this->countQueries($url);

        self::assertLessThanOrEqual($withOne, $withFive, 'La ficha ejecuta consultas por cada tarea o parte (N+1).');
    }

    public function testIndexPendingTasksOnlyQueryParamPreChecksFilterAndFiltersList(): void
    {
        [$admin, $centre, $group, $student] = $this->makeScenario();
        $teacher = $this->makeTeacher('pending.tasks.query');
        $this->persist($teacher);
        $group->addTeacher($teacher, 'Matemáticas');
        $this->flush();
        $groupTeacher = $group->getTeacherAssignments()->first();
        $withPendingTask = $this->makeSanction($admin, $student, $group);
        $this->persist(new SanctionTask($withPendingTask, $groupTeacher));
        $withoutTasks = $this->makeSanction($admin, $student, $group);
        $this->flush();
        $this->loginAs($admin, $centre);

        $crawler = $this->client->request('GET', '/sanciones?pendingTasksOnly=1');

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('button[data-live-action-param="togglePendingTasksOnly"].border-forest-300');
        self::assertSelectorExists('a[href$="/sanciones/' . $withPendingTask->getId()->toRfc4122() . '"]');
        self::assertCount(0, $crawler->filter('a[href$="/sanciones/' . $withoutTasks->getId()->toRfc4122() . '"]'));
    }

    public function testIndexOffersPendingSenecaFilterButton(): void
    {
        [$admin, $centre] = $this->makeScenario();
        $this->loginAs($admin, $centre);

        $this->client->request('GET', '/sanciones');

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('button[data-live-action-param="togglePendingSenecaOnly"]');
    }

    public function testTogglingPendingSenecaFilterListsOnlyUnregisteredSanctions(): void
    {
        [$admin, $centre, $group, $student] = $this->makeScenario();
        $pending    = $this->makeSanction($admin, $student, $group);
        $registered = $this->makeSanction($admin, $student, $group);
        $registered->setRegisteredInSeneca(true);
        $this->flush();
        $pendingId    = $pending->getId()->toRfc4122();
        $registeredId = $registered->getId()->toRfc4122();
        $this->loginAs($admin, $centre);

        $component = $this->createLiveComponent('SanctionListComponent', ['centre' => $centre], $this->client);
        $before    = (string) $component->render();
        self::assertStringContainsString($pendingId, $before);
        self::assertStringContainsString($registeredId, $before);

        $component->call('togglePendingSenecaOnly');
        $after = (string) $component->render();

        self::assertStringContainsString($pendingId, $after);
        self::assertStringNotContainsString($registeredId, $after);
    }

    public function testIndexShowsTaskRatioAndPendingTasksFilterToGroupTutor(): void
    {
        [$admin, $centre, $group, $student, $behavior] = $this->makeScenario();
        $tutor = $this->makeTeacher('tutor.tasks.visibility');
        $this->persist($tutor);
        $group->addTutor($tutor);
        $subjectTeacher = $this->makeTeacher('subject.tasks.visibility');
        $this->persist($subjectTeacher);
        $group->addTeacher($subjectTeacher, 'Matemáticas');
        $this->flush();
        $groupTeacher = $group->getTeacherAssignments()->first();
        $report = $this->makeReport($student, $group, $behavior, $admin);
        $sanction = $this->makeSanction($admin, $student, $group, [$report]);
        $this->persist(new SanctionTask($sanction, $groupTeacher));
        $this->flush();
        $this->loginAs($tutor, $centre);

        $crawler = $this->client->request('GET', '/sanciones');

        self::assertResponseIsSuccessful();
        $row = $crawler->filter('a[href$="/sanciones/' . $sanction->getId()->toRfc4122() . '"]')->closest('tr');
        self::assertNotNull($row);
        self::assertStringContainsString('0/1', $row->filter('td[data-label="Tareas"]')->text());
        self::assertStringContainsString('bg-amber-50/60', $row->attr('class') ?? '');

        $filteredCrawler = $this->client->request('GET', '/sanciones?pendingTasksOnly=1');

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('a[href$="/sanciones/' . $sanction->getId()->toRfc4122() . '"]');
        self::assertCount(1, $filteredCrawler->filter('a[href$="/sanciones/' . $sanction->getId()->toRfc4122() . '"]'));
    }

    public function testIndexShowsTaskCompletionRatioAndHighlightsIncompleteSanctions(): void
    {
        [$admin, $centre, $group, $student] = $this->makeScenario();
        $teacher1 = $this->makeTeacher('task.ratio.1');
        $teacher2 = $this->makeTeacher('task.ratio.2');
        $this->persist($teacher1, $teacher2);
        $group->addTeacher($teacher1, 'Matemáticas');
        $group->addTeacher($teacher2, 'Lengua');
        $this->flush();
        [$groupTeacher1, $groupTeacher2] = $group->getTeacherAssignments()->toArray();

        $partial = $this->makeSanction($admin, $student, $group);
        $completedTask = new SanctionTask($partial, $groupTeacher1);
        $completedTask->setCompletedAt(new \DateTimeImmutable());
        $this->persist($completedTask, new SanctionTask($partial, $groupTeacher2));

        $withoutTasks = $this->makeSanction($admin, $student, $group);
        $this->flush();

        $this->loginAs($admin, $centre);

        $crawler = $this->client->request('GET', '/sanciones');

        self::assertResponseIsSuccessful();

        $partialRow = $crawler->filter('a[href$="/sanciones/' . $partial->getId()->toRfc4122() . '"]')->closest('tr');
        self::assertNotNull($partialRow);
        self::assertStringContainsString('1/2', $partialRow->filter('td[data-label="Tareas"]')->text());
        self::assertStringContainsString('bg-amber-50/60', (string) $partialRow->attr('class'));

        $withoutTasksRow = $crawler->filter('a[href$="/sanciones/' . $withoutTasks->getId()->toRfc4122() . '"]')->closest('tr');
        self::assertNotNull($withoutTasksRow);
        self::assertStringNotContainsString('bg-amber-50/60', (string) $withoutTasksRow->attr('class'));
        self::assertSame('', trim($withoutTasksRow->filter('td[data-label="Tareas"]')->text()));
    }

    public function testIndexRedirectsUnauthenticated(): void
    {
        $this->client->request('GET', '/sanciones');

        self::assertResponseRedirects();
        self::assertStringContainsString('login', (string) $this->client->getResponse()->headers->get('Location'));
    }

    public function testIndexRedirectsWhenNoCentreSelected(): void
    {
        $teacher = $this->makeTeacher('no.centre.index');
        $this->persist($teacher);
        $this->loginAs($teacher);

        $this->client->request('GET', '/sanciones');

        self::assertResponseRedirects();
        self::assertStringContainsString('/centro', (string) $this->client->getResponse()->headers->get('Location'));
    }

    // ── new: paso 1 (selección de alumno) ─────────────────────────────────────

    public function testNewStepOneIsAccessibleToCentreAdmin(): void
    {
        [$admin, $centre] = $this->makeScenario();
        $this->loginAs($admin, $centre);

        $this->client->request('GET', '/sanciones/nueva');

        self::assertResponseIsSuccessful();
    }

    public function testNewStepOneIsDeniedToRegularTeacher(): void
    {
        [, $centre, , , ,] = $this->makeScenario();
        $regular           = $this->makeTeacher('regular.teacher');
        $this->persist($regular);
        $this->loginAs($regular, $centre);

        $this->client->request('GET', '/sanciones/nueva');

        self::assertResponseStatusCodeSame(403);
    }

    // ── new: paso 2 (formulario) ──────────────────────────────────────────────

    public function testNewStepTwoRendersFormForValidStudentAndGroup(): void
    {
        [$admin, $centre, $group, $student] = $this->makeScenario();
        $this->loginAs($admin, $centre);

        $url = '/sanciones/nueva?studentId=' . $student->getId()->toRfc4122()
             . '&groupId=' . $group->getId()->toRfc4122();
        $this->client->request('GET', $url);

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('form');
    }

    public function testNewStepTwoDoesNotNestFormsWhenReportsHaveDeletableObservations(): void
    {
        // Un <form> anidado cierra el formulario de la sanción al llegar a su </form>: las medidas, las fechas
        // y el botón de guardar quedarían fuera del formulario (y de los controladores de Stimulus).
        [$admin, $centre, $group, $student, $behavior] = $this->makeScenario();
        $report = $this->makeReport($student, $group, $behavior, $admin);
        $method = (new CommunicationMethod())
            ->setEducationalCentre($centre)
            ->setName('Llamada telefónica')
            ->setPosition(0)
            ->setActive(true);
        $communication = Communication::forIncidentReport($report, $method, $admin, new \DateTimeImmutable(), CommunicationResult::Notified, 'Informada.');
        $this->persist($method, $communication, new IncidentReportObservation($report, $admin, new \DateTimeImmutable(), '<p>Observación borrable.</p>'));
        $report->setNotifiedCommunication($communication);
        $this->flush();
        $this->loginAs($admin, $centre);

        $crawler = $this->client->request('GET', '/sanciones/nueva?studentId=' . $student->getId()->toRfc4122()
            . '&groupId=' . $group->getId()->toRfc4122());

        self::assertResponseIsSuccessful();
        self::assertStringContainsString('Observación borrable.', $crawler->html());
        self::assertCount(0, $crawler->filter('form form'), 'Hay formularios anidados dentro del formulario de la sanción.');
        self::assertCount(0, $crawler->filter('form.js-confirm-form'));
        // Las medidas y el bloque de fechas siguen dentro del formulario que arranca los controladores.
        self::assertCount(1, $crawler->filter('form[data-controller~="sanction-measures"] [data-sanction-measures-target="dateBlock"]'));
    }

    public function testNewStepTwoRedirectsForUnknownStudent(): void
    {
        [$admin, $centre, $group] = $this->makeScenario();
        $this->loginAs($admin, $centre);

        $url = '/sanciones/nueva?studentId=00000000-0000-0000-0000-000000000000'
             . '&groupId=' . $group->getId()->toRfc4122();
        $this->client->request('GET', $url);

        self::assertResponseRedirects('/sanciones/nueva');
    }

    public function testNewStepTwoRedirectsForGroupOfAnotherCentre(): void
    {
        [$admin, $centre, , $student] = $this->makeScenario();
        [, , $otherGroup] = $this->makeScenario();
        $this->loginAs($admin, $centre);

        $url = '/sanciones/nueva?studentId=' . $student->getId()->toRfc4122()
             . '&groupId=' . $otherGroup->getId()->toRfc4122();
        $this->client->request('GET', $url);

        self::assertResponseRedirects('/sanciones/nueva');
    }

    // ── new: POST crea sanción ────────────────────────────────────────────────

    public function testNewPostCreatesSanctionWithMeasure(): void
    {
        [$admin, $centre, $group, $student, $behavior, $measure] = $this->makeScenario();
        $report = $this->makeReport($student, $group, $behavior);
        $this->loginAs($admin, $centre);

        $url     = '/sanciones/nueva?studentId=' . $student->getId()->toRfc4122()
                 . '&groupId=' . $group->getId()->toRfc4122();
        $crawler = $this->client->request('GET', $url);
        $token   = $crawler->filter('[name="_token"]')->first()->attr('value');

        $this->client->request('POST', $url, [
            '_token'   => $token,
            'reports'  => [$report->getId()->toRfc4122()],
            'measures' => [$measure->getId()->toRfc4122()],
            'details'  => 'Motivo de la sanción.',
        ]);

        self::assertResponseRedirects();

        $this->em->clear();
        $sanctions = $this->em->getRepository(Sanction::class)->findAll();
        self::assertCount(1, $sanctions);
        self::assertSame($student->getId()->toRfc4122(), $sanctions[0]->getStudent()->getId()->toRfc4122());
    }

    public function testNewPostCreatesSanctionWithNoMeasureApplied(): void
    {
        [$admin, $centre, $group, $student, $behavior] = $this->makeScenario();
        $report = $this->makeReport($student, $group, $behavior);
        $this->loginAs($admin, $centre);

        $url     = '/sanciones/nueva?studentId=' . $student->getId()->toRfc4122()
                 . '&groupId=' . $group->getId()->toRfc4122();
        $crawler = $this->client->request('GET', $url);
        $token   = $crawler->filter('[name="_token"]')->first()->attr('value');

        $this->client->request('POST', $url, [
            '_token'            => $token,
            'reports'           => [$report->getId()->toRfc4122()],
            'no_measure_applied' => '1',
            'no_measure_reason' => 'Pendiente de resolución.',
            'details'           => 'Detalles de la sanción.',
        ]);

        self::assertResponseRedirects();

        $this->em->clear();
        $sanctions = $this->em->getRepository(Sanction::class)->findAll();
        self::assertCount(1, $sanctions);
        self::assertTrue($sanctions[0]->isNoMeasureApplied());
    }

    public function testNewPostShowsErrorWhenNoReportSelected(): void
    {
        [$admin, $centre, $group, $student, , $measure] = $this->makeScenario();
        $this->loginAs($admin, $centre);

        $url     = '/sanciones/nueva?studentId=' . $student->getId()->toRfc4122()
                 . '&groupId=' . $group->getId()->toRfc4122();
        $crawler = $this->client->request('GET', $url);
        $token   = $crawler->filter('[name="_token"]')->first()->attr('value');

        $this->client->request('POST', $url, [
            '_token'   => $token,
            'reports'  => [],
            'measures' => [$measure->getId()->toRfc4122()],
            'details'  => 'Detalles.',
        ]);

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'parte');
    }

    public function testNewPostShowsErrorWhenNoMeasureAndNoMeasureNotChecked(): void
    {
        [$admin, $centre, $group, $student, $behavior] = $this->makeScenario();
        $report = $this->makeReport($student, $group, $behavior);
        $this->loginAs($admin, $centre);

        $url     = '/sanciones/nueva?studentId=' . $student->getId()->toRfc4122()
                 . '&groupId=' . $group->getId()->toRfc4122();
        $crawler = $this->client->request('GET', $url);
        $token   = $crawler->filter('[name="_token"]')->first()->attr('value');

        $this->client->request('POST', $url, [
            '_token'  => $token,
            'reports' => [$report->getId()->toRfc4122()],
            'details' => 'Detalles.',
        ]);

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'medida');
    }

    // ── new: fechas no lectivas ────────────────────────────────────────────────

    public function testNewPostRejectsNonWorkingEffectiveFromAndEffectiveToDates(): void
    {
        [$admin, $centre, $group, $student, $behavior] = $this->makeScenario();
        $report          = $this->makeReport($student, $group, $behavior);
        $dateRangeMeasure = $this->makeDateRangeMeasure($centre);
        $this->loginAs($admin, $centre);

        $saturday = (new \DateTimeImmutable('next saturday'))->format('Y-m-d');
        $sunday   = (new \DateTimeImmutable('next saturday'))->modify('+1 day')->format('Y-m-d');

        $url     = '/sanciones/nueva?studentId=' . $student->getId()->toRfc4122()
                 . '&groupId=' . $group->getId()->toRfc4122();
        $crawler = $this->client->request('GET', $url);
        $token   = $crawler->filter('[name="_token"]')->first()->attr('value');

        $this->client->request('POST', $url, [
            '_token'         => $token,
            'reports'        => [$report->getId()->toRfc4122()],
            'measures'       => [$dateRangeMeasure->getId()->toRfc4122()],
            'details'        => 'Motivo de la sanción.',
            'effective_from' => $saturday,
            'effective_to'   => $sunday,
        ]);

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'no puede ser un día no lectivo');

        $this->em->clear();
        self::assertCount(0, $this->em->getRepository(Sanction::class)->findAll());
    }

    public function testNewPostCreatesSanctionWithValidSchoolDayDateRange(): void
    {
        [$admin, $centre, $group, $student, $behavior] = $this->makeScenario();
        $report          = $this->makeReport($student, $group, $behavior);
        $dateRangeMeasure = $this->makeDateRangeMeasure($centre);
        $this->loginAs($admin, $centre);

        $monday  = (new \DateTimeImmutable('next monday'))->format('Y-m-d');
        $tuesday = (new \DateTimeImmutable('next monday'))->modify('+1 day')->format('Y-m-d');

        $url     = '/sanciones/nueva?studentId=' . $student->getId()->toRfc4122()
                 . '&groupId=' . $group->getId()->toRfc4122();
        $crawler = $this->client->request('GET', $url);
        $token   = $crawler->filter('[name="_token"]')->first()->attr('value');

        $this->client->request('POST', $url, [
            '_token'         => $token,
            'reports'        => [$report->getId()->toRfc4122()],
            'measures'       => [$dateRangeMeasure->getId()->toRfc4122()],
            'details'        => 'Motivo de la sanción.',
            'effective_from' => $monday,
            'effective_to'   => $tuesday,
        ]);

        self::assertResponseRedirects();

        $this->em->clear();
        self::assertCount(1, $this->em->getRepository(Sanction::class)->findAll());
    }

    public function testNewPostRejectsAnEndDateBeforeTheStartDate(): void
    {
        $s = $this->makeTasksScenario();
        $this->loginAs($s['admin'], $s['centre']);
        $monday = new \DateTimeImmutable('next monday');

        $url     = '/sanciones/nueva?studentId=' . $s['student']->getId()->toRfc4122() . '&groupId=' . $s['group']->getId()->toRfc4122();
        $crawler = $this->client->request('GET', $url);
        $this->client->request('POST', $url, [
            '_token'         => $crawler->filter('[name="_token"]')->first()->attr('value'),
            'reports'        => [$s['report']->getId()->toRfc4122()],
            'measures'       => [$s['measure']->getId()->toRfc4122()],
            'details'        => 'Motivo de la sanción.',
            'effective_from' => $monday->modify('+1 day')->format('Y-m-d'),
            'effective_to'   => $monday->format('Y-m-d'),
        ]);

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'no puede ser anterior a la de inicio');
        self::assertCount(0, $this->em->getRepository(Sanction::class)->findAll());
    }

    // ── editar sin perder lo que ya tenía ─────────────────────────────────────

    public function testSavingASanctionKeepsItsDeactivatedMeasuresAndDates(): void
    {
        [$admin, $centre, $group, $student, $behavior, $measure] = $this->makeScenario();
        $dated    = $this->makeDateRangeMeasure($centre);
        $monday   = new \DateTimeImmutable('next monday');
        $sanction = $this->makeSanction($admin, $student, $group, [$this->makeReport($student, $group, $behavior)]);
        $sanction->addMeasure($measure)->addMeasure($dated)->setEffectiveFrom($monday)->setEffectiveTo($monday);
        $dated->setActive(false);
        $this->flush();
        $this->loginAs($admin, $centre);

        $this->saveUnchanged($sanction);

        $saved = $this->onlySanction();
        self::assertCount(2, $saved->getMeasures());
        self::assertSame($monday->format('Y-m-d'), $saved->getEffectiveFrom()?->format('Y-m-d'));
    }

    public function testDeactivatedMeasuresAreNotOfferedToOtherSanctions(): void
    {
        [$admin, $centre, $group, $student] = $this->makeScenario();
        $dated = $this->makeDateRangeMeasure($centre);
        $dated->setActive(false);
        $sanction = $this->makeSanction($admin, $student, $group);
        $this->loginAs($admin, $centre);

        $this->client->request('GET', '/sanciones/' . $sanction->getId()->toRfc4122() . '/editar');

        self::assertSelectorNotExists('input[name="measures[]"][value="' . $dated->getId()->toRfc4122() . '"]');
    }

    public function testSavingASanctionKeepsItsPrescribedReports(): void
    {
        [$admin, $centre, $group, $student, $behavior, $measure] = $this->makeScenario();
        $report   = $this->makeReport($student, $group, $behavior);
        $sanction = $this->makeSanction($admin, $student, $group, [$report]);
        $sanction->addMeasure($measure);
        $report->setPrescribedAt(new \DateTimeImmutable('today'));
        $this->flush();
        $this->loginAs($admin, $centre);

        $this->saveUnchanged($sanction);

        self::assertCount(1, $this->onlySanction()->getReports());
    }

    /** Abre el formulario de edición y lo envía tal como sale, como quien pulsa «Guardar» sin tocar nada. */
    private function saveUnchanged(Sanction $sanction): void
    {
        $url = '/sanciones/' . $sanction->getId()->toRfc4122() . '/editar';
        $this->em->clear();
        $crawler = $this->client->request('GET', $url);
        $form    = $crawler->filter('[name="details"]')->closest('form')?->form(null, 'POST');
        self::assertNotNull($form);
        $this->client->request('POST', $url, $form->getPhpValues());
        self::assertResponseRedirects();
        $this->em->clear();
    }

    // ── «No solicitar tareas a los docentes» ──────────────────────────────────

    public function testNewFormOffersTheRequestTasksChoiceWithRequestingAsDefault(): void
    {
        [$admin, $centre, $group, $student] = $this->makeScenario();
        $this->loginAs($admin, $centre);

        $crawler = $this->client->request('GET', '/sanciones/nueva?studentId=' . $student->getId()->toRfc4122() . '&groupId=' . $group->getId()->toRfc4122());

        self::assertCount(2, $crawler->filter('input[type="radio"][name="request_tasks"]'));
        self::assertCount(1, $crawler->filter('input[name="request_tasks"][value="1"][checked]'), 'por defecto se solicitan tareas');
        self::assertCount(0, $crawler->filter('input[name="request_tasks"][value="0"][checked]'));
    }

    public function testTasksAreRequestedFromTheTeachersByDefault(): void
    {
        $s = $this->makeTasksScenario();

        $this->createDatedSanction($s, null);

        $sanction = $this->onlySanction();
        self::assertTrue($sanction->isRequestTasks());
        self::assertCount(1, $sanction->getTasks());
        self::assertCount(1, $this->em->getRepository(EmailDigestItem::class)->findAll(), 'el docente recibe el aviso de la tarea asignada');
    }

    public function testNoTasksAreCreatedNorTeachersWarnedWhenTheSanctionOptsOut(): void
    {
        $s = $this->makeTasksScenario();

        $this->createDatedSanction($s, '0');

        $sanction = $this->onlySanction();
        self::assertFalse($sanction->isRequestTasks());
        self::assertCount(0, $sanction->getTasks());
        self::assertCount(0, $this->em->getRepository(EmailDigestItem::class)->findAll(), 'sin tareas no se avisa a nadie');

        $show = $this->client->request('GET', '/sanciones/' . $sanction->getId()->toRfc4122());
        self::assertStringContainsString('no se solicitan tareas a los docentes', $show->html());
    }

    public function testEditingToOptOutRemovesTheEmptyTasks(): void
    {
        $s = $this->makeTasksScenario();
        $this->createDatedSanction($s, null);
        $id = $this->onlySanction()->getId()->toRfc4122();

        $this->editDatedSanction($s, $id, '0');

        $sanction = $this->onlySanction();
        self::assertFalse($sanction->isRequestTasks());
        self::assertCount(0, $sanction->getTasks(), 'las tareas vacías se retiran');
    }

    public function testEditingToOptOutIsRefusedWhenATeacherAlreadyCompletedATask(): void
    {
        $s = $this->makeTasksScenario();
        $this->createDatedSanction($s, null);
        $sanction = $this->onlySanction();
        $sanction->getTasks()->first()->setDescription('Hacer los ejercicios 1 a 5')->setCompletedAt(new \DateTimeImmutable('2026-09-01'));
        $this->flush();
        $id = $sanction->getId()->toRfc4122();

        $this->editDatedSanction($s, $id, '0');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'No se puede dejar de solicitar tareas');
        $sanction = $this->onlySanction();
        self::assertTrue($sanction->isRequestTasks());
        self::assertCount(1, $sanction->getTasks());
    }

    public function testChangingToAMeasureWithoutDatesRemovesOnlyThePendingTasks(): void
    {
        $s = $this->makeTasksScenario();
        // Un segundo docente, que sí habrá entregado su tarea.
        $other = $this->makeTeacher('docente.entregada.' . uniqid('', false));
        $this->persist($other);
        $s['group']->addTeacher($other, 'Lengua');
        $undated = (new SanctionMeasure())->setEducationalCentre($s['centre'])->setCategory($s['measure']->getCategory())
            ->setName('Amonestación')->setPosition(9)->setActive(true)->setHasDateRange(false);
        $this->persist($undated);
        $this->createDatedSanction($s, null);
        $sanction = $this->onlySanction();
        self::assertCount(2, $sanction->getTasks());
        foreach ($sanction->getTasks() as $task) {
            if ($task->getGroupTeacher()->getSubject() === 'Lengua') {
                $task->setDescription('Resumen del tema 1')->setCompletedAt(new \DateTimeImmutable('2026-09-01'));
            }
        }
        $this->flush();

        $url     = '/sanciones/' . $sanction->getId()->toRfc4122() . '/editar';
        $crawler = $this->client->request('GET', $url);
        $this->client->request('POST', $url, [
            '_token'   => $crawler->filter('form [name="_token"]')->first()->attr('value'),
            'reports'  => [$s['report']->getId()->toRfc4122()],
            'measures' => [$undated->getId()->toRfc4122()],
            'details'  => 'Motivo de la sanción.',
        ]);

        self::assertResponseRedirects();
        $tasks = $this->onlySanction()->getTasks()->getValues();
        self::assertCount(1, $tasks);
        self::assertSame('Lengua', $tasks[0]->getGroupTeacher()->getSubject(), 'lo que un docente ya entregó se conserva');
    }

    public function testEditingBackToRequestingGeneratesTheTasks(): void
    {
        $s = $this->makeTasksScenario();
        $this->createDatedSanction($s, '0');
        $id = $this->onlySanction()->getId()->toRfc4122();

        $this->editDatedSanction($s, $id, '1');

        $sanction = $this->onlySanction();
        self::assertTrue($sanction->isRequestTasks());
        self::assertCount(1, $sanction->getTasks());
        self::assertCount(1, $this->em->getRepository(EmailDigestItem::class)->findAll());
    }

    public function testNoShareLinkNorTaskRefreshWhenTheSanctionOptsOut(): void
    {
        $s = $this->makeTasksScenario();
        $this->createDatedSanction($s, '0');
        $id = $this->onlySanction()->getId()->toRfc4122();

        $this->client->request('GET', '/sanciones/' . $id . '/tareas/refrescar');
        self::assertResponseStatusCodeSame(404);
        self::assertFalse(self::getContainer()->get('security.authorization_checker')->isGranted(\App\Security\Voter\SanctionVoter::SHARE_TASKS, $this->onlySanction()));
    }

    public function testNewPostShowsErrorWhenDetailsEmpty(): void
    {
        [$admin, $centre, $group, $student, $behavior, $measure] = $this->makeScenario();
        $report = $this->makeReport($student, $group, $behavior);
        $this->loginAs($admin, $centre);

        $url     = '/sanciones/nueva?studentId=' . $student->getId()->toRfc4122()
                 . '&groupId=' . $group->getId()->toRfc4122();
        $crawler = $this->client->request('GET', $url);
        $token   = $crawler->filter('[name="_token"]')->first()->attr('value');

        $this->client->request('POST', $url, [
            '_token'   => $token,
            'reports'  => [$report->getId()->toRfc4122()],
            'measures' => [$measure->getId()->toRfc4122()],
            'details'  => '',
        ]);

        self::assertResponseIsSuccessful();
    }

    public function testNewPostWithInvalidCsrfIsDenied(): void
    {
        [$admin, $centre, $group, $student] = $this->makeScenario();
        $this->loginAs($admin, $centre);

        $url = '/sanciones/nueva?studentId=' . $student->getId()->toRfc4122()
             . '&groupId=' . $group->getId()->toRfc4122();
        $this->client->request('POST', $url, [
            '_token'  => 'invalid-token',
            'details' => 'Test.',
        ]);

        self::assertResponseStatusCodeSame(403);
    }

    // ── show ──────────────────────────────────────────────────────────────────

    public function testShowIsAccessibleToCentreAdmin(): void
    {
        [$admin, $centre, $group, $student, $behavior] = $this->makeScenario();
        $report   = $this->makeReport($student, $group, $behavior);
        $sanction = $this->makeSanction($admin, $student, $group, [$report]);
        $this->loginAs($admin, $centre);

        $this->client->request('GET', '/sanciones/' . $sanction->getId()->toRfc4122());

        self::assertResponseIsSuccessful();
    }

    public function testShowDisplaysNotifyButtonWhenPendingAndAuthorized(): void
    {
        [$admin, $centre, $group, $student, $behavior] = $this->makeScenario();
        $report   = $this->makeReport($student, $group, $behavior);
        $sanction = $this->makeSanction($admin, $student, $group, [$report]);
        $this->loginAs($admin, $centre);

        $crawler = $this->client->request('GET', '/sanciones/' . $sanction->getId()->toRfc4122());

        self::assertResponseIsSuccessful();
        // Un enlace es la pastilla de estado y el otro el botón de notificar añadido junto a Editar/Eliminar.
        self::assertSame(2, $crawler->filter('a[href="/notificaciones/sanciones/' . $sanction->getId()->toRfc4122() . '/registrar"]')->count());
    }

    public function testShowHidesNotifyButtonWhenAlreadyNotified(): void
    {
        [$admin, $centre, $group, $student, $behavior] = $this->makeScenario();
        $report   = $this->makeReport($student, $group, $behavior);
        $sanction = $this->makeSanction($admin, $student, $group, [$report]);
        $method   = (new CommunicationMethod())
            ->setEducationalCentre($centre)
            ->setName('Llamada telefónica')
            ->setPosition(0)
            ->setActive(true);
        $communication = Communication::forSanction(
            $sanction, $method, $admin, new \DateTimeImmutable(), CommunicationResult::Notified,
        );
        $this->persist($method, $communication);
        $sanction->setNotifiedCommunication($communication);
        $this->flush();
        $this->loginAs($admin, $centre);

        $crawler = $this->client->request('GET', '/sanciones/' . $sanction->getId()->toRfc4122());

        self::assertResponseIsSuccessful();
        self::assertSame(1, $crawler->filter('a[href="/notificaciones/sanciones/' . $sanction->getId()->toRfc4122() . '/registrar"]')->count());
    }

    public function testShowIsDeniedToUnrelatedTeacher(): void
    {
        [$admin, $centre, $group, $student, $behavior] = $this->makeScenario();
        $report   = $this->makeReport($student, $group, $behavior);
        $sanction = $this->makeSanction($admin, $student, $group, [$report]);
        $other    = $this->makeTeacher('unrelated.show');
        $this->persist($other);
        $this->loginAs($other, $centre);

        $this->client->request('GET', '/sanciones/' . $sanction->getId()->toRfc4122());

        self::assertResponseStatusCodeSame(403);
    }

    public function testPdfIsAccessibleToCentreAdminAndReturnsAPdfDocument(): void
    {
        [$admin, $centre, $group, $student, $behavior] = $this->makeScenario();
        $report   = $this->makeReport($student, $group, $behavior);
        $sanction = $this->makeSanction($admin, $student, $group, [$report]);
        $this->loginAs($admin, $centre);

        $this->client->request('GET', '/sanciones/' . $sanction->getId()->toRfc4122() . '/pdf');

        self::assertResponseIsSuccessful();
        self::assertSame('application/pdf', $this->client->getResponse()->headers->get('Content-Type'));
        self::assertStringContainsString('inline', (string) $this->client->getResponse()->headers->get('Content-Disposition'));
        self::assertStringStartsWith('%PDF-', (string) $this->client->getResponse()->getContent());
    }

    public function testPdfUsesCustomFooterSetting(): void
    {
        [$admin, $centre, $group, $student, $behavior] = $this->makeScenario();
        $report   = $this->makeReport($student, $group, $behavior);
        $sanction = $this->makeSanction($admin, $student, $group, [$report]);

        $defs = $this->em->getRepository(SettingDefinition::class);
        $this->persist(
            (new GlobalSettingValue())
                ->setDefinition($defs->findOneBy(['key' => 'reports.document_closing']))
                ->setValue('<p>Generado en {city} el {current_date}</p>'),
        );

        $this->loginAs($admin, $centre);

        $this->client->request('GET', '/sanciones/' . $sanction->getId()->toRfc4122() . '/pdf');

        self::assertResponseIsSuccessful();
        self::assertSame('application/pdf', $this->client->getResponse()->headers->get('Content-Type'));
        self::assertStringStartsWith('%PDF-', (string) $this->client->getResponse()->getContent());
    }

    public function testPdfStillGeneratesWithCentrePdfTemplateConfigured(): void
    {
        [$admin, $centre, $group, $student, $behavior] = $this->makeScenario();
        $report   = $this->makeReport($student, $group, $behavior);
        $sanction = $this->makeSanction($admin, $student, $group, [$report]);

        $defs = $this->em->getRepository(SettingDefinition::class);
        $file = new SettingFile('hash-sanction-template', $this->makeSinglePagePdfBytes(), 'application/pdf', 100);
        $this->persist(
            $file,
            (new CentreSettingValue())
                ->setDefinition($defs->findOneBy(['key' => 'reports.sanction_pdf_template']))
                ->setCentre($centre)
                ->setValue('membrete.pdf')
                ->setFile($file),
        );

        $this->loginAs($admin, $centre);

        $this->client->request('GET', '/sanciones/' . $sanction->getId()->toRfc4122() . '/pdf');

        self::assertResponseIsSuccessful();
        self::assertSame('application/pdf', $this->client->getResponse()->headers->get('Content-Type'));
        self::assertStringStartsWith('%PDF-', (string) $this->client->getResponse()->getContent());
    }

    public function testPdfIsDeniedToUnrelatedTeacher(): void
    {
        [$admin, $centre, $group, $student, $behavior] = $this->makeScenario();
        $report   = $this->makeReport($student, $group, $behavior);
        $sanction = $this->makeSanction($admin, $student, $group, [$report]);
        $other    = $this->makeTeacher('unrelated.pdf');
        $this->persist($other);
        $this->loginAs($other, $centre);

        $this->client->request('GET', '/sanciones/' . $sanction->getId()->toRfc4122() . '/pdf');

        self::assertResponseStatusCodeSame(403);
    }

    public function testPdfStillGeneratesOnceSanctionIsNotified(): void
    {
        // Once notified to the family, the PDF drops the "draft" watermark
        // (see PdfRenderer::render's $draftWatermark param); this just guards
        // that the render itself keeps working on that code path.
        [$admin, $centre, $group, $student, $behavior] = $this->makeScenario();
        $report   = $this->makeReport($student, $group, $behavior);
        $sanction = $this->makeSanction($admin, $student, $group, [$report]);
        $method   = (new CommunicationMethod())
            ->setEducationalCentre($centre)
            ->setName('Llamada telefónica')
            ->setPosition(0)
            ->setActive(true);
        $communication = Communication::forSanction(
            $sanction, $method, $admin, new \DateTimeImmutable(), CommunicationResult::Notified,
        );
        $this->persist($method, $communication);
        $sanction->setNotifiedCommunication($communication);
        $this->flush();
        $this->loginAs($admin, $centre);

        $this->client->request('GET', '/sanciones/' . $sanction->getId()->toRfc4122() . '/pdf');

        self::assertResponseIsSuccessful();
        self::assertStringStartsWith('%PDF-', (string) $this->client->getResponse()->getContent());
    }

    public function testShowIsAccessibleToReportCreator(): void
    {
        [$admin, $centre, $group, $student, $behavior] = $this->makeScenario();
        $creator  = $this->makeTeacher('report.creator.show');
        $this->persist($creator);
        $report   = $this->makeReport($student, $group, $behavior, $creator);
        $sanction = $this->makeSanction($admin, $student, $group, [$report]);
        $this->loginAs($creator, $centre);

        $this->client->request('GET', '/sanciones/' . $sanction->getId()->toRfc4122());

        self::assertResponseIsSuccessful();
    }

    public function testShowDisplaysTasksBlockAndCalendarLabelToGroupTutor(): void
    {
        [$admin, $centre, $group, $student, $behavior] = $this->makeScenario();
        $tutor = $this->makeTeacher('tutor.show.tasks');
        $this->persist($tutor);
        $group->addTutor($tutor);
        $subjectTeacher = $this->makeTeacher('subject.show.tasks');
        $this->persist($subjectTeacher);
        $group->addTeacher($subjectTeacher, 'Matemáticas');
        $this->flush();
        $groupTeacher = $group->getTeacherAssignments()->first();
        $report   = $this->makeReport($student, $group, $behavior, $admin);
        $sanction = $this->makeSanction($admin, $student, $group, [$report]);
        $sanction->setCalendarLabel('Aula de convivencia');
        $this->persist(new SanctionTask($sanction, $groupTeacher));
        $this->flush();
        $this->loginAs($tutor, $centre);

        $this->client->request('GET', '/sanciones/' . $sanction->getId()->toRfc4122());

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'Aula de convivencia');
        self::assertSelectorTextContains('body', 'Matemáticas');
        self::assertSelectorTextContains('body', 'Pendiente');
    }

    public function testShowDisplaysCommunicationHistory(): void
    {
        [$admin, $centre, $group, $student, $behavior] = $this->makeScenario();
        $report   = $this->makeReport($student, $group, $behavior);
        $sanction = $this->makeSanction($admin, $student, $group, [$report]);
        $method   = (new CommunicationMethod())
            ->setEducationalCentre($centre)
            ->setName('Llamada telefónica')
            ->setPosition(0)
            ->setActive(true);
        $communication = Communication::forSanction(
            $sanction, $method, $admin, new \DateTimeImmutable(), CommunicationResult::Notified, 'Habló con el padre.',
        );
        $this->persist($method, $communication);
        $this->loginAs($admin, $centre);

        $this->client->request('GET', '/sanciones/' . $sanction->getId()->toRfc4122());

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'Llamada telefónica');
        self::assertSelectorTextContains('body', 'Habló con el padre.');
    }

    public function testShowWithoutCommunicationsDisplaysEmptyHistory(): void
    {
        [$admin, $centre, $group, $student, $behavior] = $this->makeScenario();
        $report   = $this->makeReport($student, $group, $behavior);
        $sanction = $this->makeSanction($admin, $student, $group, [$report]);
        $this->loginAs($admin, $centre);

        $this->client->request('GET', '/sanciones/' . $sanction->getId()->toRfc4122());

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'Todavía no se ha registrado ninguna comunicación.');
    }

    public function testShowReturns404ForNonExistentSanction(): void
    {
        [$admin, $centre] = $this->makeScenario();
        $this->loginAs($admin, $centre);

        $this->client->request('GET', '/sanciones/00000000-0000-0000-0000-000000000000');

        self::assertResponseStatusCodeSame(404);
    }

    // ── edit ──────────────────────────────────────────────────────────────────

    public function testEditGetIsAccessibleToCentreAdmin(): void
    {
        [$admin, $centre, $group, $student, $behavior] = $this->makeScenario();
        $report   = $this->makeReport($student, $group, $behavior);
        $sanction = $this->makeSanction($admin, $student, $group, [$report]);
        $this->loginAs($admin, $centre);

        $crawler = $this->client->request('GET', '/sanciones/' . $sanction->getId()->toRfc4122() . '/editar');

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('form');
        self::assertStringContainsString($behavior->getName(), $crawler->text());
    }

    public function testEditGetIsDeniedToReportCreator(): void
    {
        [$admin, $centre, $group, $student, $behavior] = $this->makeScenario();
        $creator  = $this->makeTeacher('creator.edit.denied');
        $this->persist($creator);
        $report   = $this->makeReport($student, $group, $behavior, $creator);
        $sanction = $this->makeSanction($admin, $student, $group, [$report]);
        $this->loginAs($creator, $centre);

        $this->client->request('GET', '/sanciones/' . $sanction->getId()->toRfc4122() . '/editar');

        self::assertResponseStatusCodeSame(403);
    }

    public function testEditPostSavesChanges(): void
    {
        [$admin, $centre, $group, $student, $behavior, $measure] = $this->makeScenario();
        $report   = $this->makeReport($student, $group, $behavior);
        $sanction = $this->makeSanction($admin, $student, $group, [$report]);
        $this->loginAs($admin, $centre);

        $sanctionId = $sanction->getId()->toRfc4122();
        $crawler    = $this->client->request('GET', '/sanciones/' . $sanctionId . '/editar');
        $token      = $crawler->filter('[name="_token"]')->first()->attr('value');

        $this->client->request('POST', '/sanciones/' . $sanctionId . '/editar', [
            '_token'   => $token,
            'reports'  => [$report->getId()->toRfc4122()],
            'measures' => [$measure->getId()->toRfc4122()],
            'details'  => 'Descripción actualizada.',
        ]);

        self::assertResponseRedirects('/sanciones/' . $sanctionId);

        $this->em->clear();
        $updated = $this->em->find(Sanction::class, $sanction->getId());
        self::assertNotNull($updated);
        self::assertSame('Descripción actualizada.', $updated->getDetails());
    }

    /** Si no se puede guardar, el formulario vuelve con lo que se había escrito, no con lo guardado (igual que al crearla). */
    public function testEditPostThatFailsValidationKeepsWhatWasTyped(): void
    {
        [$admin, $centre, $group, $student, $behavior, $measure] = $this->makeScenario();
        $report   = $this->makeReport($student, $group, $behavior);
        $sanction = $this->makeSanction($admin, $student, $group, [$report]);
        $this->loginAs($admin, $centre);

        $sanctionId = $sanction->getId()->toRfc4122();
        $crawler    = $this->client->request('GET', '/sanciones/' . $sanctionId . '/editar');
        $token      = $crawler->filter('[name="_token"]')->first()->attr('value');

        // Sin partes: no se puede guardar.
        $crawler = $this->client->request('POST', '/sanciones/' . $sanctionId . '/editar', [
            '_token'         => $token,
            'measures'       => [$measure->getId()->toRfc4122()],
            'details'        => 'Texto nuevo que no debe perderse',
            'calendar_label' => 'Etiqueta nueva',
        ]);

        self::assertResponseIsSuccessful();
        self::assertSame('Etiqueta nueva', $crawler->filter('#calendar_label')->attr('value'));
        self::assertStringContainsString('Texto nuevo que no debe perderse', (string) $crawler->filter('[name="details"]')->text(''));
        self::assertCount(0, $crawler->filter('input[name="reports[]"][checked]'), 'El parte que se desmarcó sigue desmarcado.');
    }

    public function testEditPostLetsAdminSetAndClearThePrescriptionDate(): void
    {
        [$admin, $centre, $group, $student, $behavior, $measure] = $this->makeScenario();
        $report   = $this->makeReport($student, $group, $behavior);
        $sanction = $this->makeSanction($admin, $student, $group, [$report]);
        $this->loginAs($admin, $centre);

        $sanctionId = $sanction->getId()->toRfc4122();
        $payload    = fn (string $token, string $prescribedAt): array => [
            '_token'        => $token,
            'reports'       => [$report->getId()->toRfc4122()],
            'measures'      => [$measure->getId()->toRfc4122()],
            'details'       => 'Detalle.',
            'prescribed_at' => $prescribedAt,
        ];

        $crawler = $this->client->request('GET', '/sanciones/' . $sanctionId . '/editar');
        self::assertSelectorExists('input[name="prescribed_at"]');
        $token = $crawler->filter('[name="_token"]')->first()->attr('value');

        $this->client->request('POST', '/sanciones/' . $sanctionId . '/editar', $payload((string) $token, '2026-10-01'));
        self::assertResponseRedirects('/sanciones/' . $sanctionId);
        $this->em->clear();
        $updated = $this->em->find(Sanction::class, $sanction->getId());
        self::assertNotNull($updated);
        self::assertSame('2026-10-01', $updated->getPrescribedAt()?->format('Y-m-d'));
        self::assertTrue($updated->isPrescribed());

        $crawler = $this->client->request('GET', '/sanciones/' . $sanctionId . '/editar');
        self::assertSame('2026-10-01', $crawler->filter('input[name="prescribed_at"]')->attr('value'));
        $token = $crawler->filter('[name="_token"]')->first()->attr('value');

        $this->client->request('POST', '/sanciones/' . $sanctionId . '/editar', $payload((string) $token, ''));
        self::assertResponseRedirects('/sanciones/' . $sanctionId);
        $this->em->clear();
        $cleared = $this->em->find(Sanction::class, $sanction->getId());
        self::assertNotNull($cleared);
        self::assertFalse($cleared->isPrescribed());
    }

    public function testEditHidesAndIgnoresPrescriptionDateForCommitteeMembers(): void
    {
        [$admin, $centre, $group, $student, $behavior, $measure] = $this->makeScenario();
        $committee = $this->makeTeacher('committee.prescribe');
        $this->persist($committee);
        $centre->addCommitteeMember($committee);
        $report   = $this->makeReport($student, $group, $behavior);
        $sanction = $this->makeSanction($admin, $student, $group, [$report]);
        $this->flush();
        $this->loginAs($committee, $centre);

        $sanctionId = $sanction->getId()->toRfc4122();
        $crawler    = $this->client->request('GET', '/sanciones/' . $sanctionId . '/editar');
        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('input[name="prescribed_at"]');
        $token = $crawler->filter('[name="_token"]')->first()->attr('value');

        $this->client->request('POST', '/sanciones/' . $sanctionId . '/editar', [
            '_token'        => $token,
            'reports'       => [$report->getId()->toRfc4122()],
            'measures'      => [$measure->getId()->toRfc4122()],
            'details'       => 'Detalle.',
            'prescribed_at' => '2026-10-01',
        ]);

        $this->em->clear();
        $unchanged = $this->em->find(Sanction::class, $sanction->getId());
        self::assertNotNull($unchanged);
        self::assertFalse($unchanged->isPrescribed());
    }

    public function testEditPostRejectsNonWorkingEffectiveDates(): void
    {
        [$admin, $centre, $group, $student, $behavior] = $this->makeScenario();
        $report          = $this->makeReport($student, $group, $behavior);
        $dateRangeMeasure = $this->makeDateRangeMeasure($centre);
        $sanction        = $this->makeSanction($admin, $student, $group, [$report]);
        $this->loginAs($admin, $centre);

        $saturday = (new \DateTimeImmutable('next saturday'))->format('Y-m-d');
        $sunday   = (new \DateTimeImmutable('next saturday'))->modify('+1 day')->format('Y-m-d');

        $sanctionId = $sanction->getId()->toRfc4122();
        $crawler    = $this->client->request('GET', '/sanciones/' . $sanctionId . '/editar');
        $token      = $crawler->filter('[name="_token"]')->first()->attr('value');

        $this->client->request('POST', '/sanciones/' . $sanctionId . '/editar', [
            '_token'         => $token,
            'reports'        => [$report->getId()->toRfc4122()],
            'measures'       => [$dateRangeMeasure->getId()->toRfc4122()],
            'details'        => 'Descripción actualizada.',
            'effective_from' => $saturday,
            'effective_to'   => $sunday,
        ]);

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'no puede ser un día no lectivo');

        $this->em->clear();
        $unchanged = $this->em->find(Sanction::class, $sanction->getId());
        self::assertNotNull($unchanged);
        self::assertNull($unchanged->getEffectiveFrom());
    }

    // ── delete ────────────────────────────────────────────────────────────────

    public function testDeleteIsDeniedToReportCreator(): void
    {
        [$admin, $centre, $group, $student, $behavior] = $this->makeScenario();
        $creator  = $this->makeTeacher('creator.delete.denied');
        $this->persist($creator);
        $report   = $this->makeReport($student, $group, $behavior, $creator);
        $sanction = $this->makeSanction($admin, $student, $group, [$report]);
        $this->loginAs($creator, $centre);

        $this->client->request('POST', '/sanciones/' . $sanction->getId()->toRfc4122() . '/eliminar', [
            '_token' => 'any-token',
        ]);

        self::assertResponseStatusCodeSame(403);
    }

    public function testDeleteIsGrantedToCentreAdmin(): void
    {
        [$admin, $centre, $group, $student, $behavior] = $this->makeScenario();
        $report   = $this->makeReport($student, $group, $behavior);
        $sanction = $this->makeSanction($admin, $student, $group, [$report]);
        $this->loginAs($admin, $centre);

        $sanctionId = $sanction->getId()->toRfc4122();
        $crawler    = $this->client->request('GET', '/sanciones/' . $sanctionId);
        $token      = $crawler->filter('form[action$="/eliminar"] [name="_token"]')->first()->attr('value');

        $this->client->request('POST', '/sanciones/' . $sanctionId . '/eliminar', [
            '_token' => $token,
        ]);

        self::assertResponseRedirects('/sanciones');

        $this->em->clear();
        self::assertNull($this->em->find(Sanction::class, $sanction->getId()));
    }

    public function testDeleteReturns404ForNonExistentSanction(): void
    {
        [$admin, $centre] = $this->makeScenario();
        $this->loginAs($admin, $centre);

        $this->client->request('POST', '/sanciones/00000000-0000-0000-0000-000000000000/eliminar', [
            '_token' => 'any-token',
        ]);

        self::assertResponseStatusCodeSame(404);
    }

    // ── refrescar materias ───────────────────────────────────────────────────

    public function testRefreshTasksPreviewShowsNothingToRefreshWhenUpToDate(): void
    {
        [$admin, $centre, $group, $student] = $this->makeScenario();
        $sanction = $this->makeSanction($admin, $student, $group);
        $teacher  = $this->makeTeacher('subject.uptodate');
        $this->persist($teacher);
        $group->addTeacher($teacher, 'Matemáticas');
        $this->flush();
        $groupTeacher = $group->getTeacherAssignments()->first();
        $this->persist(new SanctionTask($sanction, $groupTeacher));
        $this->flush();
        $this->loginAs($admin, $centre);

        $crawler = $this->client->request('GET', '/sanciones/' . $sanction->getId()->toRfc4122() . '/tareas/refrescar');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'Las materias de esta sanción ya están al día');
        self::assertCount(0, $crawler->filter('button[type="submit"]'));
    }

    public function testRefreshTasksPreviewListsSubjectsToAddAndStaleTaskWithoutData(): void
    {
        [$admin, $centre, $group, $student] = $this->makeScenario();
        $otherGroup   = $this->makeSecondGroup($group);
        $sanction     = $this->makeSanction($admin, $student, $group);
        $newTeacher   = $this->makeTeacher('subject.new');
        $staleTeacher = $this->makeTeacher('subject.stale');
        $this->persist($newTeacher, $staleTeacher);
        $group->addTeacher($newTeacher, 'Matemáticas');
        $staleGroupTeacher = new GroupTeacher($otherGroup, $staleTeacher, 'Física');
        $this->persist($staleGroupTeacher);
        $this->flush();
        $this->persist(new SanctionTask($sanction, $staleGroupTeacher));
        $this->flush();
        $this->loginAs($admin, $centre);

        $crawler = $this->client->request('GET', '/sanciones/' . $sanction->getId()->toRfc4122() . '/tareas/refrescar');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'Matemáticas');
        self::assertSelectorTextContains('body', 'Física');
        self::assertSelectorTextNotContains('body', 'ya tiene trabajo asignado');
        self::assertCount(1, $crawler->filter('button[type="submit"]'));
    }

    public function testRefreshingOnlyAsksWhoeverTeachesDuringASubstitution(): void
    {
        [$admin, $centre, $group, $student] = $this->makeScenario();
        $year = $group->getAcademicYear();
        $ana  = $this->makeTeacher('ana.baja');
        $nico = $this->makeTeacher('nico.sustituto');
        $this->persist($ana, $nico);
        foreach ([$ana, $nico] as $teacher) {
            $group->addTeacher($teacher, 'Física');
            $group->addTeacher($teacher, 'Música');
        }
        $sanction = $this->makeSanction($admin, $student, $group);
        $this->persist(new TeacherSubstitution($year, $ana, $nico, \Symfony\Component\Clock\now()));
        foreach ($group->getTeacherAssignments() as $assignment) {
            if ($assignment->getTeacher() === $ana) {
                $task = new SanctionTask($sanction, $assignment);
                if ($assignment->getSubject() === 'Música') {
                    $task->setDescription('Preparada antes de la baja')->setCompletedAt(\Symfony\Component\Clock\now());
                }
                $this->persist($task);
            }
        }
        $this->flush();
        $this->loginAs($admin, $centre);
        $id = $sanction->getId()->toRfc4122();
        $this->em->clear();

        $crawler = $this->client->request('GET', '/sanciones/' . $id . '/tareas/refrescar');
        self::assertSelectorTextNotContains('body', 'ya tiene trabajo asignado');
        $this->client->submit($crawler->filter('form:has(button[type="submit"])')->last()->form());

        $this->em->clear();
        $left = array_map(
            static fn (SanctionTask $t): string => $t->getGroupTeacher()->getSubject() . ': ' . strstr((string) $t->getGroupTeacher()->getTeacher()->getUsername(), '.', true),
            $this->em->getRepository(SanctionTask::class)->findAll(),
        );
        sort($left);
        self::assertSame(['Física: nico', 'Música: ana'], $left);
    }

    public function testRefreshTasksPreviewWarnsWhenStaleTaskHasData(): void
    {
        [$admin, $centre, $group, $student] = $this->makeScenario();
        $otherGroup   = $this->makeSecondGroup($group);
        $sanction     = $this->makeSanction($admin, $student, $group);
        $staleTeacher = $this->makeTeacher('subject.stale.data');
        $this->persist($staleTeacher);
        $staleGroupTeacher = new GroupTeacher($otherGroup, $staleTeacher, 'Física');
        $this->persist($staleGroupTeacher);
        $task = new SanctionTask($sanction, $staleGroupTeacher);
        $task->setDescription('<p>Trabajo entregado.</p>')->setCompletedAt(new \DateTimeImmutable());
        $this->persist($task);
        $this->flush();
        $this->loginAs($admin, $centre);

        $crawler = $this->client->request('GET', '/sanciones/' . $sanction->getId()->toRfc4122() . '/tareas/refrescar');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'ya tiene trabajo asignado');
    }

    public function testRefreshTasksPreviewIsDeniedToUnrelatedTeacher(): void
    {
        [$admin, $centre, $group, $student, $behavior] = $this->makeScenario();
        $report   = $this->makeReport($student, $group, $behavior);
        $sanction = $this->makeSanction($admin, $student, $group, [$report]);
        $other    = $this->makeTeacher('unrelated.refresh.preview');
        $this->persist($other);
        $this->loginAs($other, $centre);

        $this->client->request('GET', '/sanciones/' . $sanction->getId()->toRfc4122() . '/tareas/refrescar');

        self::assertResponseStatusCodeSame(403);
    }

    public function testRefreshTasksConfirmAppliesDiff(): void
    {
        [$admin, $centre, $group, $student] = $this->makeScenario();
        $otherGroup   = $this->makeSecondGroup($group);
        $sanction     = $this->makeSanction($admin, $student, $group);
        $newTeacher   = $this->makeTeacher('subject.confirm.new');
        $staleTeacher = $this->makeTeacher('subject.confirm.stale');
        $this->persist($newTeacher, $staleTeacher);
        $group->addTeacher($newTeacher, 'Matemáticas');
        $staleGroupTeacher = new GroupTeacher($otherGroup, $staleTeacher, 'Física');
        $this->persist($staleGroupTeacher);
        $this->flush();
        $staleTask = new SanctionTask($sanction, $staleGroupTeacher);
        $this->persist($staleTask);
        $this->flush();
        $sanctionId = $sanction->getId()->toRfc4122();
        $this->loginAs($admin, $centre);

        $crawler = $this->client->request('GET', '/sanciones/' . $sanctionId . '/tareas/refrescar');
        $token   = $crawler->filter('[name="_token"]')->first()->attr('value');

        $this->client->request('POST', '/sanciones/' . $sanctionId . '/tareas/refrescar', [
            '_token' => $token,
        ]);

        self::assertResponseRedirects('/sanciones/' . $sanctionId);

        $this->em->clear();
        /** @var Sanction $reloaded */
        $reloaded   = $this->em->getRepository(Sanction::class)->find($sanctionId);
        $subjects   = array_map(
            static fn (SanctionTask $t): string => $t->getGroupTeacher()->getSubject(),
            $reloaded->getTasks()->toArray(),
        );
        self::assertSame(['Matemáticas'], $subjects);
    }

    public function testRefreshTasksConfirmIsDeniedToUnrelatedTeacher(): void
    {
        [$admin, $centre, $group, $student, $behavior] = $this->makeScenario();
        $report   = $this->makeReport($student, $group, $behavior);
        $sanction = $this->makeSanction($admin, $student, $group, [$report]);
        $other    = $this->makeTeacher('unrelated.refresh.confirm');
        $this->persist($other);
        $this->loginAs($other, $centre);

        $this->client->request('POST', '/sanciones/' . $sanction->getId()->toRfc4122() . '/tareas/refrescar', [
            '_token' => 'any-token',
        ]);

        self::assertResponseStatusCodeSame(403);
    }

    public function testRefreshTasksConfirmWithInvalidCsrfIsDenied(): void
    {
        [$admin, $centre, $group, $student, $behavior] = $this->makeScenario();
        $report   = $this->makeReport($student, $group, $behavior);
        $sanction = $this->makeSanction($admin, $student, $group, [$report]);
        $this->loginAs($admin, $centre);

        $this->client->request('POST', '/sanciones/' . $sanction->getId()->toRfc4122() . '/tareas/refrescar', [
            '_token' => 'invalid-token',
        ]);

        self::assertResponseStatusCodeSame(403);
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
     * @return array{0: Teacher, 1: EducationalCentre, 2: Group, 3: Student, 4: IncidentBehavior, 5: SanctionMeasure}
     */
    private function makeScenario(): array
    {
        $suffix    = (string) ++self::$scenarioCounter;
        $admin     = $this->makeTeacher('cadmin.' . uniqid('', false) . $suffix);
        $centre    = (new EducationalCentre())->setCode('4' . str_pad($suffix, 7, '0', STR_PAD_LEFT))->setName('IES Test')->setCity('Sevilla');
        $year      = (new AcademicYear())->setName('2025-2026')->setEducationalCentre($centre);
        $course    = (new Course())->setName('DAW')->setAcademicYear($year);
        $group     = (new Group())->setName('1ºA')->setCourse($course);
        $student   = (new Student(new PersonName('Ana', 'García')))->setStudentId('NIE-' . uniqid('', false));
        $category  = (new IncidentBehaviorCategory())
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
        $measureCat = (new SanctionMeasureCategory())
            ->setEducationalCentre($centre)
            ->setName('Correcciones')
            ->setPosition(0);
        $measure = (new SanctionMeasure())
            ->setEducationalCentre($centre)
            ->setCategory($measureCat)
            ->setName('Amonestación oral')
            ->setHasDateRange(false)
            ->setPosition(0)
            ->setActive(true);

        $centre->setActiveAcademicYear($year);
        $centre->addAdmin($admin);
        $group->addStudent($student);
        $this->persist($admin, $centre, $year, $course, $group, $student, $category, $behavior, $measureCat, $measure);

        return [$admin, $centre, $group, $student, $behavior, $measure];
    }

    /**
     * Un centro con un grupo cuyo profesorado tiene correo, un parte y una medida con fechas.
     *
     * @return array{admin: Teacher, centre: EducationalCentre, group: Group, student: Student, report: IncidentReport, measure: SanctionMeasure}
     */
    private function makeTasksScenario(): array
    {
        [$admin, $centre, $group, $student, $behavior] = $this->makeScenario();
        $teacher = $this->makeTeacher('docente.tareas.' . uniqid('', false))->setEmail('docente@example.org');
        $this->persist($teacher);
        $group->addTeacher($teacher, 'Matemáticas');
        $report  = $this->makeReport($student, $group, $behavior);
        $measure = $this->makeDateRangeMeasure($centre);
        // El aviso de «tarea de sanción asignada» está activado por defecto en la aplicación real.
        $this->persist((new SettingDefinition())->setKey('notifications.email_sanction_task_assigned')->setType(\App\Entity\SettingType::Boolean)
            ->setCategory('settings.category.email_alerts')->setDefaultValue('true')->setGlobalScope(true)->setCentreScope(true));
        $this->flush();
        $this->loginAs($admin, $centre);

        return ['admin' => $admin, 'centre' => $centre, 'group' => $group, 'student' => $student, 'report' => $report, 'measure' => $measure];
    }

    /** @param array<string, mixed> $s */
    private function createDatedSanction(array $s, ?string $requestTasks): void
    {
        $url     = '/sanciones/nueva?studentId=' . $s['student']->getId()->toRfc4122() . '&groupId=' . $s['group']->getId()->toRfc4122();
        $crawler = $this->client->request('GET', $url);
        $token   = $crawler->filter('[name="_token"]')->first()->attr('value');

        $this->client->request('POST', $url, array_filter([
            '_token'         => $token,
            'reports'        => [$s['report']->getId()->toRfc4122()],
            'measures'       => [$s['measure']->getId()->toRfc4122()],
            'details'        => 'Motivo de la sanción.',
            'effective_from' => (new \DateTimeImmutable('next monday'))->format('Y-m-d'),
            'effective_to'   => (new \DateTimeImmutable('next monday'))->modify('+1 day')->format('Y-m-d'),
            'request_tasks'  => $requestTasks,
        ], static fn (mixed $value): bool => $value !== null));
        self::assertResponseRedirects();
    }

    /** @param array<string, mixed> $s */
    private function editDatedSanction(array $s, string $id, string $requestTasks): void
    {
        $crawler = $this->client->request('GET', '/sanciones/' . $id . '/editar');
        $token   = $crawler->filter('form [name="_token"]')->first()->attr('value');

        $this->client->request('POST', '/sanciones/' . $id . '/editar', [
            '_token'         => $token,
            'reports'        => [$s['report']->getId()->toRfc4122()],
            'measures'       => [$s['measure']->getId()->toRfc4122()],
            'details'        => 'Motivo de la sanción.',
            'effective_from' => (new \DateTimeImmutable('next monday'))->format('Y-m-d'),
            'effective_to'   => (new \DateTimeImmutable('next monday'))->modify('+1 day')->format('Y-m-d'),
            'request_tasks'  => $requestTasks,
        ]);
    }

    private function onlySanction(): Sanction
    {
        $this->em->clear();
        $all = $this->em->getRepository(Sanction::class)->findAll();
        self::assertCount(1, $all);

        return $all[0];
    }

    private function makeDateRangeMeasure(EducationalCentre $centre): SanctionMeasure
    {
        $category = (new SanctionMeasureCategory())
            ->setEducationalCentre($centre)
            ->setName('Con fechas')
            ->setPosition(1);
        $measure = (new SanctionMeasure())
            ->setEducationalCentre($centre)
            ->setCategory($category)
            ->setName('Cambio de centro')
            ->setHasDateRange(true)
            ->setPosition(0)
            ->setActive(true);
        $this->persist($category, $measure);

        return $measure;
    }

    private function makeTeacher(string $username): Teacher
    {
        return (new Teacher(new PersonName('Test', 'Teacher')))->setUsername($username);
    }

    private function makeSecondGroup(Group $group): Group
    {
        $otherGroup = (new Group())->setName('1ºB')->setCourse($group->getCourse());
        $this->persist($otherGroup);

        return $otherGroup;
    }

    private function makeReport(
        Student $student,
        Group $group,
        IncidentBehavior $behavior,
        ?Teacher $creator = null,
    ): IncidentReport {
        if ($creator === null) {
            $creator = $this->makeTeacher('default.creator.' . uniqid('', false));
            $this->persist($creator);
        }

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

    /**
     * @param list<IncidentReport> $reports
     */
    private function makeSanction(
        Teacher $registeredBy,
        Student $student,
        Group $group,
        array $reports = [],
    ): Sanction {
        $academicYear = $group->getCourse()->getAcademicYear();

        $sanction = (new Sanction())
            ->setAcademicYear($academicYear)
            ->setStudent($student)
            ->setGroup($group)
            ->setRegisteredBy($registeredBy)
            ->setDetails('Detalles de prueba.')
            ->setNoMeasureApplied(false);

        $this->persist($sanction);

        foreach ($reports as $report) {
            $report->setSanction($sanction);
        }
        $this->flush();

        return $sanction;
    }
}
