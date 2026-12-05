<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * El encabezado (con y sin logotipos) y el pie de fábrica de los documentos dejan de guardarse en la base de datos: su valor por
 * defecto queda vacío y la aplicación compone el de fábrica con los textos traducidos (PdfHeaderBuilder::defaultFor, claves
 * «pdf.layout.*»). Ese de fábrica dice abajo «Curso 2025-2026» y «Página X de Y», sin la fecha (la de generación ya la dice el pie).
 * Lo que un centro o la plataforma hayan escrito se queda como está.
 */
final class Version20260101000090 extends AbstractMigration
{
    /** Los valores por defecto que dejó la migración 089, para down(). */
    private const array OLD = [
        'reports.document_header_logos' => '<table style="width: 100%; border-collapse: collapse"><tbody><tr><td rowspan="3" data-colwidth="360" style="border: 1px solid #555555; padding: 4px; text-align: center; vertical-align: middle"><p style="text-align: center">{logo}</p></td><td colspan="3" data-colwidth="400,300,284" style="border: 1px solid #555555; padding: 4px; text-align: center; vertical-align: middle; background-color: #e8ebf4"><p style="text-align: center"><strong>{centre_name} - {city}</strong></p></td><td rowspan="3" data-colwidth="360" style="border: 1px solid #555555; padding: 4px; text-align: center; vertical-align: middle"><p style="text-align: center">{logo2}</p></td></tr><tr><td colspan="3" style="border: 1px solid #555555; padding: 4px; text-align: center"><p style="text-align: center"><strong>{title}</strong></p></td></tr><tr><td style="border: 1px solid #555555; padding: 4px; text-align: center"><p style="text-align: center">{academic_year}</p></td><td style="border: 1px solid #555555; padding: 4px; text-align: center"><p style="text-align: center">{current_date}</p></td><td style="border: 1px solid #555555; padding: 4px; text-align: center"><p style="text-align: center">Página {page} de {pages}</p></td></tr></tbody></table>',
        'reports.document_header'       => '<table style="width: 100%; border-collapse: collapse"><tbody><tr><td colspan="3" data-colwidth="400,300,284" style="border: 1px solid #555555; padding: 4px; text-align: center; vertical-align: middle; background-color: #e8ebf4"><p style="text-align: center"><strong>{centre_name} - {city}</strong></p></td></tr><tr><td colspan="3" style="border: 1px solid #555555; padding: 4px; text-align: center"><p style="text-align: center"><strong>{title}</strong></p></td></tr><tr><td style="border: 1px solid #555555; padding: 4px; text-align: center"><p style="text-align: center">{academic_year}</p></td><td style="border: 1px solid #555555; padding: 4px; text-align: center"><p style="text-align: center">{current_date}</p></td><td style="border: 1px solid #555555; padding: 4px; text-align: center"><p style="text-align: center">Página {page} de {pages}</p></td></tr></tbody></table>',
        'reports.document_footer'       => '<p><span style="color: #6b7280">Generado con GestConv+ el {current_date} a las {current_time}</span></p>',
    ];

    public function getDescription(): string
    {
        return 'Encabezado y pie de fábrica de los documentos compuestos con textos traducidos, con «Curso» y la página y sin la fecha (MySQL / MariaDB)';
    }

    public function up(Schema $schema): void
    {
        $this->abortIf(!$this->connection->getDatabasePlatform() instanceof AbstractMySQLPlatform, 'Esta migración sólo puede ejecutarse en MySQL / MariaDB.');

        foreach (array_keys(self::OLD) as $key) {
            $this->addSql("UPDATE setting_definition SET default_value = '' WHERE `key` = ?", [$key]);
        }
    }

    public function down(Schema $schema): void
    {
        $this->abortIf(!$this->connection->getDatabasePlatform() instanceof AbstractMySQLPlatform, 'Esta migración sólo puede ejecutarse en MySQL / MariaDB.');

        foreach (self::OLD as $key => $default) {
            $this->addSql('UPDATE setting_definition SET default_value = ? WHERE `key` = ?', [$default, $key]);
        }
    }
}
