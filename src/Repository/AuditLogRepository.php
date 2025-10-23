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

    //    /**
    //     * @return AuditLog[] Returns an array of AuditLog objects
    //     */
    //    public function findByExampleField($value): array
    //    {
    //        return $this->createQueryBuilder('a')
    //            ->andWhere('a.exampleField = :val')
    //            ->setParameter('val', $value)
    //            ->orderBy('a.id', 'ASC')
    //            ->setMaxResults(10)
    //            ->getQuery()
    //            ->getResult()
    //        ;
    //    }

    //    public function findOneBySomeField($value): ?AuditLog
    //    {
    //        return $this->createQueryBuilder('a')
    //            ->andWhere('a.exampleField = :val')
    //            ->setParameter('val', $value)
    //            ->getQuery()
    //            ->getOneOrNullResult()
    //        ;
    //    }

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

        // Filtre par utilisateur (stagiaire)
        if (!empty($filters['user_id'])) {
            $qb->andWhere('al.user = :user_id')
                ->setParameter('user_id', $filters['user_id']);
        }

        // Filtre par email utilisateur
        if (!empty($filters['user_email'])) {
            $qb->andWhere('u.email LIKE :user_email')
                ->setParameter('user_email', '%' . $filters['user_email'] . '%');
        }

        // Filtre par action
        if (!empty($filters['action'])) {
            if (is_array($filters['action'])) {
                $qb->andWhere('al.action IN (:actions)')
                    ->setParameter('actions', $filters['action']);
            } else {
                $qb->andWhere('al.action = :action')
                    ->setParameter('action', $filters['action']);
            }
        }

        // Filtre par classe d'entité
        if (!empty($filters['entity_class'])) {
            if (is_array($filters['entity_class'])) {
                $qb->andWhere('al.entityType IN (:entity_classes)')
                    ->setParameter('entity_classes', $filters['entity_class']);
            } else {
                $qb->andWhere('al.entityType = :entity_class')
                    ->setParameter('entity_class', $filters['entity_class']);
            }
        }

        // Filtre par ID d'entité
        if (!empty($filters['entity_id'])) {
            $qb->andWhere('al.entityId = :entity_id')
                ->setParameter('entity_id', $filters['entity_id']);
        }

        // Filtre par période (date de début)
        if (!empty($filters['date_from'])) {
            $qb->andWhere('al.createdAt >= :date_from')
                ->setParameter('date_from', new \DateTime($filters['date_from']));
        }

        // Filtre par période (date de fin)
        if (!empty($filters['date_to'])) {
            $qb->andWhere('al.createdAt <= :date_to')
                ->setParameter('date_to', new \DateTime($filters['date_to']));
        }

        // Recherche textuelle
        if (!empty($filters['search'])) {
            $qb->andWhere('(
                al.action LIKE :search OR
                al.entityType LIKE :search OR
                al.entityId LIKE :search OR
                u.email LIKE :search
            )')
                ->setParameter('search', '%' . $filters['search'] . '%');
        }

        // Filtre par type d'action (CRUD vs système)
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
        $qb = $this->createQueryBuilder('al')
            ->select('COUNT(al.id)')
            ->leftJoin('al.user', 'u');

        // Appliquer les mêmes filtres que findByFilters
        $this->applyFilters($qb, $filters);

        return (int) $qb->getQuery()->getSingleScalarResult();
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
        $qb = $this->createQueryBuilder('al')
            ->select('u.id, u.email, u.prenom, u.nom, COUNT(al.id) as total_actions')
            ->leftJoin('al.user', 'u')
            ->groupBy('u.id, u.email, u.prenom, u.nom')
            ->orderBy('total_actions', 'DESC');

        $this->applyFilters($qb, $filters);

        return $qb->getQuery()->getResult();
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
        $qb = $this->createQueryBuilder('al')
            ->select('al.action, COUNT(al.id) as count')
            ->groupBy('al.action')
            ->orderBy('count', 'DESC');

        $this->applyFilters($qb, $filters);

        return $qb->getQuery()->getResult();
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
        $qb = $this->createQueryBuilder('al')
            ->select('al.entityType, COUNT(al.id) as count')
            ->groupBy('al.entityType')
            ->orderBy('count', 'DESC');

        $this->applyFilters($qb, $filters);

        return $qb->getQuery()->getResult();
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
        $dateFormat = match ($period) {
            'day' => 'DATE(al.createdAt)',
            'week' => 'YEARWEEK(al.createdAt)',
            'month' => 'DATE_FORMAT(al.createdAt, "%Y-%m")',
            default => 'DATE(al.createdAt)'
        };

        $qb = $this->createQueryBuilder('al')
            ->select("{$dateFormat} as period, COUNT(al.id) as count")
            ->groupBy('period')
            ->orderBy('period', 'ASC');

        $this->applyFilters($qb, $filters);

        return $qb->getQuery()->getResult();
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

        if (!empty($filters['user_email'])) {
            $qb->andWhere('u.email LIKE :user_email')
                ->setParameter('user_email', '%' . $filters['user_email'] . '%');
        }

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
