<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Teacher;

/**
 * Un docente que puede cubrir un puesto en un tramo, con lo que el reparto necesita saber de él. Los candidatos se ofrecen
 * ordenados: el primero con tiempo libre es el recomendado.
 */
final readonly class GuardCandidate
{
    public function __construct(
        public Teacher $teacher,
        /** Minutos acumulados en este tramo semanal (todo el curso) en el mismo tipo de puesto: con lo que se ordena. */
        public int $accumulatedMinutes,
        /** Último día en que tuvo asignación en este tramo y tipo de puesto (null: nunca): desempata. */
        public ?\DateTimeImmutable $lastAssigned,
        /** Minutos que suma en todo el curso, en cualquier tramo y puesto (dato informativo). */
        public int $courseMinutes,
        /** Minutos que ya tiene asignados ese día en este tramo, entre todos los puestos. */
        public int $usedMinutes,
        /** Minutos que le quedan libres ese día en el tramo. */
        public int $freeMinutes,
        /** Si no figura de guardia en el tramo y está ahí como refuerzo ese día. */
        public bool $reinforcement,
        public bool $recommended = false,
        /** Qué parte de lo acumulado en el tramo es una compensación de la dirección, y no guardias hechas. */
        public int $compensationMinutes = 0,
    ) {}

    public function isAvailable(): bool
    {
        return $this->freeMinutes > 0;
    }
}
