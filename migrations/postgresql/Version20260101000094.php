<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20260101000094 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Destinos de expulsión: marca en los puestos de guardia, destino en partes y medidas de sanción y visitas del alumnado (student_referral) (PostgreSQL)';
    }

    public function up(Schema $schema): void
    {
        $this->abortIf(!$this->connection->getDatabasePlatform() instanceof PostgreSQLPlatform, 'Esta migración sólo puede ejecutarse en PostgreSQL.');

        $this->addSql('ALTER TABLE guard_post ADD accepts_referrals BOOLEAN NOT NULL DEFAULT FALSE');
        // El puesto que la 1.43.0 sembró en los centros nuevos ya pasa a ser un destino de expulsión.
        $this->addSql("UPDATE guard_post SET accepts_referrals = TRUE WHERE LOWER(name) = 'aula de convivencia'");

        $this->addSql('ALTER TABLE sanction_measure ADD referral_post_id UUID DEFAULT NULL');
        $this->addSql('CREATE INDEX idx_sanction_measure_referral_post ON sanction_measure (referral_post_id)');
        $this->addSql('ALTER TABLE sanction_measure ADD CONSTRAINT fk_sanction_measure_referral_post FOREIGN KEY (referral_post_id) REFERENCES guard_post (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE incident_report ADD referral_post_id UUID DEFAULT NULL');
        $this->addSql('CREATE INDEX idx_incident_report_referral_post ON incident_report (referral_post_id)');
        $this->addSql('ALTER TABLE incident_report ADD CONSTRAINT fk_incident_report_referral_post FOREIGN KEY (referral_post_id) REFERENCES guard_post (id) ON DELETE RESTRICT');

        $this->addSql(<<<'SQL'
            CREATE TABLE student_referral (
                id                 UUID         NOT NULL,
                academic_year_id   UUID         NOT NULL,
                student_id         UUID         NOT NULL,
                group_id           UUID         NOT NULL,
                referral_post_id   UUID         NOT NULL,
                date               DATE         NOT NULL,
                incident_report_id UUID         DEFAULT NULL,
                sanction_id        UUID         DEFAULT NULL,
                status             VARCHAR(10)  NOT NULL,
                arrived_at         TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL,
                left_at            TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL,
                auto_closed_at     TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL,
                tasks_done         VARCHAR(10)  DEFAULT NULL,
                observations       TEXT         DEFAULT NULL,
                attended_by_id     UUID         DEFAULT NULL,
                created_by_id      UUID         DEFAULT NULL,
                created_at         TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL,
                PRIMARY KEY (id)
            )
        SQL);
        $this->addSql('CREATE UNIQUE INDEX uniq_student_referral_report ON student_referral (incident_report_id)');
        $this->addSql('CREATE UNIQUE INDEX uniq_student_referral_sanction_date ON student_referral (sanction_id, date)');
        $this->addSql('CREATE INDEX idx_student_referral_post_date ON student_referral (referral_post_id, date)');
        $this->addSql('CREATE INDEX idx_student_referral_student ON student_referral (student_id)');
        $this->addSql('CREATE INDEX idx_student_referral_year ON student_referral (academic_year_id)');
        $this->addSql('CREATE INDEX idx_student_referral_group ON student_referral (group_id)');
        $this->addSql('CREATE INDEX idx_student_referral_attended ON student_referral (attended_by_id)');
        $this->addSql('CREATE INDEX idx_student_referral_creator ON student_referral (created_by_id)');
        $this->addSql('ALTER TABLE student_referral ADD CONSTRAINT fk_student_referral_year FOREIGN KEY (academic_year_id) REFERENCES academic_year (id)');
        $this->addSql('ALTER TABLE student_referral ADD CONSTRAINT fk_student_referral_student FOREIGN KEY (student_id) REFERENCES student (id)');
        $this->addSql('ALTER TABLE student_referral ADD CONSTRAINT fk_student_referral_group FOREIGN KEY (group_id) REFERENCES "group" (id)');
        $this->addSql('ALTER TABLE student_referral ADD CONSTRAINT fk_student_referral_post FOREIGN KEY (referral_post_id) REFERENCES guard_post (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE student_referral ADD CONSTRAINT fk_student_referral_report FOREIGN KEY (incident_report_id) REFERENCES incident_report (id) ON DELETE SET NULL');
        $this->addSql('ALTER TABLE student_referral ADD CONSTRAINT fk_student_referral_sanction FOREIGN KEY (sanction_id) REFERENCES sanction (id) ON DELETE SET NULL');
        $this->addSql('ALTER TABLE student_referral ADD CONSTRAINT fk_student_referral_attended FOREIGN KEY (attended_by_id) REFERENCES teacher (id) ON DELETE SET NULL');
        $this->addSql('ALTER TABLE student_referral ADD CONSTRAINT fk_student_referral_creator FOREIGN KEY (created_by_id) REFERENCES teacher (id) ON DELETE SET NULL');
    }

    public function down(Schema $schema): void
    {
        $this->abortIf(!$this->connection->getDatabasePlatform() instanceof PostgreSQLPlatform, 'Esta migración sólo puede ejecutarse en PostgreSQL.');

        $this->addSql('DROP TABLE student_referral');
        $this->addSql('ALTER TABLE incident_report DROP CONSTRAINT fk_incident_report_referral_post');
        $this->addSql('DROP INDEX idx_incident_report_referral_post');
        $this->addSql('ALTER TABLE incident_report DROP referral_post_id');
        $this->addSql('ALTER TABLE sanction_measure DROP CONSTRAINT fk_sanction_measure_referral_post');
        $this->addSql('DROP INDEX idx_sanction_measure_referral_post');
        $this->addSql('ALTER TABLE sanction_measure DROP referral_post_id');
        $this->addSql('ALTER TABLE guard_post DROP accepts_referrals');
    }
}
