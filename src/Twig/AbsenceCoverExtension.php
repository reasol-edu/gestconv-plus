<?php

declare(strict_types=1);

namespace App\Twig;

use App\Entity\Absence;
use App\Service\AbsenceCover;
use Twig\Attribute\AsTwigFunction;

/** Función `absence_covered`: si una ausencia está cubierta entera por un sustituto/a. */
final class AbsenceCoverExtension
{
    public function __construct(
        private readonly AbsenceCover $cover,
    ) {}

    #[AsTwigFunction('absence_covered')]
    public function isCovered(Absence $absence): bool
    {
        return $this->cover->isCovered($absence);
    }
}
