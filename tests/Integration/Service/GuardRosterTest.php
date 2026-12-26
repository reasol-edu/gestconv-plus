<?php

declare(strict_types=1);

namespace App\Tests\Integration\Service;

use App\Entity\AcademicYear;
use App\Entity\Absence;
use App\Entity\Activity;
use App\Entity\Course;
use App\Entity\EducationalCentre;
use App\Entity\Group;
use App\Entity\GroupTeacher;
use App\Entity\GuardCoverage;
use App\Entity\GuardCoverageKind;
use App\Entity\GuardLogEntry;
use App\Entity\GuardPost;
use App\Entity\GuardShift;
use App\Entity\PersonName;
use App\Entity\Teacher;
use App\Entity\TimeSlot;
use App\Repository\AbsenceRepository;
use App\Repository\GuardCoverageRepository;
use App\Repository\GuardLogEntryRepository;
use App\Repository\GuardShiftRepository;
use App\Service\GuardAccumulation;
use App\Service\GuardRoster;
use App\Service\GuardRosterException;
use App\Service\NonWorkingDayChecker;
use App\Tests\Integration\RepositoryTestCase;
use Symfony\Component\Clock\MockClock;

class GuardRosterTest extends RepositoryTestCase
{
    private EducationalCentre $centre;
    private AcademicYear $year;
    private TimeSlot $slot;
    private GuardPost $library;
    private GuardPost $room;
    private Teacher $ana;
    private Teacher $beto;
    private Teacher $carla;
    private Teacher $admin;
    private Teacher $outsider;
    private \DateTimeImmutable $date;

    protected function setUp(): void
    {
        parent::setUp();

        $this->centre = (new EducationalCentre())->setCode('41' . substr(md5(uniqid('', true)), 0, 6))->setName('IES')->setCity('Sevilla');
        $this->year   = (new AcademicYear())->setName('2026-2027')->setEducationalCentre($this->centre);
        $this->year->setDates(new \DateTimeImmutable('2026-09-15'), new \DateTimeImmutable('2027-06-30'));
        $this->centre->setActiveAcademicYear($this->year);

        $this->ana      = $this->teacher('Ana', 'Álvarez', 'ana');
        $this->beto     = $this->teacher('Beto', 'Blanco', 'beto');
        $this->carla    = $this->teacher('Carla', 'Cano', 'carla');
        $this->outsider = $this->teacher('Otto', 'Ortega', 'otto');
        $this->admin    = $this->teacher('Dir', 'Directora', 'dir');
        $this->centre->addAdmin($this->admin);

        $this->library = (new GuardPost())->setEducationalCentre($this->centre)->setName('Biblioteca')->setPosition(0);
        $this->room    = (new GuardPost())->setEducationalCentre($this->centre)->setName('Aula de convivencia')->setPosition(1);

        $this->slot = $this->makeSlot('3ª hora', '10:15', '11:10');
        $this->slot->addGuard($this->ana)->addGuard($this->beto)->addGuard($this->carla)->addGuardPost($this->library)->addGuardPost($this->room);

        $this->persist($this->centre, $this->year, $this->library, $this->room, $this->slot);
        $this->date = new \DateTimeImmutable('2026-12-14'); // lunes
    }

    // ── Minutos del tramo ────────────────────────────────────────────────────

    public function testSlotMinutesAreRoundedDownToAMultipleOfFive(): void
    {
        $roster = $this->roster();
        self::assertSame(55, $roster->slotMinutes($this->slot));

        $odd = $this->makeSlot('Raro', '10:17', '11:10');
        $this->persist($odd);
        self::assertSame(50, $roster->slotMinutes($odd));
    }

    // ── Orden y recomendado ──────────────────────────────────────────────────

    public function testCandidatesAreOrderedByAccumulatedMinutesThenByWhoWaitsLongest(): void
    {
        $this->pastShift($this->ana, $this->library, '2026-11-02', 60);
        $this->pastShift($this->beto, $this->library, '2026-11-09', 30);   // empate a 30 con Carla, pero más antiguo
        $this->pastShift($this->carla, $this->library, '2026-11-30', 30);

        $names = array_map(static fn ($c) => $c->teacher->getName()->getFirstName(), $this->roster()->candidates($this->slot, $this->date, $this->library));

        self::assertSame(['Beto', 'Carla', 'Ana'], $names);
        self::assertTrue($this->roster()->candidates($this->slot, $this->date, $this->library)[0]->recommended);
    }

    public function testNobodyWithoutTurnsComesBeforeThoseWhoHaveHadThem(): void
    {
        $this->pastShift($this->ana, $this->library, '2026-11-02', 30);

        $names = array_map(static fn ($c) => $c->teacher->getName()->getFirstName(), $this->roster()->candidates($this->slot, $this->date, $this->library));

        self::assertSame(['Beto', 'Carla', 'Ana'], $names);
    }

    public function testClassRoomAndEachPostKeepSeparateCounters(): void
    {
        $this->pastShift($this->ana, $this->library, '2026-11-02', 55);
        $this->pastShift($this->beto, null, '2026-11-02', 55);

        $inLibrary = array_map(static fn ($c) => $c->teacher->getName()->getFirstName(), $this->roster()->candidates($this->slot, $this->date, $this->library));
        $inClasses = array_map(static fn ($c) => $c->teacher->getName()->getFirstName(), $this->roster()->candidates($this->slot, $this->date, null));
        $inRoom    = array_map(static fn ($c) => $c->teacher->getName()->getFirstName(), $this->roster()->candidates($this->slot, $this->date, $this->room));

        self::assertSame(['Beto', 'Carla', 'Ana'], $inLibrary);
        self::assertSame(['Ana', 'Carla', 'Beto'], $inClasses);
        self::assertSame(['Ana', 'Beto', 'Carla'], $inRoom);
    }

    public function testOnlyShiftsOfTheSameWeeklySlotCount(): void
    {
        $otherSlot = $this->makeSlot('3ª hora martes', '10:15', '11:10');
        $otherSlot->setDayOfWeek(1);
        $this->persist($otherSlot);
        $coverage = new GuardCoverage($otherSlot, new \DateTimeImmutable('2026-11-03'), GuardCoverageKind::Post);
        $coverage->setGuardPost($this->library);
        $this->persist($coverage, new GuardShift($coverage, $this->ana, 55));

        $first = $this->roster()->candidates($this->slot, $this->date, $this->library)[0];

        self::assertSame('Ana', $first->teacher->getName()->getFirstName());
        self::assertSame(0, $first->accumulatedMinutes);
        self::assertSame(55, $first->courseMinutes);
    }

    public function testTeachersWithNoFreeTimeGoLastAndAreNotRecommended(): void
    {
        $roster = $this->roster();
        $roster->assignToPost($this->slot, $this->date, $this->library, $this->ana, null, $this->admin);

        $candidates = $roster->candidates($this->slot, $this->date, $this->room);

        self::assertSame('Ana', $candidates[2]->teacher->getName()->getFirstName());
        self::assertFalse($candidates[2]->isAvailable());
        self::assertSame(0, $candidates[2]->freeMinutes);
        self::assertTrue($candidates[0]->recommended);
        self::assertFalse($candidates[2]->recommended);
    }

    public function testAbsentGuardsAreNotCandidatesWhetherOrNotTheyHaveASubstitute(): void
    {
        $this->absence($this->ana, false);
        $this->absence($this->beto, true);

        $names = array_map(static fn ($c) => $c->teacher->getName()->getFirstName(), $this->roster()->candidates($this->slot, $this->date, null));

        self::assertSame(['Carla'], $names);
        $this->expectGuardError(GuardRosterException::NOT_AVAILABLE);
        $this->roster()->assignToPost($this->slot, $this->date, $this->library, $this->ana, null, $this->admin);
    }

    // ── Minutos y tope ───────────────────────────────────────────────────────

    public function testAssignWithoutMinutesGivesTheWholeSlot(): void
    {
        $shift = $this->roster()->assignToPost($this->slot, $this->date, $this->library, $this->ana, null, $this->ana);

        self::assertSame(55, $shift->getMinutes());
        self::assertFalse($shift->isReinforcement());
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('invalidMinutes')]
    public function testMinutesMustBePositiveMultiplesOfFive(int $minutes): void
    {
        $this->expectGuardError(GuardRosterException::INVALID_MINUTES);
        $this->roster()->assignToPost($this->slot, $this->date, $this->library, $this->ana, $minutes, $this->ana);
    }

    /** @return iterable<string, array{int}> */
    public static function invalidMinutes(): iterable
    {
        yield 'cero' => [0];
        yield 'negativo' => [-5];
        yield 'no múltiplo de 5' => [12];
        yield 'uno' => [1];
    }

    public function testATeacherCannotAddMoreMinutesThanTheSlotAcrossPosts(): void
    {
        $roster = $this->roster();
        $roster->assignToPost($this->slot, $this->date, $this->library, $this->ana, 30, $this->ana);

        try {
            $roster->assignToPost($this->slot, $this->date, $this->room, $this->ana, 30, $this->ana);
            self::fail('Debería superar el tope.');
        } catch (GuardRosterException $e) {
            self::assertSame(GuardRosterException::OVER_CAPACITY, $e->reason);
            self::assertSame(25, $e->params['free']);
        }

        $roster->assignToPost($this->slot, $this->date, $this->room, $this->ana, 25, $this->ana);
        self::assertSame(55, $roster->candidates($this->slot, $this->date, null)[2]->usedMinutes);
    }

    public function testSeveralPeopleCanShareAPostAndTakeTurns(): void
    {
        $roster = $this->roster();
        $roster->assignToPost($this->slot, $this->date, $this->library, $this->ana, 30, $this->ana);
        $roster->assignToPost($this->slot, $this->date, $this->library, $this->beto, 25, $this->ana);
        $roster->assignToPost($this->slot, $this->date, $this->library, $this->carla, 55, $this->ana);

        $coverage = $this->coverages()->findPostCoverage($this->slot, $this->date, $this->library);
        self::assertNotNull($coverage);
        self::assertCount(3, $coverage->getShifts());
        self::assertSame(110, $coverage->totalMinutes());
    }

    public function testAssigningTheSameTeacherAgainReplacesTheirMinutes(): void
    {
        $roster = $this->roster();
        $first  = $roster->assignToPost($this->slot, $this->date, $this->library, $this->ana, 30, $this->ana);
        $again  = $roster->assignToPost($this->slot, $this->date, $this->library, $this->ana, 45, $this->ana);

        self::assertSame($first->getId()->toRfc4122(), $again->getId()->toRfc4122());
        self::assertSame(45, $again->getMinutes());
        self::assertCount(1, $this->coverages()->findPostCoverage($this->slot, $this->date, $this->library)?->getShifts() ?? []);
    }

    public function testSetMinutesChecksTheCapAgainstTheOtherPosts(): void
    {
        $roster = $this->roster();
        $inLibrary = $roster->assignToPost($this->slot, $this->date, $this->library, $this->ana, 30, $this->ana);
        $roster->assignToPost($this->slot, $this->date, $this->room, $this->ana, 20, $this->ana);

        $roster->setMinutes($inLibrary, 35, $this->ana);
        self::assertSame(35, $inLibrary->getMinutes());

        try {
            $roster->setMinutes($inLibrary, 40, $this->ana);
            self::fail('Debería superar el tope.');
        } catch (GuardRosterException $e) {
            self::assertSame(GuardRosterException::OVER_CAPACITY, $e->reason);
            self::assertSame(35, $e->params['free']);
        }
    }

    // ── Puestos ──────────────────────────────────────────────────────────────

    public function testAPostNotEnabledInTheSlotOrInactiveCannotBeAssigned(): void
    {
        $patio = (new GuardPost())->setEducationalCentre($this->centre)->setName('Patio')->setPosition(2);
        $this->persist($patio);

        try {
            $this->roster()->assignToPost($this->slot, $this->date, $patio, $this->ana, null, $this->admin);
            self::fail('No está habilitado en el tramo.');
        } catch (GuardRosterException $e) {
            self::assertSame(GuardRosterException::NOT_FOUND, $e->reason);
        }

        $this->library->setActive(false);
        $this->flush();
        $this->expectGuardError(GuardRosterException::NOT_FOUND);
        $this->roster()->assignToPost($this->slot, $this->date, $this->library, $this->ana, null, $this->admin);
    }

    public function testAPostWithCoverageCannotBeDeletedFromTheDatabase(): void
    {
        $this->roster()->assignToPost($this->slot, $this->date, $this->library, $this->ana, 30, $this->ana);

        self::assertSame(1, $this->coverages()->countByPost($this->library));
        self::assertSame(0, $this->coverages()->countByPost($this->room));

        $this->expectException(\Doctrine\DBAL\Exception\ForeignKeyConstraintViolationException::class);
        if ($this->em->getConnection()->getDatabasePlatform() instanceof \Doctrine\DBAL\Platforms\SQLitePlatform) {
            $this->em->getConnection()->executeStatement('PRAGMA foreign_keys = ON');
        }
        $this->em->remove($this->library);
        $this->flush();
    }

    // ── Permisos y plazo ─────────────────────────────────────────────────────

    public function testOnlyThoseOnGuardOrManagementCanSeeAndEdit(): void
    {
        $roster = $this->roster();

        self::assertTrue($roster->canEdit($this->ana, $this->slot, $this->date));
        self::assertTrue($roster->canEdit($this->admin, $this->slot, $this->date));
        self::assertFalse($roster->canView($this->outsider, $this->slot, $this->date));

        $this->expectGuardError(GuardRosterException::FORBIDDEN);
        $roster->assignToPost($this->slot, $this->date, $this->library, $this->ana, null, $this->outsider);
    }

    public function testOnlyManagementCanAddReinforcements(): void
    {
        $roster = $this->roster();

        try {
            $roster->assignToPost($this->slot, $this->date, $this->library, $this->outsider, 30, $this->ana, true);
            self::fail('Un docente de guardia no puede añadir refuerzos.');
        } catch (GuardRosterException $e) {
            self::assertSame(GuardRosterException::NOT_AVAILABLE, $e->reason);
        }
        try {
            $roster->assignToPost($this->slot, $this->date, $this->library, $this->outsider, 30, $this->admin);
            self::fail('Sin marcar refuerzo tampoco.');
        } catch (GuardRosterException $e) {
            self::assertSame(GuardRosterException::NOT_AVAILABLE, $e->reason);
        }

        $shift = $roster->assignToPost($this->slot, $this->date, $this->library, $this->outsider, 30, $this->admin, true);
        self::assertTrue($shift->isReinforcement());

        // El refuerzo aparece entre los candidatos de ese día y puede ver y gestionar el tramo.
        $names = array_map(static fn ($c) => $c->teacher->getName()->getFirstName(), $roster->candidates($this->slot, $this->date, $this->room));
        self::assertContains('Otto', $names);
        self::assertTrue($roster->canView($this->outsider, $this->slot, $this->date));
        $other = array_values(array_filter($roster->candidates($this->slot, $this->date, $this->room), static fn ($c) => $c->teacher->getName()->getFirstName() === 'Otto'));
        self::assertTrue($other[0]->reinforcement);
    }

    public function testGuardsCanEditUntilTheNextSchoolDayButManagementAlways(): void
    {
        $shift = $this->roster()->assignToPost($this->slot, $this->date, $this->library, $this->ana, 30, $this->ana);

        // Martes 15 (siguiente día lectivo): todavía.
        $onTuesday = $this->roster('2026-12-15 08:00');
        $onTuesday->setMinutes($shift, 35, $this->ana);
        self::assertSame(35, $shift->getMinutes());

        // Miércoles 16: se cerró para el profesorado de guardia, no para la dirección.
        $onWednesday = $this->roster('2026-12-16 08:00');
        self::assertFalse($onWednesday->canEdit($this->ana, $this->slot, $this->date));
        self::assertTrue($onWednesday->canEdit($this->admin, $this->slot, $this->date));
        try {
            $onWednesday->setMinutes($shift, 40, $this->ana);
            self::fail('El plazo ya pasó.');
        } catch (GuardRosterException $e) {
            self::assertSame(GuardRosterException::CLOSED, $e->reason);
        }
        $onWednesday->setMinutes($shift, 40, $this->admin);
        self::assertSame(40, $shift->getMinutes());
    }

    public function testTheWeekendIsSkippedWhenCountingTheNextSchoolDay(): void
    {
        $friday = new \DateTimeImmutable('2026-12-11');
        $slot   = $this->makeSlot('Viernes', '10:15', '11:10');
        $slot->setDayOfWeek(4)->addGuard($this->ana);
        $slot->addGuardPost($this->library);
        $this->persist($slot);

        $shift = $this->roster('2026-12-14 08:00')->assignToPost($slot, $friday, $this->library, $this->ana, 30, $this->ana);   // lunes: el siguiente lectivo al viernes

        self::assertSame(30, $shift->getMinutes());
        self::assertFalse($this->roster('2026-12-15 08:00')->canEdit($this->ana, $slot, $friday));
    }

    // ── Clases a cubrir ──────────────────────────────────────────────────────

    public function testAssigningToAnActivityCreatesTheClassOnceWithItsLabels(): void
    {
        $roster   = $this->roster();
        $activity = $this->activity($this->beto, 'Matemáticas', '2ºB');

        $first  = $roster->assignToActivity($activity, $this->ana, 30, $this->ana);
        $second = $roster->assignToActivity($activity, $this->carla, 25, $this->ana);

        $coverage = $first->getCoverage();
        self::assertSame($coverage->getId()->toRfc4122(), $second->getCoverage()->getId()->toRfc4122());
        self::assertSame($this->beto->getName()->full(), $coverage->getAbsentLabel());
        self::assertSame('2ºB', $coverage->getGroupsLabel());
        self::assertSame('B-12', $coverage->getClassroom());
        self::assertSame(GuardCoverageKind::ClassRoom, $coverage->getKind());
        self::assertCount(1, $this->coverages()->findForSlotAndDate($this->slot, $this->date));
    }

    public function testASuddenClassCanBeAddedAssignedAndRemovedWhileEmpty(): void
    {
        $roster   = $this->roster();
        $coverage = $roster->addClass($this->slot, $this->date, $this->ana, $this->beto, '1ºA, 1ºB', 'A-3', 'Se ha ido por enfermedad');

        self::assertNull($coverage->getActivity());
        self::assertSame('Se ha ido por enfermedad', $coverage->getNote());

        $shift = $roster->assignToCoverage($coverage, $this->carla, 55, $this->ana);
        try {
            $roster->removeClass($coverage, $this->ana);
            self::fail('Tiene a alguien asignado.');
        } catch (GuardRosterException $e) {
            self::assertSame(GuardRosterException::IN_USE, $e->reason);
        }

        $roster->removeShift($shift, $this->ana);
        $roster->removeClass($coverage, $this->ana);
        self::assertSame([], $this->coverages()->findForSlotAndDate($this->slot, $this->date));
    }

    public function testAPostCoverageCannotBeRemovedAsAClass(): void
    {
        $shift = $this->roster()->assignToPost($this->slot, $this->date, $this->library, $this->ana, 30, $this->ana);
        $this->roster()->removeShift($shift, $this->ana);

        $this->expectGuardError(GuardRosterException::IN_USE);
        $this->roster()->removeClass($shift->getCoverage(), $this->ana);
    }

    // ── Historial ────────────────────────────────────────────────────────────

    public function testEveryChangeLeavesAnEntryInTheHistoryWithWhoAndWhat(): void
    {
        $roster = $this->roster();
        $roster->addClass($this->slot, $this->date, $this->admin, null, '3ºC', null, null);
        $shift = $roster->assignToPost($this->slot, $this->date, $this->library, $this->ana, 30, $this->beto);
        $roster->setMinutes($shift, 35, $this->carla);
        $roster->removeShift($shift, $this->admin);

        $history = $this->history()->findForSlotAndDate($this->slot, $this->date);
        $byAction = [];
        foreach ($history as $entry) {
            $byAction[$entry->getAction()][] = $entry;
        }

        self::assertCount(4, $history);
        self::assertSame($this->admin->getName()->full(), $byAction[GuardLogEntry::CLASS_ADDED][0]->getActorName());
        self::assertSame($this->beto->getName()->full(), $byAction[GuardLogEntry::ASSIGNED][0]->getActorName());
        self::assertSame($this->ana->getName()->full(), $byAction[GuardLogEntry::ASSIGNED][0]->getData()['teacher']);
        self::assertSame(30, $byAction[GuardLogEntry::ASSIGNED][0]->getData()['minutes']);
        self::assertSame('Biblioteca', $byAction[GuardLogEntry::ASSIGNED][0]->getData()['post']);
        self::assertSame(30, $byAction[GuardLogEntry::MINUTES_CHANGED][0]->getData()['from']);
        self::assertSame(35, $byAction[GuardLogEntry::MINUTES_CHANGED][0]->getData()['minutes']);
        self::assertSame($this->carla->getName()->full(), $byAction[GuardLogEntry::MINUTES_CHANGED][0]->getActorName());
        self::assertSame($this->admin->getName()->full(), $byAction[GuardLogEntry::REMOVED][0]->getActorName());
    }

    public function testAFailedAssignmentLeavesNoTraceInTheHistory(): void
    {
        $roster = $this->roster();
        try {
            $roster->assignToPost($this->slot, $this->date, $this->library, $this->ana, 7, $this->ana);
        } catch (GuardRosterException) {
        }

        self::assertSame([], $this->history()->findForSlotAndDate($this->slot, $this->date));
        self::assertSame([], $this->coverages()->findForSlotAndDate($this->slot, $this->date));
    }

    // ── Auxiliares ───────────────────────────────────────────────────────────

    private function expectGuardError(string $reason): void
    {
        $this->expectException(GuardRosterException::class);
        $this->expectExceptionMessage($reason);
    }

    private function roster(string $now = '2026-12-10 09:00'): GuardRoster
    {
        $container = self::getContainer();

        return new GuardRoster(
            $this->em,
            $this->coverages(),
            $this->shiftRepo(),
            $container->get(GuardAccumulation::class),
            $container->get(AbsenceRepository::class),
            $container->get(NonWorkingDayChecker::class),
            new MockClock($now),
        );
    }

    private function coverages(): GuardCoverageRepository
    {
        /** @var GuardCoverageRepository $repo */
        $repo = self::getContainer()->get(GuardCoverageRepository::class);

        return $repo;
    }

    private function shiftRepo(): GuardShiftRepository
    {
        /** @var GuardShiftRepository $repo */
        $repo = self::getContainer()->get(GuardShiftRepository::class);

        return $repo;
    }

    private function history(): GuardLogEntryRepository
    {
        /** @var GuardLogEntryRepository $repo */
        $repo = self::getContainer()->get(GuardLogEntryRepository::class);

        return $repo;
    }

    private function teacher(string $first, string $last, string $username): Teacher
    {
        $teacher = (new Teacher(new PersonName($first, $last)))->setUsername($username . uniqid('', false));
        $this->persist($teacher);

        return $teacher;
    }

    private function makeSlot(string $name, string $start, string $end): TimeSlot
    {
        return (new TimeSlot())
            ->setName($name)
            ->setDayOfWeek(0)
            ->setStartTime(new \DateTimeImmutable($start))
            ->setEndTime(new \DateTimeImmutable($end))
            ->setAcademicYear($this->year);
    }

    /** Un turno ya hecho en una fecha pasada del mismo tramo (`$post` null: un aula a cubrir). */
    private function pastShift(Teacher $teacher, ?GuardPost $post, string $date, int $minutes): void
    {
        $coverage = new GuardCoverage($this->slot, new \DateTimeImmutable($date), $post === null ? GuardCoverageKind::ClassRoom : GuardCoverageKind::Post);
        $coverage->setGuardPost($post);
        $this->persist($coverage, new GuardShift($coverage, $teacher, $minutes));
    }

    private function absence(Teacher $teacher, bool $substituted): void
    {
        $this->persist((new Absence())
            ->setTeacher($teacher)
            ->setAcademicYear($this->year)
            ->setStartDate($this->date)
            ->setEndDate($this->date)
            ->setHasSubstitute($substituted));
    }

    private function activity(Teacher $absent, string $subject, string $groupName): Activity
    {
        $course = (new Course())->setName('ESO')->setAcademicYear($this->year);
        $group  = (new Group())->setName($groupName)->setCourse($course);
        $this->persist($course, $group);
        $groupTeacher = new GroupTeacher($group, $absent, $subject);
        $this->persist($groupTeacher);

        $absence = (new Absence())->setTeacher($absent)->setAcademicYear($this->year)->setStartDate($this->date)->setEndDate($this->date);
        $this->persist($absence);
        $activity = (new Activity())
            ->setAbsence($absence)
            ->setDate($this->date)
            ->setTimeSlot($this->slot)
            ->setDescription('Hacer los ejercicios 1 a 5')
            ->setClassroom('B-12')
            ->addSubject($groupTeacher);
        $absence->addActivity($activity);
        $this->persist($activity);

        return $activity;
    }
}
