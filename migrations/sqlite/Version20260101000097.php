<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Platforms\SqlitePlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20260101000097 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Sustituciones entre docentes de un curso: tabla teacher_substitution (SQLite)';
    }

    public function up(Schema $schema): void
    {
        $this->abortIf(!$this->connection->getDatabasePlatform() instanceof SqlitePlatform, 'Esta migración sólo puede ejecutarse en SQLite.');

        $this->addSql(<<<'SQL'
            CREATE TABLE teacher_substitution (
                id               CHAR(36) NOT NULL,
                academic_year_id CHAR(36) NOT NULL,
                replaced_id      CHAR(36) NOT NULL,
                substitute_id    CHAR(36) NOT NULL,
                starts_on        DATE NOT NULL,
                ended_on         DATE DEFAULT NULL,
                inherited        CLOB NOT NULL,
                created_by_id    CHAR(36) DEFAULT NULL,
                created_at       DATETIME NOT NULL,
                ended_by_id      CHAR(36) DEFAULT NULL,
                PRIMARY KEY (id),
                CONSTRAINT fk_teacher_substitution_year       FOREIGN KEY (academic_year_id) REFERENCES academic_year (id) ON DELETE CASCADE,
                CONSTRAINT fk_teacher_substitution_replaced   FOREIGN KEY (replaced_id)      REFERENCES teacher (id)       ON DELETE CASCADE,
                CONSTRAINT fk_teacher_substitution_substitute FOREIGN KEY (substitute_id)    REFERENCES teacher (id)       ON DELETE CASCADE,
                CONSTRAINT fk_teacher_substitution_created_by FOREIGN KEY (created_by_id)    REFERENCES teacher (id)       ON DELETE SET NULL,
                CONSTRAINT fk_teacher_substitution_ended_by   FOREIGN KEY (ended_by_id)      REFERENCES teacher (id)       ON DELETE SET NULL
            )
        SQL);
        $this->addSql('CREATE INDEX idx_teacher_substitution_year ON teacher_substitution (academic_year_id)');
        $this->addSql('CREATE INDEX idx_teacher_substitution_replaced ON teacher_substitution (replaced_id)');
        $this->addSql('CREATE INDEX idx_teacher_substitution_substitute ON teacher_substitution (substitute_id)');
        $this->addSql('CREATE INDEX idx_teacher_substitution_created_by ON teacher_substitution (created_by_id)');
        $this->addSql('CREATE INDEX idx_teacher_substitution_ended_by ON teacher_substitution (ended_by_id)');
    }

    public function down(Schema $schema): void
    {
        $this->abortIf(!$this->connection->getDatabasePlatform() instanceof SqlitePlatform, 'Esta migración sólo puede ejecutarse en SQLite.');

        $this->addSql('DROP TABLE teacher_substitution');
    }
}
