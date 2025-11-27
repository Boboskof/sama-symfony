<?php

namespace App\Controller;

use App\Entity\Document;
use App\Entity\Patient;
use App\Enum\TypeDocument;
use App\Enum\TypeDocumentMedical;
use App\Service\DocumentStorageService;
use Doctrine\ORM\EntityManagerInterface;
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
     * @param EntityManagerInterface $entityManager Gestionnaire d'entités Doctrine
     */
    public function __construct(
        private DocumentStorageService $documentStorageService,
        private EntityManagerInterface $entityManager
    ) {
    }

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
        $patient = $this->entityManager->getRepository(Patient::class)->find($patientId);

        if (!$patient) {
            return $this->json([
                'error' => 'Patient non trouvé'
            ], Response::HTTP_NOT_FOUND);
        }

        // Accepter les types de TypeDocument ou TypeDocumentMedical (string)
        $typeParam = $request->query->get('type');
        $type = $typeParam ? (string) $typeParam : null; // Utiliser directement comme string pour la recherche
        
        // Gérer les dates avec validation
        $dateFrom = null;
        $dateFromParam = $request->query->get('date_from');
        if ($dateFromParam) {
            try {
                $dateFrom = new \DateTime($dateFromParam);
                $dateFrom->setTime(0, 0, 0); // Début de journée
            } catch (\Exception $e) {
                // Ignorer les dates invalides
            }
        }
        
        $dateTo = null;
        $dateToParam = $request->query->get('date_to');
        if ($dateToParam) {
            try {
                $dateTo = new \DateTime($dateToParam);
                $dateTo->setTime(23, 59, 59); // Fin de journée
            } catch (\Exception $e) {
                // Ignorer les dates invalides
            }
        }
        
        // Gérer archived correctement (peut être "true", "false", true, false, "1", "0", etc.)
        $archivedParam = $request->query->get('archived');
        $archived = null;
        if ($archivedParam !== null && $archivedParam !== '') {
            // Convertir correctement les strings "true"/"false" en booléen
            if (is_string($archivedParam)) {
                $archived = in_array(strtolower($archivedParam), ['true', '1', 'yes', 'on'], true);
            } else {
                $archived = (bool) $archivedParam;
            }
        }
        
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
                'type' => $type, // Retourne directement la string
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
     * Lister tous les documents avec pagination et filtres
     *
     * Cette méthode permet de récupérer tous les documents avec des options
     * de filtrage et de pagination.
     *
     * @param Request $request Requête HTTP
     *
     * @return JsonResponse Liste paginée des documents
     */
    #[Route('', name: 'app_document_list', methods: ['GET'])]
    public function list(Request $request): JsonResponse
    {
        // Accepter les types de TypeDocument ou TypeDocumentMedical (string)
        $typeParam = $request->query->get('type');
        $type = $typeParam ? (string) $typeParam : null; // Utiliser directement comme string pour la recherche
        
        // Gérer les dates avec validation
        $dateFrom = null;
        $dateFromParam = $request->query->get('date_from');
        if ($dateFromParam) {
            try {
                $dateFrom = new \DateTime($dateFromParam);
                $dateFrom->setTime(0, 0, 0); // Début de journée
            } catch (\Exception $e) {
                // Ignorer les dates invalides
            }
        }
        
        $dateTo = null;
        $dateToParam = $request->query->get('date_to');
        if ($dateToParam) {
            try {
                $dateTo = new \DateTime($dateToParam);
                $dateTo->setTime(23, 59, 59); // Fin de journée
            } catch (\Exception $e) {
                // Ignorer les dates invalides
            }
        }
        
        // Gérer archived correctement (peut être "true", "false", true, false, "1", "0", etc.)
        $archivedParam = $request->query->get('archived');
        $archived = null;
        if ($archivedParam !== null && $archivedParam !== '') {
            // Convertir correctement les strings "true"/"false" en booléen
            if (is_string($archivedParam)) {
                $archived = in_array(strtolower($archivedParam), ['true', '1', 'yes', 'on'], true);
            } else {
                $archived = (bool) $archivedParam;
            }
        }
        
        $search = $request->query->get('search');
        $page = (int) $request->query->get('page', 1);
        $perPage = min(100, (int) $request->query->get('per_page', 25));

        [$documents, $total] = $this->documentStorageService->searchDocuments(
            null, // Pas de patient spécifique = tous les patients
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
                'type' => $type,
                'date_from' => $dateFrom?->format('Y-m-d'),
                'date_to' => $dateTo?->format('Y-m-d'),
                'archived' => $archived,
                'search' => $search,
            ]
        ]);
    }

    /**
     * Uploader un nouveau document (endpoint générique)
     *
     * Cette méthode gère l'upload d'un nouveau document médical.
     * Elle accepte les données en multipart/form-data et redirige vers l'endpoint spécifique.
     *
     * Paramètres de la requête :
     * - file: Fichier à uploader (multipart/form-data)
     * - patient_id: ID du patient (UUID)
     * - type: Type de document médical (optionnel, défaut: AUTRE)
     * - tags: Tags JSON pour catégoriser le document (optionnel)
     *
     * @param Request $request Requête HTTP contenant le fichier et les métadonnées
     *
     * @return JsonResponse Document créé ou erreur de validation
     */
    #[Route('', name: 'app_document_create', methods: ['POST'])]
    public function create(Request $request): JsonResponse
    {
        // Debug: vérifier le type de contenu
        $contentType = $request->headers->get('Content-Type');
        $patientId = null;

        // Si c'est du JSON, essayer de parser les données
        if ($contentType && str_contains($contentType, 'application/json')) {
            $data = json_decode($request->getContent(), true);
            if (json_last_error() === JSON_ERROR_NONE && is_array($data)) {
                $patientId = $data['patient_id'] ?? $data['patient'] ?? $data['patientId'] ?? null;
            }
        } else {
            // Si c'est du multipart/form-data
            $patientId = $request->request->get('patient_id') 
                ?? $request->request->get('patient') 
                ?? $request->request->get('patientId')
                ?? null;
        }

        // Vérifier aussi dans les query parameters au cas où
        if (!$patientId) {
            $patientId = $request->query->get('patient_id') 
                ?? $request->query->get('patient')
                ?? $request->query->get('patientId');
        }

        if (!$patientId) {
            return $this->json([
                'error' => 'ID du patient requis',
                'message' => 'Le paramètre patient_id est obligatoire. Il peut être envoyé dans le body (JSON ou form-data) ou en query parameter.',
                'debug' => [
                    'content_type' => $contentType,
                    'request_data' => $request->request->all(),
                    'query_params' => $request->query->all(),
                    'json_data' => ($contentType && str_contains($contentType, 'application/json')) ? json_decode($request->getContent(), true) : null,
                    'has_file' => $request->files->count() > 0,
                    'file_keys' => array_keys($request->files->all())
                ]
            ], Response::HTTP_BAD_REQUEST);
        }

        // Extraire l'UUID si c'est un IRI API Platform ou un objet JSON-LD
        $patientId = $this->extractUuidFromPatientId($patientId);

        // Rediriger vers l'endpoint spécifique
        return $this->upload($request, $patientId);
    }

    /**
     * Afficher les détails d'un document spécifique
     *
     * Cette méthode retourne les informations complètes d'un document,
     * incluant toutes ses métadonnées et les URLs d'accès.
     *
     * @param string $id ID du document (UUID)
     *
     * @return JsonResponse Détails complets du document
     */
    #[Route('/{id}', name: 'app_document_show', methods: ['GET'])]
    public function show(string $id): JsonResponse
    {
        try {
            // Charger le document avec ses relations en une seule requête
            $document = $this->entityManager->getRepository(Document::class)
                ->createQueryBuilder('d')
                ->leftJoin('d.patient', 'p')
                ->addSelect('p')
                ->leftJoin('d.uploadedBy', 'u')
                ->addSelect('u')
                ->where('d.id = :id')
                ->setParameter('id', $id)
                ->getQuery()
                ->getOneOrNullResult();

            if (!$document) {
                return $this->json([
                    'error' => 'Document non trouvé'
                ], Response::HTTP_NOT_FOUND);
            }

            return $this->json([
                'data' => $this->serializeDocument($document, true)
            ]);
        } catch (\Exception $e) {
            return $this->json([
                'error' => 'Erreur lors de la récupération du document',
                'message' => $e->getMessage()
            ], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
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
        // Extraire l'UUID si c'est un IRI API Platform ou un objet JSON-LD
        $patientId = $this->extractUuidFromPatientId($patientId);
        
        $patient = $this->entityManager->getRepository(Patient::class)->find($patientId);

        if (!$patient) {
            return $this->json([
                'error' => 'Patient non trouvé'
            ], Response::HTTP_NOT_FOUND);
        }

        $file = $request->files->get('file');
        
        // Vérifier si un fichier a été reçu
        if (!$file) {
            // Essayer d'autres noms de clés possibles
            $allFiles = $request->files->all();
            if (!empty($allFiles)) {
                $file = reset($allFiles); // Prendre le premier fichier trouvé
            }
        }
        
        if (!$file) {
            return $this->json([
                'error' => 'Aucun fichier fourni',
                'message' => 'Le paramètre "file" est obligatoire pour l\'upload d\'un document.',
                'debug' => [
                    'files_received' => $request->files->count(),
                    'file_keys' => array_keys($request->files->all()),
                    'content_type' => $request->headers->get('Content-Type'),
                    'request_method' => $request->getMethod(),
                    'request_size' => $request->headers->get('Content-Length')
                ]
            ], Response::HTTP_BAD_REQUEST);
        }
        
        // Vérifier que le fichier est valide
        if (!$file->isValid()) {
            $errorCode = $file->getError();
            $errorMessage = $file->getErrorMessage();
            
            // Messages d'erreur personnalisés selon le code d'erreur
            $userFriendlyMessage = match($errorCode) {
                UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => $this->getFileSizeErrorMessage($errorMessage),
                UPLOAD_ERR_PARTIAL => 'Le fichier n\'a été que partiellement uploadé. Veuillez réessayer.',
                UPLOAD_ERR_NO_FILE => 'Aucun fichier n\'a été sélectionné. Veuillez choisir un fichier à uploader.',
                UPLOAD_ERR_NO_TMP_DIR => 'Erreur serveur : répertoire temporaire manquant. Contactez l\'administrateur.',
                UPLOAD_ERR_CANT_WRITE => 'Erreur serveur : impossible d\'écrire le fichier. Contactez l\'administrateur.',
                UPLOAD_ERR_EXTENSION => 'Le fichier a été bloqué par une extension PHP. Contactez l\'administrateur.',
                default => 'Le fichier uploadé n\'est pas valide. Veuillez vérifier votre fichier et réessayer.'
            };
            
            $debugInfo = [
                'error_code' => $errorCode,
                'error_message' => $errorMessage,
            ];
            
            // Essayer d'obtenir les infos du fichier seulement s'il est accessible
            try {
                $debugInfo['original_name'] = $file->getClientOriginalName();
            } catch (\Exception $e) {
                $debugInfo['original_name'] = 'Non disponible';
            }
            
            try {
                $debugInfo['mime_type'] = $file->getMimeType();
            } catch (\Exception $e) {
                $debugInfo['mime_type'] = 'Non disponible';
            }
            
            try {
                $debugInfo['size'] = $file->getSize();
            } catch (\Exception $e) {
                $debugInfo['size'] = 'Non disponible';
            }
            
            return $this->json([
                'error' => 'Erreur lors de l\'upload du fichier',
                'message' => $userFriendlyMessage,
                'debug' => $debugInfo
            ], Response::HTTP_BAD_REQUEST);
        }
        
        // Vérifier que le fichier a un chemin valide
        try {
            $filePath = $file->getPathname();
            if (empty($filePath) || !file_exists($filePath)) {
                return $this->json([
                    'error' => 'Fichier inaccessible',
                    'message' => 'Le fichier uploadé n\'est pas accessible. Vérifiez que le fichier est correctement envoyé.',
                    'debug' => [
                        'file_path' => $filePath,
                        'file_exists' => $filePath ? file_exists($filePath) : false,
                        'is_uploaded_file' => $filePath ? is_uploaded_file($filePath) : false
                    ]
                ], Response::HTTP_BAD_REQUEST);
            }
        } catch (\Exception $e) {
            return $this->json([
                'error' => 'Erreur lors de l\'accès au fichier',
                'message' => 'Impossible d\'accéder au fichier uploadé: ' . $e->getMessage()
            ], Response::HTTP_BAD_REQUEST);
        }
        
        // Vérifier que le fichier n'est pas vide
        try {
            $fileSize = $file->getSize();
            if ($fileSize === 0) {
                return $this->json([
                    'error' => 'Fichier vide',
                    'message' => 'Le fichier uploadé est vide.'
                ], Response::HTTP_BAD_REQUEST);
            }
        } catch (\Exception $e) {
            return $this->json([
                'error' => 'Erreur lors de la lecture de la taille du fichier',
                'message' => 'Impossible de déterminer la taille du fichier: ' . $e->getMessage()
            ], Response::HTTP_BAD_REQUEST);
        }

        $type = $request->request->get('type', TypeDocument::AUTRE->value);
        $tags = $request->request->get('tags');
        $contenu = $request->request->get('contenu');
        // Récupérer le titre/nom original depuis la requête (priorité: original_name > title > null)
        $originalName = $request->request->get('original_name') 
            ?? $request->request->get('title')
            ?? null;

        try {
            // Valider le type : essayer d'abord TypeDocument, puis TypeDocumentMedical
            $typeString = $type;
            try {
                $typeEnum = TypeDocument::from($type);
                $typeString = $typeEnum->value;
            } catch (\ValueError $e) {
                // Si pas trouvé dans TypeDocument, essayer TypeDocumentMedical
                try {
                    $typeMedical = TypeDocumentMedical::from($type);
                    $typeString = $typeMedical->value;
                    // Le type sera stocké comme string directement
                } catch (\ValueError $e2) {
                    // Type inconnu → fallback sur AUTRE
                    $typeString = TypeDocument::AUTRE->value;
                }
            }
            $tagsArray = $tags ? json_decode($tags, true) : null;

            $user = $this->getUser();
            // Utiliser la valeur string directement
            $document = $this->documentStorageService->uploadDocument(
                $patient,
                $file,
                $typeString,
                $tagsArray,
                $user,
                $contenu,
                $originalName
            );

            return $this->json([
                'data' => $this->serializeDocument($document, true)
            ], Response::HTTP_CREATED);

        } catch (\InvalidArgumentException $e) {
            // Message d'erreur de validation (format, taille, etc.)
            // Log pour debug
            error_log(sprintf(
                '[DocumentController] InvalidArgumentException: %s | File: %s | Extension: %s | Type: %s',
                $e->getMessage(),
                $file ? $file->getClientOriginalName() : 'N/A',
                $file ? $file->getClientOriginalExtension() : 'N/A',
                $typeString ?? 'N/A'
            ));
            
            return $this->json([
                'error' => $e->getMessage(),
                'message' => $e->getMessage(),
                'code' => 'INVALID_FILE_FORMAT',
                'type' => 'validation_error'
            ], Response::HTTP_BAD_REQUEST);
        } catch (\RuntimeException $e) {
            // Erreur lors de la persistance ou autre erreur runtime
            $message = $e->getMessage();
            $lowerMessage = strtolower($message);
            
            // Vérifier si c'est une erreur de validation déguisée
            if (str_contains($lowerMessage, 'format') || 
                str_contains($lowerMessage, 'taille') ||
                str_contains($lowerMessage, 'non autorisé') || 
                str_contains($lowerMessage, 'trop volumineux') ||
                str_contains($lowerMessage, 'respectez pas')) {
                return $this->json([
                    'error' => $message,
                    'message' => $message,
                    'code' => 'INVALID_FILE_FORMAT',
                    'type' => 'validation_error'
                ], Response::HTTP_BAD_REQUEST);
            }
            
            // Sinon, c'est une erreur serveur
            $isDev = $this->getParameter('kernel.environment') === 'dev';
            $errorResponse = [
                'error' => 'Erreur lors de l\'upload du document',
                'message' => $isDev ? $message : 'Une erreur technique est survenue lors de l\'enregistrement. Veuillez réessayer.',
                'code' => 'UPLOAD_ERROR',
                'type' => 'server_error'
            ];
            
            // Logger l'erreur complète pour le débogage
            error_log(sprintf(
                '[DocumentController] RuntimeException: %s | File: %s | Extension: %s | Type: %s | Trace: %s',
                $e->getMessage(),
                $file ? $file->getClientOriginalName() : 'N/A',
                $file ? $file->getClientOriginalExtension() : 'N/A',
                $typeString ?? 'N/A',
                $e->getTraceAsString()
            ));
            
            if ($isDev) {
                $errorResponse['debug'] = [
                    'exception' => get_class($e),
                    'file' => $e->getFile(),
                    'line' => $e->getLine(),
                    'previous' => $e->getPrevious() ? get_class($e->getPrevious()) . ': ' . $e->getPrevious()->getMessage() : null
                ];
            }
            
            return $this->json($errorResponse, Response::HTTP_INTERNAL_SERVER_ERROR);
        } catch (\Exception $e) {
            // Logger l'erreur complète pour le débogage
            error_log(sprintf(
                '[DocumentController] Exception non catchée: %s | File: %s | Extension: %s | Type: %s | Trace: %s',
                $e->getMessage(),
                $file ? $file->getClientOriginalName() : 'N/A',
                $file ? $file->getClientOriginalExtension() : 'N/A',
                $typeString ?? 'N/A',
                $e->getTraceAsString()
            ));
            
            // Vérifier si c'est une erreur de validation qui n'a pas été catchée
            $message = $e->getMessage();
            $lowerMessage = strtolower($message);
            
            // Si c'est une erreur de format, retourner un message de validation
            if (str_contains($lowerMessage, 'format') || 
                str_contains($lowerMessage, 'taille') ||
                str_contains($lowerMessage, 'non autorisé') || 
                str_contains($lowerMessage, 'trop volumineux') ||
                str_contains($lowerMessage, 'respectez pas') ||
                str_contains($lowerMessage, 'invalid') ||
                str_contains($lowerMessage, 'extension')) {
                return $this->json([
                    'error' => $message,
                    'message' => $message,
                    'code' => 'INVALID_FILE_FORMAT',
                    'type' => 'validation_error'
                ], Response::HTTP_BAD_REQUEST);
            }
            
            // En mode dev, retourner plus de détails
            $isDev = $this->getParameter('kernel.environment') === 'dev';
            $errorResponse = [
                'error' => 'Erreur lors de l\'upload du document',
                'message' => $isDev ? $e->getMessage() : 'Une erreur technique est survenue. Veuillez réessayer.',
                'code' => 'UPLOAD_ERROR',
                'type' => 'server_error'
            ];
            
            if ($isDev) {
                $errorResponse['debug'] = [
                    'exception' => get_class($e),
                    'file' => $e->getFile(),
                    'line' => $e->getLine(),
                    'trace' => explode("\n", $e->getTraceAsString())
                ];
            }
            
            return $this->json($errorResponse, Response::HTTP_INTERNAL_SERVER_ERROR);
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
        $response->setCallback(function () use ($filePath) {
            $handle = fopen($filePath, 'rb');
            while (!feof($handle)) {
                echo fread($handle, 1024);
                flush();
            }
            fclose($handle);
        });

        $response->headers->set('Content-Type', $document->getMimeType());
        $response->headers->set(
            'Content-Disposition',
            sprintf('attachment; filename="%s"', $document->getOriginalName())
        );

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
            $response->setCallback(function () use ($filePath) {
                readfile($filePath);
            });

            $response->headers->set('Content-Type', $document->getMimeType());
            $response->headers->set('Content-Disposition', 'inline');

            return $response;
        }

        // Pour les PDFs, on peut aussi les afficher
        if ($document->getMimeType() === 'application/pdf') {
            $response = new StreamedResponse();
            $response->setCallback(function () use ($filePath) {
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
        $user = $this->getUser();
        
        if (!$user) {
            return $this->json([
                'error' => 'Non authentifié',
                'message' => 'Vous devez être connecté pour supprimer un document.'
            ], Response::HTTP_UNAUTHORIZED);
        }
        
        // Vérifier les permissions : l'utilisateur doit être le propriétaire du document
        // ou avoir un rôle supérieur (FORMATEUR)
        $documentOwner = $document->getUploadedBy();
        $isOwner = false;
        
        if ($documentOwner) {
            $ownerId = $documentOwner->getId();
            $userId = $user->getId();
            // Comparer les IDs (peuvent être des UUID)
            $isOwner = (string)$ownerId === (string)$userId;
        }
        
        $userRoles = $user->getRoles();
        $isFormateur = in_array('ROLE_FORMATEUR', $userRoles) || in_array('ROLE_ADMIN', $userRoles);
        
        if (!$isOwner && !$isFormateur) {
            return $this->json([
                'error' => 'Accès refusé',
                'message' => 'Vous n\'avez pas les permissions nécessaires pour supprimer ce document. Seul le propriétaire ou un formateur peut supprimer un document.'
            ], Response::HTTP_FORBIDDEN);
        }
        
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
        $patient = $this->entityManager->getRepository(Patient::class)->find($patientId);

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
        $patient = $this->entityManager->getRepository(Patient::class)->find($patientId);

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
            'data' => array_map(fn ($type) => [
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
        $patient = $document->getPatient();

        $data = [
            'id' => $document->getId(),
            'type' => $document->getType(), // Retourne directement la string
            'original_name' => $document->getOriginalName(),
            'file_name' => $document->getFileName(),
            'mime_type' => $document->getMimeType(),
            'size' => $document->getSize(),
            'contenu' => $document->getContenu(),
            'uploaded_at' => $document->getUploadedAt()?->format('Y-m-d H:i:s'),
            'archived_at' => $document->getArchivedAt()?->format('Y-m-d H:i:s'),
            'is_archived' => $document->getArchivedAt() !== null,
            'patient' => $patient ? [
                'id' => $patient->getId(),
                'nom' => $patient->getNom(),
                'prenom' => $patient->getPrenom(),
                'genre' => $patient->getGenre()->value,
            ] : null,
            'uploaded_by' => null,
        ];

        $uploadedBy = $document->getUploadedBy();
        if ($uploadedBy) {
            $data['uploaded_by'] = [
                'id' => $uploadedBy->getId(),
                'prenom' => $uploadedBy->getPrenom(),
                'nom' => $uploadedBy->getNom(),
                'email' => $uploadedBy->getEmail(),
            ];
        }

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
     * Extraire l'UUID d'un patient depuis différents formats
     *
     * Cette méthode gère plusieurs formats possibles :
     * - UUID simple : "019a4a90-85cb-779c-922a-e06ccd3cf385"
     * - IRI API Platform : "/api/patients/019a4a90-85cb-779c-922a-e06ccd3cf385"
     * - Objet JSON-LD : ["@id" => "/api/patients/..."]
     * - Objet avec id : ["id" => "019a4a90-..."]
     *
     * @param string|array|null $patientId ID du patient dans différents formats
     *
     * @return string UUID du patient
     */
    private function extractUuidFromPatientId($patientId): string
    {
        if (!$patientId) {
            return '';
        }

        // Si c'est un IRI API Platform (ex: /api/patients/019a4a9b-...), extraire l'UUID
        if (is_string($patientId) && str_starts_with($patientId, '/api/patients/')) {
            return basename($patientId);
        }
        
        // Si c'est un objet avec @id (format JSON-LD)
        if (is_array($patientId) && isset($patientId['@id'])) {
            return basename($patientId['@id']);
        }
        
        // Si c'est un objet avec id
        if (is_array($patientId) && isset($patientId['id'])) {
            return $patientId['id'];
        }
        
        // Sinon, retourner tel quel (devrait être un UUID)
        return (string) $patientId;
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

    /**
     * Générer un message d'erreur convivial pour les erreurs de taille de fichier
     *
     * @param string $technicalMessage Message d'erreur technique
     *
     * @return string Message d'erreur convivial pour l'utilisateur
     */
    private function getFileSizeErrorMessage(string $technicalMessage): string
    {
        // Extraire la limite mentionnée dans le message technique
        if (preg_match('/(\d+)\s*(K|M|G)?i?B/i', $technicalMessage, $matches)) {
            $limit = $matches[1];
            $unit = strtoupper($matches[2] ?? 'K');
            
            // Convertir en MB pour affichage
            $limitMB = match($unit) {
                'K' => round($limit / 1024, 2),
                'M' => (float)$limit,
                'G' => $limit * 1024,
                default => round($limit / 1024, 2)
            };
            
            return sprintf(
                'Le fichier est trop volumineux (limite : %s MB). ' .
                'Veuillez choisir un fichier plus petit ou compresser votre fichier avant de l\'uploader. ' .
                'Pour les cartes d\'identité et documents similaires, une taille maximale de 10 MB est recommandée.',
                number_format($limitMB, 2, ',', ' ')
            );
        }
        
        return 'Le fichier est trop volumineux. ' .
               'Veuillez choisir un fichier plus petit ou compresser votre fichier avant de l\'uploader. ' .
               'La taille maximale recommandée est de 10 MB pour les documents.';
    }
}
