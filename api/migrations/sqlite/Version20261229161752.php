<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use App\DataImport\TableSlugs;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Stores the slug URLs name a line by, unique within its provider. The column is nullable, so the lines already
 * imported, and those an import still running on the previous image writes, don't fail it; the lines imported before
 * get their slugs right after the column is added (postUp), the same way the line importer makes them.
 */
final class Version20261229161752 extends AbstractMigration
{
    #[\Override]
    public function getDescription(): string
    {
        return 'Store the slugs of lines';
    }

    #[\Override]
    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TEMPORARY TABLE __temp__line AS SELECT id, operator_id, provider_id, import_id, symbol, type, fast, night FROM line');
        $this->addSql('DROP TABLE line');
        $this->addSql('CREATE TABLE line (id VARCHAR(255) NOT NULL, operator_id VARCHAR(255) DEFAULT NULL, provider_id VARCHAR(255) DEFAULT NULL, import_id BLOB DEFAULT NULL, symbol VARCHAR(16) NOT NULL, type VARCHAR(20) NOT NULL, fast BOOLEAN NOT NULL, night BOOLEAN NOT NULL, slug VARCHAR(255) DEFAULT NULL, PRIMARY KEY (id), CONSTRAINT FK_D114B4F6584598A3 FOREIGN KEY (operator_id) REFERENCES operator (id) ON UPDATE NO ACTION ON DELETE NO ACTION NOT DEFERRABLE INITIALLY IMMEDIATE, CONSTRAINT FK_D114B4F6A53A8AA FOREIGN KEY (provider_id) REFERENCES provider (id) ON UPDATE NO ACTION ON DELETE NO ACTION NOT DEFERRABLE INITIALLY IMMEDIATE, CONSTRAINT FK_D114B4F6B6A263D9 FOREIGN KEY (import_id) REFERENCES import (id) ON UPDATE NO ACTION ON DELETE NO ACTION NOT DEFERRABLE INITIALLY IMMEDIATE)');
        $this->addSql('INSERT INTO line (id, operator_id, provider_id, import_id, symbol, type, fast, night) SELECT id, operator_id, provider_id, import_id, symbol, type, fast, night FROM __temp__line');
        $this->addSql('DROP TABLE __temp__line');
        $this->addSql('CREATE INDEX IDX_D114B4F6584598A3 ON line (operator_id)');
        $this->addSql('CREATE INDEX IDX_D114B4F6A53A8AA ON line (provider_id)');
        $this->addSql('CREATE INDEX IDX_D114B4F6B6A263D9 ON line (import_id)');
        $this->addSql('CREATE UNIQUE INDEX line_provider_slug_idx ON line (provider_id, slug)');
    }

    #[\Override]
    public function postUp(Schema $schema): void
    {
        $slugs     = new TableSlugs($this->connection);
        $providers = $this->connection->fetchFirstColumn('SELECT DISTINCT provider_id FROM line WHERE provider_id IS NOT NULL');

        foreach ($providers as $provider) {
            $slugs->update('line', $provider, 'symbol');
        }
    }

    #[\Override]
    public function down(Schema $schema): void
    {
        $this->addSql('CREATE TEMPORARY TABLE __temp__line AS SELECT symbol, type, fast, night, id, operator_id, provider_id, import_id FROM line');
        $this->addSql('DROP TABLE line');
        $this->addSql('CREATE TABLE line (symbol VARCHAR(16) NOT NULL, type VARCHAR(20) NOT NULL, fast BOOLEAN NOT NULL, night BOOLEAN NOT NULL, id VARCHAR(255) NOT NULL, operator_id VARCHAR(255) DEFAULT NULL, provider_id VARCHAR(255) DEFAULT NULL, import_id BLOB DEFAULT NULL, PRIMARY KEY (id), CONSTRAINT FK_D114B4F6584598A3 FOREIGN KEY (operator_id) REFERENCES operator (id) NOT DEFERRABLE INITIALLY IMMEDIATE, CONSTRAINT FK_D114B4F6A53A8AA FOREIGN KEY (provider_id) REFERENCES provider (id) NOT DEFERRABLE INITIALLY IMMEDIATE, CONSTRAINT FK_D114B4F6B6A263D9 FOREIGN KEY (import_id) REFERENCES import (id) ON DELETE RESTRICT NOT DEFERRABLE INITIALLY IMMEDIATE)');
        $this->addSql('INSERT INTO line (symbol, type, fast, night, id, operator_id, provider_id, import_id) SELECT symbol, type, fast, night, id, operator_id, provider_id, import_id FROM __temp__line');
        $this->addSql('DROP TABLE __temp__line');
        $this->addSql('CREATE INDEX IDX_D114B4F6584598A3 ON line (operator_id)');
        $this->addSql('CREATE INDEX IDX_D114B4F6A53A8AA ON line (provider_id)');
        $this->addSql('CREATE INDEX IDX_D114B4F6B6A263D9 ON line (import_id)');
    }
}
