<?php

declare(strict_types=1);

namespace App\Service;

/**
 * Cómo lee el generador de calendarios cada valor, del formulario (texto) o de un fichero importado (JSON sin validar): colores
 * «#rrggbb», fechas «AAAA-MM-DD» y horas «4,5»/«4.5». Lo comparten los formularios de fechas, periodos y secuencias.
 *
 * Los `import…()` distinguen «no viene» (null) de «viene mal» (false), porque en un fichero importado lo segundo invalida todo.
 */
final class PrintableCalendarInput
{
    private const string COLOR_PATTERN = '/^#[0-9a-fA-F]{6}$/';

    /** Las horas de cada día lectivo (ISO 1..5) en los campos del formulario y del fichero. */
    public const array WEEKDAY_KEYS = [1 => 'mondayHours', 2 => 'tuesdayHours', 3 => 'wednesdayHours', 4 => 'thursdayHours', 5 => 'fridayHours'];

    public static function validColor(string $value): bool
    {
        return preg_match(self::COLOR_PATTERN, $value) === 1;
    }

    public static function parseDate(string $value): ?\DateTimeImmutable
    {
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        return $date === false ? null : $date;
    }

    /** "4,5" or "4.5" → 4.5; anything else → null. */
    public static function parseNumber(string $text): ?float
    {
        $text = str_replace([' ', ','], ['', '.'], trim($text));

        return $text !== '' && is_numeric($text) ? (float) $text : null;
    }

    /** @param array<int, ?float> $weekdayHours */
    public static function hasPositiveHours(array $weekdayHours): bool
    {
        foreach ($weekdayHours as $hours) {
            if ($hours !== null && $hours > 0.0) {
                return true;
            }
        }

        return false;
    }

    /** Un número para un campo del formulario («4,5»), o vacío. */
    public static function number(?float $value): string
    {
        return $value === null ? '' : NumberLabel::format($value);
    }

    public static function importDate(mixed $value): \DateTimeImmutable|false|null
    {
        if ($value === null) {
            return null;
        }

        return \is_string($value) ? (self::parseDate($value) ?? false) : false;
    }

    public static function importColor(mixed $value): string|false|null
    {
        if ($value === null) {
            return null;
        }

        return \is_string($value) && self::validColor($value) ? $value : false;
    }

    public static function importNumber(mixed $value): float|false|null
    {
        if ($value === null) {
            return null;
        }

        return \is_int($value) || \is_float($value) ? (float) $value : false;
    }
}
