<?php

declare(strict_types=1);

namespace App\MessageHandler;

use App\Message\PurgePendingImportsMessage;
use App\Service\PendingImportStore;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/**
 * Cada cuarto de hora, los ficheros de importación abandonados de más de una hora se borran aunque nadie vuelva a importar:
 * llevan datos personales (los CSV de Séneca, de menores y sus familias) y no deben quedarse en el servidor.
 */
#[AsMessageHandler]
final class PurgePendingImportsHandler
{
    public function __construct(
        private readonly PendingImportStore $store,
    ) {}

    public function __invoke(PurgePendingImportsMessage $message): void
    {
        $this->store->purgeStale();
    }
}
