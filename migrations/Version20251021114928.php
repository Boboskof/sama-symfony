<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20251021114928 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Suppression du champ type de la table couvertures et mise à jour de l\'index unique';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('DROP INDEX uniq_patient_couv');
        $this->addSql('ALTER TABLE couvertures DROP type');
        $this->addSql('CREATE UNIQUE INDEX uniq_patient_couv ON couvertures (patient_id, mutuelle_id, numero)');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE SCHEMA public');
        $this->addSql('DROP INDEX uniq_patient_couv');
        $this->addSql('ALTER TABLE couvertures ADD type VARCHAR(20) NOT NULL');
        $this->addSql('CREATE UNIQUE INDEX uniq_patient_couv ON couvertures (patient_id, type, mutuelle_id, numero)');
    }
}
