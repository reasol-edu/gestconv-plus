<?php

declare(strict_types=1);

namespace App\Tests\Integration\Doctrine;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Platforms\SQLitePlatform;
use Doctrine\DBAL\Schema\ColumnDiff;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Schema\TableDiff;
use Doctrine\DBAL\Tools\DsnParser;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Las migraciones y el mapeo de las entidades describen el mismo esquema.
 *
 * La batería crea sus tablas desde el mapeo y las instalaciones desde las migraciones: si se separan (un borrado en cascada o un
 * valor por defecto que solo está en una de las dos), los tests prueban un esquema que nadie tiene, y un `migrations:diff` futuro
 * propondría deshacer lo que las migraciones hicieron a propósito.
 *
 * Necesita una base de datos creada con las migraciones, en SCHEMA_DRIFT_DATABASE_URL (la CI la prepara para PostgreSQL y MySQL);
 * sin ella, se salta. Se toleran las diferencias que no cambian nada:
 * - el nombre de los índices (las migraciones siguen su convención, `idx_…`; Doctrine pone uno calculado);
 * - los comentarios de columna (`(DC2Type:…)`, que DBAL 4 ya no usa);
 * - una clave autonumérica `SERIAL` frente a `IDENTITY` en PostgreSQL;
 * - las tablas que no son del mapeo (la cola de Messenger y la de versiones de las migraciones) y las secuencias.
 *
 * Con SQLite no se ejecuta: su introspección no distingue un uuid de un texto ni un booleano de un entero, y todo saldría distinto.
 */
#[Group('schema-drift')]
final class MigrationsMatchMappingTest extends KernelTestCase
{
    private const array IGNORED_TABLES = ['doctrine_migration_versions', 'messenger_messages'];

    private bool $unsignedMatters = false;

    public function testMigratedSchemaMatchesTheEntityMapping(): void
    {
        $url = getenv('SCHEMA_DRIFT_DATABASE_URL');
        if (!\is_string($url) || $url === '') {
            self::markTestSkipped('Sin SCHEMA_DRIFT_DATABASE_URL (una base de datos creada con las migraciones).');
        }

        self::bootKernel();
        $em = self::getContainer()->get(EntityManagerInterface::class);
        \assert($em instanceof EntityManagerInterface);

        $migrated = $this->connect($url);
        if ($migrated->getDatabasePlatform() instanceof SQLitePlatform) {
            self::markTestSkipped('En SQLite la introspección no distingue los tipos (uuid, boolean, text): no se puede comparar.');
        }
        // Solo MySQL tiene enteros sin signo; en PostgreSQL la opción del mapeo no llega a la base de datos.
        $this->unsignedMatters = $migrated->getDatabasePlatform() instanceof AbstractMySQLPlatform;
        self::assertSame(
            $em->getConnection()->getDatabasePlatform()::class,
            $migrated->getDatabasePlatform()::class,
            'SCHEMA_DRIFT_DATABASE_URL debe ser de la misma plataforma que DATABASE_URL.',
        );

        $from = $this->withoutIgnoredTables($migrated->createSchemaManager()->introspectSchema());
        $to   = $this->withoutIgnoredTables((new SchemaTool($em))->getSchemaFromMetadata($em->getMetadataFactory()->getAllMetadata()));

        $diff = $migrated->createSchemaManager()->createComparator()->compareSchemas($from, $to);

        $problems = [];
        foreach ($diff->getCreatedTables() as $table) {
            $problems[] = sprintf('tabla %s: está en el mapeo, no en las migraciones', $table->getName());
        }
        foreach ($diff->getDroppedTables() as $table) {
            $problems[] = sprintf('tabla %s: está en las migraciones, no en el mapeo', $table->getName());
        }
        foreach ($diff->getAlteredTables() as $tableDiff) {
            array_push($problems, ...$this->tableProblems($tableDiff));
        }

        $migrated->close();

        self::assertSame([], $problems, "Las migraciones y el mapeo no coinciden:\n- " . implode("\n- ", $problems));
    }

    private function connect(string $url): Connection
    {
        $params = (new DsnParser(['postgresql' => 'pdo_pgsql', 'mysql' => 'pdo_mysql', 'sqlite' => 'pdo_sqlite']))->parse($url);

        return DriverManager::getConnection($params);
    }

    private function withoutIgnoredTables(Schema $schema): Schema
    {
        foreach (self::IGNORED_TABLES as $name) {
            if ($schema->hasTable($name)) {
                $schema->dropTable($name);
            }
        }

        return $schema;
    }

    /** @return list<string> */
    private function tableProblems(TableDiff $diff): array
    {
        $table    = $diff->getOldTable()->getName();
        $problems = [];

        foreach ($diff->getAddedColumns() as $column) {
            $problems[] = sprintf('%s.%s: columna solo en el mapeo', $table, $column->getName());
        }
        foreach ($diff->getDroppedColumns() as $column) {
            $problems[] = sprintf('%s.%s: columna solo en las migraciones', $table, $column->getName());
        }
        foreach ($diff->getChangedColumns() as $columnDiff) {
            $changes = $this->columnChanges($columnDiff);
            if ($changes !== []) {
                $problems[] = sprintf('%s.%s: cambia %s', $table, $columnDiff->getOldColumn()->getName(), implode(', ', $changes));
            }
        }

        // Un índice que solo cambia de nombre sale como «renombrado» y no cuenta; uno que falta o sobra, sí.
        foreach ($diff->getAddedIndexes() as $index) {
            $problems[] = sprintf('%s: índice (%s) solo en el mapeo', $table, implode(', ', $index->getColumns()));
        }
        foreach ($diff->getDroppedIndexes() as $index) {
            $problems[] = sprintf('%s: índice %s (%s) solo en las migraciones', $table, $index->getName(), implode(', ', $index->getColumns()));
        }
        foreach ($diff->getModifiedIndexes() as $index) {
            $problems[] = sprintf('%s: el índice %s (%s) es distinto', $table, $index->getName(), implode(', ', $index->getColumns()));
        }

        // Las claves foráneas se comparan por definición (columnas, tabla, ON DELETE), no por nombre.
        foreach ($diff->getAddedForeignKeys() as $key) {
            $problems[] = sprintf('%s: clave foránea (%s) → %s %s solo en el mapeo', $table, implode(', ', $key->getLocalColumns()), $key->getForeignTableName(), $this->onDelete($key->getOptions()));
        }
        foreach ($diff->getDroppedForeignKeys() as $key) {
            $problems[] = sprintf('%s: clave foránea %s (%s) → %s %s solo en las migraciones', $table, $key->getName(), implode(', ', $key->getLocalColumns()), $key->getForeignTableName(), $this->onDelete($key->getOptions()));
        }

        return $problems;
    }

    /** @return list<string> */
    private function columnChanges(ColumnDiff $diff): array
    {
        $old = $diff->getOldColumn();
        $new = $diff->getNewColumn();

        // PostgreSQL: SERIAL (secuencia como valor por defecto) frente a IDENTITY, las dos autonuméricas.
        $serialVsIdentity = $new->getAutoincrement()
            && \is_string($old->getDefault()) && str_starts_with($old->getDefault(), 'nextval(');

        $changes = [];
        if ($diff->hasTypeChanged()) {
            $changes[] = sprintf('el tipo (%s → %s)', $old->getType()::class, $new->getType()::class);
        }
        if ($diff->hasLengthChanged()) {
            $changes[] = sprintf('la longitud (%s → %s)', var_export($old->getLength(), true), var_export($new->getLength(), true));
        }
        if ($diff->hasPrecisionChanged() || $diff->hasScaleChanged()) {
            $changes[] = 'la precisión';
        }
        if ($diff->hasUnsignedChanged() && $this->unsignedMatters) {
            $changes[] = 'el signo';
        }
        if ($diff->hasFixedChanged()) {
            $changes[] = 'la longitud fija';
        }
        if ($diff->hasNotNullChanged()) {
            $changes[] = $new->getNotnull() ? 'admite nulos en las migraciones' : 'admite nulos en el mapeo';
        }
        if ($diff->hasDefaultChanged() && !$serialVsIdentity) {
            $changes[] = sprintf('el valor por defecto (%s → %s)', var_export($old->getDefault(), true), var_export($new->getDefault(), true));
        }
        if ($diff->hasAutoIncrementChanged() && !$serialVsIdentity) {
            $changes[] = 'el autonumérico';
        }
        // El ORM añade `version => false` a las columnas que no son de versión, y la introspección de MySQL `charset`/`collation`
        // nulos a las que no son de texto: ninguno de los dos cambia la columna.
        $platformOptions = static fn (array $options): array => array_filter(array_diff_key($options, ['version' => true]), static fn (mixed $value): bool => $value !== null);
        if ($platformOptions($old->getPlatformOptions()) != $platformOptions($new->getPlatformOptions())) {
            $changes[] = sprintf('las opciones de la plataforma (%s → %s)', json_encode($old->getPlatformOptions()), json_encode($new->getPlatformOptions()));
        }

        return $changes;
    }

    /** @param array<string, mixed> $options */
    private function onDelete(array $options): string
    {
        $onDelete = $options['onDelete'] ?? null;

        return \is_string($onDelete) ? 'ON DELETE ' . $onDelete : '';
    }
}
