<?php

declare(strict_types=1);

namespace App\Tests\Support;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;

/**
 * Prepara la base de datos de cada test.
 *
 * Con SQLite en memoria cada test tiene una base de datos nueva y basta con el SchemaTool de Doctrine. Con PostgreSQL o
 * MySQL (la batería se ejecuta también contra ellos) la base de datos persiste entre tests, y crear el esquema entero en
 * cada uno (cientos de sentencias DDL, que en MySQL confirman y escriben a disco una a una) hacía la batería decenas de
 * veces más lenta. Allí el esquema se crea una vez y, antes de cada test, solo se vacían las tablas.
 *
 * Algunos tests sí cambian el esquema: los de restauración de copias lo reconstruyen con las migraciones (otros nombres de
 * claves foráneas, la tabla de versiones, la cola de Messenger). Si al empezar un test las tablas no son exactamente las
 * que dejó el último `createSchema()`, se borran todas y se vuelve a crear, como antes.
 */
final class TestDatabase
{
    /** @var array<string, list<string>> tablas que dejó el último createSchema(), por conexión */
    private static array $expectedTables = [];

    public static function create(EntityManagerInterface $em): void
    {
        $connection = $em->getConnection();
        if (self::isSqlite($connection)) {
            (new SchemaTool($em))->createSchema($em->getMetadataFactory()->getAllMetadata());

            return;
        }

        self::closeTransactions($connection);
        $key    = self::key($connection);
        $tables = self::tableNames($connection);

        if (isset(self::$expectedTables[$key]) && $tables === self::$expectedTables[$key]) {
            self::emptyTables($connection, $tables);

            return;
        }

        self::dropTables($connection, $tables);
        (new SchemaTool($em))->createSchema($em->getMetadataFactory()->getAllMetadata());
        self::$expectedTables[$key] = self::tableNames($connection);
    }

    public static function drop(EntityManagerInterface $em): void
    {
        if (self::isSqlite($em->getConnection())) {
            (new SchemaTool($em))->dropSchema($em->getMetadataFactory()->getAllMetadata());
        }
        // En PostgreSQL y MySQL no se borra nada al terminar: lo vacía (o lo reconstruye) el create() del test siguiente.
    }

    /** La plataforma con el nombre que usan las copias de seguridad: 'sqlite', 'postgresql' o 'mysql'. */
    public static function platform(Connection $connection): string
    {
        return match (true) {
            $connection->getDatabasePlatform() instanceof PostgreSQLPlatform    => 'postgresql',
            $connection->getDatabasePlatform() instanceof AbstractMySQLPlatform => 'mysql',
            default                                                             => 'sqlite',
        };
    }

    /** Una plataforma distinta de la de la batería, para simular una copia hecha en otra. */
    public static function otherPlatform(Connection $connection): string
    {
        return self::platform($connection) === 'postgresql' ? 'mysql' : 'postgresql';
    }

    private static function isSqlite(Connection $connection): bool
    {
        return self::platform($connection) === 'sqlite';
    }

    private static function key(Connection $connection): string
    {
        $params = $connection->getParams();

        return self::platform($connection) . '|' . ($params['host'] ?? '') . '|' . ($params['port'] ?? '') . '|' . ($params['dbname'] ?? '');
    }

    /** Un test que falla a mitad de una transacción la deja abierta (en PostgreSQL, abortada). */
    private static function closeTransactions(Connection $connection): void
    {
        while ($connection->isTransactionActive()) {
            $connection->rollBack();
        }
    }

    /** @return list<string> */
    private static function tableNames(Connection $connection): array
    {
        $names = array_map(static fn (string $name): string => trim($name, '"`'), $connection->createSchemaManager()->listTableNames());
        sort($names);

        return $names;
    }

    /** @param list<string> $tables */
    private static function emptyTables(Connection $connection, array $tables): void
    {
        if ($tables === []) {
            return;
        }

        if ($connection->getDatabasePlatform() instanceof PostgreSQLPlatform) {
            // TRUNCATE crea ficheros nuevos para cada tabla: con las pocas filas de un test, DELETE es más rápido. Con
            // session_replication_role = replica no se disparan las comprobaciones de claves foráneas (hace falta superusuario,
            // como el de los contenedores de prueba), así que el orden da igual.
            try {
                $connection->executeStatement('SET session_replication_role = replica');
            } catch (\Doctrine\DBAL\Exception) {
                // Sin superusuario: una sola sentencia para todas (CASCADE resuelve las claves foráneas), más lenta.
                $connection->executeStatement('TRUNCATE ' . implode(', ', array_map($connection->quoteSingleIdentifier(...), $tables)) . ' RESTART IDENTITY CASCADE');

                return;
            }
            try {
                foreach ($tables as $table) {
                    $connection->executeStatement('DELETE FROM ' . $connection->quoteSingleIdentifier($table));
                }
            } finally {
                $connection->executeStatement('SET session_replication_role = DEFAULT');
            }

            return;
        }

        // MySQL: TRUNCATE es DDL (vuelve a crear la tabla); con las pocas filas de un test, DELETE es mucho más rápido.
        $connection->executeStatement('SET FOREIGN_KEY_CHECKS = 0');
        try {
            foreach ($tables as $table) {
                $connection->executeStatement('DELETE FROM ' . $connection->quoteSingleIdentifier($table));
            }
        } finally {
            $connection->executeStatement('SET FOREIGN_KEY_CHECKS = 1');
        }
    }

    /** @param list<string> $tables */
    private static function dropTables(Connection $connection, array $tables): void
    {
        $postgres = $connection->getDatabasePlatform() instanceof PostgreSQLPlatform;

        if (!$postgres) {
            $connection->executeStatement('SET FOREIGN_KEY_CHECKS = 0');
        }
        try {
            foreach ($tables as $name) {
                $connection->executeStatement(sprintf('DROP TABLE IF EXISTS %s%s', $connection->quoteSingleIdentifier($name), $postgres ? ' CASCADE' : ''));
            }
        } finally {
            if (!$postgres) {
                $connection->executeStatement('SET FOREIGN_KEY_CHECKS = 1');
            }
        }
    }
}
