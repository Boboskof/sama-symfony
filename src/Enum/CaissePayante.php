<?php

namespace App\Enum;

/**
 * Enum des caisses d'assurance maladie payantes
 */
enum CaissePayante: string
{
    case CPAM = 'CPAM';            // CPAM de [ville / département]
    case CGSS = 'CGSS';            // CGSS de [DOM]
    case MSA = 'MSA';              // MSA [département / région]
    case CNMSS = 'CNMSS';          // Caisse Nationale Militaires
    case ENIM = 'ENIM';            // Établissement National des Invalides de la Marine (marins)
    case CANSSM = 'CANSSM';        // Caisse Autonome Nationale Sécurité Sociale dans les Mines
    case CPR_SNCF = 'CPR_SNCF';    // Caisse de Prévoyance et de Retraite SNCF
    case RATP = 'RATP';            // Caisse de coordination des assurances sociales – RATP
    case CAMIEG = 'CAMIEG';        // Caisse d'Assurance Maladie des Industries Électriques et Gazières
    case AUTRE = 'AUTRE';          // Autre

    /**
     * Libellé lisible pour affichage
     */
    public function label(): string
    {
        return match ($this) {
            self::CPAM => 'CPAM (Caisse Primaire d’Assurance Maladie)',
            self::CGSS => 'CGSS (DOM)',
            self::MSA => 'MSA (Mutualité Sociale Agricole)',
            self::CNMSS => 'CNMSS (Militaires)',
            self::ENIM => 'ENIM (Marins)',
            self::CANSSM => 'CANSSM (Mines)',
            self::CPR_SNCF => 'CPR SNCF',
            self::RATP => 'Caisse de coordination des assurances sociales – RATP',
            self::CAMIEG => 'CAMIEG',
            self::AUTRE => 'Autre',
        };
    }

    /**
     * Indique si un complément de localisation est attendu (ville/département/région)
     */
    public function requiresLocationInfo(): bool
    {
        return match ($this) {
            self::CPAM, self::CGSS, self::MSA => true,
            default => false,
        };
    }
}




















