<?php

declare(strict_types=1);

namespace App\Security\TwoFactor;

use Scheb\TwoFactorBundle\Security\TwoFactor\Event\TwoFactorAuthenticationEvent;
use Scheb\TwoFactorBundle\Security\TwoFactor\Event\TwoFactorAuthenticationEvents;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAuthenticationException;

/**
 * Un código de seis cifras es un millón de posibilidades: el paso de la contraseña lo limita el cortafuegos (login_throttling), el del
 * código este — cinco intentos por usuario cada quince minutos y, después, «Demasiados intentos» sin mirar siquiera el código. Un
 * código correcto pone la cuenta a cero.
 */
final class TwoFactorAttemptLimiter
{
    public function __construct(
        #[Target('two_factor.limiter')]
        private readonly RateLimiterFactoryInterface $limiter,
    ) {}

    #[AsEventListener(event: TwoFactorAuthenticationEvents::ATTEMPT)]
    public function onAttempt(TwoFactorAuthenticationEvent $event): void
    {
        if (!$this->limiter->create($event->getToken()->getUserIdentifier())->consume()->isAccepted()) {
            throw new CustomUserMessageAuthenticationException('auth.two_factor_too_many');
        }
    }

    #[AsEventListener(event: TwoFactorAuthenticationEvents::SUCCESS)]
    public function onSuccess(TwoFactorAuthenticationEvent $event): void
    {
        $this->limiter->create($event->getToken()->getUserIdentifier())->reset();
    }
}
