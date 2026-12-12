<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20260101000092 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Puestos rotatorios de guardia (guard_post) y los habilitados en cada tramo horario (time_slot_guard_post) (PostgreSQL)';
    }

    public function up(Schema $schema): void
    {
        $this->abortIf(!$this->connection->getDatabasePlatform() instanceof PostgreSQLPlatform, 'Esta migración sólo puede ejecutarse en PostgreSQL.');

        $this->addSql(<<<'SQL'
            CREATE TABLE guard_post (
                id                    UUID         NOT NULL,
                educational_centre_id UUID         NOT NULL,
                name                  VARCHAR(200) NOT NULL,
                position              INT          NOT NULL DEFAULT 0,
                active                BOOLEAN      NOT NULL DEFAULT TRUE,
                people_needed         INT          NOT NULL DEFAULT 1,
                PRIMARY KEY (id)
            )
        SQL);
        $this->addSql('CREATE INDEX idx_guard_post_centre ON guard_post (educational_centre_id)');
        $this->addSql('ALTER TABLE guard_post ADD CONSTRAINT fk_guard_post_centre FOREIGN KEY (educational_centre_id) REFERENCES educational_centre (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE');

        $this->addSql(<<<'SQL'
            CREATE TABLE time_slot_guard_post (
                time_slot_id  UUID NOT NULL,
                guard_post_id UUID NOT NULL,
                PRIMARY KEY (time_slot_id, guard_post_id)
            )
        SQL);
        $this->addSql('CREATE INDEX idx_tsgp_time_slot ON time_slot_guard_post (time_slot_id)');
        $this->addSql('CREATE INDEX idx_tsgp_guard_post ON time_slot_guard_post (guard_post_id)');
        $this->addSql('ALTER TABLE time_slot_guard_post ADD CONSTRAINT fk_tsgp_time_slot FOREIGN KEY (time_slot_id) REFERENCES time_slot (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE time_slot_guard_post ADD CONSTRAINT fk_tsgp_guard_post FOREIGN KEY (guard_post_id) REFERENCES guard_post (id) ON DELETE CASCADE');
    }

    public function down(Schema $schema): void
    {
        $this->abortIf(!$this->connection->getDatabasePlatform() instanceof PostgreSQLPlatform, 'Esta migración sólo puede ejecutarse en PostgreSQL.');

        $this->addSql('DROP TABLE time_slot_guard_post');
        $this->addSql('DROP TABLE guard_post');
    }
}
