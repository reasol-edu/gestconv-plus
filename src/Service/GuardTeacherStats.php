<?php

declare(strict_types=1);

namespace App\Service;

/** Los minutos de guardia de un docente en el rango de un informe. */
final readonly class GuardTeacherStats
{
    /**
     * @param array<string, int>                $byKind      minutos por tipo de puesto (clave de {@see GuardStatisticsReport::$kinds})
     * @param array<string, int>                $byMonth     minutos por mes («Y-m»)
     * @param array<string, array<string, int>> $byMonthKind minutos por mes y tipo de puesto
     */
    public function __construct(
        public string $teacherId,
        /** «Apellidos, Nombre», como se ordena. */
        public string $name,
        public int $totalMinutes,
        public array $byKind,
        public array $byMonth,
        public array $byMonthKind,
    ) {}
}
