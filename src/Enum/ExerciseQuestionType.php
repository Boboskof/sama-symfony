<?php

namespace App\Enum;

/**
 * Type de question pour un exercice.
 */
enum ExerciseQuestionType: string
{
    case QCM = 'QCM';
    case TEXTE = 'TEXTE';
    case CASE_A_COCHER = 'CASE_A_COCHER';
}




