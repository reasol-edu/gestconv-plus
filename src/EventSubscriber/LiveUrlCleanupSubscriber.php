<?php

declare(strict_types=1);

namespace App\EventSubscriber;

use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Los filtros de los listados viajan en la URL (LiveProp `url: true`), pero Live Components escribe todos, también los vacíos:
 * `/partes?search=Gil&groupId=&dateFrom=&dateTo=…`. Después de que calcule la dirección nueva (cabecera `X-Live-Url`), aquí se
 * quitan los parámetros vacíos, que equivalen a no filtrar: queda `/partes?search=Gil`. Un `0` no se quita, porque algunos
 * filtros lo usan como valor («solo las no graves»).
 */
final class LiveUrlCleanupSubscriber implements EventSubscriberInterface
{
    private const string HEADER = 'X-Live-Url';

    public static function getSubscribedEvents(): array
    {
        // Después del LiveUrlSubscriber de Live Components (prioridad 0), que es quien escribe la cabecera.
        return [KernelEvents::RESPONSE => ['onKernelResponse', -16]];
    }

    public function onKernelResponse(ResponseEvent $event): void
    {
        $url = $event->getResponse()->headers->get(self::HEADER);
        if (!$event->isMainRequest() || $url === null || !str_contains($url, '?')) {
            return;
        }

        $event->getResponse()->headers->set(self::HEADER, self::withoutEmptyParameters($url));
    }

    public static function withoutEmptyParameters(string $url): string
    {
        [$path, $query] = explode('?', $url, 2);
        parse_str($query, $params);
        $params = array_filter($params, static fn (mixed $value): bool => $value !== '' && $value !== []);
        $query  = http_build_query($params);

        return $path . ($query === '' ? '' : '?' . $query);
    }
}
