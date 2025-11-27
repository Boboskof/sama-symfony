<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Migration pour traduire les statuts d'hospitalisation en français
 */
final class Version20251112084343 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Traduit les statuts d\'hospitalisation de l\'anglais vers le français (proposed -> PROPOSEE, scheduled -> PLANIFIEE, admitted -> ADMIS, discharged -> SORTIE, cancelled -> ANNULEE)';
    }

    public function up(Schema $schema): void
    {
        // Mettre à jour les valeurs de statut d'hospitalisation en français
        $this->addSql("UPDATE hospitalisations SET statut = 'PROPOSEE' WHERE statut = 'proposed'");
        $this->addSql("UPDATE hospitalisations SET statut = 'PRE_ADMISSION' WHERE statut = 'pre_admission'");
        $this->addSql("UPDATE hospitalisations SET statut = 'PLANIFIEE' WHERE statut = 'scheduled'");
        $this->addSql("UPDATE hospitalisations SET statut = 'ADMIS' WHERE statut = 'admitted'");
        $this->addSql("UPDATE hospitalisations SET statut = 'SORTIE' WHERE statut = 'discharged'");
        $this->addSql("UPDATE hospitalisations SET statut = 'ANNULEE' WHERE statut = 'cancelled'");
    }

    public function down(Schema $schema): void
    {
        // Revenir aux valeurs en anglais (pour rollback)
        $this->addSql("UPDATE hospitalisations SET statut = 'proposed' WHERE statut = 'PROPOSEE'");
        $this->addSql("UPDATE hospitalisations SET statut = 'pre_admission' WHERE statut = 'PRE_ADMISSION'");
        $this->addSql("UPDATE hospitalisations SET statut = 'scheduled' WHERE statut = 'PLANIFIEE'");
        $this->addSql("UPDATE hospitalisations SET statut = 'admitted' WHERE statut = 'ADMIS'");
        $this->addSql("UPDATE hospitalisations SET statut = 'discharged' WHERE statut = 'SORTIE'");
        $this->addSql("UPDATE hospitalisations SET statut = 'cancelled' WHERE statut = 'ANNULEE'");
    }
}
