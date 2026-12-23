<?php

declare(strict_types=1);

namespace App\Twig;

use App\Service\MaintenanceMode;
use Twig\Attribute\AsTwigFunction;

/** `maintenance_active()`: permite que el layout y la pantalla de acceso avisen de que la aplicación está en mantenimiento. */
final class MaintenanceExtension
{
    public function __construct(
        private readonly MaintenanceMode $maintenance,
    ) {}

    #[AsTwigFunction('maintenance_active')]
    public function isActive(): bool
    {
        return $this->maintenance->isActive();
    }
}
