<?php

declare(strict_types=1);

namespace App\Tests\Integration\Service\Backup;

use App\Service\Backup\DatabaseTables;
use App\Service\Backup\SchemaMigrator;
use Doctrine\DBAL\Connection;
use Doctrine\Migrations\DependencyFactory;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/** Las migraciones que trae la aplicación se leen una sola vez, aunque el listado de copias pregunte por cada copia. */
class SchemaMigratorTest extends KernelTestCase
{
    /** Un SchemaMigrator que cuenta cuántas veces se lee de verdad la lista de migraciones. */
    private function countingMigrator(): SchemaMigrator
    {
        /** @var Connection $connection */
        $connection = self::getContainer()->get('doctrine.dbal.default_connection');
        /** @var DependencyFactory $factory */
        $factory = self::getContainer()->get('doctrine.migrations.dependency_factory');

        return new class($connection, new DatabaseTables($connection), $factory) extends SchemaMigrator {
            public int $reads = 0;

            protected function loadAvailable(): array
            {
                ++$this->reads;

                return parent::loadAvailable();
            }
        };
    }

    public function testTheAvailableMigrationsAreReadOnlyOnce(): void
    {
        self::bootKernel();
        $migrator = $this->countingMigrator();

        $latest = $migrator->latest();
        for ($copy = 0; $copy < 50; ++$copy) {
            self::assertTrue($migrator->isKnown($latest));
            self::assertFalse($migrator->isKnown('DoctrineMigrations\Version29990101000000'));
        }

        self::assertSame($latest, $migrator->latest());
        self::assertSame(1, $migrator->reads, 'El listado de copias no debe volver a cargar todas las migraciones por cada copia.');
    }

    public function testItKnowsTheFirstAndTheLastMigration(): void
    {
        self::bootKernel();
        $migrator = $this->countingMigrator();

        self::assertTrue($migrator->isKnown('DoctrineMigrations\Version20260101000000'));
        self::assertTrue($migrator->isKnown($migrator->latest()));
        self::assertFalse($migrator->isKnown(''));
    }
}
