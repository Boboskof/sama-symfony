<?php

namespace App\Controller;

use App\Entity\RendezVous;
use App\Entity\Patient;
use App\Service\PlanningService;
use App\Repository\PatientRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Contrôleur API pour la gestion des rendez-vous médicaux
 * 
 * Ce contrôleur fournit une API REST complète pour la gestion des rendez-vous,
 * incluant la création, la consultation, la modification et la suppression
 * des rendez-vous avec gestion des conflits et planification.
 * 
 * Fonctionnalités principales :
 * - CRUD complet des rendez-vous
 * - Gestion des conflits d'horaire
 * - Planification et disponibilités
 * - Annulation et validation des rendez-vous
 * - Recherche par période et patient
 * - Statistiques et rappels
 * 
 * @author Borys web5
 * @version 1.0
 */
#[Route('/api/rendez-vous')]
#[IsGranted('ROLE_USER')]
class RendezVousController extends AbstractController
{
    /**
     * Constructeur du contrôleur de rendez-vous
     * 
     * @param PlanningService $planningService Service de gestion de la planification
     * @param PatientRepository $patientRepository Repository pour la gestion des patients
     */
    public function __construct(
        private PlanningService $planningService,
        private PatientRepository $patientRepository
    ) {}

    /**
     * Lister les rendez-vous avec filtres et pagination
     * 
     * Cette méthode permet de récupérer la liste des rendez-vous avec des options
     * de filtrage par période et patient, ainsi qu'une pagination robuste.
     * 
     * Paramètres de requête supportés :
     * - date_debut: Date de début pour filtrer par période
     * - date_fin: Date de fin pour filtrer par période
     * - patient_id: ID du patient pour filtrer par patient spécifique
     * - statut: Statut du rendez-vous (PLANIFIE, ANNULE, TERMINE)
     * - page: Numéro de page (défaut: 1)
     * - per_page: Nombre d'éléments par page (défaut: 25)
     * 
     * @param Request $request Requête HTTP avec paramètres de filtrage
     * 
     * @return JsonResponse Liste paginée des rendez-vous avec métadonnées
     */
    #[Route('/', name: 'app_rendez_vous_index', methods: ['GET'])]
    public function index(Request $request): JsonResponse
    {
        $dateDebut = $request->query->get('date_debut') ? 
            new \DateTime($request->query->get('date_debut')) : null;
        $dateFin = $request->query->get('date_fin') ? 
            new \DateTime($request->query->get('date_fin')) : null;
        $patientId = $request->query->get('patient_id');
        $praticien = $request->query->get('praticien');
        $statut = $request->query->get('statut');
        $page = (int) $request->query->get('page', 1);
        $perPage = min(100, (int) $request->query->get('per_page', 25));

        $patient = $patientId ? $this->patientRepository->find($patientId) : null;

        [$rendezVous, $total] = $this->planningService->searchRendezVous(
            $dateDebut,
            $dateFin,
            $patient,
            $praticien,
            $statut ? \App\Enum\StatutRendezVous::from($statut) : null,
            $page,
            $perPage
        );

        return $this->json([
            'data' => array_map([$this, 'serializeRendezVous'], $rendezVous),
            'pagination' => [
                'current_page' => $page,
                'per_page' => $perPage,
                'total' => $total,
                'total_pages' => ceil($total / $perPage),
            ],
            'filters' => [
                'date_debut' => $dateDebut?->format('Y-m-d'),
                'date_fin' => $dateFin?->format('Y-m-d'),
                'patient_id' => $patientId,
                'praticien' => $praticien,
                'statut' => $statut,
            ]
        ]);
    }

    /**
     * Afficher les détails d'un rendez-vous spécifique
     * 
     * Cette méthode retourne les informations complètes d'un rendez-vous,
     * incluant toutes ses métadonnées et les informations du patient associé.
     * 
     * @param RendezVous $rendezVous Rendez-vous à afficher (résolu automatiquement par l'ID dans l'URL)
     * 
     * @return JsonResponse Détails complets du rendez-vous
     */
    #[Route('/{id}', name: 'app_rendez_vous_show', methods: ['GET'])]
    public function show(RendezVous $rendezVous): JsonResponse
    {
        return $this->json([
            'data' => $this->serializeRendezVous($rendezVous, true)
        ]);
    }

    /**
     * Créer un nouveau rendez-vous
     * 
     * Cette méthode gère la création d'un nouveau rendez-vous avec validation
     * des conflits d'horaire et vérification de la disponibilité.
     * 
     * Le corps de la requête doit contenir un JSON avec les données du rendez-vous :
     * - patient_id: ID du patient (obligatoire)
     * - start_at: Date et heure de début (obligatoire, format Y-m-d H:i:s)
     * - end_at: Date et heure de fin (obligatoire, format Y-m-d H:i:s)
     * - praticien: Nom du praticien (obligatoire)
     * - type: Type de rendez-vous (optionnel)
     * - notes: Notes complémentaires (optionnel)
     * 
     * @param Request $request Requête HTTP contenant les données du rendez-vous en JSON
     * 
     * @return JsonResponse Rendez-vous créé ou erreurs de validation
     */
    #[Route('/', name: 'app_rendez_vous_new', methods: ['POST'])]
    public function new(Request $request): JsonResponse
    {
        $data = json_decode($request->getContent(), true);
        
        if (!$data) {
            return $this->json(['error' => 'Invalid JSON'], Response::HTTP_BAD_REQUEST);
        }

        try {
            $rendezVous = $this->planningService->createRendezVous($data);

            return $this->json([
                'data' => $this->serializeRendezVous($rendezVous, true)
            ], Response::HTTP_CREATED);

        } catch (\InvalidArgumentException $e) {
            return $this->json([
                'error' => $e->getMessage()
            ], Response::HTTP_BAD_REQUEST);
        } catch (\Exception $e) {
            return $this->json([
                'error' => 'Erreur lors de la création du rendez-vous: ' . $e->getMessage()
            ], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    #[Route('/{id}', name: 'app_rendez_vous_edit', methods: ['PUT', 'PATCH'])]
    public function edit(Request $request, RendezVous $rendezVous): JsonResponse
    {
        $data = json_decode($request->getContent(), true);
        
        if (!$data) {
            return $this->json(['error' => 'Invalid JSON'], Response::HTTP_BAD_REQUEST);
        }

        try {
            $rendezVous = $this->planningService->updateRendezVous($rendezVous, $data);

            return $this->json([
                'data' => $this->serializeRendezVous($rendezVous, true)
            ]);

        } catch (\InvalidArgumentException $e) {
            return $this->json([
                'error' => $e->getMessage()
            ], Response::HTTP_BAD_REQUEST);
        } catch (\Exception $e) {
            return $this->json([
                'error' => 'Erreur lors de la mise à jour du rendez-vous: ' . $e->getMessage()
            ], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    /**
     * Supprimer un rendez-vous
     * 
     * Cette méthode annule et supprime un rendez-vous. Le rendez-vous est marqué
     * comme annulé avec un motif de suppression.
     * 
     * ATTENTION: Cette action annule définitivement le rendez-vous !
     * 
     * @param RendezVous $rendezVous Rendez-vous à supprimer (résolu automatiquement par l'ID)
     * 
     * @return JsonResponse Confirmation de suppression
     */
    #[Route('/{id}', name: 'app_rendez_vous_delete', methods: ['DELETE'])]
    public function delete(RendezVous $rendezVous): JsonResponse
    {
        try {
            $this->planningService->cancelRendezVous($rendezVous, 'Supprimé par l\'utilisateur');

            return $this->json([
                'message' => 'Rendez-vous supprimé avec succès'
            ]);

        } catch (\Exception $e) {
            return $this->json([
                'error' => 'Erreur lors de la suppression du rendez-vous: ' . $e->getMessage()
            ], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    /**
     * Annuler un rendez-vous
     * 
     * Cette méthode annule un rendez-vous en le marquant comme annulé
     * avec un motif optionnel. Le rendez-vous reste dans le système
     * mais n'est plus considéré comme actif.
     * 
     * Le corps de la requête peut contenir un JSON avec :
     * - motif: Motif d'annulation (optionnel)
     * 
     * @param Request $request Requête HTTP avec motif d'annulation optionnel
     * @param RendezVous $rendezVous Rendez-vous à annuler (résolu automatiquement par l'ID)
     * 
     * @return JsonResponse Rendez-vous annulé avec motif
     */
    #[Route('/{id}/annuler', name: 'app_rendez_vous_cancel', methods: ['POST'])]
    public function cancel(Request $request, RendezVous $rendezVous): JsonResponse
    {
        $data = json_decode($request->getContent(), true);
        $motif = $data['motif'] ?? null;

        try {
            $rendezVous = $this->planningService->cancelRendezVous($rendezVous, $motif);

            return $this->json([
                'data' => $this->serializeRendezVous($rendezVous, true)
            ]);

        } catch (\InvalidArgumentException $e) {
            return $this->json([
                'error' => $e->getMessage()
            ], Response::HTTP_BAD_REQUEST);
        }
    }

    /**
     * Marquer un rendez-vous comme terminé
     * 
     * Cette méthode marque un rendez-vous comme terminé, indiquant
     * que la consultation a eu lieu avec succès.
     * 
     * @param RendezVous $rendezVous Rendez-vous à terminer (résolu automatiquement par l'ID)
     * 
     * @return JsonResponse Rendez-vous marqué comme terminé
     */
    #[Route('/{id}/terminer', name: 'app_rendez_vous_complete', methods: ['POST'])]
    public function complete(RendezVous $rendezVous): JsonResponse
    {
        try {
            $rendezVous = $this->planningService->completeRendezVous($rendezVous);

            return $this->json([
                'data' => $this->serializeRendezVous($rendezVous, true)
            ]);

        } catch (\InvalidArgumentException $e) {
            return $this->json([
                'error' => $e->getMessage()
            ], Response::HTTP_BAD_REQUEST);
        }
    }

    /**
     * Obtenir les rendez-vous d'aujourd'hui
     * 
     * Cette méthode retourne tous les rendez-vous prévus pour la journée actuelle.
     * Utile pour l'affichage du planning du jour.
     * 
     * @return JsonResponse Liste des rendez-vous d'aujourd'hui
     */
    #[Route('/aujourd-hui', name: 'app_rendez_vous_today', methods: ['GET'])]
    public function today(): JsonResponse
    {
        $rendezVous = $this->planningService->getTodayRendezVous();

        return $this->json([
            'data' => array_map([$this, 'serializeRendezVous'], $rendezVous),
            'date' => (new \DateTime())->format('Y-m-d')
        ]);
    }

    /**
     * Obtenir les rendez-vous de la semaine
     * 
     * Cette méthode retourne tous les rendez-vous prévus pour la semaine
     * contenant la date spécifiée (ou la semaine actuelle si aucune date fournie).
     * 
     * Paramètres de requête :
     * - date: Date pour déterminer la semaine (format Y-m-d, optionnel)
     * 
     * @param Request $request Requête HTTP avec date optionnelle
     * 
     * @return JsonResponse Liste des rendez-vous de la semaine
     */
    #[Route('/semaine', name: 'app_rendez_vous_week', methods: ['GET'])]
    public function week(Request $request): JsonResponse
    {
        $date = $request->query->get('date') ? 
            new \DateTime($request->query->get('date')) : new \DateTime();

        $rendezVous = $this->planningService->getWeekRendezVous($date);

        $weekStart = clone $date;
        $weekStart->modify('monday this week');
        $weekEnd = clone $date;
        $weekEnd->modify('sunday this week');

        return $this->json([
            'data' => array_map([$this, 'serializeRendezVous'], $rendezVous),
            'week' => [
                'start' => $weekStart->format('Y-m-d'),
                'end' => $weekEnd->format('Y-m-d')
            ]
        ]);
    }

    #[Route('/disponibilites', name: 'app_rendez_vous_availability', methods: ['GET'])]
    public function availability(Request $request): JsonResponse
    {
        $dateDebut = $request->query->get('date_debut') ? 
            new \DateTime($request->query->get('date_debut')) : new \DateTime();
        $dateFin = $request->query->get('date_fin') ? 
            new \DateTime($request->query->get('date_fin')) : (clone $dateDebut)->modify('+7 days');
        $duree = (int) $request->query->get('duree', 30);
        $intervalle = (int) $request->query->get('intervalle', 30);

        $disponibilites = $this->planningService->getAvailability(
            $dateDebut,
            $dateFin,
            $duree,
            $intervalle
        );

        return $this->json([
            'data' => $disponibilites,
            'filters' => [
                'date_debut' => $dateDebut->format('Y-m-d'),
                'date_fin' => $dateFin->format('Y-m-d'),
                'duree' => $duree,
                'intervalle' => $intervalle
            ]
        ]);
    }

    /**
     * Obtenir des suggestions de créneaux pour un patient
     * 
     * Cette méthode propose des créneaux disponibles pour un patient spécifique,
     * en tenant compte de ses rendez-vous existants et des disponibilités.
     * 
     * Paramètres de requête :
     * - date: Date de référence pour les suggestions (format Y-m-d, optionnel)
     * - duree: Durée souhaitée en minutes (défaut: 30)
     * 
     * @param Request $request Requête HTTP avec paramètres de suggestion
     * @param string $patientId ID du patient pour lequel proposer des créneaux
     * 
     * @return JsonResponse Liste des créneaux suggérés
     */
    #[Route('/patient/{patientId}/suggestions', name: 'app_rendez_vous_suggestions', methods: ['GET'])]
    public function suggestions(Request $request, string $patientId): JsonResponse
    {
        $patient = $this->patientRepository->find($patientId);
        
        if (!$patient) {
            return $this->json([
                'error' => 'Patient non trouvé'
            ], Response::HTTP_NOT_FOUND);
        }

        $date = $request->query->get('date') ? 
            new \DateTime($request->query->get('date')) : new \DateTime();
        $duree = (int) $request->query->get('duree', 30);

        $suggestions = $this->planningService->suggestTimeSlots($patient, $date, $duree);

        return $this->json([
            'data' => $suggestions,
            'patient' => [
                'id' => $patient->getId(),
                'nom' => $patient->getNom(),
                'prenom' => $patient->getPrenom()
            ]
        ]);
    }

    /**
     * Obtenir les rendez-vous à venir pour un patient
     * 
     * Cette méthode retourne les prochains rendez-vous prévus pour un patient
     * spécifique, utiles pour l'affichage du planning patient.
     * 
     * Paramètres de requête :
     * - limit: Nombre maximum de rendez-vous à retourner (défaut: 10)
     * 
     * @param Request $request Requête HTTP avec limite optionnelle
     * @param string $patientId ID du patient
     * 
     * @return JsonResponse Liste des rendez-vous à venir
     */
    #[Route('/patient/{patientId}/a-venir', name: 'app_rendez_vous_upcoming', methods: ['GET'])]
    public function upcoming(Request $request, string $patientId): JsonResponse
    {
        $patient = $this->patientRepository->find($patientId);
        
        if (!$patient) {
            return $this->json([
                'error' => 'Patient non trouvé'
            ], Response::HTTP_NOT_FOUND);
        }

        $limit = (int) $request->query->get('limit', 10);
        $rendezVous = $this->planningService->getUpcomingForPatient($patient, $limit);

        return $this->json([
            'data' => array_map([$this, 'serializeRendezVous'], $rendezVous)
        ]);
    }

    /**
     * Obtenir les statistiques des rendez-vous
     * 
     * Cette méthode retourne des statistiques détaillées sur les rendez-vous
     * pour une période donnée, incluant les taux d'annulation, de réalisation, etc.
     * 
     * Paramètres de requête :
     * - date_debut: Date de début de la période (format Y-m-d, défaut: -30 jours)
     * - date_fin: Date de fin de la période (format Y-m-d, défaut: aujourd'hui)
     * 
     * @param Request $request Requête HTTP avec période de statistiques
     * 
     * @return JsonResponse Statistiques détaillées des rendez-vous
     */
    #[Route('/statistiques', name: 'app_rendez_vous_statistics', methods: ['GET'])]
    public function statistics(Request $request): JsonResponse
    {
        $dateDebut = $request->query->get('date_debut') ? 
            new \DateTime($request->query->get('date_debut')) : (new \DateTime())->modify('-30 days');
        $dateFin = $request->query->get('date_fin') ? 
            new \DateTime($request->query->get('date_fin')) : new \DateTime();

        $stats = $this->planningService->getStatistics($dateDebut, $dateFin);

        return $this->json([
            'data' => $stats,
            'period' => [
                'debut' => $dateDebut->format('Y-m-d'),
                'fin' => $dateFin->format('Y-m-d')
            ]
        ]);
    }

    /**
     * Obtenir les rendez-vous nécessitant des rappels
     * 
     * Cette méthode retourne les rendez-vous pour lesquels des rappels
     * doivent être envoyés (par exemple, 24h avant le rendez-vous).
     * 
     * @return JsonResponse Liste des rendez-vous nécessitant des rappels
     */
    #[Route('/rappels', name: 'app_rendez_vous_reminders', methods: ['GET'])]
    public function reminders(): JsonResponse
    {
        $rendezVous = $this->planningService->getPendingReminders();

        return $this->json([
            'data' => array_map([$this, 'serializeRendezVous'], $rendezVous)
        ]);
    }

    #[Route('/{id}/rappel-envoye', name: 'app_rendez_vous_mark_reminder', methods: ['POST'])]
    public function markReminderSent(RendezVous $rendezVous): JsonResponse
    {
        $this->planningService->markReminderSent($rendezVous);

        return $this->json([
            'message' => 'Rappel marqué comme envoyé'
        ]);
    }

    /**
     * Vérifier les conflits d'horaire pour un créneau
     * 
     * Cette méthode vérifie si un créneau horaire est disponible pour un patient,
     * en excluant éventuellement un rendez-vous existant (utile pour la modification).
     * 
     * Le corps de la requête doit contenir un JSON avec :
     * - patient_id: ID du patient (obligatoire)
     * - start_at: Date et heure de début (obligatoire, format Y-m-d H:i:s)
     * - end_at: Date et heure de fin (obligatoire, format Y-m-d H:i:s)
     * - exclude_id: ID du rendez-vous à exclure de la vérification (optionnel)
     * 
     * @param Request $request Requête HTTP avec données du créneau à vérifier
     * 
     * @return JsonResponse Résultat de la vérification de disponibilité
     */
    #[Route('/verifier-conflit', name: 'app_rendez_vous_check_conflict', methods: ['POST'])]
    public function checkConflict(Request $request): JsonResponse
    {
        $data = json_decode($request->getContent(), true);
        
        if (!isset($data['patient_id'], $data['start_at'], $data['end_at'])) {
            return $this->json([
                'error' => 'Missing required fields: patient_id, start_at, end_at'
            ], Response::HTTP_BAD_REQUEST);
        }

        try {
            $patient = $this->patientRepository->find($data['patient_id']);
            if (!$patient) {
                return $this->json([
                    'error' => 'Patient non trouvé'
                ], Response::HTTP_NOT_FOUND);
            }

            $startAt = new \DateTime($data['start_at']);
            $endAt = new \DateTime($data['end_at']);
            $excludeId = $data['exclude_id'] ?? null;

            $isAvailable = $this->planningService->isTimeSlotAvailableForPatient(
                $patient,
                $startAt,
                $endAt,
                $excludeId ? $this->getDoctrine()->getRepository(RendezVous::class)->find($excludeId) : null
            );

            return $this->json([
                'available' => $isAvailable,
                'slot' => [
                    'start' => $startAt->format('Y-m-d H:i:s'),
                    'end' => $endAt->format('Y-m-d H:i:s')
                ]
            ]);

        } catch (\Exception $e) {
            return $this->json([
                'error' => 'Invalid date format'
            ], Response::HTTP_BAD_REQUEST);
        }
    }

    /**
     * Sérialiser un rendez-vous en tableau pour la réponse JSON
     * 
     * Cette méthode privée convertit une entité RendezVous en tableau associatif
     * pour la sérialisation JSON, avec des options de détail configurables.
     * 
     * @param RendezVous $rendezVous Rendez-vous à sérialiser
     * @param bool $detailed Inclure les détails supplémentaires (durée, créateur, médecin)
     * 
     * @return array Données sérialisées du rendez-vous
     */
    private function serializeRendezVous(RendezVous $rendezVous, bool $detailed = false): array
    {
        $data = [
            'id' => $rendezVous->getId(),
            'start_at' => $rendezVous->getStartAt()->format('Y-m-d H:i:s'),
            'end_at' => $rendezVous->getEndAt()->format('Y-m-d H:i:s'),
            'statut' => $rendezVous->getStatut()->value,
            'motif' => $rendezVous->getMotif(),
            'lieu' => $rendezVous->getLieu(),
            'created_at' => $rendezVous->getCreatedAt()->format('Y-m-d H:i:s'),
            'patient' => [
                'id' => $rendezVous->getPatient()->getId(),
                'nom' => $rendezVous->getPatient()->getNom(),
                'prenom' => $rendezVous->getPatient()->getPrenom(),
                'telephone' => $rendezVous->getPatient()->getTelephone(),
                'email' => $rendezVous->getPatient()->getEmail(),
            ]
        ];

        if ($detailed) {
            $data['updated_at'] = $rendezVous->getUpdatedAt()?->format('Y-m-d H:i:s');
            $data['reminder_sent'] = $rendezVous->isReminderSent();
            $data['duration_minutes'] = $this->planningService->calculateDuration($rendezVous);
            $data['created_by'] = $rendezVous->getCreatedBy()?->getEmail();
            
            if ($rendezVous->getMedecin()) {
                $data['medecin'] = [
                    'id' => $rendezVous->getMedecin()->getId(),
                    'nom' => $rendezVous->getMedecin()->getNom(),
                    'prenom' => $rendezVous->getMedecin()->getPrenom()
                ];
            }
        }

        return $data;
    }
}
