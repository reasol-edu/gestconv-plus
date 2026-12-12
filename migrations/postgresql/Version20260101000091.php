<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\ParameterType;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20260101000091 extends AbstractMigration
{
    /** Los ajustes de la alerta de reincidencia de partes: clave, tipo, valor por defecto, ámbitos (global, centro, docente), mínimo, máximo, categoría, orden de la categoría, posición y opciones. */
    private const array SETTINGS = [
        ['notifications.repeat_reports_threshold', 'integer', '0', true, true, false, 0, 50, 'settings.category.notifications', 40, 70, null],
        ['notifications.repeat_reports_days', 'integer', '30', true, true, false, 1, 365, 'settings.category.notifications', 40, 80, null],
        ['notifications.email_repeat_reports', 'choice', 'none', true, true, false, null, null, 'settings.category.email_alerts', 50, 140, 'none,group_tutor,admin,both'],
        ['notifications.receive_repeat_reports', 'boolean', 'true', true, true, true, null, null, 'settings.category.email_receive_reports', 52, 1000, null],
    ];

    public function getDescription(): string
    {
        return 'Ajustes de la alerta de reincidencia de partes: umbral, días, destinatarios y «recibir este aviso» (PostgreSQL)';
    }

    public function up(Schema $schema): void
    {
        $this->abortIf(!$this->connection->getDatabasePlatform() instanceof PostgreSQLPlatform, 'Esta migración sólo puede ejecutarse en PostgreSQL.');

        foreach (self::SETTINGS as [$key, $type, $default, $global, $centre, $teacher, $min, $max, $category, $order, $position, $choices]) {
            $this->addSql(
                'INSERT INTO setting_definition (id, key, type, default_value, global_scope, centre_scope, teacher_scope, min_value, max_value, choices, category, category_order, position) VALUES (gen_random_uuid(), ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [$key, $type, $default, $global, $centre, $teacher, $min, $max, $choices, $category, $order, $position],
                [3 => ParameterType::BOOLEAN, 4 => ParameterType::BOOLEAN, 5 => ParameterType::BOOLEAN],
            );
        }
    }

    public function down(Schema $schema): void
    {
        $this->abortIf(!$this->connection->getDatabasePlatform() instanceof PostgreSQLPlatform, 'Esta migración sólo puede ejecutarse en PostgreSQL.');

        foreach (self::SETTINGS as [$key]) {
            foreach (['global_setting_value', 'centre_setting_value', 'teacher_setting_value'] as $table) {
                $this->addSql("DELETE FROM $table WHERE definition_id IN (SELECT id FROM setting_definition WHERE key = '$key')");
            }
            $this->addSql("DELETE FROM setting_definition WHERE key = '$key'");
        }
    }
}
