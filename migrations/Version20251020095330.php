<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20251020095330 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Migration initiale : création de toutes les tables principales (audit_logs, communications, couvertures, documents, medecins, notification_templates, patients, rendez_vous, users, messenger_messages)';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE audit_logs (id UUID NOT NULL, user_id UUID DEFAULT NULL, action VARCHAR(32) NOT NULL, entity_type VARCHAR(64) NOT NULL, entity_id VARCHAR(36) NOT NULL, payload JSON DEFAULT NULL, ip VARCHAR(64) DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))');
        $this->addSql('CREATE INDEX IDX_D62F2858A76ED395 ON audit_logs (user_id)');
        $this->addSql('CREATE INDEX idx_audit_when ON audit_logs (created_at)');
        $this->addSql('CREATE INDEX idx_audit_entity ON audit_logs (entity_type, entity_id)');
        $this->addSql('COMMENT ON COLUMN audit_logs.id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN audit_logs.user_id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN audit_logs.created_at IS \'(DC2Type:datetime_immutable)\'');
        $this->addSql('CREATE TABLE communications (id UUID NOT NULL, patient_id UUID NOT NULL, rendez_vous_id UUID DEFAULT NULL, created_by_id UUID DEFAULT NULL, template_id UUID DEFAULT NULL, type VARCHAR(255) NOT NULL, canal VARCHAR(255) NOT NULL, to_email VARCHAR(180) DEFAULT NULL, to_phone VARCHAR(30) DEFAULT NULL, sujet VARCHAR(180) DEFAULT NULL, contenu TEXT DEFAULT NULL, statut VARCHAR(255) NOT NULL, sent_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))');
        $this->addSql('CREATE INDEX IDX_2C2F5B4E6B899279 ON communications (patient_id)');
        $this->addSql('CREATE INDEX IDX_2C2F5B4E91EF7EAA ON communications (rendez_vous_id)');
        $this->addSql('CREATE INDEX IDX_2C2F5B4EB03A8386 ON communications (created_by_id)');
        $this->addSql('CREATE INDEX IDX_2C2F5B4E5DA0FB8 ON communications (template_id)');
        $this->addSql('COMMENT ON COLUMN communications.id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN communications.patient_id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN communications.rendez_vous_id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN communications.created_by_id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN communications.template_id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN communications.created_at IS \'(DC2Type:datetime_immutable)\'');
        $this->addSql('CREATE TABLE couvertures (id UUID NOT NULL, patient_id UUID NOT NULL, type VARCHAR(20) NOT NULL, organisme VARCHAR(120) NOT NULL, numero VARCHAR(64) NOT NULL, date_debut DATE DEFAULT NULL, date_fin DATE DEFAULT NULL, actif BOOLEAN DEFAULT true NOT NULL, PRIMARY KEY(id))');
        $this->addSql('CREATE INDEX IDX_1B72DAD66B899279 ON couvertures (patient_id)');
        $this->addSql('CREATE UNIQUE INDEX uniq_patient_couv ON couvertures (patient_id, type, organisme, numero)');
        $this->addSql('COMMENT ON COLUMN couvertures.id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN couvertures.patient_id IS \'(DC2Type:uuid)\'');
        $this->addSql('CREATE TABLE documents (id UUID NOT NULL, patient_id UUID NOT NULL, uploaded_by_id UUID DEFAULT NULL, type VARCHAR(255) NOT NULL, original_name VARCHAR(255) NOT NULL, path VARCHAR(255) NOT NULL, mime_type VARCHAR(100) NOT NULL, size INT NOT NULL, uploaded_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, archived_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, tags JSON DEFAULT NULL, PRIMARY KEY(id))');
        $this->addSql('CREATE INDEX IDX_A2B072886B899279 ON documents (patient_id)');
        $this->addSql('CREATE INDEX IDX_A2B07288A2B28FE8 ON documents (uploaded_by_id)');
        $this->addSql('COMMENT ON COLUMN documents.id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN documents.patient_id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN documents.uploaded_by_id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN documents.uploaded_at IS \'(DC2Type:datetime_immutable)\'');
        $this->addSql('CREATE TABLE medecins (id UUID NOT NULL, user_id UUID DEFAULT NULL, nom VARCHAR(100) NOT NULL, prenom VARCHAR(100) NOT NULL, specialite VARCHAR(120) DEFAULT NULL, email_pro VARCHAR(180) DEFAULT NULL, phone_pro VARCHAR(30) DEFAULT NULL, actif BOOLEAN DEFAULT true NOT NULL, PRIMARY KEY(id))');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_691272DDA76ED395 ON medecins (user_id)');
        $this->addSql('COMMENT ON COLUMN medecins.id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN medecins.user_id IS \'(DC2Type:uuid)\'');
        $this->addSql('CREATE TABLE notification_templates (id UUID NOT NULL, code VARCHAR(64) NOT NULL, libelle VARCHAR(120) NOT NULL, canal_par_defaut VARCHAR(16) NOT NULL, sujet VARCHAR(180) NOT NULL, corps TEXT NOT NULL, PRIMARY KEY(id))');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_C9C13AD177153098 ON notification_templates (code)');
        $this->addSql('COMMENT ON COLUMN notification_templates.id IS \'(DC2Type:uuid)\'');
        $this->addSql('CREATE TABLE patients (id UUID NOT NULL, numero_secu VARCHAR(20) DEFAULT NULL, prenom VARCHAR(100) NOT NULL, nom VARCHAR(100) NOT NULL, date_naissance DATE NOT NULL, email VARCHAR(180) DEFAULT NULL, telephone VARCHAR(30) DEFAULT NULL, adresse_l1 VARCHAR(255) DEFAULT NULL, adresse_l2 VARCHAR(255) DEFAULT NULL, code_postal VARCHAR(12) DEFAULT NULL, ville VARCHAR(120) DEFAULT NULL, notes TEXT DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_2CCC2E2C2D5D15DB ON patients (numero_secu)');
        $this->addSql('COMMENT ON COLUMN patients.id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN patients.created_at IS \'(DC2Type:datetime_immutable)\'');
        $this->addSql('CREATE TABLE rendez_vous (id UUID NOT NULL, patient_id UUID NOT NULL, medecin_id UUID DEFAULT NULL, created_by_id UUID DEFAULT NULL, start_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, end_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, statut VARCHAR(255) NOT NULL, motif VARCHAR(255) DEFAULT NULL, lieu VARCHAR(120) DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))');
        $this->addSql('CREATE INDEX IDX_65E8AA0A6B899279 ON rendez_vous (patient_id)');
        $this->addSql('CREATE INDEX IDX_65E8AA0A4F31A84 ON rendez_vous (medecin_id)');
        $this->addSql('CREATE INDEX IDX_65E8AA0AB03A8386 ON rendez_vous (created_by_id)');
        $this->addSql('COMMENT ON COLUMN rendez_vous.id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN rendez_vous.patient_id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN rendez_vous.medecin_id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN rendez_vous.created_by_id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN rendez_vous.created_at IS \'(DC2Type:datetime_immutable)\'');
        $this->addSql('CREATE TABLE users (id UUID NOT NULL, email VARCHAR(180) NOT NULL, password VARCHAR(255) NOT NULL, prenom VARCHAR(100) NOT NULL, nom VARCHAR(100) NOT NULL, genre VARCHAR(255) NOT NULL, statut BOOLEAN DEFAULT true NOT NULL, roles JSON NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_1483A5E9E7927C74 ON users (email)');
        $this->addSql('COMMENT ON COLUMN users.id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN users.created_at IS \'(DC2Type:datetime_immutable)\'');
        $this->addSql('CREATE TABLE messenger_messages (id BIGSERIAL NOT NULL, body TEXT NOT NULL, headers TEXT NOT NULL, queue_name VARCHAR(190) NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, available_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, delivered_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, PRIMARY KEY(id))');
        $this->addSql('CREATE INDEX IDX_75EA56E0FB7336F0 ON messenger_messages (queue_name)');
        $this->addSql('CREATE INDEX IDX_75EA56E0E3BD61CE ON messenger_messages (available_at)');
        $this->addSql('CREATE INDEX IDX_75EA56E016BA31DB ON messenger_messages (delivered_at)');
        $this->addSql('COMMENT ON COLUMN messenger_messages.created_at IS \'(DC2Type:datetime_immutable)\'');
        $this->addSql('COMMENT ON COLUMN messenger_messages.available_at IS \'(DC2Type:datetime_immutable)\'');
        $this->addSql('COMMENT ON COLUMN messenger_messages.delivered_at IS \'(DC2Type:datetime_immutable)\'');
        $this->addSql('CREATE OR REPLACE FUNCTION notify_messenger_messages() RETURNS TRIGGER AS $$
            BEGIN
                PERFORM pg_notify(\'messenger_messages\', NEW.queue_name::text);
                RETURN NEW;
            END;
        $$ LANGUAGE plpgsql;');
        $this->addSql('DROP TRIGGER IF EXISTS notify_trigger ON messenger_messages;');
        $this->addSql('CREATE TRIGGER notify_trigger AFTER INSERT OR UPDATE ON messenger_messages FOR EACH ROW EXECUTE PROCEDURE notify_messenger_messages();');
        $this->addSql('ALTER TABLE audit_logs ADD CONSTRAINT FK_D62F2858A76ED395 FOREIGN KEY (user_id) REFERENCES users (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE communications ADD CONSTRAINT FK_2C2F5B4E6B899279 FOREIGN KEY (patient_id) REFERENCES patients (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE communications ADD CONSTRAINT FK_2C2F5B4E91EF7EAA FOREIGN KEY (rendez_vous_id) REFERENCES rendez_vous (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE communications ADD CONSTRAINT FK_2C2F5B4EB03A8386 FOREIGN KEY (created_by_id) REFERENCES users (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE communications ADD CONSTRAINT FK_2C2F5B4E5DA0FB8 FOREIGN KEY (template_id) REFERENCES notification_templates (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE couvertures ADD CONSTRAINT FK_1B72DAD66B899279 FOREIGN KEY (patient_id) REFERENCES patients (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE documents ADD CONSTRAINT FK_A2B072886B899279 FOREIGN KEY (patient_id) REFERENCES patients (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE documents ADD CONSTRAINT FK_A2B07288A2B28FE8 FOREIGN KEY (uploaded_by_id) REFERENCES users (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE medecins ADD CONSTRAINT FK_691272DDA76ED395 FOREIGN KEY (user_id) REFERENCES users (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE rendez_vous ADD CONSTRAINT FK_65E8AA0A6B899279 FOREIGN KEY (patient_id) REFERENCES patients (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE rendez_vous ADD CONSTRAINT FK_65E8AA0A4F31A84 FOREIGN KEY (medecin_id) REFERENCES medecins (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE rendez_vous ADD CONSTRAINT FK_65E8AA0AB03A8386 FOREIGN KEY (created_by_id) REFERENCES users (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE SCHEMA public');
        $this->addSql('ALTER TABLE audit_logs DROP CONSTRAINT FK_D62F2858A76ED395');
        $this->addSql('ALTER TABLE communications DROP CONSTRAINT FK_2C2F5B4E6B899279');
        $this->addSql('ALTER TABLE communications DROP CONSTRAINT FK_2C2F5B4E91EF7EAA');
        $this->addSql('ALTER TABLE communications DROP CONSTRAINT FK_2C2F5B4EB03A8386');
        $this->addSql('ALTER TABLE communications DROP CONSTRAINT FK_2C2F5B4E5DA0FB8');
        $this->addSql('ALTER TABLE couvertures DROP CONSTRAINT FK_1B72DAD66B899279');
        $this->addSql('ALTER TABLE documents DROP CONSTRAINT FK_A2B072886B899279');
        $this->addSql('ALTER TABLE documents DROP CONSTRAINT FK_A2B07288A2B28FE8');
        $this->addSql('ALTER TABLE medecins DROP CONSTRAINT FK_691272DDA76ED395');
        $this->addSql('ALTER TABLE rendez_vous DROP CONSTRAINT FK_65E8AA0A6B899279');
        $this->addSql('ALTER TABLE rendez_vous DROP CONSTRAINT FK_65E8AA0A4F31A84');
        $this->addSql('ALTER TABLE rendez_vous DROP CONSTRAINT FK_65E8AA0AB03A8386');
        $this->addSql('DROP TABLE audit_logs');
        $this->addSql('DROP TABLE communications');
        $this->addSql('DROP TABLE couvertures');
        $this->addSql('DROP TABLE documents');
        $this->addSql('DROP TABLE medecins');
        $this->addSql('DROP TABLE notification_templates');
        $this->addSql('DROP TABLE patients');
        $this->addSql('DROP TABLE rendez_vous');
        $this->addSql('DROP TABLE users');
        $this->addSql('DROP TABLE messenger_messages');
    }
}
