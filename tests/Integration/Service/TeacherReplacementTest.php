<?php

declare(strict_types=1);

namespace App\Tests\Integration\Service;

use App\Entity\AcademicYear;
use App\Entity\Course;
use App\Entity\EducationalCentre;
use App\Entity\Group;
use App\Entity\GuardCoverage;
use App\Entity\GuardCoverageKind;
use App\Entity\GroupTeacher;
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
use App\Repository\TeacherSubstitutionRepository;
use App\Service\GuardAccumulation;
use App\Service\GuardRoster;
use App\Service\GuardStatisticsService;
use App\Service\InheritableAssignment;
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

        self::assertSame(['profiles' => 3, 'tutorships' => 1, 'subjects' => 3, 'guards' => 1], $this->start($this->old, $this->new));
        self::assertTrue($this->slot->getGuards()->contains($this->new), 'guardia copiada');
        self::assertFalse($this->slot2->getGuards()->contains($this->new), 'solo donde el sustituido tenía guardia');
        self::assertFalse($this->centre->getAdmins()->contains($this->new), 'el equipo directivo no se hereda');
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

        self::assertSame(6, $result['removed'] ?? null, '2 perfiles, 1 tutoría, 2 materias y 1 guardia');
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

    public function testASubjectWhoseTasksHaveNowhereToGoIsKept(): void
    {
        $this->giveEverything($this->old);
        $this->start($this->old, $this->new);
        $task = $this->makeTask($this->new, '2026-01-20');
        $this->groupB->removeTeacherAssignment($this->assignment($this->old));
        $this->flush();

        $result = $this->end($this->old);

        self::assertSame(1, $result['kept'] ?? null);
        self::assertTrue($this->groupB->hasTeacherSubject($this->new, 'Física'));
        self::assertFalse($this->groupA->hasTeacherSubject($this->new, 'Tutoría'));
        self::assertSame($this->new, $task->getGroupTeacher()->getTeacher());
    }

    // ── El día de la vuelta y lo que se decide entonces ──────────────────────

    public function testTheReturnDaySaysWhoseGuardsAreWhose(): void
    {
        $quim = $this->makeChain();
        $this->shift($this->new, '2026-01-20', 5);
        self::mockTime('2026-01-26 10:00:00');
        $this->shift($quim, '2026-01-26', 7);

        foreach (['2026-01-27' => TeacherReplacementException::FUTURE_END, '2026-01-11' => TeacherReplacementException::END_BEFORE_START] as $day => $error) {
            try {
                $this->end($this->old, $day);
                self::fail('no se puede');
            } catch (TeacherReplacementException $e) {
                self::assertSame($error, $e->getMessage());
            }
        }
        $this->end($this->old, '2026-01-16');

        // Quim llegó el 19, cuando Ana ya había vuelto: es como si no la hubiera sustituido.
        self::assertSame([], $this->openSubstitutions());
        $ended = array_map(static fn (TeacherSubstitution $s): string => (string) $s->getEndedOn()?->format('Y-m-d'), $this->em->getRepository(TeacherSubstitution::class)->findAll());
        sort($ended);
        self::assertSame(['2026-01-16', '2026-01-16'], $ended);
        self::assertSame(['Ana' => 60 + 30, 'Nico' => 5, 'Quim' => 20 + 7], $this->minutes('2026-01-26'));
    }

    public function testWhatWasAssignedMeanwhileCanPassToWhoeverComesBack(): void
    {
        $this->giveEverything($this->old);
        $this->start($this->old, $this->new);
        $this->slot2->addGuard($this->new);
        $this->groupA->addTeacher($this->new, 'Refuerzo');
        $this->centre->addAdmin($this->new);
        $this->slot->removeGuard($this->new);
        $this->flush();
        $guard  = TeacherReplacement::GUARD . $this->slot2->getId()->toRfc4122();
        $lost   = TeacherReplacement::GUARD . $this->slot->getId()->toRfc4122();
        $ending = $this->service()->ending($this->old, $this->year);

        self::assertEqualsCanonicalizing([$guard, 'subject:' . $this->groupA->getId()->toRfc4122() . ':Refuerzo'], array_keys($ending->gained));
        self::assertSame([], $ending->proposed, 'con el equipo directivo, tiene algo suyo');
        self::assertSame([$lost], array_keys($ending->lost));
        self::assertSame([], $ending->leavers);

        // Lo que no se ofrece no se atiende.
        $result = $this->end($this->old, pass: [$guard, 'profile:admin'], drop: [$lost, $guard], leavers: [$this->new]);

        self::assertSame([1, 1, []], [$result['passed'] ?? null, $result['dropped'] ?? null, $result['left'] ?? null]);
        $this->reloadAll();
        self::assertTrue($this->slot2->getGuards()->contains($this->old));
        self::assertFalse($this->slot2->getGuards()->contains($this->new));
        self::assertFalse($this->slot->getGuards()->contains($this->old));
        self::assertTrue($this->groupA->hasTeacherSubject($this->new, 'Refuerzo'));
        self::assertTrue($this->centre->getAdmins()->contains($this->new));
        self::assertTrue($this->year->getTeachers()->contains($this->new));
    }

    public function testTheWholeChainLeavesTheYearWhenTheFirstComesBack(): void
    {
        $this->giveEverything($this->old);
        $quim = $this->makeChain();
        $this->slot2->addGuard($quim);
        $this->flush();
        $guard  = TeacherReplacement::GUARD . $this->slot2->getId()->toRfc4122();
        $ending = $this->service()->ending($this->old, $this->year);
        self::assertSame([$this->new, $quim], $ending->leaving);
        self::assertSame([$guard => true], $ending->proposed);

        $result = $this->end($this->old, pass: [$guard], leavers: $ending->leaving);

        self::assertSame([$this->new, $quim], $result['left'] ?? null);
        $this->reloadAll();
        self::assertFalse($this->year->getTeachers()->contains($this->new));
        self::assertFalse($this->year->getTeachers()->contains($quim));
        self::assertTrue($this->year->getTeachers()->contains($this->old));
        self::assertTrue($this->slot2->getGuards()->contains($this->old));
        self::assertTrue($quim->isActive(), 'conserva su cuenta');
    }

    public function testWhoeverHasSomethingElseIsNotProposedToLeave(): void
    {
        $this->giveEverything($this->old);
        $this->slot2->addGuard($this->new);
        $this->flush();
        $this->start($this->old, $this->new);
        $ending = $this->service()->ending($this->old, $this->year);
        self::assertSame([[$this->new], []], [$ending->leavers, $ending->leaving]);
        self::assertSame([], $this->service()->ending($this->old, $this->year, $this->new)->leavers, 'nadie se quita a sí mismo');

        // Con otra sustitución en curso no puede irse: la dejaría a medias.
        $this->start($this->third, $this->new);
        self::assertSame([], $this->service()->ending($this->old, $this->year)->leavers);
    }

    public function testWhoeverLeavesTakesNothingWithThemAndWhoeverKeepsATaskStays(): void
    {
        $this->giveEverything($this->old);
        $this->start($this->old, $this->new);
        $this->slot2->addGuard($this->new);
        $this->flush();
        $this->end($this->old, leavers: [$this->new]);
        self::assertSame([], $this->slot2->getGuards()->toArray(), 'nadie la quiso, y quien la tenía se ha ido');

        $this->year->addTeacher($this->new);
        $this->flush();
        $this->start($this->old, $this->new);
        $this->makeTask($this->new, '2026-01-20');
        $this->groupB->removeTeacherAssignment($this->assignment($this->old));
        $this->flush();
        $result = $this->end($this->old, leavers: [$this->new]);
        self::assertSame([1, []], [$result['kept'] ?? null, $result['left'] ?? null]);
        self::assertTrue($this->year->getTeachers()->contains($this->new));
    }

    public function testWhatWasAssignedMeanwhileIsPartOfThePostForTheNextSubstitute(): void
    {
        $this->giveEverything($this->old);
        $this->start($this->old, $this->new);
        $this->slot2->addGuard($this->new);
        $this->flush();
        $this->start($this->new, $this->third);

        $posts = array_map(static fn (TeacherSubstitution $s): string => $s->getReplaced()->getName()->getFirstName(), $this->openSubstitutions());
        self::assertSame(['Ana', 'Ana'], $posts);
        self::assertTrue($this->slot2->getGuards()->contains($this->third));
    }

    // ── Las tareas de sanción ────────────────────────────────────────────────

    public function testPendingTasksGoToWhoeverTeachesAndAllComeBack(): void
    {
        $this->giveEverything($this->old);
        $pending = $this->makeTask($this->old, '2026-01-20');
        $done    = $this->makeTask($this->old, '2026-01-21')->setCompletedAt(new \DateTimeImmutable('2026-01-09'));
        $expired = $this->makeTask($this->old, '2026-01-09');
        $this->flush();
        $owners = static fn (SanctionTask ...$tasks): array => array_map(static fn (SanctionTask $t): string => $t->getGroupTeacher()->getTeacher()->getName()->getFirstName(), $tasks);

        $quim = $this->makeChain();
        self::assertSame(['Quim', 'Ana', 'Ana'], $owners($pending, $done, $expired));

        // Lo que Quim rellena pasa también a quien vuelve: la tarea es de la materia.
        $pending->setDescription('Ejercicios 1 a 5')->setCompletedAt(new \DateTimeImmutable('2026-01-19'));
        $this->flush();
        self::assertSame(0, $this->end($this->new)['kept'] ?? null);
        self::assertSame(['Nico', 'Ana', 'Ana'], $owners($pending, $done, $expired));
        self::assertFalse($this->groupB->hasTeacherSubject($quim, 'Física'));

        self::assertSame(0, $this->end($this->old)['kept'] ?? null);
        self::assertSame(['Ana', 'Ana', 'Ana'], $owners($pending, $done, $expired));
        self::assertSame(3, $this->em->getRepository(SanctionTask::class)->count([]));
    }

    public function testTasksOfTheOneWhoLeavesGoToWhoeverTeachesNow(): void
    {
        $this->giveEverything($this->old);
        $this->start($this->old, $this->new);
        $done = $this->makeTask($this->new, '2026-01-20')->setCompletedAt(new \DateTimeImmutable('2026-01-12'));
        $this->flush();
        $this->start($this->new, $this->third);
        self::assertSame($this->new, $done->getGroupTeacher()->getTeacher());

        $this->leave($this->new);

        self::assertSame($this->third, $done->getGroupTeacher()->getTeacher());
        self::assertFalse($this->groupB->hasTeacherSubject($this->new, 'Física'));
    }

    /** Hasta ahora se creaban dos tareas, la del docente ausente y la de su sustituto/a. */
    public function testDuplicatedTasksAreMerged(): void
    {
        $this->giveEverything($this->old);
        $this->start($this->old, $this->new);
        $blank    = $this->makeTask($this->old, '2026-01-20');
        $filled   = $this->makeTask($this->new, '2026-01-20', $blank->getSanction())->setDescription('Lectura');
        $other    = $this->makeTask($this->old, '2026-01-21')->setDescription('Resumen');
        $both     = $this->makeTask($this->new, '2026-01-21', $other->getSanction())->setDescription('Mapa');
        $useless  = $this->makeTask($this->new, '2026-01-22');
        $prepared = $this->makeTask($this->old, '2026-01-22', $useless->getSanction())->setDescription('Esquema');
        $this->flush();

        $result = $this->end($this->old);

        $this->em->clear();
        $left = [];
        foreach ($this->em->getRepository(SanctionTask::class)->findAll() as $task) {
            $left[] = $task->getGroupTeacher()->getTeacher()->getName()->getFirstName() . ': ' . $task->getDescription();
        }
        sort($left);
        self::assertSame(['Ana: Esquema', 'Ana: Lectura', 'Ana: Resumen', 'Nico: Mapa'], $left);
        self::assertSame(1, $result['kept'] ?? null, 'si los dos escribieron algo, no se pierde nada');
        self::assertNotSame($filled, $prepared);
        self::assertNotSame($both, $useless);
    }

    public function testOnlyWhoeverTeachesIsAskedForTasks(): void
    {
        $this->giveEverything($this->old);
        $this->groupB->addTeacher($this->third, 'Física');
        $this->groupB->addTeacher($this->old, 'Música');
        $this->flush();
        $this->start($this->old, $this->new);
        $this->groupB->removeTeacherAssignment($this->assignment($this->new, 'Música'));
        $this->flush();

        $teachers = array_map(
            static fn (GroupTeacher $gt): string => $gt->getTeacher()->getName()->getFirstName() . ': ' . $gt->getSubject(),
            self::getContainer()->get(TeacherSubstitutionRepository::class)->findOpenStacks($this->year)->taught($this->groupB->getTeacherAssignments()),
        );
        sort($teachers);

        // Tere comparte la materia y no sustituye a nadie; de la Música de Ana no se encarga nadie más.
        self::assertSame(['Ana: Música', 'Nico: Física', 'Tere: Física'], $teachers);
    }

    // ── Lo que no se puede ───────────────────────────────────────────────────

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

    public function testTheFirstTeacherCanComeBackBeforeTheOneWhoLeft(): void
    {
        $this->groupA->addTutor($this->old);
        $this->slot2->addGuard($this->new);
        $this->flush();
        $fourth = $this->makeChain();

        self::mockTime('2026-01-26 10:00:00');
        $this->leave($this->new);
        $this->shift($fourth, '2026-02-02', 5);
        self::mockTime('2026-02-03 10:00:00');
        self::assertSame(2, $this->end($this->old)['removed'] ?? null, 'la guardia y la tutoría de Ana');

        self::assertFalse($this->slot->getGuards()->contains($fourth));
        self::assertFalse($this->groupA->getTutors()->contains($fourth));
        self::assertTrue($this->slot2->getGuards()->contains($fourth), 'lo de Nico lo sigue cubriendo');
        self::assertSame(['Ana' => 115], $this->minutes());

        $this->end($this->new);
        self::assertFalse($this->slot2->getGuards()->contains($fourth));
    }

    public function testWhatTheLeaverSharedWithTheFirstTeacherIsStillCoveredWhenTheyComeBack(): void
    {
        $this->slot->addGuard($this->new);
        $this->flush();
        $fourth = $this->makeChain();

        self::mockTime('2026-01-26 10:00:00');
        $this->leave($this->new);
        $this->end($this->old);
        self::assertTrue($this->slot->getGuards()->contains($fourth), 'Nico también la tenía por su cuenta');
        $this->end($this->new);
        self::assertFalse($this->slot->getGuards()->contains($fourth));
    }

    public function testWhatWasTakenAwayFromTheHeirIsNotGivenBackAfterTheHandover(): void
    {
        $this->groupA->addTutor($this->old);
        $this->flush();
        $fourth = $this->makeChain();
        self::mockTime('2026-01-20 10:00:00');
        $this->slot->removeGuard($fourth);
        $this->flush();

        self::mockTime('2026-01-26 10:00:00');
        $this->leave($this->new);
        $direct = $this->openSubstitutions();
        self::assertCount(1, $direct);
        $lost = $this->service()->breakdown($this->old, $this->year)['lost'];
        self::assertCount(1, $lost);
        self::assertSame($this->slot, $lost[0]->slot);

        $again = $this->service()->start($this->old, $fourth, $this->year);
        $this->flush();
        self::assertSame(1, $again['withheld']);
        self::assertFalse($this->slot->getGuards()->contains($fourth));
        self::assertTrue($this->groupA->getTutors()->contains($fourth));
        self::assertSame(['Quim' => 110], $this->minutes());

        $this->end($this->old);
        self::assertFalse($this->groupA->getTutors()->contains($fourth));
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

    // ── Roles generales, lo que se pierde por el camino, fechas y fin de curso ─

    public function testTheManagementRoleCopiedByAnOlderVersionIsStillTakenAway(): void
    {
        $this->centre->addAdmin($this->old);
        $this->start($this->old, $this->new);
        // Así quedaban las sustituciones hasta la 1.49.0.
        $this->centre->addAdmin($this->new);
        $this->openSubstitutions()[0]->addInherited([TeacherReplacement::PROFILE . 'admin']);
        $this->flush();

        $this->end($this->old);
        self::assertFalse($this->centre->getAdmins()->contains($this->new));
        self::assertTrue($this->centre->getAdmins()->contains($this->old));
    }

    public function testTheManagementRoleCopiedByAnOlderVersionIsKeptWhileAnotherManagerIsReplaced(): void
    {
        $this->centre->addAdmin($this->old)->addAdmin($this->third);
        $this->start($this->old, $this->new);
        $this->start($this->third, $this->new);
        // Hasta la 1.49.0 solo quedaba anotado en la primera: al empezar la segunda ya lo tenía.
        $this->centre->addAdmin($this->new);
        foreach ($this->openSubstitutions() as $substitution) {
            if ($substitution->getReplaced() === $this->old) {
                $substitution->addInherited([TeacherReplacement::PROFILE . 'admin']);
            }
        }
        $this->flush();

        $this->end($this->old);
        self::assertTrue($this->centre->getAdmins()->contains($this->new), 'sigue sustituyendo a Tere');
        $this->end($this->third);
        self::assertFalse($this->centre->getAdmins()->contains($this->new));
    }

    public function testWhatWasDoneBeforeLosingAGuardStillBelongsToTheReplacement(): void
    {
        $this->start($this->old, $this->new);
        $this->shift($this->new, '2026-01-12', 30);
        $this->slot->removeGuard($this->new);
        $this->flush();
        self::assertSame(['Nico' => 30], $this->minutes());

        $this->end($this->old);
        self::assertSame(['Ana' => 30], $this->minutes());
    }

    public function testStartingAgainWithADayCorrectsSinceWhenAndWithoutItKeepsIt(): void
    {
        $this->shift($this->new, '2026-01-05', 15);
        $this->start($this->old, $this->new, new \DateTimeImmutable('2026-01-12'));

        $this->start($this->old, $this->new, new \DateTimeImmutable('2026-01-02'));
        self::assertSame('2026-01-02', $this->openSubstitutions()[0]->getStartsOn()->format('Y-m-d'));
        $this->start($this->old, $this->new);
        self::assertSame('2026-01-02', $this->openSubstitutions()[0]->getStartsOn()->format('Y-m-d'));

        $this->end($this->old);
        self::assertSame(['Ana' => 15], $this->minutes(), 'con la fecha corregida, esa guardia es de la sustitución');
    }

    public function testStartingAgainDoesNotGiveBackWhatWasTakenAway(): void
    {
        $this->giveEverything($this->old);
        $this->start($this->old, $this->new);
        $this->slot->removeGuard($this->new);
        $this->groupB->removeTeacher($this->new, 'Física');
        $this->flush();
        // Esto, en cambio, se le ha asignado a Ana después: sí se completa.
        $this->groupB->addTutor($this->old);
        $this->flush();

        $result = $this->service()->start($this->old, $this->new, $this->year, null, new \DateTimeImmutable('2026-01-02'));
        $this->flush();

        self::assertSame(2, $result['withheld'] ?? null);
        self::assertSame(['profiles' => 0, 'tutorships' => 1, 'subjects' => 0, 'guards' => 0], array_intersect_key($result, self::NOTHING));
        self::assertFalse($this->slot->getGuards()->contains($this->new));
        self::assertFalse($this->groupB->hasTeacherSubject($this->new, 'Física'));
        self::assertTrue($this->groupB->getTutors()->contains($this->new));
    }

    public function testTheHeirKeepsWhatTheDirectReplacementRecordedEvenIfTheReplacedNoLongerHasIt(): void
    {
        $this->slot2->addGuard($this->new);
        $this->flush();
        $fourth = $this->makeChain();
        $this->slot->removeGuard($this->old);
        $this->flush();
        $this->leave($this->new);

        $this->end($this->new);
        self::assertTrue($this->slot->getGuards()->contains($fourth), 'es de su sustitución de Ana, que sigue');
        self::assertFalse($this->slot2->getGuards()->contains($fourth));
        $this->end($this->old);
        self::assertFalse($this->slot->getGuards()->contains($fourth));
    }

    public function testTheStartOfTheFirstReplacementOfAChainCanBeCorrectedWithoutTouchingAssignments(): void
    {
        $fourth = $this->makeChain();
        $this->slot2->addGuard($this->old);
        $this->flush();

        $changed = $this->service()->changeStart($this->old, $this->year, new \DateTimeImmutable('2026-01-07'));
        $this->flush();
        self::assertSame($this->new, $changed);
        self::assertContains('2026-01-07', array_map(static fn (TeacherSubstitution $s): string => $s->getStartsOn()->format('Y-m-d'), $this->openSubstitutions()));
        self::assertFalse($this->slot2->getGuards()->contains($this->new));
        self::assertFalse($this->slot2->getGuards()->contains($fourth));

        self::assertNull($this->service()->changeStart($this->third, $this->year, new \DateTimeImmutable('2026-01-07')));
        $this->expectExceptionMessage(TeacherReplacementException::FUTURE_START);
        $this->service()->changeStart($this->old, $this->year, new \DateTimeImmutable('2026-01-20'));
    }

    public function testTheBreakdownTellsWhatIsOwnInheritedAndLost(): void
    {
        $this->giveEverything($this->old);
        $this->centre->addAdmin($this->new);
        $this->groupA->addTeacher($this->new, 'Música');
        $this->slot2->addGuard($this->third);
        $this->slot->removeGuard($this->third);
        $this->flush();
        $this->start($this->old, $this->new);
        $this->start($this->third, $this->new);

        self::mockTime('2026-01-13 10:00:00');
        $this->slot->removeGuard($this->new);
        $this->groupA->removeTutor($this->new);
        $this->groupB->removeTeacher($this->new, 'Física');
        $this->centre->removeCounselor($this->new);
        $this->flush();

        $breakdown = $this->service()->breakdown($this->old, $this->year);

        $labels = static fn (array $items): array => array_map(
            static fn (InheritableAssignment $a): string => implode(' ', array_filter([
                $a->kind, $a->profile, $a->group?->getName(), $a->subject, $a->slot?->getName(), $a->from?->getName()->getFirstName(),
            ])),
            $items,
        );
        self::assertSame(['profile admin', 'subject 1ºA Música'], $labels($breakdown['own']));
        self::assertSame(['guard 2ª Tere'], $labels($breakdown['others']));
        self::assertSame(['profile committee', 'profile activities', 'subject 1ºA Matemáticas', 'subject 1ºA Tutoría'], $labels($breakdown['inherited']));
        self::assertSame(['profile counselor', 'tutor 1ºA', 'subject 1ºB Física', 'guard 1ª'], $labels($breakdown['lost']));
    }

    public function testAllTheReplacementsOfAYearEndTogether(): void
    {
        $this->giveEverything($this->old);
        // Nico sustituye a Tere y a Ana, que comparten el tramo, y Quim a Nico.
        $this->start($this->third, $this->new);
        $fourth = $this->makeChain();

        self::assertSame(3, $this->service()->endAll($this->year));
        $this->flush();

        self::assertSame([], $this->openSubstitutions());
        self::assertSame(['Ana' => 60, 'Tere' => 50], $this->minutes(), 'Nico tenía el tramo por Tere, a quien empezó a sustituir antes');
        foreach ([$this->new, $fourth] as $substitute) {
            self::assertFalse($this->slot->getGuards()->contains($substitute));
            self::assertFalse($this->centre->getCommitteeMembers()->contains($substitute));
            self::assertFalse($this->groupA->getTutors()->contains($substitute));
            self::assertFalse($this->groupB->hasTeacherSubject($substitute, 'Física'));
        }
        self::assertTrue($this->centre->getCommitteeMembers()->contains($this->old));
        self::assertSame(0, $this->service()->endAll($this->year));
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
        unset($copied['since'], $copied['withheld']);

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

    /**
     * @param list<string>  $pass
     * @param list<string>  $drop
     * @param list<Teacher> $leavers
     *
     * @return array{substitute: Teacher, removed: int, kept: int, passed: int, dropped: int, left: list<Teacher>}|null
     */
    private function end(Teacher $replaced, ?string $day = null, array $pass = [], array $drop = [], array $leavers = []): ?array
    {
        $ids    = array_map(static fn (Teacher $t): string => $t->getId()->toRfc4122(), $leavers);
        $result = $this->service()->end($replaced, $this->year, null, $day === null ? null : new \DateTimeImmutable($day), $pass, $drop, $ids);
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

    private function assignment(Teacher $teacher, string $subject = 'Física'): GroupTeacher
    {
        foreach ($this->groupB->getTeacherAssignments() as $assignment) {
            if ($assignment->getTeacher() === $teacher && $assignment->getSubject() === $subject) {
                return $assignment;
            }
        }
        self::fail('no tiene la materia');
    }

    /** Una tarea de Física de 1ºB para una sanción que termina ese día. */
    private function makeTask(Teacher $teacher, string $until, ?Sanction $sanction = null): SanctionTask
    {
        if ($sanction === null) {
            $student = (new Student(new PersonName('Eva', 'Estudiante')))->setStudentId(uniqid('NIE-'));
            $student->addGroup($this->groupB);
            $sanction = (new Sanction())->setStudent($student)->setGroup($this->groupB)->setAcademicYear($this->year)->setRegisteredBy($this->old)->setDetails('x')
                ->setEffectiveFrom(new \DateTimeImmutable($until))->setEffectiveTo(new \DateTimeImmutable($until));
            $this->persist($student, $sanction);
        }
        $task = new SanctionTask($sanction, $this->assignment($teacher));
        $sanction->getTasks()->add($task);
        $this->persist($task);

        return $task;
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
