<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20251023115743 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Refactorisation de la table couvertures : renommage numero en numero_adherent, mutuelle_id devient obligatoire, nouveau champ organisme_secu dans patients';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('DROP INDEX uniq_patient_couv');
        $this->addSql('ALTER TABLE couvertures ADD numero_adherent VARCHAR(50) NOT NULL');
        $this->addSql('ALTER TABLE couvertures DROP numero');
        $this->addSql('ALTER TABLE couvertures ALTER mutuelle_id SET NOT NULL');
        $this->addSql('CREATE UNIQUE INDEX uniq_patient_mutuelle ON couvertures (patient_id, mutuelle_id)');
        $this->addSql('ALTER TABLE mutuelles ADD numero_adherent VARCHAR(50) DEFAULT NULL');
        $this->addSql('ALTER TABLE patients ADD organisme_secu VARCHAR(100) DEFAULT NULL');
        $this->addSql('ALTER TABLE patients ALTER genre DROP DEFAULT');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE SCHEMA public');
        $this->addSql('DROP INDEX uniq_patient_mutuelle');
        $this->addSql('ALTER TABLE couvertures ADD numero VARCHAR(64) NOT NULL');
        $this->addSql('ALTER TABLE couvertures DROP numero_adherent');
        $this->addSql('ALTER TABLE couvertures ALTER mutuelle_id DROP NOT NULL');
        $this->addSql('CREATE UNIQUE INDEX uniq_patient_couv ON couvertures (patient_id, mutuelle_id, numero)');
        $this->addSql('ALTER TABLE patients DROP organisme_secu');
        $this->addSql('ALTER TABLE patients ALTER genre SET DEFAULT \'Mr\'');
        $this->addSql('ALTER TABLE mutuelles DROP numero_adherent');
    }
}
