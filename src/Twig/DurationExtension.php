<?php

declare(strict_types=1);

namespace App\Twig;

use App\Service\DurationFormatter;
use Twig\Attribute\AsTwigFilter;

/** Filtro `report_duration`: una duración en segundos en texto legible, para los informes. */
final class DurationExtension
{
    public function __construct(
        private readonly DurationFormatter $formatter,
    ) {}

    #[AsTwigFilter('report_duration')]
    public function format(?int $seconds): string
    {
        return $this->formatter->format($seconds);
    }
}
