<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Platforms\SqlitePlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Alinea la base de datos con el mapeo de las entidades: quita un índice repetido (el único de global_setting_value ya cubre
 * definition_id). En SQLite el curso de un grupo ya era obligatorio desde la migración 029.
 */
final class Version20260101000087 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Esquema alineado con el mapeo: índice repetido de ajustes globales (SQLite)';
    }

    public function up(Schema $schema): void
    {
        $this->abortIf(
            !$this->connection->getDatabasePlatform() instanceof SqlitePlatform,
            'Esta migración sólo puede ejecutarse en SQLite.'
        );

        $this->addSql('DROP INDEX IF EXISTS IDX_gsv_definition');
    }

    public function down(Schema $schema): void
    {
        $this->abortIf(
            !$this->connection->getDatabasePlatform() instanceof SqlitePlatform,
            'Esta migración sólo puede ejecutarse en SQLite.'
        );

        $this->addSql('CREATE INDEX IDX_gsv_definition ON global_setting_value (definition_id)');
    }
}
