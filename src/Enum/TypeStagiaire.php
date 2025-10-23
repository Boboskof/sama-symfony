<?php

namespace App\Enum;

/**
 * Enum TypeStagiaire - Types de stagiaires dans le cabinet médical
 * 
 * Cette enum définit les différents types de stagiaires qui peuvent
 * être accueillis dans le cabinet médical SAMA, avec leurs libellés
 * correspondants pour l'affichage dans les interfaces.
 * 
 * @author Borys web5
 * @version 1.0
 */
enum TypeStagiaire: string
{
    case SECRETAIRE_MEDICAL = 'SECRETAIRE_MEDICAL';
    case AMA = 'AMA';
    case AUTRE = 'AUTRE';
    
    /**
     * Récupère le libellé du type de stagiaire
     * 
     * @return string Libellé affiché dans l'interface
     */
    public function getLibelle(): string
    {
        return match($this) {
            self::SECRETAIRE_MEDICAL => 'Secrétaire médical',
            self::AMA => 'Assistant médico-administratif (AMA)',
            self::AUTRE => 'Autre type de stagiaire'
        };
    }
    
    /**
     * Récupère la description détaillée du type de stagiaire
     * 
     * @return string Description pour l'aide contextuelle
     */
    public function getDescription(): string
    {
        return match($this) {
            self::SECRETAIRE_MEDICAL => 'Stagiaire en secrétariat médical - Gestion administrative et accueil patients',
            self::AMA => 'Assistant médico-administratif - Gestion administrative avancée et coordination',
            self::AUTRE => 'Autre type de stagiaire - Précisez le type dans les notes'
        };
    }
    
    /**
     * Récupère tous les types disponibles
     * 
     * @return array Liste des types avec leurs valeurs et libellés
     */
    public static function getChoices(): array
    {
        $choices = [];
        foreach (self::cases() as $case) {
            $choices[$case->getLibelle()] = $case->value;
        }
        return $choices;
    }
}
