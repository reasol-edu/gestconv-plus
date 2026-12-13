<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20260101000095 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Calendario personal suscribible (iCal): tabla calendar_feed_token (MySQL / MariaDB)';
    }

    public function up(Schema $schema): void
    {
        $this->abortIf(!$this->connection->getDatabasePlatform() instanceof AbstractMySQLPlatform, 'Esta migración sólo puede ejecutarse en MySQL o MariaDB.');

        $this->addSql(<<<'SQL'
            CREATE TABLE calendar_feed_token (
                id                    BINARY(16)  NOT NULL,
                teacher_id            BINARY(16)  NOT NULL,
                educational_centre_id BINARY(16)  NOT NULL,
                token                 VARCHAR(64) NOT NULL,
                created_at            DATETIME    NOT NULL,
                PRIMARY KEY (id),
                INDEX idx_calendar_feed_teacher (teacher_id),
                INDEX idx_calendar_feed_centre (educational_centre_id),
                UNIQUE INDEX uniq_calendar_feed_token (token),
                UNIQUE INDEX uniq_calendar_feed_teacher_centre (teacher_id, educational_centre_id),
                CONSTRAINT fk_calendar_feed_teacher FOREIGN KEY (teacher_id)            REFERENCES teacher (id)            ON DELETE CASCADE,
                CONSTRAINT fk_calendar_feed_centre  FOREIGN KEY (educational_centre_id) REFERENCES educational_centre (id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        SQL);
    }

    public function down(Schema $schema): void
    {
        $this->abortIf(!$this->connection->getDatabasePlatform() instanceof AbstractMySQLPlatform, 'Esta migración sólo puede ejecutarse en MySQL o MariaDB.');

        $this->addSql('DROP TABLE calendar_feed_token');
    }
}
