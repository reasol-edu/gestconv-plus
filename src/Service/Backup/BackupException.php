<?php

declare(strict_types=1);

namespace App\Service\Backup;

use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Una copia de seguridad que no se puede crear o restaurar. El motivo es una traducción (dominio `admin`, claves «backup.error.*»)
 * con sus parámetros: quien lo muestra (Administración, las órdenes de consola) lo traduce con `trans()`. Un parámetro puede ser a su
 * vez traducible (otra BackupException, una lista de motivos) y se traduce con él. getMessage() da la clave y los parámetros, para
 * los registros del servidor.
 */
class BackupException extends \RuntimeException implements TranslatableInterface
{
    private readonly TranslatableMessage $translatable;

    /** @param array<string, mixed> $parameters */
    public function __construct(string $key, array $parameters = [], ?\Throwable $previous = null)
    {
        $this->translatable = new TranslatableMessage($key, $parameters, 'admin');
        parent::__construct(self::plain($key, $parameters), 0, $previous);
    }

    public function trans(TranslatorInterface $translator, ?string $locale = null): string
    {
        return $this->translatable->trans($translator, $locale);
    }

    /** El motivo de otra excepción para un parámetro %reason%: traducible si lo es (otra de las copias); si no, su texto tal cual. */
    public static function reason(\Throwable $e): TranslatableInterface|string
    {
        return $e instanceof TranslatableInterface ? $e : $e->getMessage();
    }

    /** @param array<string, mixed> $parameters */
    private static function plain(string $key, array $parameters): string
    {
        $values = [];
        foreach ($parameters as $name => $value) {
            $values[] = $name . '=' . match (true) {
                $value instanceof \Throwable => $value->getMessage(),
                \is_scalar($value) || $value instanceof \Stringable => (string) $value,
                default => get_debug_type($value),
            };
        }

        return $values === [] ? $key : $key . ' (' . implode(', ', $values) . ')';
    }
}
