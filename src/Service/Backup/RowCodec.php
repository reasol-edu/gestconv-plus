<?php

declare(strict_types=1);

namespace App\Service\Backup;

use Doctrine\DBAL\ParameterType;

/**
 * Cómo viaja un valor de una fila dentro de un fichero NDJSON de la copia de seguridad (y de vuelta a la base de datos).
 * Los binarios, y cualquier texto que no sea UTF-8 válido (los ids de SQLite son 16 bytes en bruto), van en base64 dentro de
 * `{"$b64": …}`; lo demás, tal cual.
 */
final class RowCodec
{
    public static function encode(mixed $value, bool $binaryColumn): mixed
    {
        if (is_resource($value)) {
            $value = stream_get_contents($value);
        }
        if ($value === null || is_int($value) || is_float($value) || is_bool($value)) {
            return $value;
        }

        $value = is_scalar($value) || $value instanceof \Stringable ? (string) $value : throw new BackupException('backup.error.unsupported_value');

        return ($binaryColumn || !mb_check_encoding($value, 'UTF-8')) ? ['$b64' => base64_encode($value)] : $value;
    }

    /** @return array{0: mixed, 1: ParameterType} el valor y cómo enviarlo a la base de datos */
    public static function decode(mixed $value, bool $binaryColumn): array
    {
        if (is_array($value) && isset($value['$b64'])) {
            $bytes = is_string($value['$b64']) ? base64_decode($value['$b64'], true) : false;
            if ($bytes === false) {
                throw new BackupException('backup.error.bad_binary');
            }

            return [$bytes, $binaryColumn ? ParameterType::LARGE_OBJECT : ParameterType::STRING];
        }

        return match (true) {
            $value === null => [null, ParameterType::NULL],
            is_bool($value) => [$value, ParameterType::BOOLEAN],
            is_int($value)  => [$value, ParameterType::INTEGER],
            default         => [$value, $binaryColumn ? ParameterType::LARGE_OBJECT : ParameterType::STRING],
        };
    }
}
