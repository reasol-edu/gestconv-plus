<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Alinea la base de datos con el mapeo de las entidades: quita un índice repetido (el único de global_setting_value ya cubre
 * definition_id) y hace obligatorio el curso de un grupo, que la migración 029 dejó admitiendo nulos aunque la aplicación siempre lo
 * rellena. Si hubiera grupos sin curso (no debería), la columna se deja como estaba y se avisa.
 */
final class Version20260101000087 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Esquema alineado con el mapeo: índice repetido de ajustes globales y curso obligatorio en los grupos (PostgreSQL)';
    }

    public function up(Schema $schema): void
    {
        $this->abortIf(
            !$this->connection->getDatabasePlatform() instanceof PostgreSQLPlatform,
            'Esta migración sólo puede ejecutarse en PostgreSQL.'
        );

        $this->addSql('DROP INDEX IF EXISTS idx_gsv_definition');

        $orphans = (int) $this->connection->fetchOne('SELECT COUNT(*) FROM "group" WHERE course_id IS NULL');
        $this->warnIf($orphans > 0, sprintf('Hay %d grupo(s) sin curso: la columna "group".course_id sigue admitiendo nulos.', $orphans));
        if ($orphans === 0) {
            $this->addSql('ALTER TABLE "group" ALTER course_id SET NOT NULL');
        }
    }

    public function down(Schema $schema): void
    {
        $this->abortIf(
            !$this->connection->getDatabasePlatform() instanceof PostgreSQLPlatform,
            'Esta migración sólo puede ejecutarse en PostgreSQL.'
        );

        $this->addSql('ALTER TABLE "group" ALTER course_id DROP NOT NULL');
        $this->addSql('CREATE INDEX idx_gsv_definition ON global_setting_value (definition_id)');
    }
}
