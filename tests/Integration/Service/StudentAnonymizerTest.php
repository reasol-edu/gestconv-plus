<?php

declare(strict_types=1);

namespace App\Tests\Integration\Service;

use App\Entity\AcademicYear;
use App\Entity\Communication;
use App\Entity\CommunicationMethod;
use App\Entity\CommunicationResult;
use App\Entity\Course;
use App\Entity\DailyNote;
use App\Entity\DailyNoteType;
use App\Entity\EducationalCentre;
use App\Entity\Group;
use App\Entity\GroupTeacher;
use App\Entity\IncidentReport;
use App\Entity\IncidentReportObservation;
use App\Entity\PersonName;
use App\Entity\Sanction;
use App\Entity\SanctionTask;
use App\Entity\SanctionTaskAttachment;
use App\Entity\Student;
use App\Entity\Teacher;
use App\Service\StudentAnonymizer;
use App\Tests\Integration\RepositoryTestCase;

class StudentAnonymizerTest extends RepositoryTestCase
{
    private StudentAnonymizer $anonymizer;
    private EducationalCentre $centre;
    private AcademicYear $oldYear;
    private AcademicYear $currentYear;
    private Group $oldGroup;
    private Group $newGroup;
    private Teacher $teacher;
    private int $number = 0;

    protected function setUp(): void
    {
        parent::setUp();

        /** @var StudentAnonymizer $anonymizer */
        $anonymizer       = self::getContainer()->get(StudentAnonymizer::class);
        $this->anonymizer = $anonymizer;

        $this->centre      = (new EducationalCentre())->setCode('41000888')->setName('IES')->setCity('Sevilla');
        $this->oldYear     = (new AcademicYear())->setName('2019-2020')->setEducationalCentre($this->centre);
        $this->oldYear->setDates(new \DateTimeImmutable('2019-09-15'), new \DateTimeImmutable('2020-09-14'));
        $this->currentYear = (new AcademicYear())->setName('2025-2026')->setEducationalCentre($this->centre);
        $this->currentYear->setDates(new \DateTimeImmutable('2025-09-15'), new \DateTimeImmutable('2099-09-14'));
        $oldCourse         = (new Course())->setName('DAW')->setAcademicYear($this->oldYear);
        $newCourse         = (new Course())->setName('DAW')->setAcademicYear($this->currentYear);
        $this->oldGroup    = (new Group())->setName('1ºA')->setCourse($oldCourse);
        $this->newGroup    = (new Group())->setName('2ºA')->setCourse($newCourse);
        $this->teacher     = (new Teacher(new PersonName('Pro', 'Fesor')))->setUsername('profesor');
        $this->persist($this->centre, $this->oldYear, $this->currentYear, $oldCourse, $newCourse, $this->oldGroup, $this->newGroup, $this->teacher);
        $this->centre->setActiveAcademicYear($this->currentYear);
        $this->flush();
    }

    public function testOnlyClosedYearsThatAreNotActiveCanBeAnonymized(): void
    {
        self::assertTrue($this->anonymizer->isAnonymizable($this->oldYear));
        self::assertFalse($this->anonymizer->isAnonymizable($this->currentYear));
    }

    public function testRefusesToAnonymizeTheActiveYear(): void
    {
        $this->expectException(\DomainException::class);
        $this->anonymizer->anonymize($this->currentYear);
    }

    public function testAnonymizesStudentsWhoLeftAndKeepsTheOnesStillInTheCentre(): void
    {
        $left   = $this->student('Ana', 'García', 'NIE-1', [$this->oldGroup]);
        $stays  = $this->student('Luis', 'López', 'NIE-2', [$this->oldGroup, $this->newGroup]);
        $leftReport  = $this->report($left, 'Insultó a Pedro');
        $staysReport = $this->report($stays, 'Habló en clase');
        $sanction    = $this->sanction($left, 'Detalle con datos personales');

        self::assertSame(1, $this->anonymizer->count($this->oldYear));
        self::assertSame(1, $this->anonymizer->anonymize($this->oldYear));

        $this->em->clear();
        $left  = $this->reload(Student::class, $left->getId());
        $stays = $this->reload(Student::class, $stays->getId());

        self::assertStringStartsWith('anon-', $left->getStudentId());
        self::assertStringContainsString('Anonimizado', $left->getName()->full());
        self::assertStringNotContainsString('García', $left->getName()->full());
        self::assertNull($left->getTutorName1());
        self::assertNull($left->getTutorEmail1());
        self::assertNull($left->getContactPhone1());
        self::assertNull($left->getDetails());

        self::assertSame('NIE-2', $stays->getStudentId());
        self::assertSame('López', $stays->getName()->getLastName());
        self::assertSame('Madre', $stays->getTutorName1());

        $leftReport = $this->reload(IncidentReport::class, $leftReport->getId());
        self::assertSame('Datos anonimizados', $leftReport->getDescription());
        self::assertNull($leftReport->getAssignedTasks());
        self::assertSame('Datos anonimizados', $leftReport->getObservations()->first()->getText());
        self::assertNull($leftReport->getCommunications()->first()->getDescription());
        // Lo estadístico se conserva.
        self::assertSame($this->oldGroup->getId()->toRfc4122(), $leftReport->getGroup()->getId()->toRfc4122());

        $staysReport = $this->reload(IncidentReport::class, $staysReport->getId());
        self::assertSame('Habló en clase', $staysReport->getDescription());

        $sanction = $this->reload(Sanction::class, $sanction->getId());
        self::assertSame('Datos anonimizados', $sanction->getDetails());
        self::assertNull($sanction->getShareCode());
        self::assertNull($sanction->getTasks()->first()->getDescription());
        self::assertCount(0, $sanction->getTasks()->first()->getAttachments());
        self::assertSame(0, (int) $this->em->createQuery('SELECT COUNT(a.id) FROM ' . SanctionTaskAttachment::class . ' a')->getSingleScalarResult());

        $note = $this->em->createQuery('SELECT n FROM ' . DailyNote::class . ' n WHERE n.student = :s')->setParameter('s', $left->getId(), 'uuid')->getSingleResult();
        self::assertNull($note->getObservations());
    }

    /** Con la zona horaria de la aplicación (Madrid), la fecha de fin del curso no debe correrse un día al compararla en la consulta. */
    public function testEligibilityDoesNotDependOnTheServerTimezone(): void
    {
        $previous = date_default_timezone_get();
        date_default_timezone_set('Europe/Madrid');
        try {
            $this->oldYear->setDates(new \DateTimeImmutable('2019-09-15'), new \DateTimeImmutable('2020-09-14'));
            $this->flush();
            $this->student('Ana', 'García', 'NIE-1', [$this->oldGroup]);

            self::assertSame(1, $this->anonymizer->count($this->oldYear));
        } finally {
            date_default_timezone_set($previous);
        }
    }

    public function testClearsTheObservationsOfTheVisitsToExpulsionDestinations(): void
    {
        $left = $this->student('Ana', 'García', 'NIE-1', [$this->oldGroup]);
        $room = (new \App\Entity\GuardPost())->setEducationalCentre($this->centre)->setName('Aula de convivencia')->setAcceptsReferrals(true)->setPosition(0);
        $this->persist($room);
        $visit = (new \App\Entity\StudentReferral($this->oldYear, $left, $this->oldGroup, $room, new \DateTimeImmutable('2020-01-10'), \App\Entity\ReferralStatus::Left))
            ->setObservations('Habló de su familia');
        $this->persist($visit);

        $this->anonymizer->anonymize($this->oldYear);

        $this->em->clear();
        $visit = $this->reload(\App\Entity\StudentReferral::class, $visit->getId());
        self::assertNull($visit->getObservations());
        self::assertSame('Left', $visit->getStatus()->name, 'lo estadístico se conserva');
    }

    public function testAnonymizingTwiceDoesNothingTheSecondTime(): void
    {
        $this->student('Ana', 'García', 'NIE-1', [$this->oldGroup]);

        self::assertSame(1, $this->anonymizer->anonymize($this->oldYear));
        self::assertSame(0, $this->anonymizer->anonymize($this->oldYear));
    }

    /**
     * @template T of object
     * @param class-string<T> $class
     * @return T
     */
    private function reload(string $class, mixed $id): object
    {
        $entity = $this->em->getRepository($class)->find($id);
        self::assertNotNull($entity);

        return $entity;
    }

    /** @param list<Group> $groups */
    private function student(string $first, string $last, string $nie, array $groups): Student
    {
        $student = (new Student(new PersonName($first, $last)))
            ->setStudentId($nie)
            ->setDetails('Alergia')
            ->setTutorName1('Madre')
            ->setTutorEmail1('madre@ejemplo.local')
            ->setContactPhone1('600000000');
        foreach ($groups as $group) {
            $group->addStudent($student);
        }
        $this->persist($student);

        return $student;
    }

    private function report(Student $student, string $description): IncidentReport
    {
        $report = (new IncidentReport())
            ->setAcademicYear($this->oldYear)
            ->setNumber(++$this->number)
            ->setStudent($student)
            ->setGroup($this->oldGroup)
            ->setRegisteredBy($this->teacher)
            ->setOccurredAt(new \DateTimeImmutable('2020-01-10'))
            ->setDescription($description)
            ->setExpelledFromClass(true)
            ->setAssignedTasks('Copiar el tema 3');
        $this->persist($report);

        $method = (new CommunicationMethod())->setEducationalCentre($this->centre)->setName('Teléfono' . $this->number)->setPosition(0);
        $this->persist($method);
        $communication = Communication::forIncidentReport($report, $method, $this->teacher, new \DateTimeImmutable('2020-01-11'), CommunicationResult::Notified, 'Habló con la madre');
        $this->persist($communication, new IncidentReportObservation($report, $this->teacher, new \DateTimeImmutable('2020-01-12'), 'Observación con nombres'));

        return $report;
    }

    private function sanction(Student $student, string $details): Sanction
    {
        $sanction = (new Sanction())
            ->setAcademicYear($this->oldYear)
            ->setStudent($student)
            ->setGroup($this->oldGroup)
            ->setRegisteredBy($this->teacher)
            ->setDetails($details)
            ->setNoMeasureApplied(true)
            ->setNoMeasureReason('Sin medida por familia')
            ->setShareCode('abc123');
        $this->persist($sanction);

        $groupTeacher = new GroupTeacher($this->oldGroup, $this->teacher, 'Lengua');
        $this->persist($groupTeacher);
        $task = new SanctionTask($sanction, $groupTeacher);
        $task->setDescription('Tareas con nombre de alumno');
        $this->persist($task);
        $this->persist(new SanctionTaskAttachment($task, 'trabajo-ana.pdf', 'application/pdf', 3, 'abc'));

        $type = (new DailyNoteType())->setEducationalCentre($this->centre)->setName('Retraso')->setPosition(0);
        $this->persist($type);
        $this->persist((new DailyNote())
            ->setAcademicYear($this->oldYear)
            ->setStudent($student)
            ->setGroup($this->oldGroup)
            ->setType($type)
            ->setRegisteredBy($this->teacher)
            ->setObservations('Nota con datos personales'));

        return $sanction;
    }
}
