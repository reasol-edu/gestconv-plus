<?php

declare(strict_types=1);

namespace App\EventSubscriber;

use App\Entity\Teacher;
use Scheb\TwoFactorBundle\Security\Authentication\Token\TwoFactorTokenInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Prioridad más baja que TenantContextSubscriber (4) y KioskModeSubscriber (5)
 * para que se ejecute la última entre los listeners de kernel.request: como
 * Symfony no detiene la propagación al llamar setResponse(), la redirección
 * de cambio de contraseña obligatorio debe prevalecer sobre cualquier otra.
 */
#[AsEventListener(event: KernelEvents::REQUEST, method: 'onKernelRequest', priority: 1)]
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
