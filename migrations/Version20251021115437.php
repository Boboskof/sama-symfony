<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20251021115437 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Renommage des champs actif en valide (couvertures), disponible (medecins) et active (mutuelles) pour améliorer la cohérence du vocabulaire';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE couvertures RENAME COLUMN actif TO valide');
        $this->addSql('ALTER TABLE medecins RENAME COLUMN actif TO disponible');
        $this->addSql('ALTER TABLE mutuelles RENAME COLUMN actif TO active');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE SCHEMA public');
        $this->addSql('ALTER TABLE mutuelles RENAME COLUMN active TO actif');
        $this->addSql('ALTER TABLE couvertures RENAME COLUMN valide TO actif');
        $this->addSql('ALTER TABLE medecins RENAME COLUMN disponible TO actif');
    }
}
