<?php

declare(strict_types=1);

namespace App\EventSubscriber;

use App\Entity\Teacher;
use App\Repository\EducationalCentreRepository;
use App\Service\TenantContext;
use Scheb\TwoFactorBundle\Security\Authentication\Token\TwoFactorTokenInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

#[AsEventListener(event: KernelEvents::REQUEST, method: 'onKernelRequest', after: KioskModeSubscriber::class)]
final class TenantContextSubscriber
{
    private const EXCLUDED_ROUTES = [
        'app_login',
        'app_logout',
        'app_select_centre',
        'app_select_centre_choose',
        'app_profile',
        'app_profile_settings',
        'app_profile_verify_email',
        'app_force_password_change',
        'app_profile_two_factor',
        'app_profile_two_factor_enable',
        'app_profile_two_factor_codes',
        'app_profile_two_factor_disable',
    ];

    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly EducationalCentreRepository $centres,
        private readonly Security $security,
        private readonly UrlGeneratorInterface $urlGenerator,
    ) {}

    public function onKernelRequest(RequestEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $route = $event->getRequest()->attributes->get('_route');

        if (\in_array($route, self::EXCLUDED_ROUTES, strict: true)) {
            return;
        }

        // Las peticiones de la pantalla de ajustes toman el centro de su página (/centro/{id}/ajustes…) o no usan ninguno (los
        // globales, los personales): como la propia página, no piden centro seleccionado. Son las acciones del componente
        // (guardar, bloquear) y los ficheros de los ajustes de un centro (logotipos y plantillas PDF: subir, quitar, ver), que
        // llevan el centro en la dirección y comprueban el permiso sobre él. Sin esto, quien abre los ajustes de un centro sin
        // haber elegido centro en la sesión es enviado a elegirlo al guardar, y no se guarda nada.
        if (\is_string($route) && (\str_starts_with($route, 'app_settings_')
            || ($route === 'ux_live_component' && $event->getRequest()->attributes->get('_live_component') === 'SettingsComponent'))) {
            return;
        }

        // Admin section and centre-hub routes resolve their centre from the
        // URL, not from the session, so they do not require centre selection
        // y las páginas públicas (enlace de tareas de sanción) no dependen del centro seleccionado
        if (\is_string($route) && (\str_starts_with($route, 'app_admin') || \str_starts_with($route, 'app_centre') || \str_starts_with($route, 'app_public_'))) {
            return;
        }

        $user = $this->security->getUser();
        // Aún en el segundo paso del acceso (verificación en dos pasos): el centro se elige ya dentro.
        if (!$user instanceof Teacher || $this->security->getToken() instanceof TwoFactorTokenInterface) {
            return;
        }

        if ($this->tenantContext->isSelected()) {
            // Guard against stale sessions where the stored UUID no longer resolves
            if ($this->tenantContext->getSelectedCentre() === null) {
                $this->tenantContext->clear();
            } else {
                return;
            }
        }

        $centres = $this->centres->findAccessibleByTeacher($user);

        if (\count($centres) === 1) {
            $this->tenantContext->selectCentre($centres[0]);
            return;
        }

        $event->setResponse(new RedirectResponse(
            $this->urlGenerator->generate('app_select_centre')
        ));
    }
}
