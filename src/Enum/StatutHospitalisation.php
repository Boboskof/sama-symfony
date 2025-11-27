<?php

namespace App\Enum;

/**
 * Statuts possibles d'une hospitalisation (strictement administratif)
 */
enum StatutHospitalisation: string
{
    case PROPOSEE = 'PROPOSEE';
    case PRE_ADMISSION = 'PRE_ADMISSION';
    case PLANIFIEE = 'PLANIFIEE';
    case ADMIS = 'ADMIS';
    case SORTIE = 'SORTIE';
    case ANNULEE = 'ANNULEE';

    public function label(): string
    {
        return match ($this) {
            self::PROPOSEE => 'Proposée',
            self::PRE_ADMISSION => 'Pré-admission',
            self::PLANIFIEE => 'Planifiée',
            self::ADMIS => 'Admis',
            self::SORTIE => 'Sortie',
            self::ANNULEE => 'Annulée',
        };
    }
}




