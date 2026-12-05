<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Platforms\SqlitePlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;
use Symfony\Component\Uid\Uuid;

/**
 * Un solo encabezado, pie y texto final para todos los informes PDF, y los logotipos del centro y de la administración educativa.
 *
 * Sustituye a los ~45 ajustes por tipo de informe (encabezado izquierdo/derecho y margen de diez informes, y el pie de contenido de
 * cinco) por: «reports.document_header_logos» y «reports.document_header» (tablas; el primero se usa si hay algún logotipo),
 * «reports.document_footer», «reports.document_header_margin», «reports.document_closing», «centre.logo» y
 * «centre.education_authority_logo».
 *
 * Lo personalizado en el informe de partes pasa a los ajustes únicos, en el mismo nivel (plataforma o centro) y con su candado: su
 * encabezado izquierdo y derecho, como una tabla de dos columnas sin bordes en el encabezado sin logotipos (con «Página X de Y», que
 * el pie ya no lleva); su margen; y su pie de contenido, como texto final. Lo personalizado en los demás informes se pierde.
 *
 * Los ids nuevos van como parámetro con los 16 bytes del UUID, que es como los envía Doctrine en SQLite (ver la migración 050).
 */
final class Version20260101000089 extends AbstractMigration
{
    private const array TYPES = ['incident', 'sanction', 'group_stats', 'exit_stats', 'issue_stats', 'analytics', 'guard_duty', 'school_event', 'issue', 'student'];

    private const array FOOTER_TYPES = ['incident', 'sanction', 'school_event', 'issue', 'student'];

    private const string HEADER_LOGOS = '<table style="width: 100%; border-collapse: collapse"><tbody><tr><td rowspan="3" data-colwidth="360" style="border: 1px solid #555555; padding: 4px; text-align: center; vertical-align: middle"><p style="text-align: center">{logo}</p></td><td colspan="3" data-colwidth="400,300,284" style="border: 1px solid #555555; padding: 4px; text-align: center; vertical-align: middle; background-color: #e8ebf4"><p style="text-align: center"><strong>{centre_name} - {city}</strong></p></td><td rowspan="3" data-colwidth="360" style="border: 1px solid #555555; padding: 4px; text-align: center; vertical-align: middle"><p style="text-align: center">{logo2}</p></td></tr><tr><td colspan="3" style="border: 1px solid #555555; padding: 4px; text-align: center"><p style="text-align: center"><strong>{title}</strong></p></td></tr><tr><td style="border: 1px solid #555555; padding: 4px; text-align: center"><p style="text-align: center">Curso {academic_year}</p></td><td style="border: 1px solid #555555; padding: 4px; text-align: center"><p style="text-align: center">{current_date}</p></td><td style="border: 1px solid #555555; padding: 4px; text-align: center"><p style="text-align: center">Página {page} de {pages}</p></td></tr></tbody></table>';

    private const string HEADER = '<table style="width: 100%; border-collapse: collapse"><tbody><tr><td colspan="3" data-colwidth="400,300,284" style="border: 1px solid #555555; padding: 4px; text-align: center; vertical-align: middle; background-color: #e8ebf4"><p style="text-align: center"><strong>{centre_name} - {city}</strong></p></td></tr><tr><td colspan="3" style="border: 1px solid #555555; padding: 4px; text-align: center"><p style="text-align: center"><strong>{title}</strong></p></td></tr><tr><td style="border: 1px solid #555555; padding: 4px; text-align: center"><p style="text-align: center">Curso {academic_year}</p></td><td style="border: 1px solid #555555; padding: 4px; text-align: center"><p style="text-align: center">{current_date}</p></td><td style="border: 1px solid #555555; padding: 4px; text-align: center"><p style="text-align: center">Página {page} de {pages}</p></td></tr></tbody></table>';

    private const string FOOTER = '<p><span style="color: #6b7280">Generado con GestConv+ el {current_date} a las {current_time}</span></p>';

    private const string CLOSING = '<p>En {city} a {current_day} de {current_month_name} de {current_year}</p>';

    public function getDescription(): string
    {
        return 'Encabezado, pie y texto final únicos para todos los informes PDF, y logotipos del centro y de la administración educativa (SQLite)';
    }

    public function up(Schema $schema): void
    {
        $this->abortIf(
            !$this->connection->getDatabasePlatform() instanceof SqlitePlatform,
            'Esta migración sólo puede ejecutarse en SQLite.'
        );

        // 1. Lo personalizado en los partes, antes de borrarlo.
        $carry = $this->carriedOver();

        // 2. Fuera los ajustes por tipo de informe (primero sus valores en los tres niveles).
        $in = "'" . implode("', '", self::oldKeys()) . "'";
        foreach (['global_setting_value', 'centre_setting_value', 'teacher_setting_value'] as $table) {
            $this->addSql("DELETE FROM {$table} WHERE definition_id IN (SELECT id FROM setting_definition WHERE key IN ({$in}))");
        }
        $this->addSql("DELETE FROM setting_definition WHERE key IN ({$in})");

        // 3. Los ajustes únicos.
        $definitions = [
            ['centre.logo', 'image', '', null, 200, 1],
            ['centre.education_authority_logo', 'image', '', null, 200, 2],
            ['reports.document_header_logos', 'layout', self::HEADER_LOGOS, 0, 100000, 3],
            ['reports.document_header', 'layout', self::HEADER, 0, 100000, 4],
            ['reports.document_footer', 'layout', self::FOOTER, 0, 100000, 5],
            ['reports.document_header_margin', 'integer', '22', 10, 80, 6],
            ['reports.document_closing', 'richtext', self::CLOSING, 0, 5000, 7],
        ];
        foreach ($definitions as [$key, $type, $default, $min, $max, $position]) {
            $this->addSql(
                "INSERT INTO setting_definition (id, key, type, default_value, global_scope, centre_scope, teacher_scope, min_value, max_value, choices, category, category_order, position) VALUES (?, ?, ?, ?, 1, 1, 0, ?, ?, NULL, 'settings.category.reports', 60, ?)",
                [Uuid::v4()->toBinary(), $key, $type, $default, $min, $max, $position],
            );
        }

        // 4. Lo personalizado, en los ajustes únicos y en el mismo nivel.
        foreach ($carry as ['centre' => $centre, 'key' => $key, 'value' => $value, 'locked' => $locked]) {
            if ($centre === null) {
                $this->addSql(
                    'INSERT INTO global_setting_value (id, definition_id, value, locked, file_id) VALUES (?, (SELECT id FROM setting_definition WHERE key = ?), ?, ?, NULL)',
                    [Uuid::v4()->toBinary(), $key, $value, $locked ? 1 : 0],
                );
            } else {
                $this->addSql(
                    'INSERT INTO centre_setting_value (id, definition_id, centre_id, value, locked, file_id) VALUES (?, (SELECT id FROM setting_definition WHERE key = ?), ?, ?, ?, NULL)',
                    [Uuid::v4()->toBinary(), $key, $centre, $value, $locked ? 1 : 0],
                );
            }
        }
    }

    public function down(Schema $schema): void
    {
        $this->abortIf(
            !$this->connection->getDatabasePlatform() instanceof SqlitePlatform,
            'Esta migración sólo puede ejecutarse en SQLite.'
        );

        // Solo vuelven los ajustes por tipo con sus valores de fábrica: lo personalizado en los únicos y los logotipos se pierden.
        $new = "'centre.logo', 'centre.education_authority_logo', 'reports.document_header_logos', 'reports.document_header', 'reports.document_footer', 'reports.document_header_margin', 'reports.document_closing'";
        foreach (['global_setting_value', 'centre_setting_value', 'teacher_setting_value'] as $table) {
            $this->addSql("DELETE FROM {$table} WHERE definition_id IN (SELECT id FROM setting_definition WHERE key IN ({$new}))");
        }
        $this->addSql("DELETE FROM setting_definition WHERE key IN ({$new})");

        foreach (self::oldDefinitions() as [$key, $type, $default, $min, $max, $position]) {
            $this->addSql(
                "INSERT INTO setting_definition (id, key, type, default_value, global_scope, centre_scope, teacher_scope, min_value, max_value, choices, category, category_order, position) VALUES (?, ?, ?, ?, 1, 1, 0, ?, ?, NULL, 'settings.category.reports', 60, ?)",
                [Uuid::v4()->toBinary(), $key, $type, $default, $min, $max, $position],
            );
        }
    }

    /** @return list<string> */
    private static function oldKeys(): array
    {
        return array_map(static fn (array $definition): string => $definition[0], self::oldDefinitions());
    }

    /**
     * Los ajustes por tipo de informe, con sus valores de fábrica (para down()).
     *
     * @return list<array{0: string, 1: string, 2: string, 3: int, 4: int, 5: int}>
     */
    private static function oldDefinitions(): array
    {
        $definitions = [];
        $position    = 10;
        foreach (self::TYPES as $type) {
            $definitions[] = ["reports.{$type}_header_left", 'richtext', '<p><strong>{title}</strong></p>', 0, 5000, $position];
            $definitions[] = ["reports.{$type}_header_right", 'richtext', '<p>{centre_name}</p>', 0, 5000, $position + 1];
            $definitions[] = ["reports.{$type}_header_margin", 'integer', '22', 10, 80, $position + 2];
            if (\in_array($type, self::FOOTER_TYPES, true)) {
                $definitions[] = ["reports.{$type}_footer", 'richtext', self::CLOSING, 0, 5000, $position + 3];
            }
            $position += 10;
        }

        return $definitions;
    }

    /**
     * Lo que pasa a los ajustes únicos: por nivel (la plataforma, null, o un centro), el encabezado, el margen y el pie de los partes.
     *
     * @return list<array{centre: ?string, key: string, value: string, locked: bool}>
     */
    private function carriedOver(): array
    {
        $keys = "'reports.incident_header_left', 'reports.incident_header_right', 'reports.incident_header_margin', 'reports.incident_footer'";
        $rows = [
            ...$this->connection->fetchAllAssociative("SELECT NULL AS centre_id, d.key AS setting_key, v.value, v.locked FROM global_setting_value v JOIN setting_definition d ON d.id = v.definition_id WHERE d.key IN ({$keys})"),
            ...$this->connection->fetchAllAssociative("SELECT v.centre_id, d.key AS setting_key, v.value, v.locked FROM centre_setting_value v JOIN setting_definition d ON d.id = v.definition_id WHERE d.key IN ({$keys})"),
        ];

        /** @var array<string, array{centre: ?string, values: array<string, string>, locked: array<string, bool>}> $levels */
        $levels = [];
        foreach ($rows as $row) {
            $centre = $row['centre_id'] === null ? null : (string) $row['centre_id'];
            $level  = $centre === null ? '' : bin2hex($centre);
            $levels[$level] ??= ['centre' => $centre, 'values' => [], 'locked' => []];
            $levels[$level]['values'][(string) $row['setting_key']] = (string) $row['value'];
            $levels[$level]['locked'][(string) $row['setting_key']] = (bool) $row['locked'];
        }

        $carry = [];
        foreach ($levels as ['centre' => $centre, 'values' => $values, 'locked' => $locked]) {
            $left  = $values['reports.incident_header_left'] ?? null;
            $right = $values['reports.incident_header_right'] ?? null;
            if ($left !== null || $right !== null) {
                $carry[] = [
                    'centre' => $centre,
                    'key'    => 'reports.document_header',
                    'value'  => self::twoColumns($left ?? '<p><strong>{title}</strong></p>', $right ?? '<p>{centre_name}</p>'),
                    'locked' => ($locked['reports.incident_header_left'] ?? false) || ($locked['reports.incident_header_right'] ?? false),
                ];
            }
            if (isset($values['reports.incident_header_margin'])) {
                $carry[] = ['centre' => $centre, 'key' => 'reports.document_header_margin', 'value' => $values['reports.incident_header_margin'], 'locked' => $locked['reports.incident_header_margin'] ?? false];
            }
            if (isset($values['reports.incident_footer'])) {
                $carry[] = ['centre' => $centre, 'key' => 'reports.document_closing', 'value' => $values['reports.incident_footer'], 'locked' => $locked['reports.incident_footer'] ?? false];
            }
        }

        return $carry;
    }

    /** El encabezado de antes (un texto a la izquierda y otro a la derecha) como tabla sin bordes, con el número de página a la derecha. */
    private static function twoColumns(string $left, string $right): string
    {
        return '<table style="width: 100%; border-collapse: collapse"><tbody><tr>'
            . '<td style="border: none; padding: 4px; vertical-align: bottom">' . $left . '</td>'
            . '<td style="border: none; padding: 4px; text-align: right; vertical-align: bottom">' . $right . '<p style="text-align: right">Página {page} de {pages}</p></td>'
            . '</tr></tbody></table>';
    }
}
