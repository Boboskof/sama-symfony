<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20251020105258 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Ajout du champ reminder_sent et updated_at à la table rendez_vous pour le système de rappels automatiques';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE rendez_vous ADD reminder_sent BOOLEAN DEFAULT false NOT NULL');
        $this->addSql('ALTER TABLE rendez_vous ADD updated_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE SCHEMA public');
        $this->addSql('ALTER TABLE rendez_vous DROP reminder_sent');
        $this->addSql('ALTER TABLE rendez_vous DROP updated_at');
    }
}
