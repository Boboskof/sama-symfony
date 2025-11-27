<?php

namespace App\Repository;

use App\Entity\Communication;
use App\Enum\CanalCommunication;
use App\Enum\StatutCommunication;
use App\Enum\TypeCommunication;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * Repository pour la gestion des communications médicales
 *
 * Ce repository fournit des méthodes spécialisées pour la recherche,
 * le filtrage et la pagination des communications avec les patients.
 *
 * @author Borys web5
 * @version 1.0
 */
class CommunicationRepository extends ServiceEntityRepository
{
    /**
     * Constructeur du repository des communications
     *
     * @param ManagerRegistry $registry Registry de gestion des entités
     */
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Communication::class);
    }

    /**
     * Rechercher des communications avec filtres et pagination
     *
     * Cette méthode permet de rechercher des communications avec des filtres
     * avancés et une pagination robuste pour l'interface utilisateur.
     *
     * @param array $filters Filtres à appliquer
     * @param int $page Numéro de page (commence à 1)
     * @param int $perPage Nombre d'éléments par page
     *
     * @return array Liste des communications correspondantes
     */
    public function findWithFilters(array $filters, int $page = 1, int $perPage = 25): array
    {
        $qb = $this->createQueryBuilder('c')
            ->leftJoin('c.patient', 'p')
            ->leftJoin('c.createdBy', 'u')
            ->leftJoin('c.rendezVous', 'r')
            ->addSelect('p', 'u', 'r')
            ->orderBy('c.createdAt', 'DESC');

        // Appliquer les filtres
        $this->applyFilters($qb, $filters);

        // Pagination
        $qb->setFirstResult(($page - 1) * $perPage)
            ->setMaxResults($perPage);

        return $qb->getQuery()->getResult();
    }

    /**
     * Compter le nombre total de communications avec filtres
     *
     * @param array $filters Filtres à appliquer
     *
     * @return int Nombre total de communications
     */
    public function countWithFilters(array $filters): int
    {
        $qb = $this->createQueryBuilder('c')
            ->select('COUNT(c.id)')
            ->leftJoin('c.patient', 'p');

        $this->applyFilters($qb, $filters);

        return (int) $qb->getQuery()->getSingleScalarResult();
    }

    /**
     * Rechercher les communications d'un patient spécifique
     *
     * @param string $patientId ID du patient (UUID)
     * @param int $limit Limite du nombre de résultats (défaut: 50)
     *
     * @return array Communications du patient
     */
    public function findByPatient(string $patientId, int $limit = 50): array
    {
        return $this->createQueryBuilder('c')
            ->leftJoin('c.rendezVous', 'r')
            ->addSelect('r')
            ->where('c.patient = :patientId')
            ->setParameter('patientId', $patientId)
            ->orderBy('c.createdAt', 'DESC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    /**
     * Rechercher les communications par type et période
     *
     * @param string $type Type de communication
     * @param \DateTimeInterface $dateFrom Date de début
     * @param \DateTimeInterface $dateTo Date de fin
     *
     * @return array Communications correspondantes
     */
    public function findByTypeAndPeriod(string $type, \DateTimeInterface $dateFrom, \DateTimeInterface $dateTo): array
    {
        return $this->createQueryBuilder('c')
            ->leftJoin('c.patient', 'p')
            ->addSelect('p')
            ->where('c.type = :type')
            ->andWhere('c.createdAt >= :dateFrom')
            ->andWhere('c.createdAt <= :dateTo')
            ->setParameter('type', $type)
            ->setParameter('dateFrom', $dateFrom)
            ->setParameter('dateTo', $dateTo)
            ->orderBy('c.createdAt', 'DESC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Obtenir les statistiques des communications par statut
     *
     * @param \DateTimeInterface|null $dateFrom Date de début (optionnel)
     * @param \DateTimeInterface|null $dateTo Date de fin (optionnel)
     *
     * @return array Statistiques par statut
     */
    public function getStatisticsByStatus(?\DateTimeInterface $dateFrom = null, ?\DateTimeInterface $dateTo = null): array
    {
        $qb = $this->createQueryBuilder('c')
            ->select([
                'c.statut',
                'COUNT(c.id) as total'
            ])
            ->groupBy('c.statut');

        if ($dateFrom) {
            $qb->andWhere('c.createdAt >= :dateFrom')
                ->setParameter('dateFrom', $dateFrom);
        }

        if ($dateTo) {
            $qb->andWhere('c.createdAt <= :dateTo')
                ->setParameter('dateTo', $dateTo);
        }

        $results = $qb->getQuery()->getResult();
        $stats = [];

        foreach ($results as $result) {
            $stats[$result['statut']] = (int) $result['total'];
        }

        return $stats;
    }

    /**
     * Obtenir les communications échouées pour retry
     *
     * @param int $maxRetries Nombre maximum de tentatives
     *
     * @return array Communications à retry
     */
    public function findFailedCommunications(int $maxRetries = 3): array
    {
        return $this->createQueryBuilder('c')
            ->leftJoin('c.patient', 'p')
            ->addSelect('p')
            ->where('c.statut = :statut')
            ->setParameter('statut', 'ECHEC')
            ->orderBy('c.createdAt', 'ASC')
            ->setMaxResults(100) // Limiter pour éviter la surcharge
            ->getQuery()
            ->getResult();
    }

    /**
     * Rechercher les communications récentes d'un utilisateur
     *
     * @param string $userId ID de l'utilisateur (UUID)
     * @param int $days Nombre de jours (défaut: 7)
     *
     * @return array Communications récentes
     */
    public function findRecentByUser(string $userId, int $days = 7): array
    {
        $dateFrom = new \DateTime("-{$days} days");

        return $this->createQueryBuilder('c')
            ->leftJoin('c.patient', 'p')
            ->leftJoin('c.rendezVous', 'r')
            ->addSelect('p', 'r')
            ->where('c.createdBy = :userId')
            ->andWhere('c.createdAt >= :dateFrom')
            ->setParameter('userId', $userId)
            ->setParameter('dateFrom', $dateFrom)
            ->orderBy('c.createdAt', 'DESC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Appliquer les filtres à la requête
     *
     * @param \Doctrine\ORM\QueryBuilder $qb QueryBuilder à modifier
     * @param array $filters Filtres à appliquer
     *
     * @return void
     */
    private function applyFilters(\Doctrine\ORM\QueryBuilder $qb, array $filters): void
    {
        if (!empty($filters['patient_id'])) {
            $qb->andWhere('c.patient = :patient_id')
                ->setParameter('patient_id', $filters['patient_id']);
        }

        // Filtrer par créateur (UUID utilisateur)
        if (!empty($filters['created_by'])) {
            $qb->andWhere('c.createdBy = :created_by')
                ->setParameter('created_by', $filters['created_by']);
        }

        // TYPE - Support string et array avec IN()
        if (!empty($filters['type'])) {
            if (is_array($filters['type'])) {
                $enums = array_map(fn ($t) => TypeCommunication::from($t), $filters['type']);
                $qb->andWhere('c.type IN (:types)')->setParameter('types', $enums);
            } else {
                $qb->andWhere('c.type = :type')->setParameter('type', TypeCommunication::from($filters['type']));
            }
        }

        // STATUT - Support string et array avec IN()
        if (!empty($filters['statut'])) {
            if (is_array($filters['statut'])) {
                $enums = array_map(fn ($s) => StatutCommunication::from($s), $filters['statut']);
                $qb->andWhere('c.statut IN (:statuts)')->setParameter('statuts', $enums);
            } else {
                $qb->andWhere('c.statut = :statut')->setParameter('statut', StatutCommunication::from($filters['statut']));
            }
        }

        // CANAL - Support string et array avec IN()
        if (!empty($filters['canal'])) {
            if (is_array($filters['canal'])) {
                $enums = array_map(fn ($c) => CanalCommunication::from($c), $filters['canal']);
                $qb->andWhere('c.canal IN (:canaux)')->setParameter('canaux', $enums);
            } else {
                $qb->andWhere('c.canal = :canal')->setParameter('canal', CanalCommunication::from($filters['canal']));
            }
        }

        if (!empty($filters['date_from'])) {
            $qb->andWhere('c.createdAt >= :date_from')
                ->setParameter('date_from', new \DateTime($filters['date_from']));
        }

        if (!empty($filters['date_to'])) {
            $qb->andWhere('c.createdAt <= :date_to')
                ->setParameter('date_to', new \DateTime($filters['date_to']));
        }
    }

    /**
     * Rechercher des communications avec une requête globale
     *
     * @param string $query Terme de recherche
     * @param array $filters Filtres optionnels
     * @param int $limit Limite des résultats
     * @param int $offset Offset pour pagination
     *
     * @return array Communications trouvées
     */
    public function search(string $query, array $filters = [], int $limit = 10, int $offset = 0): array
    {
        $qb = $this->createQueryBuilder('c')
            ->leftJoin('c.patient', 'p')
            ->addSelect('p');

        // Recherche sur les champs principaux
        $qb->where('(
            LOWER(c.sujet) LIKE :query OR 
            LOWER(c.contenu) LIKE :query OR
            LOWER(p.nom) LIKE :query OR
            LOWER(p.prenom) LIKE :query
        )')
        ->setParameter('query', '%' . strtolower($query) . '%');

        // Appliquer les filtres supplémentaires
        if (!empty($filters['date_from'])) {
            $qb->andWhere('c.createdAt >= :date_from')
                ->setParameter('date_from', new \DateTime($filters['date_from']));
        }

        if (!empty($filters['date_to'])) {
            $qb->andWhere('c.createdAt <= :date_to')
                ->setParameter('date_to', new \DateTime($filters['date_to']));
        }

        if (!empty($filters['canal'])) {
            $qb->andWhere('c.canal = :canal')
                ->setParameter('canal', $filters['canal']);
        }

        if (!empty($filters['statut'])) {
            $qb->andWhere('c.statut = :statut')
                ->setParameter('statut', $filters['statut']);
        }

        $qb->orderBy('c.createdAt', 'DESC')
            ->setMaxResults($limit)
            ->setFirstResult($offset);

        return $qb->getQuery()->getResult();
    }

    /**
     * Compter le nombre de résultats de recherche
     *
     * @param string $query Terme de recherche
     * @param array $filters Filtres optionnels
     *
     * @return int Nombre de résultats
     */
    public function countSearchResults(string $query, array $filters = []): int
    {
        $qb = $this->createQueryBuilder('c')
            ->select('COUNT(c.id)')
            ->leftJoin('c.patient', 'p');

        // Même logique de recherche que dans search()
        $qb->where('(
            LOWER(c.sujet) LIKE :query OR 
            LOWER(c.contenu) LIKE :query OR
            LOWER(p.nom) LIKE :query OR
            LOWER(p.prenom) LIKE :query
        )')
        ->setParameter('query', '%' . strtolower($query) . '%');

        // Appliquer les mêmes filtres
        if (!empty($filters['date_from'])) {
            $qb->andWhere('c.createdAt >= :date_from')
                ->setParameter('date_from', new \DateTime($filters['date_from']));
        }

        if (!empty($filters['date_to'])) {
            $qb->andWhere('c.createdAt <= :date_to')
                ->setParameter('date_to', new \DateTime($filters['date_to']));
        }

        if (!empty($filters['canal'])) {
            $qb->andWhere('c.canal = :canal')
                ->setParameter('canal', $filters['canal']);
        }

        if (!empty($filters['statut'])) {
            $qb->andWhere('c.statut = :statut')
                ->setParameter('statut', $filters['statut']);
        }

        return (int) $qb->getQuery()->getSingleScalarResult();
    }

    /**
     * Communications créées par des utilisateurs ayant un primaryRole donné (ex: ROLE_STAGIAIRE), paginées.
     *
     * @return array{items: Communication[], total: int}
     */
    public function findByCreatorsPrimaryRole(string $primaryRole, int $page = 1, int $perPage = 25): array
    {
        $page = max(1, $page);
        $perPage = max(1, min(100, $perPage));

        $qb = $this->createQueryBuilder('c')
            ->leftJoin('c.createdBy', 'u')
            ->leftJoin('c.patient', 'p')
            ->leftJoin('c.rendezVous', 'r')
            ->addSelect('u', 'p', 'r')
            ->andWhere('u.primaryRole = :role')
            ->setParameter('role', $primaryRole)
            ->orderBy('c.createdAt', 'DESC')
            ->setFirstResult(($page - 1) * $perPage)
            ->setMaxResults($perPage);

        $paginator = new \Doctrine\ORM\Tools\Pagination\Paginator($qb->getQuery(), fetchJoinCollection: false);
        $items = [];
        foreach ($paginator as $row) {
            $items[] = $row;
        }

        return [
            'items' => $items,
            'total' => count($paginator),
        ];
    }
}
