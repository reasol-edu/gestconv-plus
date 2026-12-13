<?php

declare(strict_types=1);

namespace App\Twig;

use App\Entity\Teacher;
use App\Service\AppSettingsInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/**
 * El tema de color de la aplicación para quien la está viendo: «system» (el del dispositivo), «light» o «dark». Es el ajuste
 * «display.theme»: cada docente elige el suyo en sus ajustes y la plataforma fija el valor por defecto (que también ven las pantallas
 * sin sesión, como el acceso). Un valor desconocido, o la base sin migrar, se queda en «system».
 */
final class ThemeExtension extends AbstractExtension
{
    public const string SETTING = 'display.theme';

    public const array THEMES = ['system', 'light', 'dark'];

    public function __construct(
        private readonly AppSettingsInterface $settings,
        private readonly Security $security,
    ) {}

    public function getFunctions(): array
    {
        return [
            new TwigFunction('ui_theme', $this->theme(...)),
        ];
    }

    public function theme(): string
    {
        $user  = $this->security->getUser();
        $value = $user instanceof Teacher
            ? $this->settings->getForTeacher(self::SETTING, $user)
            : $this->settings->getGlobal(self::SETTING);

        return \is_string($value) && \in_array($value, self::THEMES, true) ? $value : 'system';
    }
}
