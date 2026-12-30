<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Keeps the slugs a stop or line had before it was renamed, as aliases that still name it. The tables start empty (an
 * import fills them when a slug changes), so they apply to a filled database as they are.
 */
final class Version20261230164018 extends AbstractMigration
{
    #[\Override]
    public function getDescription(): string
    {
        return 'Keep the former slugs of stops and lines';
    }

    #[\Override]
    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE line_slug_alias (id VARCHAR(255) NOT NULL, line_id VARCHAR(255) NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE INDEX IDX_8A2FFC824D7B7542 ON line_slug_alias (line_id)');
        $this->addSql('CREATE TABLE stop_slug_alias (id VARCHAR(255) NOT NULL, stop_id VARCHAR(255) NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE INDEX IDX_2A0AF0E3902063D ON stop_slug_alias (stop_id)');
        $this->addSql('ALTER TABLE line_slug_alias ADD CONSTRAINT FK_8A2FFC824D7B7542 FOREIGN KEY (line_id) REFERENCES line (id) ON DELETE CASCADE NOT DEFERRABLE');
        $this->addSql('ALTER TABLE stop_slug_alias ADD CONSTRAINT FK_2A0AF0E3902063D FOREIGN KEY (stop_id) REFERENCES stop (id) ON DELETE CASCADE NOT DEFERRABLE');
    }

    #[\Override]
    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE line_slug_alias DROP CONSTRAINT FK_8A2FFC824D7B7542');
        $this->addSql('ALTER TABLE stop_slug_alias DROP CONSTRAINT FK_2A0AF0E3902063D');
        $this->addSql('DROP TABLE line_slug_alias');
        $this->addSql('DROP TABLE stop_slug_alias');
    }
}
