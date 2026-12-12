<?php

declare(strict_types=1);

namespace App\Tests\Integration\Component;

use App\Entity\AcademicYear;
use App\Entity\Course;
use App\Entity\EducationalCentre;
use App\Entity\Group;
use App\Entity\GuardCoverage;
use App\Entity\GuardCoverageKind;
use App\Entity\GuardPost;
use App\Entity\GuardShift;
use App\Entity\IncidentReport;
use App\Entity\PersonName;
use App\Entity\ReferralStatus;
use App\Entity\Student;
use App\Entity\StudentReferral;
use App\Entity\TasksCompletionStatus;
use App\Entity\Teacher;
use App\Entity\TimeSlot;
use App\Repository\StudentReferralRepository;
use App\Tests\Integration\ControllerTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\UX\LiveComponent\Test\InteractsWithLiveComponents;
use Symfony\UX\LiveComponent\Test\TestLiveComponent;

/** La pantalla de un destino de expulsión: tarjetas del alumnado, anotar llegada, ausencia y salida, tareas, cambio de destino y alta. */
class ReferralPostComponentTest extends ControllerTestCase
{
    use InteractsWithLiveComponents;

    private const DATE = '2099-03-02'; // lunes futuro: siempre dentro del plazo de edición

    private EducationalCentre $centre;
    private AcademicYear $year;
    private Group $group;
    private GuardPost $room;
    private GuardPost $reflection;
    private Teacher $ana;
    private Teacher $admin;
    private Teacher $outsider;
    private Teacher $sender;
    private Student $carla;
    private Student $dani;

    protected function setUp(): void
    {
        parent::setUp();

        $request = new Request();
        $request->setSession(new Session(new MockArraySessionStorage()));
        /** @var RequestStack $stack */
        $stack = self::getContainer()->get('request_stack');
        $stack->push($request);

        $this->centre = (new EducationalCentre())->setCode('49' . substr(md5(uniqid('', true)), 0, 6))->setName('IES')->setCity('Sevilla');
        $this->year   = (new AcademicYear())->setName('2098-2099')->setEducationalCentre($this->centre);
        $this->year->setDates(new \DateTimeImmutable('2098-09-15'), new \DateTimeImmutable('2099-06-30'));
        $this->centre->setActiveAcademicYear($this->year);
        $course      = (new Course())->setName('1º ESO')->setAcademicYear($this->year);
        $this->group = (new Group())->setName('1ºA')->setCourse($course);

        $this->ana      = $this->teacher('Ana', 'Álvarez');
        $this->admin    = $this->teacher('Dir', 'Directora');
        $this->outsider = $this->teacher('Otto', 'Ortega');
        $this->sender   = $this->teacher('Sara', 'Sánchez');
        $this->centre->addAdmin($this->admin);

        $this->room       = (new GuardPost())->setEducationalCentre($this->centre)->setName('Aula de convivencia')->setAcceptsReferrals(true)->setPosition(0);
        $this->reflection = (new GuardPost())->setEducationalCentre($this->centre)->setName('Aula de reflexión')->setAcceptsReferrals(true)->setPosition(1);
        $this->carla      = $this->student('Carla', 'Zapata');
        $this->dani       = $this->student('Dani', 'Álvaro');
        // La dirección, el profesorado y el alumnado del curso se guardan con él (están ya enlazados a su curso y grupo).
        $this->persist(
            $this->centre, $this->year, $course, $this->group, $this->room, $this->reflection,
            $this->ana, $this->admin, $this->outsider, $this->sender, $this->carla, $this->dani,
        );

        $this->assign($this->ana, $this->room, self::DATE);
    }

    public function testListsTheExpectedStudentsWithWhoSentThemAndTheirTasks(): void
    {
        $this->report($this->carla, $this->room, self::DATE . ' 10:20');
        $this->loginAs($this->ana, $this->centre);

        $html = (string) $this->component()->render();

        self::assertStringContainsString('Zapata, Carla', $html);
        self::assertStringContainsString('1ºA', $html);
        self::assertStringContainsString('Se le espera', $html);
        self::assertStringContainsString('Expulsado de clase por Sara Sánchez a las', $html);
        self::assertStringContainsString('Ejercicios 1 a 5', $html);
        self::assertStringContainsString('Atiende: Ana Álvarez', $html);
        self::assertStringContainsString('1 esperado', $html);
        self::assertStringContainsString('Ha llegado', $html);
    }

    public function testArrivingAndLeavingMoveTheStudentThroughTheStates(): void
    {
        $this->report($this->carla, $this->room, self::DATE . ' 10:20');
        $this->loginAs($this->ana, $this->centre);
        $component = $this->component();

        $component->call('arrive', ['key' => 'new:' . $this->carla->getId()->toRfc4122()]);
        $html = (string) $component->render();
        self::assertStringContainsString('Está aquí', $html);
        self::assertStringContainsString('1 aquí', $html);
        self::assertStringContainsString('Sale', $html);

        $component->call('leave', ['visitId' => $this->onlyVisit()->getId()->toRfc4122()]);
        $html = (string) $component->render();
        self::assertStringContainsString('Ha salido', $html);
        self::assertStringContainsString('Deshacer salida', $html);
        self::assertSame(ReferralStatus::Left, $this->onlyVisit()->getStatus());
    }

    public function testNoShowIsRecordedAndShownInRed(): void
    {
        $this->report($this->carla, $this->room, self::DATE . ' 10:20');
        $this->loginAs($this->ana, $this->centre);
        $component = $this->component();

        $component->call('noShow', ['key' => 'new:' . $this->carla->getId()->toRfc4122()]);
        $html = (string) $component->render();

        self::assertStringContainsString('No se ha presentado', $html);
        self::assertStringContainsString('Ha llegado ahora', $html);
        self::assertSame(ReferralStatus::NoShow, $this->onlyVisit()->getStatus());
    }

    public function testDoneTasksAndObservationsAreSavedAndReflectedInTheReport(): void
    {
        $this->report($this->carla, $this->room, self::DATE . ' 10:20');
        $this->loginAs($this->ana, $this->centre);
        $component = $this->component();
        $component->call('arrive', ['key' => 'new:' . $this->carla->getId()->toRfc4122()]);
        $visitId = $this->onlyVisit()->getId()->toRfc4122();

        $component->call('toggleNotes', ['visitId' => $visitId]);
        self::assertStringContainsString('¿Ha hecho las tareas?', (string) $component->render());
        $component->call('setTasks', ['visitId' => $visitId, 'value' => 'yes']);
        $component->set('notesText', 'Trabajó en silencio');
        $component->call('saveNotes', ['visitId' => $visitId]);

        $visit = $this->onlyVisit();
        self::assertSame(TasksCompletionStatus::Yes, $visit->getTasksDone());
        self::assertSame('Trabajó en silencio', $visit->getObservations());
        self::assertSame(TasksCompletionStatus::Yes, $visit->getIncidentReport()?->getTasksCompleted());
        $html = (string) $component->render();
        self::assertStringContainsString('Trabajó en silencio', $html);
        self::assertStringContainsString('ha hecho las tareas', $html);
    }

    public function testMovingAStudentToAnotherDestinationTakesHimOutOfTheList(): void
    {
        $this->report($this->carla, $this->room, self::DATE . ' 10:20');
        $this->loginAs($this->ana, $this->centre);
        $component = $this->component();
        $component->call('arrive', ['key' => 'new:' . $this->carla->getId()->toRfc4122()]);
        $visitId = $this->onlyVisit()->getId()->toRfc4122();

        $component->call('toggleMove', ['visitId' => $visitId]);
        self::assertStringContainsString('Aula de reflexión', (string) $component->render());
        $component->call('move', ['visitId' => $visitId, 'postId' => $this->reflection->getId()->toRfc4122()]);

        self::assertStringNotContainsString('Zapata, Carla', (string) $component->render());
        self::assertSame($this->reflection->getId()->toRfc4122(), $this->onlyVisit()->getReferralPost()->getId()->toRfc4122());
    }

    public function testAnUnexpectedStudentCanBeFoundAndAdded(): void
    {
        $this->loginAs($this->ana, $this->centre);
        $component = $this->component();

        $component->call('toggleAdd');
        $component->set('addQuery', 'Álvaro');
        $html = (string) $component->render();
        self::assertStringContainsString('Álvaro, Dani', $html);

        $component->call('addStudent', ['studentId' => $this->dani->getId()->toRfc4122(), 'groupId' => $this->group->getId()->toRfc4122()]);

        $html = (string) $component->render();
        self::assertStringContainsString('Álvaro, Dani', $html);
        self::assertStringContainsString('Está aquí', $html);
        self::assertStringContainsString('Añadido aquí por quien atiende', $html);
        self::assertSame(ReferralStatus::Present, $this->onlyVisit()->getStatus());
    }

    public function testUndoingAnArrivalPutsTheStudentBackAmongTheExpected(): void
    {
        $this->report($this->carla, $this->room, self::DATE . ' 10:20');
        $this->loginAs($this->ana, $this->centre);
        $component = $this->component();
        $component->call('arrive', ['key' => 'new:' . $this->carla->getId()->toRfc4122()]);

        $component->call('revert', ['visitId' => $this->onlyVisit()->getId()->toRfc4122()]);

        $html = (string) $component->render();
        self::assertStringContainsString('Se le espera', $html);
        self::assertSame([], $this->visits());
    }

    public function testAStaleKeyShowsAReadableErrorAndKeepsTheList(): void
    {
        $this->report($this->carla, $this->room, self::DATE . ' 10:20');
        $this->loginAs($this->ana, $this->centre);
        $component = $this->component();

        $component->call('arrive', ['key' => 'new:' . $this->dani->getId()->toRfc4122()]);

        $html = (string) $component->render();
        self::assertStringContainsString('No se ha encontrado lo que pedías', $html);
        self::assertStringContainsString('Zapata, Carla', $html);
        self::assertSame([], $this->visits());
    }

    public function testPastTheEditWindowTeachersSeeItReadOnlyButManagementCanStillAct(): void
    {
        $past = '2020-01-06';
        $this->assign($this->ana, $this->room, $past);
        $this->report($this->carla, $this->room, $past . ' 10:20');

        $this->loginAs($this->ana, $this->centre);
        $html = (string) $this->createLiveComponent('ReferralPostComponent', ['post' => $this->room, 'date' => $past], $this->client)->render();
        self::assertStringContainsString('Ya ha pasado el plazo', $html);
        self::assertStringNotContainsString('Ha llegado', $html);

        $this->loginAs($this->admin, $this->centre);
        $html = (string) $this->createLiveComponent('ReferralPostComponent', ['post' => $this->room, 'date' => $past], $this->client)->render();
        self::assertStringNotContainsString('Ya ha pasado el plazo', $html);
        self::assertStringContainsString('Ha llegado', $html);
    }

    public function testWhoDoesNotAttendTheDestinationCannotOpenIt(): void
    {
        $this->loginAs($this->outsider, $this->centre);

        $this->expectException(\Symfony\Component\Security\Core\Exception\AccessDeniedException::class);
        $this->component()->render();
    }

    public function testManagementSeesAnyDestinationEvenWithoutAnAttendant(): void
    {
        $this->loginAs($this->admin, $this->centre);

        $html = (string) $this->createLiveComponent('ReferralPostComponent', ['post' => $this->reflection, 'date' => self::DATE], $this->client)->render();

        self::assertStringContainsString('Nadie tiene asignado este destino', $html);
        self::assertStringContainsString('Añadir alumno', $html);
    }

    // ── Auxiliares ───────────────────────────────────────────────────────────

    private function component(): TestLiveComponent
    {
        return $this->createLiveComponent('ReferralPostComponent', ['post' => $this->room, 'date' => self::DATE], $this->client);
    }

    /** @return list<StudentReferral> todas las visitas, leídas de nuevo de la base de datos */
    private function visits(): array
    {
        $this->em->clear();
        /** @var StudentReferralRepository $repo */
        $repo = self::getContainer()->get(StudentReferralRepository::class);

        return array_values($repo->findAll());
    }

    private function onlyVisit(): StudentReferral
    {
        $visits = $this->visits();
        self::assertCount(1, $visits);

        return $visits[0];
    }

    private function teacher(string $first, string $last): Teacher
    {
        $teacher = (new Teacher(new PersonName($first, $last)))->setUsername(strtolower($first) . uniqid('', false));
        $teacher->addAcademicYear($this->year);

        return $teacher;
    }

    private function student(string $first, string $last): Student
    {
        $student = (new Student(new PersonName($first, $last)))->setStudentId('NIE' . uniqid('', false));
        $this->group->addStudent($student);

        return $student;
    }

    private function assign(Teacher $teacher, GuardPost $post, string $date): void
    {
        $day  = new \DateTimeImmutable($date);
        $slot = (new TimeSlot())->setName('3ª ' . $date)->setDayOfWeek((int) $day->format('N') - 1)
            ->setStartTime(new \DateTimeImmutable('10:15'))->setEndTime(new \DateTimeImmutable('11:10'))->setAcademicYear($this->year);
        $this->persist($slot);
        $coverage = (new GuardCoverage($slot, $day, GuardCoverageKind::Post))->setGuardPost($post);
        $this->persist($coverage, new GuardShift($coverage, $teacher, 55));
    }

    private function report(Student $student, GuardPost $post, string $occurredAt): IncidentReport
    {
        $report = (new IncidentReport())
            ->setAcademicYear($this->year)
            ->setNumber(random_int(1, 30000))
            ->setStudent($student)
            ->setGroup($this->group)
            ->setRegisteredBy($this->sender)
            ->setOccurredAt(new \DateTimeImmutable($occurredAt))
            ->setDescription('<p>Test</p>')
            ->setExpelledFromClass(true)
            ->setReferralPost($post)
            ->setAssignedTasks('Ejercicios 1 a 5');
        $this->persist($report);

        return $report;
    }
}
