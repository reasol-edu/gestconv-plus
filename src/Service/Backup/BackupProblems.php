<?php

declare(strict_types=1);

namespace App\Service\Backup;

use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/** Varios motivos traducibles juntos, uno por línea: los de una copia que no se puede restaurar (DatabaseRestore::problems()). */
final readonly class BackupProblems implements TranslatableInterface
{
    /** @param list<TranslatableInterface> $problems */
    public function __construct(
        public array $problems,
    ) {}

    public function trans(TranslatorInterface $translator, ?string $locale = null): string
    {
        return implode("\n", array_map(static fn (TranslatableInterface $p): string => $p->trans($translator, $locale), $this->problems));
    }
}
