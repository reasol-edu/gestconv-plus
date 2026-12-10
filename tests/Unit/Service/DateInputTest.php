<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service;

use App\Service\DateInput;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Las fechas de los filtros: solo los formatos de los campos del navegador, y un «hasta» que abarca lo escrito. */
class DateInputTest extends TestCase
{
    public function testADateIsTheStartOfThatDay(): void
    {
        self::assertSame('2026-12-10 00:00:00', DateInput::parse('2026-12-10')?->format('Y-m-d H:i:s'));
    }

    public function testADateTimeFromTheBrowserIsThatMinute(): void
    {
        self::assertSame('2026-12-10 10:30:00', DateInput::parse('2026-12-10T10:30')?->format('Y-m-d H:i:s'));
    }

    public function testTheExclusiveEndCoversTheWholeDayOrMinuteWritten(): void
    {
        self::assertSame('2026-12-11 00:00:00', DateInput::exclusiveEnd('2026-12-10')?->format('Y-m-d H:i:s'));
        self::assertSame('2026-12-10 10:31:00', DateInput::exclusiveEnd('2026-12-10T10:30')?->format('Y-m-d H:i:s'));
    }

    /** @return iterable<string, array{string|null}> */
    public static function invalid(): iterable
    {
        yield 'vacío' => [''];
        yield 'null' => [null];
        yield 'texto' => ['no es una fecha'];
        yield 'relativa' => ['tomorrow'];
        yield 'desplazamiento' => ['+1 week'];
        yield 'día que no existe' => ['2026-02-31'];
        yield 'formato español' => ['10/12/2026'];
    }

    #[DataProvider('invalid')]
    public function testAnythingElseIsDiscarded(?string $raw): void
    {
        self::assertNull(DateInput::parse($raw));
        self::assertNull(DateInput::exclusiveEnd($raw));
    }
}
