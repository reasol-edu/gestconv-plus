<?php

declare(strict_types=1);

namespace App\Security\TwoFactor;

use App\Entity\Teacher;
use App\Repository\EducationalCentreRepository;
use App\Service\AppSettingsInterface;

/**
 * La verificación en dos pasos es OPCIONAL y está desactivada por defecto — el ajuste global «security.two_factor»:
 *
 * - `off`: no se pide código a nadie, tenga lo que tenga configurado (se conserva, y vuelve a funcionar al reactivarlo);
 * - `optional`: quien quiera la activa en «Mi perfil»;
 * - `required_admins`: como la opcional, y además los administradores de la plataforma y de los centros deben activarla — la próxima
 *   vez que entren se les lleva a configurarla antes que nada (RequireTwoFactorEnrolmentSubscriber), nunca se les deja fuera.
 *
 * El código se pide después de la contraseña, la compruebe la aplicación o Séneca.
 */
final class TwoFactorPolicy
{
    public const string SETTING = 'security.two_factor';

    public const string OFF             = 'off';
    public const string OPTIONAL        = 'optional';
    public const string REQUIRED_ADMINS = 'required_admins';

    public function __construct(
        private readonly AppSettingsInterface $settings,
        private readonly EducationalCentreRepository $centres,
    ) {}

    public function mode(): string
    {
        $mode = $this->settings->getGlobal(self::SETTING);

        return \in_array($mode, [self::OPTIONAL, self::REQUIRED_ADMINS], true) ? $mode : self::OFF;
    }

    public function isAvailable(): bool
    {
        return $this->mode() !== self::OFF;
    }

    /** Si este usuario debe tenerla activada: el ajuste la exige a los administradores y lo es. */
    public function isRequiredFor(Teacher $teacher): bool
    {
        return $this->mode() === self::REQUIRED_ADMINS && ($teacher->isAdmin() || $this->centres->isAdminOfAnyCentre($teacher));
    }
}
