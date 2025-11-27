<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20251103124455 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Conversion du champ notes de TEXT vers JSON dans la table patients, avec migration sécurisée des données existantes';
    }

    public function up(Schema $schema): void
    {
        // PostgreSQL: convertir TEXT -> JSON avec USING
        $this->abortIf($this->connection->getDatabasePlatform()->getName() !== 'postgresql', 'Migration supportée uniquement pour PostgreSQL.');
        // Convertir l'ancien TEXT en JSON. Si 'notes' contient déjà du JSON valide, on le garde;
        // sinon on l'encapsule dans un objet {"texte": <value>} pour garantir une conversion sûre.
        $this->addSql("ALTER TABLE patients ALTER COLUMN notes TYPE JSON USING CASE WHEN notes IS NULL OR trim(notes) = '' THEN NULL WHEN (notes ~ '^[\\s]*[\\{\\[]') THEN notes::json ELSE json_build_object('texte', notes)::json END");
    }

    public function down(Schema $schema): void
    {
        // Revenir à TEXT proprement
        $this->abortIf($this->connection->getDatabasePlatform()->getName() !== 'postgresql', 'Migration supportée uniquement pour PostgreSQL.');
        $this->addSql("ALTER TABLE patients ALTER COLUMN notes TYPE TEXT USING notes::text");
    }
}
