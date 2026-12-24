<?php

declare(strict_types=1);

namespace App\Tests\Integration\Repository;

use App\Entity\AcademicYear;
use App\Entity\Communication;
use App\Entity\CommunicationMethod;
use App\Entity\CommunicationResult;
use App\Entity\Course;
use App\Entity\EducationalCentre;
use App\Entity\EmailDigestItem;
use App\Entity\Group;
use App\Entity\GroupTeacher;
use App\Entity\PersonName;
use App\Entity\Sanction;
use App\Entity\SanctionTask;
use App\Entity\Student;
use App\Entity\Teacher;
use App\Repository\SanctionRepository;
use App\Repository\SanctionTaskRepository;
use App\Service\IncidentEmailNotifier;
use App\Tests\Integration\RepositoryTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

/**
 * Las fechas de vigencia de una sanción son días, no instantes: se comparan en la zona horaria de la aplicación. La batería corre
 * en UTC, donde la medianoche no cambia de día al convertirla; aquí se usa la de producción (Europe/Madrid).
 */
final class SanctionDatesInLocalTimeTest extends RepositoryTestCase
{
    use ClockSensitiveTrait;

    private string $previousTimezone;
    private EducationalCentre $centre;
    private AcademicYear $year;
    private Teacher $teacher;
    private Sanction $sanction;
    private SanctionTask $task;

    protected function setUp(): void
    {
        parent::setUp();
        $this->previousTimezone = date_default_timezone_get();
        date_default_timezone_set('Europe/Madrid');

        // Una sanción notificada del lunes 14 al viernes 18 de diciembre, con una tarea pendiente.
        $this->centre  = (new EducationalCentre())->setCode('41000999')->setName('IES')->setCity('Sevilla');
        $this->year    = (new AcademicYear())->setName('2026-2027')->setEducationalCentre($this->centre);
        $course        = (new Course())->setName('ESO')->setAcademicYear($this->year);
        $group         = (new Group())->setName('1ºA')->setCourse($course);
        $student       = (new Student(new PersonName('Ana', 'García')))->setStudentId('NIE-1');
        $this->teacher = (new Teacher(new PersonName('Test', 'Docente')))->setUsername('docente')->setEmail('docente@example.org');
        $groupTeacher  = new GroupTeacher($group, $this->teacher, 'Lengua');
        $this->centre->setActiveAcademicYear($this->year);
        $this->centre->addAdmin($this->teacher);
        $method         = (new CommunicationMethod())->setEducationalCentre($this->centre)->setName('Teléfono')->setPosition(0)->setActive(true);
        $this->sanction = (new Sanction())
            ->setAcademicYear($this->year)
            ->setStudent($student)
            ->setGroup($group)
            ->setRegisteredBy($this->teacher)
            ->setDetails('Detalles')
            ->setEffectiveFrom(new \DateTimeImmutable('2026-12-14'))
            ->setEffectiveTo(new \DateTimeImmutable('2026-12-18'));
        $this->task    = new SanctionTask($this->sanction, $groupTeacher);
        $communication = Communication::forSanction($this->sanction, $method, $this->teacher, new \DateTimeImmutable('2026-12-10 10:00'), CommunicationResult::Notified, null);
        $this->persist($this->centre, $this->year, $course, $group, $student, $this->teacher, $groupTeacher, $method, $this->sanction, $this->task, $communication);
        $this->sanction->setNotifiedCommunication($communication);
        $this->flush();
    }

    protected function tearDown(): void
    {
        date_default_timezone_set($this->previousTimezone);
        parent::tearDown();
    }

    /** @return iterable<string, array{string, int}> */
    public static function days(): iterable
    {
        yield 'el día antes'    => ['2026-12-13', 0];
        yield 'el primer día'   => ['2026-12-14', 1];
        yield 'a la mitad'      => ['2026-12-16', 1];
        yield 'el último día'   => ['2026-12-18', 1];
        yield 'el día después'  => ['2026-12-19', 0];
    }

    #[DataProvider('days')]
    public function testASanctionIsInEffectFromItsFirstToItsLastDay(string $day, int $expected): void
    {
        self::mockTime(new \DateTimeImmutable($day . ' 10:00'));
        $repository = $this->sanctions();

        self::assertCount($expected, $repository->createFilteredQuery($this->centre, $this->teacher, $this->year, ['effectiveToday' => true])->getResult(), 'filtro «Vigentes hoy»');
        self::assertSame($expected, $repository->countActiveByCentre($this->centre, $this->teacher, new \DateTimeImmutable($day), $this->year), 'tarjeta del panel');
    }

    public function testTheWeeklyWidgetIncludesASanctionThatStartsOrEndsOnTheEdgeOfTheWeek(): void
    {
        $between = fn (string $from, string $to): int => count($this->sanctions()->findActiveForTeacherInDateRange(
            $this->centre,
            $this->teacher,
            $this->year,
            new \DateTimeImmutable($from),
            new \DateTimeImmutable($to),
        ));

        self::assertSame(1, $between('2026-12-08', '2026-12-14'));
        self::assertSame(1, $between('2026-12-18', '2026-12-24'));
        self::assertSame(0, $between('2026-12-07', '2026-12-13'));
        self::assertSame(0, $between('2026-12-19', '2026-12-25'));
    }

    public function testTheTaskReminderReachesTheLastDayOfTheNoticePeriod(): void
    {
        /** @var SanctionTaskRepository $tasks */
        $tasks  = self::getContainer()->get(SanctionTaskRepository::class);
        $within = fn (string $from, string $to): int => count($tasks->findIncompleteStartingWithin($this->centre, new \DateTimeImmutable($from), new \DateTimeImmutable($to)));

        self::assertSame(1, $within('2026-12-13', '2026-12-14'), 'con un día de antelación avisa la víspera');
        self::assertSame(1, $within('2026-12-14', '2026-12-15'), 'el mismo día');
        self::assertSame(0, $within('2026-12-12', '2026-12-13'));
        self::assertSame(0, $within('2026-12-15', '2026-12-16'));
    }

    public function testTheReminderCountsCalendarDaysWhateverTheTime(): void
    {
        /** @var IncidentEmailNotifier $notifier */
        $notifier = self::getContainer()->get(IncidentEmailNotifier::class);
        foreach (['2026-12-13 07:00', '2026-12-14 07:00', '2026-12-11 23:30'] as $now) {
            self::mockTime(new \DateTimeImmutable($now));
            $notifier->sanctionTasksReminder($this->teacher, [$this->task]);
        }

        $counts = array_map(static fn (EmailDigestItem $i): mixed => $i->getParams()['%count%'], $this->em->getRepository(EmailDigestItem::class)->findAll());
        sort($counts);
        self::assertSame([0, 1, 3], $counts, 'empieza hoy, mañana y en tres días');
    }

    private function sanctions(): SanctionRepository
    {
        /** @var SanctionRepository $repository */
        $repository = self::getContainer()->get(SanctionRepository::class);

        return $repository;
    }
}
