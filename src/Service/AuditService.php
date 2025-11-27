<?php

namespace App\Service;

use App\Entity\AuditLog;
use App\Entity\User;
use App\Repository\AuditLogRepository;
use Doctrine\DBAL\Exception\ConnectionException;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Service de gestion de l'audit et de la traçabilité
 *
 * Ce service centralise la gestion des logs d'audit pour toutes les actions
 * effectuées dans l'application. Il fournit des méthodes pour enregistrer
 * les actions, les requêtes et les événements système avec un niveau de détail
 * configurable.
 *
 * Fonctionnalités principales :
 * - Enregistrement automatique des actions CRUD
 * - Logs des événements système (login/logout)
 * - Capture des métadonnées de requête (IP, User-Agent)
 * - Gestion des snapshots avant/après
 * - Filtrage et exclusion d'entités sensibles
 * - Compression des données volumineuses
 * - Rotation automatique des logs anciens
 * - Export des logs pour analyse
 *
 * @author Borys web5
 * @version 1.0
 */
class AuditService
{
    /** @var int Taille maximale des snapshots en caractères */
    private const MAX_SNAPSHOT_SIZE = 10000;

    /** @var int Durée de rétention des logs en jours */
    private const RETENTION_DAYS = 2555; // 7 ans

    /**
     * Constructeur du service d'audit
     *
     * @param EntityManagerInterface $entityManager Gestionnaire d'entités Doctrine (pour les lectures)
     * @param LoggerInterface $logger Service de journalisation
     * @param RequestStack $requestStack Stack de requêtes pour obtenir les métadonnées
     * @param AuditMessageBuilder $messageBuilder Constructeur de messages d'audit
     * @param AuditBuffer $buffer Buffer pour stocker les logs d'audit en mémoire (écritures)
     */
    public function __construct(
        private EntityManagerInterface $entityManager,
        private LoggerInterface $logger,
        private RequestStack $requestStack,
        private AuditMessageBuilder $messageBuilder,
        private AuditBuffer $buffer,
        private AuditLogRepository $auditLogRepository
    ) {
    }

    /**
     * Enregistrer une action dans l'audit log
     *
     * Cette méthode principale enregistre une action avec toutes ses métadonnées
     * dans l'AuditLog. Elle gère automatiquement la compression des données
     * volumineuses et l'exclusion des informations sensibles.
     *
     * @param User|null $user Utilisateur qui a effectué l'action
     * @param string $action Type d'action (CREATE, UPDATE, DELETE, LOGIN, LOGOUT, etc.)
     * @param string $entityClass Classe de l'entité concernée
     * @param string|null $entityId ID de l'entité concernée
     * @param array|null $beforeData Données avant l'action
     * @param array|null $afterData Données après l'action
     * @param string|null $description Description de l'action
     * @param array $metadata Métadonnées supplémentaires
     *
     * @return AuditLog|null Log d'audit créé ou null en cas d'erreur
     */
    public function logAction(
        ?User $user,
        string $action,
        string $entityClass,
        ?string $entityId,
        ?array $beforeData = null,
        ?array $afterData = null,
        ?string $description = null,
        array $metadata = []
    ): ?AuditLog {
        try {
            // Créer le log d'audit
            $auditLog = new AuditLog();
            $auditLog->setUser($user);
            $auditLog->setAction($action);
            $auditLog->setEntityType($entityClass);
            // Certaines actions (API_REQUEST, SystemEvent) n'ont pas d'entité cible
            $auditLog->setEntityId($entityId ?? '');

            // Créer le payload avec toutes les données
            $payload = [];
            if ($beforeData) {
                $payload['before'] = $this->processSnapshotData($beforeData);
            }
            if ($afterData) {
                $payload['after'] = $this->processSnapshotData($afterData);
            }
            if ($description) {
                $payload['description'] = $description;
            }

            // Ajouter les métadonnées de requête
            $requestMetadata = $this->getRequestMetadata();
            $payload['metadata'] = array_merge($metadata, $requestMetadata);

            $auditLog->setPayload($payload);

            // Construire et stocker le message lisible
            $message = $this->messageBuilder->build($auditLog);
            $auditLog->setMessage($message);

            // Ajouter l'IP si disponible
            $request = $this->requestStack->getCurrentRequest();
            if ($request) {
                $auditLog->setIp($request->getClientIp());
            }

            // IMPORTANT: Utiliser le buffer pour éviter les connexions PostgreSQL fréquentes
            // Au lieu de persister immédiatement, on stocke le log dans le buffer
            // Le buffer sera vidé à la fin de la requête (KernelEvents::TERMINATE)
            // Cela réduit considérablement le nombre de connexions PostgreSQL
            // Structure conforme à la table audit_logs
            $this->buffer->push([
                'user_id' => $user?->getId() ? $user->getId() : null, // uuid (objet Uuid)
                'action' => $action, // <= 32 chars
                'entity_type' => $entityClass, // <= 64 chars
                'entity_id' => $entityId ?? '', // <= 36 chars (laisser vide si pas d'entité)
                'payload' => $payload, // array (sera encodé en JSON au flush)
                'ip' => $request ? $request->getClientIp() : null, // nullable
                'message' => $message, // nullable
                'created_at' => $auditLog->getCreatedAt(), // DateTimeImmutable (sera formaté au flush)
            ]);

            // Logger l'action pour monitoring (sans connexion DB)
            $this->logger->info('Action auditée (buffered)', [
                'action' => $action,
                'entity' => $entityClass,
                'entity_id' => $entityId,
                'user_id' => $user?->getId(),
            ]);

            return $auditLog;

        } catch (\Doctrine\DBAL\Exception\ConnectionException $e) {
            // Ignorer les erreurs de connexion DB pour ne pas bloquer l'application
            // Ces erreurs sont déjà loggées par Doctrine
            // Ne pas logger ici pour éviter la récursion et les connexions supplémentaires
            // Le buffer sera vidé plus tard si la connexion est rétablie
            return null;
        } catch (\Exception $e) {
            // Ne logger que si ce n'est pas une erreur de connexion
            if (strpos($e->getMessage(), 'trop de clients') === false && 
                strpos($e->getMessage(), 'too many clients') === false) {
                $this->logger->error('Erreur lors de l\'enregistrement de l\'audit dans le buffer', [
                    'action' => $action,
                    'entity' => $entityClass,
                    'entity_id' => $entityId,
                    'user_id' => $user?->getId(),
                    'error' => $e->getMessage()
                ]);
            }

            return null;
        }
    }

    /**
     * Enregistrer un événement système (login, logout, etc.)
     *
     * @param User|null $user Utilisateur concerné
     * @param string $eventType Type d'événement
     * @param string|null $description Description de l'événement
     * @param array $metadata Métadonnées supplémentaires
     *
     * @return AuditLog|null Log d'audit créé
     */
    public function logSystemEvent(
        ?User $user,
        string $eventType,
        ?string $description = null,
        array $metadata = []
    ): ?AuditLog {
        return $this->logAction(
            $user,
            $eventType,
            'SystemEvent',
            null,
            null,
            null,
            $description,
            $metadata
        );
    }

    /**
     * Enregistrer une requête API
     *
     * @param User|null $user Utilisateur qui a fait la requête
     * @param string $method Méthode HTTP
     * @param string $url URL de la requête
     * @param int $statusCode Code de statut de la réponse
     * @param array|null $requestData Données de la requête
     * @param array|null $responseData Données de la réponse
     * @param int $maxBodySize Taille maximale des données à capturer
     *
     * @return AuditLog|null Log d'audit créé
     */
    public function logApiRequest(
        ?User $user,
        string $method,
        string $url,
        int $statusCode,
        ?array $requestData = null,
        ?array $responseData = null,
        int $maxBodySize = 5000
    ): ?AuditLog {
        // Tronquer prudemment les bodies si trop volumineux
        if ($requestData !== null) {
            $requestData = $this->truncateArrayToBytes($requestData, $maxBodySize);
        }
        if ($responseData !== null) {
            $responseData = $this->truncateArrayToBytes($responseData, $maxBodySize);
        }

        $metadata = [
            'http_method' => $method,
            'url' => $url,
            'status_code' => $statusCode,
            'request_size' => $requestData ? strlen(json_encode($requestData)) : 0,
            'response_size' => $responseData ? strlen(json_encode($responseData)) : 0,
        ];

        return $this->logAction(
            $user,
            'API_REQUEST',
            'HttpRequest',
            null,
            $requestData,
            $responseData,
            "Requête API {$method} {$url} - Status: {$statusCode}",
            $metadata
        );
    }

    /**
     * Tronque un tableau (après encodage JSON) pour respecter une taille max en octets.
     */
    private function truncateArrayToBytes(array $data, int $maxBytes): array
    {
        $json = json_encode($data, JSON_UNESCAPED_UNICODE);
        if ($json === false) {
            return $data;
        }
        $len = strlen($json);
        if ($len <= $maxBytes) {
            return $data;
        }
        return [
            'truncated' => true,
            'original_size' => $len,
            'max_size' => $maxBytes,
            'data' => substr($json, 0, max(0, $maxBytes - 100)) . '...'
        ];
    }

    /**
     * Obtenir les logs d'audit avec filtres
     *
     * @param array $filters Filtres à appliquer
     * @param int $limit Limite des résultats
     * @param int $offset Offset pour pagination
     *
     * @return array Résultats paginés
     */
    public function getAuditLogs(array $filters = [], int $limit = 50, int $offset = 0): array
    {
        // Utiliser le repository pour récupérer les logs avec filtres
        $results = $this->auditLogRepository->findByFilters($filters, $limit, $offset);
        
        // Compter le total avec les mêmes filtres
        $total = $this->auditLogRepository->countByFilters($filters);

        return [
            'results' => $results,
            'total' => $total,
            'limit' => $limit,
            'offset' => $offset
        ];
    }

    /**
     * Obtenir les statistiques d'audit
     *
     * @param array $filters Filtres à appliquer
     *
     * @return array Statistiques d'audit
     */
    public function getAuditStatistics(array $filters = []): array
    {
        // Utiliser les méthodes du repository pour les statistiques
        $actionStats = $this->auditLogRepository->getStatisticsByAction($filters);
        $entityStats = $this->auditLogRepository->getStatisticsByEntity($filters);
        $userStats = $this->auditLogRepository->getStatisticsByUser($filters);

        return [
            'total_actions' => array_sum(array_column($actionStats, 'count')),
            'by_action' => $actionStats,
            'by_entity' => $entityStats,
            'by_user' => $userStats,
            'period' => [
                'from' => $filters['date_from'] ?? null,
                'to' => $filters['date_to'] ?? null
            ]
        ];
    }

    /**
     * Compter les logs à supprimer selon la rétention
     *
     * @param int $days Nombre de jours de rétention (défaut: 2555 = 7 ans)
     *
     * @return array Résultat avec 'count' (nombre de logs à supprimer) et 'cutoff_date'
     */
    public function countLogsToCleanup(int $days = self::RETENTION_DAYS): array
    {
        $cutoffDate = new \DateTime();
        $cutoffDate->modify("-{$days} days");

        // Compter les logs à supprimer
        $logsToDelete = $this->auditLogRepository->countByFilters([
            'date_to' => $cutoffDate->format('Y-m-d H:i:s')
        ]);

        return [
            'count' => $logsToDelete,
            'cutoff_date' => $cutoffDate->format('Y-m-d H:i:s')
        ];
    }

    /**
     * Nettoyer les anciens logs d'audit
     *
     * @param int $days Nombre de jours de rétention (défaut: 2555 = 7 ans)
     *
     * @return int Nombre de logs supprimés
     */
    public function cleanupOldLogs(int $days = self::RETENTION_DAYS): int
    {
        $cutoffDate = new \DateTime();
        $cutoffDate->modify("-{$days} days");

        // Effectuer la suppression
        $deletedCount = $this->auditLogRepository->deleteOldLogs($cutoffDate);

        $this->logger->info('Nettoyage des anciens logs d\'audit', [
            'deleted_count' => $deletedCount,
            'cutoff_date' => $cutoffDate->format('Y-m-d H:i:s')
        ]);

        return $deletedCount;
    }

    /**
     * Obtenir les statistiques complètes des logs d'audit
     *
     * @param int $days Nombre de jours à analyser (défaut: 30)
     *
     * @return array Statistiques complètes avec total, par utilisateur, par action, par entité, par période
     */
    public function getAuditStatisticsDetailed(int $days = 30): array
    {
        $startDate = new \DateTime();
        $startDate->modify("-{$days} days");

        $filters = [
            'date_from' => $startDate->format('Y-m-d H:i:s')
        ];

        // Statistiques générales
        $totalLogs = $this->auditLogRepository->countByFilters($filters);

        // Statistiques par utilisateur
        $userStats = $this->auditLogRepository->getStatisticsByUser($filters);

        // Statistiques par action
        $actionStats = $this->auditLogRepository->getStatisticsByAction($filters);

        // Statistiques par entité
        $entityStats = $this->auditLogRepository->getStatisticsByEntity($filters);

        // Statistiques par période (jour)
        $periodStats = $this->auditLogRepository->getStatisticsByPeriod($filters, 'day');

        return [
            'period' => [
                'days' => $days,
                'start_date' => $startDate->format('Y-m-d'),
                'end_date' => (new \DateTime())->format('Y-m-d')
            ],
            'total_logs' => $totalLogs,
            'by_user' => $userStats,
            'by_action' => $actionStats,
            'by_entity' => $entityStats,
            'by_period' => $periodStats,
            'summary' => [
                'total_logs' => $totalLogs,
                'active_users' => count($userStats),
                'action_types' => count($actionStats),
                'entity_types' => count($entityStats)
            ]
        ];
    }

    /**
     * Traiter les données de snapshot pour le stockage
     *
     * @param array|null $data Données à traiter
     *
     * @return array|null Données filtrées
     */
    private function processSnapshotData(?array $data): ?array
    {
        if ($data === null || empty($data)) {
            return null;
        }

        // Filtrer les données sensibles
        $filteredData = $this->filterSensitiveData($data);

        // Vérifier la taille et tronquer si nécessaire
        $jsonData = json_encode($filteredData, JSON_UNESCAPED_UNICODE);
        if (strlen($jsonData) > self::MAX_SNAPSHOT_SIZE) {
            return [
                'truncated' => true,
                'original_size' => strlen($jsonData),
                'max_size' => self::MAX_SNAPSHOT_SIZE,
                'data' => substr($jsonData, 0, self::MAX_SNAPSHOT_SIZE - 100) . '...'
            ];
        }

        return $filteredData;
    }

    /**
     * Filtrer les données sensibles d'un snapshot
     *
     * @param array $data Données à filtrer
     *
     * @return array Données filtrées
     */
    private function filterSensitiveData(array $data): array
    {
        $sensitiveFields = ['password', 'token', 'secret', 'api_key', 'private_key'];

        foreach ($data as $key => $value) {
            if (in_array(strtolower($key), $sensitiveFields)) {
                $data[$key] = '[FILTERED]';
            } elseif (is_array($value)) {
                $data[$key] = $this->filterSensitiveData($value);
            }
        }

        return $data;
    }

    /**
     * Obtenir les métadonnées de la requête HTTP
     *
     * @return array Métadonnées de requête
     */
    private function getRequestMetadata(): array
    {
        $request = $this->requestStack->getCurrentRequest();

        if (!$request) {
            return [];
        }

        return [
            'ip_address' => $request->getClientIp(),
            'user_agent' => $request->headers->get('User-Agent'),
            'request_uri' => $request->getRequestUri(),
            'http_method' => $request->getMethod(),
            'referer' => $request->headers->get('Referer'),
            'session_id' => $request->getSession()?->getId(),
        ];
    }

    /**
     * Générer une description par défaut pour une action
     *
     * @param string $action Type d'action
     * @param string $entityClass Classe de l'entité
     *
     * @return string Description générée
     */
    private function generateDefaultDescription(string $action, string $entityClass): string
    {
        $entityName = basename(str_replace('\\', '/', $entityClass));

        return match ($action) {
            'CREATE' => "Création d'un {$entityName}",
            'UPDATE' => "Modification d'un {$entityName}",
            'DELETE' => "Suppression d'un {$entityName}",
            'LOGIN' => 'Connexion utilisateur',
            'LOGOUT' => 'Déconnexion utilisateur',
            'API_REQUEST' => 'Requête API',
            default => "Action {$action} sur {$entityName}"
        };
    }

    /**
     * Obtenir l'historique d'audit pour une entité spécifique
     *
     * @param string $entityType Type d'entité
     * @param string $entityId ID de l'entité
     * @param int $limit Limite des résultats
     *
     * @return array Historique d'audit
     */
    public function getAuditTrailForEntity(string $entityType, string $entityId, int $limit = 50): array
    {
        return $this->auditLogRepository->getAuditTrailForEntity($entityType, $entityId, $limit);
    }

    /**
     * Obtenir les actions récentes d'un utilisateur
     *
     * @param string $userId ID de l'utilisateur
     * @param int $limit Limite des résultats
     *
     * @return array Actions récentes
     */
    public function getRecentActionsByUser(string $userId, int $limit = 20): array
    {
        return $this->auditLogRepository->getRecentActionsByUser($userId, $limit);
    }

}
