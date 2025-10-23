<?php

namespace App\Controller;

use App\Entity\Communication;
use App\Entity\Patient;
use App\Entity\RendezVous;
use App\Enum\CanalCommunication;
use App\Enum\StatutCommunication;
use App\Enum\TypeCommunication;
use App\Repository\CommunicationRepository;
use App\Repository\PatientRepository;
use App\Repository\RendezVousRepository;
use App\Service\NotificationService;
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
     * @param NotificationService $notificationService Service de gestion des notifications
     * @param EntityManagerInterface $entityManager Gestionnaire d'entités Doctrine
     * @param ValidatorInterface $validator Service de validation des données
     */
    public function __construct(
        private CommunicationRepository $communicationRepository,
        private PatientRepository $patientRepository,
        private RendezVousRepository $rendezVousRepository,
        private NotificationService $notificationService,
        private EntityManagerInterface $entityManager,
        private ValidatorInterface $validator
    ) {}

    /**
     * Lister les communications avec filtres et pagination
     *
     * Cette méthode permet de récupérer la liste des communications avec des options
     * de filtrage avancées (patient, type, statut, dates) et de pagination.
     *
     * Paramètres de requête supportés :
     * - patient_id: ID du patient pour filtrer par patient spécifique
     * - type: Type de communication à filtrer
     * - statut: Statut de la communication (BROUILLON, ENVOYE, ECHEC)
     * - canal: Canal d'envoi (EMAIL, TELEPHONE)
     * - date_from: Date de début pour filtrer par période
     * - date_to: Date de fin pour filtrer par période
     * - page: Numéro de page (défaut: 1)
     * - per_page: Nombre d'éléments par page (défaut: 25)
     *
     * @param Request $request Requête HTTP avec paramètres de filtrage
     *
     * @return JsonResponse Liste paginée des communications avec métadonnées
     */
    #[Route('/', name: 'app_communication_index', methods: ['GET'])]
    public function index(Request $request): JsonResponse
    {
        $page = max(1, (int) $request->query->get('page', 1));
        $perPage = min(100, max(1, (int) $request->query->get('per_page', 25)));

        $filters = [
            'patient_id' => $request->query->get('patient_id'),
            'type' => $request->query->get('type'),
            'statut' => $request->query->get('statut'),
            'canal' => $request->query->get('canal'),
            'date_from' => $request->query->get('date_from'),
            'date_to' => $request->query->get('date_to'),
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
     * Afficher une communication spécifique
     *
     * Cette méthode permet de récupérer les détails complets d'une communication
     * incluant toutes les métadonnées et le contenu.
     *
     * @param string $id ID de la communication (UUID)
     *
     * @return JsonResponse Détails de la communication
     */
    #[Route('/{id}', name: 'app_communication_show', methods: ['GET'])]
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
        $data = json_decode($request->getContent(), true);

        if (!$data) {
            return $this->json(['error' => 'Données JSON invalides'], Response::HTTP_BAD_REQUEST);
        }

        // Validation des données requises
        if (empty($data['patient_id']) || empty($data['type']) || empty($data['canal'])) {
            return $this->json([
                'error' => 'Données manquantes',
                'required' => ['patient_id', 'type', 'canal']
            ], Response::HTTP_BAD_REQUEST);
        }

        // Récupérer le patient
        $patient = $this->patientRepository->find($data['patient_id']);
        if (!$patient) {
            return $this->json(['error' => 'Patient non trouvé'], Response::HTTP_NOT_FOUND);
        }

        // Valider les enums
        try {
            $type = TypeCommunication::from($data['type']);
            $canal = CanalCommunication::from($data['canal']);
        } catch (\ValueError $e) {
            return $this->json(['error' => 'Type ou canal de communication invalide'], Response::HTTP_BAD_REQUEST);
        }

        // Récupérer le rendez-vous si spécifié
        $rendezVous = null;
        if (!empty($data['rendez_vous_id'])) {
            $rendezVous = $this->rendezVousRepository->find($data['rendez_vous_id']);
        }

        try {
            // Envoyer la communication
            $user = $this->getUser();
            if (!$user instanceof User) {
                return $this->json(['error' => 'Utilisateur non authentifié'], 401);
            }
            
            $communication = $this->notificationService->sendCommunication(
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
            if (!$user instanceof User) {
                return $this->json(['error' => 'Utilisateur non authentifié'], 401);
            }
            
            $communication = $this->notificationService->sendRappelRendezVous(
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
            
            $communication = $this->notificationService->sendConfirmationRendezVous(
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
            
            $communication = $this->notificationService->sendDemandeDocuments(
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

        $stats = $this->notificationService->getStatistics($dateFrom, $dateTo);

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
        $types = array_map(fn($type) => [
            'value' => $type->value,
            'label' => $this->getTypeLabel($type),
            'description' => $this->getTypeDescription($type),
            'recommended_canals' => $this->getRecommendedCanals($type)
        ], TypeCommunication::cases());

        $canals = array_map(fn($canal) => [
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
                'sandbox_mode' => $this->notificationService->isSandboxMode(),
                'message' => $this->notificationService->isSandboxMode() 
                    ? 'Mode sandbox activé - Les communications ne sont pas envoyées réellement'
                    : 'Mode production - Les communications sont envoyées réellement'
            ]
        ]);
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
            'id' => $communication->getId(),
            'patient' => [
                'id' => $communication->getPatient()->getId(),
                'nom' => $communication->getPatient()->getNom(),
                'prenom' => $communication->getPatient()->getPrenom(),
                'email' => $communication->getPatient()->getEmail(),
                'telephone' => $communication->getPatient()->getTelephone(),
            ],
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
            TypeCommunication::RELANCE_PAIEMENT => ['EMAIL'],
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
            CanalCommunication::TELEPHONE => 'Téléphone/SMS',
        };
    }
}

