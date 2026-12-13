<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use App\DataImport\TableSlugs;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Stores the slug URLs name a stop by, unique within its provider. The column is nullable, so the stops already
 * imported, and those an import still running on the previous image writes, don't fail it; the stops imported before
 * get their slugs right after the column is added (postUp), the same way the stop importer makes them.
 */
final class Version20261213212426 extends AbstractMigration
{
    #[\Override]
    public function getDescription(): string
    {
        return 'Store the slugs of stops';
    }

    #[\Override]
    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TEMPORARY TABLE __temp__stop AS SELECT id, provider_id, import_id, name, description, variant, latitude, longitude, on_demand, group_name FROM stop');
        $this->addSql('DROP TABLE stop');
        $this->addSql('CREATE TABLE stop (id VARCHAR(255) NOT NULL, provider_id VARCHAR(255) DEFAULT NULL, import_id BLOB DEFAULT NULL, name VARCHAR(255) NOT NULL, description VARCHAR(255) DEFAULT NULL, variant VARCHAR(255) DEFAULT NULL, latitude DOUBLE PRECISION DEFAULT NULL, longitude DOUBLE PRECISION DEFAULT NULL, on_demand BOOLEAN NOT NULL, group_name VARCHAR(255) DEFAULT NULL, slug VARCHAR(255) DEFAULT NULL, PRIMARY KEY (id), CONSTRAINT FK_B95616B6A53A8AA FOREIGN KEY (provider_id) REFERENCES provider (id) ON UPDATE NO ACTION ON DELETE NO ACTION NOT DEFERRABLE INITIALLY IMMEDIATE, CONSTRAINT FK_B95616B6B6A263D9 FOREIGN KEY (import_id) REFERENCES import (id) ON UPDATE NO ACTION ON DELETE NO ACTION NOT DEFERRABLE INITIALLY IMMEDIATE)');
        $this->addSql('INSERT INTO stop (id, provider_id, import_id, name, description, variant, latitude, longitude, on_demand, group_name) SELECT id, provider_id, import_id, name, description, variant, latitude, longitude, on_demand, group_name FROM __temp__stop');
        $this->addSql('DROP TABLE __temp__stop');
        $this->addSql('CREATE INDEX group_idx ON stop (group_name)');
        $this->addSql('CREATE INDEX IDX_B95616B6A53A8AA ON stop (provider_id)');
        $this->addSql('CREATE INDEX IDX_B95616B6B6A263D9 ON stop (import_id)');
        $this->addSql('CREATE UNIQUE INDEX stop_provider_slug_idx ON stop (provider_id, slug)');
    }

    #[\Override]
    public function postUp(Schema $schema): void
    {
        $slugs     = new TableSlugs($this->connection);
        $providers = $this->connection->fetchFirstColumn('SELECT DISTINCT provider_id FROM stop WHERE provider_id IS NOT NULL');

        foreach ($providers as $provider) {
            $slugs->update('stop', $provider, 'name', 'variant');
        }
    }

    #[\Override]
    public function down(Schema $schema): void
    {
        $this->addSql('CREATE TEMPORARY TABLE __temp__stop AS SELECT id, name, group_name, description, variant, latitude, longitude, on_demand, provider_id, import_id FROM stop');
        $this->addSql('DROP TABLE stop');
        $this->addSql('CREATE TABLE stop (id VARCHAR(255) NOT NULL, name VARCHAR(255) NOT NULL, group_name VARCHAR(255) DEFAULT NULL, description VARCHAR(255) DEFAULT NULL, variant VARCHAR(255) DEFAULT NULL, latitude DOUBLE PRECISION DEFAULT NULL, longitude DOUBLE PRECISION DEFAULT NULL, on_demand BOOLEAN NOT NULL, provider_id VARCHAR(255) DEFAULT NULL, import_id BLOB DEFAULT NULL, PRIMARY KEY (id), CONSTRAINT FK_B95616B6A53A8AA FOREIGN KEY (provider_id) REFERENCES provider (id) NOT DEFERRABLE INITIALLY IMMEDIATE, CONSTRAINT FK_B95616B6B6A263D9 FOREIGN KEY (import_id) REFERENCES import (id) ON DELETE RESTRICT NOT DEFERRABLE INITIALLY IMMEDIATE)');
        $this->addSql('INSERT INTO stop (id, name, group_name, description, variant, latitude, longitude, on_demand, provider_id, import_id) SELECT id, name, group_name, description, variant, latitude, longitude, on_demand, provider_id, import_id FROM __temp__stop');
        $this->addSql('DROP TABLE __temp__stop');
        $this->addSql('CREATE INDEX group_idx ON stop (group_name)');
        $this->addSql('CREATE INDEX IDX_B95616B6A53A8AA ON stop (provider_id)');
        $this->addSql('CREATE INDEX IDX_B95616B6B6A263D9 ON stop (import_id)');
    }
}
