<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Platforms\SqlitePlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20260101000092 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Puestos rotatorios de guardia (guard_post) y los habilitados en cada tramo horario (time_slot_guard_post) (SQLite)';
    }

    public function up(Schema $schema): void
    {
        $this->abortIf(!$this->connection->getDatabasePlatform() instanceof SqlitePlatform, 'Esta migración sólo puede ejecutarse en SQLite.');

        $this->addSql(<<<'SQL'
            CREATE TABLE guard_post (
                id                    CHAR(36)     NOT NULL,
                educational_centre_id CHAR(36)     NOT NULL,
                name                  VARCHAR(200) NOT NULL,
                position              INTEGER      NOT NULL DEFAULT 0,
                active                INTEGER      NOT NULL DEFAULT 1,
                people_needed         INTEGER      NOT NULL DEFAULT 1,
                PRIMARY KEY (id),
                CONSTRAINT fk_guard_post_centre FOREIGN KEY (educational_centre_id) REFERENCES educational_centre (id) ON DELETE CASCADE
            )
        SQL);
        $this->addSql('CREATE INDEX idx_guard_post_centre ON guard_post (educational_centre_id)');

        $this->addSql(<<<'SQL'
            CREATE TABLE time_slot_guard_post (
                time_slot_id  CHAR(36) NOT NULL,
                guard_post_id CHAR(36) NOT NULL,
                PRIMARY KEY (time_slot_id, guard_post_id),
                CONSTRAINT fk_tsgp_time_slot  FOREIGN KEY (time_slot_id)  REFERENCES time_slot (id)  ON DELETE CASCADE,
                CONSTRAINT fk_tsgp_guard_post FOREIGN KEY (guard_post_id) REFERENCES guard_post (id) ON DELETE CASCADE
            )
        SQL);
        $this->addSql('CREATE INDEX idx_tsgp_time_slot ON time_slot_guard_post (time_slot_id)');
        $this->addSql('CREATE INDEX idx_tsgp_guard_post ON time_slot_guard_post (guard_post_id)');
    }

    public function down(Schema $schema): void
    {
        $this->abortIf(!$this->connection->getDatabasePlatform() instanceof SqlitePlatform, 'Esta migración sólo puede ejecutarse en SQLite.');

        $this->addSql('DROP TABLE time_slot_guard_post');
        $this->addSql('DROP TABLE guard_post');
    }
}
