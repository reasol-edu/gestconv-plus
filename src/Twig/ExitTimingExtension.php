<?php

declare(strict_types=1);

namespace App\Twig;

use App\Entity\StudentExit;
use App\Service\ExitTiming;
use Twig\Attribute\AsTwigFunction;

/**
 * Funciones de Twig para pintar el tiempo fuera de las salidas autorizadas (el cálculo está en ExitTiming).
 */
final class ExitTimingExtension
{
    public function __construct(
        private readonly ExitTiming $timing,
    ) {}

    #[AsTwigFunction('exit_seconds')]
    public function seconds(StudentExit $exit): int
    {
        return $this->timing->seconds($exit);
    }

    #[AsTwigFunction('exit_level')]
    public function level(int $seconds): int
    {
        return $this->timing->level($seconds);
    }

    #[AsTwigFunction('exit_ago')]
    public function ago(int $seconds): string
    {
        return $this->timing->ago($seconds);
    }

    #[AsTwigFunction('exit_duration')]
    public function duration(int $seconds): string
    {
        return $this->timing->duration($seconds);
    }

    #[AsTwigFunction('exit_labels')]
    public function labels(): string
    {
        return (string) json_encode($this->timing->labels(), JSON_UNESCAPED_UNICODE);
    }

    #[AsTwigFunction('exit_thresholds')]
    public function thresholds(): string
    {
        return (string) json_encode(ExitTiming::LEVEL_MINUTES);
    }

    #[AsTwigFunction('exit_is_today')]
    public function isToday(\DateTimeImmutable $at): bool
    {
        return $this->timing->isToday($at);
    }
}
