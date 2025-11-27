<?php

namespace App\Controller;

use App\Service\MedicalDocumentTypeService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/api/medical-document-types', name: 'api_medical_document_types_')]
class MedicalDocumentTypeController extends AbstractController
{
    public function __construct(
        private MedicalDocumentTypeService $medicalDocumentTypeService
    ) {
    }

    /**
     * Obtenir tous les types de documents médicaux
     */
    #[Route('', name: 'all', methods: ['GET'])]
    #[IsGranted('ROLE_STAGIAIRE')]
    public function getAllDocumentTypes(): JsonResponse
    {
        $types = $this->medicalDocumentTypeService->getAllDocumentTypes();
        $configuration = $this->buildConfigurationArray($types);

        return $this->json([
            'types' => $configuration,
            'total' => count($configuration)
        ]);
    }

    /**
     * Obtenir la configuration complète
     */
    #[Route('/config', name: 'config', methods: ['GET'])]
    #[IsGranted('ROLE_STAGIAIRE')]
    public function getCompleteConfiguration(): JsonResponse
    {
        return $this->json([
            'configuration' => $this->medicalDocumentTypeService->getCompleteConfiguration(),
            'by_category' => $this->medicalDocumentTypeService->getConfigurationByCategory(),
            'statistics' => $this->medicalDocumentTypeService->getStatistics()
        ]);
    }

    /**
     * Obtenir les types de documents par catégorie
     */
    #[Route('/category/{category}', name: 'by_category', methods: ['GET'])]
    #[IsGranted('ROLE_STAGIAIRE')]
    public function getDocumentTypesByCategory(string $category): JsonResponse
    {
        $types = $this->medicalDocumentTypeService->getDocumentTypesByCategory($category);
        $configuration = $this->buildConfigurationArray($types);

        return $this->json([
            'category' => $category,
            'types' => $configuration,
            'count' => count($configuration)
        ]);
    }

    /**
     * Obtenir toutes les catégories disponibles
     */
    #[Route('/categories', name: 'categories', methods: ['GET'])]
    #[IsGranted('ROLE_STAGIAIRE')]
    public function getAllCategories(): JsonResponse
    {
        $categories = $this->medicalDocumentTypeService->getAllCategories();

        return $this->json([
            'categories' => $categories,
            'count' => count($categories)
        ]);
    }

    /**
     * Obtenir les informations d'un type de document spécifique
     */
    #[Route('/{type}', name: 'type_info', methods: ['GET'])]
    #[IsGranted('ROLE_STAGIAIRE')]
    public function getDocumentTypeInfo(string $type): JsonResponse
    {
        $documentType = $this->medicalDocumentTypeService->getDocumentType($type);

        if (!$documentType) {
            return $this->json(['error' => 'Type de document non trouvé'], 404);
        }

        return $this->json([
            'type' => $this->medicalDocumentTypeService->getDocumentTypeInfo($documentType)
        ]);
    }

    /**
     * Obtenir les types de documents d'imagerie médicale
     */
    #[Route('/medical-images', name: 'medical_images', methods: ['GET'])]
    #[IsGranted('ROLE_STAGIAIRE')]
    public function getMedicalImageTypes(): JsonResponse
    {
        $types = $this->medicalDocumentTypeService->getMedicalImageTypes();
        $configuration = $this->buildConfigurationArray($types);

        return $this->json([
            'types' => $configuration,
            'count' => count($configuration)
        ]);
    }

    /**
     * Obtenir les types de documents de résultats d'examens
     */
    #[Route('/exam-results', name: 'exam_results', methods: ['GET'])]
    #[IsGranted('ROLE_STAGIAIRE')]
    public function getExamResultTypes(): JsonResponse
    {
        $types = $this->medicalDocumentTypeService->getExamResultTypes();
        $configuration = $this->buildConfigurationArray($types);

        return $this->json([
            'types' => $configuration,
            'count' => count($configuration)
        ]);
    }

    /**
     * Obtenir les types de documents de comptes-rendus
     */
    #[Route('/medical-reports', name: 'medical_reports', methods: ['GET'])]
    #[IsGranted('ROLE_STAGIAIRE')]
    public function getMedicalReportTypes(): JsonResponse
    {
        $types = $this->medicalDocumentTypeService->getMedicalReportTypes();
        $configuration = $this->buildConfigurationArray($types);

        return $this->json([
            'types' => $configuration,
            'count' => count($configuration)
        ]);
    }

    /**
     * Obtenir les extensions autorisées pour un type de document
     */
    #[Route('/{type}/extensions', name: 'type_extensions', methods: ['GET'])]
    #[IsGranted('ROLE_STAGIAIRE')]
    public function getAllowedExtensionsForType(string $type): JsonResponse
    {
        $extensions = $this->medicalDocumentTypeService->getAllowedExtensionsForType($type);

        if (empty($extensions)) {
            return $this->json(['error' => 'Type de document non trouvé'], 404);
        }

        return $this->json([
            'type' => $type,
            'extensions' => $extensions,
            'count' => count($extensions)
        ]);
    }

    /**
     * Obtenir les types MIME autorisés pour un type de document
     */
    #[Route('/{type}/mime-types', name: 'type_mime_types', methods: ['GET'])]
    #[IsGranted('ROLE_STAGIAIRE')]
    public function getAllowedMimeTypesForType(string $type): JsonResponse
    {
        $mimeTypes = $this->medicalDocumentTypeService->getAllowedMimeTypesForType($type);

        if (empty($mimeTypes)) {
            return $this->json(['error' => 'Type de document non trouvé'], 404);
        }

        return $this->json([
            'type' => $type,
            'mime_types' => $mimeTypes,
            'count' => count($mimeTypes)
        ]);
    }

    /**
     * Obtenir la taille maximale pour un type de document
     */
    #[Route('/{type}/max-size', name: 'type_max_size', methods: ['GET'])]
    #[IsGranted('ROLE_STAGIAIRE')]
    public function getMaxFileSizeForType(string $type): JsonResponse
    {
        $maxSize = $this->medicalDocumentTypeService->getMaxFileSizeForType($type);

        if ($maxSize === 0) {
            return $this->json(['error' => 'Type de document non trouvé'], 404);
        }

        return $this->json([
            'type' => $type,
            'max_size_bytes' => $maxSize,
            'max_size_mb' => round($maxSize / 1024 / 1024, 1)
        ]);
    }

    /**
     * Vérifier si une extension est autorisée pour un type de document
     */
    #[Route('/{type}/validate-extension/{extension}', name: 'validate_extension', methods: ['GET'])]
    #[IsGranted('ROLE_STAGIAIRE')]
    public function validateExtensionForType(string $type, string $extension): JsonResponse
    {
        $isAllowed = $this->medicalDocumentTypeService->isExtensionAllowedForType($type, $extension);

        return $this->json([
            'type' => $type,
            'extension' => $extension,
            'is_allowed' => $isAllowed
        ]);
    }

    /**
     * Vérifier si un type MIME est autorisé pour un type de document
     */
    #[Route('/{type}/validate-mime-type', name: 'validate_mime_type', methods: ['POST'])]
    #[IsGranted('ROLE_STAGIAIRE')]
    public function validateMimeTypeForType(string $type, \Symfony\Component\HttpFoundation\Request $request): JsonResponse
    {
        $data = json_decode($request->getContent(), true);
        $mimeType = $data['mime_type'] ?? null;

        if (!$mimeType) {
            return $this->json(['error' => 'mime_type est requis'], 400);
        }

        $isAllowed = $this->medicalDocumentTypeService->isMimeTypeAllowedForType($type, $mimeType);

        return $this->json([
            'type' => $type,
            'mime_type' => $mimeType,
            'is_allowed' => $isAllowed
        ]);
    }

    /**
     * Rechercher des types de documents
     */
    #[Route('/search', name: 'search', methods: ['GET'])]
    #[IsGranted('ROLE_STAGIAIRE')]
    public function searchDocumentTypes(\Symfony\Component\HttpFoundation\Request $request): JsonResponse
    {
        $searchTerm = $request->query->get('q', '');

        if (empty($searchTerm)) {
            return $this->json(['error' => 'Paramètre de recherche q est requis'], 400);
        }

        $results = $this->medicalDocumentTypeService->searchDocumentTypes($searchTerm);

        return $this->json([
            'search_term' => $searchTerm,
            'results' => $results,
            'count' => count($results)
        ]);
    }

    /**
     * Obtenir les statistiques des types de documents
     */
    #[Route('/statistics', name: 'statistics', methods: ['GET'])]
    #[IsGranted('ROLE_FORMATEUR')]
    public function getStatistics(): JsonResponse
    {
        return $this->json($this->medicalDocumentTypeService->getStatistics());
    }

    /**
     * Construit un tableau de configuration à partir d'une liste de types
     *
     * @param array $types Liste des types de documents
     * @return array Tableau de configuration
     */
    private function buildConfigurationArray(array $types): array
    {
        $configuration = [];
        foreach ($types as $type) {
            $configuration[] = $this->medicalDocumentTypeService->getDocumentTypeInfo($type);
        }
        return $configuration;
    }
}
