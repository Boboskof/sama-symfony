<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20251022132817 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Migration des rôles depuis les tables roles/user_roles vers une colonne JSON roles dans users, puis suppression des tables de liaison';
    }

    public function up(Schema $schema): void
    {
        // Étape 1: Ajouter la colonne roles avec une valeur par défaut
        $this->addSql('ALTER TABLE users ADD roles JSON DEFAULT \'["ROLE_USER"]\'');
        
        // Étape 2: Migrer les données existantes de user_roles vers la colonne JSON
        $this->addSql('
            UPDATE users 
            SET roles = (
                SELECT JSON_AGG(r.role_key)
                FROM user_roles ur
                JOIN roles r ON ur.role_id = r.id
                WHERE ur.user_id = users.id
            )
            WHERE EXISTS (
                SELECT 1 FROM user_roles ur WHERE ur.user_id = users.id
            )
        ');
        
        // Étape 3: S\'assurer que tous les utilisateurs ont au moins ROLE_USER
        $this->addSql('
            UPDATE users 
            SET roles = \'["ROLE_USER"]\'
            WHERE roles IS NULL OR roles::text = \'[]\'
        ');
        
        // Étape 4: Rendre la colonne NOT NULL
        $this->addSql('ALTER TABLE users ALTER COLUMN roles SET NOT NULL');
        
        // Étape 5: Supprimer les tables de liaison
        $this->addSql('ALTER TABLE user_roles DROP CONSTRAINT fk_54fcd59fa76ed395');
        $this->addSql('ALTER TABLE user_roles DROP CONSTRAINT fk_54fcd59fd60322ac');
        $this->addSql('DROP TABLE user_roles');
        $this->addSql('DROP TABLE roles');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE SCHEMA public');
        $this->addSql('CREATE TABLE user_roles (user_id UUID NOT NULL, role_id UUID NOT NULL, PRIMARY KEY(user_id, role_id))');
        $this->addSql('CREATE INDEX idx_54fcd59fa76ed395 ON user_roles (user_id)');
        $this->addSql('CREATE INDEX idx_54fcd59fd60322ac ON user_roles (role_id)');
        $this->addSql('COMMENT ON COLUMN user_roles.user_id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN user_roles.role_id IS \'(DC2Type:uuid)\'');
        $this->addSql('CREATE TABLE roles (id UUID NOT NULL, name VARCHAR(64) NOT NULL, description VARCHAR(255) DEFAULT NULL, role_key VARCHAR(64) NOT NULL, PRIMARY KEY(id))');
        $this->addSql('CREATE UNIQUE INDEX uniq_b63e2ec75e237e06 ON roles (name)');
        $this->addSql('COMMENT ON COLUMN roles.id IS \'(DC2Type:uuid)\'');
        $this->addSql('ALTER TABLE user_roles ADD CONSTRAINT fk_54fcd59fa76ed395 FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE user_roles ADD CONSTRAINT fk_54fcd59fd60322ac FOREIGN KEY (role_id) REFERENCES roles (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE users DROP roles');
    }
}
