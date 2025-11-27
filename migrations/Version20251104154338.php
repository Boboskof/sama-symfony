<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20251104154338 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Création de la table hospitalisations avec tous les champs nécessaires pour gérer les hospitalisations des patients';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE hospitalisations (id UUID NOT NULL, patient_id UUID NOT NULL, created_by_id UUID DEFAULT NULL, updated_by_id UUID DEFAULT NULL, rendez_vous_pre_admission_id UUID DEFAULT NULL, statut VARCHAR(255) NOT NULL, motif_administratif VARCHAR(120) DEFAULT NULL, pre_admission_date TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, planned_admission_date TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, planned_discharge_date TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, admitted_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, discharged_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, unite_service VARCHAR(120) DEFAULT NULL, chambre VARCHAR(60) DEFAULT NULL, lit VARCHAR(60) DEFAULT NULL, mutuelle_snapshot JSON DEFAULT NULL, checklist JSON DEFAULT NULL, contact_urgence_nom VARCHAR(180) DEFAULT NULL, contact_urgence_telephone VARCHAR(30) DEFAULT NULL, decision_par VARCHAR(180) DEFAULT NULL, decision_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))');
        $this->addSql('CREATE INDEX IDX_9DEE6026B899279 ON hospitalisations (patient_id)');
        $this->addSql('CREATE INDEX IDX_9DEE602B03A8386 ON hospitalisations (created_by_id)');
        $this->addSql('CREATE INDEX IDX_9DEE602896DBBDE ON hospitalisations (updated_by_id)');
        $this->addSql('CREATE INDEX IDX_9DEE6025A4D8D99 ON hospitalisations (rendez_vous_pre_admission_id)');
        $this->addSql('COMMENT ON COLUMN hospitalisations.id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN hospitalisations.patient_id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN hospitalisations.created_by_id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN hospitalisations.updated_by_id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN hospitalisations.rendez_vous_pre_admission_id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN hospitalisations.created_at IS \'(DC2Type:datetime_immutable)\'');
        $this->addSql('ALTER TABLE hospitalisations ADD CONSTRAINT FK_9DEE6026B899279 FOREIGN KEY (patient_id) REFERENCES patients (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE hospitalisations ADD CONSTRAINT FK_9DEE602B03A8386 FOREIGN KEY (created_by_id) REFERENCES users (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE hospitalisations ADD CONSTRAINT FK_9DEE602896DBBDE FOREIGN KEY (updated_by_id) REFERENCES users (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE hospitalisations ADD CONSTRAINT FK_9DEE6025A4D8D99 FOREIGN KEY (rendez_vous_pre_admission_id) REFERENCES rendez_vous (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE SCHEMA public');
        $this->addSql('ALTER TABLE hospitalisations DROP CONSTRAINT FK_9DEE6026B899279');
        $this->addSql('ALTER TABLE hospitalisations DROP CONSTRAINT FK_9DEE602B03A8386');
        $this->addSql('ALTER TABLE hospitalisations DROP CONSTRAINT FK_9DEE602896DBBDE');
        $this->addSql('ALTER TABLE hospitalisations DROP CONSTRAINT FK_9DEE6025A4D8D99');
        $this->addSql('DROP TABLE hospitalisations');
    }
}
