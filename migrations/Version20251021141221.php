<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20251021141221 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Ajout des champs type_stagiaire et section à la table users pour gérer les stagiaires';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE users ADD type_stagiaire VARCHAR(255) DEFAULT NULL');
        $this->addSql('ALTER TABLE users ADD section VARCHAR(100) DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE SCHEMA public');
        $this->addSql('ALTER TABLE users DROP type_stagiaire');
        $this->addSql('ALTER TABLE users DROP section');
    }
}
