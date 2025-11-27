<?php

namespace App\Controller;

use App\Entity\Communication;
use App\Entity\User;
use App\Enum\CanalCommunication;
use App\Enum\TypeCommunication;
use App\Repository\CommunicationRepository;
use App\Repository\PatientRepository;
use App\Repository\RendezVousRepository;
use App\Service\CommunicationService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/**
 * Contrôleur API pour la gestion des communications médicales
 *
 * Ce contrôleur fournit une API REST complète pour la gestion des communications
 * avec les patients, incluant l'envoi de notifications, rappels, confirmations
 * et demandes de documents.
 *
 * Fonctionnalités principales :
 * - CRUD complet des communications
 * - Envoi de notifications automatiques
 * - Gestion des templates personnalisables
 * - Journalisation et audit des communications
 * - Statistiques et rapports
 * - Mode sandbox pour les tests
 *
 * @author Borys web5
 * @version 1.0
 */
#[Route('/api/communications')]
#[IsGranted('ROLE_USER')]
class CommunicationController extends AbstractController
{
    /**
     * Constructeur du contrôleur de communications
     *
     * @param CommunicationRepository $communicationRepository Repository pour la gestion des communications
     * @param PatientRepository $patientRepository Repository pour la gestion des patients
     * @param RendezVousRepository $rendezVousRepository Repository pour la gestion des rendez-vous
     * @param EntityManagerInterface $entityManager Gestionnaire d'entités Doctrine
     * @param ValidatorInterface $validator Service de validation des données
     */
    public function __construct(
        private CommunicationRepository $communicationRepository,
        private PatientRepository $patientRepository,
        private RendezVousRepository $rendezVousRepository,
        private EntityManagerInterface $entityManager,
        private ValidatorInterface $validator,
        private CommunicationService $communicationService
    ) {
    }

    /**
     * Lister les communications avec filtres et pagination
     *
     * Cette méthode permet de récupérer la liste des communications avec des options
     * de filtrage flexibles et une pagination robuste.
     *
     * 📋 Paramètres acceptés (tous optionnels) :
     * - type: Type de communication (string|string[]) - ex: "RAPPEL_RDV" ou ["RAPPEL_RDV", "CONFIRMATION_RDV"]
     * - statut: Statut de la communication (string|string[]) - ex: "ENVOYE" ou ["ENVOYE", "BROUILLON"]
     * - canal: Canal d'envoi (string|string[]) - ex: "EMAIL" ou ["EMAIL", "SMS"]
     * - patient_id: ID du patient (UUID|int) - filtre par patient spécifique
     * - date_from: Date de début (YYYY-MM-DD) - ex: "2024-01-01"
     * - date_to: Date de fin (YYYY-MM-DD) - ex: "2024-12-31"
     * - page: Numéro de page (int) - défaut: 1, min: 1
     * - per_page: Éléments par page (int) - défaut: 25, min: 1, max: 100
     *
     * 📝 Notes importantes :
     * - Support des filtres multiples avec IN() pour les enums
     * - Aucun filtre par défaut (pas de statut "ENVOYE" imposé)
     * - Les dates doivent être au format YYYY-MM-DD
     * - Les enums sont validés et castés automatiquement
     *
     * @param Request $request Requête HTTP avec paramètres de filtrage
     *
     * @return JsonResponse Liste paginée des communications avec métadonnées
     */
    #[Route('', name: 'app_communication_index_noslash', methods: ['GET'])]
    #[Route('/', name: 'app_communication_index', methods: ['GET'])]
    public function index(Request $request): JsonResponse
    {
        $page = max(1, (int) $request->query->get('page', 1));
        $perPage = min(100, max(1, (int) $request->query->get('per_page', 25)));

        // Récupération des paramètres avec support string/array pour les enums
        $filters = [
            'patient_id' => $request->query->get('patient_id'),
            'type'       => $this->getFilterValue($request, 'type'),
            'statut'     => $this->getFilterValue($request, 'statut'),
            'canal'      => $this->getFilterValue($request, 'canal'),
            'date_from'  => $request->query->get('date_from'),
            'date_to'    => $request->query->get('date_to'),
            'created_by' => $request->query->get('created_by'), // UUID de l'utilisateur créateur
        ];

        // Récupérer les communications avec filtres
        $communications = $this->communicationRepository->findWithFilters($filters, $page, $perPage);
        $total = $this->communicationRepository->countWithFilters($filters);

        $data = [];
        foreach ($communications as $communication) {
            $data[] = $this->serializeCommunication($communication);
        }

        return $this->json([
            'data' => $data,
            'pagination' => [
                'page' => $page,
                'per_page' => $perPage,
                'total' => $total,
                'total_pages' => ceil($total / $perPage)
            ]
        ]);
    }

    /**
     * Obtenir les statistiques des communications
     *
     * Cette méthode retourne des statistiques détaillées sur les communications
     * avec possibilité de filtrage par période.
     *
     * Paramètres de requête supportés :
     * - date_from: Date de début pour les statistiques
     * - date_to: Date de fin pour les statistiques
     *
     * @param Request $request Requête HTTP avec paramètres de filtrage
     *
     * @return JsonResponse Statistiques des communications
     */
    #[Route('/statistics', name: 'app_communication_statistics', methods: ['GET'])]
    public function statistics(Request $request): JsonResponse
    {
        $dateFrom = $request->query->get('date_from') ? new \DateTime($request->query->get('date_from')) : null;
        $dateTo = $request->query->get('date_to') ? new \DateTime($request->query->get('date_to')) : null;

        $stats = $this->communicationService->getStatistics($dateFrom, $dateTo);

        return $this->json([
            'data' => $stats,
            'period' => [
                'from' => $dateFrom?->format('Y-m-d'),
                'to' => $dateTo?->format('Y-m-d')
            ]
        ]);
    }

    /**
     * Obtenir les types de communications disponibles
     *
     * Cette méthode retourne la liste complète des types de communications
     * supportés avec leurs descriptions et canaux recommandés.
     *
     * @return JsonResponse Liste des types de communications
     */
    #[Route('/types', name: 'app_communication_types', methods: ['GET'])]
    public function types(): JsonResponse
    {
        $types = array_map(fn ($type) => [
            'value' => $type->value,
            'label' => $this->getTypeLabel($type),
            'description' => $this->getTypeDescription($type),
            'recommended_canals' => $this->getRecommendedCanals($type)
        ], TypeCommunication::cases());

        $canals = array_map(fn ($canal) => [
            'value' => $canal->value,
            'label' => $this->getCanalLabel($canal)
        ], CanalCommunication::cases());

        return $this->json([
            'data' => [
                'types' => $types,
                'canals' => $canals
            ]
        ]);
    }

    /**
     * Vérifier le statut du mode sandbox
     *
     * Cette méthode permet de vérifier si le mode sandbox est activé
     * pour les communications.
     *
     * @return JsonResponse Statut du mode sandbox
     */
    #[Route('/sandbox-status', name: 'app_communication_sandbox_status', methods: ['GET'])]
    public function sandboxStatus(): JsonResponse
    {
        return $this->json([
            'data' => [
                'sandbox_mode' => $this->communicationService->isSandboxMode(),
                'message' => $this->communicationService->isSandboxMode()
                    ? 'Mode sandbox activé - Les communications ne sont pas envoyées réellement'
                    : 'Mode production - Les communications sont envoyées réellement'
            ]
        ]);
    }

    /**
     * Afficher une communication spécifique
     *
     * Cette méthode permet de récupérer les détails complets d'une communication
     * incluant toutes les métadonnées et le contenu.
     *
     * @param string $id ID de la communication (UUID)
     *
     * @return JsonResponse Détails de la communication
     */
    #[Route('/{id}', name: 'app_communication_show', methods: ['GET'], priority: -1)]
    public function show(string $id): JsonResponse
    {
        $communication = $this->communicationRepository->find($id);

        if (!$communication) {
            return $this->json(['error' => 'Communication non trouvée'], Response::HTTP_NOT_FOUND);
        }

        return $this->json([
            'data' => $this->serializeCommunication($communication, true)
        ]);
    }

    /**
     * Envoyer une nouvelle communication
     *
     * Cette méthode permet d'envoyer une nouvelle communication à un patient
     * en spécifiant le type, le canal et les données personnalisées.
     *
     * Body JSON attendu :
     * {
     *   "patient_id": "uuid",
     *   "type": "RAPPEL_RDV",
     *   "canal": "EMAIL",
     *   "data": {...},
     *   "rendez_vous_id": "uuid" (optionnel)
     * }
     *
     * @param Request $request Requête HTTP avec données de la communication
     *
     * @return JsonResponse Communication créée et envoyée
     */
    #[Route('/', name: 'app_communication_send', methods: ['POST'])]
    public function send(Request $request): JsonResponse
    {
        // Vérifier le Content-Type
        $rawContent = $request->getContent();
        $contentType = $request->headers->get('Content-Type', '');
        if (!str_contains($contentType, 'application/json')) {
            return $this->json([
                'error' => 'Content-Type invalide',
                'message' => 'Le Content-Type doit être application/json',
                'received' => $contentType
            ], Response::HTTP_BAD_REQUEST);
        }

        $data = json_decode($rawContent, true);

        if (json_last_error() !== JSON_ERROR_NONE) {
            return $this->json([
                'error' => 'Données JSON invalides',
                'message' => json_last_error_msg(),
                'raw_content' => substr($rawContent, 0, 200) // Premiers 200 caractères pour debug
            ], Response::HTTP_BAD_REQUEST);
        }

        if (!$data || !is_array($data)) {
            return $this->json([
                'error' => 'Données invalides',
                'message' => 'Le body doit être un objet JSON valide'
            ], Response::HTTP_BAD_REQUEST);
        }

        // Normaliser patient_id (peut être envoyé comme 'patient' ou 'patient_id')
        if (empty($data['patient_id']) && !empty($data['patient'])) {
            $data['patient_id'] = $data['patient'];
        }
        
        // Validation des données requises avec détails
        $missing = [];
        if (empty($data['patient_id'])) {
            $missing[] = 'patient_id (ou patient)';
        }
        if (empty($data['type'])) {
            $missing[] = 'type';
        }
        if (empty($data['canal'])) {
            $missing[] = 'canal';
        }

        if (!empty($missing)) {
            $missingList = implode(', ', $missing);
            $message = count($missing) === 1 
                ? "Le champ requis suivant est manquant : {$missingList}"
                : "Les champs requis suivants sont manquants : {$missingList}";
            
            return $this->json([
                'error' => 'Données manquantes',
                'message' => $message,
                'missing_fields' => $missing,
                'required' => ['patient_id', 'type', 'canal'],
                'received' => array_keys($data),
                'help' => 'Assurez-vous d\'envoyer tous les champs requis : patient_id ou patient (UUID du patient ou IRI /api/patients/...), type (type de communication, ex: COMPTE_RENDU_DISPONIBLE), canal (EMAIL ou TELEPHONE)'
            ], Response::HTTP_BAD_REQUEST);
        }

        // Extraire l'UUID si c'est un IRI API Platform
        $patientId = $data['patient_id'];
        if (is_string($patientId) && str_starts_with($patientId, '/api/patients/')) {
            $patientId = basename($patientId);
        }
        // Si c'est un objet avec @id (format JSON-LD)
        if (is_array($patientId) && isset($patientId['@id'])) {
            $patientId = basename($patientId['@id']);
        }
        // Si c'est un objet avec id
        if (is_array($patientId) && isset($patientId['id'])) {
            $patientId = $patientId['id'];
        }
        
        // Récupérer le patient
        $patient = $this->patientRepository->find($patientId);
        if (!$patient) {
            return $this->json([
                'error' => 'Patient non trouvé',
                'patient_id' => $patientId,
                'message' => 'Le patient avec l\'ID fourni n\'existe pas dans la base de données'
            ], Response::HTTP_NOT_FOUND);
        }

        // Valider les enums avec détails et mapping automatique
        $enumErrors = [];
        $typeValue = $data['type'];
        $originalType = $typeValue;
        $wasMapped = false;
        
        // Mapping automatique complet des types de documents vers types de communication
        $typeMapping = $this->getDocumentTypeToCommunicationMapping();
        
        // Si le type est dans le mapping, utiliser le type mappé
        if (isset($typeMapping[$typeValue])) {
            $typeValue = $typeMapping[$typeValue];
            $wasMapped = true;
        }
        
        try {
            $type = TypeCommunication::from($typeValue);
        } catch (\ValueError $e) {
            $enumErrors[] = [
                'field' => 'type',
                'value' => $originalType,
                'mapped_value' => $wasMapped ? $typeValue : null,
                'valid_values' => array_map(fn($c) => $c->value, TypeCommunication::cases()),
                'suggestion' => $wasMapped 
                    ? sprintf('Le type "%s" a été automatiquement mappé vers "%s", mais ce type n\'existe pas. Utilisez un type valide.', $originalType, $typeValue)
                    : 'Utilisez COMPTE_RENDU_DISPONIBLE pour les comptes-rendus ou consultez la liste des types valides.'
            ];
        }

        try {
            $canal = CanalCommunication::from($data['canal']);
        } catch (\ValueError $e) {
            $enumErrors[] = [
                'field' => 'canal',
                'value' => $data['canal'],
                'valid_values' => array_map(fn($c) => $c->value, CanalCommunication::cases())
            ];
        }

        if (!empty($enumErrors)) {
            $errorMessages = [];
            foreach ($enumErrors as $error) {
                if ($error['field'] === 'type') {
                    $errorMessages[] = sprintf(
                        'Type de communication invalide : "%s". Types valides : %s. %s',
                        $error['value'],
                        implode(', ', $error['valid_values']),
                        $error['suggestion'] ?? ''
                    );
                } elseif ($error['field'] === 'canal') {
                    $errorMessages[] = sprintf(
                        'Canal de communication invalide : "%s". Canaux valides : %s',
                        $error['value'],
                        implode(', ', $error['valid_values'])
                    );
                }
            }
            
            return $this->json([
                'error' => 'Type ou canal de communication invalide',
                'message' => implode(' | ', $errorMessages),
                'errors' => $enumErrors,
                'help' => 'Pour un compte-rendu, utilisez le type COMPTE_RENDU_DISPONIBLE. Le canal doit être EMAIL ou TELEPHONE.'
            ], Response::HTTP_BAD_REQUEST);
        }

        // Récupérer le rendez-vous si spécifié
        $rendezVous = null;
        if (!empty($data['rendez_vous_id'])) {
            $rendezVous = $this->rendezVousRepository->find($data['rendez_vous_id']);
        }

        try {
            // Envoyer la communication
            $user = $this->getUser();
            if (!$user) {
                return $this->json(['error' => 'Utilisateur non authentifié'], 401);
            }

            $communication = $this->communicationService->sendCommunication(
                patient: $patient,
                type: $type,
                canal: $canal,
                data: $data['data'] ?? [],
                createdBy: $user,
                rendezVous: $rendezVous
            );

            return $this->json([
                'data' => $this->serializeCommunication($communication),
                'message' => 'Communication envoyée avec succès'
            ], Response::HTTP_CREATED);

        } catch (\Exception $e) {
            return $this->json([
                'error' => 'Erreur lors de l\'envoi de la communication',
                'details' => $e->getMessage()
            ], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    /**
     * Envoyer un rappel de rendez-vous
     *
     * Cette méthode spécialisée permet d'envoyer un rappel automatique
     * pour un rendez-vous spécifique.
     *
     * @param string $rendezVousId ID du rendez-vous (UUID)
     *
     * @return JsonResponse Communication de rappel envoyée
     */
    #[Route('/rappel-rendez-vous/{rendezVousId}', name: 'app_communication_rappel_rdv', methods: ['POST'])]
    public function sendRappelRendezVous(string $rendezVousId): JsonResponse
    {
        $rendezVous = $this->rendezVousRepository->find($rendezVousId);

        if (!$rendezVous) {
            return $this->json(['error' => 'Rendez-vous non trouvé'], Response::HTTP_NOT_FOUND);
        }

        try {
            $user = $this->getUser();
            if (!$user) {
                return $this->json(['error' => 'Utilisateur non authentifié'], 401);
            }

            $communication = $this->communicationService->sendRappelRendezVous(
                $rendezVous,
                $user
            );

            return $this->json([
                'data' => $this->serializeCommunication($communication),
                'message' => 'Rappel de rendez-vous envoyé avec succès'
            ], Response::HTTP_CREATED);

        } catch (\Exception $e) {
            return $this->json([
                'error' => 'Erreur lors de l\'envoi du rappel',
                'details' => $e->getMessage()
            ], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    /**
     * Envoyer une confirmation de rendez-vous
     *
     * Cette méthode spécialisée permet de confirmer la prise d'un rendez-vous
     * avec toutes les informations nécessaires.
     *
     * @param string $rendezVousId ID du rendez-vous (UUID)
     *
     * @return JsonResponse Communication de confirmation envoyée
     */
    #[Route('/confirmation-rendez-vous/{rendezVousId}', name: 'app_communication_confirmation_rdv', methods: ['POST'])]
    public function sendConfirmationRendezVous(string $rendezVousId): JsonResponse
    {
        $rendezVous = $this->rendezVousRepository->find($rendezVousId);

        if (!$rendezVous) {
            return $this->json(['error' => 'Rendez-vous non trouvé'], Response::HTTP_NOT_FOUND);
        }

        try {
            $user = $this->getUser();
            if (!$user instanceof User) {
                return $this->json(['error' => 'Utilisateur non authentifié'], 401);
            }

            $communication = $this->communicationService->sendConfirmationRendezVous(
                $rendezVous,
                $user
            );

            return $this->json([
                'data' => $this->serializeCommunication($communication),
                'message' => 'Confirmation de rendez-vous envoyée avec succès'
            ], Response::HTTP_CREATED);

        } catch (\Exception $e) {
            return $this->json([
                'error' => 'Erreur lors de l\'envoi de la confirmation',
                'details' => $e->getMessage()
            ], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    /**
     * Envoyer une annulation de rendez-vous
     *
     * Cette méthode envoie un message d'annulation pour un rendez-vous donné.
     * Optionnellement, un motif peut être transmis dans le body JSON: { "motif": "..." }
     */
    #[Route('/annulation-rendez-vous/{rendezVousId}', name: 'app_communication_annulation_rdv', methods: ['POST'])]
    public function sendAnnulationRendezVous(string $rendezVousId, Request $request): JsonResponse
    {
        $rendezVous = $this->rendezVousRepository->find($rendezVousId);

        if (!$rendezVous) {
            return $this->json(['error' => 'Rendez-vous non trouvé'], Response::HTTP_NOT_FOUND);
        }

        $data = json_decode($request->getContent(), true) ?: [];
        $motif = $data['motif'] ?? null;

        try {
            $user = $this->getUser();
            if (!$user instanceof User) {
                return $this->json(['error' => 'Utilisateur non authentifié'], 401);
            }

            $communication = $this->communicationService->sendAnnulationRendezVous(
                $rendezVous,
                $user,
                $motif
            );

            return $this->json([
                'data' => $this->serializeCommunication($communication),
                'message' => 'Annulation de rendez-vous envoyée avec succès'
            ], Response::HTTP_CREATED);

        } catch (\Exception $e) {
            return $this->json([
                'error' => "Erreur lors de l'envoi de l'annulation",
                'details' => $e->getMessage()
            ], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    /**
     * Envoyer une demande de documents
     *
     * Cette méthode permet de demander des documents spécifiques à un patient
     * avec une liste personnalisable des documents requis.
     *
     * Body JSON attendu :
     * {
     *   "patient_id": "uuid",
     *   "documents": [
     *     {"nom": "Carte vitale", "description": "Carte vitale à jour"},
     *     {"nom": "Dernières analyses", "description": "Analyses de sang récentes"}
     *   ]
     * }
     *
     * @param Request $request Requête HTTP avec données de la demande
     *
     * @return JsonResponse Communication de demande envoyée
     */
    #[Route('/demande-documents', name: 'app_communication_demande_doc', methods: ['POST'])]
    public function sendDemandeDocuments(Request $request): JsonResponse
    {
        $data = json_decode($request->getContent(), true);

        if (!$data || empty($data['patient_id'])) {
            return $this->json(['error' => 'ID du patient requis'], Response::HTTP_BAD_REQUEST);
        }

        $patient = $this->patientRepository->find($data['patient_id']);
        if (!$patient) {
            return $this->json(['error' => 'Patient non trouvé'], Response::HTTP_NOT_FOUND);
        }

        try {
            $user = $this->getUser();
            if (!$user instanceof User) {
                return $this->json(['error' => 'Utilisateur non authentifié'], 401);
            }

            $communication = $this->communicationService->sendDemandeDocuments(
                $patient,
                $data['documents'] ?? [],
                $user
            );

            return $this->json([
                'data' => $this->serializeCommunication($communication),
                'message' => 'Demande de documents envoyée avec succès'
            ], Response::HTTP_CREATED);

        } catch (\Exception $e) {
            return $this->json([
                'error' => 'Erreur lors de l\'envoi de la demande',
                'details' => $e->getMessage()
            ], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    /**
     * Sérialiser une communication pour la réponse JSON
     *
     * @param Communication $communication Communication à sérialiser
     * @param bool $includeContent Inclure le contenu complet (défaut: false)
     *
     * @return array Données sérialisées de la communication
     */
    private function serializeCommunication(Communication $communication, bool $includeContent = false): array
    {
        $data = [
            'id' => $communication->getId()->toString(),
            'patient' => $communication->getPatient() ? [
                'id' => $communication->getPatient()->getId(),
                'nom' => $communication->getPatient()->getNom(),
                'prenom' => $communication->getPatient()->getPrenom(),
                'genre' => $communication->getPatient()->getGenre()->value,
                'email' => $communication->getPatient()->getEmail(),
                'telephone' => $communication->getPatient()->getTelephone(),
            ] : null,
            'type' => $communication->getType()->value,
            'canal' => $communication->getCanal()->value,
            'statut' => $communication->getStatut()->value,
            'to_email' => $communication->getToEmail(),
            'to_phone' => $communication->getToPhone(),
            'sujet' => $communication->getSujet(),
            'created_at' => $communication->getCreatedAt()->format('Y-m-d H:i:s'),
            'sent_at' => $communication->getSentAt()?->format('Y-m-d H:i:s'),
            'created_by' => $communication->getCreatedBy() ? [
                'id' => $communication->getCreatedBy()->getId(),
                'email' => $communication->getCreatedBy()->getEmail(),
                'nom' => $communication->getCreatedBy()->getNom(),
                'prenom' => $communication->getCreatedBy()->getPrenom(),
            ] : null,
            'rendez_vous' => $communication->getRendezVous() ? [
                'id' => $communication->getRendezVous()->getId(),
                'start_at' => $communication->getRendezVous()->getStartAt()->format('Y-m-d H:i:s'),
                'end_at' => $communication->getRendezVous()->getEndAt()->format('Y-m-d H:i:s'),
                'motif' => $communication->getRendezVous()->getMotif(),
                'lieu' => $communication->getRendezVous()->getLieu(),
            ] : null,
        ];

        if ($includeContent) {
            $data['contenu'] = $communication->getContenu();
        }

        return $data;
    }

    /**
     * Obtenir le label lisible d'un type de communication
     *
     * @param TypeCommunication $type Type de communication
     *
     * @return string Label lisible
     */
    private function getTypeLabel(TypeCommunication $type): string
    {
        return match ($type) {
            TypeCommunication::RAPPEL_RDV => 'Rappel de rendez-vous',
            TypeCommunication::CONFIRMATION_RDV => 'Confirmation de rendez-vous',
            TypeCommunication::DEMANDE_DOC => 'Demande de documents',
            TypeCommunication::ANNULATION_RDV => 'Annulation de rendez-vous',
            TypeCommunication::RESULTATS_ANALYSES => 'Résultats d\'analyses',
            TypeCommunication::RAPPEL_VACCINATION => 'Rappel de vaccination',
            TypeCommunication::CONVOCATION => 'Convocation',
            TypeCommunication::RELANCE_PAIEMENT => 'Relance de paiement',
            TypeCommunication::INFORMATIONS_GENERALES => 'Informations générales',
            TypeCommunication::COMPTE_RENDU_DISPONIBLE => 'Compte-rendu disponible',
        };
    }

    /**
     * Obtenir la description d'un type de communication
     *
     * @param TypeCommunication $type Type de communication
     *
     * @return string Description
     */
    private function getTypeDescription(TypeCommunication $type): string
    {
        return match ($type) {
            TypeCommunication::RAPPEL_RDV => 'Rappel automatique avant un rendez-vous médical',
            TypeCommunication::CONFIRMATION_RDV => 'Confirmation de prise de rendez-vous avec détails',
            TypeCommunication::DEMANDE_DOC => 'Demande de documents médicaux spécifiques',
            TypeCommunication::ANNULATION_RDV => 'Notification d\'annulation de rendez-vous',
            TypeCommunication::RESULTATS_ANALYSES => 'Transmission de résultats d\'analyses médicales',
            TypeCommunication::RAPPEL_VACCINATION => 'Rappel de vaccination ou de rappels médicaux',
            TypeCommunication::CONVOCATION => 'Convocation pour consultation ou examen',
            TypeCommunication::RELANCE_PAIEMENT => 'Relance pour paiement de factures médicales',
            TypeCommunication::INFORMATIONS_GENERALES => 'Informations générales sur le cabinet ou la santé',
            TypeCommunication::COMPTE_RENDU_DISPONIBLE => 'Notification qu\'un compte-rendu médical est disponible',
        };
    }

    /**
     * Obtenir les canaux recommandés pour un type de communication
     *
     * @param TypeCommunication $type Type de communication
     *
     * @return array Canaux recommandés
     */
    private function getRecommendedCanals(TypeCommunication $type): array
    {
        return match ($type) {
            TypeCommunication::RAPPEL_RDV,
            TypeCommunication::CONFIRMATION_RDV,
            TypeCommunication::ANNULATION_RDV => ['EMAIL', 'TELEPHONE'],
            TypeCommunication::DEMANDE_DOC,
            TypeCommunication::RESULTATS_ANALYSES,
            TypeCommunication::CONVOCATION,
            TypeCommunication::RELANCE_PAIEMENT,
            TypeCommunication::COMPTE_RENDU_DISPONIBLE => ['EMAIL'],
            TypeCommunication::RAPPEL_VACCINATION,
            TypeCommunication::INFORMATIONS_GENERALES => ['EMAIL', 'TELEPHONE'],
        };
    }

    /**
     * Obtenir le label lisible d'un canal de communication
     *
     * @param CanalCommunication $canal Canal de communication
     *
     * @return string Label lisible
     */
    private function getCanalLabel(CanalCommunication $canal): string
    {
        return match ($canal) {
            CanalCommunication::EMAIL => 'Email',
            CanalCommunication::TELEPHONE => 'Téléphone',
            CanalCommunication::SMS => 'SMS',
        };
    }

    /**
     * Récupérer une valeur de filtre avec support string/array
     *
     * @param Request $request Requête HTTP
     * @param string $key Clé du paramètre
     *
     * @return string|array|null Valeur du filtre
     */
    private function getFilterValue(Request $request, string $key): string|array|null
    {
        // Essayer d'abord de récupérer comme array (pour les paramètres multiples)
        $arrayValue = $request->query->all($key);

        if ($arrayValue === []) {
            // Pas de paramètre array, essayer comme string
            return $request->query->get($key);
        }

        // Si c'est un array avec un seul élément, le retourner comme string
        if (count($arrayValue) === 1) {
            return $arrayValue[0];
        }

        // Sinon retourner l'array complet
        return $arrayValue;
    }

    /**
     * Obtenir le mapping complet des types de documents vers les types de communication
     *
     * Cette méthode mappe tous les types de documents (TypeDocument et TypeDocumentMedical)
     * vers les types de communication appropriés pour permettre l'envoi automatique
     * de communications lors de l'upload de documents.
     *
     * @return array Mapping [type_document => type_communication]
     */
    private function getDocumentTypeToCommunicationMapping(): array
    {
        return [
            // === ALIAS POUR ENVOI DE DOCUMENTS ===
            'ENVOI_DOC' => 'COMPTE_RENDU_DISPONIBLE',
            'ENVOI_DOCUMENT' => 'COMPTE_RENDU_DISPONIBLE',
            
            // === COMPTES-RENDUS MÉDICAUX ===
            'COMPTE_RENDU_CONSULTATION' => 'COMPTE_RENDU_DISPONIBLE',
            'COMPTE_RENDU_HOSPITALISATION' => 'COMPTE_RENDU_DISPONIBLE',
            'COMPTE_RENDU_OPERATOIRE' => 'COMPTE_RENDU_DISPONIBLE',
            'COMPTE_RENDU_URGENCE' => 'COMPTE_RENDU_DISPONIBLE',
            'COMPTE_RENDU' => 'COMPTE_RENDU_DISPONIBLE',

            // === RÉSULTATS D'EXAMENS ET ANALYSES ===
            'ANALYSES_BIOLOGIQUES' => 'RESULTATS_ANALYSES',
            'ANALYSES_ANATOMOPATHOLOGIQUES' => 'RESULTATS_ANALYSES',
            'ELECTROCARDIOGRAMME' => 'RESULTATS_ANALYSES',
            'SPIROMETRIE' => 'RESULTATS_ANALYSES',
            'RADIOGRAPHIE' => 'RESULTATS_ANALYSES',
            'ECHOGRAPHIE' => 'RESULTATS_ANALYSES',
            'ENDOSCOPIE' => 'RESULTATS_ANALYSES',
            'DERMATOSCOPIE' => 'RESULTATS_ANALYSES',

            // === DOCUMENTS DE PRESCRIPTION ===
            'ORDONNANCE' => 'INFORMATIONS_GENERALES',
            'PRESCRIPTION_EXAMEN' => 'INFORMATIONS_GENERALES',

            // === CERTIFICATS ET ATTESTATIONS ===
            'CERTIFICAT' => 'INFORMATIONS_GENERALES',
            'CERTIFICAT_MEDICAL' => 'INFORMATIONS_GENERALES',
            'CERTIFICAT_DE_DECES' => 'INFORMATIONS_GENERALES',
            'ATTESTATION_MALADIE' => 'INFORMATIONS_GENERALES',

            // === DOCUMENTS ADMINISTRATIFS ===
            'FSE' => 'INFORMATIONS_GENERALES',
            'FACTURE_MEDICALE' => 'RELANCE_PAIEMENT',
            'CONVENTION_MEDICALE' => 'INFORMATIONS_GENERALES',
            'CARTE_IDENTITE' => 'INFORMATIONS_GENERALES',
            'CARTE_VITALE' => 'INFORMATIONS_GENERALES',
            'CARTE_MUTUELLE' => 'INFORMATIONS_GENERALES',
            'CONTACTS_URGENCE' => 'INFORMATIONS_GENERALES',

            // === DOCUMENTS DE SUIVI ===
            'DOSSIER_MEDICAL' => 'INFORMATIONS_GENERALES',
            'PLAN_DE_SOINS' => 'INFORMATIONS_GENERALES',
            'SUIVI_THERAPEUTIQUE' => 'INFORMATIONS_GENERALES',

            // === DOCUMENTS SPÉCIALISÉS ===
            'PSYCHOLOGIE' => 'INFORMATIONS_GENERALES',
            'KINESITHERAPIE' => 'INFORMATIONS_GENERALES',
            'DIETETIQUE' => 'INFORMATIONS_GENERALES',

            // === DOCUMENTS D'URGENCE ===
            'FICHE_DE_LIAISON' => 'INFORMATIONS_GENERALES',
            'PROTOCOLE_URGENCE' => 'INFORMATIONS_GENERALES',

            // === DOCUMENTS DE RECHERCHE ===
            'ETUDE_CLINIQUE' => 'INFORMATIONS_GENERALES',
            'PUBLICATION_MEDICALE' => 'INFORMATIONS_GENERALES',

            // === AUTRE ===
            'AUTRE' => 'INFORMATIONS_GENERALES',
        ];
    }
}
