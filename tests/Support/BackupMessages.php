<?php

declare(strict_types=1);

namespace App\Tests\Support;

use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * El texto de los motivos de las copias de seguridad (traducibles: BackupException, DatabaseRestore::problems()) como los verá quien
 * administra, para comprobarlos en los tests. Para un KernelTestCase.
 */
trait BackupMessages
{
    /** @param TranslatableInterface|list<TranslatableInterface> $messages */
    private function text(TranslatableInterface|array $messages): string
    {
        $translator = self::getContainer()->get(TranslatorInterface::class);
        \assert($translator instanceof TranslatorInterface);

        return implode(' ', array_map(static fn (TranslatableInterface $m): string => $m->trans($translator), \is_array($messages) ? $messages : [$messages]));
    }
}
