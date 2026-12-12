<?php

declare(strict_types=1);

namespace App\Tests\Integration\Controller;

use App\Entity\AcademicYear;
use App\Entity\Absence;
use App\Entity\Activity;
use App\Entity\EducationalCentre;
use App\Entity\GuardCoverage;
use App\Entity\GuardCoverageKind;
use App\Entity\GuardPost;
use App\Entity\GuardShift;
use App\Entity\PersonName;
use App\Entity\Teacher;
use App\Entity\TimeSlot;
use App\Service\GuardStatisticsReport;
use App\Service\GuardStatisticsService;
use App\Tests\Integration\ControllerTestCase;
use OpenSpout\Reader\XLSX\Reader;

/** El informe de guardias realizadas (minutos por docente, tipo de puesto y mes), su Excel y quién cubrió cada actividad. */
class ReportsGuardStatsTest extends ControllerTestCase
{
    private EducationalCentre $centre;
    private AcademicYear $year;
    private Teacher $admin;
    private Teacher $ana;
    private Teacher $beto;
    private GuardPost $library;
    private TimeSlot $slot;

    protected function setUp(): void
    {
        parent::setUp();

        $this->centre = (new EducationalCentre())->setCode('44' . substr(md5(uniqid('', true)), 0, 6))->setName('IES')->setCity('Sevilla');
        $this->year   = (new AcademicYear())->setName('2026-2027')->setEducationalCentre($this->centre);
        $this->year->setDates(new \DateTimeImmutable('2026-09-15'), new \DateTimeImmutable('2027-06-30'));
        $this->centre->setActiveAcademicYear($this->year);
        $this->admin = (new Teacher(new PersonName('Dir', 'Directora')))->setUsername('dir' . uniqid('', false))->setAdmin(true);
        $this->centre->addAdmin($this->admin);
        $this->ana  = (new Teacher(new PersonName('Ana', 'Álvarez')))->setUsername('ana' . uniqid('', false));
        $this->beto = (new Teacher(new PersonName('Beto', 'Blanco')))->setUsername('beto' . uniqid('', false));
        $this->library = (new GuardPost())->setEducationalCentre($this->centre)->setName('Biblioteca')->setPosition(0);
        $this->slot = (new TimeSlot())->setName('3ª')->setDayOfWeek(0)
            ->setStartTime(new \DateTimeImmutable('10:15'))->setEndTime(new \DateTimeImmutable('11:10'))->setAcademicYear($this->year);
        $this->persist($this->centre, $this->year, $this->admin, $this->ana, $this->beto, $this->library, $this->slot);

        // Octubre: Ana 55 en aulas y 30 en Biblioteca; Beto 25 en Biblioteca. Noviembre: Ana 40 en aulas.
        $this->shift('2026-10-05', null, $this->ana, 55);
        $this->shift('2026-10-12', $this->library, $this->ana, 30);
        $this->shift('2026-10-12', $this->library, $this->beto, 25);
        $this->shift('2026-11-02', null, $this->ana, 40);
    }

    public function testTheReportAddsUpMinutesPerTeacherKindAndMonth(): void
    {
        /** @var GuardStatisticsService $service */
        $service = self::getContainer()->get(GuardStatisticsService::class);

        $report = $service->build($this->year, new \DateTimeImmutable('2026-09-15'), new \DateTimeImmutable('2027-06-30'));

        self::assertSame(150, $report->totalMinutes);
        self::assertSame(['2026-10', '2026-11'], $report->months);
        // Los totales son diccionarios: el orden en que la base de datos devuelve las filas agrupadas no está definido.
        self::assertEquals(['class' => 95, $this->library->getId()->toRfc4122() => 55], $report->byKind);
        self::assertEquals(['2026-10' => 110, '2026-11' => 40], $report->byMonth);
        self::assertSame([GuardStatisticsReport::CLASS_KEY, $this->library->getId()->toRfc4122()], array_column($report->kinds, 'key'));
        self::assertSame('Biblioteca', $report->kinds[1]['name']);

        // Por orden alfabético: Álvarez antes que Blanco aunque la Á no sea ASCII.
        self::assertSame(['Álvarez, Ana', 'Blanco, Beto'], array_map(static fn ($t) => $t->name, $report->teachers));
        $ana = $report->teachers[0];
        self::assertSame(125, $ana->totalMinutes);
        self::assertEquals(['2026-10' => 85, '2026-11' => 40], $ana->byMonth);
        self::assertSame([GuardStatisticsReport::CLASS_KEY => 40], $ana->byMonthKind['2026-11']);
    }

    public function testTheRangeLimitsWhatIsCounted(): void
    {
        /** @var GuardStatisticsService $service */
        $service = self::getContainer()->get(GuardStatisticsService::class);

        $report = $service->build($this->year, new \DateTimeImmutable('2026-10-10'), new \DateTimeImmutable('2026-10-31'));

        self::assertSame(55, $report->totalMinutes);
        self::assertSame(['2026-10'], $report->months);
        self::assertTrue($service->build($this->year, new \DateTimeImmutable('2027-01-01'), new \DateTimeImmutable('2027-01-31'))->isEmpty());
    }

    public function testThePageShowsTheTablesAndDefaultsToTheWholeYear(): void
    {
        $this->loginAs($this->admin, $this->centre);

        $crawler = $this->client->request('GET', $this->url());

        self::assertResponseIsSuccessful();
        $text = $crawler->text();
        self::assertStringContainsString('Por docente y tipo de puesto', $text);
        self::assertStringContainsString('Por docente y mes', $text);
        self::assertStringContainsString('Álvarez, Ana', $text);
        self::assertStringContainsString('Biblioteca', $text);
        self::assertStringContainsString('2 h 30 min', $text, 'total: 150 minutos');
        self::assertStringContainsString('Octubre 2026', $text);
        self::assertSame(1, $crawler->filter('a[href*="/guardias/excel"]')->count());
    }

    public function testAnEmptyRangeSaysSo(): void
    {
        $this->loginAs($this->admin, $this->centre);

        $this->client->request('GET', $this->url() . '?from=2027-01-01&to=2027-01-31');

        self::assertResponseIsSuccessful();
        self::assertStringContainsString('No hay guardias anotadas', (string) $this->client->getResponse()->getContent());
    }

    public function testTheExcelHasOneRowPerTeacherAndMonthPlusTotals(): void
    {
        $this->loginAs($this->admin, $this->centre);

        $this->client->request('GET', $this->url() . '/excel?from=2026-09-15&to=2027-06-30');

        self::assertResponseIsSuccessful();
        self::assertStringContainsString('spreadsheetml', (string) $this->client->getResponse()->headers->get('Content-Type'));

        $path = tempnam(sys_get_temp_dir(), 'guardias') . '.xlsx';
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

        self::assertSame(['Docente', 'Mes', 'Aulas', 'Biblioteca', 'Total (min)', 'Total (horas)'], $rows[0]);
        self::assertContains(['Álvarez, Ana', '2026-10', '55', '30', '85', '1.42'], $rows);
        self::assertContains(['Álvarez, Ana', 'Total', '95', '30', '125', '2.08'], $rows);
        self::assertContains(['Blanco, Beto', '2026-10', '0', '25', '25', '0.42'], $rows);
        self::assertSame('150', $rows[count($rows) - 1][4]);
    }

    public function testOnlyCentreManagementSeesTheReport(): void
    {
        $this->loginAs($this->ana, $this->centre);

        $this->client->request('GET', $this->url());

        self::assertResponseStatusCodeSame(403);
    }

    public function testTheReportsHubLinksToTheGuardReport(): void
    {
        $this->loginAs($this->admin, $this->centre);

        $crawler = $this->client->request('GET', '/centro/' . $this->centre->getId()->toRfc4122() . '/informes');

        self::assertSame(1, $crawler->filter('a[href$="/informes/guardias"]')->count());
    }

    public function testTheAbsenceShowsWhoCoveredEachActivity(): void
    {
        $absence = (new Absence())->setTeacher($this->beto)->setAcademicYear($this->year)
            ->setStartDate(new \DateTimeImmutable('2026-10-19'))->setEndDate(new \DateTimeImmutable('2026-10-19'));
        $this->persist($absence);
        $activity = (new Activity())->setAbsence($absence)->setDate(new \DateTimeImmutable('2026-10-19'))->setTimeSlot($this->slot)->setDescription('Ejercicios');
        $absence->addActivity($activity);
        $this->persist($activity);
        $coverage = (new GuardCoverage($this->slot, new \DateTimeImmutable('2026-10-19'), GuardCoverageKind::ClassRoom))->setActivity($activity);
        $this->persist($coverage, new GuardShift($coverage, $this->ana, 30), new GuardShift($coverage, $this->admin, 25));
        $this->loginAs($this->admin, $this->centre);

        $crawler = $this->client->request('GET', '/ausencias/' . $absence->getId()->toRfc4122());

        self::assertResponseIsSuccessful();
        $text = $crawler->text();
        self::assertStringContainsString('Cubierta por:', $text);
        self::assertStringContainsString('Ana Álvarez (30 min)', $text);
        self::assertStringContainsString('Dir Directora (25 min)', $text);
    }

    public function testAnActivityNobodyCoveredShowsNoCoverageLine(): void
    {
        $absence = (new Absence())->setTeacher($this->beto)->setAcademicYear($this->year)
            ->setStartDate(new \DateTimeImmutable('2026-10-19'))->setEndDate(new \DateTimeImmutable('2026-10-19'));
        $this->persist($absence);
        $activity = (new Activity())->setAbsence($absence)->setDate(new \DateTimeImmutable('2026-10-19'))->setTimeSlot($this->slot)->setDescription('Ejercicios');
        $absence->addActivity($activity);
        $this->persist($activity);
        $this->loginAs($this->admin, $this->centre);

        $crawler = $this->client->request('GET', '/ausencias/' . $absence->getId()->toRfc4122());

        self::assertResponseIsSuccessful();
        self::assertStringNotContainsString('Cubierta por:', $crawler->text());
    }

    public function testThePageQueryCountDoesNotDependOnTheNumberOfTeachersAndShifts(): void
    {
        // 14 docentes, 28 turnos en tres meses: si el informe consultara por docente o por turno, solo eso ya serían más de 14.
        for ($i = 0; $i < 12; ++$i) {
            $teacher = (new Teacher(new PersonName('Docente' . $i, 'Apellido' . $i)))->setUsername('doc' . $i . uniqid('', false));
            $this->persist($teacher);
            $this->shift('2026-10-' . sprintf('%02d', 5 + ($i % 3) * 7), $i % 2 === 0 ? null : $this->library, $teacher, 25);
            $this->shift('2026-11-' . sprintf('%02d', 2 + ($i % 2) * 7), null, $teacher, 30);
        }
        $this->loginAs($this->admin, $this->centre);

        $queries = $this->countQueries($this->url());

        self::assertLessThanOrEqual(14, $queries, sprintf('Consultas del informe de guardias con 14 docentes: %d (hoy son 10, las mismas que con dos).', $queries));
    }

    public function testTheAbsenceQueryCountDoesNotDependOnTheNumberOfCoveredActivities(): void
    {
        $absence = (new Absence())->setTeacher($this->beto)->setAcademicYear($this->year)
            ->setStartDate(new \DateTimeImmutable('2026-10-19'))->setEndDate(new \DateTimeImmutable('2026-10-19'));
        $this->persist($absence);
        // 8 actividades, cada una con su tramo y dos docentes que la cubrieron: ninguna debe costar una consulta propia.
        for ($i = 0; $i < 8; ++$i) {
            $this->coveredActivity($absence, $i);
        }
        $this->loginAs($this->admin, $this->centre);

        $queries = $this->countQueries('/ausencias/' . $absence->getId()->toRfc4122());

        self::assertLessThanOrEqual(16, $queries, sprintf('Consultas de la ausencia con 8 actividades cubiertas: %d (hoy son 14, las mismas que con una).', $queries));
    }

    private function coveredActivity(Absence $absence, int $i): void
    {
        $slot = (new TimeSlot())->setName('T' . $i)->setDayOfWeek(0)
            ->setStartTime(new \DateTimeImmutable('08:00'))->setEndTime(new \DateTimeImmutable('08:55'))->setAcademicYear($this->year);
        $this->persist($slot);
        $activity = (new Activity())->setAbsence($absence)->setDate(new \DateTimeImmutable('2026-10-19'))->setTimeSlot($slot)->setDescription('Ejercicios ' . $i);
        $absence->addActivity($activity);
        $this->persist($activity);
        $coverage = (new GuardCoverage($slot, new \DateTimeImmutable('2026-10-19'), GuardCoverageKind::ClassRoom))->setActivity($activity);
        $teacherA = (new Teacher(new PersonName('Cubre' . $i, 'Uno')))->setUsername('cu' . $i . uniqid('', false));
        $teacherB = (new Teacher(new PersonName('Cubre' . $i, 'Dos')))->setUsername('cd' . $i . uniqid('', false));
        $this->persist($teacherA, $teacherB, $coverage, new GuardShift($coverage, $teacherA, 30), new GuardShift($coverage, $teacherB, 25));
    }

    private function url(): string
    {
        return '/centro/' . $this->centre->getId()->toRfc4122() . '/informes/guardias';
    }

    /** @var array<string, GuardCoverage> */
    private array $coverages = [];

    /** Un turno en la cobertura del día y puesto (una por puesto y día; las aulas, una por turno). */
    private function shift(string $date, ?GuardPost $post, Teacher $teacher, int $minutes): void
    {
        $key = $post === null ? uniqid('class', true) : $date . $post->getId()->toRfc4122();
        if (!isset($this->coverages[$key])) {
            $coverage = new GuardCoverage($this->slot, new \DateTimeImmutable($date), $post === null ? GuardCoverageKind::ClassRoom : GuardCoverageKind::Post);
            $coverage->setGuardPost($post);
            $this->persist($coverage);
            $this->coverages[$key] = $coverage;
        }
        $this->persist(new GuardShift($this->coverages[$key], $teacher, $minutes));
    }
}
