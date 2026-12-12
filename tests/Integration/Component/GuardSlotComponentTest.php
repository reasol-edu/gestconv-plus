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
