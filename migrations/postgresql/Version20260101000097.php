<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20260101000097 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Sustituciones entre docentes de un curso: tabla teacher_substitution (PostgreSQL)';
    }

    public function up(Schema $schema): void
    {
        $this->abortIf(!$this->connection->getDatabasePlatform() instanceof PostgreSQLPlatform, 'Esta migración sólo puede ejecutarse en PostgreSQL.');

        $this->addSql(<<<'SQL'
            CREATE TABLE teacher_substitution (
                id               UUID NOT NULL,
                academic_year_id UUID NOT NULL,
                replaced_id      UUID NOT NULL,
                substitute_id    UUID NOT NULL,
                starts_on        DATE NOT NULL,
                ended_on         DATE DEFAULT NULL,
                inherited        JSON NOT NULL,
                created_by_id    UUID DEFAULT NULL,
                created_at       TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL,
                ended_by_id      UUID DEFAULT NULL,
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
        $this->abortIf(!$this->connection->getDatabasePlatform() instanceof PostgreSQLPlatform, 'Esta migración sólo puede ejecutarse en PostgreSQL.');

        $this->addSql('DROP TABLE teacher_substitution');
    }
}
