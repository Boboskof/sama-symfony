<?php

namespace App\Controller;

use App\Entity\AuditLog;
use App\Repository\AuditLogRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\Serializer\SerializerInterface;

/**
 * Contrôleur pour la gestion des logs d'audit.
 *
 * Ce contrôleur expose les endpoints API pour consulter et filtrer
 * les logs d'audit, permettant notamment aux formateurs de suivre
 * l'activité des stagiaires.
 *
 * @author Borys web5
 * @version 1.0
 */
#[Route('/api/audit', name: 'api_audit_')]
class AuditController extends AbstractController
{
    public function __construct(
        private AuditLogRepository $auditLogRepository,
        private SerializerInterface $serializer
    ) {}

    /**
     * Lister tous les logs d'audit avec filtres et pagination.
     *
     * @param Request $request Requête HTTP
     *
     * @return JsonResponse Liste des logs d'audit
     */
    #[Route('', name: 'list', methods: ['GET', 'OPTIONS'])]
    public function list(Request $request): JsonResponse
    {
        // Handle CORS preflight
        if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
            return $this->json([]);
        }
        
        // Récupérer les paramètres de pagination
        $page = (int) $request->query->get('page', 1);
        $limit = (int) $request->query->get('limit', 50);
        $offset = ($page - 1) * $limit;

        // Récupérer les filtres
        $filters = $this->extractFilters($request);

        // Récupérer les logs avec filtres
        /** @var AuditLog[] $logs */
        $logs = $this->auditLogRepository->findByFilters($filters, $limit, $offset);

        // Compter le total
        $total = $this->auditLogRepository->countByFilters($filters);

        // Sérialiser les résultats
        $serializedLogs = $this->serializer->serialize($logs, 'json', [
            'groups' => ['audit_log']
        ]);

        return new JsonResponse([
            'data' => json_decode($serializedLogs, true),
            'pagination' => [
                'page' => $page,
                'limit' => $limit,
                'total' => $total,
                'pages' => ceil($total / $limit)
            ],
            'filters' => $filters
        ]);
    }

    /**
     * Obtenir les statistiques d'audit par utilisateur.
     *
     * @param Request $request Requête HTTP
     *
     * @return JsonResponse Statistiques par utilisateur
     */
    #[Route('/statistics/users', name: 'statistics_users', methods: ['GET'])]
    public function getStatisticsByUser(Request $request): JsonResponse
    {
        $filters = $this->extractFilters($request);
        $statistics = $this->auditLogRepository->getStatisticsByUser($filters);

        return new JsonResponse([
            'data' => $statistics,
            'filters' => $filters
        ]);
    }

    /**
     * Obtenir les statistiques d'audit par action.
     *
     * @param Request $request Requête HTTP
     *
     * @return JsonResponse Statistiques par action
     */
    #[Route('/statistics/actions', name: 'statistics_actions', methods: ['GET'])]
    public function getStatisticsByAction(Request $request): JsonResponse
    {
        $filters = $this->extractFilters($request);
        $statistics = $this->auditLogRepository->getStatisticsByAction($filters);

        return new JsonResponse([
            'data' => $statistics,
            'filters' => $filters
        ]);
    }

    /**
     * Obtenir les statistiques d'audit par entité.
     *
     * @param Request $request Requête HTTP
     *
     * @return JsonResponse Statistiques par entité
     */
    #[Route('/statistics/entities', name: 'statistics_entities', methods: ['GET'])]
    public function getStatisticsByEntity(Request $request): JsonResponse
    {
        $filters = $this->extractFilters($request);
        $statistics = $this->auditLogRepository->getStatisticsByEntity($filters);

        return new JsonResponse([
            'data' => $statistics,
            'filters' => $filters
        ]);
    }

    /**
     * Obtenir les statistiques d'audit par période.
     *
     * @param Request $request Requête HTTP
     *
     * @return JsonResponse Statistiques par période
     */
    #[Route('/statistics/period', name: 'statistics_period', methods: ['GET'])]
    public function getStatisticsByPeriod(Request $request): JsonResponse
    {
        $filters = $this->extractFilters($request);
        $period = $request->query->get('period', 'day');
        
        $statistics = $this->auditLogRepository->getStatisticsByPeriod($filters, $period);

        return new JsonResponse([
            'data' => $statistics,
            'period' => $period,
            'filters' => $filters
        ]);
    }

    /**
     * Obtenir les actions récentes d'un utilisateur spécifique.
     *
     * @param string $userId ID de l'utilisateur
     * @param Request $request Requête HTTP
     *
     * @return JsonResponse Actions récentes de l'utilisateur
     */
    #[Route('/user/{userId}/recent', name: 'user_recent', methods: ['GET'])]
    public function getRecentActionsByUser(string $userId, Request $request): JsonResponse
    {
        $limit = (int) $request->query->get('limit', 20);
        
        $actions = $this->auditLogRepository->getRecentActionsByUser($userId, $limit);

        $serializedActions = $this->serializer->serialize($actions, 'json', [
            'groups' => ['audit_log']
        ]);

        return new JsonResponse([
            'data' => json_decode($serializedActions, true),
            'user_id' => $userId,
            'limit' => $limit
        ]);
    }

    /**
     * Obtenir l'historique d'audit pour une entité spécifique.
     *
     * @param string $entityType Type de l'entité
     * @param string $entityId ID de l'entité
     * @param Request $request Requête HTTP
     *
     * @return JsonResponse Historique d'audit de l'entité
     */
    #[Route('/entity/{entityType}/{entityId}', name: 'entity_audit_trail', methods: ['GET'])]
    public function getAuditTrailForEntity(string $entityType, string $entityId, Request $request): JsonResponse
    {
        $limit = (int) $request->query->get('limit', 50);
        
        $auditTrail = $this->auditLogRepository->getAuditTrailForEntity($entityType, $entityId, $limit);

        $serializedTrail = $this->serializer->serialize($auditTrail, 'json', [
            'groups' => ['audit_log']
        ]);

        return new JsonResponse([
            'data' => json_decode($serializedTrail, true),
            'entity_type' => $entityType,
            'entity_id' => $entityId,
            'limit' => $limit
        ]);
    }

    /**
     * Obtenir un log d'audit spécifique.
     *
     * @param string $id ID du log d'audit
     *
     * @return JsonResponse Log d'audit
     */
    #[Route('/{id}', name: 'show', methods: ['GET'])]
    public function show(string $id): JsonResponse
    {
        $log = $this->auditLogRepository->find($id);

        if (!$log) {
            return new JsonResponse(['error' => 'Log d\'audit non trouvé'], 404);
        }

        $serializedLog = $this->serializer->serialize($log, 'json', [
            'groups' => ['audit_log']
        ]);

        return new JsonResponse([
            'data' => json_decode($serializedLog, true)
        ]);
    }

    /**
     * Obtenir les filtres disponibles pour l'audit.
     *
     * @return JsonResponse Filtres disponibles
     */
    #[Route('/filters', name: 'available_filters', methods: ['GET'])]
    public function getAvailableFilters(): JsonResponse
    {
        return new JsonResponse([
            'filters' => [
                'user_id' => [
                    'type' => 'string',
                    'description' => 'ID de l\'utilisateur'
                ],
                'user_email' => [
                    'type' => 'string',
                    'description' => 'Email de l\'utilisateur (recherche partielle)'
                ],
                'action' => [
                    'type' => 'string|array',
                    'description' => 'Type d\'action (CREATE, UPDATE, DELETE, LOGIN, LOGOUT, etc.)'
                ],
                'entity_class' => [
                    'type' => 'string|array',
                    'description' => 'Type de l\'entité concernée'
                ],
                'entity_id' => [
                    'type' => 'string',
                    'description' => 'ID de l\'entité concernée'
                ],
                'date_from' => [
                    'type' => 'string',
                    'description' => 'Date de début (format Y-m-d H:i:s)'
                ],
                'date_to' => [
                    'type' => 'string',
                    'description' => 'Date de fin (format Y-m-d H:i:s)'
                ],
                'search' => [
                    'type' => 'string',
                    'description' => 'Recherche textuelle'
                ],
                'action_type' => [
                    'type' => 'string',
                    'description' => 'Type d\'action (crud ou system)'
                ]
            ],
            'available_actions' => [
                'CREATE', 'UPDATE', 'DELETE', 'LOGIN', 'LOGOUT', 'API_REQUEST'
            ],
            'available_entities' => [
                'User',
                'Patient',
                'RendezVous',
                'Document',
                'Communication',
                'Notification'
            ]
        ]);
    }

    /**
     * Extraire les filtres de la requête.
     *
     * @param Request $request Requête HTTP
     *
     * @return array Filtres extraits
     */
    private function extractFilters(Request $request): array
    {
        $filters = [];

        // Filtres simples
        $simpleFilters = ['user_id', 'user_email', 'entity_id', 'search', 'action_type'];
        foreach ($simpleFilters as $filter) {
            $value = $request->query->get($filter);
            if ($value !== null && $value !== '') {
                $filters[$filter] = $value;
            }
        }

        // Filtres de date
        $dateFrom = $request->query->get('date_from');
        if ($dateFrom) {
            $filters['date_from'] = $dateFrom;
        }

        $dateTo = $request->query->get('date_to');
        if ($dateTo) {
            $filters['date_to'] = $dateTo;
        }

        // Filtres multiples (arrays)
        $arrayFilters = ['action', 'entity_class'];
        foreach ($arrayFilters as $filter) {
            $value = $request->query->get($filter);
            if ($value) {
                if (is_string($value)) {
                    $filters[$filter] = explode(',', $value);
                } else {
                    $filters[$filter] = $value;
                }
            }
        }

        return $filters;
    }
}
