<?php

namespace App\Enum;

enum TypeDocument: string
{
    case ORDONNANCE = 'ORDONNANCE';
    case CERTIFICAT = 'CERTIFICAT';
    case FSE = 'FSE';
    case COMPTE_RENDU = 'COMPTE_RENDU';
    case RADIOGRAPHIE = 'RADIOGRAPHIE';
    case AUTRE = 'AUTRE';
}
