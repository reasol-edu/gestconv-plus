<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Platforms\SqlitePlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20260101000094 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Destinos de expulsión: marca en los puestos de guardia, destino en partes y medidas de sanción y visitas del alumnado (student_referral) (SQLite)';
    }

    public function up(Schema $schema): void
    {
        $this->abortIf(!$this->connection->getDatabasePlatform() instanceof SqlitePlatform, 'Esta migración sólo puede ejecutarse en SQLite.');

        $this->addSql('ALTER TABLE guard_post ADD COLUMN accepts_referrals INTEGER NOT NULL DEFAULT 0');
        // El puesto que la 1.43.0 sembró en los centros nuevos ya pasa a ser un destino de expulsión.
        $this->addSql("UPDATE guard_post SET accepts_referrals = 1 WHERE LOWER(name) = 'aula de convivencia'");

        $this->addSql('ALTER TABLE sanction_measure ADD COLUMN referral_post_id CHAR(36) DEFAULT NULL REFERENCES guard_post (id) ON DELETE RESTRICT');
        $this->addSql('CREATE INDEX idx_sanction_measure_referral_post ON sanction_measure (referral_post_id)');
        $this->addSql('ALTER TABLE incident_report ADD COLUMN referral_post_id CHAR(36) DEFAULT NULL REFERENCES guard_post (id) ON DELETE RESTRICT');
        $this->addSql('CREATE INDEX idx_incident_report_referral_post ON incident_report (referral_post_id)');

        $this->addSql(<<<'SQL'
            CREATE TABLE student_referral (
                id                 CHAR(36)    NOT NULL,
                academic_year_id   CHAR(36)    NOT NULL,
                student_id         CHAR(36)    NOT NULL,
                group_id           CHAR(36)    NOT NULL,
                referral_post_id   CHAR(36)    NOT NULL,
                date               DATE        NOT NULL,
                incident_report_id CHAR(36)    DEFAULT NULL,
                sanction_id        CHAR(36)    DEFAULT NULL,
                status             VARCHAR(10) NOT NULL,
                arrived_at         DATETIME    DEFAULT NULL,
                left_at            DATETIME    DEFAULT NULL,
                auto_closed_at     DATETIME    DEFAULT NULL,
                tasks_done         VARCHAR(10) DEFAULT NULL,
                observations       CLOB        DEFAULT NULL,
                attended_by_id     CHAR(36)    DEFAULT NULL,
                created_by_id      CHAR(36)    DEFAULT NULL,
                created_at         DATETIME    NOT NULL,
                PRIMARY KEY (id),
                CONSTRAINT fk_student_referral_year     FOREIGN KEY (academic_year_id)   REFERENCES academic_year (id),
                CONSTRAINT fk_student_referral_student  FOREIGN KEY (student_id)         REFERENCES student (id),
                CONSTRAINT fk_student_referral_group    FOREIGN KEY (group_id)           REFERENCES "group" (id),
                CONSTRAINT fk_student_referral_post     FOREIGN KEY (referral_post_id)   REFERENCES guard_post (id) ON DELETE RESTRICT,
                CONSTRAINT fk_student_referral_report   FOREIGN KEY (incident_report_id) REFERENCES incident_report (id) ON DELETE SET NULL,
                CONSTRAINT fk_student_referral_sanction FOREIGN KEY (sanction_id)        REFERENCES sanction (id) ON DELETE SET NULL,
                CONSTRAINT fk_student_referral_attended FOREIGN KEY (attended_by_id)     REFERENCES teacher (id) ON DELETE SET NULL,
                CONSTRAINT fk_student_referral_creator  FOREIGN KEY (created_by_id)      REFERENCES teacher (id) ON DELETE SET NULL
            )
        SQL);
        $this->addSql('CREATE UNIQUE INDEX uniq_student_referral_report ON student_referral (incident_report_id)');
        $this->addSql('CREATE UNIQUE INDEX uniq_student_referral_sanction_date ON student_referral (sanction_id, date)');
        $this->addSql('CREATE INDEX idx_student_referral_post_date ON student_referral (referral_post_id, date)');
        $this->addSql('CREATE INDEX idx_student_referral_student ON student_referral (student_id)');
        $this->addSql('CREATE INDEX idx_student_referral_year ON student_referral (academic_year_id)');
        $this->addSql('CREATE INDEX idx_student_referral_group ON student_referral (group_id)');
    }

    public function down(Schema $schema): void
    {
        $this->abortIf(!$this->connection->getDatabasePlatform() instanceof SqlitePlatform, 'Esta migración sólo puede ejecutarse en SQLite.');

        $this->addSql('DROP TABLE student_referral');
        $this->addSql('DROP INDEX idx_incident_report_referral_post');
        $this->addSql('ALTER TABLE incident_report DROP COLUMN referral_post_id');
        $this->addSql('DROP INDEX idx_sanction_measure_referral_post');
        $this->addSql('ALTER TABLE sanction_measure DROP COLUMN referral_post_id');
        $this->addSql('ALTER TABLE guard_post DROP COLUMN accepts_referrals');
    }
}
