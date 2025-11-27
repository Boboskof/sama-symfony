<?php

namespace App\Enum;

enum StatutRendezVous: string
{
    case PLANIFIE = 'PLANIFIE';
    case CONFIRME = 'CONFIRME';
    case ANNULE = 'ANNULE';
    case TERMINE = 'TERMINE';
    case ABSENT = 'ABSENT';
}
