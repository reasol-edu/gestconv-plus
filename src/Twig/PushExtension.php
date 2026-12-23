<?php

declare(strict_types=1);

namespace App\Twig;

use App\Service\Push\PushDispatcherInterface;
use Twig\Attribute\AsTwigFunction;

/** `push_public_key()`: clave pública VAPID, o null si los avisos push no están configurados (la función no se ofrece). */
final class PushExtension
{
    public function __construct(
        private readonly PushDispatcherInterface $dispatcher,
    ) {}

    #[AsTwigFunction('push_public_key')]
    public function publicKey(): ?string
    {
        return $this->dispatcher->publicKey();
    }
}
