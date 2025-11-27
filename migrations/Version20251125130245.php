<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20251125130245 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Ajoute une contrainte unique sur le numéro de téléphone des patients (en ignorant les valeurs NULL)';
    }

    public function up(Schema $schema): void
    {
        // Créer un index unique partiel sur le téléphone
        // PostgreSQL permet plusieurs valeurs NULL dans un index unique
        // Si des doublons existent, la migration échouera et il faudra les nettoyer manuellement
        $this->addSql("
            CREATE UNIQUE INDEX UNIQ_patients_telephone 
            ON patients (telephone) 
            WHERE telephone IS NOT NULL
        ");
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP INDEX IF EXISTS UNIQ_patients_telephone');
    }
}
