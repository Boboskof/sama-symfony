<?php

namespace App\Repository;

use App\Entity\AuditLog;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<AuditLog>
 */
class AuditLogRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, AuditLog::class);
    }

    /**
     * Rechercher les logs d'audit avec filtres avancés
     *
     * @param array $filters Filtres à appliquer
     * @param int $limit Limite des résultats
     * @param int $offset Offset pour pagination
     * @param array $orderBy Critères de tri
     *
     * @return array Résultats paginés
     */
    public function findByFilters(array $filters, int $limit = 50, int $offset = 0, array $orderBy = ['createdAt' => 'DESC']): array
    {
        $qb = $this->createQueryBuilder('al')
            ->leftJoin('al.user', 'u')
            ->addSelect('u');

        // Appliquer tous les filtres via la méthode centralisée
        $this->applyFilters($qb, $filters);

        // Tri
        foreach ($orderBy as $sort => $order) {
            $qb->addOrderBy('al.' . $sort, $order);
        }

        // Pagination
        $qb->setMaxResults($limit)
            ->setFirstResult($offset);

        return $qb->getQuery()->getResult();
    }

    /**
     * Compter le nombre total de logs avec filtres
     *
     * @param array $filters Filtres à appliquer
     *
     * @return int Nombre total de logs
     */
    public function countByFilters(array $filters): int
    {
        try {
            $qb = $this->createQueryBuilder('al')
                ->select('COUNT(al.id)')
                ->leftJoin('al.user', 'u');

            // Réutiliser la même méthode de filtres
            $this->applyFilters($qb, $filters);

            return (int) $qb->getQuery()->getSingleScalarResult();
        } catch (\Exception $e) {
            error_log('Erreur dans countByFilters: ' . $e->getMessage());
            return 0;
        }
    }

    /**
     * Obtenir les statistiques d'audit par utilisateur
     *
     * @param array $filters Filtres à appliquer
     *
     * @return array Statistiques par utilisateur
     */
    public function getStatisticsByUser(array $filters = []): array
    {
        try {
            $qb = $this->createQueryBuilder('al')
                ->select('u.id, u.email, u.prenom, u.nom, COUNT(al.id) as total_actions')
                ->leftJoin('al.user', 'u')
                ->groupBy('u.id, u.email, u.prenom, u.nom')
                ->having('u.id IS NOT NULL') // Exclure les logs sans utilisateur
                ->orderBy('total_actions', 'DESC');

            $this->applyFilters($qb, $filters);

            $results = $qb->getQuery()->getResult();
            
            // Formater les résultats pour avoir une structure cohérente
            return array_map(function ($row) {
                $prenom = $row['prenom'] ?? '';
                $nom = $row['nom'] ?? '';
                $fullName = trim($prenom . ' ' . $nom);
                
                return [
                    'id' => $row['id'],
                    'email' => $row['email'],
                    'prenom' => $prenom,
                    'nom' => $nom,
                    'full_name' => $fullName,
                    'total_actions' => (int) $row['total_actions']
                ];
            }, $results);
        } catch (\Exception $e) {
            // En cas d'erreur, retourner un tableau vide plutôt que de planter
            error_log('Erreur dans getStatisticsByUser: ' . $e->getMessage());
            return [];
        }
    }

    /**
     * Obtenir les statistiques d'audit par action
     *
     * @param array $filters Filtres à appliquer
     *
     * @return array Statistiques par action
     */
    public function getStatisticsByAction(array $filters = []): array
    {
        try {
            $qb = $this->createQueryBuilder('al')
                ->select('al.action, COUNT(al.id) as count')
                ->leftJoin('al.user', 'u')
                ->groupBy('al.action')
                ->orderBy('count', 'DESC');

            $this->applyFilters($qb, $filters);

            return $qb->getQuery()->getResult();
        } catch (\Exception $e) {
            error_log('Erreur dans getStatisticsByAction: ' . $e->getMessage());
            return [];
        }
    }

    /**
     * Obtenir les statistiques d'audit par entité
     *
     * @param array $filters Filtres à appliquer
     *
     * @return array Statistiques par entité
     */
    public function getStatisticsByEntity(array $filters = []): array
    {
        try {
            $qb = $this->createQueryBuilder('al')
                ->select('al.entityType, COUNT(al.id) as count')
                ->leftJoin('al.user', 'u')
                ->groupBy('al.entityType')
                ->orderBy('count', 'DESC');

            $this->applyFilters($qb, $filters);

            return $qb->getQuery()->getResult();
        } catch (\Exception $e) {
            error_log('Erreur dans getStatisticsByEntity: ' . $e->getMessage());
            return [];
        }
    }

    /**
     * Obtenir les statistiques d'audit par période
     *
     * @param array $filters Filtres à appliquer
     * @param string $period Période (day, week, month)
     *
     * @return array Statistiques par période
     */
    public function getStatisticsByPeriod(array $filters = [], string $period = 'day'): array
    {
        // Utiliser directement SQL avec GROUP BY + date_trunc pour éviter de charger
        // toute la table audit_logs en mémoire.
        // On passe par la connexion DBAL pour écrire un SQL optimisé, tout en
        // respectant les filtres de date éventuels.
        try {
            $conn = $this->getEntityManager()->getConnection();

            // Déterminer l'expression de période selon la base / période
            // Ici, on cible PostgreSQL avec date_trunc, mais on garde un fallback générique.
            $periodExpr = match ($period) {
                'week' => "date_trunc('week', created_at)",
                'month' => "date_trunc('month', created_at)",
                default => "date_trunc('day', created_at)",
            };

            $sql = "SELECT {$periodExpr} AS period, COUNT(*) AS count
                    FROM audit_logs
                    WHERE 1=1";

            $params = [];
            $types = [];

            // Filtres de date (les plus importants pour limiter le volume)
            if (!empty($filters['date_from'])) {
                $sql .= " AND created_at >= :date_from";
                $params['date_from'] = $filters['date_from'];
            }
            if (!empty($filters['date_to'])) {
                $sql .= " AND created_at <= :date_to";
                $params['date_to'] = $filters['date_to'];
            }

            // Filtre action simple (optionnel)
            if (!empty($filters['action'])) {
                if (is_array($filters['action'])) {
                    $placeholders = [];
                    $i = 0;
                    foreach ($filters['action'] as $action) {
                        $key = 'action_' . $i++;
                        $placeholders[] = ':' . $key;
                        $params[$key] = $action;
                    }
                    if (!empty($placeholders)) {
                        $sql .= " AND action IN (" . implode(',', $placeholders) . ")";
                    }
                } else {
                    $sql .= " AND action = :action";
                    $params['action'] = $filters['action'];
                }
            }

            // Filtre sur user_id (utile pour stats par stagiaire)
            if (!empty($filters['user_id'])) {
                $sql .= " AND user_id = :user_id";
                $params['user_id'] = $filters['user_id'];
            }

            // Filtre sur entity_type si fourni
            if (!empty($filters['entity_class'])) {
                if (is_array($filters['entity_class'])) {
                    $placeholders = [];
                    $i = 0;
                    foreach ($filters['entity_class'] as $cls) {
                        $key = 'entity_' . $i++;
                        $placeholders[] = ':' . $key;
                        $params[$key] = $cls;
                    }
                    if (!empty($placeholders)) {
                        $sql .= " AND entity_type IN (" . implode(',', $placeholders) . ")";
                    }
                } else {
                    $sql .= " AND entity_type = :entity_class";
                    $params['entity_class'] = $filters['entity_class'];
                }
            }

            $sql .= " GROUP BY period ORDER BY period ASC";

            $stmt = $conn->prepare($sql);
            $rows = $stmt->executeQuery($params, $types)->fetchAllAssociative();

            $results = [];
            foreach ($rows as $row) {
                // period peut être retourné comme string ou DateTime selon le driver
                $periodValue = $row['period'];
                if ($periodValue instanceof \DateTimeInterface) {
                    $formatted = match ($period) {
                        'week' => $periodValue->format('Y-W'),
                        'month' => $periodValue->format('Y-m'),
                        default => $periodValue->format('Y-m-d'),
                    };
                } else {
                    // Si c'est déjà une string formatée par la DB
                    $formatted = (string) $periodValue;
                }

                $results[] = [
                    'period' => $formatted,
                    'count' => (int) $row['count'],
                ];
            }

            return $results;
        } catch (\Exception $e) {
            error_log('Erreur dans getStatisticsByPeriod (SQL GROUP BY): ' . $e->getMessage());
            return [];
        }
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
        return $this->createQueryBuilder('al')
            ->where('al.user = :user_id')
            ->setParameter('user_id', $userId)
            ->orderBy('al.createdAt', 'DESC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    /**
     * Obtenir les logs d'audit pour une entité spécifique
     *
     * @param string $entityClass Classe de l'entité
     * @param string $entityId ID de l'entité
     * @param int $limit Limite des résultats
     *
     * @return array Logs d'audit pour l'entité
     */
    public function getAuditTrailForEntity(string $entityType, string $entityId, int $limit = 50): array
    {
        return $this->createQueryBuilder('al')
            ->leftJoin('al.user', 'u')
            ->addSelect('u')
            ->where('al.entityType = :entity_type')
            ->andWhere('al.entityId = :entity_id')
            ->setParameters([
                'entity_type' => $entityType,
                'entity_id' => $entityId
            ])
            ->orderBy('al.createdAt', 'DESC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    /**
     * Supprimer les anciens logs d'audit
     *
     * @param \DateTime $cutoffDate Date limite
     *
     * @return int Nombre de logs supprimés
     */
    public function deleteOldLogs(\DateTime $cutoffDate): int
    {
        return $this->createQueryBuilder('al')
            ->delete()
            ->where('al.createdAt < :cutoff_date')
            ->setParameter('cutoff_date', $cutoffDate)
            ->getQuery()
            ->execute();
    }

    /**
     * Appliquer les filtres à un QueryBuilder (pour les requêtes avec SELECT)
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

        if (!empty($filters['user_email'])) {
            $qb->andWhere('u.email LIKE :user_email')
                ->setParameter('user_email', '%' . $filters['user_email'] . '%');
        }

        // Exclure certaines actions EN PREMIER (par exemple HTTP_REQUEST pour les requêtes GET)
        // Ce filtre doit être appliqué AVANT les autres filtres d'action
        if (!empty($filters['exclude_action'])) {
            if (is_array($filters['exclude_action'])) {
                $qb->andWhere('al.action NOT IN (:exclude_actions)')
                    ->setParameter('exclude_actions', $filters['exclude_action']);
            } else {
                $qb->andWhere('al.action != :exclude_action')
                    ->setParameter('exclude_action', $filters['exclude_action']);
            }
        }

        // Filtre pour ne garder que les actions des stagiaires
        // Vérifier si primaryRole = 'ROLE_STAGIAIRE' (et que l'utilisateur existe)
        if (!empty($filters['only_stagiaires'])) {
            $qb->andWhere('(
                u.id IS NOT NULL AND u.primaryRole = :role_stagiaire
            )')
            ->setParameter('role_stagiaire', 'ROLE_STAGIAIRE');
        }
        
        // Appliquer le filtre action (peut être combiné avec only_stagiaires)
        if (!empty($filters['action'])) {
            if (is_array($filters['action'])) {
                $qb->andWhere('al.action IN (:actions)')
                    ->setParameter('actions', $filters['action']);
            } else {
                $qb->andWhere('al.action = :action')
                    ->setParameter('action', $filters['action']);
            }
        }

        if (!empty($filters['entity_class'])) {
            if (is_array($filters['entity_class'])) {
                $qb->andWhere('al.entityType IN (:entity_classes)')
                    ->setParameter('entity_classes', $filters['entity_class']);
            } else {
                $qb->andWhere('al.entityType = :entity_class')
                    ->setParameter('entity_class', $filters['entity_class']);
            }
        }

        if (!empty($filters['entity_id'])) {
            $qb->andWhere('al.entityId = :entity_id')
                ->setParameter('entity_id', $filters['entity_id']);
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
                al.entityId LIKE :search OR
                u.email LIKE :search
            )')
                ->setParameter('search', '%' . $filters['search'] . '%');
        }

        if (!empty($filters['action_type'])) {
            switch ($filters['action_type']) {
                case 'crud':
                    $qb->andWhere('al.action IN (:crud_actions)')
                        ->setParameter('crud_actions', ['CREATE', 'UPDATE', 'DELETE']);
                    break;
                case 'system':
                    $qb->andWhere('al.action IN (:system_actions)')
                        ->setParameter('system_actions', ['LOGIN', 'LOGOUT', 'API_REQUEST']);
                    break;
            }
        }
    }

}
