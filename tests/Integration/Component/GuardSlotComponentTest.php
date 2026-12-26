<?php

declare(strict_types=1);

namespace App\Tests\Integration\Component;

use App\Entity\AcademicYear;
use App\Entity\Absence;
use App\Entity\Activity;
use App\Entity\Course;
use App\Entity\EducationalCentre;
use App\Entity\Group;
use App\Entity\GroupTeacher;
use App\Entity\GuardPost;
use App\Entity\GuardShift;
use App\Entity\PersonName;
use App\Entity\Teacher;
use App\Entity\TimeSlot;
use App\Repository\GuardCoverageRepository;
use App\Repository\GuardShiftRepository;
use App\Tests\Integration\ControllerTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\UX\LiveComponent\Test\InteractsWithLiveComponents;

/** La pantalla del reparto de un tramo (Mis guardias): tarjetas, asignar, ajustar minutos, clases sobrevenidas e historial. */
class GuardSlotComponentTest extends ControllerTestCase
{
    use InteractsWithLiveComponents;

    private const DATE = '2099-03-02'; // lunes futuro: siempre dentro del plazo de edición

    private EducationalCentre $centre;
    private AcademicYear $year;
    private TimeSlot $slot;
    private GuardPost $library;
    private Teacher $ana;
    private Teacher $beto;
    private Teacher $admin;
    private Teacher $outsider;

    protected function setUp(): void
    {
        parent::setUp();

        $request = new Request();
        $request->setSession(new Session(new MockArraySessionStorage()));
        /** @var RequestStack $stack */
        $stack = self::getContainer()->get('request_stack');
        $stack->push($request);

        $this->centre = (new EducationalCentre())->setCode('43' . substr(md5(uniqid('', true)), 0, 6))->setName('IES')->setCity('Sevilla');
        $this->year   = (new AcademicYear())->setName('2098-2099')->setEducationalCentre($this->centre);
        $this->year->setDates(new \DateTimeImmutable('2098-09-15'), new \DateTimeImmutable('2099-06-30'));
        $this->centre->setActiveAcademicYear($this->year);

        $this->ana      = $this->teacher('Ana', 'Álvarez');
        $this->beto     = $this->teacher('Beto', 'Blanco');
        $this->admin    = $this->teacher('Dir', 'Directora');
        $this->outsider = $this->teacher('Otto', 'Ortega');
        $this->centre->addAdmin($this->admin);

        // Los docentes del curso: el reparto solo admite a quien pertenece a él.
        foreach ([$this->ana, $this->beto, $this->admin, $this->outsider] as $member) {
            $member->addAcademicYear($this->year);
        }

        $this->library = (new GuardPost())->setEducationalCentre($this->centre)->setName('Biblioteca')->setPosition(0);
        $this->slot    = (new TimeSlot())->setName('3ª hora')->setDayOfWeek(0)
            ->setStartTime(new \DateTimeImmutable('10:15'))->setEndTime(new \DateTimeImmutable('11:10'))->setAcademicYear($this->year);
        $this->slot->addGuard($this->ana)->addGuard($this->beto)->addGuardPost($this->library);
        $this->persist($this->centre, $this->year, $this->library, $this->slot);
    }

    public function testShowsThePostCardsWithTheRecommendedTeacherFirst(): void
    {
        $this->loginAs($this->ana, $this->centre);

        $component = $this->slotComponent()->call('toggleAssign', ['key' => 'post:' . $this->library->getId()->toRfc4122()]);
        $html      = (string) $component->render();

        self::assertStringContainsString('Biblioteca', $html);
        self::assertStringContainsString('Sin cubrir', $html);
        self::assertStringContainsString('Recomendado', $html);
        self::assertLessThan(strpos($html, 'Beto Blanco') ?: PHP_INT_MAX, strpos($html, 'Ana Álvarez'));
    }

    public function testAssignGivesTheWholeSlotAndMarksThePostAsCovered(): void
    {
        $this->loginAs($this->ana, $this->centre);

        $component = $this->slotComponent();
        $component->call('assign', ['key' => 'post:' . $this->library->getId()->toRfc4122(), 'teacherId' => $this->beto->getId()->toRfc4122()]);
        $html = (string) $component->render();

        self::assertSame(['Beto Blanco' => 55], $this->minutesByName());
        self::assertStringContainsString('Cubierto', $html);
        self::assertStringContainsString('55 min', $html);
    }

    // ── Compensación de minutos ──────────────────────────────────────────────

    public function testTheCompensationProposesWhatIsMissingToReachTheLowestColleague(): void
    {
        $this->makeCompensationHistory();
        $this->loginAs($this->admin, $this->centre);

        $component = $this->slotComponent()->call('toggleCompensation')->set('compensationTeacherId', $this->ana->getId()->toRfc4122());

        // En la Biblioteca, Beto lleva 40 y Carla 25: a Ana, con 10, le faltan 15. En las aulas ya iguala a quien menos lleva (0).
        self::assertSame(['class' => 0, $this->library->getId()->toRfc4122() => 15], $component->component()->compensationMinutes);
        $html = (string) $component->render();
        self::assertStringContainsString('Lleva 10 min · mínimo de sus compañeros: 25 min', $html);

        // Con otro docente cambia la propuesta: quien va por delante no necesita nada.
        $component->set('compensationTeacherId', $this->beto->getId()->toRfc4122());
        self::assertSame(['class' => 0, $this->library->getId()->toRfc4122() => 0], $component->component()->compensationMinutes);
    }

    public function testACompensationCanBeAdjustedAndChangesTheOrderButNotTheReport(): void
    {
        $this->makeCompensationHistory();
        $this->loginAs($this->admin, $this->centre);
        $library = $this->library->getId()->toRfc4122();

        $component = $this->slotComponent()->call('toggleCompensation')->set('compensationTeacherId', $this->ana->getId()->toRfc4122());
        $component->call('stepCompensation', ['key' => $library, 'delta' => 5])->call('stepCompensation', ['key' => 'class', 'delta' => -5]);
        self::assertSame(['class' => 0, $library => 20], $component->component()->compensationMinutes, 'no baja de 0');
        $component->set('compensationReason', 'Vuelve de una intervención')->call('saveCompensation');
        self::assertSame('', $component->component()->error);
        self::assertFalse($component->component()->compensationOpen);

        self::assertSame(['Carla' => [25, 0], 'Ana' => [30, 20], 'Beto' => [40, 0]], $this->ranking());
        $html = (string) $component->call('toggleAssign', ['key' => 'post:' . $library])->render();
        self::assertStringContainsString('30 min en este tramo (20 de compensación)', preg_replace('/\s+/', ' ', $html) ?? '');

        // No son guardias hechas.
        $report = self::getContainer()->get(\App\Service\GuardStatisticsService::class)->build($this->year, new \DateTimeImmutable('2098-09-15'), new \DateTimeImmutable('2099-06-30'));
        self::assertSame(75, $report->totalMinutes);
    }

    public function testTheHistoryShowsTheCompensationAndOnlyTheManagementReadsTheReason(): void
    {
        $this->loginAs($this->admin, $this->centre);
        $this->compensate($this->ana, ['class' => 10, $this->library->getId()->toRfc4122() => 15], 'Vuelve de una intervención');

        $html = (string) $this->slotComponent()->call('toggleHistory')->render();
        self::assertStringContainsString('Compensación: Dir Directora añadió minutos a Ana Álvarez (Aulas: 10, Biblioteca: 15). Motivo: Vuelve de una intervención', $html);

        $this->loginAs($this->beto, $this->centre);
        $html = (string) $this->slotComponent()->call('toggleHistory')->render();
        self::assertStringContainsString('Compensación: Dir Directora añadió minutos a Ana Álvarez', $html);
        self::assertStringNotContainsString('intervención', $html);
        self::assertStringNotContainsString('Compensar minutos', $html);
    }

    public function testACompensationNeedsAReasonAndSomeValidMinutes(): void
    {
        $this->loginAs($this->admin, $this->centre);
        $library = $this->library->getId()->toRfc4122();

        self::assertStringContainsString('Escribe el motivo', $this->compensate($this->ana, [$library => 15], '  '));
        self::assertStringContainsString('al menos en una categoría', $this->compensate($this->ana, [$library => 0], 'Motivo'));
        self::assertStringContainsString('múltiplos de 5', $this->compensate($this->ana, [$library => 7], 'Motivo'));
        self::assertStringContainsString('múltiplos de 5', $this->compensate($this->ana, [$library => -5], 'Motivo'));
        self::assertStringContainsString('múltiplos de 5', $this->compensate($this->ana, [$library => 100000], 'Motivo'));
        self::assertStringContainsString('no está disponible', $this->compensate($this->outsider, [$library => 15], 'Motivo'), 'no tiene guardia en el tramo');
        self::assertSame(0, $this->em->getRepository(\App\Entity\GuardCompensation::class)->count([]));
    }

    public function testTheRestOfTheStaffCannotCompensateNorCancel(): void
    {
        $this->loginAs($this->admin, $this->centre);
        $library = $this->library->getId()->toRfc4122();
        $this->compensate($this->ana, [$library => 15], 'Motivo');
        $id = $this->em->getRepository(\App\Entity\GuardCompensation::class)->findAll()[0]->getId()->toRfc4122();

        $this->loginAs($this->beto, $this->centre);
        self::assertStringContainsString('No tienes permiso', $this->compensate($this->beto, [$library => 15], 'Motivo'));
        $component = $this->slotComponent()->call('toggleCompensation')->call('cancelCompensation', ['id' => $id]);
        self::assertStringContainsString('No tienes permiso', $component->component()->error);
        self::assertStringNotContainsString('Motivo', (string) $component->render());
        self::assertSame(1, $this->em->getRepository(\App\Entity\GuardCompensation::class)->count(['cancelledAt' => null]));
    }

    public function testACancelledCompensationStopsCountingAndStaysInTheHistory(): void
    {
        $this->makeCompensationHistory();
        $this->loginAs($this->admin, $this->centre);
        $this->compensate($this->ana, [$this->library->getId()->toRfc4122() => 15], 'Me he equivocado');
        $id = $this->em->getRepository(\App\Entity\GuardCompensation::class)->findAll()[0]->getId()->toRfc4122();

        $component = $this->slotComponent()->call('toggleCompensation');
        self::assertStringContainsString('Me he equivocado', (string) $component->render());
        $component->call('cancelCompensation', ['id' => $id])->call('toggleHistory');

        self::assertSame(['Ana' => [10, 0], 'Carla' => [25, 0], 'Beto' => [40, 0]], $this->ranking());
        $html = (string) $component->render();
        self::assertStringContainsString('Compensación anulada: Dir Directora retiró los 15 min añadidos a Ana Álvarez', $html);
        self::assertStringContainsString('Compensación: Dir Directora añadió minutos a Ana Álvarez', $html);
        $component->call('cancelCompensation', ['id' => $id]);
        self::assertStringContainsString('No se ha encontrado', $component->component()->error);
    }

    public function testACompensationFollowsTheTurnInASubstitution(): void
    {
        $this->makeCompensationHistory();
        $this->loginAs($this->admin, $this->centre);
        $this->compensate($this->ana, [$this->library->getId()->toRfc4122() => 15], 'Motivo');

        $replacement = self::getContainer()->get(\App\Service\TeacherReplacement::class);
        $replacement->start(
            $this->em->find(Teacher::class, $this->ana->getId()),
            $this->em->find(Teacher::class, $this->outsider->getId()),
            $this->em->find(AcademicYear::class, $this->year->getId()),
        );
        $this->flush();
        self::assertSame(['Carla' => [25, 0], 'Otto' => [25, 15], 'Beto' => [40, 0]], $this->ranking());

        // Quien está sustituida no aparece para compensarla: su turno lo ocupa otro.
        $html = (string) $this->slotComponent()->call('toggleCompensation')->render();
        self::assertStringNotContainsString('Álvarez, Ana', $html);
        self::assertStringContainsString('Ortega, Otto', $html);
    }

    /** El ejemplo del manual (capítulo «Ausencias y guardias», «Compensar minutos a un docente»): si esto cambia, hay que corregirlo. */
    public function testTheExampleInTheManualIsTrue(): void
    {
        // Ana hace la primera guardia y falta seis lunes; Beto y Carla se reparten la Biblioteca (55 min cada vez).
        $carla = $this->teacher('Carla', 'Cano');
        $carla->addAcademicYear($this->year);
        $this->slot->addGuard($carla);
        $this->flush();
        foreach (['2099-01-12' => $this->ana, '2099-01-19' => $this->beto, '2099-01-26' => $carla, '2099-02-02' => $this->beto, '2099-02-09' => $carla, '2099-02-16' => $this->beto, '2099-02-23' => $carla] as $day => $teacher) {
            $this->libraryShift($teacher, $day);
        }
        self::assertSame(['Ana' => [55, 0], 'Beto' => [165, 0], 'Carla' => [165, 0]], $this->ranking());

        // Sin compensar, le tocan los dos lunes siguientes.
        self::assertSame(['Ana', 'Ana', 'Beto', 'Carla', 'Ana'], $this->nextMondays(5));

        // Con lo que se propone (110) entra en la rotación normal: uno de cada tres.
        $this->loginAs($this->admin, $this->centre);
        $component = $this->slotComponent()->call('toggleCompensation')->set('compensationTeacherId', $this->ana->getId()->toRfc4122());
        self::assertSame(110, $component->component()->compensationMinutes[$this->library->getId()->toRfc4122()]);
        $this->compensate($this->ana, [$this->library->getId()->toRfc4122() => 110], 'Motivo');
        self::assertSame(['Ana', 'Beto', 'Carla', 'Ana'], $this->nextMondays(4));

        // Con 5 minutos más, empiezan sus compañeros.
        $this->compensate($this->ana, [$this->library->getId()->toRfc4122() => 5], 'Motivo');
        self::assertSame(['Beto', 'Carla', 'Ana', 'Beto'], $this->nextMondays(4));
    }

    private function libraryShift(Teacher $teacher, string $day): void
    {
        $coverage = (new \App\Entity\GuardCoverage($this->em->find(TimeSlot::class, $this->slot->getId()), new \DateTimeImmutable($day), \App\Entity\GuardCoverageKind::Post))
            ->setGuardPost($this->em->find(GuardPost::class, $this->library->getId()));
        $this->persist($coverage, new GuardShift($coverage, $this->em->find(Teacher::class, $teacher->getId()), 55));
    }

    /**
     * A quién se recomienda en la Biblioteca los próximos lunes si cada vez se asigna al recomendado (sin dejarlo guardado).
     *
     * @return list<string>
     */
    private function nextMondays(int $count): array
    {
        $names = [];
        $added = [];
        $day   = new \DateTimeImmutable(self::DATE);
        for ($i = 0; $i < $count; ++$i, $day = $day->modify('+1 week')) {
            $slot  = $this->em->find(TimeSlot::class, $this->slot->getId());
            $post  = $this->em->find(GuardPost::class, $this->library->getId());
            $first = self::getContainer()->get(\App\Service\GuardRoster::class)->candidates($slot, $day, $post)[0];
            $names[] = $first->teacher->getName()->getFirstName();
            $coverage = (new \App\Entity\GuardCoverage($slot, $day, \App\Entity\GuardCoverageKind::Post))->setGuardPost($post);
            $this->persist($coverage, new GuardShift($coverage, $first->teacher, 55));
            $added[] = $coverage;
        }
        foreach ($added as $coverage) {
            $this->em->refresh($coverage);
            $this->em->remove($coverage);
        }
        $this->flush();

        return $names;
    }

    /** Biblioteca, el lunes anterior: Ana 10 min, Beto 40 y Carla 25 (Carla se añade a las guardias del tramo). */
    private function makeCompensationHistory(): void
    {
        $carla = $this->teacher('Carla', 'Cano');
        $carla->addAcademicYear($this->year);
        $this->slot->addGuard($carla);
        $coverage = (new \App\Entity\GuardCoverage($this->slot, new \DateTimeImmutable('2099-02-23'), \App\Entity\GuardCoverageKind::Post))->setGuardPost($this->library);
        $this->persist($coverage, new GuardShift($coverage, $this->ana, 10), new GuardShift($coverage, $this->beto, 40), new GuardShift($coverage, $carla, 25));
    }

    /**
     * Rellena y envía el formulario de compensación.
     *
     * @param array<string, int> $minutes
     * @return string el error que queda en pantalla
     */
    private function compensate(Teacher $teacher, array $minutes, string $reason): string
    {
        return $this->slotComponent()->call('toggleCompensation')
            ->set('compensationTeacherId', $teacher->getId()->toRfc4122())
            ->set('compensationMinutes', $minutes)
            ->set('compensationReason', $reason)
            ->call('saveCompensation')
            ->component()->error;
    }

    /** @return array<string, array{int, int}> en la Biblioteca, por orden: minutos acumulados y cuántos son de compensación */
    private function ranking(): array
    {
        $slot   = $this->em->find(TimeSlot::class, $this->slot->getId());
        $post   = $this->em->find(GuardPost::class, $this->library->getId());
        $result = [];
        foreach (self::getContainer()->get(\App\Service\GuardRoster::class)->candidates($slot, new \DateTimeImmutable(self::DATE), $post) as $candidate) {
            $result[$candidate->teacher->getName()->getFirstName()] = [$candidate->accumulatedMinutes, $candidate->compensationMinutes];
        }

        return $result;
    }

    public function testTwoPeopleCanTakeTurnsAndTheSecondOnlyGetsWhatIsMissing(): void
    {
        $this->loginAs($this->ana, $this->centre);
        $key = 'post:' . $this->library->getId()->toRfc4122();

        $component = $this->slotComponent();
        $component->call('assign', ['key' => $key, 'teacherId' => $this->ana->getId()->toRfc4122()]);
        $shift = $this->firstShift();
        $component->call('setMinutes', ['shiftId' => $shift->getId()->toRfc4122(), 'minutes' => 30]);
        $html = (string) $component->render();
        self::assertStringContainsString('Faltan 25 min', $html);

        $component->call('assign', ['key' => $key, 'teacherId' => $this->beto->getId()->toRfc4122()]);

        self::assertSame(['Ana Álvarez' => 30, 'Beto Blanco' => 25], $this->minutesByName());
        self::assertStringContainsString('Cubierto', (string) $component->render());
    }

    public function testATeacherWithNoFreeTimeGetsAReadableError(): void
    {
        $other = (new GuardPost())->setEducationalCentre($this->centre)->setName('Patio')->setPosition(1);
        $this->slot->addGuardPost($other);
        $this->persist($other);
        $this->loginAs($this->ana, $this->centre);

        $component = $this->slotComponent();
        $component->call('assign', ['key' => 'post:' . $this->library->getId()->toRfc4122(), 'teacherId' => $this->ana->getId()->toRfc4122()]);
        $component->call('assign', ['key' => 'post:' . $other->getId()->toRfc4122(), 'teacherId' => $this->ana->getId()->toRfc4122()]);

        self::assertStringContainsString('solo puede sumar 0 min', (string) $component->render());
        self::assertSame(['Ana Álvarez' => 55], $this->minutesByName());
    }

    public function testAdjustingBeyondTheSlotShowsTheLimitAndKeepsTheOldValue(): void
    {
        $this->loginAs($this->ana, $this->centre);
        $component = $this->slotComponent();
        $component->call('assign', ['key' => 'post:' . $this->library->getId()->toRfc4122(), 'teacherId' => $this->ana->getId()->toRfc4122()]);

        $component->call('setMinutes', ['shiftId' => $this->firstShift()->getId()->toRfc4122(), 'minutes' => 60]);

        self::assertStringContainsString('solo puede sumar 55 min', (string) $component->render());
        self::assertSame(['Ana Álvarez' => 55], $this->minutesByName());
    }

    public function testRemovingAShiftAndTheHistoryTellWhoDidWhat(): void
    {
        $this->loginAs($this->ana, $this->centre);
        $component = $this->slotComponent();
        $component->call('assign', ['key' => 'post:' . $this->library->getId()->toRfc4122(), 'teacherId' => $this->beto->getId()->toRfc4122()]);
        $component->call('removeShift', ['shiftId' => $this->firstShift()->getId()->toRfc4122()]);
        $component->call('toggleHistory');
        $html = (string) $component->render();

        self::assertSame([], $this->minutesByName());
        self::assertStringContainsString('Ana Álvarez asignó a Beto Blanco a «Biblioteca» (55 min).', $html);
        self::assertStringContainsString('Ana Álvarez quitó a Beto Blanco de «Biblioteca» (55 min).', $html);
    }

    public function testASuddenClassCanBeAddedWithoutAnAbsenceAndAssigned(): void
    {
        $this->loginAs($this->ana, $this->centre);
        $component = $this->slotComponent();
        $component->call('toggleClassForm');
        $component->set('classGroups', '1ºA, 1ºB')->set('classRoom', 'A-3')->set('classNote', 'Se fue a urgencias');
        $component->call('saveClass');
        $html = (string) $component->render();

        self::assertStringContainsString('1ºA, 1ºB', $html);
        self::assertStringContainsString('A-3', $html);
        self::assertStringContainsString('Se fue a urgencias', $html);

        $coverage = $this->coverages()->findForSlotAndDate($this->slot, new \DateTimeImmutable(self::DATE))[0];
        $component->call('assign', ['key' => 'coverage:' . $coverage->getId()->toRfc4122(), 'teacherId' => $this->beto->getId()->toRfc4122()]);
        self::assertSame(['Beto Blanco' => 55], $this->minutesByName());
    }

    public function testAnAbsentTeacherWithoutActivityCanBeCoveredWithOneTap(): void
    {
        $this->persist((new Absence())->setTeacher($this->outsider)->setAcademicYear($this->year)
            ->setStartDate(new \DateTimeImmutable(self::DATE))->setEndDate(new \DateTimeImmutable(self::DATE)));
        $this->loginAs($this->ana, $this->centre);

        $component = $this->slotComponent();
        self::assertStringContainsString('Otto Ortega', (string) $component->render());
        $component->call('coverAbsent', ['teacherId' => $this->outsider->getId()->toRfc4122()]);
        $html = (string) $component->render();

        self::assertStringContainsString('Clase de Otto Ortega', $html);
        self::assertCount(1, $this->coverages()->findForSlotAndDate($this->slot, new \DateTimeImmutable(self::DATE)));
    }

    public function testAnActivityShowsAsAClassCardAndIsAssignable(): void
    {
        $course = (new Course())->setName('ESO')->setAcademicYear($this->year);
        $group  = (new Group())->setName('2ºB')->setCourse($course);
        $this->persist($course, $group);
        $groupTeacher = new GroupTeacher($group, $this->outsider, 'Lengua');
        $this->persist($groupTeacher);
        $absence = (new Absence())->setTeacher($this->outsider)->setAcademicYear($this->year)
            ->setStartDate(new \DateTimeImmutable(self::DATE))->setEndDate(new \DateTimeImmutable(self::DATE));
        $this->persist($absence);
        $activity = (new Activity())->setAbsence($absence)->setDate(new \DateTimeImmutable(self::DATE))->setTimeSlot($this->slot)
            ->setDescription('Ejercicios')->setClassroom('B-12')->addSubject($groupTeacher);
        $absence->addActivity($activity);
        $this->persist($activity);
        $this->loginAs($this->ana, $this->centre);

        $component = $this->slotComponent();
        $html      = (string) $component->render();
        self::assertStringContainsString('2ºB', $html);
        self::assertStringContainsString('B-12', $html);

        $component->call('assign', ['key' => 'activity:' . $activity->getId()->toRfc4122(), 'teacherId' => $this->ana->getId()->toRfc4122()]);
        self::assertSame(['Ana Álvarez' => 55], $this->minutesByName());
    }

    public function testOnlyManagementCanAddReinforcementsFromThePanel(): void
    {
        $key = 'post:' . $this->library->getId()->toRfc4122();

        $this->loginAs($this->ana, $this->centre);
        $asGuard = $this->slotComponent()->call('toggleAssign', ['key' => $key]);
        self::assertStringNotContainsString('Añadir un refuerzo', (string) $asGuard->render());

        $this->loginAs($this->admin, $this->centre);
        $asAdmin = $this->slotComponent()->call('toggleAssign', ['key' => $key]);
        self::assertStringContainsString('Añadir un refuerzo', (string) $asAdmin->render());
        $asAdmin->set('reinforcementId', $this->outsider->getId()->toRfc4122());
        $asAdmin->call('addReinforcement', ['key' => $key]);

        self::assertSame(['Otto Ortega' => 55], $this->minutesByName());
        self::assertTrue($this->firstShift()->isReinforcement());
    }

    public function testAfterTheDeadlineGuardsSeeItReadOnlyButManagementCanStillEdit(): void
    {
        $this->loginAs($this->ana, $this->centre);
        $past = $this->createLiveComponent('GuardSlotComponent', ['timeSlot' => $this->slot, 'date' => '2025-01-06'], $this->client);
        $html = (string) $past->render();
        self::assertStringContainsString('Solo lectura', $html);
        self::assertStringNotContainsString('Cubrir una clase', $html);

        $this->loginAs($this->admin, $this->centre);
        $asAdmin = $this->createLiveComponent('GuardSlotComponent', ['timeSlot' => $this->slot, 'date' => '2025-01-06'], $this->client);
        self::assertStringNotContainsString('Solo lectura', (string) $asAdmin->render());
        self::assertStringContainsString('Cubrir una clase', (string) $asAdmin->render());
    }

    public function testSomeoneNotOnGuardCannotOpenTheComponent(): void
    {
        $this->loginAs($this->outsider, $this->centre);

        $this->expectException(\Symfony\Component\Security\Core\Exception\AccessDeniedException::class);
        $this->slotComponent()->render();
    }

    // ── Auxiliares ───────────────────────────────────────────────────────────

    private function slotComponent(): \Symfony\UX\LiveComponent\Test\TestLiveComponent
    {
        return $this->createLiveComponent('GuardSlotComponent', ['timeSlot' => $this->slot, 'date' => self::DATE], $this->client);
    }

    /** @return array<string, int> minutos por nombre, de todo lo asignado ese día en el tramo (leído de nuevo de la base de datos) */
    private function minutesByName(): array
    {
        $this->em->clear();
        $result = [];
        /** @var GuardShiftRepository $repo */
        $repo = self::getContainer()->get(GuardShiftRepository::class);
        foreach ($repo->findAll() as $shift) {
            $result[$shift->getTeacher()->getName()->full()] = $shift->getMinutes();
        }
        ksort($result);

        return $result;
    }

    private function firstShift(): GuardShift
    {
        $this->em->clear();
        /** @var GuardShiftRepository $repo */
        $repo   = self::getContainer()->get(GuardShiftRepository::class);
        $shifts = $repo->findAll();
        self::assertNotEmpty($shifts);

        return $shifts[0];
    }

    private function coverages(): GuardCoverageRepository
    {
        /** @var GuardCoverageRepository $repo */
        $repo = self::getContainer()->get(GuardCoverageRepository::class);

        return $repo;
    }

    private function teacher(string $first, string $last): Teacher
    {
        $teacher = (new Teacher(new PersonName($first, $last)))->setUsername(strtolower($first) . uniqid('', false));
        $this->persist($teacher);

        return $teacher;
    }
}
