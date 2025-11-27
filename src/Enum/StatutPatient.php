<?php

namespace App\Enum;

enum StatutPatient: string
{
    case ACTIF = 'ACTIF';
    case INACTIF = 'INACTIF';
    case DECEDE = 'DECEDE';

    public function label(): string
    {
        return match ($this) {
            self::ACTIF => 'Actif',
            self::INACTIF => 'Inactif',
            self::DECEDE => 'Décédé',
        };
    }
}

















