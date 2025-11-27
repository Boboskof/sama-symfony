<?php

namespace App\Enum;

/**
 * Enum des justificatifs requis pour compléter un dossier patient
 */
enum JustificatifRequis: string
{
    case CARTE_IDENTITE = 'CARTE_IDENTITE';
    case CARTE_VITALE = 'CARTE_VITALE';
    case CONTACTS_URGENCE = 'CONTACTS_URGENCE';
    case CARTE_MUTUELLE = 'CARTE_MUTUELLE';

    /**
     * Retourne le libellé du justificatif
     */
    public function label(): string
    {
        return match($this) {
            self::CARTE_IDENTITE => 'Carte d\'identité',
            self::CARTE_VITALE => 'Carte vitale',
            self::CONTACTS_URGENCE => 'Formulaire de contacts d\'urgence',
            self::CARTE_MUTUELLE => 'Carte mutuelle',
        };
    }

    /**
     * Retourne le type de document correspondant (TypeDocumentMedical)
     */
    public function getDocumentType(): string
    {
        return match($this) {
            self::CARTE_IDENTITE => 'CARTE_IDENTITE',
            self::CARTE_VITALE => 'CARTE_VITALE',
            self::CONTACTS_URGENCE => 'CONTACTS_URGENCE',
            self::CARTE_MUTUELLE => 'CARTE_MUTUELLE',
        };
    }

    /**
     * Retourne tous les justificatifs requis
     */
    public static function getAllRequired(): array
    {
        return self::cases();
    }
}

