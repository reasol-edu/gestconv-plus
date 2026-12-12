<?php

declare(strict_types=1);

namespace App\Tests\Integration\Service;

use App\Entity\AcademicYear;
use App\Entity\Communication;
use App\Entity\CommunicationMethod;
use App\Entity\CommunicationResult;
use App\Entity\Course;
use App\Entity\EducationalCentre;
use App\Entity\Group;
use App\Entity\GuardCoverage;
use App\Entity\GuardCoverageKind;
use App\Entity\GuardPost;
use App\Entity\GuardShift;
use App\Entity\IncidentReport;
use App\Entity\NonWorkingDay;
use App\Entity\PersonName;
use App\Entity\PushSubscription;
use App\Entity\ReferralStatus;
use App\Entity\Sanction;
use App\Entity\SanctionMeasure;
use App\Entity\SanctionMeasureCategory;
use App\Entity\Student;
use App\Entity\StudentReferral;
use App\Entity\TasksCompletionStatus;
use App\Entity\Teacher;
use App\Entity\TimeSlot;
use App\Repository\StudentReferralRepository;
use App\Service\ReferralEntry;
use App\Service\ReferralException;
use App\Service\ReferralRoster;
use App\Tests\Integration\RepositoryTestCase;
use App\Tests\Support\RecordingPushDispatcher;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

/** Los destinos de expulsión: a quién se espera cada día, qué se anota y quién puede hacerlo. «Hoy» es el lunes 14 de diciembre de 2026. */
class ReferralRosterTest extends RepositoryTestCase
{
    use ClockSensitiveTrait;

    private EducationalCentre $centre;
    private AcademicYear $year;
    private Group $group;
    private GuardPost $room;
    private GuardPost $reflection;
    private Teacher $attendant;
    private Teacher $outsider;
    private Teacher $admin;
    private Teacher $sender;
    private Teacher $tutor;
    private Student $ana;
    private Student $beto;
    private Student $carla;
    private \DateTimeImmutable $today;

    protected function setUp(): void
    {
        parent::setUp();
        self::mockTime('2026-12-14 09:30:00');
        RecordingPushDispatcher::reset();

        $this->centre = (new EducationalCentre())->setCode('47' . substr(md5(uniqid('', true)), 0, 6))->setName('IES')->setCity('Sevilla');
        $this->year   = (new AcademicYear())->setName('2026-2027')->setEducationalCentre($this->centre);
        $this->year->setDates(new \DateTimeImmutable('2026-09-15'), new \DateTimeImmutable('2027-06-30'));
        $this->centre->setActiveAcademicYear($this->year);
        $course      = (new Course())->setName('1º ESO')->setAcademicYear($this->year);
        $this->group = (new Group())->setName('1ºA')->setCourse($course);

        $this->attendant = $this->teacher('Ana', 'Álvarez');
        $this->outsider  = $this->teacher('Otto', 'Ortega');
        $this->sender    = $this->teacher('Sara', 'Sánchez');
        $this->tutor     = $this->teacher('Tomás', 'Tutor');
        $this->admin     = $this->teacher('Dir', 'Directora');
        $this->centre->addAdmin($this->admin);
        $this->group->addTutor($this->tutor);

        $this->room       = (new GuardPost())->setEducationalCentre($this->centre)->setName('Aula de convivencia')->setAcceptsReferrals(true)->setPosition(0);
        $this->reflection = (new GuardPost())->setEducationalCentre($this->centre)->setName('Aula de reflexión')->setAcceptsReferrals(true)->setPosition(1);

        $this->ana   = $this->student('Ana', 'Pérez');
        $this->beto  = $this->student('Beto', 'Álvaro');
        $this->carla = $this->student('Carla', 'Zapata');

        $this->persist($this->centre, $this->year, $course, $this->group, $this->room, $this->reflection);
        $this->today = new \DateTimeImmutable('2026-12-14');

        $this->assign($this->attendant, $this->room, '2026-12-14');
    }

    protected function tearDown(): void
    {
        RecordingPushDispatcher::reset();
        parent::tearDown();
    }

    // ── A quién se espera ────────────────────────────────────────────────────

    public function testStudentsExpelledToTheDestinationAreExpectedThatDay(): void
    {
        $this->report($this->ana, $this->room, '2026-12-14 10:20');
        $this->report($this->beto, $this->reflection, '2026-12-14 10:25');
        $this->report($this->carla, $this->room, '2026-12-13 10:20'); // de otro día

        $entries = $this->roster()->entries($this->room, $this->today);

        self::assertSame(['Ana'], $this->firstNames($entries));
        self::assertTrue($entries[0]->isExpected());
        self::assertNull($entries[0]->status());
        self::assertSame('10:20', $entries[0]->expelledAt()?->format('H:i'));
        self::assertSame($this->sender->getId()->toRfc4122(), $entries[0]->sender()?->getId()->toRfc4122());
    }

    public function testASanctionExpectsTheStudentEveryWorkingDayOfItsRangeOnly(): void
    {
        $this->sanction($this->beto, $this->room, '2026-12-14', '2026-12-18');

        self::assertSame(['Beto'], $this->firstNames($this->roster()->entries($this->room, new \DateTimeImmutable('2026-12-14'))));
        self::assertSame(['Beto'], $this->firstNames($this->roster()->entries($this->room, new \DateTimeImmutable('2026-12-18'))));
        self::assertSame([], $this->firstNames($this->roster()->entries($this->room, new \DateTimeImmutable('2026-12-13')))); // antes (y domingo)
        self::assertSame([], $this->firstNames($this->roster()->entries($this->room, new \DateTimeImmutable('2026-12-19')))); // sábado
        self::assertSame([], $this->firstNames($this->roster()->entries($this->reflection, $this->today)), 'otro destino');
    }

    public function testNoSanctionIsExpectedOnAHolidayInsideItsRange(): void
    {
        $this->persist((new NonWorkingDay())->setAcademicYear($this->year)->setDate(new \DateTimeImmutable('2026-12-16'))->setDescription('Fiesta del centro'));
        $this->sanction($this->beto, $this->room, '2026-12-14', '2026-12-18');

        self::assertSame([], $this->roster()->entries($this->room, new \DateTimeImmutable('2026-12-16')));
        self::assertSame(['Beto'], $this->firstNames($this->roster()->entries($this->room, new \DateTimeImmutable('2026-12-17'))));
    }

    public function testASanctionNotNotifiedOrPrescribedDoesNotExpectTheStudent(): void
    {
        $this->sanction($this->beto, $this->room, '2026-12-14', '2026-12-18', notified: false);
        $this->sanction($this->carla, $this->room, '2026-12-14', '2026-12-18')->setPrescribedAt(new \DateTimeImmutable('2026-12-10'));
        $this->flush();

        self::assertSame([], $this->roster()->entries($this->room, $this->today));
    }

    public function testAStudentWithAReportAndASanctionIsASingleEntry(): void
    {
        $report   = $this->report($this->ana, $this->room, '2026-12-14 10:20');
        $sanction = $this->sanction($this->ana, $this->room, '2026-12-14', '2026-12-16');

        $entries = $this->roster()->entries($this->room, $this->today);
        self::assertCount(1, $entries);
        self::assertSame($report->getId()->toRfc4122(), $entries[0]->report?->getId()->toRfc4122());
        self::assertSame($sanction->getId()->toRfc4122(), $entries[0]->sanction?->getId()->toRfc4122());

        $this->roster()->arrive($entries[0], $this->attendant);

        $after = $this->roster()->entries($this->room, $this->today);
        self::assertCount(1, $after, 'una vez anotada su llegada no vuelve a salir como esperado');
        self::assertSame(ReferralStatus::Present, $after[0]->status());
        self::assertSame($sanction->getId()->toRfc4122(), $after[0]->visit?->getSanction()?->getId()->toRfc4122());
    }

    public function testEntriesAreOrderedExpectedAndPresentFirstThenByName(): void
    {
        $this->report($this->carla, $this->room, '2026-12-14 10:00');
        $this->report($this->ana, $this->room, '2026-12-14 10:10');
        $this->report($this->beto, $this->room, '2026-12-14 10:20');
        $roster = $this->roster();
        $byName = $this->byName($roster->entries($this->room, $this->today));

        $roster->arrive($byName['Carla'], $this->attendant);
        $roster->markNoShow($byName['Ana'], $this->attendant);
        $roster->leave($roster->arrive($byName['Beto'], $this->attendant), $this->attendant);

        // Presente (Carla) → no se presentó (Ana) → ha salido (Beto)
        self::assertSame(['Carla', 'Ana', 'Beto'], $this->firstNames($roster->entries($this->room, $this->today)));
    }

    // ── Anotar ───────────────────────────────────────────────────────────────

    public function testArrivingCreatesAVisitWithTheTimeAndTheAttendant(): void
    {
        $this->report($this->ana, $this->room, '2026-12-14 10:20');
        $entry = $this->roster()->entries($this->room, $this->today)[0];

        $visit = $this->roster()->arrive($entry, $this->attendant);

        self::assertSame(ReferralStatus::Present, $visit->getStatus());
        self::assertSame('09:30', $visit->getArrivedAt()?->format('H:i'));
        self::assertSame($this->attendant->getId()->toRfc4122(), $visit->getAttendedBy()?->getId()->toRfc4122());
        self::assertSame($entry->report?->getId()->toRfc4122(), $visit->getIncidentReport()?->getId()->toRfc4122());
        self::assertSame($this->group->getId()->toRfc4122(), $visit->getGroup()->getId()->toRfc4122());
    }

    public function testMarkingTheSameStudentTwiceDoesNotDuplicateTheVisit(): void
    {
        $this->report($this->ana, $this->room, '2026-12-14 10:20');
        $entry = $this->roster()->entries($this->room, $this->today)[0];

        $first  = $this->roster()->arrive($entry, $this->attendant);
        $second = $this->roster()->arrive($entry, $this->attendant); // la misma entrada, ya vieja: otra persona llegó antes

        self::assertSame($first->getId()->toRfc4122(), $second->getId()->toRfc4122());
        self::assertSame(1, $this->visits()->countByPost($this->room));
    }

    public function testANoShowIsRecordedAndCanBeCorrectedWhenTheStudentArrivesLater(): void
    {
        $this->report($this->ana, $this->room, '2026-12-14 10:20');
        $entry = $this->roster()->entries($this->room, $this->today)[0];

        $visit = $this->roster()->markNoShow($entry, $this->attendant);
        self::assertSame(ReferralStatus::NoShow, $visit->getStatus());
        self::assertNull($visit->getArrivedAt());

        $this->roster()->arrive($this->roster()->entries($this->room, $this->today)[0], $this->attendant);
        $this->em->clear();
        $reloaded = $this->visits()->findByPostAndDate($this->room, $this->today)[0];
        self::assertSame(ReferralStatus::Present, $reloaded->getStatus());
        self::assertSame('09:30', $reloaded->getArrivedAt()?->format('H:i'));
    }

    public function testAStudentWhoIsPresentCannotBeMarkedAbsentWithoutUndoingTheArrival(): void
    {
        $this->report($this->ana, $this->room, '2026-12-14 10:20');
        $visit = $this->roster()->arrive($this->roster()->entries($this->room, $this->today)[0], $this->attendant);

        $this->expectReason(ReferralException::INVALID_STATE, fn () => $this->roster()->markNoShow($this->roster()->entries($this->room, $this->today)[0], $this->attendant));

        self::assertSame(ReferralStatus::Present, $visit->getStatus());
    }

    public function testLeavingReopeningAndUndoing(): void
    {
        $this->report($this->ana, $this->room, '2026-12-14 10:20');
        $roster = $this->roster();
        $visit  = $roster->arrive($roster->entries($this->room, $this->today)[0], $this->attendant);

        $roster->leave($visit, $this->attendant);
        self::assertSame(ReferralStatus::Left, $visit->getStatus());
        self::assertSame('09:30', $visit->getLeftAt()?->format('H:i'));
        $this->expectReason(ReferralException::INVALID_STATE, fn () => $roster->leave($visit, $this->attendant));

        $roster->reopen($visit, $this->attendant);
        self::assertSame(ReferralStatus::Present, $visit->getStatus());
        self::assertNull($visit->getLeftAt());
        $this->expectReason(ReferralException::INVALID_STATE, fn () => $roster->reopen($visit, $this->attendant));

        $roster->revert($visit, $this->attendant);
        $entries = $roster->entries($this->room, $this->today);
        self::assertCount(1, $entries);
        self::assertTrue($entries[0]->isExpected(), 'al deshacer, vuelve a la lista de los esperados');
        self::assertSame(0, $this->visits()->countByPost($this->room));
    }

    public function testAnUnexpectedStudentCanBeAddedOnceAndOnlyToADestination(): void
    {
        $roster = $this->roster();

        $visit = $roster->addStudent($this->room, $this->today, $this->carla, $this->group, $this->attendant);

        self::assertSame(ReferralStatus::Present, $visit->getStatus());
        self::assertNull($visit->getIncidentReport());
        self::assertNull($visit->getSanction());
        $this->expectReason(ReferralException::ALREADY, fn () => $roster->addStudent($this->room, $this->today, $this->carla, $this->group, $this->attendant));

        $library = (new GuardPost())->setEducationalCentre($this->centre)->setName('Biblioteca')->setPosition(2);
        $this->persist($library);
        $this->assign($this->attendant, $library, '2026-12-14');
        $this->expectReason(ReferralException::NOT_FOUND, fn () => $roster->addStudent($library, $this->today, $this->beto, $this->group, $this->attendant));
        $this->reflection->setActive(false);
        $this->flush();
        $this->expectReason(ReferralException::NOT_FOUND, fn () => $roster->addStudent($this->reflection, $this->today, $this->beto, $this->group, $this->admin));
    }

    public function testDoneTasksAreReflectedInTheReportAndObservationsAreKept(): void
    {
        $report = $this->report($this->ana, $this->room, '2026-12-14 10:20');
        $roster = $this->roster();
        $visit  = $roster->arrive($roster->entries($this->room, $this->today)[0], $this->attendant);

        $roster->annotate($visit, TasksCompletionStatus::Yes, '  Trabajó bien  ', $this->attendant);

        $this->em->clear();
        $reloaded = $this->visits()->findByPostAndDate($this->room, $this->today)[0];
        self::assertSame(TasksCompletionStatus::Yes, $reloaded->getTasksDone());
        self::assertSame('Trabajó bien', $reloaded->getObservations());
        self::assertSame(TasksCompletionStatus::Yes, $reloaded->getIncidentReport()?->getTasksCompleted());
        self::assertSame($report->getId()->toRfc4122(), $reloaded->getIncidentReport()?->getId()->toRfc4122());

        // Tras limpiar el EntityManager el docente del test queda desconectado: se vuelve a pedir.
        $attendant = $this->em->getReference(Teacher::class, $this->attendant->getId());
        self::assertInstanceOf(Teacher::class, $attendant);
        $roster->annotate($reloaded, null, '   ', $attendant);
        self::assertNull($reloaded->getObservations(), 'un texto vacío no se guarda');
        self::assertSame(TasksCompletionStatus::Yes, $reloaded->getIncidentReport()?->getTasksCompleted(), 'sin dato nuevo no se borra lo del parte');
    }

    public function testMovingAStudentToAnotherDestinationFollowsTheReport(): void
    {
        $this->report($this->ana, $this->room, '2026-12-14 10:20');
        $roster = $this->roster();
        $visit  = $roster->arrive($roster->entries($this->room, $this->today)[0], $this->attendant);

        $roster->move($visit, $this->reflection, $this->admin);

        self::assertSame($this->reflection->getId()->toRfc4122(), $visit->getReferralPost()->getId()->toRfc4122());
        self::assertSame($this->reflection->getId()->toRfc4122(), $visit->getIncidentReport()?->getReferralPost()?->getId()->toRfc4122());
        self::assertSame([], $roster->entries($this->room, $this->today), 'ya no está en el destino de origen ni vuelve a esperarse allí');
        self::assertSame(['Ana'], $this->firstNames($roster->entries($this->reflection, $this->today)));
    }

    public function testMovingIsRefusedWhenTheStudentAlreadyHasAVisitInTheTargetOrItDoesNotAcceptReferrals(): void
    {
        $this->report($this->ana, $this->room, '2026-12-14 10:20');
        $roster = $this->roster();
        $visit  = $roster->arrive($roster->entries($this->room, $this->today)[0], $this->attendant);
        $roster->addStudent($this->reflection, $this->today, $this->ana, $this->group, $this->admin);
        $this->expectReason(ReferralException::ALREADY, fn () => $roster->move($visit, $this->reflection, $this->admin));

        $library = (new GuardPost())->setEducationalCentre($this->centre)->setName('Biblioteca')->setPosition(2);
        $this->persist($library);
        $this->expectReason(ReferralException::NOT_FOUND, fn () => $roster->move($visit, $library, $this->admin));
    }

    // ── Permisos y plazo ─────────────────────────────────────────────────────

    public function testOnlyWhoAttendsTheDestinationOrManagementCanSeeAndEditIt(): void
    {
        $roster = $this->roster();

        self::assertTrue($roster->canView($this->attendant, $this->room, $this->today));
        self::assertTrue($roster->canView($this->admin, $this->room, $this->today));
        self::assertFalse($roster->canView($this->outsider, $this->room, $this->today));
        self::assertFalse($roster->canView($this->attendant, $this->reflection, $this->today), 'solo atiende el que tiene asignado');
        self::assertFalse($roster->canView($this->attendant, $this->room, new \DateTimeImmutable('2026-12-15')), 'otro día');

        $this->report($this->ana, $this->room, '2026-12-14 10:20');
        $entry = $roster->entries($this->room, $this->today)[0];
        $this->expectReason(ReferralException::FORBIDDEN, fn () => $roster->arrive($entry, $this->outsider));
        $this->expectReason(ReferralException::FORBIDDEN, fn () => $roster->addStudent($this->room, $this->today, $this->beto, $this->group, $this->outsider));
        self::assertSame(0, $this->visits()->countByPost($this->room));
    }

    public function testTeachersCanCorrectTheDayAndTheNextWorkingDayAndManagementAlways(): void
    {
        $this->assign($this->attendant, $this->room, '2026-12-11'); // viernes
        $friday = new \DateTimeImmutable('2026-12-11');
        $this->report($this->ana, $this->room, '2026-12-11 10:20');

        // Hoy es lunes 14: el viernes ya pasó, pero el siguiente día lectivo (el lunes) aún no.
        self::assertTrue($this->roster()->canEdit($this->attendant, $this->room, $friday));
        $arrived = $this->roster()->arrive($this->roster()->entries($this->room, $friday)[0], $this->attendant);
        self::assertNull($arrived->getArrivedAt(), 'en un día pasado no se inventa la hora');

        self::mockTime('2026-12-15 09:00:00'); // martes: se acabó el plazo del profesorado
        self::assertFalse($this->roster()->canEdit($this->attendant, $this->room, $friday));
        self::assertTrue($this->roster()->canEdit($this->admin, $this->room, $friday));
        $this->expectReason(ReferralException::CLOSED, fn () => $this->roster()->leave($arrived, $this->attendant));
        $this->roster()->leave($arrived, $this->admin);
        self::assertSame(ReferralStatus::Left, $arrived->getStatus());
    }

    public function testFutureDaysCanBePlannedAheadOfTime(): void
    {
        $this->assign($this->attendant, $this->room, '2026-12-21');

        self::assertTrue($this->roster()->canEdit($this->attendant, $this->room, new \DateTimeImmutable('2026-12-21')));
    }

    // ── Avisos ───────────────────────────────────────────────────────────────

    public function testANoShowNotifiesTheSenderAndTheTutorsButNotTheOneWhoMarkedIt(): void
    {
        RecordingPushDispatcher::$configured = true;
        $this->subscribe($this->sender, 'https://push.example/sender');
        $this->subscribe($this->tutor, 'https://push.example/tutor');
        $this->subscribe($this->attendant, 'https://push.example/attendant');
        $this->subscribe($this->outsider, 'https://push.example/outsider');
        $report = $this->report($this->ana, $this->room, '2026-12-14 10:20');

        $this->roster()->markNoShow($this->roster()->entries($this->room, $this->today)[0], $this->attendant);

        $endpoints = array_merge(...array_map(static fn (array $s): array => $s['endpoints'], RecordingPushDispatcher::$sent));
        sort($endpoints);
        self::assertSame(['https://push.example/sender', 'https://push.example/tutor'], $endpoints);
        $payload = RecordingPushDispatcher::$sent[0]['payload'];
        self::assertStringContainsString('Ana Pérez', $payload['body']);
        self::assertStringContainsString('Aula de convivencia', $payload['body']);
        self::assertSame('/partes/' . $report->getId()->toRfc4122(), $payload['url']);
    }

    public function testNothingIsSentWhenTheStudentArrivesOrWhenTheNoShowIsRepeated(): void
    {
        RecordingPushDispatcher::$configured = true;
        $this->subscribe($this->sender, 'https://push.example/sender');
        $this->report($this->ana, $this->room, '2026-12-14 10:20');
        $this->report($this->beto, $this->room, '2026-12-14 10:30');
        $byName = $this->byName($this->roster()->entries($this->room, $this->today));

        $this->roster()->arrive($byName['Ana'], $this->attendant);
        self::assertSame([], RecordingPushDispatcher::$sent);

        $this->roster()->markNoShow($byName['Beto'], $this->attendant);
        $this->roster()->markNoShow($byName['Beto'], $this->attendant);
        self::assertCount(1, RecordingPushDispatcher::$sent);
    }

    // ── Cierre automático ────────────────────────────────────────────────────

    public function testVisitsLeftOpenOnAPreviousDayAreClosedWithoutInventingAnExitTime(): void
    {
        $roster = $this->roster();
        $roster->addStudent($this->room, $this->today, $this->ana, $this->group, $this->attendant);
        $done = $roster->addStudent($this->room, $this->today, $this->beto, $this->group, $this->attendant);
        $roster->leave($done, $this->attendant);
        self::mockTime('2026-12-15 01:15:00');

        self::assertSame(1, $this->roster()->closeFinishedVisits());

        $this->em->clear();
        $byName = [];
        foreach ($this->visits()->findByPostAndDate($this->room, $this->today) as $visit) {
            $byName[$visit->getStudent()->getName()->getFirstName()] = $visit;
        }
        self::assertSame(ReferralStatus::Left, $byName['Ana']->getStatus());
        self::assertNull($byName['Ana']->getLeftAt());
        self::assertSame('2026-12-15 01:15', $byName['Ana']->getAutoClosedAt()?->format('Y-m-d H:i'));
        self::assertNull($byName['Beto']->getAutoClosedAt(), 'el que ya había salido no se toca');
        self::assertSame('09:30', $byName['Beto']->getLeftAt()?->format('H:i'));
        self::assertSame(0, $this->roster()->closeFinishedVisits(), 'una segunda pasada no encuentra nada');
    }

    public function testTodaysVisitsAreNotClosed(): void
    {
        $this->roster()->addStudent($this->room, $this->today, $this->ana, $this->group, $this->attendant);

        self::assertSame(0, $this->roster()->closeFinishedVisits());
    }

    // ── Consultas ────────────────────────────────────────────────────────────

    public function testTheNumberOfQueriesDoesNotGrowWithTheNumberOfStudents(): void
    {
        // 40 alumnos: si hubiera una consulta por fila, solo la lista ya pasaría de cuarenta (hoy son 6, independientes de cuántos haya).
        $queries = $this->queriesToListAndRead(8);

        self::assertLessThanOrEqual(10, $queries, 'listar un destino y leer lo que enseña la pantalla no puede costar una consulta por alumno');
    }

    // ── Auxiliares ───────────────────────────────────────────────────────────

    /**
     * Cuántas consultas cuesta listar un destino con ese número de alumnos de cada clase (con visita de un parte, con visita de una
     * sanción, con visita añadida a mano, esperado por parte y esperado por sanción) y leer todo lo que la pantalla enseña de cada uno.
     */
    private function queriesToListAndRead(int $perKind): int
    {
        $roster = $this->roster();
        $post   = $this->reflection;
        $this->assign($this->attendant, $post, '2026-12-14');
        $this->flush();
        $entries = [];
        for ($i = 0; $i < $perKind; $i++) {
            $fromReport   = $this->student('Parte' . $i, 'Alfa');
            $fromSanction = $this->student('Sancion' . $i, 'Beta');
            $manual       = $this->student('Mano' . $i, 'Gamma');
            $expectedRep  = $this->student('EsperaParte' . $i, 'Delta');
            $expectedSan  = $this->student('EsperaSancion' . $i, 'Epsilon');
            $this->report($fromReport, $post, '2026-12-14 10:20');
            $this->sanction($fromSanction, $post, '2026-12-14', '2026-12-18');
            $this->report($expectedRep, $post, '2026-12-14 10:30');
            $this->sanction($expectedSan, $post, '2026-12-14', '2026-12-18');
            $entries[$fromReport->getId()->toRfc4122()]   = 'report';
            $entries[$fromSanction->getId()->toRfc4122()] = 'sanction';
            $roster->addStudent($post, $this->today, $manual, $this->group, $this->attendant);
        }
        foreach ($roster->entries($post, $this->today) as $entry) {
            if (($entries[$entry->student->getId()->toRfc4122()] ?? null) !== null) {
                $roster->arrive($entry, $this->attendant);
            }
        }
        $this->flush();
        $this->em->clear();

        /** @var \Doctrine\Bundle\DoctrineBundle\Middleware\BacktraceDebugDataHolder $holder */
        $holder = self::getContainer()->get('doctrine.debug_data_holder');
        $holder->reset();

        $listed = $this->roster()->entries($post, $this->today);
        foreach ($listed as $entry) {
            // Lo que enseña la tarjeta de cada alumno.
            $entry->student->getName()->full();
            $entry->group->getName();
            $entry->sender()?->getName()->full();
            $entry->expelledAt();
            $entry->assignedTasks();
            $entry->visit?->getStatus();
            $entry->visit?->getAttendedBy()?->getName()->full();
            $entry->visit?->getCreatedBy()?->getName()->full();
            $entry->sanction?->getEffectiveTo();
        }
        self::assertCount(5 * $perKind, $listed);

        return count($holder->getData()['default'] ?? []);
    }

    // ── Más auxiliares ───────────────────────────────────────────────────────

    private function roster(): ReferralRoster
    {
        /** @var ReferralRoster $roster */
        $roster = self::getContainer()->get(ReferralRoster::class);

        return $roster;
    }

    private function visits(): StudentReferralRepository
    {
        /** @var StudentReferralRepository $repo */
        $repo = self::getContainer()->get(StudentReferralRepository::class);

        return $repo;
    }

    /** @param callable(): mixed $call */
    private function expectReason(string $reason, callable $call): void
    {
        try {
            $call();
        } catch (ReferralException $e) {
            self::assertSame($reason, $e->reason);

            return;
        }
        self::fail('Se esperaba ReferralException con «' . $reason . '».');
    }

    /**
     * @param list<ReferralEntry> $entries
     * @return list<string>
     */
    private function firstNames(array $entries): array
    {
        return array_map(static fn (ReferralEntry $e): string => $e->student->getName()->getFirstName(), $entries);
    }

    /**
     * @param list<ReferralEntry> $entries
     * @return array<string, ReferralEntry>
     */
    private function byName(array $entries): array
    {
        $byName = [];
        foreach ($entries as $entry) {
            $byName[$entry->student->getName()->getFirstName()] = $entry;
        }

        return $byName;
    }

    private function teacher(string $first, string $last): Teacher
    {
        $teacher = (new Teacher(new PersonName($first, $last)))->setUsername(strtolower($first) . uniqid('', false));
        $this->persist($teacher);

        return $teacher;
    }

    private function student(string $first, string $last): Student
    {
        $student = (new Student(new PersonName($first, $last)))->setStudentId('NIE' . uniqid('', false));
        $this->persist($student);

        return $student;
    }

    private function subscribe(Teacher $teacher, string $endpoint): void
    {
        $this->persist(new PushSubscription($teacher, $endpoint, 'p256dh', 'auth'));
    }

    /** Pone a un docente a atender un destino un día (un turno en una cobertura del puesto). */
    private function assign(Teacher $teacher, GuardPost $post, string $date): void
    {
        $slot = (new TimeSlot())->setName('3ª ' . $date)->setDayOfWeek((int) (new \DateTimeImmutable($date))->format('N') - 1)
            ->setStartTime(new \DateTimeImmutable('10:15'))->setEndTime(new \DateTimeImmutable('11:10'))->setAcademicYear($this->year);
        $this->persist($slot);
        $coverage = (new GuardCoverage($slot, new \DateTimeImmutable($date), GuardCoverageKind::Post))->setGuardPost($post);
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

    private function sanction(Student $student, GuardPost $post, string $from, string $to, bool $notified = true): Sanction
    {
        $category = (new SanctionMeasureCategory())->setEducationalCentre($this->centre)->setName('Cat' . uniqid('', false))->setPosition(0);
        $measure  = (new SanctionMeasure())->setEducationalCentre($this->centre)->setCategory($category)->setName('Atención')->setHasDateRange(true)->setReferralPost($post);
        $sanction = (new Sanction())
            ->setAcademicYear($this->year)
            ->setStudent($student)
            ->setGroup($this->group)
            ->setRegisteredBy($this->sender)
            ->setDetails('Atención en el aula')
            ->setNoMeasureApplied(false)
            ->setEffectiveFrom(new \DateTimeImmutable($from))
            ->setEffectiveTo(new \DateTimeImmutable($to));
        $sanction->addMeasure($measure);
        $this->persist($category, $measure, $sanction);

        if ($notified) {
            $method        = (new CommunicationMethod())->setEducationalCentre($this->centre)->setName('Llamada')->setPosition(0)->setActive(true);
            $communication = Communication::forSanction($sanction, $method, $this->sender, new \DateTimeImmutable('2026-12-10'), CommunicationResult::Notified);
            $this->persist($method, $communication);
            $sanction->setNotifiedCommunication($communication);
            $this->flush();
        }

        return $sanction;
    }
}
