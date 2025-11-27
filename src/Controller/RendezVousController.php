<?php

namespace App\Controller;

use App\Entity\Patient;
use App\Entity\RendezVous;
use App\Repository\PatientRepository;
use App\Service\PlanningService;
use Doctrine\DBAL\Exception;
use Doctrine\ORM\EntityManagerInterface;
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
/**
 * API Rendez-vous — endpoints authentifiés pour planification et gestion
 *
 * Sécurité:
 * - Accès réservé aux utilisateurs authentifiés (`ROLE_USER`).
 *
 * Contenu:
 * - Recherche/pagination, création, édition, suppression, annulation
 * - Disponibilités, suggestions, statistiques, rappels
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
        private PatientRepository $patientRepository,
        private EntityManagerInterface $entityManager
    ) {
    }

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
        try {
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

            // Normaliser le statut éventuel (ex: "planifié", "confirmé") vers l'enum
            $statutEnum = null;
            if ($statut) {
                $statutEnum = $this->normalizeStatut($statut);
            }

            [$rendezVous, $total] = $this->planningService->searchRendezVous(
                $dateDebut,
                $dateFin,
                $patient,
                $praticien,
                $statutEnum,
                $page,
                $perPage
            );

            $paginationIndices = $this->calculatePaginationIndices($page, $perPage, $total);

            return $this->json([
                'data' => array_map([$this, 'serializeRendezVous'], $rendezVous),
                'pagination' => array_merge([
                    'current_page' => $page,
                    'per_page' => $perPage,
                    'total' => $total,
                    'total_pages' => ceil($total / $perPage),
                ], $paginationIndices),
                'filters' => [
                    'date_debut' => $dateDebut?->format('Y-m-d'),
                    'date_fin' => $dateFin?->format('Y-m-d'),
                    'patient_id' => $patientId,
                    'praticien' => $praticien,
                    'statut' => $statutEnum?->value,
                    'applied' => [
                        'date_debut' => $dateDebut ? $dateDebut->format('Y-m-d') : null,
                        'date_fin' => $dateFin ? $dateFin->format('Y-m-d') : null,
                        'has_date_filter' => $dateDebut !== null || $dateFin !== null,
                    ],
                ]
            ]);
        } catch (\Exception $e) {
            return $this->json([
                'error' => 'Erreur lors de la récupération des rendez-vous',
                'message' => $e->getMessage()
            ], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    /**
     * Normaliser un statut (avec ou sans accents, casse libre) vers l'enum StatutRendezVous
     */
    private function normalizeStatut(string $raw): ?\App\Enum\StatutRendezVous
    {
        $map = [
            'PLANIFIE' => \App\Enum\StatutRendezVous::PLANIFIE,
            'PLANIFIÉ' => \App\Enum\StatutRendezVous::PLANIFIE,
            'CONFIRME' => \App\Enum\StatutRendezVous::CONFIRME,
            'CONFIRMÉ' => \App\Enum\StatutRendezVous::CONFIRME,
            'ANNULE' => \App\Enum\StatutRendezVous::ANNULE,
            'ANNULÉ' => \App\Enum\StatutRendezVous::ANNULE,
            'ABSENT' => \App\Enum\StatutRendezVous::ABSENT,
            'TERMINE' => \App\Enum\StatutRendezVous::TERMINE,
            'TERMINÉ' => \App\Enum\StatutRendezVous::TERMINE,
        ];

        // Upper + remplacer accents communs
        $upper = mb_strtoupper($raw, 'UTF-8');
        return $map[$upper] ?? (\App\Enum\StatutRendezVous::tryFrom($upper) ?: null);
    }

    /**
     * Agenda d'un médecin par période (from/to inclusif-exclusif)
     */
    #[Route('/agenda', name: 'app_rendez_vous_agenda', methods: ['GET'])]
    public function agenda(Request $request): JsonResponse
    {
        $medecinId = $request->query->get('medecin_id');
        $from = $request->query->get('from');
        $to = $request->query->get('to');
        $statutParam = $request->query->all('statut'); // peut être array

        if (!$medecinId || !$from || !$to) {
            return $this->json([
                'error' => 'Paramètres requis: medecin_id, from, to'
            ], Response::HTTP_BAD_REQUEST);
        }

        try {
            $fromDt = new \DateTime($from);
            $toDt = new \DateTime($to);
        } catch (\Exception $e) {
            return $this->json(['error' => 'Format de date invalide (attendu YYYY-MM-DD)'], Response::HTTP_BAD_REQUEST);
        }

        if ($fromDt >= $toDt) {
            return $this->json(['error' => 'from doit être strictement avant to'], Response::HTTP_BAD_REQUEST);
        }

        $medecin = $this->entityManager->getRepository(\App\Entity\Medecin::class)->find($medecinId);
        if (!$medecin) {
            return $this->json(['error' => 'Médecin non trouvé'], Response::HTTP_NOT_FOUND);
        }

        $repo = $this->entityManager->getRepository(\App\Entity\RendezVous::class);
        $statuts = null;
        if (!empty($statutParam)) {
            $statuts = array_map(fn ($s) => \App\Enum\StatutRendezVous::from($s), is_array($statutParam) ? $statutParam : [$statutParam]);
        }

        $rdvs = $repo->findByMedecinAndPeriod($medecin, $fromDt, $toDt, $statuts);

        $items = array_map(function ($r) {
            return [
                'id' => $r->getId(),
                'start_at' => $r->getStartAt()?->format('c'),
                'end_at' => $r->getEndAt()?->format('c'),
                'statut' => $r->getStatut()->value,
                'motif' => $r->getMotif(),
                'lieu' => $r->getLieu(),
                'notes' => $r->getNotes(),
                'medecin' => $r->getMedecin() ? [
                    'id' => $r->getMedecin()->getId(),
                    'nom' => $r->getMedecin()->getNom(),
                    'prenom' => $r->getMedecin()->getPrenom(),
                ] : null,
                'patient' => $r->getPatient() ? [
                    'id' => $r->getPatient()->getId(),
                    'nom' => $r->getPatient()->getNom(),
                    'prenom' => $r->getPatient()->getPrenom(),
                    'genre' => $r->getPatient()->getGenre()->value,
                ] : null,
            ];
        }, $rdvs);

        return $this->json([
            'data' => $items,
            'meta' => [
                'medecin_id' => $medecinId,
                'from' => $fromDt->format('Y-m-d'),
                'to' => $toDt->format('Y-m-d')
            ]
        ]);
    }

    /**
     * Obtenir les rendez-vous futurs (après aujourd'hui)
     *
     * Cette méthode retourne tous les rendez-vous programmés pour après aujourd'hui,
     * triés par date croissante.
     *
     * @param Request $request Requête HTTP
     *
     * @return JsonResponse Liste des rendez-vous futurs avec pagination
     */
    #[Route('/futurs', name: 'app_rendez_vous_futurs', methods: ['GET'])]
    public function futurs(Request $request): JsonResponse
    {
        $page = (int) $request->query->get('page', 1);
        $perPage = min(100, (int) $request->query->get('per_page', 25));

        [$rendezVous, $total] = $this->planningService->getRendezVousFuturs($page, $perPage);

        $paginationIndices = $this->calculatePaginationIndices($page, $perPage, $total);

        return $this->json([
            'data' => array_map([$this, 'serializeRendezVous'], $rendezVous),
            'pagination' => array_merge([
                'current_page' => $page,
                'per_page' => $perPage,
                'total' => $total,
                'total_pages' => ceil($total / $perPage),
            ], $paginationIndices),
            'message' => 'Rendez-vous futurs récupérés avec succès'
        ]);
    }

    /**
     * Obtenir tous les rendez-vous (passés + futurs)
     *
     * Cette méthode retourne tous les rendez-vous sans filtre de date,
     * incluant les rendez-vous passés et futurs.
     *
     * @param Request $request Requête HTTP
     *
     * @return JsonResponse Liste de tous les rendez-vous avec pagination
     */
    #[Route('/tous', name: 'app_rendez_vous_tous', methods: ['GET'])]
    public function tous(Request $request): JsonResponse
    {
        // Récupérer les paramètres de filtrage optionnels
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
        $statutEnum = $statut ? $this->normalizeStatut($statut) : null;

        // Utiliser searchRendezVous avec futursSeulement = true pour filtrer les rendez-vous futurs
        // Mais permettre les filtres de date personnalisés
            [$rendezVous, $total] = $this->planningService->searchRendezVous(
                $dateDebut,
                $dateFin,
                $patient,
                $praticien,
                $statutEnum,
                $page,
                $perPage,
                true // Filtrer les rendez-vous futurs (sauf si date_debut/date_fin sont fournis)
            );

            $paginationIndices = $this->calculatePaginationIndices($page, $perPage, $total);

            return $this->json([
                'data' => array_map([$this, 'serializeRendezVous'], $rendezVous),
                'pagination' => array_merge([
                    'current_page' => $page,
                    'per_page' => $perPage,
                    'total' => $total,
                    'total_pages' => ceil($total / $perPage),
                ], $paginationIndices),
            'filters' => [
                'date_debut' => $dateDebut?->format('Y-m-d'),
                'date_fin' => $dateFin?->format('Y-m-d'),
                'patient_id' => $patientId,
                'praticien' => $praticien,
                'statut' => $statutEnum?->value,
                'applied' => [
                    'date_debut' => $dateDebut ? $dateDebut->format('Y-m-d') : null,
                    'date_fin' => $dateFin ? $dateFin->format('Y-m-d') : null,
                    'has_date_filter' => $dateDebut !== null || $dateFin !== null,
                ],
            ],
            'message' => 'Tous les rendez-vous futurs récupérés avec succès'
        ]);
    }

    /**
     * Obtenir les rendez-vous passés (avant aujourd'hui)
     *
     * Cette méthode retourne tous les rendez-vous qui ont eu lieu avant aujourd'hui,
     * triés par date décroissante (les plus récents en premier).
     * Utile pour le formateur pour consulter l'historique des rendez-vous.
     *
     * @param Request $request Requête HTTP avec paramètres de filtrage optionnels
     *
     * @return JsonResponse Liste des rendez-vous passés avec pagination
     */
    #[Route('/passes', name: 'app_rendez_vous_passes', methods: ['GET'])]
    public function passes(Request $request): JsonResponse
    {
        try {
            $dateDebut = null;
            $dateFin = null;
            
            if ($request->query->get('date_debut')) {
                try {
                    $dateDebut = new \DateTime($request->query->get('date_debut'));
                } catch (\Exception $e) {
                    return $this->json([
                        'error' => 'Format de date invalide pour date_debut',
                        'message' => 'Format attendu: YYYY-MM-DD'
                    ], Response::HTTP_BAD_REQUEST);
                }
            }
            
            if ($request->query->get('date_fin')) {
                try {
                    $dateFin = new \DateTime($request->query->get('date_fin'));
                } catch (\Exception $e) {
                    return $this->json([
                        'error' => 'Format de date invalide pour date_fin',
                        'message' => 'Format attendu: YYYY-MM-DD'
                    ], Response::HTTP_BAD_REQUEST);
                }
            }
            
            $patientId = $request->query->get('patient_id');
            $praticien = $request->query->get('praticien');
            $statut = $request->query->get('statut');
            $page = (int) $request->query->get('page', 1);
            $perPage = min(100, (int) $request->query->get('per_page', 25));

            $patient = $patientId ? $this->patientRepository->find($patientId) : null;
            $statutEnum = $statut ? $this->normalizeStatut($statut) : null;

            // Récupérer les rendez-vous passés
            [$rendezVous, $total] = $this->planningService->getRendezVousPasses(
                $dateDebut,
                $dateFin,
                $patient,
                $praticien,
                $statutEnum,
                $page,
                $perPage
            );

            $paginationIndices = $this->calculatePaginationIndices($page, $perPage, $total);

            return $this->json([
                'data' => array_map([$this, 'serializeRendezVous'], $rendezVous),
                'pagination' => array_merge([
                    'current_page' => $page,
                    'per_page' => $perPage,
                    'total' => $total,
                    'total_pages' => ceil($total / $perPage),
                ], $paginationIndices),
                'filters' => [
                    'date_debut' => $dateDebut?->format('Y-m-d'),
                    'date_fin' => $dateFin?->format('Y-m-d'),
                    'patient_id' => $patientId,
                    'praticien' => $praticien,
                    'statut' => $statutEnum?->value,
                    'applied' => [
                        'date_debut' => $dateDebut ? $dateDebut->format('Y-m-d') : null,
                        'date_fin' => $dateFin ? $dateFin->format('Y-m-d') : null,
                        'has_date_filter' => $dateDebut !== null || $dateFin !== null,
                    ],
                ],
                'message' => 'Rendez-vous passés récupérés avec succès'
            ]);
        } catch (\Exception $e) {
            return $this->json([
                'error' => 'Erreur lors de la récupération des rendez-vous passés',
                'message' => $e->getMessage()
            ], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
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
    #[Route(['/', ''], name: 'app_rendez_vous_new', methods: ['POST'])]
    public function new(Request $request): JsonResponse
    {
        $data = json_decode($request->getContent(), true);

        if (!$data) {
            return $this->json([
                'error' => 'Invalid JSON',
                'message' => 'Le corps de la requête doit contenir un JSON valide'
            ], Response::HTTP_BAD_REQUEST);
        }

        try {
            $rendezVous = $this->planningService->createRendezVous($data);

            return $this->json([
                'data' => $this->serializeRendezVous($rendezVous, true),
                'message' => 'Rendez-vous créé avec succès'
            ], Response::HTTP_CREATED);

        } catch (\InvalidArgumentException $e) {
            return $this->json([
                'error' => $e->getMessage(),
                'details' => 'Vérifiez que tous les champs requis sont présents et valides'
            ], Response::HTTP_BAD_REQUEST);
        } catch (Exception $e) {
            // Erreur de base de données (contraintes, etc.)
            return $this->json([
                'error' => 'Erreur de base de données',
                'message' => 'Certains champs obligatoires sont manquants ou invalides',
                'details' => $e->getMessage()
            ], Response::HTTP_BAD_REQUEST);
        } catch (\Exception $e) {
            return $this->json([
                'error' => 'Erreur lors de la création du rendez-vous',
                'message' => $e->getMessage(),
                'details' => 'Une erreur inattendue s\'est produite. Veuillez réessayer.'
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
            // Si le statut demandé est ANNULE, on supprime physiquement le RDV
            if (isset($data['statut']) && strtoupper((string)$data['statut']) === 'ANNULE') {
                $this->entityManager->remove($rendezVous);
                $this->entityManager->flush();

                return $this->json([
                    'message' => 'Rendez-vous annulé et supprimé'
                ]);
            }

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
     * Cette méthode supprime définitivement un rendez-vous.
     * Les formateurs et admins peuvent supprimer n'importe quel rendez-vous.
     * Les stagiaires peuvent uniquement supprimer leurs propres rendez-vous.
     *
     * ATTENTION: Cette action supprime définitivement le rendez-vous !
     *
     * @param RendezVous $rendezVous Rendez-vous à supprimer (résolu automatiquement par l'ID)
     *
     * @return JsonResponse Confirmation de suppression
     */
    #[Route('/{id}', name: 'app_rendez_vous_delete', methods: ['DELETE'])]
    public function delete(RendezVous $rendezVous): JsonResponse
    {
        try {
            $user = $this->getUser();
            
            // Vérifier les permissions : formateur/admin peuvent tout supprimer, stagiaire uniquement les siens
            if (!$this->isGranted('ROLE_FORMATEUR')) {
                // Si c'est un stagiaire, vérifier qu'il a créé ce rendez-vous
                if ($rendezVous->getCreatedBy() !== $user) {
                    return $this->json([
                        'error' => 'Accès refusé',
                        'message' => 'Vous ne pouvez supprimer que vos propres rendez-vous'
                    ], Response::HTTP_FORBIDDEN);
                }
            }
            
            // Suppression physique, les communications liées sont supprimées via cascade
            $this->entityManager->remove($rendezVous);
            $this->entityManager->flush();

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
     * Supprimer plusieurs rendez-vous en une seule requête
     *
     * Cette méthode permet de supprimer plusieurs rendez-vous à la fois.
     * Réservé aux administrateurs et formateurs uniquement.
     * Les stagiaires n'ont pas accès à cette fonctionnalité.
     *
     * ATTENTION: Cette action supprime définitivement les rendez-vous !
     *
     * @param Request $request Requête HTTP contenant un tableau d'IDs dans le body JSON
     *
     * @return JsonResponse Confirmation de suppression avec le nombre de rendez-vous supprimés
     */
    #[Route('/bulk-delete', name: 'app_rendez_vous_bulk_delete', methods: ['POST'])]
    #[IsGranted('ROLE_FORMATEUR', message: 'Seuls les administrateurs et formateurs peuvent supprimer plusieurs rendez-vous à la fois')]
    public function bulkDelete(Request $request): JsonResponse
    {
        try {
            $data = json_decode($request->getContent(), true);

            if (!isset($data['ids']) || !is_array($data['ids'])) {
                return $this->json([
                    'error' => 'Format invalide',
                    'message' => 'Le corps de la requête doit contenir un tableau "ids" avec les IDs des rendez-vous à supprimer'
                ], Response::HTTP_BAD_REQUEST);
            }

            $ids = $data['ids'];
            if (empty($ids)) {
                return $this->json([
                    'error' => 'Aucun ID fourni',
                    'message' => 'Vous devez fournir au moins un ID de rendez-vous à supprimer'
                ], Response::HTTP_BAD_REQUEST);
            }

            $deletedCount = 0;
            $errors = [];

            foreach ($ids as $id) {
                try {
                    $rendezVous = $this->entityManager->getRepository(RendezVous::class)->find($id);
                    if ($rendezVous) {
                        $this->entityManager->remove($rendezVous);
                        $deletedCount++;
                    } else {
                        $errors[] = "Rendez-vous avec l'ID {$id} non trouvé";
                    }
                } catch (\Exception $e) {
                    $errors[] = "Erreur lors de la suppression du rendez-vous {$id}: " . $e->getMessage();
                }
            }

            $this->entityManager->flush();

            return $this->json([
                'message' => "{$deletedCount} rendez-vous supprimé(s) avec succès",
                'deleted_count' => $deletedCount,
                'requested_count' => count($ids),
                'errors' => $errors
            ]);

        } catch (\Exception $e) {
            return $this->json([
                'error' => 'Erreur lors de la suppression en masse des rendez-vous',
                'message' => $e->getMessage()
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
     * Marquer un rendez-vous comme absent
     *
     * Cette méthode marque un rendez-vous comme absent, indiquant
     * que le patient ne s'est pas présenté à son rendez-vous.
     *
     * @param RendezVous $rendezVous Rendez-vous à marquer comme absent (résolu automatiquement par l'ID)
     *
     * @return JsonResponse Rendez-vous marqué comme absent
     */
    #[Route('/{id}/absent', name: 'app_rendez_vous_absent', methods: ['POST'])]
    public function markAbsent(RendezVous $rendezVous): JsonResponse
    {
        try {
            $rendezVous->setStatut(\App\Enum\StatutRendezVous::ABSENT);
            $rendezVous->setUpdatedAt(new \DateTime());

            $this->entityManager->flush();

            return $this->json([
                'data' => $this->serializeRendezVous($rendezVous, true),
                'message' => 'Rendez-vous marqué comme absent'
            ]);

        } catch (\Exception $e) {
            return $this->json([
                'error' => 'Erreur lors du marquage comme absent: ' . $e->getMessage()
            ], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    /**
     * Confirmer un rendez-vous
     *
     * Cette méthode confirme un rendez-vous, indiquant
     * que le patient a confirmé sa présence.
     *
     * @param RendezVous $rendezVous Rendez-vous à confirmer (résolu automatiquement par l'ID)
     *
     * @return JsonResponse Rendez-vous confirmé
     */
    #[Route('/{id}/confirmer', name: 'app_rendez_vous_confirm', methods: ['POST'])]
    public function confirm(RendezVous $rendezVous): JsonResponse
    {
        try {
            $rendezVous->setStatut(\App\Enum\StatutRendezVous::CONFIRME);
            $rendezVous->setUpdatedAt(new \DateTime());

            $this->entityManager->flush();

            return $this->json([
                'data' => $this->serializeRendezVous($rendezVous, true),
                'message' => 'Rendez-vous confirmé'
            ]);

        } catch (\Exception $e) {
            return $this->json([
                'error' => 'Erreur lors de la confirmation: ' . $e->getMessage()
            ], Response::HTTP_INTERNAL_SERVER_ERROR);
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
                'prenom' => $patient->getPrenom(),
                'genre' => $patient->getGenre()->value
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
            $rendezVousExclu = null;
            if ($excludeId) {
                $rendezVousExclu = $this->entityManager
                ->getRepository(RendezVous::class)
                ->find($excludeId);
            }

            $isAvailable = $this->planningService->isTimeSlotAvailableForPatient(
                $patient,
                $startAt,
                $endAt,
                $rendezVousExclu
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
    /**
     * Calculer les indices d'affichage pour la pagination
     *
     * @param int $page Numéro de page actuelle
     * @param int $perPage Nombre d'éléments par page
     * @param int $total Nombre total d'éléments
     *
     * @return array ['showing_from' => int, 'showing_to' => int]
     */
    private function calculatePaginationIndices(int $page, int $perPage, int $total): array
    {
        $showingFrom = (($page - 1) * $perPage) + 1;
        $showingTo = min($page * $perPage, $total);
        
        return [
            'showing_from' => $showingFrom,
            'showing_to' => $showingTo,
        ];
    }

    private function serializeRendezVous(RendezVous $rendezVous, bool $detailed = false): array
    {
        $patient = $rendezVous->getPatient();
        
        $data = [
            'id' => $rendezVous->getId(),
            'start_at' => $rendezVous->getStartAt()?->format('c'), // Format ISO 8601
            'end_at' => $rendezVous->getEndAt()?->format('c'), // Format ISO 8601
            'statut' => $rendezVous->getStatut()->value,
            'motif' => $rendezVous->getMotif(),
            'lieu' => $rendezVous->getLieu(),
            'notes' => $rendezVous->getNotes(),
            'created_at' => $rendezVous->getCreatedAt()?->format('c'), // Format ISO 8601
            // Durée en minutes exposée pour le front (et fallback anglais)
            'duree' => $this->planningService->calculateDuration($rendezVous),
            'duration' => $this->planningService->calculateDuration($rendezVous),
            'created_by' => $rendezVous->getCreatedBy() ? [
                'id' => $rendezVous->getCreatedBy()->getId(),
                'email' => $rendezVous->getCreatedBy()->getEmail(),
                'nom' => $rendezVous->getCreatedBy()->getNom(),
                'prenom' => $rendezVous->getCreatedBy()->getPrenom()
            ] : null,
            'medecin' => $rendezVous->getMedecin() ? [
                'id' => (string) $rendezVous->getMedecin()->getId(),
                'nom' => $rendezVous->getMedecin()->getNom(),
                'prenom' => $rendezVous->getMedecin()->getPrenom(),
                'specialite' => $rendezVous->getMedecin()->getSpecialite(),
                'email_pro' => $rendezVous->getMedecin()->getEmailPro(),
                'phone_pro' => $rendezVous->getMedecin()->getPhonePro(),
            ] : null,
            'patient' => $patient ? [
                'id' => (string) $patient->getId(),
                'nom' => $patient->getNom(),
                'prenom' => $patient->getPrenom(),
                'telephone' => $patient->getTelephone(),
                'email' => $patient->getEmail(),
                'date_naissance' => $patient->getDateNaissance()?->format('Y-m-d'),
                'genre' => $patient->getGenre()?->value,
            ] : null
        ];

        if ($detailed) {
            $data['updated_at'] = $rendezVous->getUpdatedAt()?->format('c'); // Format ISO 8601
            $data['reminder_sent'] = $rendezVous->isReminderSent();
            $data['duration_minutes'] = $this->planningService->calculateDuration($rendezVous);
            // Ne pas écraser created_by, il est déjà sérialisé avec toutes les infos
        }

        return $data;
    }
}
