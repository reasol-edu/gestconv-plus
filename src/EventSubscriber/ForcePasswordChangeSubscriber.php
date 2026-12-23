<?php

declare(strict_types=1);

namespace App\EventSubscriber;

use App\Entity\Teacher;
use Scheb\TwoFactorBundle\Security\Authentication\Token\TwoFactorTokenInterface;
use Scheb\TwoFactorBundle\Security\TwoFactor\Event\TwoFactorExpirationListener;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Lleva a cambiar la contraseña a quien está obligado a ello. El primer listener que responde detiene a los demás: solo llega
 * aquí la petición a la que no han respondido antes el modo tablón, la elección de centro ni las secciones desactivadas. Los
 * listeners de la verificación en dos pasos van después.
 */
#[AsEventListener(event: KernelEvents::REQUEST, method: 'onKernelRequest', before: TwoFactorExpirationListener::class, after: FeatureToggleSubscriber::class)]
final class ForcePasswordChangeSubscriber
{
    private const ALLOWED_ROUTES = [
        'app_force_password_change',
        'app_login',
        'app_logout',
    ];

    public function __construct(
        private readonly Security $security,
        private readonly UrlGeneratorInterface $urlGenerator,
    ) {}

    public function onKernelRequest(RequestEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $route = $event->getRequest()->attributes->get('_route');

        if (\in_array($route, self::ALLOWED_ROUTES, strict: true)) {
            return;
        }

        $user = $this->security->getUser();
        // Aún en el segundo paso del acceso (verificación en dos pasos): primero el código, después el cambio de contraseña.
        if (!$user instanceof Teacher || $this->security->getToken() instanceof TwoFactorTokenInterface) {
            return;
        }

        if ($user->isExternal() || !$user->isForcePasswordChange()) {
            return;
        }

        $event->setResponse(new RedirectResponse(
            $this->urlGenerator->generate('app_force_password_change')
        ));
    }
}
