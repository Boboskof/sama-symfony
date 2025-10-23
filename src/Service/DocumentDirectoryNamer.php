<?php

namespace App\Service;

use App\Entity\Document;
use Vich\UploaderBundle\Mapping\PropertyMapping;
use Vich\UploaderBundle\Naming\DirectoryNamerInterface;

/**
 * Service de nommage des répertoires pour les documents médicaux
 * 
 * Ce service implémente l'interface DirectoryNamerInterface de VichUploaderBundle
 * pour organiser automatiquement les fichiers uploadés dans une structure
 * hiérarchique par patient et type de document.
 * 
 * Structure générée : /uploads/documents/{patientId}/{type}/
 * 
 * @author Borys web5
 * @version 1.0
 */
class DocumentDirectoryNamer implements DirectoryNamerInterface
{
    /**
     * Génère le nom du répertoire pour un document médical
     * 
     * Cette méthode est appelée automatiquement par VichUploaderBundle
     * lors de l'upload d'un fichier. Elle détermine dans quel répertoire
     * le fichier doit être stocké selon le patient et le type de document.
     * 
     * Structure de répertoires générée :
     * - {patientId}/ : Répertoire principal du patient (UUID)
     * - {patientId}/{type}/ : Sous-répertoire par type de document
     * 
     * Exemples :
     * - 123e4567-e89b-12d3-a456-426614174000/compte_rendu/
     * - 123e4567-e89b-12d3-a456-426614174000/radiographie/
     * - 123e4567-e89b-12d3-a456-426614174000/ordonnance/
     * 
     * @param object $object Objet Document à traiter
     * @param PropertyMapping $mapping Mapping de propriété VichUploaderBundle
     * 
     * @return string Nom du répertoire (chemin relatif)
     */
    public function directoryName($object, PropertyMapping $mapping): string
    {
        // Vérifier que l'objet est bien une instance de Document
        if (!$object instanceof Document) {
            return 'default';
        }

        try {
            // Récupérer le patient associé au document
            $patient = $object->getPatient();
            if (!$patient || !$patient->getId()) {
                return 'default';
            }

            // Extraire l'ID du patient (UUID) et le type de document
            $patientId = $patient->getId()->toString();
            $type = strtolower($object->getType()->value);
            
            // Nettoyer le type pour éviter les caractères problématiques dans le nom de répertoire
            // Remplace tous les caractères non alphanumériques (sauf _ et -) par des underscores
            $type = preg_replace('/[^a-z0-9_-]/', '_', $type);
            
            // Construire le chemin du répertoire : {patientId}/{type}
            return sprintf('%s/%s', $patientId, $type);
            
        } catch (\Exception $e) {
            // En cas d'erreur (patient non trouvé, type invalide, etc.),
            // retourner un répertoire par défaut pour éviter l'échec de l'upload
            return 'default';
        }
    }
}
