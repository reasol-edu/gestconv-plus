<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Absence;

/** Un tramo seguido de días de una ausencia en los que nadie sustituye al docente. */
final readonly class UncoveredAbsence
{
    public function __construct(
        public Absence $absence,
        public \DateTimeImmutable $start,
        public \DateTimeImmutable $end,
    ) {}
}
