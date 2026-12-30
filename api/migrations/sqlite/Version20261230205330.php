<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Adds the metadata the import keeps about a track, for its own use. Every track starts without any, so it applies to
 * a filled database as it is.
 */
final class Version20261230205330 extends AbstractMigration
{
    #[\Override]
    public function getDescription(): string
    {
        return 'Add the metadata the import keeps about tracks';
    }

    #[\Override]
    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE track ADD COLUMN metadata CLOB DEFAULT NULL');
    }

    #[\Override]
    public function down(Schema $schema): void
    {
        $this->addSql('CREATE TEMPORARY TABLE __temp__track AS SELECT variant, description, kind, id, valid_from, valid_to, line_id, origin_id, final_id, provider_id, import_id FROM track');
        $this->addSql('DROP TABLE track');
        $this->addSql('CREATE TABLE track (variant VARCHAR(16) DEFAULT NULL, description VARCHAR(256) DEFAULT NULL, kind VARCHAR(16) DEFAULT \'side\' NOT NULL, id VARCHAR(255) NOT NULL, valid_from DATETIME DEFAULT NULL, valid_to DATETIME DEFAULT NULL, line_id VARCHAR(255) DEFAULT NULL, origin_id INTEGER DEFAULT NULL, final_id INTEGER DEFAULT NULL, provider_id VARCHAR(255) DEFAULT NULL, import_id BLOB DEFAULT NULL, PRIMARY KEY (id), CONSTRAINT FK_D6E3F8A64D7B7542 FOREIGN KEY (line_id) REFERENCES line (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE, CONSTRAINT FK_D6E3F8A656A273CC FOREIGN KEY (origin_id) REFERENCES track_stop (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE, CONSTRAINT FK_D6E3F8A613D41B2D FOREIGN KEY (final_id) REFERENCES track_stop (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE, CONSTRAINT FK_D6E3F8A6A53A8AA FOREIGN KEY (provider_id) REFERENCES provider (id) NOT DEFERRABLE INITIALLY IMMEDIATE, CONSTRAINT FK_D6E3F8A6B6A263D9 FOREIGN KEY (import_id) REFERENCES import (id) ON DELETE RESTRICT NOT DEFERRABLE INITIALLY IMMEDIATE)');
        $this->addSql('INSERT INTO track (variant, description, kind, id, valid_from, valid_to, line_id, origin_id, final_id, provider_id, import_id) SELECT variant, description, kind, id, valid_from, valid_to, line_id, origin_id, final_id, provider_id, import_id FROM __temp__track');
        $this->addSql('DROP TABLE __temp__track');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_D6E3F8A656A273CC ON track (origin_id)');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_D6E3F8A613D41B2D ON track (final_id)');
        $this->addSql('CREATE INDEX IDX_D6E3F8A68C3213D0 ON track (valid_to)');
        $this->addSql('CREATE INDEX IDX_D6E3F8A64D7B7542 ON track (line_id)');
        $this->addSql('CREATE INDEX IDX_D6E3F8A6A53A8AA ON track (provider_id)');
        $this->addSql('CREATE INDEX IDX_D6E3F8A6B6A263D9 ON track (import_id)');
    }
}
