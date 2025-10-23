<?php

namespace App\Controller;

use App\Entity\Document;
use App\Entity\Patient;
use App\Enum\TypeDocument;
use App\Service\DocumentStorageService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Contrôleur API pour la gestion des documents médicaux
 * 
 * Ce contrôleur fournit une API REST complète pour la gestion des documents
 * médicaux, incluant l'upload, la consultation, l'archivage et la suppression
 * des documents associés aux patients.
 * 
 * Fonctionnalités principales :
 * - CRUD complet des documents
 * - Upload de fichiers avec validation
 * - Recherche et filtrage avancés
 * - Gestion des quotas et statistiques
 * - Archivage et restauration
 * - Téléchargement et prévisualisation
 * 
 * @author Borys web5
 * @version 1.0
 */
#[Route('/api/documents')]
#[IsGranted('ROLE_USER')]
class DocumentController extends AbstractController
{
    /**
     * Constructeur du contrôleur de documents
     * 
     * @param DocumentStorageService $documentStorageService Service de gestion du stockage des documents
     */
    public function __construct(
        private DocumentStorageService $documentStorageService
    ) {}

    /**
     * Lister les documents d'un patient avec filtres et pagination
     * 
     * Cette méthode permet de récupérer la liste des documents d'un patient
     * avec des options de filtrage avancées (type, dates, statut d'archivage)
     * et de pagination.
     * 
     * Paramètres de requête supportés :
     * - type: Type de document à filtrer
     * - date_from: Date de début pour filtrer par période
     * - date_to: Date de fin pour filtrer par période
     * - archived: Filtrer par statut d'archivage (true/false)
     * - search: Terme de recherche dans les noms de fichiers
     * - page: Numéro de page (défaut: 1)
     * - per_page: Nombre d'éléments par page (défaut: 25)
     * 
     * @param Request $request Requête HTTP
     * @param string $patientId ID du patient (UUID)
     * 
     * @return JsonResponse Liste paginée des documents avec métadonnées
     */
    #[Route('/patient/{patientId}', name: 'app_document_index', methods: ['GET'])]
    public function index(Request $request, string $patientId): JsonResponse
    {
        $patient = $this->getDoctrine()->getRepository(Patient::class)->find($patientId);
        
        if (!$patient) {
            return $this->json([
                'error' => 'Patient non trouvé'
            ], Response::HTTP_NOT_FOUND);
        }

        $type = $request->query->get('type') ? TypeDocument::from($request->query->get('type')) : null;
        $dateFrom = $request->query->get('date_from') ? new \DateTime($request->query->get('date_from')) : null;
        $dateTo = $request->query->get('date_to') ? new \DateTime($request->query->get('date_to')) : null;
        $archived = $request->query->get('archived') !== null ? (bool) $request->query->get('archived') : null;
        $search = $request->query->get('search');
        $page = (int) $request->query->get('page', 1);
        $perPage = min(100, (int) $request->query->get('per_page', 25));

        [$documents, $total] = $this->documentStorageService->searchDocuments(
            $patient,
            $type,
            $dateFrom,
            $dateTo,
            $archived,
            $search,
            $page,
            $perPage
        );

        return $this->json([
            'data' => array_map([$this, 'serializeDocument'], $documents),
            'pagination' => [
                'current_page' => $page,
                'per_page' => $perPage,
                'total' => $total,
                'total_pages' => ceil($total / $perPage),
            ],
            'filters' => [
                'type' => $type?->value,
                'date_from' => $dateFrom?->format('Y-m-d'),
                'date_to' => $dateTo?->format('Y-m-d'),
                'archived' => $archived,
                'search' => $search,
            ],
            'statistics' => $this->documentStorageService->getDocumentStatistics($patient),
            'quota' => $this->documentStorageService->checkQuotaForPatient($patient)
        ]);
    }

    /**
     * Afficher les détails d'un document spécifique
     * 
     * Cette méthode retourne les informations complètes d'un document,
     * incluant toutes ses métadonnées et les URLs d'accès.
     * 
     * @param Document $document Document à afficher (résolu automatiquement par l'ID dans l'URL)
     * 
     * @return JsonResponse Détails complets du document
     */
    #[Route('/{id}', name: 'app_document_show', methods: ['GET'])]
    public function show(Document $document): JsonResponse
    {
        return $this->json([
            'data' => $this->serializeDocument($document, true)
        ]);
    }

    /**
     * Uploader un nouveau document pour un patient
     * 
     * Cette méthode gère l'upload d'un nouveau document médical pour un patient.
     * Le fichier est validé selon le type de document et les contraintes définies.
     * 
     * Paramètres de la requête :
     * - file: Fichier à uploader (multipart/form-data)
     * - type: Type de document médical (optionnel, défaut: AUTRE)
     * - tags: Tags JSON pour catégoriser le document (optionnel)
     * 
     * @param Request $request Requête HTTP contenant le fichier et les métadonnées
     * @param string $patientId ID du patient (UUID)
     * 
     * @return JsonResponse Document créé ou erreur de validation
     */
    #[Route('/patient/{patientId}/upload', name: 'app_document_upload', methods: ['POST'])]
    public function upload(Request $request, string $patientId): JsonResponse
    {
        $patient = $this->getDoctrine()->getRepository(Patient::class)->find($patientId);
        
        if (!$patient) {
            return $this->json([
                'error' => 'Patient non trouvé'
            ], Response::HTTP_NOT_FOUND);
        }

        $file = $request->files->get('file');
        if (!$file) {
            return $this->json([
                'error' => 'Aucun fichier fourni'
            ], Response::HTTP_BAD_REQUEST);
        }

        $type = $request->request->get('type', TypeDocument::AUTRE->value);
        $tags = $request->request->get('tags');

        try {
            $typeEnum = TypeDocument::from($type);
            $tagsArray = $tags ? json_decode($tags, true) : null;

            $document = $this->documentStorageService->uploadDocument(
                $patient,
                $file,
                $typeEnum,
                $tagsArray
            );

            return $this->json([
                'data' => $this->serializeDocument($document, true)
            ], Response::HTTP_CREATED);

        } catch (\InvalidArgumentException $e) {
            return $this->json([
                'error' => $e->getMessage()
            ], Response::HTTP_BAD_REQUEST);
        } catch (\Exception $e) {
            return $this->json([
                'error' => 'Erreur lors de l\'upload: ' . $e->getMessage()
            ], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    /**
     * Télécharger un document
     * 
     * Cette méthode permet de télécharger le fichier physique d'un document.
     * Le fichier est streamé pour optimiser les performances avec les gros fichiers.
     * 
     * @param Document $document Document à télécharger (résolu automatiquement par l'ID)
     * 
     * @return Response Fichier téléchargé ou erreur si non trouvé
     */
    #[Route('/{id}/download', name: 'app_document_download', methods: ['GET'])]
    public function download(Document $document): Response
    {
        if (!$this->documentStorageService->fileExists($document)) {
            return $this->json([
                'error' => 'Fichier non trouvé'
            ], Response::HTTP_NOT_FOUND);
        }

        $filePath = $this->documentStorageService->getFilePath($document);
        
        if (!file_exists($filePath)) {
            return $this->json([
                'error' => 'Fichier non accessible'
            ], Response::HTTP_NOT_FOUND);
        }

        $response = new StreamedResponse();
        $response->setCallback(function() use ($filePath) {
            $handle = fopen($filePath, 'rb');
            while (!feof($handle)) {
                echo fread($handle, 1024);
                flush();
            }
            fclose($handle);
        });

        $response->headers->set('Content-Type', $document->getMimeType());
        $response->headers->set('Content-Disposition', 
            sprintf('attachment; filename="%s"', $document->getOriginalName()));

        return $response;
    }

    /**
     * Prévisualiser un document dans le navigateur
     * 
     * Cette méthode permet d'afficher un document directement dans le navigateur
     * sans le télécharger. Supporte les images et les PDFs.
     * 
     * @param Document $document Document à prévisualiser (résolu automatiquement par l'ID)
     * 
     * @return Response Document affiché dans le navigateur ou erreur si non trouvé
     */
    #[Route('/{id}/preview', name: 'app_document_preview', methods: ['GET'])]
    public function preview(Document $document): Response
    {
        if (!$this->documentStorageService->fileExists($document)) {
            return $this->json([
                'error' => 'Fichier non trouvé'
            ], Response::HTTP_NOT_FOUND);
        }

        $filePath = $this->documentStorageService->getFilePath($document);
        
        if (!file_exists($filePath)) {
            return $this->json([
                'error' => 'Fichier non accessible'
            ], Response::HTTP_NOT_FOUND);
        }

        // Pour les images, on peut les afficher directement
        if (str_starts_with($document->getMimeType(), 'image/')) {
            $response = new StreamedResponse();
            $response->setCallback(function() use ($filePath) {
                readfile($filePath);
            });
            
            $response->headers->set('Content-Type', $document->getMimeType());
            $response->headers->set('Content-Disposition', 'inline');
            
            return $response;
        }

        // Pour les PDFs, on peut aussi les afficher
        if ($document->getMimeType() === 'application/pdf') {
            $response = new StreamedResponse();
            $response->setCallback(function() use ($filePath) {
                readfile($filePath);
            });
            
            $response->headers->set('Content-Type', 'application/pdf');
            $response->headers->set('Content-Disposition', 'inline');
            
            return $response;
        }

        // Pour les autres types, rediriger vers le téléchargement
        return $this->redirectToRoute('app_document_download', ['id' => $document->getId()]);
    }

    /**
     * Archiver un document
     * 
     * Cette méthode marque un document comme archivé. Un document archivé
     * reste accessible mais n'apparaît plus dans les recherches par défaut
     * et ne compte plus dans les quotas.
     * 
     * @param Document $document Document à archiver (résolu automatiquement par l'ID)
     * 
     * @return JsonResponse Document archivé avec date d'archivage mise à jour
     */
    #[Route('/{id}/archive', name: 'app_document_archive', methods: ['POST'])]
    public function archive(Document $document): JsonResponse
    {
        try {
            $document = $this->documentStorageService->archiveDocument($document);

            return $this->json([
                'data' => $this->serializeDocument($document, true)
            ]);

        } catch (\Exception $e) {
            return $this->json([
                'error' => 'Erreur lors de l\'archivage: ' . $e->getMessage()
            ], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    /**
     * Restaurer un document archivé
     * 
     * Cette méthode annule l'archivage d'un document. Le document redevient
     * accessible et compte à nouveau dans les quotas.
     * 
     * @param Document $document Document à restaurer (résolu automatiquement par l'ID)
     * 
     * @return JsonResponse Document restauré avec date d'archivage supprimée
     */
    #[Route('/{id}/restore', name: 'app_document_restore', methods: ['POST'])]
    public function restore(Document $document): JsonResponse
    {
        try {
            $document = $this->documentStorageService->restoreDocument($document);

            return $this->json([
                'data' => $this->serializeDocument($document, true)
            ]);

        } catch (\Exception $e) {
            return $this->json([
                'error' => 'Erreur lors de la restauration: ' . $e->getMessage()
            ], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    /**
     * Supprimer définitivement un document
     * 
     * Cette méthode supprime un document de la base de données et du système
     * de fichiers. Cette action est irréversible.
     * 
     * ATTENTION: Cette opération supprime définitivement le document !
     * 
     * @param Document $document Document à supprimer (résolu automatiquement par l'ID)
     * 
     * @return JsonResponse Confirmation de suppression
     */
    #[Route('/{id}', name: 'app_document_delete', methods: ['DELETE'])]
    public function delete(Document $document): JsonResponse
    {
        try {
            $this->documentStorageService->deleteDocument($document);

            return $this->json([
                'message' => 'Document supprimé avec succès'
            ]);

        } catch (\Exception $e) {
            return $this->json([
                'error' => 'Erreur lors de la suppression: ' . $e->getMessage()
            ], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    /**
     * Obtenir les informations de quota pour un patient
     * 
     * Cette méthode retourne les informations détaillées sur l'utilisation
     * de l'espace de stockage d'un patient, incluant la taille utilisée,
     * le quota maximum et le pourcentage d'utilisation.
     * 
     * @param string $patientId ID du patient (UUID)
     * 
     * @return JsonResponse Informations de quota détaillées
     */
    #[Route('/patient/{patientId}/quota', name: 'app_document_quota', methods: ['GET'])]
    public function quota(string $patientId): JsonResponse
    {
        $patient = $this->getDoctrine()->getRepository(Patient::class)->find($patientId);
        
        if (!$patient) {
            return $this->json([
                'error' => 'Patient non trouvé'
            ], Response::HTTP_NOT_FOUND);
        }

        $quota = $this->documentStorageService->checkQuotaForPatient($patient);

        return $this->json([
            'data' => $quota
        ]);
    }

    /**
     * Obtenir les statistiques des documents pour un patient
     * 
     * Cette méthode retourne des statistiques détaillées sur les documents
     * d'un patient, incluant le nombre total, la répartition par type,
     * la taille totale et le nombre de documents archivés.
     * 
     * @param string $patientId ID du patient (UUID)
     * 
     * @return JsonResponse Statistiques détaillées des documents
     */
    #[Route('/patient/{patientId}/statistics', name: 'app_document_statistics', methods: ['GET'])]
    public function statistics(string $patientId): JsonResponse
    {
        $patient = $this->getDoctrine()->getRepository(Patient::class)->find($patientId);
        
        if (!$patient) {
            return $this->json([
                'error' => 'Patient non trouvé'
            ], Response::HTTP_NOT_FOUND);
        }

        $statistics = $this->documentStorageService->getDocumentStatistics($patient);

        return $this->json([
            'data' => $statistics
        ]);
    }

    /**
     * Obtenir les types de documents disponibles avec leurs contraintes
     * 
     * Cette méthode retourne la liste complète des types de documents supportés
     * avec leurs contraintes spécifiques (taille maximale, extensions autorisées,
     * types MIME acceptés).
     * 
     * @return JsonResponse Liste des types avec leurs contraintes
     */
    #[Route('/types', name: 'app_document_types', methods: ['GET'])]
    public function types(): JsonResponse
    {
        $types = $this->documentStorageService->getAvailableTypes();

        return $this->json([
            'data' => array_map(fn($type) => [
                'value' => $type->value,
                'label' => $this->getTypeLabel($type),
                'max_size' => $this->documentStorageService->getMaxFileSizeForDocumentType($type),
                'max_size_formatted' => $this->formatFileSize($this->documentStorageService->getMaxFileSizeForDocumentType($type)),
                'allowed_extensions' => $this->documentStorageService->getAllowedExtensionsForDocumentType($type),
                'allowed_mime_types' => $this->documentStorageService->getAllowedMimeTypesForDocumentType($type)
            ], $types)
        ]);
    }

    /**
     * Nettoyer les fichiers orphelins
     * 
     * Cette méthode identifie et supprime les enregistrements de documents
     * qui n'ont plus de fichier physique associé. Cette opération de maintenance
     * permet de garder la base de données cohérente avec le système de fichiers.
     * 
     * ATTENTION: Cette opération est irréversible !
     * 
     * @return JsonResponse Nombre de fichiers orphelins supprimés
     */
    #[Route('/cleanup', name: 'app_document_cleanup', methods: ['POST'])]
    public function cleanup(): JsonResponse
    {
        try {
            $orphanedCount = $this->documentStorageService->cleanupOrphanedFiles();

            return $this->json([
                'message' => sprintf('%d fichiers orphelins supprimés', $orphanedCount),
                'orphaned_count' => $orphanedCount
            ]);

        } catch (\Exception $e) {
            return $this->json([
                'error' => 'Erreur lors du nettoyage: ' . $e->getMessage()
            ], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    /**
     * Sérialiser un document en tableau pour la réponse JSON
     * 
     * Cette méthode convertit une entité Document en tableau associatif
     * pour la sérialisation JSON, avec des options de détail configurables.
     * 
     * @param Document $document Document à sérialiser
     * @param bool $detailed Inclure les détails supplémentaires (URLs, métadonnées)
     * 
     * @return array Données sérialisées du document
     */
    private function serializeDocument(Document $document, bool $detailed = false): array
    {
        $data = [
            'id' => $document->getId(),
            'type' => $document->getType()->value,
            'original_name' => $document->getOriginalName(),
            'file_name' => $document->getFileName(),
            'mime_type' => $document->getMimeType(),
            'size' => $document->getSize(),
            'uploaded_at' => $document->getUploadedAt()->format('Y-m-d H:i:s'),
            'archived_at' => $document->getArchivedAt()?->format('Y-m-d H:i:s'),
            'is_archived' => $document->getArchivedAt() !== null,
            'patient' => [
                'id' => $document->getPatient()->getId(),
                'nom' => $document->getPatient()->getNom(),
                'prenom' => $document->getPatient()->getPrenom(),
            ],
            'uploaded_by' => $document->getUploadedBy()?->getEmail(),
        ];

        if ($detailed) {
            $data['tags'] = $document->getTags();
            $data['updated_at'] = $document->getUpdatedAt()?->format('Y-m-d H:i:s');
            $data['file_url'] = $this->documentStorageService->getFileUrl($document);
            $data['download_url'] = $this->generateUrl('app_document_download', ['id' => $document->getId()]);
            $data['preview_url'] = $this->generateUrl('app_document_preview', ['id' => $document->getId()]);
            $data['file_exists'] = $this->documentStorageService->fileExists($document);
            $data['size_formatted'] = $this->formatFileSize($document->getSize());
        }

        return $data;
    }

    /**
     * Formater une taille de fichier en unités lisibles
     * 
     * Cette méthode convertit une taille en octets en une chaîne
     * formatée avec l'unité appropriée (B, KB, MB, GB).
     * 
     * @param int|null $size Taille en octets
     * 
     * @return string Taille formatée avec unité
     */
    private function formatFileSize(?int $size): string
    {
        if (!$size) {
            return '0 B';
        }

        $units = ['B', 'KB', 'MB', 'GB'];
        $power = floor(log($size, 1024));
        
        return round($size / pow(1024, $power), 2) . ' ' . $units[$power];
    }

    /**
     * Obtenir le libellé français d'un type de document
     * 
     * Cette méthode retourne le libellé en français d'un type de document
     * pour l'affichage dans l'interface utilisateur.
     * 
     * @param TypeDocument $type Type de document
     * 
     * @return string Libellé français du type de document
     */
    private function getTypeLabel(TypeDocument $type): string
    {
        return match($type) {
            TypeDocument::ORDONNANCE => 'Ordonnance',
            TypeDocument::CERTIFICAT => 'Certificat médical',
            TypeDocument::FSE => 'Feuille de soins électronique',
            TypeDocument::COMPTE_RENDU => 'Compte-rendu',
            TypeDocument::RADIOGRAPHIE => 'Radiographie',
            TypeDocument::AUTRE => 'Autre document'
        };
    }
}
