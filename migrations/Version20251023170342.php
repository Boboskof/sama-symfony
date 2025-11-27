<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20251023170342 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Ajout de la relation mutuelle_id à la table patients pour lier un patient à sa mutuelle principale';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE patients ADD mutuelle_id UUID DEFAULT NULL');
        $this->addSql('COMMENT ON COLUMN patients.mutuelle_id IS \'(DC2Type:uuid)\'');
        $this->addSql('ALTER TABLE patients ADD CONSTRAINT FK_2CCC2E2CC6DA041E FOREIGN KEY (mutuelle_id) REFERENCES mutuelles (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('CREATE INDEX IDX_2CCC2E2CC6DA041E ON patients (mutuelle_id)');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE SCHEMA public');
        $this->addSql('ALTER TABLE patients DROP CONSTRAINT FK_2CCC2E2CC6DA041E');
        $this->addSql('DROP INDEX IDX_2CCC2E2CC6DA041E');
        $this->addSql('ALTER TABLE patients DROP mutuelle_id');
    }
}
