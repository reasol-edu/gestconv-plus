<?php

declare(strict_types=1);

namespace App\EventSubscriber;

use App\Entity\Teacher;
use App\Repository\TeacherRepository;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authentication\Token\SwitchUserToken;

/**
 * Cierra la sesión que tuviera abierta una cuenta al desactivarla. El acceso ya la rechaza (TeacherAuthenticator), pero Symfony no
 * vuelve a mirar si está activa mientras dura la sesión: sin esto, quien ya había entrado seguiría dentro hasta que caducara.
 *
 * Con «Acceder como» cuenta la cuenta de quien suplanta, no la suplantada: la administración puede entrar como alguien inactivo
 * para revisar algo. La pantalla de inicio de sesión explica el motivo (`?sesion=desactivada`).
 */
#[AsEventListener(event: KernelEvents::REQUEST, method: 'onKernelRequest', before: IdleSessionSubscriber::class, after: 'security.firewall')]
final class InactiveAccountSubscriber
{
    public function __construct(
        private readonly Security $security,
        private readonly TeacherRepository $teachers,
        private readonly UrlGeneratorInterface $urlGenerator,
    ) {}

    public function onKernelRequest(RequestEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $token = $this->security->getToken();
        if ($token instanceof SwitchUserToken) {
            // El usuario original viaja en el token tal como era al suplantar: su estado de ahora está en la base de datos.
            $original = $token->getOriginalToken()->getUser();
            $account  = $original instanceof Teacher ? $this->teachers->findById($original->getId()->toRfc4122()) : null;
        } else {
            $account = $token?->getUser();
        }

        if (!$account instanceof Teacher || $account->isActive()) {
            return;
        }

        $this->security->logout(false);
        $event->setResponse(new RedirectResponse($this->urlGenerator->generate('app_login', ['sesion' => 'desactivada'])));
    }
}
