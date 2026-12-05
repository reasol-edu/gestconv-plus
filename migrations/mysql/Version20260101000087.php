<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Alinea la base de datos con el mapeo de las entidades: quita un índice repetido (el único de global_setting_value ya cubre
 * definition_id), hace obligatorio el curso de un grupo (la migración 029 lo dejó admitiendo nulos aunque la aplicación siempre lo
 * rellena; si hubiera grupos sin curso, se deja como estaba y se avisa) y pasa a LONGTEXT los valores de los ajustes, que el mapeo
 * declara como texto sin límite y aquí eran TEXT (64 KB).
 */
final class Version20260101000087 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Esquema alineado con el mapeo: índice repetido de ajustes globales, curso obligatorio en los grupos y valores de ajustes en LONGTEXT (MySQL / MariaDB)';
    }

    public function up(Schema $schema): void
    {
        $this->abortIf(
            !$this->connection->getDatabasePlatform() instanceof AbstractMySQLPlatform,
            'Esta migración sólo puede ejecutarse en MySQL / MariaDB.'
        );

        $this->addSql('DROP INDEX IDX_gsv_definition ON global_setting_value');

        $orphans = (int) $this->connection->fetchOne('SELECT COUNT(*) FROM `group` WHERE course_id IS NULL');
        $this->warnIf($orphans > 0, sprintf('Hay %d grupo(s) sin curso: la columna `group`.course_id sigue admitiendo nulos.', $orphans));
        if ($orphans === 0) {
            $this->addSql('ALTER TABLE `group` MODIFY course_id BINARY(16) NOT NULL');
        }

        $this->addSql('ALTER TABLE setting_definition MODIFY default_value LONGTEXT NOT NULL');
        $this->addSql('ALTER TABLE global_setting_value MODIFY value LONGTEXT NOT NULL');
        $this->addSql('ALTER TABLE centre_setting_value MODIFY value LONGTEXT NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->abortIf(
            !$this->connection->getDatabasePlatform() instanceof AbstractMySQLPlatform,
            'Esta migración sólo puede ejecutarse en MySQL / MariaDB.'
        );

        $this->addSql('ALTER TABLE centre_setting_value MODIFY value TEXT NOT NULL');
        $this->addSql('ALTER TABLE global_setting_value MODIFY value TEXT NOT NULL');
        $this->addSql('ALTER TABLE setting_definition MODIFY default_value TEXT NOT NULL');
        $this->addSql('ALTER TABLE `group` MODIFY course_id BINARY(16) NULL');
        $this->addSql('CREATE INDEX IDX_gsv_definition ON global_setting_value (definition_id)');
    }
}
