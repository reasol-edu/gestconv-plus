<?php

declare(strict_types=1);

namespace App\Tests\Integration\Service;

use App\Entity\AcademicYear;
use App\Entity\Course;
use App\Entity\EducationalCentre;
use App\Entity\Group;
use App\Entity\GuardCoverage;
use App\Entity\GuardCoverageKind;
use App\Entity\GuardPost;
use App\Entity\GuardShift;
use App\Entity\PersonName;
use App\Entity\Sanction;
use App\Entity\SanctionTask;
use App\Entity\Student;
use App\Entity\Teacher;
use App\Entity\TeacherSubstitution;
use App\Entity\TimeSlot;
use App\Repository\AbsenceRepository;
use App\Service\GuardAccumulation;
use App\Service\GuardRoster;
use App\Service\GuardStatisticsService;
use App\Service\TeacherReplacement;
use App\Service\TeacherReplacementException;
use App\Tests\Integration\RepositoryTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

/** Sustituir a un docente y terminar la sustitución: lo que se copia, lo que se quita y a quién se le cuentan las guardias. */
class TeacherReplacementTest extends RepositoryTestCase
{
    use ClockSensitiveTrait;

    private const array NOTHING = ['profiles' => 0, 'tutorships' => 0, 'subjects' => 0, 'guards' => 0];

    private EducationalCentre $centre;
    private AcademicYear $year;
    private Group $groupA;
    private Group $groupB;
    private TimeSlot $slot;
    private TimeSlot $slot2;
    private GuardPost $library;
    private Teacher $old;
    private Teacher $new;
    private Teacher $third;

    protected function setUp(): void
    {
        self::mockTime('2026-01-12 10:00:00'); // lunes
        parent::setUp();

        $this->centre = (new EducationalCentre())->setCode('43555555')->setName('IES Sustitución')->setCity('Sevilla');
        $this->year   = (new AcademicYear())->setName('2025-2026')->setEducationalCentre($this->centre);
        $course       = (new Course())->setName('1º ESO')->setAcademicYear($this->year);
        $this->groupA = (new Group())->setName('1ºA')->setCourse($course);
        $this->groupB = (new Group())->setName('1ºB')->setCourse($course);
        $this->old    = (new Teacher(new PersonName('Ana', 'Antigua')))->setUsername('antigua');
        $this->new    = (new Teacher(new PersonName('Nico', 'Nuevo')))->setUsername('nuevo');
        $this->third  = (new Teacher(new PersonName('Tere', 'Tercera')))->setUsername('tercera');
        $this->slot   = $this->makeSlot('1ª', '08:00', '09:00');
        $this->slot2  = $this->makeSlot('2ª', '09:00', '10:00');
        $this->library = (new GuardPost())->setEducationalCentre($this->centre)->setName('Biblioteca')->setPosition(0);
        $this->persist($this->centre, $this->year, $course, $this->groupA, $this->groupB, $this->old, $this->new, $this->third, $this->library, $this->slot, $this->slot2);
        $this->centre->setActiveAcademicYear($this->year);
        foreach ([$this->old, $this->new, $this->third] as $teacher) {
            $this->year->addTeacher($teacher);
        }
        $this->slot->addGuard($this->old)->addGuard($this->third)->addGuardPost($this->library);
        $this->flush();
    }

    // ── Lo que se copia y lo que se quita ────────────────────────────────────

    public function testItCopiesEveryProfileTutorshipAndSubjectAndNothingTwice(): void
    {
        $this->giveEverything($this->old);

        self::assertSame(['profiles' => 4, 'tutorships' => 1, 'subjects' => 3, 'guards' => 1], $this->start($this->old, $this->new));
        self::assertTrue($this->slot->getGuards()->contains($this->new), 'guardia copiada');
        self::assertFalse($this->slot2->getGuards()->contains($this->new), 'solo donde el sustituido tenía guardia');
        self::assertTrue($this->centre->getAdmins()->contains($this->new));
        self::assertTrue($this->centre->getActivityCoordinators()->contains($this->new));
        self::assertTrue($this->groupA->getTutors()->contains($this->new));
        self::assertTrue($this->groupB->hasTeacherSubject($this->new, 'Física'));

        // Repetirlo no duplica nada, ni las asignaciones ni la propia sustitución.
        self::assertSame(self::NOTHING, $this->start($this->old, $this->new));
        self::assertSame(1, $this->em->getRepository(TeacherSubstitution::class)->count([]));
    }

    public function testEndingItRemovesOnlyWhatWasAdded(): void
    {
        $this->giveEverything($this->old);
        // Lo que ya tenía por su cuenta, aunque coincida con lo del sustituido, es suyo.
        $this->centre->addCounselor($this->new);
        $this->groupA->addTeacher($this->new, 'Matemáticas');
        $this->groupB->addTeacher($this->new, 'Música');
        $this->slot2->addGuard($this->new);
        $this->flush();

        $this->start($this->old, $this->new);
        $result = $this->end($this->old);

        self::assertSame(7, $result['removed'] ?? null, '3 perfiles, 1 tutoría, 2 materias y 1 guardia');
        self::assertSame(0, $result['kept'] ?? null);
        $this->reloadAll();
        self::assertFalse($this->centre->getAdmins()->contains($this->new));
        self::assertFalse($this->centre->getCommitteeMembers()->contains($this->new));
        self::assertTrue($this->centre->getCounselors()->contains($this->new));
        self::assertFalse($this->groupA->getTutors()->contains($this->new));
        self::assertTrue($this->groupA->hasTeacherSubject($this->new, 'Matemáticas'));
        self::assertFalse($this->groupA->hasTeacherSubject($this->new, 'Tutoría'));
        self::assertTrue($this->groupB->hasTeacherSubject($this->new, 'Música'));
        self::assertFalse($this->slot->getGuards()->contains($this->new));
        self::assertTrue($this->slot2->getGuards()->contains($this->new));
        self::assertTrue($this->year->getTeachers()->contains($this->new), 'sigue en el curso');
        // El sustituido no pierde nada.
        self::assertTrue($this->centre->getAdmins()->contains($this->old));
        self::assertTrue($this->groupA->getTutors()->contains($this->old));
        self::assertTrue($this->slot->getGuards()->contains($this->old));
        self::assertNull($this->end($this->old), 'ya no hay nada que terminar');
    }

    public function testAdoptedAssignmentsAreAlsoRemoved(): void
    {
        $this->giveEverything($this->old);
        $this->slot->addGuard($this->new);
        $this->groupA->addTutor($this->new);
        $this->flush();

        $copied = $this->start($this->old, $this->new, adopt: true);
        self::assertSame(0, $copied['guards']);
        $this->end($this->old);

        self::assertFalse($this->slot->getGuards()->contains($this->new));
        self::assertFalse($this->groupA->getTutors()->contains($this->new));
    }

    public function testASubjectWithSanctionTasksIsKept(): void
    {
        $this->giveEverything($this->old);
        $this->start($this->old, $this->new);
        $assignment = null;
        foreach ($this->groupB->getTeacherAssignments() as $candidate) {
            $assignment = $candidate->getTeacher() === $this->new ? $candidate : $assignment;
        }
        self::assertNotNull($assignment);
        $student = (new Student(new PersonName('Eva', 'Estudiante')))->setStudentId('NIE-1');
        $student->addGroup($this->groupB);
        $sanction = (new Sanction())->setStudent($student)->setGroup($this->groupB)->setAcademicYear($this->year)->setRegisteredBy($this->old)->setDetails('x');
        $this->persist($student, $sanction, new SanctionTask($sanction, $assignment));

        $result = $this->end($this->old);

        self::assertSame(1, $result['kept'] ?? null);
        self::assertTrue($this->groupB->hasTeacherSubject($this->new, 'Física'));
        self::assertFalse($this->groupA->hasTeacherSubject($this->new, 'Tutoría'));
        self::assertSame(1, $this->em->getRepository(SanctionTask::class)->count([]));
    }

    public function testImpossibleReplacementsAreRejected(): void
    {
        self::assertSame(TeacherReplacementException::SAME_TEACHER, $this->startError($this->old, $this->old));
        self::assertSame(TeacherReplacementException::FUTURE_START, $this->startError($this->old, $this->new, new \DateTimeImmutable('2026-01-13')));

        $this->start($this->old, $this->new);
        self::assertSame(TeacherReplacementException::ALREADY_REPLACED, $this->startError($this->old, $this->third));
        self::assertSame(TeacherReplacementException::SUBSTITUTE_IS_REPLACED, $this->startError($this->new, $this->old), 'en círculo');
        self::assertSame(TeacherReplacementException::SUBSTITUTE_IS_REPLACED, $this->startError($this->third, $this->old));
        self::assertSame(1, $this->em->getRepository(TeacherSubstitution::class)->count([]));
    }

    public function testWhatIsStillNeededForAnotherReplacementIsKept(): void
    {
        // Nico sustituye a la vez a Ana y a Tere, que comparten el tramo.
        $this->start($this->old, $this->new);
        $this->start($this->third, $this->new);

        $this->end($this->old);
        self::assertTrue($this->slot->getGuards()->contains($this->new), 'lo sigue necesitando por Tere');

        $this->end($this->third);
        self::assertFalse($this->slot->getGuards()->contains($this->new));
    }

    // ── A quién se le cuentan las guardias ───────────────────────────────────

    public function testTheSubstituteTakesTheAccumulatedTimeAndGivesItBackWithTheirOwn(): void
    {
        $this->shift($this->old, '2025-11-03', 60);
        $this->shift($this->old, '2025-12-01', 30);
        $this->shift($this->third, '2025-11-10', 20);
        self::assertSame(['Ana' => 90, 'Tere' => 20], $this->minutes());

        $this->start($this->old, $this->new);
        self::assertSame(['Nico' => 90, 'Tere' => 20], $this->minutes());
        self::assertSame(['Nico' => 90, 'Tere' => 20], $this->courseMinutes());
        // La pantalla ordena con eso, y al sustituido ya no se le ofrece: la antigua, con 0 minutos, saldría la primera.
        self::assertSame(['Tere' => 20, 'Nico' => 90], $this->candidates('2026-01-12'));

        // Lo que hace el sustituto/a mientras tanto vuelve también con el sustituido.
        self::mockTime('2026-02-02 10:00:00');
        $this->shift($this->new, '2026-02-02', 45);
        self::assertSame(['Nico' => 135, 'Tere' => 20], $this->minutes());

        self::mockTime('2026-02-06 10:00:00');
        $this->end($this->old);
        self::assertSame(['Ana' => 135, 'Tere' => 20], $this->minutes());
        self::assertSame(['Ana' => 135, 'Tere' => 20], $this->courseMinutes());
        self::assertSame(['Tere' => 20, 'Ana' => 135], $this->candidates('2026-02-09'));

        // Y en las fechas pasadas se ve lo que valía entonces.
        self::assertSame(['Ana' => 90, 'Tere' => 20], $this->minutes('2026-01-05'));
        self::assertSame(['Nico' => 90, 'Tere' => 20], $this->minutes('2026-01-19'));
    }

    public function testTheGuardReportKeepsSayingWhoDidEachOne(): void
    {
        $this->shift($this->old, '2025-11-03', 60);
        $this->start($this->old, $this->new);
        $this->shift($this->new, '2026-01-12', 45);

        $report = self::getContainer()->get(GuardStatisticsService::class)->build($this->year, new \DateTimeImmutable('2025-09-01'), new \DateTimeImmutable('2026-06-30'));

        $minutes = [];
        foreach ($report->teachers as $stats) {
            $minutes[$stats->name] = $stats->totalMinutes;
        }
        self::assertSame(['Antigua, Ana' => 60, 'Nuevo, Nico' => 45], $minutes);
    }

    public function testTheSubstituteKeepsWhatTheyDidOnTheirOwnAccount(): void
    {
        // Ya hacía guardias en el mismo tramo antes de sustituir, y no se adoptan: son suyas antes, durante y después.
        $this->slot->addGuard($this->new);
        $this->flush();
        $this->shift($this->new, '2025-11-17', 15);
        $this->shift($this->old, '2025-11-03', 60);

        $this->start($this->old, $this->new);
        $this->shift($this->new, '2026-01-12', 10);
        self::assertSame(['Nico' => 85], $this->minutes());

        self::mockTime('2026-01-20 10:00:00');
        $this->end($this->old);
        self::assertSame(['Ana' => 60, 'Nico' => 25], $this->minutes());
    }

    public function testABackdatedAndAdoptedReplacementCountsWhatWasDoneSinceThen(): void
    {
        // Ya se le habían copiado las guardias en noviembre, antes de que la aplicación anotara las sustituciones.
        $this->slot->addGuard($this->new);
        $this->flush();
        $this->shift($this->old, '2025-11-03', 60);
        $this->shift($this->new, '2025-12-01', 40);

        $this->start($this->old, $this->new, new \DateTimeImmutable('2025-11-24'), true);
        self::assertSame(['Nico' => 100], $this->minutes());
        $this->end($this->old);
        self::assertSame(['Ana' => 100], $this->minutes());
    }

    public function testReplacementsCanBeChained(): void
    {
        $this->shift($this->old, '2025-11-03', 60);
        $this->start($this->old, $this->new);
        $this->shift($this->new, '2026-01-12', 30);

        // Al sustituto le sustituye a su vez otra persona, que hereda el lugar en el turno.
        self::mockTime('2026-01-19 10:00:00');
        $fourth = (new Teacher(new PersonName('Quim', 'Cuarto')))->setUsername('cuarto');
        $this->persist($fourth);
        $this->year->addTeacher($fourth);
        $this->start($this->new, $fourth);
        $this->shift($fourth, '2026-01-19', 20);
        self::assertSame(['Quim' => 110], $this->minutes());

        // Vuelve la primera: recupera lo de los dos y a ninguno le queda la guardia.
        self::mockTime('2026-02-02 10:00:00');
        $this->end($this->old);
        self::assertSame(['Ana' => 110], $this->minutes());
        self::assertFalse($this->slot->getGuards()->contains($this->new));
        self::assertFalse($this->slot->getGuards()->contains($fourth));
    }

    public function testTheMiddleOfAChainComesBack(): void
    {
        $fourth = $this->makeChain();

        self::mockTime('2026-01-26 10:00:00');
        $this->end($this->new);

        self::assertSame(['Nico' => 110], $this->minutes(), 'sigue sustituyendo a Ana');
        self::assertTrue($this->slot->getGuards()->contains($this->new));
        self::assertFalse($this->slot->getGuards()->contains($fourth));

        $this->end($this->old);
        self::assertSame(['Ana' => 110], $this->minutes());
        self::assertFalse($this->slot->getGuards()->contains($this->new));
    }

    public function testWhenTheMiddleOfAChainLeavesTheLastOneReplacesTheFirstDirectly(): void
    {
        $this->giveEverything($this->old);
        $fourth = $this->makeChain();

        self::mockTime('2026-01-26 10:00:00');
        self::assertSame(['replaced' => [$this->old], 'heir' => $fourth], $this->leave($this->new));

        $open = $this->openSubstitutions();
        self::assertCount(1, $open);
        self::assertSame([$this->old, $fourth], [$open[0]->getReplaced(), $open[0]->getSubstitute()]);
        self::assertSame(['Quim' => 110], $this->minutes());
        self::assertTrue($this->slot->getGuards()->contains($fourth));
        self::assertTrue($this->groupA->getTutors()->contains($fourth));
        self::assertTrue($this->groupB->hasTeacherSubject($fourth, 'Física'));
        self::assertFalse($this->slot->getGuards()->contains($this->new));
        self::assertFalse($this->centre->getAdmins()->contains($this->new));
        // Lo que ya valía en fechas pasadas no cambia.
        self::assertSame(['Nico' => 90], $this->minutes('2026-01-13'));
        self::assertSame(['Quim' => 110], $this->minutes('2026-01-20'));

        // Al volver Ana recupera lo que hicieron los dos, también después del relevo, y a Quim no le queda nada suyo.
        $this->shift($fourth, '2026-01-26', 5);
        self::mockTime('2026-02-02 10:00:00');
        $this->end($this->old);
        self::assertSame(['Ana' => 115], $this->minutes());
        self::assertFalse($this->slot->getGuards()->contains($fourth));
        self::assertFalse($this->groupA->getTutors()->contains($fourth));
        self::assertFalse($this->groupB->hasTeacherSubject($fourth, 'Física'));
        self::assertFalse($this->centre->getAdmins()->contains($fourth));
        self::assertSame([], $this->openSubstitutions());
    }

    public function testWhatTheLeaverHadOnTheirOwnIsStillCovered(): void
    {
        $this->slot2->addGuard($this->new);
        $this->flush();
        $fourth = $this->makeChain();

        self::mockTime('2026-01-26 10:00:00');
        $this->leave($this->new);
        self::assertCount(2, $this->openSubstitutions(), 'la de Ana y la de Nico, por lo suyo');
        self::assertTrue($this->slot->getGuards()->contains($fourth));
        self::assertTrue($this->slot2->getGuards()->contains($fourth));

        // Cada una termina por su lado y se lleva solo lo suyo.
        $this->end($this->new);
        self::assertTrue($this->slot->getGuards()->contains($fourth));
        self::assertFalse($this->slot2->getGuards()->contains($fourth));
        $this->end($this->old);
        self::assertFalse($this->slot->getGuards()->contains($fourth));
        self::assertSame(['Ana' => 110], $this->minutes());
    }

    public function testLeavingEndsSeveralReplacementsThatShareASlot(): void
    {
        $this->start($this->old, $this->new);
        $this->start($this->third, $this->new);

        $result = $this->leave($this->new);

        self::assertCount(2, $result['replaced']);
        self::assertNull($result['heir']);
        self::assertFalse($this->slot->getGuards()->contains($this->new));
        self::assertSame([], $this->openSubstitutions());
    }

    public function testSeveralReplacementsThatShareASlotAreHandedOver(): void
    {
        $this->start($this->third, $this->new);
        $fourth = $this->makeChain();

        self::mockTime('2026-01-26 10:00:00');
        $this->leave($this->new);
        self::assertCount(2, $this->openSubstitutions());
        self::assertFalse($this->slot->getGuards()->contains($this->new));

        $this->end($this->old);
        self::assertTrue($this->slot->getGuards()->contains($fourth), 'lo sigue necesitando por Tere');
        $this->end($this->third);
        self::assertFalse($this->slot->getGuards()->contains($fourth));
    }

    public function testTheReplacedTeacherIsNotOnDutyMeanwhile(): void
    {
        $this->start($this->old, $this->new);
        $absences = self::getContainer()->get(AbsenceRepository::class);
        $id       = $this->old->getId()->toRfc4122();

        self::assertSame([], $absences->findSubstitutedTeacherIdsOn($this->year, new \DateTimeImmutable('2026-01-11')));
        self::assertSame([$id => true], $absences->findSubstitutedTeacherIdsOn($this->year, new \DateTimeImmutable('2026-01-12')));

        self::mockTime('2026-01-14 10:00:00');
        $this->end($this->old);
        self::assertSame([$id => true], $absences->findSubstitutedTeacherIdsOn($this->year, new \DateTimeImmutable('2026-01-13')));
        self::assertSame([], $absences->findSubstitutedTeacherIdsOn($this->year, new \DateTimeImmutable('2026-01-14')));
    }

    // ── Auxiliares ───────────────────────────────────────────────────────────

    private function service(): TeacherReplacement
    {
        return self::getContainer()->get(TeacherReplacement::class);
    }

    /** @return array{profiles: int, tutorships: int, subjects: int, guards: int} */
    private function start(Teacher $from, Teacher $to, ?\DateTimeImmutable $startsOn = null, bool $adopt = false): array
    {
        $copied = $this->service()->start($from, $to, $this->year, null, $startsOn, $adopt);
        $this->flush();

        return $copied;
    }

    private function startError(Teacher $from, Teacher $to, ?\DateTimeImmutable $startsOn = null): ?string
    {
        try {
            $this->start($from, $to, $startsOn);
        } catch (TeacherReplacementException $e) {
            return $e->getMessage();
        }

        return null;
    }

    /** @return array{substitute: Teacher, removed: int, kept: int}|null */
    private function end(Teacher $replaced): ?array
    {
        $result = $this->service()->end($replaced, $this->year);
        $this->flush();

        return $result;
    }

    /** @return array{replaced: list<Teacher>, heir: Teacher|null} */
    private function leave(Teacher $teacher): array
    {
        $result = $this->service()->endAllBy($teacher, $this->year);
        $this->year->removeTeacher($teacher);
        $this->flush();

        return $result;
    }

    /** Nico sustituye a Ana (60 min) desde el 12 de enero y hace 30; Quim, a Nico desde el 19, y hace 20. */
    private function makeChain(): Teacher
    {
        $this->shift($this->old, '2025-11-03', 60);
        $this->start($this->old, $this->new);
        $this->shift($this->new, '2026-01-12', 30);

        self::mockTime('2026-01-19 10:00:00');
        $fourth = (new Teacher(new PersonName('Quim', 'Cuarto')))->setUsername('cuarto');
        $this->persist($fourth);
        $this->year->addTeacher($fourth);
        $this->start($this->new, $fourth);
        $this->shift($fourth, '2026-01-19', 20);

        return $fourth;
    }

    /** @return list<TeacherSubstitution> */
    private function openSubstitutions(): array
    {
        return array_values($this->em->getRepository(TeacherSubstitution::class)->findBy(['endedOn' => null]));
    }

    private function giveEverything(Teacher $teacher): void
    {
        $this->centre->addAdmin($teacher);
        $this->centre->addCommitteeMember($teacher);
        $this->centre->addCounselor($teacher);
        $this->centre->addActivityCoordinator($teacher);
        $this->groupA->addTutor($teacher);
        $this->groupA->addTeacher($teacher, 'Matemáticas');
        $this->groupA->addTeacher($teacher, 'Tutoría');
        $this->groupB->addTeacher($teacher, 'Física');
        $this->flush();
    }

    private function reloadAll(): void
    {
        foreach ([$this->centre, $this->year, $this->groupA, $this->groupB, $this->slot, $this->slot2] as $entity) {
            $this->em->refresh($entity);
        }
    }

    private function makeSlot(string $name, string $start, string $end): TimeSlot
    {
        return (new TimeSlot())->setName($name)->setDayOfWeek(0)->setAcademicYear($this->year)
            ->setStartTime(new \DateTimeImmutable($start))->setEndTime(new \DateTimeImmutable($end));
    }

    private function shift(Teacher $teacher, string $date, int $minutes): void
    {
        $coverage = (new GuardCoverage($this->slot, new \DateTimeImmutable($date), GuardCoverageKind::Post))->setGuardPost($this->library);
        $this->persist($coverage, new GuardShift($coverage, $teacher, $minutes));
    }

    /** @return array<string, int> minutos acumulados en el tramo y puesto, por nombre */
    private function minutes(?string $on = null): array
    {
        $rows = self::getContainer()->get(GuardAccumulation::class)->accumulated($this->slot, $this->library, $on !== null ? new \DateTimeImmutable($on) : \Symfony\Component\Clock\now()->setTime(0, 0));

        return $this->byName(array_map(static fn (array $r): int => $r['minutes'], $rows));
    }

    /** @return array<string, int> */
    private function courseMinutes(): array
    {
        return $this->byName(self::getContainer()->get(GuardAccumulation::class)->courseMinutes($this->year, \Symfony\Component\Clock\now()->setTime(0, 0)));
    }

    /**
     * @param array<string, int> $minutes
     * @return array<string, int>
     */
    private function byName(array $minutes): array
    {
        $result = [];
        foreach ($minutes as $id => $value) {
            $result[$this->em->find(Teacher::class, $id)?->getName()->getFirstName() ?? $id] = $value;
        }
        ksort($result);

        return $result;
    }

    /** @return array<string, int> los candidatos de la pantalla, en su orden */
    private function candidates(string $date): array
    {
        $result = [];
        foreach (self::getContainer()->get(GuardRoster::class)->candidates($this->slot, new \DateTimeImmutable($date), $this->library) as $candidate) {
            $result[$candidate->teacher->getName()->getFirstName()] = $candidate->accumulatedMinutes;
        }

        return $result;
    }
}
