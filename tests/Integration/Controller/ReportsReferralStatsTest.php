<?php

declare(strict_types=1);

namespace App\Tests\Integration\Controller;

use App\Entity\AcademicYear;
use App\Entity\Course;
use App\Entity\EducationalCentre;
use App\Entity\Group;
use App\Entity\GuardPost;
use App\Entity\PersonName;
use App\Entity\ReferralStatus;
use App\Entity\Student;
use App\Entity\StudentReferral;
use App\Entity\Teacher;
use App\Service\ReferralStatisticsService;
use App\Tests\Integration\ControllerTestCase;
use OpenSpout\Reader\XLSX\Reader;

/** El informe de ocupación de los destinos de expulsión: cifras, página, Excel y quién puede verlo. */
class ReportsReferralStatsTest extends ControllerTestCase
{
    private EducationalCentre $centre;
    private AcademicYear $year;
    private Group $group;
    private Teacher $admin;
    private Teacher $plain;
    private GuardPost $room;
    private GuardPost $reflection;
    private Student $ana;
    private Student $beto;

    protected function setUp(): void
    {
        parent::setUp();

        $this->centre = (new EducationalCentre())->setCode('45' . substr(md5(uniqid('', true)), 0, 6))->setName('IES')->setCity('Sevilla');
        $this->year   = (new AcademicYear())->setName('2026-2027')->setEducationalCentre($this->centre);
        $this->year->setDates(new \DateTimeImmutable('2026-09-15'), new \DateTimeImmutable('2027-06-30'));
        $this->centre->setActiveAcademicYear($this->year);
        $course      = (new Course())->setName('1º ESO')->setAcademicYear($this->year);
        $this->group = (new Group())->setName('1ºA')->setCourse($course);
        $this->admin = (new Teacher(new PersonName('Dir', 'Directora')))->setUsername('dir' . uniqid('', false))->setAdmin(true);
        $this->centre->addAdmin($this->admin);
        $this->plain      = (new Teacher(new PersonName('Pepe', 'Plano')))->setUsername('pepe' . uniqid('', false));
        $this->room       = (new GuardPost())->setEducationalCentre($this->centre)->setName('Aula de convivencia')->setAcceptsReferrals(true)->setPosition(0);
        $this->reflection = (new GuardPost())->setEducationalCentre($this->centre)->setName('Aula de reflexión')->setAcceptsReferrals(true)->setPosition(1);
        $this->ana        = (new Student(new PersonName('Ana', 'García')))->setStudentId('A' . uniqid('', false));
        $this->beto       = (new Student(new PersonName('Beto', 'Blanco')))->setStudentId('B' . uniqid('', false));
        $this->group->addStudent($this->ana);
        $this->group->addStudent($this->beto);
        $this->persist($this->centre, $this->year, $course, $this->group, $this->admin, $this->plain, $this->room, $this->reflection, $this->ana, $this->beto);

        // Octubre: Ana 2 veces al aula (una de 30 min y otra sin salida) y 1 no se presenta; Beto una vez a la sala de reflexión (50 min).
        $this->visit($this->ana, $this->room, '2026-10-05', ReferralStatus::Left, '09:00', '09:30');
        $this->visit($this->ana, $this->room, '2026-10-06', ReferralStatus::Present, '09:00', null);
        $this->visit($this->ana, $this->room, '2026-10-07', ReferralStatus::NoShow);
        $this->visit($this->beto, $this->reflection, '2026-10-05', ReferralStatus::Left, '10:00', '10:50');
        // Noviembre: Beto en el aula.
        $this->visit($this->beto, $this->room, '2026-11-02', ReferralStatus::Left, '09:00', '09:10');
    }

    public function testTheReportAddsUpVisitsStudentsNoShowsAndStay(): void
    {
        /** @var ReferralStatisticsService $service */
        $service = self::getContainer()->get(ReferralStatisticsService::class);

        $report = $service->build($this->year, new \DateTimeImmutable('2026-09-15'), new \DateTimeImmutable('2027-06-30'));

        self::assertSame(4, $report->attended);
        self::assertSame(2, $report->students);
        self::assertSame(1, $report->noShows);
        self::assertSame(20, $report->noShowPercent(), '1 de 5 anotaciones');
        self::assertSame(30, $report->averageMinutes, '(30 + 50 + 10) / 3 visitas con salida');
        self::assertSame(['2026-10', '2026-11'], $report->months);

        self::assertSame('Aula de convivencia', $report->byPost[0]['post']);
        self::assertSame(['attended' => 3, 'students' => 2, 'noShows' => 1, 'averageMinutes' => 20, 'peak' => 1], array_diff_key($report->byPost[0], ['post' => 1]));
        self::assertSame(['2026-10' => 2, '2026-11' => 1], $report->byPostMonth['Aula de convivencia']);

        // Quien repite: Ana (2 visitas y 1 ausencia) antes que Beto (2 visitas).
        self::assertSame(['García, Ana', 'Blanco, Beto'], array_column($report->topStudents, 'name'));
        self::assertSame(2, $report->topStudents[0]['attended']);
        self::assertSame(1, $report->topStudents[0]['noShows']);
    }

    public function testTheRangeLimitsWhatIsCounted(): void
    {
        /** @var ReferralStatisticsService $service */
        $service = self::getContainer()->get(ReferralStatisticsService::class);

        $report = $service->build($this->year, new \DateTimeImmutable('2026-11-01'), new \DateTimeImmutable('2026-11-30'));
        self::assertSame(1, $report->attended);
        self::assertSame(0, $report->noShows);

        self::assertTrue($service->build($this->year, new \DateTimeImmutable('2027-01-01'), new \DateTimeImmutable('2027-01-31'))->isEmpty());
    }

    public function testThePageShowsTheTablesAndDefaultsToTheWholeYear(): void
    {
        $this->loginAs($this->admin, $this->centre);

        $crawler = $this->client->request('GET', $this->url());

        self::assertResponseIsSuccessful();
        $text = $crawler->text();
        self::assertStringContainsString('Por destino', $text);
        self::assertStringContainsString('Aula de reflexión', $text);
        self::assertStringContainsString('García, Ana', $text);
        self::assertStringContainsString('1 (20 %)', $text);
        self::assertStringContainsString('Octubre 2026', $text);
        self::assertSame(1, $crawler->filter('a[href*="/expulsados/excel"]')->count());
    }

    public function testAnEmptyRangeSaysSo(): void
    {
        $this->loginAs($this->admin, $this->centre);

        $this->client->request('GET', $this->url() . '?from=2027-01-01&to=2027-01-31');

        self::assertResponseIsSuccessful();
        self::assertStringContainsString('No hay visitas anotadas', (string) $this->client->getResponse()->getContent());
    }

    public function testTheExcelHasOneRowPerDayAndDestination(): void
    {
        $this->loginAs($this->admin, $this->centre);

        $this->client->request('GET', $this->url() . '/excel?from=2026-09-15&to=2027-06-30');

        self::assertResponseIsSuccessful();
        self::assertStringContainsString('spreadsheetml', (string) $this->client->getResponse()->headers->get('Content-Type'));

        $path = tempnam(sys_get_temp_dir(), 'expulsados') . '.xlsx';
        file_put_contents($path, $this->client->getInternalResponse()->getContent());
        $reader = new Reader();
        $reader->open($path);
        $rows = [];
        foreach ($reader->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $row) {
                $rows[] = array_map(static fn ($value) => (string) $value, $row->toArray());
            }
        }
        $reader->close();
        unlink($path);

        self::assertSame(['Fecha', 'Destino', 'Visitas', 'Alumnos', 'No se presentaron'], $rows[0]);
        self::assertContains(['2026-10-05', 'Aula de convivencia', '1', '1', '0'], $rows);
        self::assertContains(['2026-10-07', 'Aula de convivencia', '0', '0', '1'], $rows);
        self::assertContains(['2026-10-05', 'Aula de reflexión', '1', '1', '0'], $rows);
        self::assertCount(1 + 5, $rows);
    }

    public function testOnlyCentreManagementSeesTheReport(): void
    {
        $this->loginAs($this->plain, $this->centre);

        $this->client->request('GET', $this->url());

        self::assertResponseStatusCodeSame(403);
    }

    public function testTheReportsHubLinksToTheReport(): void
    {
        $this->loginAs($this->admin, $this->centre);

        $crawler = $this->client->request('GET', '/centro/' . $this->centre->getId()->toRfc4122() . '/informes');

        self::assertSame(1, $crawler->filter('a[href$="/informes/expulsados"]')->count());
    }

    public function testTheQueryCountDoesNotGrowWithTheNumberOfVisits(): void
    {
        for ($i = 0; $i < 15; ++$i) {
            $this->visit($this->ana, $this->room, '2026-12-' . str_pad((string) (1 + $i), 2, '0', STR_PAD_LEFT), ReferralStatus::Left, '09:00', '09:20');
        }
        $this->loginAs($this->admin, $this->centre);

        $queries = $this->countQueries($this->url());

        self::assertLessThanOrEqual(14, $queries, sprintf('El informe hace %d consultas con 20 visitas.', $queries));
    }

    private function visit(Student $student, GuardPost $post, string $date, ReferralStatus $status, ?string $arrived = null, ?string $left = null): void
    {
        $visit = new StudentReferral($this->year, $student, $this->group, $post, new \DateTimeImmutable($date), $status);
        if ($arrived !== null) {
            $visit->setArrivedAt(new \DateTimeImmutable($date . ' ' . $arrived));
        }
        if ($left !== null) {
            $visit->setLeftAt(new \DateTimeImmutable($date . ' ' . $left));
        }
        $this->persist($visit);
    }

    private function url(): string
    {
        return '/centro/' . $this->centre->getId()->toRfc4122() . '/informes/expulsados';
    }
}
