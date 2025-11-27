<?php

namespace App\Enum;

/**
 * Statut d'une assignation d'exercice à un stagiaire.
 */
enum ExerciseAssignmentStatus: string
{
    case ASSIGNED = 'ASSIGNED';
    case IN_PROGRESS = 'IN_PROGRESS';
    case DONE = 'DONE';
}




