<?php

declare(strict_types=1);

namespace App\Tests\Integration\Component;

use App\Entity\AcademicYear;
use App\Entity\Course;
use App\Entity\EducationalCentre;
use App\Entity\Group;
use App\Entity\IncidentReport;
use App\Entity\PersonName;
use App\Entity\Sanction;
use App\Entity\Student;
use App\Entity\Teacher;
use App\Repository\IncidentReportRepository;
use App\Repository\SanctionRepository;
use App\Tests\Integration\ControllerTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\UX\LiveComponent\Test\InteractsWithLiveComponents;

/**
 * El filtro por fechas de los listados de partes (fecha del suceso) y sanciones (fecha de registro): oculto de entrada,
 * y al ocultarlo deja de filtrar, también en la exportación.
 *
 * Hay un elemento de cada tipo el 10 de octubre (Zurita) y otro el 10 de diciembre a última hora (Bernal). Hoy es 15 de diciembre.
 */
class ListDateFilterTest extends ControllerTestCase
{
    use ClockSensitiveTrait;
    use InteractsWithLiveComponents;

    /** @return iterable<string, array{string, string}> */
    public static function lists(): iterable
    {
        yield 'partes'    => ['IncidentReportListComponent', '/partes'];
        yield 'sanciones' => ['SanctionListComponent', '/sanciones'];
    }

    #[DataProvider('lists')]
    public function testTheDatesAreHiddenByDefaultAndShowingThemDoesNotFilter(string $component, string $url): void
    {
        [$admin, $centre] = $this->scenario();
        $this->loginAs($admin, $centre);

        $list = $this->createLiveComponent($component, ['centre' => $centre], $this->client);
        self::assertCount(0, $list->render()->crawler()->filter('input[type="date"]'));
        self::assertSame('false', $list->render()->crawler()->filter('[data-live-action-param="toggleDates"]')->attr('aria-expanded'));

        $crawler = $list->call('toggleDates')->render()->crawler();
        self::assertCount(2, $crawler->filter('input[type="date"]'));
        self::assertCount(6, $crawler->filter('[data-live-action-param="quickRange"]'));
        self::assertCount(2, $crawler->filter('tbody tr'));
    }

    #[DataProvider('lists')]
    public function testHidingTheDatesRemovesTheFilterFromTheListAndTheExport(string $component, string $url): void
    {
        [$admin, $centre] = $this->scenario();
        $this->loginAs($admin, $centre);

        $list = $this->createLiveComponent($component, ['centre' => $centre], $this->client);
        $list->call('toggleDates')->set('dateFrom', '2025-12-01');
        $crawler = $list->render()->crawler();
        self::assertStringContainsString('Bernal', $crawler->filter('tbody')->text());
        self::assertStringNotContainsString('Zurita', $crawler->filter('tbody')->text());
        self::assertStringContainsString('dateFrom=2025-12-01', (string) $crawler->filter('a[data-export-link]')->attr('href'));

        $crawler = $list->call('toggleDates')->render()->crawler();
        self::assertCount(0, $crawler->filter('input[type="date"]'));
        self::assertCount(2, $crawler->filter('tbody tr'));
        self::assertStringNotContainsString('2025-12-01', (string) $crawler->filter('a[data-export-link]')->attr('href'));
    }

    #[DataProvider('lists')]
    public function testClearingTheDatesByHandKeepsThePanelOpen(string $component, string $url): void
    {
        [$admin, $centre] = $this->scenario();
        $this->loginAs($admin, $centre);

        $list = $this->createLiveComponent($component, ['centre' => $centre], $this->client);
        $list->call('toggleDates')->set('dateFrom', '2025-12-01')->set('dateFrom', '');

        self::assertCount(2, $list->render()->crawler()->filter('input[type="date"]'));
        self::assertCount(2, $list->render()->crawler()->filter('tbody tr'));
    }

    #[DataProvider('lists')]
    public function testQuickRangesFillInTheDates(string $component, string $url): void
    {
        [$admin, $centre] = $this->scenario();
        $this->loginAs($admin, $centre);

        $list    = $this->createLiveComponent($component, ['centre' => $centre], $this->client);
        $crawler = $list->call('toggleDates')->call('quickRange', ['range' => 'last_week'])->render()->crawler();
        self::assertSame(['2025-12-08', '2025-12-15'], $crawler->filter('input[type="date"]')->extract(['value']));
        self::assertCount(1, $crawler->filter('tbody tr'));
        self::assertStringContainsString('Bernal', $crawler->filter('tbody')->text());

        $crawler = $list->call('quickRange', ['range' => 'whole_year'])->render()->crawler();
        self::assertSame(['2025-09-15', '2026-06-20'], $crawler->filter('input[type="date"]')->extract(['value']));
        self::assertCount(2, $crawler->filter('tbody tr'));

        // Un plazo inventado no cambia nada.
        $crawler = $list->call('quickRange', ['range' => 'hackeo'])->render()->crawler();
        self::assertSame(['2025-09-15', '2026-06-20'], $crawler->filter('input[type="date"]')->extract(['value']));
    }

    #[DataProvider('lists')]
    public function testAUrlWithDatesOpensThePanelAndFilters(string $component, string $url): void
    {
        [$admin, $centre] = $this->scenario();
        $this->loginAs($admin, $centre);

        $crawler = $this->client->request('GET', $url . '?dateFrom=2025-12-01');
        self::assertResponseIsSuccessful();
        self::assertSame(['2025-12-01', ''], $crawler->filter('input[type="date"]')->extract(['value']));
        self::assertStringContainsString('Bernal', $crawler->filter('tbody')->text());
        self::assertStringNotContainsString('Zurita', $crawler->filter('tbody')->text());

        $crawler = $this->client->request('GET', $url . '?dateFrom=nunca&dateTo=tomorrow');
        self::assertResponseIsSuccessful();
        self::assertCount(0, $crawler->filter('input[type="date"]'), 'Unas fechas que no son válidas se descartan.');
        self::assertCount(2, $crawler->filter('tbody tr'));
    }

    public function testBothQueriesIncludeTheWholeLastDayAndSortAReversedRange(): void
    {
        [$admin, $centre, $year] = $this->scenario();

        foreach ([IncidentReportRepository::class, SanctionRepository::class] as $class) {
            /** @var IncidentReportRepository|SanctionRepository $repository */
            $repository = static::getContainer()->get($class);
            $count      = static fn (string $from, string $to): int => count(
                $repository->createFilteredQuery($centre, $admin, $year, ['dateFrom' => $from, 'dateTo' => $to])->getResult(),
            );

            self::assertSame(1, $count('2025-12-10', '2025-12-10'), $class . ': el día «hasta» entra entero.');
            self::assertSame(1, $count('', '2025-12-09'), $class);
            self::assertSame(1, $count('2025-12-31', '2025-12-01'), $class . ': un rango al revés se ordena.');
            self::assertSame(0, $count('2025-11-01', '2025-11-30'), $class);
        }
    }

    #[DataProvider('lists')]
    public function testTheExportHonoursTheDates(string $component, string $url): void
    {
        [$admin, $centre] = $this->scenario();
        $this->loginAs($admin, $centre);

        $this->client->request('GET', '/exportar' . $url . '?dateFrom=2025-12-01&dateTo=2025-12-10');
        self::assertResponseIsSuccessful();

        $path = (string) tempnam(sys_get_temp_dir(), 'gc_xlsx_');
        file_put_contents($path, $this->client->getInternalResponse()->getContent());
        $zip = new \ZipArchive();
        self::assertTrue($zip->open($path));
        $sheet = (string) $zip->getFromName('xl/worksheets/sheet1.xml');
        $zip->close();
        unlink($path);

        self::assertStringContainsString('Bernal', $sheet);
        self::assertStringNotContainsString('Zurita', $sheet);
    }

    /** @return array{Teacher, EducationalCentre, AcademicYear} */
    private function scenario(): array
    {
        $admin  = (new Teacher(new PersonName('Admin', 'Fechas')))->setUsername('admin.fechas')->setAdmin(true);
        $centre = (new EducationalCentre())->setCode('41000999')->setName('IES Fechas')->setCity('Sevilla');
        $year   = (new AcademicYear())->setName('2025-2026')->setEducationalCentre($centre)
            ->setDates(new \DateTimeImmutable('2025-09-15'), new \DateTimeImmutable('2026-06-20'));
        $course = (new Course())->setName('ESO')->setAcademicYear($year);
        $group  = (new Group())->setName('1ºA')->setCourse($course);
        $centre->setActiveAcademicYear($year);
        $this->persist($admin, $centre, $year, $course, $group);

        foreach ([['Zurita', '2025-10-10 10:00:00'], ['Bernal', '2025-12-10 23:59:59']] as $i => [$lastName, $moment]) {
            static::mockTime($moment);
            $student = (new Student(new PersonName('Nombre', $lastName)))->setStudentId('NIE-FECHA-' . $i);
            $this->persist(
                $student,
                (new IncidentReport())->setAcademicYear($year)->setNumber($i + 1)->setStudent($student)->setGroup($group)->setRegisteredBy($admin)
                    ->setOccurredAt(new \DateTimeImmutable($moment))->setDescription('x')->setExpelledFromClass(false),
                (new Sanction())->setAcademicYear($year)->setStudent($student)->setGroup($group)->setRegisteredBy($admin)
                    ->setDetails('d')->setNoMeasureApplied(true),
            );
        }
        static::mockTime('2025-12-15 12:00:00');

        return [$admin, $centre, $year];
    }
}
