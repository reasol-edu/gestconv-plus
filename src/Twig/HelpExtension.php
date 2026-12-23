<?php

declare(strict_types=1);

namespace App\Twig;

use App\Service\HelpLinks;
use Twig\Attribute\AsTwigFunction;

/** `help_url(route)`: dirección del apartado del manual que explica la pantalla actual, o null. */
final class HelpExtension
{
    public function __construct(
        private readonly HelpLinks $help,
    ) {}

    #[AsTwigFunction('help_url')]
    public function urlForRoute(?string $route): ?string
    {
        return $this->help->urlForRoute($route);
    }
}
