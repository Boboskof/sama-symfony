<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20251023113334 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Déplacement du champ genre de users vers patients pour améliorer la cohérence des données';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        // D'abord ajouter le champ genre à patients avec une valeur par défaut
        $this->addSql('ALTER TABLE patients ADD genre VARCHAR(255) DEFAULT \'Mr\'');
        $this->addSql('UPDATE patients SET genre = \'Mr\' WHERE genre IS NULL');
        $this->addSql('ALTER TABLE patients ALTER COLUMN genre SET NOT NULL');
        
        // Puis supprimer le champ genre de users
        $this->addSql('ALTER TABLE users DROP genre');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        // Restaurer le champ genre dans users
        $this->addSql('ALTER TABLE users ADD genre VARCHAR(255) DEFAULT \'Mr\'');
        $this->addSql('UPDATE users SET genre = \'Mr\' WHERE genre IS NULL');
        $this->addSql('ALTER TABLE users ALTER COLUMN genre SET NOT NULL');
        
        // Supprimer le champ genre de patients
        $this->addSql('ALTER TABLE patients DROP genre');
    }
}
