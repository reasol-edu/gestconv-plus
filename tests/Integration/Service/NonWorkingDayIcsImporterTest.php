<?php

declare(strict_types=1);

namespace App\Tests\Integration\Service;

use App\Entity\AcademicYear;
use App\Entity\EducationalCentre;
use App\Entity\NonWorkingDay;
use App\Service\NonWorkingDayIcsImporter;
use App\Tests\Integration\RepositoryTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/** Los días que se guardan de cada evento de un calendario iCal, en la zona horaria de producción. */
final class NonWorkingDayIcsImporterTest extends RepositoryTestCase
{
    private string $previousTimezone;

    protected function setUp(): void
    {
        parent::setUp();
        $this->previousTimezone = date_default_timezone_get();
        date_default_timezone_set('Europe/Madrid');
    }

    protected function tearDown(): void
    {
        date_default_timezone_set($this->previousTimezone);
        parent::tearDown();
    }

    /** @return iterable<string, array{list<string>, list<string>}> */
    public static function events(): iterable
    {
        yield 'un día, sin final' => [['DTSTART;VALUE=DATE:20261012'], ['2026-10-12']];
        yield 'un día, con final' => [['DTSTART;VALUE=DATE:20261012', 'DTEND;VALUE=DATE:20261013'], ['2026-10-12']];
        yield 'un sábado suelto se guarda' => [['DTSTART;VALUE=DATE:20260228', 'DTEND;VALUE=DATE:20260301'], ['2026-02-28']];
        yield 'varios días, sin fines de semana' => [
            ['DTSTART;VALUE=DATE:20261223', 'DTEND;VALUE=DATE:20261230'],
            ['2026-12-23', '2026-12-24', '2026-12-25', '2026-12-28', '2026-12-29'],
        ];
        yield 'con horas locales, hasta medianoche' => [['DTSTART:20261012T000000', 'DTEND:20261014T000000'], ['2026-10-12', '2026-10-13']];
        yield 'con horas en UTC' => [['DTSTART:20261011T220000Z', 'DTEND:20261012T220000Z'], ['2026-10-12']];
    }

    /**
     * @param list<string> $lines
     * @param list<string> $expected
     */
    #[DataProvider('events')]
    public function testEveryDayOfTheEventIsImported(array $lines, array $expected): void
    {
        $centre = (new EducationalCentre())->setCode('41000999')->setName('IES')->setCity('Sevilla');
        $year   = (new AcademicYear())->setName('2026-2027')->setEducationalCentre($centre);
        $this->persist($centre, $year);
        $file = (string) tempnam(sys_get_temp_dir(), 'gestconv_test_');
        file_put_contents($file, implode("\r\n", [
            'BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//Test//ES', 'BEGIN:VEVENT', 'UID:1@test', ...$lines, 'SUMMARY:Fiesta', 'END:VEVENT', 'END:VCALENDAR',
        ]));

        /** @var NonWorkingDayIcsImporter $importer */
        $importer = self::getContainer()->get(NonWorkingDayIcsImporter::class);
        $first    = $importer->import($file, $year);
        $second   = $importer->import($file, $year);
        unlink($file);

        self::assertSame(['new' => count($expected), 'existing' => 0], $first);
        self::assertSame(['new' => 0, 'existing' => count($expected)], $second, 'volver a importarlo no duplica');
        $this->em->clear();
        $days = array_map(static fn (NonWorkingDay $d): string => $d->getDate()->format('Y-m-d'), $this->em->getRepository(NonWorkingDay::class)->findAll());
        sort($days);
        self::assertSame($expected, $days);
    }
}
