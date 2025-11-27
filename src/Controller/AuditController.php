<?php

namespace App\Controller;

use App\Entity\AuditLog;
use App\Repository\AuditLogRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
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
#[IsGranted('ROLE_FORMATEUR')]
class AuditController extends AbstractController
{
    public function __construct(
        private AuditLogRepository $auditLogRepository,
        private SerializerInterface $serializer,
        private \App\Service\AuditMessageBuilder $messageBuilder
    ) {
    }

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

        // Exclure les requêtes HTTP_REQUEST (GET) par défaut si aucun filtre d'action n'est spécifié
        // Les requêtes GET sont généralement des lectures et ne nécessitent pas d'audit
        if (empty($filters['action']) && empty($filters['exclude_action'])) {
            $filters['exclude_action'] = ['HTTP_REQUEST'];
        }

        // Récupérer les logs avec filtres
        /** @var AuditLog[] $logs */
        $logs = $this->auditLogRepository->findByFilters($filters, $limit, $offset);

        // Compter le total
        $total = $this->auditLogRepository->countByFilters($filters);

        // Mapper vers un format lisible et ajouter un message humain
        $items = array_map(function (AuditLog $log) {
            $user = $log->getUser();
            $userName = $user ? trim(($user->getPrenom() ?? '') . ' ' . ($user->getNom() ?? '')) : null;
            
            return [
                'id' => $log->getId(),
                'user' => $user ? [
                    'id' => $user->getId(),
                    'email' => $user->getEmail(),
                    'prenom' => $user->getPrenom(),
                    'nom' => $user->getNom(),
                    'full_name' => $userName,
                ] : null,
                'action' => $log->getAction(),
                'entityType' => $log->getEntityType(),
                'entityId' => $log->getEntityId(),
                'ip' => $log->getIp(),
                'createdAt' => $log->getCreatedAt()->format('Y-m-d H:i:s'),
                'message' => $this->formatLogMessage($log),
            ];
        }, $logs);

        return new JsonResponse([
            'data' => $items,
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
     * Obtenir toutes les statistiques d'audit pour le dashboard formateur.
     *
     * Cet endpoint retourne un résumé des statistiques d'audit filtrées pour le formateur :
     * - Connexions (LOGIN)
     * - Déconnexions (LOGOUT)
     * - Actions des stagiaires uniquement (CREATE, UPDATE, DELETE)
     *
     * @param Request $request Requête HTTP
     *
     * @return JsonResponse Statistiques complètes d'audit
     */
    #[Route('/stats', name: 'stats', methods: ['GET'], priority: 10)]
    #[Route('/statistics', name: 'statistics', methods: ['GET'], priority: 9)]
    public function getStats(Request $request): JsonResponse
    {
        try {
            $filters = $this->extractFilters($request);
            
            // Calculer la période par défaut (30 derniers jours si non spécifiée)
            if (empty($filters['date_from'])) {
                $startDate = new \DateTime();
                $startDate->modify('-30 days');
                $filters['date_from'] = $startDate->format('Y-m-d H:i:s');
            }

            // Filtrer pour ne garder que LOGIN, LOGOUT et actions des stagiaires
            // Les actions des stagiaires sont celles où l'utilisateur a primaryRole = 'ROLE_STAGIAIRE'
            $filters['only_stagiaires'] = true; // Flag pour filtrer uniquement les stagiaires
            // Note: on ne définit pas 'action' car only_stagiaires gère déjà le filtrage par action

            // Récupérer toutes les statistiques avec filtres appliqués
            $totalLogs = $this->auditLogRepository->countByFilters($filters);
            $userStats = $this->auditLogRepository->getStatisticsByUser($filters);
            $actionStats = $this->auditLogRepository->getStatisticsByAction($filters);
            $entityStats = $this->auditLogRepository->getStatisticsByEntity($filters);
            $periodStats = $this->auditLogRepository->getStatisticsByPeriod($filters, 'day');

            return new JsonResponse([
                'total' => $totalLogs,
                'by_user' => $userStats,
                'by_action' => $actionStats,
                'by_entity' => $entityStats,
                'by_period' => $periodStats,
                'filters' => $filters
            ]);
        } catch (\Exception $e) {
            // Logger l'erreur complète pour le débogage
            error_log('Erreur dans getStats: ' . $e->getMessage());
            error_log('Stack trace: ' . $e->getTraceAsString());
            
            return new JsonResponse([
                'error' => 'Erreur lors de la récupération des statistiques',
                'message' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine()
            ], 500);
        }
    }

    /**
     * Obtenir la liste des logs d'audit pour le dashboard formateur.
     *
     * Cet endpoint retourne la liste des logs d'audit filtrés :
     * - Connexions (LOGIN)
     * - Déconnexions (LOGOUT)
     * - Actions des stagiaires uniquement (CREATE, UPDATE, DELETE)
     *
     * Les messages sont formatés de manière claire avec les noms des utilisateurs.
     *
     * @param Request $request Requête HTTP
     *
     * @return JsonResponse Liste des logs d'audit formatés
     */
    #[Route('/logs', name: 'logs', methods: ['GET'], priority: 10)]
    public function getLogs(Request $request): JsonResponse
    {
        try {
            // Récupérer les paramètres de pagination
            $page = (int) $request->query->get('page', 1);
            $limit = (int) $request->query->get('limit', 50);
            $offset = ($page - 1) * $limit;

            // Récupérer les filtres
            $filters = $this->extractFilters($request);
            
            // Calculer la période par défaut (30 derniers jours si non spécifiée)
            if (empty($filters['date_from'])) {
                $startDate = new \DateTime();
                $startDate->modify('-30 days');
                $filters['date_from'] = $startDate->format('Y-m-d H:i:s');
            }

            // Par défaut, filtrer uniquement les stagiaires (mais respecter les filtres d'action si fournis)
            // Si aucun filtre d'action n'est spécifié, on filtre par défaut les actions importantes
            if (empty($filters['action'])) {
                $filters['action'] = ['LOGIN', 'LOGOUT', 'CREATE', 'UPDATE', 'DELETE'];
            } else {
                // S'assurer que action est un tableau même si c'est une chaîne simple
                // extractFilters convertit déjà les chaînes séparées par virgules en tableaux,
                // mais on doit gérer le cas où c'est encore une chaîne simple
                if (is_string($filters['action'])) {
                    // Si c'est une chaîne avec des virgules, la convertir en tableau
                    if (strpos($filters['action'], ',') !== false) {
                        $filters['action'] = explode(',', $filters['action']);
                    } else {
                        $filters['action'] = [$filters['action']];
                    }
                }
                // Si c'est déjà un tableau, on le garde tel quel
            }
            
            // Exclure explicitement HTTP_REQUEST pour éviter les requêtes GET
            $filters['exclude_action'] = ['HTTP_REQUEST'];
            
            // Filtrer uniquement les stagiaires (toutes actions)
            $filters['only_stagiaires'] = true;

            // Récupérer les logs avec filtres
            /** @var AuditLog[] $logs */
            $logs = $this->auditLogRepository->findByFilters($filters, $limit, $offset);

            // Compter le total
            $total = $this->auditLogRepository->countByFilters($filters);

            // Mapper vers un format lisible avec messages clairs
            $items = array_map(function (AuditLog $log) {
                $user = $log->getUser();
                $userName = $user ? trim(($user->getPrenom() ?? '') . ' ' . ($user->getNom() ?? '')) : 'Système';
                $userEmail = $user ? $user->getEmail() : null;
                
                return [
                    'id' => $log->getId(),
                    'user' => $user ? [
                        'id' => $user->getId(),
                        'email' => $userEmail,
                        'prenom' => $user->getPrenom(),
                        'nom' => $user->getNom(),
                        'full_name' => $userName,
                    ] : null,
                    'action' => $log->getAction(),
                    'entityType' => $log->getEntityType(),
                    'entityId' => $log->getEntityId(),
                    'ip' => $log->getIp(),
                    'createdAt' => $log->getCreatedAt()->format('Y-m-d H:i:s'),
                    'message' => $this->formatLogMessageForFormateur($log),
                ];
            }, $logs);

            return new JsonResponse([
                'data' => $items,
                'pagination' => [
                    'page' => $page,
                    'limit' => $limit,
                    'total' => $total,
                    'pages' => ceil($total / $limit)
                ],
                'filters' => $filters
            ]);
        } catch (\Exception $e) {
            return new JsonResponse([
                'error' => 'Erreur lors de la récupération des logs',
                'message' => $e->getMessage()
            ], 500);
        }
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
    #[Route('/{id}', name: 'show', methods: ['GET'], priority: -10)]
    public function show(string $id): JsonResponse
    {
        $log = $this->auditLogRepository->find($id);

        if (!$log) {
            return new JsonResponse(['error' => 'Log d\'audit non trouvé'], 404);
        }

        $serializedLog = $this->serializer->serialize($log, 'json', [
            'groups' => ['audit_log:read']
        ]);
        $data = json_decode($serializedLog, true);
        $data['message'] = $this->formatLogMessage($log);
        
        // S'assurer que full_name est inclus dans l'objet user pour cohérence
        if (isset($data['user']) && $data['user']) {
            $user = $log->getUser();
            if ($user) {
                $userName = trim(($user->getPrenom() ?? '') . ' ' . ($user->getNom() ?? ''));
                $data['user']['full_name'] = $userName;
            }
        }

        return new JsonResponse([
            'data' => $data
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

    /**
     * Construire un message humain lisible pour un log d'audit.
     * 
     * Utilise AuditMessageBuilder pour régénérer le message avec le format actuel,
     * ce qui garantit que les anciens logs sont mis à jour avec le nouveau format.
     */
    private function formatLogMessage(AuditLog $log): string
    {
        // Toujours utiliser AuditMessageBuilder pour régénérer le message
        // Cela garantit que les anciens logs sont mis à jour avec le nouveau format
        try {
            return $this->messageBuilder->build($log);
        } catch (\Exception $e) {
            // Fallback en cas d'erreur
            error_log('Erreur lors de la régénération du message d\'audit: ' . $e->getMessage());
            
            $userLabel = $log->getUser()
                ? trim(($log->getUser()->getPrenom() . ' ' . $log->getUser()->getNom())) . ' <' . $log->getUser()->getEmail() . '>'
                : 'Système';

            $action = strtoupper($log->getAction());
            $entityShort = $this->shortEntity($log->getEntityType());
            $entityId = $log->getEntityId();
            $payload = method_exists($log, 'getPayload') ? ($log->getPayload() ?? []) : [];
            $meta = is_array($payload) ? ($payload['metadata'] ?? []) : [];

            return match ($action) {
                'LOGIN' => "$userLabel s'est connecté",
                'LOGOUT' => "$userLabel s'est déconnecté",
                'CREATE' => "$userLabel a créé $entityShort ($entityId)",
                'UPDATE' => "$userLabel a modifié $entityShort ($entityId)",
                'DELETE' => "$userLabel a supprimé $entityShort ($entityId)",
                'API_REQUEST' => sprintf(
                    '%s a appelé %s %s → %s',
                    $userLabel,
                    $meta['http_method'] ?? '—',
                    $meta['url'] ?? '—',
                    (string)($meta['status_code'] ?? '—')
                ),
                default => sprintf('%s a effectué %s sur %s (%s)', $userLabel, $action, $entityShort, $entityId)
            };
        }
    }

    private function shortEntity(?string $class): string
    {
        if (!$class) {
            return 'Entité';
        }
        $pos = strrpos($class, '\\');
        return $pos === false ? $class : substr($class, $pos + 1);
    }

    /**
     * Construire un message clair et lisible pour le formateur.
     *
     * Format optimisé pour le dashboard formateur avec noms complets et messages explicites.
     * Utilise le message formaté par AuditMessageBuilder qui inclut le nom du patient.
     * Régénère les messages au format générique pour les mettre à jour avec le nouveau format.
     */
    private function formatLogMessageForFormateur(AuditLog $log): string
    {
        $storedMessage = $log->getMessage();
        
        // Si le message existe et n'est pas au format générique, l'utiliser
        if ($storedMessage) {
            // Détecter si c'est un message générique (format: "X a effectué Y sur Z (#ID)")
            $isGenericFormat = preg_match('/a effectué (create|update|delete) sur/i', $storedMessage);
            
            // Si c'est un format générique pour une entité qui devrait avoir le nom du patient, régénérer
            if ($isGenericFormat && in_array($log->getEntityType(), [
                'App\\Entity\\Document',
                'App\\Entity\\RendezVous',
                'App\\Entity\\Communication',
                'App\\Entity\\Couverture',
                'App\\Entity\\Hospitalisation',
                'App\\Entity\\Patient'
            ])) {
                // Régénérer le message avec le nouveau format
                return $this->formatLogMessage($log);
            }
            
            // Sinon, utiliser le message stocké
            return $storedMessage;
        }

        // Fallback : régénérer le message
        return $this->formatLogMessage($log);
    }

    /**
     * Obtenir un libellé lisible pour un type d'entité.
     */
    private function getEntityLabel(string $entityType): string
    {
        return match ($entityType) {
            'Patient' => 'patient',
            'RendezVous' => 'rendez-vous',
            'Document' => 'document',
            'Communication' => 'communication',
            'Medecin' => 'médecin',
            'User' => 'utilisateur',
            default => strtolower($entityType)
        };
    }
}
