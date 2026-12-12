<?php

declare(strict_types=1);

namespace App\Tests\Integration\Controller;

use App\Entity\AcademicYear;
use App\Entity\ActivityLog;
use App\Entity\EducationalCentre;
use App\Entity\Group;
use App\Entity\IncidentBehavior;
use App\Entity\IncidentBehaviorCategory;
use App\Entity\IncidentReport;
use App\Entity\PersonName;
use App\Entity\Course;
use App\Entity\Sanction;
use App\Entity\Student;
use App\Entity\Teacher;
use App\Tests\Integration\ControllerTestCase;

class StudentControllerTest extends ControllerTestCase
{
    private static int $scenarioCounter = 0;

    private int $nextReportNumber = 0;

    public function testShowRedirectsAnonymousUser(): void
    {
        $this->client->request('GET', '/alumnado/00000000-0000-0000-0000-000000000000');

        self::assertResponseRedirects();
        self::assertStringContainsString('/login', (string) $this->client->getResponse()->headers->get('Location'));
    }

    public function testShowDisplaysHistoryAndContactForCentreAdmin(): void
    {
        [$teacher, $centre, $group, $student, $behavior] = $this->makeScenario();
        $cadmin = $this->makeTeacher('student.cadmin.1');
        $this->persist($cadmin);
        $centre->addAdmin($cadmin);
        $student->setTutorName1('María Tutora');
        $report   = $this->makeReport($student, $group, $teacher, $behavior);
        $sanction = $this->makeSanction($student, $group, $teacher);
        $this->flush();

        $this->loginAs($cadmin, $centre);
        $this->client->request('GET', '/alumnado/' . $student->getId()->toRfc4122());

        self::assertResponseIsSuccessful();
        $content = (string) $this->client->getResponse()->getContent();
        self::assertStringContainsString('García, Ana', $content);
        self::assertStringContainsString('Historial de convivencia', $content);
        self::assertStringContainsString('Datos de contacto', $content);
        self::assertStringContainsString('María Tutora', $content);
        self::assertStringContainsString('/partes/' . $report->getId()->toRfc4122(), $content);
        self::assertStringContainsString('/sanciones/' . $sanction->getId()->toRfc4122(), $content);
    }

    public function testShowDisplaysDailyNoteStatsAndReportButtonWhenThresholdReached(): void
    {
        [$teacher, $centre, $group, $student] = $this->makeScenario();
        $type = (new \App\Entity\DailyNoteType())
            ->setEducationalCentre($centre)
            ->setName('Retraso')
            ->setOccurrencesForReport(1)
            ->setPosition(0);
        $note = (new \App\Entity\DailyNote())
            ->setAcademicYear($centre->getActiveAcademicYear())
            ->setStudent($student)
            ->setGroup($group)
            ->setType($type)
            ->setRegisteredBy($teacher);
        $this->persist($type, $note);

        $this->loginAs($teacher, $centre);
        $this->client->request('GET', '/alumnado/' . $student->getId()->toRfc4122());

        self::assertResponseIsSuccessful();
        $content = (string) $this->client->getResponse()->getContent();
        self::assertStringContainsString('Retraso', $content);
        self::assertStringContainsString('/notas/nuevo', $content);
        self::assertSelectorExists('a[href*="/partes/nuevo"]');
    }

    public function testShowHidesDailyNoteStatsAndHistoryForInactiveType(): void
    {
        [$teacher, $centre, $group, $student] = $this->makeScenario();
        $type = (new \App\Entity\DailyNoteType())
            ->setEducationalCentre($centre)
            ->setName('Retraso')
            ->setOccurrencesForReport(1)
            ->setPosition(0)
            ->setActive(false);
        $note = (new \App\Entity\DailyNote())
            ->setAcademicYear($centre->getActiveAcademicYear())
            ->setStudent($student)
            ->setGroup($group)
            ->setType($type)
            ->setRegisteredBy($teacher);
        $this->persist($type, $note);

        $this->loginAs($teacher, $centre);
        $this->client->request('GET', '/alumnado/' . $student->getId()->toRfc4122());

        self::assertResponseIsSuccessful();
        $content = (string) $this->client->getResponse()->getContent();
        self::assertStringNotContainsString('Retraso', $content);
    }

    public function testShowHidesOtherTeachersReportsAndContactFromPlainTeacher(): void
    {
        [$teacher, $centre, $group, $student, $behavior] = $this->makeScenario();
        $other = $this->makeTeacher('student.plain.2');
        $group->addTeacher($other, 'Matemáticas');
        $student->setTutorName1('María Tutora');
        $this->persist($other);
        $report = $this->makeReport($student, $group, $teacher, $behavior);
        $this->flush();

        $this->loginAs($other, $centre);
        $this->client->request('GET', '/alumnado/' . $student->getId()->toRfc4122());

        self::assertResponseIsSuccessful();
        $content = (string) $this->client->getResponse()->getContent();
        self::assertStringContainsString('García, Ana', $content);
        self::assertStringContainsString('no tiene partes ni sanciones visibles', $content);
        self::assertStringNotContainsString('/partes/' . $report->getId()->toRfc4122(), $content);
        self::assertStringNotContainsString('Datos de contacto', $content);
        self::assertStringNotContainsString('María Tutora', $content);
    }

    public function testShowOnlyDisplaysDailyNotesForUnrelatedTeacher(): void
    {
        [, $centre, $group, $student] = $this->makeScenario();
        $unrelated = $this->makeTeacher('student.unrelated.90');
        $this->persist($unrelated);

        $type = (new \App\Entity\DailyNoteType())
            ->setEducationalCentre($centre)
            ->setName('Retraso')
            ->setOccurrencesForReport(0)
            ->setPosition(0);
        $note = (new \App\Entity\DailyNote())
            ->setAcademicYear($centre->getActiveAcademicYear())
            ->setStudent($student)
            ->setGroup($group)
            ->setType($type)
            ->setRegisteredBy($unrelated);
        $this->persist($type, $note);
        $this->flush();

        $this->loginAs($unrelated, $centre);
        $this->client->request('GET', '/alumnado/' . $student->getId()->toRfc4122());

        self::assertResponseIsSuccessful();
        $content = (string) $this->client->getResponse()->getContent();
        self::assertStringContainsString('Retraso', $content);
        self::assertSelectorExists('a[href*="/partes/nuevo"]');
        self::assertSelectorExists('a[href*="/notas/nuevo"]');
        self::assertStringNotContainsString('Historial de convivencia', $content);
        self::assertStringNotContainsString('Datos de contacto', $content);
        self::assertStringNotContainsString('Sanciones vigentes hoy', $content);
        self::assertStringNotContainsString('Con conducta grave', $content);
    }

    public function testShowDisplaysHistoryAndContactForGroupTutor(): void
    {
        [$teacher, $centre, $group, $student, $behavior] = $this->makeScenario();
        $tutor = $this->makeTeacher('student.tutor.3');
        $group->addTutor($tutor);
        $student->setTutorName1('María Tutora');
        $this->persist($tutor);
        $report = $this->makeReport($student, $group, $teacher, $behavior);
        $this->flush();

        $this->loginAs($tutor, $centre);
        $this->client->request('GET', '/alumnado/' . $student->getId()->toRfc4122());

        self::assertResponseIsSuccessful();
        $content = (string) $this->client->getResponse()->getContent();
        self::assertStringContainsString('/partes/' . $report->getId()->toRfc4122(), $content);
        self::assertStringContainsString('Datos de contacto', $content);
        self::assertStringContainsString('María Tutora', $content);
    }

    public function testShowReturns404ForStudentOfAnotherCentre(): void
    {
        [, $centreA] = $this->makeScenario();
        $cadminA = $this->makeTeacher('student.cadmin.4');
        $this->persist($cadminA);
        $centreA->addAdmin($cadminA);
        $this->flush();

        [, , , $studentB] = $this->makeScenario();

        $this->loginAs($cadminA, $centreA);
        $this->client->request('GET', '/alumnado/' . $studentB->getId()->toRfc4122());

        self::assertResponseStatusCodeSame(404);
    }

    public function testShowOnlyDisplaysReportsAndSanctionsOfViewedAcademicYear(): void
    {
        [$teacher, $centre, $group, $student, $behavior] = $this->makeScenario();
        $cadmin = $this->makeTeacher('student.cadmin.5');
        $this->persist($cadmin);
        $centre->addAdmin($cadmin);
        $currentYearReport = $this->makeReport($student, $group, $teacher, $behavior);
        $this->flush();

        $pastYear      = (new AcademicYear())->setName('2024-2025')->setEducationalCentre($centre);
        $pastCourse = (new Course())->setName('DAW-Y0')->setAcademicYear($pastYear);
        $pastGroup  = (new Group())->setName('1ºA-Y0')->setCourse($pastCourse);
        $pastGroup->addStudent($student);
        $this->persist($pastYear, $pastCourse, $pastGroup);
        $pastReport = $this->makeReport($student, $pastGroup, $teacher, $behavior);
        $this->flush();

        $this->loginAs($cadmin, $centre);
        $this->viewPastYear($pastYear);
        $this->client->request('GET', '/alumnado/' . $student->getId()->toRfc4122());

        self::assertResponseIsSuccessful();
        $content = (string) $this->client->getResponse()->getContent();
        self::assertStringContainsString('/partes/' . $pastReport->getId()->toRfc4122(), $content);
        self::assertStringNotContainsString('/partes/' . $currentYearReport->getId()->toRfc4122(), $content);
    }

    // ── breadcrumb ───────────────────────────────────────────────────────────

    public function testShowDisplaysTutorshipBreadcrumbForGroupTutor(): void
    {
        [, $centre, $group, $student] = $this->makeScenario();
        $tutor = $this->makeTeacher('student.breadcrumb.tutor.20');
        $group->addTutor($tutor);
        $this->persist($tutor);
        $this->flush();

        $this->loginAs($tutor, $centre);
        $crawler = $this->client->request('GET', '/alumnado/' . $student->getId()->toRfc4122());

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('#breadcrumb a[href="/mi-tutoria"]');
        self::assertSelectorNotExists('#breadcrumb a[href$="/estudiantes"]');
        self::assertStringContainsString('García, Ana', $crawler->filter('#breadcrumb')->text());
    }

    public function testShowDisplaysCentreBreadcrumbForCentreAdmin(): void
    {
        [, $centre, , $student] = $this->makeScenario();
        $cadmin = $this->makeTeacher('student.breadcrumb.cadmin.21');
        $this->persist($cadmin);
        $centre->addAdmin($cadmin);
        $this->flush();

        $this->loginAs($cadmin, $centre);
        $this->client->request('GET', '/alumnado/' . $student->getId()->toRfc4122());

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('#breadcrumb a[href$="/estudiantes"]');
        self::assertSelectorNotExists('#breadcrumb a[href="/mi-tutoria"]');
    }

    public function testShowHidesBreadcrumbForPlainTeacherWhoIsNotTutorNorAdmin(): void
    {
        [$teacher, $centre, $group, $student] = $this->makeScenario();
        $other = $this->makeTeacher('student.breadcrumb.plain.22');
        $group->addTeacher($other, 'Matemáticas');
        $this->persist($other);
        $this->flush();

        $this->loginAs($other, $centre);
        $this->client->request('GET', '/alumnado/' . $student->getId()->toRfc4122());

        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('#breadcrumb');
    }

    // ── editContact ──────────────────────────────────────────────────────────

    public function testEditContactRedirectsAnonymousUser(): void
    {
        [, , , $student] = $this->makeScenario();

        $this->client->request('POST', '/alumnado/' . $student->getId()->toRfc4122() . '/contacto', [
            '_token' => 'irrelevant',
        ]);

        self::assertResponseRedirects();
        self::assertStringContainsString('/login', (string) $this->client->getResponse()->headers->get('Location'));
    }

    public function testEditContactDeniedForPlainGroupTeacher(): void
    {
        [$teacher, $centre, $group, $student] = $this->makeScenario();
        $other = $this->makeTeacher('student.edit.plain.10');
        $group->addTeacher($other, 'Matemáticas');
        $this->persist($other);
        $this->flush();

        $this->loginAs($other, $centre);
        $this->client->request('POST', '/alumnado/' . $student->getId()->toRfc4122() . '/contacto', [
            '_token'     => 'irrelevant',
            'tutorName1' => 'Intento no autorizado',
        ]);

        self::assertResponseStatusCodeSame(403);
    }

    public function testEditContactDeniedForCentreAdminWhoIsNotTutor(): void
    {
        [$teacher, $centre, $group, $student] = $this->makeScenario();
        $cadmin = $this->makeTeacher('student.edit.cadmin.11');
        $this->persist($cadmin);
        $centre->addAdmin($cadmin);
        $this->flush();

        $this->loginAs($cadmin, $centre);
        $this->client->request('POST', '/alumnado/' . $student->getId()->toRfc4122() . '/contacto', [
            '_token'     => 'irrelevant',
            'tutorName1' => 'Intento no autorizado',
        ]);

        self::assertResponseStatusCodeSame(403);
    }

    public function testEditContactDeniedWithInvalidCsrf(): void
    {
        [$teacher, $centre, $group, $student] = $this->makeScenario();
        $tutor = $this->makeTeacher('student.edit.badcsrf.12');
        $group->addTutor($tutor);
        $this->persist($tutor);
        $this->flush();

        $this->loginAs($tutor, $centre);
        $this->client->request('POST', '/alumnado/' . $student->getId()->toRfc4122() . '/contacto', [
            '_token'     => 'invalid-token',
            'tutorName1' => 'Intento no autorizado',
        ]);

        self::assertResponseStatusCodeSame(403);
    }

    public function testEditContactDeniedWhenViewingPastYear(): void
    {
        [$teacher, $centre, $group, $student] = $this->makeScenario();
        $tutor = $this->makeTeacher('student.edit.pastyear.13');
        $group->addTutor($tutor);
        $this->persist($tutor);
        $this->flush();

        $pastYear   = (new AcademicYear())->setName('2024-2025')->setEducationalCentre($centre);
        $pastCourse = (new Course())->setName('DAW-Y0')->setAcademicYear($pastYear);
        $pastGroup  = (new Group())->setName('1ºA-Y0')->setCourse($pastCourse);
        $pastGroup->addStudent($student);
        $pastGroup->addTutor($tutor);
        $this->persist($pastYear, $pastCourse, $pastGroup);

        $this->loginAs($tutor, $centre);
        $this->viewPastYear($pastYear);
        $this->client->request('POST', '/alumnado/' . $student->getId()->toRfc4122() . '/contacto', [
            '_token'     => 'irrelevant',
            'tutorName1' => 'Intento no autorizado',
        ]);

        self::assertResponseStatusCodeSame(403);
    }

    public function testExportDataDownloadsAZipForCentreAdmin(): void
    {
        [$teacher, $centre, $group, $student, $behavior] = $this->makeScenario();
        $cadmin = $this->makeTeacher('student.export.cadmin');
        $this->persist($cadmin);
        $centre->addAdmin($cadmin);
        $student->setTutorName1('María Tutora');
        $this->makeReport($student, $group, $teacher, $behavior);
        $this->makeSanction($student, $group, $teacher);
        $this->flush();

        $this->loginAs($cadmin, $centre);
        $crawler = $this->client->request('GET', '/alumnado/' . $student->getId()->toRfc4122());
        self::assertSame(1, $crawler->filter('a[href$="/datos"]')->count());

        $this->client->request('GET', '/alumnado/' . $student->getId()->toRfc4122() . '/datos');

        self::assertResponseIsSuccessful();
        self::assertSame('application/zip', $this->client->getResponse()->headers->get('Content-Type'));
        self::assertStringContainsString('datos-', (string) $this->client->getResponse()->headers->get('Content-Disposition'));

        // El ZIP temporal se borra al enviarlo: se lee el contenido que recibió el cliente.
        $path = tempnam(sys_get_temp_dir(), 'gestconv_test_zip_');
        self::assertIsString($path);
        file_put_contents($path, $this->client->getInternalResponse()->getContent());
        $zip = new \ZipArchive();
        self::assertTrue($zip->open($path));
        $names = [];
        for ($i = 0; $i < $zip->numFiles; ++$i) {
            $names[] = (string) $zip->getNameIndex($i);
        }
        self::assertContains('datos.json', $names);
        self::assertNotEmpty(array_filter($names, static fn (string $n): bool => str_starts_with($n, 'informes/convivencia-') && str_ends_with($n, '.pdf')));

        /** @var array{estudiante: array{nombre: string, tutor_legal_1: array{nombre: ?string}}, cursos: list<array{partes: list<mixed>, sanciones: list<mixed>}>} $json */
        $json = json_decode((string) $zip->getFromName('datos.json'), true, flags: \JSON_THROW_ON_ERROR);
        self::assertSame('María Tutora', $json['estudiante']['tutor_legal_1']['nombre']);
        self::assertCount(1, $json['cursos']);
        self::assertCount(1, $json['cursos'][0]['partes']);
        self::assertCount(1, $json['cursos'][0]['sanciones']);

        $zip->close();
        unlink($path);
    }

    public function testExportDataQueryCountDoesNotGrowWithTheNumberOfReportsAndSanctions(): void
    {
        [$teacher, $centre, $group, $student, $behavior] = $this->makeScenario();
        $cadmin = $this->makeTeacher('student.export.qcount');
        $this->persist($cadmin);
        $centre->addAdmin($cadmin);
        // 10 partes y 10 sanciones: con varias consultas por cada una (conductas, observaciones, comunicaciones, medidas, tareas…)
        // sería fácil pasar de cien.
        for ($i = 0; $i < 10; ++$i) {
            $this->makeReport($student, $group, $teacher, $behavior);
            $this->makeSanction($student, $group, $teacher);
        }
        $this->flush();
        $this->loginAs($cadmin, $centre);

        $queries = $this->countQueries('/alumnado/' . $student->getId()->toRfc4122() . '/datos');

        self::assertLessThanOrEqual(40, $queries, sprintf('Consultas de la exportación con 10 partes y 10 sanciones: %d (hoy son 31, las mismas que con una de cada).', $queries));
    }

    public function testExportDataDeniedForTeacherWhoIsNotAdmin(): void
    {
        [$teacher, $centre, , $student] = $this->makeScenario();

        $this->loginAs($teacher, $centre);
        $crawler = $this->client->request('GET', '/alumnado/' . $student->getId()->toRfc4122());
        self::assertSame(0, $crawler->filter('a[href$="/datos"]')->count());

        $this->client->request('GET', '/alumnado/' . $student->getId()->toRfc4122() . '/datos');
        self::assertResponseStatusCodeSame(403);
    }

    public function testEditContactSavesFieldsAndRedirectsForGroupTutor(): void
    {
        putenv('APP_LOG=true');
        $_ENV['APP_LOG']    = 'true';
        $_SERVER['APP_LOG'] = 'true';

        [$teacher, $centre, $group, $student] = $this->makeScenario();
        $tutor = $this->makeTeacher('student.edit.tutor.14');
        $group->addTutor($tutor);
        $this->persist($tutor);
        $this->flush();

        $this->loginAs($tutor, $centre);
        $studentId = $student->getId()->toRfc4122();
        $crawler   = $this->client->request('GET', '/alumnado/' . $studentId);
        $token     = $crawler->filter('form[action$="/contacto"] [name="_token"]')->first()->attr('value');

        $this->client->request('POST', '/alumnado/' . $studentId . '/contacto', [
            '_token'             => $token,
            'tutorName1'         => 'María Tutora',
            'tutorEmail1'        => 'maria@example.com',
            'tutorName2'         => '',
            'tutorEmail2'        => '',
            'contactPhone1'      => '600111222',
            'contactPhone1Notes' => 'Móvil',
            'contactPhone2'      => '',
            'contactPhone2Notes' => '',
            'contactPhone3'      => '',
            'contactPhone3Notes' => '',
            'details'            => 'Observaciones de prueba.',
        ]);

        self::assertResponseRedirects('/alumnado/' . $studentId);

        $this->em->clear();
        /** @var Student $reloaded */
        $reloaded = $this->em->getRepository(Student::class)->find($student->getId());
        self::assertSame('María Tutora', $reloaded->getTutorName1());
        self::assertSame('maria@example.com', $reloaded->getTutorEmail1());
        self::assertSame('600111222', $reloaded->getContactPhone1());
        self::assertSame('Observaciones de prueba.', $reloaded->getDetails());

        $logs = $this->em->getRepository(ActivityLog::class)->findAll();
        self::assertCount(1, $logs);
        self::assertSame('student.contact_updated', $logs[0]->getActionType());
        $changes = $logs[0]->getData()['changes'] ?? [];
        self::assertSame('María Tutora', $changes['tutorName1']['after'] ?? null);

        putenv('APP_LOG=false');
        $_ENV['APP_LOG']    = 'false';
        $_SERVER['APP_LOG'] = 'false';
    }

    // ── helpers ──────────────────────────────────────────────────────────────

    /**
     * @return array{0: Teacher, 1: EducationalCentre, 2: Group, 3: Student, 4: IncidentBehavior}
     */
    private function makeScenario(): array
    {
        $suffix    = (string) ++self::$scenarioCounter;
        $teacher   = $this->makeTeacher('student.teacher.' . uniqid('', false) . $suffix);
        $centre    = (new EducationalCentre())->setCode('5' . str_pad($suffix, 7, '0', STR_PAD_LEFT))->setName('IES Test')->setCity('Sevilla');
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

        $centre->setActiveAcademicYear($year);
        $group->addStudent($student);
        $this->persist($teacher, $centre, $year, $course, $group, $student, $category, $behavior);

        return [$teacher, $centre, $group, $student, $behavior];
    }

    private function makeTeacher(string $username): Teacher
    {
        return (new Teacher(new PersonName('Test', 'Teacher')))->setUsername($username);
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

    private function makeSanction(Student $student, Group $group, Teacher $registeredBy): Sanction
    {
        $academicYear = $group->getCourse()->getAcademicYear();

        $sanction = (new Sanction())
            ->setAcademicYear($academicYear)
            ->setStudent($student)
            ->setGroup($group)
            ->setRegisteredBy($registeredBy)
            ->setDetails('Detalles de prueba.')
            ->setNoMeasureApplied(false);

        $this->persist($sanction);

        return $sanction;
    }
}
