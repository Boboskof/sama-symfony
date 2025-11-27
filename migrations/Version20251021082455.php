<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20251021082455 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Migration vide (annulée ou test)';
    }

    public function up(Schema $schema): void
    {
        // Migration vide - aucune modification de schéma
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE SCHEMA public');
    }
}
