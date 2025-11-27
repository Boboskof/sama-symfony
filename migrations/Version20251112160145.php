<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20251112160145 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Modifie le type de la colonne documents.type pour accepter tous les types de documents (TypeDocumentMedical)';
    }

    public function up(Schema $schema): void
    {
        // Modifier le type de colonne pour accepter tous les types de documents
        // La colonne était liée à l'enum TypeDocument, maintenant elle accepte n'importe quelle string
        $this->addSql('ALTER TABLE documents ALTER type TYPE VARCHAR(50)');
    }

    public function down(Schema $schema): void
    {
        // Revenir au type précédent (si nécessaire)
        // Note: On ne peut pas restaurer la contrainte enum directement
        $this->addSql('ALTER TABLE documents ALTER type TYPE VARCHAR(255)');
    }
}
