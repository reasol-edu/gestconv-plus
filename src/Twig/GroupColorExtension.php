<?php

declare(strict_types=1);

namespace App\Twig;

use App\Entity\Group;
use App\Service\GroupColorPalette;
use Twig\Attribute\AsTwigFunction;

final class GroupColorExtension
{
    public function __construct(
        private readonly GroupColorPalette $palette,
    ) {}

    /**
     * Colores del grupo (el personalizado o el calculado) para pintar lo que se relaciona con él.
     *
     * @return array{hex: string, bg: string, text: string, border: string, style: string}
     */
    #[AsTwigFunction('group_color')]
    public function forGroup(Group $group): array
    {
        return $this->palette->forGroup($group);
    }

    #[AsTwigFunction('group_default_color')]
    public function defaultHex(Group $group): string
    {
        return $this->palette->defaultHex($group->getId()->toRfc4122());
    }

    /**
     * Los mismos fondo/borde/texto derivados de un color base cualquiera (p. ej. el de un tipo de actividad).
     *
     * @return array{hex: string, bg: string, text: string, border: string, style: string}
     */
    #[AsTwigFunction('hex_color')]
    public function fromHex(string $hex): array
    {
        return $this->palette->fromHex($hex);
    }
}
