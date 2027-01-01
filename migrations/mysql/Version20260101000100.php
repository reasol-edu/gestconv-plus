<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use App\Migration\SubstitutionChainConverter;
use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;
use Symfony\Component\Uid\Uuid;

final class Version20260101000100 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Sustituciones: de una cadena a una pila por plaza (convierte las encadenadas y quita la columna teacher_substitution.lost) (MySQL / MariaDB)';
    }

    public function up(Schema $schema): void
    {
        $this->abortIf(!$this->connection->getDatabasePlatform() instanceof AbstractMySQLPlatform, 'Esta migración sólo puede ejecutarse en MySQL o MariaDB.');

        $rows = array_map(
            static fn (array $row): array => ['inherited' => json_decode($row['inherited'], true, flags: JSON_THROW_ON_ERROR)] + $row,
            $this->connection->fetchAllAssociative('SELECT id, academic_year_id, replaced_id, substitute_id, starts_on, ended_on, inherited, created_by_id, created_at, ended_by_id FROM teacher_substitution ORDER BY id'),
        );
        $changes = SubstitutionChainConverter::convert($rows, static fn (): string => Uuid::v7()->toBinary());

        foreach ($changes['delete'] as $id) {
            $this->addSql('DELETE FROM teacher_substitution WHERE id = ?', [$id]);
        }
        foreach ($changes['update'] as $row) {
            $this->addSql('UPDATE teacher_substitution SET inherited = ? WHERE id = ?', [json_encode($row['inherited'], JSON_THROW_ON_ERROR), $row['id']]);
        }
        foreach ($changes['insert'] as $row) {
            $this->addSql(
                'INSERT INTO teacher_substitution (id, academic_year_id, replaced_id, substitute_id, starts_on, ended_on, inherited, created_by_id, created_at, ended_by_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [$row['id'], $row['academic_year_id'], $row['replaced_id'], $row['substitute_id'], $row['starts_on'], $row['ended_on'], json_encode($row['inherited'], JSON_THROW_ON_ERROR), $row['created_by_id'], $row['created_at'], $row['ended_by_id']],
            );
        }

        $this->addSql('ALTER TABLE teacher_substitution DROP COLUMN lost');
    }

    public function down(Schema $schema): void
    {
        $this->abortIf(!$this->connection->getDatabasePlatform() instanceof AbstractMySQLPlatform, 'Esta migración sólo puede ejecutarse en MySQL o MariaDB.');

        // Las cadenas no se rehacen: cada sustituto/a se queda sustituyendo al titular.
        $this->addSql('ALTER TABLE teacher_substitution ADD COLUMN lost JSON DEFAULT NULL');
    }
}
