<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20260101000091 extends AbstractMigration
{
    /** Los ajustes de la alerta de reincidencia de partes: clave, tipo, valor por defecto, ámbitos (global, centro, docente), mínimo, máximo, categoría, orden de la categoría, posición y opciones. */
    private const array SETTINGS = [
        ['notifications.repeat_reports_threshold', 'integer', '0', 1, 1, 0, 0, 50, 'settings.category.notifications', 40, 70, null],
        ['notifications.repeat_reports_days', 'integer', '30', 1, 1, 0, 1, 365, 'settings.category.notifications', 40, 80, null],
        ['notifications.email_repeat_reports', 'choice', 'none', 1, 1, 0, null, null, 'settings.category.email_alerts', 50, 140, 'none,group_tutor,admin,both'],
        ['notifications.receive_repeat_reports', 'boolean', 'true', 1, 1, 1, null, null, 'settings.category.email_receive_reports', 52, 1000, null],
    ];

    public function getDescription(): string
    {
        return 'Ajustes de la alerta de reincidencia de partes: umbral, días, destinatarios y «recibir este aviso» (MySQL / MariaDB)';
    }

    public function up(Schema $schema): void
    {
        $this->abortIf(!$this->connection->getDatabasePlatform() instanceof AbstractMySQLPlatform, 'Esta migración sólo puede ejecutarse en MySQL o MariaDB.');

        foreach (self::SETTINGS as [$key, $type, $default, $global, $centre, $teacher, $min, $max, $category, $order, $position, $choices]) {
            $this->addSql(
                "INSERT INTO setting_definition (id, `key`, type, default_value, global_scope, centre_scope, teacher_scope, min_value, max_value, choices, category, category_order, position) VALUES (UNHEX(REPLACE(UUID(), '-', '')), ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
                [$key, $type, $default, $global, $centre, $teacher, $min, $max, $choices, $category, $order, $position],
            );
        }
    }

    public function down(Schema $schema): void
    {
        $this->abortIf(!$this->connection->getDatabasePlatform() instanceof AbstractMySQLPlatform, 'Esta migración sólo puede ejecutarse en MySQL o MariaDB.');

        foreach (self::SETTINGS as [$key]) {
            foreach (['global_setting_value', 'centre_setting_value', 'teacher_setting_value'] as $table) {
                $this->addSql("DELETE FROM $table WHERE definition_id IN (SELECT id FROM setting_definition WHERE `key` = '$key')");
            }
            $this->addSql("DELETE FROM setting_definition WHERE `key` = '$key'");
        }
    }
}
