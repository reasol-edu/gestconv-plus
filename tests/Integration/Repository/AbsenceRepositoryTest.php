<?php

declare(strict_types=1);

namespace App\Tests\Integration\Repository;

use App\Entity\AcademicYear;
use App\Entity\Absence;
use App\Entity\Activity;
use App\Entity\TeacherSubstitution;
use App\Entity\TimeSlot;
use App\Entity\EducationalCentre;
use App\Entity\PersonName;
use App\Entity\Teacher;
use App\Repository\AbsenceRepository;
use App\Repository\ActivityRepository;
use App\Service\AbsenceCover;
use App\Service\UncoveredAbsence;
use App\Tests\Integration\RepositoryTestCase;

class AbsenceRepositoryTest extends RepositoryTestCase
{
    private AbsenceRepository $repo;

    protected function setUp(): void
    {
        parent::setUp();

        /** @var AbsenceRepository $repo */
        $repo       = self::getContainer()->get(AbsenceRepository::class);
        $this->repo = $repo;
    }

    public function testCreateFilteredQueryIsScopedToTheGivenYear(): void
    {
        $yearA = $this->makeYear();
        $yearB = $this->makeYear();
        $this->makeAbsence($yearA, $this->makeTeacher('a'));
        $this->makeAbsence($yearB, $this->makeTeacher('b'));

        $results = $this->repo->createFilteredQuery($yearA)->getResult();

        self::assertCount(1, $results);
    }

    public function testCreateFilteredQueryFiltersByTeacher(): void
    {
        $year     = $this->makeYear();
        $teacherA = $this->makeTeacher('teacher.a');
        $teacherB = $this->makeTeacher('teacher.b');
        $this->makeAbsence($year, $teacherA);
        $this->makeAbsence($year, $teacherB);

        $results = $this->repo->createFilteredQuery($year, ['teacherId' => $teacherA->getId()->toRfc4122()])->getResult();

        self::assertCount(1, $results);
        self::assertSame($teacherA->getId()->toRfc4122(), $results[0]->getTeacher()->getId()->toRfc4122());
    }

    public function testCreateFilteredQueryFiltersByDateRangeUsingOverlapSemantics(): void
    {
        $year    = $this->makeYear();
        $teacher = $this->makeTeacher('overlap');
        $before  = $this->makeAbsence($year, $teacher, '2026-01-01', '2026-01-05');
        $inside  = $this->makeAbsence($year, $teacher, '2026-01-10', '2026-01-12');
        $after   = $this->makeAbsence($year, $teacher, '2026-01-20', '2026-01-25');

        $results = $this->repo->createFilteredQuery($year, [
            'dateFrom' => '2026-01-08',
            'dateTo'   => '2026-01-15',
        ])->getResult();

        self::assertCount(1, $results);
        self::assertSame($inside->getId()->toRfc4122(), $results[0]->getId()->toRfc4122());
    }

    public function testAbsencesWithASubstituteAreOnlyInTheListing(): void
    {
        $year    = $this->makeYear();
        $covered = $this->makeAbsence($year, $this->makeTeacher('covered'), '2026-01-10', '2026-01-12');
        $covered->setHasSubstitute(true);
        $open = $this->makeAbsence($year, $this->makeTeacher('open'), '2026-01-10', '2026-01-12');
        $this->flush();

        // El listado de ausencias las trae todas; el calendario y «quién falta hoy» no traen las cubiertas.
        self::assertCount(2, $this->repo->createFilteredQuery($year)->getResult());
        self::assertSame(
            [$open->getId()->toRfc4122()],
            array_map(static fn (UncoveredAbsence $a): string => $a->absence->getId()->toRfc4122(), $this->repo->findWithDatesForAcademicYear($year)),
        );
        self::assertSame(
            [$open->getTeacher()->getId()->toRfc4122()],
            array_map(static fn (Teacher $t): string => $t->getId()->toRfc4122(), $this->repo->findTeachersAbsentOn($year, new \DateTimeImmutable('2026-01-11'))),
        );
    }

    public function testTheDaysOfASubstitutionAreCoveredWithoutMarkingTheAbsence(): void
    {
        $year = $this->makeYear();
        $ana  = $this->makeTeacher('ana.baja');
        $nico = $this->makeTeacher('nico.sustituto');
        $long = $this->makeAbsence($year, $ana, '2026-01-12', '2026-01-30');
        $past = $this->makeAbsence($year, $ana, '2026-01-20', '2026-01-21');
        $sick = $this->makeAbsence($year, $nico, '2026-01-22', '2026-01-22');
        $slot = (new TimeSlot())->setAcademicYear($year)->setDayOfWeek(0)->setName('1ª')->setStartTime(new \DateTimeImmutable('08:00'))->setEndTime(new \DateTimeImmutable('09:00'));
        $done = new TeacherSubstitution($year, $ana, $nico, new \DateTimeImmutable('2026-01-19'));
        $done->end(new \DateTimeImmutable('2026-01-26'));
        $this->persist($slot, $done);
        foreach (['2026-01-12', '2026-01-19', '2026-01-26'] as $day) {
            $this->persist((new Activity())->setAbsence($long)->setDate(new \DateTimeImmutable($day))->setTimeSlot($slot)->setDescription('Lectura'));
        }
        $this->flush();

        // En el calendario sale hasta la víspera de que llegue el sustituto y desde que deja de estar.
        self::assertSame(
            ['2026-01-12..2026-01-18', '2026-01-26..2026-01-30', '2026-01-22..2026-01-22'],
            array_map(static fn (UncoveredAbsence $a): string => $a->start->format('Y-m-d') . '..' . $a->end->format('Y-m-d'), $this->repo->findWithDatesForAcademicYear($year)),
        );

        $days  = array_map(static fn (string $d): \DateTimeImmutable => new \DateTimeImmutable($d), ['2026-01-16', '2026-01-19', '2026-01-22', '2026-01-26']);
        $names = static fn (array $teachers): array => array_map(static fn (Teacher $t): string => implode('.', array_slice(explode('.', (string) $t->getUsername()), 0, 2)), $teachers);
        $byDay = array_map($names, $this->repo->findTeachersAbsentOnDays($year, $days));
        self::assertSame(['2026-01-16' => ['ana.baja'], '2026-01-19' => [], '2026-01-22' => ['nico.sustituto'], '2026-01-26' => ['ana.baja']], $byDay);
        foreach ($days as $day) {
            self::assertSame($byDay[$day->format('Y-m-d')], $names($this->repo->findTeachersAbsentOn($year, $day)));
        }

        $activities = self::getContainer()->get(ActivityRepository::class);
        $count      = static fn (string $day): array => [
            count($activities->findByAcademicYearAndDate($year, new \DateTimeImmutable($day))),
            count($activities->findByTimeSlotAndDate($slot, new \DateTimeImmutable($day))),
        ];
        self::assertSame([[1, 1], [0, 0], [1, 1]], array_map($count, ['2026-01-12', '2026-01-19', '2026-01-26']));

        $cover = self::getContainer()->get(AbsenceCover::class);
        self::assertSame([false, true, false], array_map($cover->isCovered(...), [$long, $past, $sick]));
    }

    public function testAbsentTeachersForSeveralDaysMatchTheOneDayQueryForEachDay(): void
    {
        $year = $this->makeYear();
        $ana  = $this->makeAbsence($year, $this->makeTeacher('ana.multi'), '2026-01-12', '2026-01-14');
        $luis = $this->makeAbsence($year, $this->makeTeacher('luis.multi'), '2026-01-14', '2026-01-14');
        $this->makeAbsence($year, $this->makeTeacher('cubierta.multi'), '2026-01-12', '2026-01-16')->setHasSubstitute(true);
        $this->makeAbsence($this->makeYear(), $this->makeTeacher('otro.curso.multi'), '2026-01-12', '2026-01-16');
        $this->flush();

        $days = array_map(static fn (string $d): \DateTimeImmutable => new \DateTimeImmutable($d), ['2026-01-11', '2026-01-12', '2026-01-13', '2026-01-14', '2026-01-15']);
        $ids  = static fn (array $teachers): array => array_map(static fn (Teacher $t): string => $t->getId()->toRfc4122(), $teachers);

        $byDay = $this->repo->findTeachersAbsentOnDays($year, $days);

        self::assertSame(['2026-01-11', '2026-01-12', '2026-01-13', '2026-01-14', '2026-01-15'], array_keys($byDay));
        foreach ($days as $day) {
            self::assertSame($ids($this->repo->findTeachersAbsentOn($year, $day)), $ids($byDay[$day->format('Y-m-d')]), $day->format('Y-m-d'));
        }
        self::assertSame([], $byDay['2026-01-11'], 'Un día sin ausencias lleva lista vacía.');
        self::assertCount(2, $byDay['2026-01-14']);
        self::assertSame([], $this->repo->findTeachersAbsentOnDays($year, []));
        self::assertNotNull($ana);
        self::assertNotNull($luis);
    }

    public function testCreateFilteredQueryIgnoresInvalidDates(): void
    {
        $year = $this->makeYear();
        $this->makeAbsence($year, $this->makeTeacher('invalid.date'));

        $results = $this->repo->createFilteredQuery($year, ['dateFrom' => 'no es una fecha'])->getResult();

        self::assertCount(1, $results);
    }

    public function testCreateFilteredQueryOrdersByEndDateDescending(): void
    {
        $year    = $this->makeYear();
        $teacher = $this->makeTeacher('ordering');
        $earlier = $this->makeAbsence($year, $teacher, '2026-01-01', '2026-01-05');
        $later   = $this->makeAbsence($year, $teacher, '2026-02-01', '2026-02-05');

        $results = $this->repo->createFilteredQuery($year)->getResult();

        self::assertCount(2, $results);
        self::assertSame($later->getId()->toRfc4122(), $results[0]->getId()->toRfc4122());
        self::assertSame($earlier->getId()->toRfc4122(), $results[1]->getId()->toRfc4122());
    }

    public function testFindWithDatesForAcademicYearIsScopedToTheGivenYearAndOrderedByStartDate(): void
    {
        $yearA = $this->makeYear();
        $yearB = $this->makeYear();
        $teacher = $this->makeTeacher('with.dates');
        $this->makeAbsence($yearB, $teacher);
        $later   = $this->makeAbsence($yearA, $teacher, '2026-02-01', '2026-02-05');
        $earlier = $this->makeAbsence($yearA, $teacher, '2026-01-01', '2026-01-05');

        $results = $this->repo->findWithDatesForAcademicYear($yearA);

        self::assertCount(2, $results);
        self::assertSame($earlier->getId()->toRfc4122(), $results[0]->absence->getId()->toRfc4122());
        self::assertSame($later->getId()->toRfc4122(), $results[1]->absence->getId()->toRfc4122());
    }

    // ── helpers ──────────────────────────────────────────────────────────────

    private function makeYear(): AcademicYear
    {
        $centre = (new EducationalCentre())->setCode('41' . str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT))->setName('IES')->setCity('Sevilla');
        $year   = (new AcademicYear())->setName('2025-2026')->setEducationalCentre($centre);
        $this->persist($centre, $year);

        return $year;
    }

    private function makeTeacher(string $username): Teacher
    {
        $teacher = (new Teacher(new PersonName('Test', 'Teacher')))->setUsername($username . '.' . uniqid('', true));
        $this->persist($teacher);

        return $teacher;
    }

    private function makeAbsence(AcademicYear $year, Teacher $teacher, string $start = '2026-01-01', string $end = '2026-01-05'): Absence
    {
        $absence = (new Absence())
            ->setTeacher($teacher)
            ->setAcademicYear($year)
            ->setStartDate(new \DateTimeImmutable($start))
            ->setEndDate(new \DateTimeImmutable($end));
        $this->persist($absence);

        return $absence;
    }
}
