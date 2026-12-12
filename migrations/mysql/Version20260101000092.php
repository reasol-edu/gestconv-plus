<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20260101000092 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Puestos rotatorios de guardia (guard_post) y los habilitados en cada tramo horario (time_slot_guard_post) (MySQL / MariaDB)';
    }

    public function up(Schema $schema): void
    {
        $this->abortIf(!$this->connection->getDatabasePlatform() instanceof AbstractMySQLPlatform, 'Esta migración sólo puede ejecutarse en MySQL o MariaDB.');

        $this->addSql(<<<'SQL'
            CREATE TABLE guard_post (
                id                    BINARY(16)   NOT NULL,
                educational_centre_id BINARY(16)   NOT NULL,
                name                  VARCHAR(200) NOT NULL,
                position              INT          NOT NULL DEFAULT 0,
                active                TINYINT(1)   NOT NULL DEFAULT 1,
                people_needed         INT          NOT NULL DEFAULT 1,
                PRIMARY KEY (id),
                INDEX idx_guard_post_centre (educational_centre_id),
                CONSTRAINT fk_guard_post_centre FOREIGN KEY (educational_centre_id) REFERENCES educational_centre (id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        SQL);

        $this->addSql(<<<'SQL'
            CREATE TABLE time_slot_guard_post (
                time_slot_id  BINARY(16) NOT NULL,
                guard_post_id BINARY(16) NOT NULL,
                PRIMARY KEY (time_slot_id, guard_post_id),
                INDEX idx_tsgp_time_slot (time_slot_id),
                INDEX idx_tsgp_guard_post (guard_post_id),
                CONSTRAINT fk_tsgp_time_slot  FOREIGN KEY (time_slot_id)  REFERENCES time_slot (id)  ON DELETE CASCADE,
                CONSTRAINT fk_tsgp_guard_post FOREIGN KEY (guard_post_id) REFERENCES guard_post (id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        SQL);
    }

    public function down(Schema $schema): void
    {
        $this->abortIf(!$this->connection->getDatabasePlatform() instanceof AbstractMySQLPlatform, 'Esta migración sólo puede ejecutarse en MySQL o MariaDB.');

        $this->addSql('DROP TABLE time_slot_guard_post');
        $this->addSql('DROP TABLE guard_post');
    }
}
