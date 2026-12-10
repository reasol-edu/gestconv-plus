<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service;

use App\Entity\PrintableCalendarPeriodMode;
use App\Service\PrintableCalendarPeriodForm;
use PHPUnit\Framework\TestCase;
use Symfony\Contracts\Translation\TranslatorInterface;

/** Los periodos de un fichero importado: validados desde cero y con solo los campos que cuenta cada modo. */
class PrintableCalendarPeriodFormTest extends TestCase
{
    private PrintableCalendarPeriodForm $form;

    protected function setUp(): void
    {
        $this->form = new PrintableCalendarPeriodForm($this->createStub(TranslatorInterface::class));
    }

    public function testAPeriodWithHoursKeepsOnlyTheFieldsOfItsMode(): void
    {
        $periods = $this->form->parseImport([[
            'description' => 'Prácticas', 'color' => '#c7d2fe', 'mode' => 'start_with_hours',
            'startDate' => '2026-09-15', 'endDate' => '2026-12-01', 'totalHours' => 40, 'mondayHours' => 5, 'tuesdayHours' => 2.5,
        ]], true);

        self::assertNotNull($periods);
        self::assertSame(PrintableCalendarPeriodMode::StartWithHours, $periods[0]['mode']);
        self::assertNull($periods[0]['endDate'], 'Con «desde una fecha y unas horas» la fecha final no cuenta.');
        self::assertSame(40.0, $periods[0]['totalHours']);
        self::assertSame([1 => 5.0, 2 => 2.5, 3 => null, 4 => null, 5 => null], $periods[0]['weekdayHours']);
    }

    public function testTheOldCalendarLevelShowHoursIsTheDefaultOfEachPeriod(): void
    {
        $range = ['description' => 'Evaluación', 'color' => '#c7d2fe', 'mode' => 'date_range', 'startDate' => '2026-12-01', 'endDate' => '2026-12-05'];

        self::assertFalse($this->form->parseImport([$range], false)[0]['showHours'] ?? null);
        self::assertTrue($this->form->parseImport([$range + ['showHours' => true]], false)[0]['showHours'] ?? null);
    }

    /** @return iterable<string, array{array<string, mixed>}> */
    public static function invalid(): iterable
    {
        $ok = ['description' => 'X', 'color' => '#c7d2fe', 'mode' => 'date_range', 'startDate' => '2026-12-01', 'endDate' => '2026-12-05'];
        yield 'modo desconocido' => [['mode' => 'otro'] + $ok];
        yield 'color no válido' => [['color' => 'rojo'] + $ok];
        yield 'fin antes del inicio' => [['endDate' => '2026-11-01'] + $ok];
        yield 'horas sin ningún día' => [['mode' => 'end_with_hours', 'totalHours' => 10] + $ok];
        yield 'horas como texto' => [['mode' => 'end_with_hours', 'totalHours' => '10', 'mondayHours' => 2] + $ok];
        yield 'marca que no es booleana' => [['showHours' => 'sí'] + $ok];
    }

    /** @param array<string, mixed> $period */
    #[\PHPUnit\Framework\Attributes\DataProvider('invalid')]
    public function testAnInvalidPeriodRejectsTheWholeImport(array $period): void
    {
        self::assertNull($this->form->parseImport([$period], true));
    }
}
