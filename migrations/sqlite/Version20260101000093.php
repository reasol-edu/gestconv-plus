<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Platforms\SqlitePlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20260101000093 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Registro de guardias: coberturas de un tramo y día (guard_coverage), minutos de cada docente (guard_shift) e historial (guard_log_entry) (SQLite)';
    }

    public function up(Schema $schema): void
    {
        $this->abortIf(!$this->connection->getDatabasePlatform() instanceof SqlitePlatform, 'Esta migración sólo puede ejecutarse en SQLite.');

        $this->addSql(<<<'SQL'
            CREATE TABLE guard_coverage (
                id                CHAR(36)     NOT NULL,
                time_slot_id      CHAR(36)     NOT NULL,
                date              DATE         NOT NULL,
                kind              VARCHAR(8)   NOT NULL,
                guard_post_id     CHAR(36)     DEFAULT NULL,
                activity_id       CHAR(36)     DEFAULT NULL,
                absent_teacher_id CHAR(36)     DEFAULT NULL,
                absent_label      VARCHAR(255) DEFAULT NULL,
                groups_label      VARCHAR(255) DEFAULT NULL,
                classroom         VARCHAR(100) DEFAULT NULL,
                note              CLOB         DEFAULT NULL,
                created_by_id     CHAR(36)     DEFAULT NULL,
                created_at        DATETIME     NOT NULL,
                PRIMARY KEY (id),
                CONSTRAINT fk_guard_coverage_slot    FOREIGN KEY (time_slot_id)      REFERENCES time_slot (id)  ON DELETE CASCADE,
                CONSTRAINT fk_guard_coverage_post    FOREIGN KEY (guard_post_id)     REFERENCES guard_post (id) ON DELETE RESTRICT,
                CONSTRAINT fk_guard_coverage_act     FOREIGN KEY (activity_id)       REFERENCES activity (id)   ON DELETE SET NULL,
                CONSTRAINT fk_guard_coverage_absent  FOREIGN KEY (absent_teacher_id) REFERENCES teacher (id)    ON DELETE SET NULL,
                CONSTRAINT fk_guard_coverage_creator FOREIGN KEY (created_by_id)     REFERENCES teacher (id)    ON DELETE SET NULL
            )
        SQL);
        $this->addSql('CREATE UNIQUE INDEX uniq_guard_coverage_post ON guard_coverage (time_slot_id, date, guard_post_id)');
        $this->addSql('CREATE UNIQUE INDEX uniq_guard_coverage_activity ON guard_coverage (activity_id)');
        $this->addSql('CREATE INDEX idx_guard_coverage_slot_date ON guard_coverage (time_slot_id, date)');
        $this->addSql('CREATE INDEX idx_guard_coverage_post ON guard_coverage (guard_post_id)');

        $this->addSql(<<<'SQL'
            CREATE TABLE guard_shift (
                id            CHAR(36)  NOT NULL,
                coverage_id   CHAR(36)  NOT NULL,
                teacher_id    CHAR(36)  NOT NULL,
                minutes       INTEGER   NOT NULL,
                reinforcement INTEGER   NOT NULL DEFAULT 0,
                assigned_by_id CHAR(36) DEFAULT NULL,
                created_at    DATETIME  NOT NULL,
                updated_by_id CHAR(36)  DEFAULT NULL,
                updated_at    DATETIME  DEFAULT NULL,
                PRIMARY KEY (id),
                CONSTRAINT fk_guard_shift_coverage FOREIGN KEY (coverage_id)    REFERENCES guard_coverage (id) ON DELETE CASCADE,
                CONSTRAINT fk_guard_shift_teacher  FOREIGN KEY (teacher_id)     REFERENCES teacher (id)        ON DELETE CASCADE,
                CONSTRAINT fk_guard_shift_assigner FOREIGN KEY (assigned_by_id) REFERENCES teacher (id)        ON DELETE SET NULL,
                CONSTRAINT fk_guard_shift_updater  FOREIGN KEY (updated_by_id)  REFERENCES teacher (id)        ON DELETE SET NULL
            )
        SQL);
        $this->addSql('CREATE UNIQUE INDEX uniq_guard_shift_coverage_teacher ON guard_shift (coverage_id, teacher_id)');
        $this->addSql('CREATE INDEX idx_guard_shift_teacher ON guard_shift (teacher_id)');

        $this->addSql(<<<'SQL'
            CREATE TABLE guard_log_entry (
                id           CHAR(36)     NOT NULL,
                time_slot_id CHAR(36)     NOT NULL,
                date         DATE         NOT NULL,
                actor_id     CHAR(36)     DEFAULT NULL,
                actor_name   VARCHAR(255) NOT NULL,
                action       VARCHAR(40)  NOT NULL,
                data         CLOB         NOT NULL,
                created_at   DATETIME     NOT NULL,
                PRIMARY KEY (id),
                CONSTRAINT fk_guard_log_slot  FOREIGN KEY (time_slot_id) REFERENCES time_slot (id) ON DELETE CASCADE,
                CONSTRAINT fk_guard_log_actor FOREIGN KEY (actor_id)     REFERENCES teacher (id)   ON DELETE SET NULL
            )
        SQL);
        $this->addSql('CREATE INDEX idx_guard_log_slot_date ON guard_log_entry (time_slot_id, date)');
    }

    public function down(Schema $schema): void
    {
        $this->abortIf(!$this->connection->getDatabasePlatform() instanceof SqlitePlatform, 'Esta migración sólo puede ejecutarse en SQLite.');

        $this->addSql('DROP TABLE guard_log_entry');
        $this->addSql('DROP TABLE guard_shift');
        $this->addSql('DROP TABLE guard_coverage');
    }
}
