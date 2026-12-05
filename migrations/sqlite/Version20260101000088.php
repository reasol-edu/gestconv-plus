<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Platforms\SqlitePlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;
use Symfony\Component\Uid\Uuid;

/** Verificación en dos pasos, opcional: secreto, fecha de activación y códigos de recuperación del docente, y el ajuste security.two_factor, desactivado. */
final class Version20260101000088 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Verificación en dos pasos opcional: columnas totp_secret, totp_enabled_at y backup_codes de teacher, ajuste security.two_factor (SQLite)';
    }

    public function up(Schema $schema): void
    {
        $this->abortIf(
            !$this->connection->getDatabasePlatform() instanceof SqlitePlatform,
            'Esta migración sólo puede ejecutarse en SQLite.'
        );

        $this->addSql('ALTER TABLE teacher ADD COLUMN totp_secret VARCHAR(128) DEFAULT NULL');
        $this->addSql('ALTER TABLE teacher ADD COLUMN totp_enabled_at DATETIME DEFAULT NULL');
        $this->addSql('ALTER TABLE teacher ADD COLUMN backup_codes CLOB DEFAULT NULL');

        // El id va como parámetro con los 16 bytes del UUID, que es como los envía Doctrine en SQLite (ver la migración 050).
        $this->addSql(
            "INSERT INTO setting_definition (id, key, type, default_value, global_scope, centre_scope, teacher_scope, min_value, max_value, choices, category, category_order, position) VALUES (?, 'security.two_factor', 'choice', 'off', 1, 0, 0, NULL, NULL, 'off,optional,required_admins', 'settings.category.security', 8, 20)",
            [Uuid::v4()->toBinary()]
        );
    }

    public function down(Schema $schema): void
    {
        $this->abortIf(
            !$this->connection->getDatabasePlatform() instanceof SqlitePlatform,
            'Esta migración sólo puede ejecutarse en SQLite.'
        );

        foreach (['global_setting_value', 'centre_setting_value', 'teacher_setting_value'] as $table) {
            $this->addSql("DELETE FROM {$table} WHERE definition_id IN (SELECT id FROM setting_definition WHERE key = 'security.two_factor')");
        }
        $this->addSql("DELETE FROM setting_definition WHERE key = 'security.two_factor'");
        $this->addSql('ALTER TABLE teacher DROP COLUMN totp_secret');
        $this->addSql('ALTER TABLE teacher DROP COLUMN totp_enabled_at');
        $this->addSql('ALTER TABLE teacher DROP COLUMN backup_codes');
    }
}
