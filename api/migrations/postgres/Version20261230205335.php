<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Adds the metadata the import keeps about a track, for its own use. Every track starts without any, so it applies to
 * a filled database as it is.
 */
final class Version20261230205335 extends AbstractMigration
{
    #[\Override]
    public function getDescription(): string
    {
        return 'Add the metadata the import keeps about tracks';
    }

    #[\Override]
    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE track ADD metadata JSON DEFAULT NULL');
    }

    #[\Override]
    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE track DROP metadata');
    }
}
