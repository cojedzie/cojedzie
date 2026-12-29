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
final class Version20261229161754 extends AbstractMigration
{
    #[\Override]
    public function getDescription(): string
    {
        return 'Store the slugs of lines';
    }

    #[\Override]
    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE line ADD slug VARCHAR(255) DEFAULT NULL');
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
        $this->addSql('DROP INDEX line_provider_slug_idx ON line');
        $this->addSql('ALTER TABLE line DROP slug');
    }
}
