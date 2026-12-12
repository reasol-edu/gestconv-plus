<?php

declare(strict_types=1);

namespace App\Service\Backup;

use Doctrine\DBAL\Connection;
use Symfony\Component\Translation\TranslatableMessage;

/**
 * Restaura una copia hecha con DatabaseBackup **sustituyendo todos los datos** de la base de datos actual. Solo es posible
 * en la misma plataforma (SQLite, PostgreSQL o MySQL). Si la copia es de la misma migración que la base de datos, se
 * sustituyen los datos en una transacción. Si es de otra migración que esta aplicación conoce (una versión anterior), se
 * reconstruye antes el esquema en esa versión y se migra después hasta la última (ver SchemaMigrator; esa vía no es
 * transaccional). Una copia de una migración que la aplicación no conoce se rechaza antes de tocar nada.
 *
 * La cola de mensajes pendientes (correos y avisos por enviar) no es una de las tablas de datos: por defecto la cola actual no
 * se toca (si hay que reconstruir el esquema, se aparta y se devuelve), y solo si se pide se sustituye por la que llevaba la
 * copia. Así restaurar dos veces la misma copia no reenvía dos veces lo que ya salió.
 *
 * Las claves foráneas se difieren o se desactivan mientras dura la restauración (hay ciclos entre tablas, p. ej. el centro
 * y su curso activo) y se comprueban al terminar, así que una copia incoherente falla sin dejar datos a medias: todo va en
 * una transacción.
 */
final class DatabaseRestore
{
    public function __construct(
        private readonly Connection $connection,
        private readonly DatabaseTables $tables,
        private readonly SchemaMigrator $migrator,
    ) {}

    /** Lee y valida el manifiesto de un .zip sin tocar la base de datos. */
    public function readManifest(string $zipPath): BackupManifest
    {
        $zip = $this->open($zipPath);
        try {
            $raw = $zip->getFromName('manifest.json');
            if ($raw === false) {
                throw new BackupException('backup.error.no_manifest');
            }
            $data = json_decode($raw, true);
            if (!is_array($data)) {
                throw new BackupException('backup.error.manifest_unreadable');
            }

            return BackupManifest::fromArray($data);
        } finally {
            $zip->close();
        }
    }

    /**
     * Comprueba que la copia se puede restaurar en esta base de datos y devuelve los motivos por los que no (vacío = se puede).
     *
     * @return list<TranslatableMessage> traducciones del dominio `admin` («backup.problem.*»)
     */
    public function problems(BackupManifest $manifest, bool $rebuild = false): array
    {
        $problems = [];

        if ($manifest->format !== BackupManifest::FORMAT) {
            $problems[] = new TranslatableMessage('backup.problem.format', ['%copy%' => $manifest->format, '%supported%' => BackupManifest::FORMAT], 'admin');
        }
        if ($manifest->platform !== $this->tables->platform()) {
            $problems[] = new TranslatableMessage('backup.problem.platform', ['%copy%' => $manifest->platform, '%here%' => $this->tables->platform()], 'admin');
        }
        if ($this->needsRebuild($manifest, $rebuild)) {
            // Una copia de un esquema anterior (o distinto del actual) se admite si la aplicación conoce esa migración: se
            // reconstruye el esquema en esa versión, se restaura y se migra hasta la última. Una copia de una versión
            // posterior a esta aplicación no se puede restaurar.
            if (!$this->migrator->isKnown((string) $manifest->schemaVersion)) {
                $problems[] = new TranslatableMessage('backup.problem.unknown_schema', [
                    '%schema%'  => (string) $manifest->schemaVersion,
                    '%latest%'  => $this->migrator->latest(),
                    '%version%' => $manifest->appVersion,
                ], 'admin');
            }

            return $problems;
        }
        if ($manifest->schemaVersion !== $this->tables->schemaVersion()) {
            $problems[] = new TranslatableMessage('backup.problem.other_schema', [
                '%schema%'  => $manifest->schemaVersion ?? '—',
                '%here%'    => $this->tables->schemaVersion() ?? '—',
                '%version%' => $manifest->appVersion,
            ], 'admin');
        }
        if ($problems !== []) {
            return $problems;
        }

        return $this->tableProblems($manifest);
    }

    /**
     * Si para restaurar la copia hay que reconstruir antes el esquema en la versión de la copia (y migrarlo después): ambas
     * versiones se conocen y son distintas. Con `$force` (para volver a una copia tras un fallo, cuando el registro de
     * migraciones puede haber desaparecido) basta con que la copia traiga versión.
     */
    public function needsRebuild(BackupManifest $manifest, bool $force = false): bool
    {
        if ($manifest->schemaVersion === null) {
            return false;
        }
        $current = $this->tables->schemaVersion();

        return $force || ($current !== null && $current !== $manifest->schemaVersion);
    }

    /** @return list<TranslatableMessage> */
    private function tableProblems(BackupManifest $manifest): array
    {
        $problems = [];
        $present  = $this->tables->names();
        foreach (array_diff($present, array_keys($manifest->tables)) as $missing) {
            $problems[] = new TranslatableMessage('backup.problem.missing_table', ['%table%' => $missing], 'admin');
        }
        foreach ($manifest->tables as $table => $info) {
            if (!in_array($table, $present, true)) {
                $problems[] = new TranslatableMessage('backup.problem.unknown_table', ['%table%' => $table], 'admin');
                continue;
            }
            $columns = array_keys($this->tables->columns($table));
            if (array_diff($columns, $info['columns']) !== [] || array_diff($info['columns'], $columns) !== []) {
                $problems[] = new TranslatableMessage('backup.problem.columns', ['%table%' => $table], 'admin');
            }
        }

        return $problems;
    }

    /**
     * @param callable(string $table, int $rows): void|null $progress
     *
     * @param bool $rebuild      reconstruir el esquema aunque la base de datos parezca estar en la versión de la copia (para
     *                           volver a una copia después de un fallo que dejó el esquema a medias)
     * @param bool $withMessages recuperar también los mensajes pendientes que llevaba la copia, que sustituyen a los de la cola
     *                           actual. Si no, la cola actual se deja como está (también al reconstruir el esquema). Se ignora si
     *                           la copia no lleva mensajes.
     *
     * @return array<string, int> filas restauradas por tabla (la cola de mensajes, si se recupera, con la clave `messenger_messages`)
     *
     * @throws SchemaTouchedException si falla después de haber reconstruido el esquema (ya no está como estaba)
     * @throws BackupException        si falla antes de tocar nada, o dentro de la transacción de los datos (se deshace)
     */
    public function restore(string $zipPath, ?callable $progress = null, bool $rebuild = false, bool $withMessages = false): array
    {
        $manifest = $this->readManifest($zipPath);
        $problems = $this->problems($manifest, $rebuild);
        if ($problems !== []) {
            throw new BackupException('backup.error.problems', ['%problems%' => new BackupProblems($problems)]);
        }

        $withMessages = $withMessages && $manifest->messages !== null;

        if (!$this->needsRebuild($manifest, $rebuild)) {
            return $this->replaceData($zipPath, $manifest, $progress, true, $withMessages);
        }

        // La copia es de otro esquema: se reconstruye en esa versión, se restaura y se migra hasta la última. Desde que se
        // borran las tablas ya no hay vuelta atrás automática. Reconstruir borra también la cola de mensajes: si no se van a
        // recuperar los de la copia, se aparta la actual y se devuelve al terminar.
        $kept = $withMessages ? null : $this->setQueueAside();
        try {
            try {
                $this->migrator->rebuildAt((string) $manifest->schemaVersion);
                $problems = $this->tableProblems($manifest);
                if ($problems !== []) {
                    throw new BackupException('backup.error.problems', ['%problems%' => new BackupProblems($problems)]);
                }
                $restored = $this->replaceData($zipPath, $manifest, $progress, false, $withMessages);
                $this->migrator->migrateToLatest();
                if ($kept !== null) {
                    $this->putQueueBack($kept);
                }
            } catch (\Throwable $e) {
                throw new SchemaTouchedException($e);
            }
        } finally {
            if ($kept !== null) {
                @unlink($kept['path']);
            }
        }

        return $restored;
    }

    /**
     * Guarda en un fichero temporal los mensajes pendientes de ahora, para devolverlos a la cola después de reconstruir el esquema.
     *
     * @return array{path: string, columns: list<string>}|null null si no hay cola o está vacía
     */
    private function setQueueAside(): ?array
    {
        if (!$this->tables->hasQueue()) {
            return null;
        }

        $path = tempnam(sys_get_temp_dir(), 'gestconv-queue-');
        if ($path === false) {
            throw new BackupException('backup.error.temp_dir');
        }

        $columns = $this->tables->columns(DatabaseTables::QUEUE);
        $handle  = fopen($path, 'wb');
        if ($handle === false) {
            throw new BackupException('backup.error.write_table', ['%table%' => DatabaseTables::QUEUE]);
        }

        $rows = 0;
        try {
            foreach ($this->connection->iterateAssociative('SELECT * FROM ' . $this->tables->quote(DatabaseTables::QUEUE) . ' ORDER BY id') as $row) {
                $encoded = [];
                foreach ($row as $name => $value) {
                    $encoded[$name] = RowCodec::encode($value, $columns[$name] ?? false);
                }
                fwrite($handle, json_encode($encoded, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n");
                ++$rows;
            }
        } finally {
            fclose($handle);
        }

        if ($rows === 0) {
            @unlink($path);

            return null;
        }

        return ['path' => $path, 'columns' => array_keys($columns)];
    }

    /** @param array{path: string, columns: list<string>} $kept */
    private function putQueueBack(array $kept): void
    {
        $stream = fopen($kept['path'], 'rb');
        if ($stream === false) {
            throw new BackupException('backup.error.missing_data', ['%table%' => DatabaseTables::QUEUE]);
        }

        $this->connection->transactional(function () use ($stream, $kept): void {
            $this->insertStream($stream, DatabaseTables::QUEUE, $kept['columns']);
            if ($this->tables->platform() === 'postgresql') {
                $this->resetSequences([DatabaseTables::QUEUE]);
            }
        });
    }

    /**
     * @param callable(string $table, int $rows): void|null $progress
     *
     * @return array<string, int>
     */
    private function replaceData(string $zipPath, BackupManifest $manifest, ?callable $progress, bool $untouchedOnFailure, bool $withMessages): array
    {
        $zip      = $this->open($zipPath);
        $platform = $this->tables->platform();
        $restored = [];

        try {
            $this->beforeRestore($platform);
            try {
                $this->connection->beginTransaction();
                if ($platform === 'postgresql') {
                    $this->connection->executeStatement('SET CONSTRAINTS ALL DEFERRED');
                }

                // Vacía primero todas las tablas: las migraciones siembran filas con ids propios (p. ej. las definiciones de
                // ajustes) y, si se quedaran, chocarían con las de la copia.
                foreach (array_keys($manifest->tables) as $table) {
                    $this->connection->executeStatement('DELETE FROM ' . $this->tables->quote($table));
                }

                foreach ($manifest->tables as $table => $info) {
                    $restored[$table] = $this->insertTable($zip, $table, $info['columns']);
                    if ($progress !== null) {
                        $progress($table, $restored[$table]);
                    }
                }

                $withId = array_keys(array_filter($manifest->tables, static fn (array $info): bool => in_array('id', $info['columns'], true)));

                // La cola de mensajes de la copia sustituye a la actual (no se suma: restaurar dos veces la misma copia no la duplica).
                if ($withMessages && $manifest->messages !== null) {
                    $restored[DatabaseTables::QUEUE] = $this->replaceQueue($zip, $manifest->messages['columns']);
                    if ($progress !== null) {
                        $progress(DatabaseTables::QUEUE, $restored[DatabaseTables::QUEUE]);
                    }
                    $withId[] = DatabaseTables::QUEUE;
                }

                if ($platform === 'postgresql') {
                    $this->resetSequences($withId);
                }

                $this->connection->commit();
            } catch (\Throwable $e) {
                if ($this->connection->isTransactionActive()) {
                    $this->connection->rollBack();
                }
                throw $e instanceof BackupException ? $e : new BackupException($untouchedOnFailure ? 'backup.error.restore_untouched' : 'backup.error.load_failed', ['%reason%' => $e->getMessage()], $e);
            } finally {
                $this->afterRestore($platform);
            }
        } finally {
            $zip->close();
        }

        return $restored;
    }

    private function open(string $zipPath): \ZipArchive
    {
        if (!is_file($zipPath)) {
            throw new BackupException('backup.error.no_file', ['%file%' => $zipPath]);
        }

        $zip = new \ZipArchive();
        if ($zip->open($zipPath) !== true) {
            throw new BackupException('backup.error.not_zip');
        }

        return $zip;
    }

    /**
     * Vacía la cola de mensajes actual y carga la de la copia.
     *
     * @param list<string> $columns las columnas que trae la copia
     */
    private function replaceQueue(\ZipArchive $zip, array $columns): int
    {
        if (!$this->tables->hasQueue()) {
            throw new BackupException('backup.error.no_queue_table');
        }
        $present = array_keys($this->tables->columns(DatabaseTables::QUEUE));
        if (array_diff($present, $columns) !== [] || array_diff($columns, $present) !== []) {
            throw new BackupException('backup.error.queue_columns');
        }

        $this->connection->executeStatement('DELETE FROM ' . $this->tables->quote(DatabaseTables::QUEUE));

        return $this->insertTable($zip, DatabaseTables::QUEUE, $columns);
    }

    /** @param list<string> $columns */
    private function insertTable(\ZipArchive $zip, string $table, array $columns): int
    {
        $stream = $zip->getStream('data/' . $table . '.ndjson');
        if ($stream === false) {
            throw new BackupException('backup.error.missing_data', ['%table%' => $table]);
        }

        return $this->insertStream($stream, $table, $columns);
    }

    /**
     * Inserta las filas de un fichero NDJSON y lo cierra.
     *
     * @param resource     $stream
     * @param list<string> $columns
     */
    private function insertStream($stream, string $table, array $columns): int
    {
        // En SQLite todo se envía como texto, que es como Doctrine envía los ids (un texto con los 16 bytes del UUID, aunque la
        // columna se declare BLOB): si se enviaran como BLOB no coincidirían en las búsquedas. Los binarios (adjuntos) se leen igual.
        $lobAllowed = $this->tables->platform() !== 'sqlite';
        $binary     = array_map(static fn (bool $isBinary): bool => $isBinary && $lobAllowed, $this->tables->columns($table));
        $sql        = sprintf(
            'INSERT INTO %s (%s) VALUES (%s)',
            $this->tables->quote($table),
            implode(', ', array_map($this->tables->quote(...), $columns)),
            implode(', ', array_fill(0, count($columns), '?')),
        );

        $count = 0;
        try {
            while (($line = fgets($stream)) !== false) {
                $row = json_decode($line, true, 512, JSON_THROW_ON_ERROR);
                if (!is_array($row)) {
                    throw new BackupException('backup.error.bad_row', ['%table%' => $table]);
                }

                $values = $types = [];
                foreach ($columns as $column) {
                    [$value, $type] = RowCodec::decode($row[$column] ?? null, $binary[$column] ?? false);
                    $values[] = $value;
                    $types[]  = $type;
                }

                $this->connection->executeStatement($sql, $values, $types);
                ++$count;
            }
        } finally {
            fclose($stream);
        }

        return $count;
    }

    private function beforeRestore(string $platform): void
    {
        switch ($platform) {
            case 'mysql':
                $this->connection->executeStatement('SET FOREIGN_KEY_CHECKS = 0');
                break;
            case 'sqlite':
                // Fuera de una transacción, o no tiene efecto.
                $this->connection->executeStatement('PRAGMA foreign_keys = OFF');
                break;
            case 'postgresql':
                // Sin ser superusuario no se pueden desactivar los triggers de las claves foráneas, pero el propietario de las
                // tablas sí puede hacerlas diferibles: se comprueban al final de la transacción.
                foreach ($this->foreignKeys() as [$table, $constraint]) {
                    $this->connection->executeStatement(sprintf('ALTER TABLE %s ALTER CONSTRAINT %s DEFERRABLE INITIALLY IMMEDIATE', $table, $constraint));
                }
                break;
        }
    }

    private function afterRestore(string $platform): void
    {
        switch ($platform) {
            case 'mysql':
                $this->connection->executeStatement('SET FOREIGN_KEY_CHECKS = 1');
                break;
            case 'sqlite':
                $this->connection->executeStatement('PRAGMA foreign_keys = ON');
                break;
            case 'postgresql':
                foreach ($this->foreignKeys() as [$table, $constraint]) {
                    $this->connection->executeStatement(sprintf('ALTER TABLE %s ALTER CONSTRAINT %s NOT DEFERRABLE', $table, $constraint));
                }
                break;
        }
    }

    /** @return list<array{0: string, 1: string}> tabla (ya entrecomillada) y nombre (entrecomillado) de cada clave foránea */
    private function foreignKeys(): array
    {
        $rows = $this->connection->fetchAllAssociative(
            "SELECT c.conrelid::regclass::text AS tbl, quote_ident(c.conname) AS name
               FROM pg_constraint c
               JOIN pg_namespace n ON n.oid = c.connamespace
              WHERE c.contype = 'f' AND n.nspname = current_schema()"
        );

        $keys = [];
        foreach ($rows as $row) {
            if (is_string($row['tbl']) && is_string($row['name'])) {
                $keys[] = [$row['tbl'], $row['name']];
            }
        }

        return $keys;
    }

    /**
     * Tras insertar ids explícitos, las secuencias de PostgreSQL (activity_log.id…) siguen en 1: se colocan tras el mayor id.
     *
     * @param list<string> $tables las tablas que tienen una columna `id`
     */
    private function resetSequences(array $tables): void
    {
        foreach ($tables as $table) {
            $quoted   = $this->tables->quote($table);
            $sequence = $this->connection->fetchOne('SELECT pg_get_serial_sequence(?, ?)', [$quoted, 'id']);
            if (!is_string($sequence)) {
                continue;
            }

            $this->connection->executeStatement(
                sprintf('SELECT setval(?, COALESCE((SELECT MAX(id) FROM %1$s), 1), (SELECT MAX(id) IS NOT NULL FROM %1$s))', $quoted),
                [$sequence],
            );
        }
    }
}
