<?php

namespace App\Repository;

use App\Entity\Mutuelle;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Mutuelle>
 */
class MutuelleRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Mutuelle::class);
    }

    /**
     * Trouve les mutuelles actives par type
     */
    public function findActiveByType(string $type): array
    {
        return $this->createQueryBuilder('m')
            ->where('m.actif = :actif')
            ->andWhere('m.type = :type')
            ->setParameter('actif', true)
            ->setParameter('type', $type)
            ->orderBy('m.nom', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Trouve toutes les mutuelles actives
     */
    public function findActive(): array
    {
        return $this->createQueryBuilder('m')
            ->where('m.actif = :actif')
            ->setParameter('actif', true)
            ->orderBy('m.nom', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Recherche par nom (pour autocomplétion)
     */
    public function searchByName(string $search): array
    {
        return $this->createQueryBuilder('m')
            ->where('m.actif = :actif')
            ->andWhere('m.nom LIKE :search')
            ->setParameter('actif', true)
            ->setParameter('search', '%' . $search . '%')
            ->orderBy('m.nom', 'ASC')
            ->setMaxResults(20)
            ->getQuery()
            ->getResult();
    }
}
