<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20251112084739 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Création de la table stagiaire_notes pour les notes privées des formateurs aux stagiaires';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE stagiaire_notes (id UUID NOT NULL, stagiaire_id UUID NOT NULL, formateur_id UUID NOT NULL, contenu TEXT NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, categorie VARCHAR(50) NOT NULL, importance VARCHAR(20) NOT NULL, PRIMARY KEY(id))');
        $this->addSql('CREATE INDEX IDX_54F8E720BBA93DD6 ON stagiaire_notes (stagiaire_id)');
        $this->addSql('CREATE INDEX IDX_54F8E720155D8F51 ON stagiaire_notes (formateur_id)');
        $this->addSql('CREATE INDEX idx_stagiaire_note_created_at ON stagiaire_notes (created_at)');
        $this->addSql('COMMENT ON COLUMN stagiaire_notes.id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN stagiaire_notes.stagiaire_id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN stagiaire_notes.formateur_id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN stagiaire_notes.created_at IS \'(DC2Type:datetime_immutable)\'');
        $this->addSql('ALTER TABLE stagiaire_notes ADD CONSTRAINT FK_54F8E720BBA93DD6 FOREIGN KEY (stagiaire_id) REFERENCES users (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE stagiaire_notes ADD CONSTRAINT FK_54F8E720155D8F51 FOREIGN KEY (formateur_id) REFERENCES users (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE SCHEMA public');
        $this->addSql('ALTER TABLE stagiaire_notes DROP CONSTRAINT FK_54F8E720BBA93DD6');
        $this->addSql('ALTER TABLE stagiaire_notes DROP CONSTRAINT FK_54F8E720155D8F51');
        $this->addSql('DROP TABLE stagiaire_notes');
    }
}
