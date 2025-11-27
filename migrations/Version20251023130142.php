<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20251023130142 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Ajout des champs created_by_id et user_created à la table mutuelles pour tracer la création';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE mutuelles ADD created_by_id UUID DEFAULT NULL');
        $this->addSql('ALTER TABLE mutuelles ADD user_created BOOLEAN DEFAULT false NOT NULL');
        $this->addSql('COMMENT ON COLUMN mutuelles.created_by_id IS \'(DC2Type:uuid)\'');
        $this->addSql('ALTER TABLE mutuelles ADD CONSTRAINT FK_5C34B845B03A8386 FOREIGN KEY (created_by_id) REFERENCES users (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('CREATE INDEX IDX_5C34B845B03A8386 ON mutuelles (created_by_id)');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE SCHEMA public');
        $this->addSql('ALTER TABLE mutuelles DROP CONSTRAINT FK_5C34B845B03A8386');
        $this->addSql('DROP INDEX IDX_5C34B845B03A8386');
        $this->addSql('ALTER TABLE mutuelles DROP created_by_id');
        $this->addSql('ALTER TABLE mutuelles DROP user_created');
    }
}
