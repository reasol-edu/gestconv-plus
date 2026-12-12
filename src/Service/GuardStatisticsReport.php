<?php

declare(strict_types=1);

namespace App\Service;

/**
 * El informe de guardias realizadas de un centro en un rango de fechas: los minutos de cada docente por tipo de puesto (las aulas a
 * cubrir y cada puesto rotatorio) y por mes.
 */
final readonly class GuardStatisticsReport
{
    /** Clave de las aulas a cubrir en las columnas por tipo de puesto (las de los puestos rotatorios son su id). */
    public const string CLASS_KEY = 'class';

    /**
     * @param list<array{key: string, name: ?string}> $kinds    columnas por tipo de puesto: las aulas (`name` null) y cada puesto con minutos
     * @param list<string>                            $months   meses con minutos, «Y-m», del más antiguo al más reciente
     * @param list<GuardTeacherStats>                 $teachers por orden alfabético
     * @param array<string, int>                      $byKind   minutos totales por tipo de puesto
     * @param array<string, int>                      $byMonth  minutos totales por mes
     */
    public function __construct(
        public array $kinds,
        public array $months,
        public array $teachers,
        public int $totalMinutes,
        public array $byKind,
        public array $byMonth,
    ) {}

    public function isEmpty(): bool
    {
        return $this->totalMinutes === 0;
    }
}
