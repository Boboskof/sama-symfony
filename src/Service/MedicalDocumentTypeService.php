<?php

namespace App\Service;

use App\Enum\TypeDocumentMedical;

/**
 * Service de gestion des types de documents médicaux
 *
 * Ce service fournit des méthodes utilitaires pour gérer
 * les différents types de documents médicaux et leurs contraintes.
 */
class MedicalDocumentTypeService
{
    /**
     * Obtenir tous les types de documents médicaux
     */
    public function getAllDocumentTypes(): array
    {
        return TypeDocumentMedical::cases();
    }

    /**
     * Obtenir les types de documents par catégorie
     */
    public function getDocumentTypesByCategory(string $category): array
    {
        return TypeDocumentMedical::getByCategory($category);
    }

    /**
     * Obtenir toutes les catégories disponibles
     */
    public function getAllCategories(): array
    {
        return TypeDocumentMedical::getAllCategories();
    }

    /**
     * Obtenir les informations complètes d'un type de document
     */
    public function getDocumentTypeInfo(TypeDocumentMedical $type): array
    {
        return [
            'value' => $type->value,
            'label' => $type->getLabel(),
            'category' => $type->getCategory(),
            'maxFileSize' => $type->getMaxFileSize(),
            'maxFileSizeMB' => round($type->getMaxFileSize() / 1024 / 1024, 1),
            'allowedExtensions' => $type->getAllowedExtensions(),
            'allowedMimeTypes' => $type->getAllowedMimeTypes(),
            'isMedicalImage' => $type->isMedicalImage(),
            'isExamResult' => $type->isExamResult(),
            'isMedicalReport' => $type->isMedicalReport()
        ];
    }

    /**
     * Obtenir la configuration complète de tous les types
     */
    public function getCompleteConfiguration(): array
    {
        $configuration = [];

        foreach (TypeDocumentMedical::cases() as $type) {
            $configuration[$type->value] = $this->getDocumentTypeInfo($type);
        }

        return $configuration;
    }

    /**
     * Obtenir la configuration groupée par catégorie
     */
    public function getConfigurationByCategory(): array
    {
        $configuration = [];

        foreach ($this->getAllCategories() as $category) {
            $types = $this->getDocumentTypesByCategory($category);
            $configuration[$category] = [];

            foreach ($types as $type) {
                $configuration[$category][$type->value] = $this->getDocumentTypeInfo($type);
            }
        }

        return $configuration;
    }

    /**
     * Valider un type de document
     */
    public function isValidDocumentType(string $type): bool
    {
        try {
            TypeDocumentMedical::from($type);
            return true;
        } catch (\ValueError) {
            return false;
        }
    }

    /**
     * Obtenir un type de document par sa valeur
     */
    public function getDocumentType(string $type): ?TypeDocumentMedical
    {
        try {
            return TypeDocumentMedical::from($type);
        } catch (\ValueError) {
            return null;
        }
    }

    /**
     * Obtenir les types de documents d'imagerie médicale
     */
    public function getMedicalImageTypes(): array
    {
        return array_filter(
            TypeDocumentMedical::cases(),
            fn ($type) => $type->isMedicalImage()
        );
    }

    /**
     * Obtenir les types de documents de résultats d'examens
     */
    public function getExamResultTypes(): array
    {
        return array_filter(
            TypeDocumentMedical::cases(),
            fn ($type) => $type->isExamResult()
        );
    }

    /**
     * Obtenir les types de documents de comptes-rendus
     */
    public function getMedicalReportTypes(): array
    {
        return array_filter(
            TypeDocumentMedical::cases(),
            fn ($type) => $type->isMedicalReport()
        );
    }

    /**
     * Obtenir les types de documents par taille maximale
     */
    public function getDocumentTypesByMaxSize(int $maxSizeMB): array
    {
        $maxSizeBytes = $maxSizeMB * 1024 * 1024;

        return array_filter(
            TypeDocumentMedical::cases(),
            fn ($type) => $type->getMaxFileSize() === $maxSizeBytes
        );
    }

    /**
     * Obtenir les extensions autorisées pour un type de document
     * 
     * Retourne les extensions normalisées en minuscules pour une comparaison insensible à la casse
     */
    public function getAllowedExtensionsForType(string $type): array
    {
        $documentType = $this->getDocumentType($type);
        if (!$documentType) {
            return [];
        }
        
        // Normaliser les extensions en minuscules (insensible à la casse)
        $extensions = $documentType->getAllowedExtensions();
        return array_map(function($ext) {
            return strtolower(trim($ext));
        }, $extensions);
    }

    /**
     * Obtenir les types MIME autorisés pour un type de document
     */
    public function getAllowedMimeTypesForType(string $type): array
    {
        $documentType = $this->getDocumentType($type);
        return $documentType ? $documentType->getAllowedMimeTypes() : [];
    }

    /**
     * Obtenir la taille maximale pour un type de document
     */
    public function getMaxFileSizeForType(string $type): int
    {
        $documentType = $this->getDocumentType($type);
        return $documentType ? $documentType->getMaxFileSize() : 0;
    }

    /**
     * Vérifier si une extension est autorisée pour un type de document
     */
    public function isExtensionAllowedForType(string $type, string $extension): bool
    {
        $allowedExtensions = $this->getAllowedExtensionsForType($type);
        return in_array(strtolower($extension), $allowedExtensions);
    }

    /**
     * Vérifier si un type MIME est autorisé pour un type de document
     */
    public function isMimeTypeAllowedForType(string $type, string $mimeType): bool
    {
        $allowedMimeTypes = $this->getAllowedMimeTypesForType($type);
        return in_array($mimeType, $allowedMimeTypes);
    }

    /**
     * Obtenir les statistiques des types de documents
     */
    public function getStatistics(): array
    {
        $types = TypeDocumentMedical::cases();
        $categories = $this->getAllCategories();

        return [
            'total_types' => count($types),
            'total_categories' => count($categories),
            'medical_images' => count($this->getMedicalImageTypes()),
            'exam_results' => count($this->getExamResultTypes()),
            'medical_reports' => count($this->getMedicalReportTypes()),
            'categories' => array_map(function ($category) {
                return [
                    'name' => $category,
                    'count' => count($this->getDocumentTypesByCategory($category))
                ];
            }, $categories)
        ];
    }

    /**
     * Rechercher des types de documents par terme
     */
    public function searchDocumentTypes(string $searchTerm): array
    {
        $searchTerm = strtolower($searchTerm);
        $results = [];

        foreach (TypeDocumentMedical::cases() as $type) {
            $label = strtolower($type->getLabel());
            $category = strtolower($type->getCategory());
            $value = strtolower($type->value);

            if (str_contains($label, $searchTerm) ||
                str_contains($category, $searchTerm) ||
                str_contains($value, $searchTerm)) {
                $results[] = $this->getDocumentTypeInfo($type);
            }
        }

        return $results;
    }
}
