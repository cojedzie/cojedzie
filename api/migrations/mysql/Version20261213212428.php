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
final class Version20261213212428 extends AbstractMigration
{
    #[\Override]
    public function getDescription(): string
    {
        return 'Store the slugs of stops';
    }

    #[\Override]
    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE stop ADD slug VARCHAR(255) DEFAULT NULL');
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
        $this->addSql('DROP INDEX stop_provider_slug_idx ON stop');
        $this->addSql('ALTER TABLE stop DROP slug');
    }
}
