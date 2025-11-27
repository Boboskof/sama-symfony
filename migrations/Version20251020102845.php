<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20251020102845 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Refactorisation du système de rôles : création des tables roles et user_roles, modification de la relation medecins/users, ajout de created_by_id aux patients';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE roles (id UUID NOT NULL, name VARCHAR(64) NOT NULL, description VARCHAR(255) DEFAULT NULL, role_key VARCHAR(64) NOT NULL, PRIMARY KEY(id))');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_B63E2EC75E237E06 ON roles (name)');
        $this->addSql('COMMENT ON COLUMN roles.id IS \'(DC2Type:uuid)\'');
        $this->addSql('CREATE TABLE user_roles (user_id UUID NOT NULL, role_id UUID NOT NULL, PRIMARY KEY(user_id, role_id))');
        $this->addSql('CREATE INDEX IDX_54FCD59FA76ED395 ON user_roles (user_id)');
        $this->addSql('CREATE INDEX IDX_54FCD59FD60322AC ON user_roles (role_id)');
        $this->addSql('COMMENT ON COLUMN user_roles.user_id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN user_roles.role_id IS \'(DC2Type:uuid)\'');
        $this->addSql('ALTER TABLE user_roles ADD CONSTRAINT FK_54FCD59FA76ED395 FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE user_roles ADD CONSTRAINT FK_54FCD59FD60322AC FOREIGN KEY (role_id) REFERENCES roles (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE medecins DROP CONSTRAINT fk_691272dda76ed395');
        $this->addSql('DROP INDEX uniq_691272dda76ed395');
        $this->addSql('ALTER TABLE medecins RENAME COLUMN user_id TO created_by_id');
        $this->addSql('ALTER TABLE medecins ADD CONSTRAINT FK_691272DDB03A8386 FOREIGN KEY (created_by_id) REFERENCES users (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('CREATE INDEX IDX_691272DDB03A8386 ON medecins (created_by_id)');
        $this->addSql('ALTER TABLE patients ADD created_by_id UUID DEFAULT NULL');
        $this->addSql('COMMENT ON COLUMN patients.created_by_id IS \'(DC2Type:uuid)\'');
        $this->addSql('ALTER TABLE patients ADD CONSTRAINT FK_2CCC2E2CB03A8386 FOREIGN KEY (created_by_id) REFERENCES users (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('CREATE INDEX IDX_2CCC2E2CB03A8386 ON patients (created_by_id)');
        $this->addSql('ALTER TABLE users DROP roles');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE SCHEMA public');
        $this->addSql('ALTER TABLE user_roles DROP CONSTRAINT FK_54FCD59FA76ED395');
        $this->addSql('ALTER TABLE user_roles DROP CONSTRAINT FK_54FCD59FD60322AC');
        $this->addSql('DROP TABLE roles');
        $this->addSql('DROP TABLE user_roles');
        $this->addSql('ALTER TABLE medecins DROP CONSTRAINT FK_691272DDB03A8386');
        $this->addSql('DROP INDEX IDX_691272DDB03A8386');
        $this->addSql('ALTER TABLE medecins RENAME COLUMN created_by_id TO user_id');
        $this->addSql('ALTER TABLE medecins ADD CONSTRAINT fk_691272dda76ed395 FOREIGN KEY (user_id) REFERENCES users (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('CREATE UNIQUE INDEX uniq_691272dda76ed395 ON medecins (user_id)');
        $this->addSql('ALTER TABLE patients DROP CONSTRAINT FK_2CCC2E2CB03A8386');
        $this->addSql('DROP INDEX IDX_2CCC2E2CB03A8386');
        $this->addSql('ALTER TABLE patients DROP created_by_id');
        $this->addSql('ALTER TABLE users ADD roles JSON NOT NULL');
    }
}
