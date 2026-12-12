<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20260101000094 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Destinos de expulsión: marca en los puestos de guardia, destino en partes y medidas de sanción y visitas del alumnado (student_referral) (MySQL / MariaDB)';
    }

    public function up(Schema $schema): void
    {
        $this->abortIf(!$this->connection->getDatabasePlatform() instanceof AbstractMySQLPlatform, 'Esta migración sólo puede ejecutarse en MySQL o MariaDB.');

        $this->addSql('ALTER TABLE guard_post ADD accepts_referrals TINYINT(1) NOT NULL DEFAULT 0');
        // El puesto que la 1.43.0 sembró en los centros nuevos ya pasa a ser un destino de expulsión.
        $this->addSql("UPDATE guard_post SET accepts_referrals = 1 WHERE LOWER(name) = 'aula de convivencia'");

        $this->addSql('ALTER TABLE sanction_measure ADD referral_post_id BINARY(16) DEFAULT NULL, ADD INDEX idx_sanction_measure_referral_post (referral_post_id), ADD CONSTRAINT fk_sanction_measure_referral_post FOREIGN KEY (referral_post_id) REFERENCES guard_post (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE incident_report ADD referral_post_id BINARY(16) DEFAULT NULL, ADD INDEX idx_incident_report_referral_post (referral_post_id), ADD CONSTRAINT fk_incident_report_referral_post FOREIGN KEY (referral_post_id) REFERENCES guard_post (id) ON DELETE RESTRICT');

        $this->addSql(<<<'SQL'
            CREATE TABLE student_referral (
                id                 BINARY(16)  NOT NULL,
                academic_year_id   BINARY(16)  NOT NULL,
                student_id         BINARY(16)  NOT NULL,
                group_id           BINARY(16)  NOT NULL,
                referral_post_id   BINARY(16)  NOT NULL,
                date               DATE        NOT NULL,
                incident_report_id BINARY(16)  DEFAULT NULL,
                sanction_id        BINARY(16)  DEFAULT NULL,
                status             VARCHAR(10) NOT NULL,
                arrived_at         DATETIME    DEFAULT NULL,
                left_at            DATETIME    DEFAULT NULL,
                auto_closed_at     DATETIME    DEFAULT NULL,
                tasks_done         VARCHAR(10) DEFAULT NULL,
                observations       LONGTEXT    DEFAULT NULL,
                attended_by_id     BINARY(16)  DEFAULT NULL,
                created_by_id      BINARY(16)  DEFAULT NULL,
                created_at         DATETIME    NOT NULL,
                PRIMARY KEY (id),
                UNIQUE INDEX uniq_student_referral_report (incident_report_id),
                UNIQUE INDEX uniq_student_referral_sanction_date (sanction_id, date),
                INDEX idx_student_referral_post_date (referral_post_id, date),
                INDEX idx_student_referral_student (student_id),
                INDEX idx_student_referral_year (academic_year_id),
                INDEX idx_student_referral_group (group_id),
                INDEX idx_student_referral_attended (attended_by_id),
                INDEX idx_student_referral_creator (created_by_id),
                CONSTRAINT fk_student_referral_year     FOREIGN KEY (academic_year_id)   REFERENCES academic_year (id),
                CONSTRAINT fk_student_referral_student  FOREIGN KEY (student_id)         REFERENCES student (id),
                CONSTRAINT fk_student_referral_group    FOREIGN KEY (group_id)           REFERENCES `group` (id),
                CONSTRAINT fk_student_referral_post     FOREIGN KEY (referral_post_id)   REFERENCES guard_post (id) ON DELETE RESTRICT,
                CONSTRAINT fk_student_referral_report   FOREIGN KEY (incident_report_id) REFERENCES incident_report (id) ON DELETE SET NULL,
                CONSTRAINT fk_student_referral_sanction FOREIGN KEY (sanction_id)        REFERENCES sanction (id) ON DELETE SET NULL,
                CONSTRAINT fk_student_referral_attended FOREIGN KEY (attended_by_id)     REFERENCES teacher (id) ON DELETE SET NULL,
                CONSTRAINT fk_student_referral_creator  FOREIGN KEY (created_by_id)      REFERENCES teacher (id) ON DELETE SET NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        SQL);
    }

    public function down(Schema $schema): void
    {
        $this->abortIf(!$this->connection->getDatabasePlatform() instanceof AbstractMySQLPlatform, 'Esta migración sólo puede ejecutarse en MySQL o MariaDB.');

        $this->addSql('DROP TABLE student_referral');
        $this->addSql('ALTER TABLE incident_report DROP FOREIGN KEY fk_incident_report_referral_post');
        $this->addSql('ALTER TABLE incident_report DROP INDEX idx_incident_report_referral_post, DROP referral_post_id');
        $this->addSql('ALTER TABLE sanction_measure DROP FOREIGN KEY fk_sanction_measure_referral_post');
        $this->addSql('ALTER TABLE sanction_measure DROP INDEX idx_sanction_measure_referral_post, DROP referral_post_id');
        $this->addSql('ALTER TABLE guard_post DROP accepts_referrals');
    }
}
