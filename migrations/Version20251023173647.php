<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20251023173647 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Suppression de la relation mutuelle_id de la table patients (retour en arrière)';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE patients DROP CONSTRAINT fk_2ccc2e2cc6da041e');
        $this->addSql('DROP INDEX idx_2ccc2e2cc6da041e');
        $this->addSql('ALTER TABLE patients DROP mutuelle_id');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE SCHEMA public');
        $this->addSql('ALTER TABLE patients ADD mutuelle_id UUID DEFAULT NULL');
        $this->addSql('COMMENT ON COLUMN patients.mutuelle_id IS \'(DC2Type:uuid)\'');
        $this->addSql('ALTER TABLE patients ADD CONSTRAINT fk_2ccc2e2cc6da041e FOREIGN KEY (mutuelle_id) REFERENCES mutuelles (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('CREATE INDEX idx_2ccc2e2cc6da041e ON patients (mutuelle_id)');
    }
}
