<?php

declare(strict_types=1);

namespace App\Tests\Support;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;

/**
 * Crea y borra el esquema de la base de datos de los tests.
 *
 * Con SQLite en memoria basta con el SchemaTool de Doctrine. Con PostgreSQL o MySQL (la batería se ejecuta también contra
 * ellos), la base de datos persiste entre tests y algunos tests dejan tablas que el SchemaTool no conoce o no sabe borrar: los
 * de restauración de copias reconstruyen el esquema con las migraciones (otros nombres de claves foráneas, la tabla de
 * versiones, la cola de Messenger). Un resto así hace fallar el `createSchema()` de todos los tests siguientes, así que allí
 * se borran todas las tablas, antes y después de cada test.
 */
final class TestDatabase
{
    public static function create(EntityManagerInterface $em): void
    {
        if (!self::isSqlite($em->getConnection())) {
            self::dropAllTables($em->getConnection());
        }

        (new SchemaTool($em))->createSchema($em->getMetadataFactory()->getAllMetadata());
    }

    public static function drop(EntityManagerInterface $em): void
    {
        if (self::isSqlite($em->getConnection())) {
            (new SchemaTool($em))->dropSchema($em->getMetadataFactory()->getAllMetadata());

            return;
        }

        self::dropAllTables($em->getConnection());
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
        return !$connection->getDatabasePlatform() instanceof PostgreSQLPlatform
            && !$connection->getDatabasePlatform() instanceof AbstractMySQLPlatform;
    }

    private static function dropAllTables(Connection $connection): void
    {
        // Un test que falla a mitad de una transacción la deja abierta (en PostgreSQL, abortada).
        while ($connection->isTransactionActive()) {
            $connection->rollBack();
        }

        $postgres = $connection->getDatabasePlatform() instanceof PostgreSQLPlatform;
        $names    = array_map(static fn (string $name): string => trim($name, '"`'), $connection->createSchemaManager()->listTableNames());

        if (!$postgres) {
            $connection->executeStatement('SET FOREIGN_KEY_CHECKS = 0');
        }
        try {
            foreach ($names as $name) {
                $connection->executeStatement(sprintf('DROP TABLE IF EXISTS %s%s', $connection->quoteSingleIdentifier($name), $postgres ? ' CASCADE' : ''));
            }
        } finally {
            if (!$postgres) {
                $connection->executeStatement('SET FOREIGN_KEY_CHECKS = 1');
            }
        }
    }
}
