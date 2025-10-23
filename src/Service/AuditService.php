<?php

namespace App\Service;

use App\Entity\AuditLog;
use App\Entity\User;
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
     * @param EntityManagerInterface $entityManager Gestionnaire d'entités Doctrine
     * @param LoggerInterface $logger Service de journalisation
     * @param RequestStack $requestStack Stack de requêtes pour obtenir les métadonnées
     */
    public function __construct(
        private EntityManagerInterface $entityManager,
        private LoggerInterface $logger,
        private RequestStack $requestStack
    ) {}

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

            // Persister le log
            $this->entityManager->persist($auditLog);
            $this->entityManager->flush();

            // Logger l'action pour monitoring
            $this->logger->info('Action auditée', [
                'action' => $action,
                'entity' => $entityClass,
                'entity_id' => $entityId,
                'user_id' => $user?->getId(),
                'audit_log_id' => $auditLog->getId()
            ]);

            return $auditLog;

        } catch (\Exception $e) {
            $this->logger->error('Erreur lors de l\'enregistrement de l\'audit', [
                'action' => $action,
                'entity' => $entityClass,
                'entity_id' => $entityId,
                'user_id' => $user?->getId(),
                'error' => $e->getMessage()
            ]);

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
        $qb = $this->entityManager->getRepository(AuditLog::class)
            ->createQueryBuilder('al')
            ->orderBy('al.createdAt', 'DESC');

        // Appliquer les filtres
        if (!empty($filters['user_id'])) {
            $qb->andWhere('al.user = :user_id')
                ->setParameter('user_id', $filters['user_id']);
        }

        if (!empty($filters['action'])) {
            $qb->andWhere('al.action = :action')
                ->setParameter('action', $filters['action']);
        }

        if (!empty($filters['entity_class'])) {
            $qb->andWhere('al.entityType = :entity_class')
                ->setParameter('entity_class', $filters['entity_class']);
        }

        if (!empty($filters['date_from'])) {
            $qb->andWhere('al.createdAt >= :date_from')
                ->setParameter('date_from', new \DateTime($filters['date_from']));
        }

        if (!empty($filters['date_to'])) {
            $qb->andWhere('al.createdAt <= :date_to')
                ->setParameter('date_to', new \DateTime($filters['date_to']));
        }

        if (!empty($filters['search'])) {
            $qb->andWhere('(
                al.action LIKE :search OR
                al.entityType LIKE :search OR
                al.entityId LIKE :search
            )')
                ->setParameter('search', '%' . $filters['search'] . '%');
        }

        // Pagination
        $qb->setMaxResults($limit)
            ->setFirstResult($offset);

        $results = $qb->getQuery()->getResult();

        // Compter le total
        $countQb = clone $qb;
        $countQb->select('COUNT(al.id)');
        $total = $countQb->getQuery()->getSingleScalarResult();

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
        $qb = $this->entityManager->getRepository(AuditLog::class)
            ->createQueryBuilder('al');

        // Appliquer les mêmes filtres que getAuditLogs
        $this->applyFilters($qb, $filters);

        // Statistiques par action
        $actionStats = $qb->select('al.action, COUNT(al.id) as count')
            ->groupBy('al.action')
            ->orderBy('count', 'DESC')
            ->getQuery()
            ->getResult();

        // Statistiques par entité
        $entityStats = $qb->select('al.entityType, COUNT(al.id) as count')
            ->groupBy('al.entityType')
            ->orderBy('count', 'DESC')
            ->getQuery()
            ->getResult();

        // Statistiques par utilisateur
        $userStats = $qb->select('u.email, COUNT(al.id) as count')
            ->leftJoin('al.user', 'u')
            ->groupBy('u.email')
            ->orderBy('count', 'DESC')
            ->getQuery()
            ->getResult();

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
     * Nettoyer les anciens logs d'audit
     *
     * @param int $days Nombre de jours de rétention
     *
     * @return int Nombre de logs supprimés
     */
    public function cleanupOldLogs(int $days = self::RETENTION_DAYS): int
    {
        $cutoffDate = new \DateTime("-{$days} days");

        $qb = $this->entityManager->getRepository(AuditLog::class)
            ->createQueryBuilder('al')
            ->delete()
            ->where('al.createdAt < :cutoff_date')
            ->setParameter('cutoff_date', $cutoffDate);

        $deletedCount = $qb->getQuery()->execute();

        $this->logger->info('Nettoyage des anciens logs d\'audit', [
            'deleted_count' => $deletedCount,
            'cutoff_date' => $cutoffDate->format('Y-m-d H:i:s')
        ]);

        return $deletedCount;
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
     * Appliquer les filtres à un QueryBuilder
     *
     * @param \Doctrine\ORM\QueryBuilder $qb QueryBuilder
     * @param array $filters Filtres à appliquer
     *
     * @return void
     */
    private function applyFilters(\Doctrine\ORM\QueryBuilder $qb, array $filters): void
    {
        if (!empty($filters['user_id'])) {
            $qb->andWhere('al.user = :user_id')
                ->setParameter('user_id', $filters['user_id']);
        }

        if (!empty($filters['action'])) {
            $qb->andWhere('al.action = :action')
                ->setParameter('action', $filters['action']);
        }

        if (!empty($filters['entity_class'])) {
            $qb->andWhere('al.entityType = :entity_class')
                ->setParameter('entity_class', $filters['entity_class']);
        }

        if (!empty($filters['date_from'])) {
            $qb->andWhere('al.createdAt >= :date_from')
                ->setParameter('date_from', new \DateTime($filters['date_from']));
        }

        if (!empty($filters['date_to'])) {
            $qb->andWhere('al.createdAt <= :date_to')
                ->setParameter('date_to', new \DateTime($filters['date_to']));
        }
    }
}
