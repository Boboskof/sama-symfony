<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20251021094007 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Création de la table mutuelles et refactorisation de la table couvertures pour utiliser une relation avec mutuelles au lieu du champ organisme';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE mutuelles (id UUID NOT NULL, nom VARCHAR(120) NOT NULL, type VARCHAR(20) NOT NULL, code VARCHAR(10) DEFAULT NULL, actif BOOLEAN DEFAULT true NOT NULL, PRIMARY KEY(id))');
        $this->addSql('COMMENT ON COLUMN mutuelles.id IS \'(DC2Type:uuid)\'');
        $this->addSql('DROP INDEX uniq_patient_couv');
        $this->addSql('ALTER TABLE couvertures ADD mutuelle_id UUID DEFAULT NULL');
        $this->addSql('ALTER TABLE couvertures DROP organisme');
        $this->addSql('COMMENT ON COLUMN couvertures.mutuelle_id IS \'(DC2Type:uuid)\'');
        $this->addSql('ALTER TABLE couvertures ADD CONSTRAINT FK_1B72DAD6C6DA041E FOREIGN KEY (mutuelle_id) REFERENCES mutuelles (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('CREATE INDEX IDX_1B72DAD6C6DA041E ON couvertures (mutuelle_id)');
        $this->addSql('CREATE UNIQUE INDEX uniq_patient_couv ON couvertures (patient_id, type, mutuelle_id, numero)');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE SCHEMA public');
        $this->addSql('ALTER TABLE couvertures DROP CONSTRAINT FK_1B72DAD6C6DA041E');
        $this->addSql('DROP TABLE mutuelles');
        $this->addSql('DROP INDEX IDX_1B72DAD6C6DA041E');
        $this->addSql('DROP INDEX uniq_patient_couv');
        $this->addSql('ALTER TABLE couvertures ADD organisme VARCHAR(120) NOT NULL');
        $this->addSql('ALTER TABLE couvertures DROP mutuelle_id');
        $this->addSql('CREATE UNIQUE INDEX uniq_patient_couv ON couvertures (patient_id, type, organisme, numero)');
    }
}
