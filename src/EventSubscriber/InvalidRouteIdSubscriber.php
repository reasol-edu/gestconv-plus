<?php

declare(strict_types=1);

namespace App\EventSubscriber;

use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Uid\Uuid;

/**
 * Los identificadores de las direcciones (`{id}`, `{centreId}`, `{studentId}`…) son siempre UUID. Uno mal escrito llegaría
 * a la consulta como parámetro de tipo uuid y Doctrine no podría convertirlo (ValueNotConvertible): un error 500 donde
 * corresponde un 404. Aquí se corta antes, para todas las rutas a la vez, sin tener que repetir `Requirement::UUID` en
 * cada una (las que ya lo llevan ni siquiera llegan: el router no las encuentra).
 *
 * Se ejecuta después del cortafuegos (prioridad 8), para que quien no ha iniciado sesión vaya al login como en cualquier
 * otra dirección, y antes de los listeners que ya buscan el centro de la dirección (TenantContextSubscriber, prioridad 4).
 */
final class InvalidRouteIdSubscriber implements EventSubscriberInterface
{
    public static function getSubscribedEvents(): array
    {
        return [KernelEvents::REQUEST => ['onRequest', 7]];
    }

    public function onRequest(RequestEvent $event): void
    {
        $params = $event->getRequest()->attributes->get('_route_params');
        if (!is_array($params)) {
            return;
        }

        foreach ($params as $name => $value) {
            if (self::isIdParameter((string) $name) && is_string($value) && !self::isConvertible($value)) {
                throw new NotFoundHttpException();
            }
        }
    }

    /** Lo mismo que hará el tipo uuid de Doctrine con el valor (Uuid::fromString), ni más estricto ni más permisivo. */
    private static function isConvertible(string $value): bool
    {
        try {
            Uuid::fromString($value);

            return true;
        } catch (\InvalidArgumentException) {
            return false;
        }
    }

    /**
     * `id` o un nombre terminado en `Id` (`centreId`, `attachmentId`…): los marcadores de las rutas que llevan un UUID. Un
     * parámetro que no es un UUID se llama de otra forma (p. ej. `{messageNumber}` en los mensajes fallidos de la cola).
     */
    public static function isIdParameter(string $name): bool
    {
        return $name === 'id' || str_ends_with($name, 'Id');
    }
}
