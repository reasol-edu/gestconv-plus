<?php

declare(strict_types=1);

namespace App\Service;

/**
 * Las fechas que escribe quien usa la aplicación en los filtros y rangos: solo los formatos de los campos del navegador
 * (`date` → «2026-12-10», `datetime-local` → «2026-12-10T09:30», con segundos opcionales), en la zona horaria de la aplicación.
 * Cualquier otro texto («tomorrow», «+1 week»…) se descarta en lugar de interpretarse.
 *
 * Para el «hasta» de un filtro sobre fecha y hora, {@see exclusiveEnd()} da el primer instante que ya queda fuera, para comparar
 * con `<`: así «hasta el 10» incluye todo el día 10 y «hasta las 10:30» todo ese minuto (con `<=` se perdían sus segundos).
 */
final class DateInput
{
    /** Formato => unidad que abarca un valor escrito así (para el final exclusivo). */
    private const FORMATS = [
        '!Y-m-d'       => '+1 day',
        '!Y-m-d\TH:i'  => '+1 minute',
        '!Y-m-d\TH:i:s' => '+1 second',
        '!Y-m-d H:i'   => '+1 minute',
        '!Y-m-d H:i:s' => '+1 second',
    ];

    /** El instante que indica el texto (el comienzo del día o del minuto escrito), o null si no es una fecha válida. */
    public static function parse(?string $raw): ?\DateTimeImmutable
    {
        return self::read($raw)[0] ?? null;
    }

    /** El primer instante posterior a lo escrito (el día siguiente, el minuto siguiente…), o null si no es una fecha válida. */
    public static function exclusiveEnd(?string $raw): ?\DateTimeImmutable
    {
        $read = self::read($raw);

        return $read === null ? null : $read[0]->modify($read[1]);
    }

    /** @return array{0: \DateTimeImmutable, 1: string}|null */
    private static function read(?string $raw): ?array
    {
        $raw = trim((string) $raw);
        if ($raw === '') {
            return null;
        }

        foreach (self::FORMATS as $format => $span) {
            $date = \DateTimeImmutable::createFromFormat($format, $raw);
            // createFromFormat acepta desbordes («2026-02-31» → 3 de marzo): solo vale si al volver a escribirla sale lo mismo.
            if ($date !== false && $date->format(substr($format, 1)) === $raw) {
                return [$date, $span];
            }
        }

        return null;
    }
}
