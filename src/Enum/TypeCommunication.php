<?php

namespace App\Enum;

/**
 * Types de communications médicales
 *
 * Définit les différents types de communications qui peuvent être envoyées
 * aux patients dans le cadre de leur suivi médical.
 */
enum TypeCommunication: string
{
    case RAPPEL_RDV = 'RAPPEL_RDV';
    case DEMANDE_DOC = 'DEMANDE_DOC';
    case CONFIRMATION_RDV = 'CONFIRMATION_RDV';
    case ANNULATION_RDV = 'ANNULATION_RDV';
    case RESULTATS_ANALYSES = 'RESULTATS_ANALYSES';
    case RAPPEL_VACCINATION = 'RAPPEL_VACCINATION';
    case CONVOCATION = 'CONVOCATION';
    case RELANCE_PAIEMENT = 'RELANCE_PAIEMENT';
    case INFORMATIONS_GENERALES = 'INFORMATIONS_GENERALES';
    case COMPTE_RENDU_DISPONIBLE = 'COMPTE_RENDU_DISPONIBLE';
}
