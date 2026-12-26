<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Platforms\SqlitePlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20260101000098 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Compensación de minutos de guardia: tabla guard_compensation (SQLite)';
    }

    public function up(Schema $schema): void
    {
        $this->abortIf(!$this->connection->getDatabasePlatform() instanceof SqlitePlatform, 'Esta migración sólo puede ejecutarse en SQLite.');

        $this->addSql(<<<'SQL'
            CREATE TABLE guard_compensation (
                id              CHAR(36) NOT NULL,
                time_slot_id    CHAR(36) NOT NULL,
                teacher_id      CHAR(36) NOT NULL,
                date            DATE NOT NULL,
                minutes         CLOB NOT NULL,
                reason          CLOB NOT NULL,
                created_by_id   CHAR(36) DEFAULT NULL,
                created_by_name VARCHAR(255) NOT NULL,
                created_at      DATETIME NOT NULL,
                cancelled_at    DATETIME DEFAULT NULL,
                PRIMARY KEY (id),
                CONSTRAINT fk_guard_compensation_slot       FOREIGN KEY (time_slot_id)  REFERENCES time_slot (id) ON DELETE CASCADE,
                CONSTRAINT fk_guard_compensation_teacher    FOREIGN KEY (teacher_id)    REFERENCES teacher (id)   ON DELETE CASCADE,
                CONSTRAINT fk_guard_compensation_created_by FOREIGN KEY (created_by_id) REFERENCES teacher (id)   ON DELETE SET NULL
            )
        SQL);
        $this->addSql('CREATE INDEX idx_guard_compensation_slot ON guard_compensation (time_slot_id)');
        $this->addSql('CREATE INDEX idx_guard_compensation_teacher ON guard_compensation (teacher_id)');
        $this->addSql('CREATE INDEX idx_guard_compensation_created_by ON guard_compensation (created_by_id)');
    }

    public function down(Schema $schema): void
    {
        $this->abortIf(!$this->connection->getDatabasePlatform() instanceof SqlitePlatform, 'Esta migración sólo puede ejecutarse en SQLite.');

        $this->addSql('DROP TABLE guard_compensation');
    }
}
