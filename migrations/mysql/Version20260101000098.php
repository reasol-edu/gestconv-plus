<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20260101000098 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Compensación de minutos de guardia: tabla guard_compensation (MySQL / MariaDB)';
    }

    public function up(Schema $schema): void
    {
        $this->abortIf(!$this->connection->getDatabasePlatform() instanceof AbstractMySQLPlatform, 'Esta migración sólo puede ejecutarse en MySQL o MariaDB.');

        $this->addSql(<<<'SQL'
            CREATE TABLE guard_compensation (
                id              BINARY(16) NOT NULL,
                time_slot_id    BINARY(16) NOT NULL,
                teacher_id      BINARY(16) NOT NULL,
                date            DATE NOT NULL,
                minutes         JSON NOT NULL,
                reason          LONGTEXT NOT NULL,
                created_by_id   BINARY(16) DEFAULT NULL,
                created_by_name VARCHAR(255) NOT NULL,
                created_at      DATETIME NOT NULL,
                cancelled_at    DATETIME DEFAULT NULL,
                PRIMARY KEY (id),
                CONSTRAINT fk_guard_compensation_slot       FOREIGN KEY (time_slot_id)  REFERENCES time_slot (id) ON DELETE CASCADE,
                CONSTRAINT fk_guard_compensation_teacher    FOREIGN KEY (teacher_id)    REFERENCES teacher (id)   ON DELETE CASCADE,
                CONSTRAINT fk_guard_compensation_created_by FOREIGN KEY (created_by_id) REFERENCES teacher (id)   ON DELETE SET NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        SQL);
        $this->addSql('CREATE INDEX idx_guard_compensation_slot ON guard_compensation (time_slot_id)');
        $this->addSql('CREATE INDEX idx_guard_compensation_teacher ON guard_compensation (teacher_id)');
        $this->addSql('CREATE INDEX idx_guard_compensation_created_by ON guard_compensation (created_by_id)');
    }

    public function down(Schema $schema): void
    {
        $this->abortIf(!$this->connection->getDatabasePlatform() instanceof AbstractMySQLPlatform, 'Esta migración sólo puede ejecutarse en MySQL o MariaDB.');

        $this->addSql('DROP TABLE guard_compensation');
    }
}
