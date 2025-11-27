<?php

namespace App\Enum;

/**
 * Type d'exercice pédagogique.
 */
enum ExerciseType: string
{
    case QCM = 'QCM';
    case CAS_PRATIQUE = 'CAS_PRATIQUE';
    case TRANSCRIPTION = 'TRANSCRIPTION';
    case ETUDE_DOCUMENT = 'ETUDE_DOCUMENT';
}




