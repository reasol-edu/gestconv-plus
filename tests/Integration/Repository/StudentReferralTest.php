<?php

declare(strict_types=1);

namespace App\Tests\Integration\Repository;

use App\Entity\AcademicYear;
use App\Entity\Course;
use App\Entity\EducationalCentre;
use App\Entity\GuardPost;
use App\Entity\Group;
use App\Entity\IncidentReport;
use App\Entity\PersonName;
use App\Entity\ReferralStatus;
use App\Entity\Sanction;
use App\Entity\SanctionMeasure;
use App\Entity\SanctionMeasureCategory;
use App\Entity\Student;
use App\Entity\StudentReferral;
use App\Entity\TasksCompletionStatus;
use App\Entity\Teacher;
use App\Repository\GuardPostRepository;
use App\Repository\StudentReferralRepository;
use App\Tests\Integration\RepositoryTestCase;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;

/** El modelo de los destinos de expulsión: la visita del alumno, sus unicidades y cuándo un puesto está en uso. */
class StudentReferralTest extends RepositoryTestCase
{
    private GuardPostRepository $posts;
    private StudentReferralRepository $referrals;
    private EducationalCentre $centre;
    private AcademicYear $year;
    private Group $group;
    private Student $student;
    private Teacher $teacher;
    private GuardPost $room;

    protected function setUp(): void
    {
        parent::setUp();

        /** @var GuardPostRepository $posts */
        $posts       = self::getContainer()->get(GuardPostRepository::class);
        $this->posts = $posts;
        /** @var StudentReferralRepository $referrals */
        $referrals       = self::getContainer()->get(StudentReferralRepository::class);
        $this->referrals = $referrals;

        $this->centre  = (new EducationalCentre())->setCode('45' . substr(md5(uniqid('', true)), 0, 6))->setName('IES')->setCity('Sevilla');
        $this->year    = (new AcademicYear())->setName('2026-2027')->setEducationalCentre($this->centre);
        $course        = (new Course())->setName('DAW')->setAcademicYear($this->year);
        $this->group   = (new Group())->setName('1ºA')->setCourse($course);
        $this->student = (new Student(new PersonName('Ana', 'García')))->setStudentId('NIE' . uniqid('', false));
        $this->teacher = (new Teacher(new PersonName('Doc', 'Ente')))->setUsername('doc' . uniqid('', false));
        $this->room    = (new GuardPost())->setEducationalCentre($this->centre)->setName('Aula de convivencia')->setAcceptsReferrals(true);
        $this->persist($this->centre, $this->year, $course, $this->group, $this->student, $this->teacher, $this->room);
    }

    public function testAVisitIsStoredWithItsDetails(): void
    {
        $visit = (new StudentReferral($this->year, $this->student, $this->group, $this->room, new \DateTimeImmutable('2026-10-05'), ReferralStatus::Present))
            ->setArrivedAt(new \DateTimeImmutable('2026-10-05 10:20'))
            ->setTasksDone(TasksCompletionStatus::Yes)
            ->setObservations('Trabajó bien')
            ->setAttendedBy($this->teacher)
            ->setCreatedBy($this->teacher);
        $this->persist($visit);
        $this->em->clear();

        $reloaded = $this->referrals->find($visit->getId());

        self::assertNotNull($reloaded);
        self::assertSame(ReferralStatus::Present, $reloaded->getStatus());
        self::assertSame('2026-10-05', $reloaded->getDate()->format('Y-m-d'));
        self::assertSame('10:20', $reloaded->getArrivedAt()?->format('H:i'));
        self::assertSame(TasksCompletionStatus::Yes, $reloaded->getTasksDone());
        self::assertSame('Trabajó bien', $reloaded->getObservations());
        self::assertSame($this->room->getId()->toRfc4122(), $reloaded->getReferralPost()->getId()->toRfc4122());
        self::assertSame(1, $this->referrals->countByPost($this->room));
    }

    public function testAReportHasAtMostOneVisit(): void
    {
        $report = $this->report();
        $this->persist($this->visit('2026-10-05')->setIncidentReport($report));

        $this->expectException(UniqueConstraintViolationException::class);
        $this->persist($this->visit('2026-10-05')->setIncidentReport($report));
    }

    public function testASanctionHasAtMostOneVisitPerDayButCanHaveOneEveryDay(): void
    {
        $sanction = $this->sanction();
        $this->persist(
            $this->visit('2026-10-05')->setSanction($sanction),
            $this->visit('2026-10-06')->setSanction($sanction),
        );
        self::assertSame(2, $this->referrals->countByPost($this->room));

        $this->expectException(UniqueConstraintViolationException::class);
        $this->persist($this->visit('2026-10-06')->setSanction($sanction));
    }

    public function testManyVisitsWithoutOriginAreAllowed(): void
    {
        $this->persist($this->visit('2026-10-05'), $this->visit('2026-10-05'));

        self::assertSame(2, $this->referrals->countByPost($this->room));
    }

    public function testAPostIsUsedAsDestinationOnlyWhenAReportAMeasureOrAVisitReferencesIt(): void
    {
        self::assertFalse($this->posts->isUsedAsReferralTarget($this->room));

        $withReport = (new GuardPost())->setEducationalCentre($this->centre)->setName('Aula 2')->setAcceptsReferrals(true);
        $withVisit  = (new GuardPost())->setEducationalCentre($this->centre)->setName('Aula 3')->setAcceptsReferrals(true);
        $withMeasure = (new GuardPost())->setEducationalCentre($this->centre)->setName('Aula 4')->setAcceptsReferrals(true);
        $this->persist($withReport, $withVisit, $withMeasure);

        $this->persist($this->report()->setReferralPost($withReport));
        $this->persist(new StudentReferral($this->year, $this->student, $this->group, $withVisit, new \DateTimeImmutable('2026-10-05'), ReferralStatus::NoShow));
        $category = (new SanctionMeasureCategory())->setEducationalCentre($this->centre)->setName('Sanciones')->setPosition(0);
        $this->persist($category);
        $this->persist((new SanctionMeasure())->setEducationalCentre($this->centre)->setCategory($category)->setName('Atención')->setHasDateRange(true)->setReferralPost($withMeasure));

        self::assertTrue($this->posts->isUsedAsReferralTarget($withReport));
        self::assertTrue($this->posts->isUsedAsReferralTarget($withVisit));
        self::assertTrue($this->posts->isUsedAsReferralTarget($withMeasure));
        self::assertTrue($this->posts->isUsedByMeasures($withMeasure));
        self::assertFalse($this->posts->isUsedByMeasures($withReport));
        self::assertFalse($this->posts->isUsedAsReferralTarget($this->room));
    }

    public function testOnlyActivePostsMarkedAsDestinationAreOffered(): void
    {
        $inactive = (new GuardPost())->setEducationalCentre($this->centre)->setName('Cerrada')->setAcceptsReferrals(true)->setActive(false)->setPosition(1);
        $library  = (new GuardPost())->setEducationalCentre($this->centre)->setName('Biblioteca')->setPosition(2);
        $this->persist($inactive, $library);

        $names = array_map(static fn (GuardPost $p): string => $p->getName(), $this->posts->findActiveReferralTargets($this->centre));

        self::assertSame(['Aula de convivencia'], $names);
    }

    public function testFindingAPostByNameIgnoresCaseAndOtherCentres(): void
    {
        $other = (new EducationalCentre())->setCode('46' . substr(md5(uniqid('', true)), 0, 6))->setName('Otro')->setCity('Cádiz');
        $this->persist($other, (new GuardPost())->setEducationalCentre($other)->setName('Aula de convivencia')->setAcceptsReferrals(true));

        $found = $this->posts->findOneByCentreAndName($this->centre, '  AULA DE CONVIVENCIA ');

        self::assertSame($this->room->getId()->toRfc4122(), $found?->getId()->toRfc4122());
        self::assertNull($this->posts->findOneByCentreAndName($this->centre, 'No existe'));
    }

    public function testTheDestinationOfMeasuresAndReportsFollowsTheirOwnConditions(): void
    {
        $measure = (new SanctionMeasure())->setHasDateRange(false)->setReferralPost($this->room);
        self::assertNull($measure->getReferralPost(), 'sin fechas no hay destino');
        $measure->setHasDateRange(true)->setReferralPost($this->room);
        self::assertSame($this->room, $measure->getReferralPost());
        $measure->setHasDateRange(false);
        self::assertNull($measure->getReferralPost(), 'al quitar las fechas se pierde el destino');

        $report = (new IncidentReport())->setExpelledFromClass(false)->setReferralPost($this->room);
        self::assertNull($report->getReferralPost(), 'sin expulsión no hay destino');
        $report->setExpelledFromClass(true)->setReferralPost($this->room);
        self::assertSame($this->room, $report->getReferralPost());
        $report->setExpelledFromClass(false);
        self::assertNull($report->getReferralPost(), 'al quitar la expulsión se pierde el destino');
    }

    private function visit(string $date): StudentReferral
    {
        return new StudentReferral($this->year, $this->student, $this->group, $this->room, new \DateTimeImmutable($date), ReferralStatus::Present);
    }

    private function report(): IncidentReport
    {
        $report = (new IncidentReport())
            ->setAcademicYear($this->year)
            ->setNumber(random_int(1, 30000))
            ->setStudent($this->student)
            ->setGroup($this->group)
            ->setRegisteredBy($this->teacher)
            ->setOccurredAt(new \DateTimeImmutable('2026-10-05 10:15'))
            ->setDescription('<p>Test</p>')
            ->setExpelledFromClass(true);
        $this->persist($report);

        return $report;
    }

    private function sanction(): Sanction
    {
        $sanction = (new Sanction())
            ->setAcademicYear($this->year)
            ->setStudent($this->student)
            ->setGroup($this->group)
            ->setRegisteredBy($this->teacher)
            ->setDetails('Atención en el aula')
            ->setNoMeasureApplied(false)
            ->setEffectiveFrom(new \DateTimeImmutable('2026-10-05'))
            ->setEffectiveTo(new \DateTimeImmutable('2026-10-07'));
        $this->persist($sanction);

        return $sanction;
    }
}
