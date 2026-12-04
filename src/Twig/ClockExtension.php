<?php

declare(strict_types=1);

namespace App\Twig;

use Symfony\Component\Clock\ClockInterface;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/**
 * `app_now()`: el «ahora» de la aplicación en las plantillas. `date()` y `'now'|date` de Twig leen el reloj del sistema, no el
 * de la aplicación (ClockInterface), y entonces lo que se calcule con ellos («Hace 3 días», la hora propuesta en un
 * formulario) no cuadra con el resto de la página cuando el reloj de la aplicación es otro: en los tests, en las capturas del
 * manual o con un reloj simulado.
 */
final class ClockExtension extends AbstractExtension
{
    public function __construct(
        private readonly ClockInterface $clock,
    ) {}

    public function getFunctions(): array
    {
        return [
            new TwigFunction('app_now', $this->now(...)),
        ];
    }

    public function now(): \DateTimeImmutable
    {
        return $this->clock->now();
    }
}
