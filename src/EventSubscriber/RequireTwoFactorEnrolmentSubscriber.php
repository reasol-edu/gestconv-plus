<?php

declare(strict_types=1);

namespace App\EventSubscriber;

use App\Entity\Teacher;
use App\Security\TwoFactor\TwoFactorPolicy;
use Scheb\TwoFactorBundle\Security\Authentication\Token\TwoFactorTokenInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Con la verificación en dos pasos obligatoria para los administradores (TwoFactorPolicy::REQUIRED_ADMINS), a uno que aún no la ha
 * configurado se le lleva a configurarla — cualquier página lleva allí hasta que la active — en vez de dejarle fuera: ha entrado con su
 * contraseña y la configuración no pide nada más. No mientras actúa como otra persona (quien suplanta ya pasó por ella).
 */
#[AsEventListener(event: KernelEvents::REQUEST, method: 'onKernelRequest', after: ForcePasswordChangeSubscriber::class)]
final class RequireTwoFactorEnrolmentSubscriber
{
    private const array ALLOWED_ROUTES = [
        'app_profile_two_factor',
        'app_profile_two_factor_enable',
        'app_login',
        'app_logout',
        'app_force_password_change',
        'app_select_centre',
        'app_select_centre_choose',
        // Lo que la página pide en segundo plano (la campana, las pantallas que se actualizan solas): redirigido, solo llenaría la
        // consola de errores.
        'ux_live_component',
    ];

    public function __construct(
        private readonly Security $security,
        private readonly TwoFactorPolicy $policy,
        private readonly UrlGeneratorInterface $urls,
    ) {}

    public function onKernelRequest(RequestEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }
        $route = $event->getRequest()->attributes->get('_route');
        if (!\is_string($route) || \in_array($route, self::ALLOWED_ROUTES, true) || str_starts_with($route, '_')) {
            return;
        }
        if ($this->security->getToken() instanceof TwoFactorTokenInterface || $this->security->isGranted('IS_IMPERSONATOR')) {
            return;
        }
        $user = $this->security->getUser();
        if (!$user instanceof Teacher || $user->isTotpAuthenticationEnabled() || !$this->policy->isRequiredFor($user)) {
            return;
        }

        $event->setResponse(new RedirectResponse($this->urls->generate('app_profile_two_factor')));
    }
}
