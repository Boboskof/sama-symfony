<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20251107102038 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Ajout du champ statut (VARCHAR(20)) à la table patients avec valeur par défaut ACTIF';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("ALTER TABLE patients ADD statut VARCHAR(20) DEFAULT 'ACTIF' NOT NULL");
        $this->addSql("UPDATE patients SET statut = 'ACTIF' WHERE statut IS NULL");
        $this->addSql("ALTER TABLE patients ALTER COLUMN statut DROP DEFAULT");
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE patients DROP statut');
    }
}
