<?php

declare(strict_types=1);

namespace App\Twig;

use App\Security\TwoFactor\TwoFactorPolicy;
use Twig\Attribute\AsTwigFunction;

/** `two_factor_available()`: si se ofrece la verificación en dos pasos (el ajuste «security.two_factor» no está desactivado). */
final class TwoFactorExtension
{
    public function __construct(
        private readonly TwoFactorPolicy $policy,
    ) {}

    #[AsTwigFunction('two_factor_available')]
    public function isAvailable(): bool
    {
        return $this->policy->isAvailable();
    }
}
