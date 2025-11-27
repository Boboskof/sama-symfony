<?php

namespace App\Enum;

enum StatutCommunication: string
{
    case BROUILLON = 'BROUILLON';
    case ENVOYE = 'ENVOYE';
    case ECHEC = 'ECHEC';
}
