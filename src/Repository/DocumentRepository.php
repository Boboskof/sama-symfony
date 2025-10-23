<?php

namespace App\Repository;

use App\Entity\Document;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Document>
 */
class DocumentRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Document::class);
    }

    //    /**
    //     * @return Document[] Returns an array of Document objects
    //     */
    //    public function findByExampleField($value): array
    //    {
    //        return $this->createQueryBuilder('d')
    //            ->andWhere('d.exampleField = :val')
    //            ->setParameter('val', $value)
    //            ->orderBy('d.id', 'ASC')
    //            ->setMaxResults(10)
    //            ->getQuery()
    //            ->getResult()
    //        ;
    //    }

    //    public function findOneBySomeField($value): ?Document
    //    {
    //        return $this->createQueryBuilder('d')
    //            ->andWhere('d.exampleField = :val')
    //            ->setParameter('val', $value)
    //            ->getQuery()
    //            ->getOneOrNullResult()
    //        ;
    //    }

    /**
     * Rechercher des documents avec une requête globale
     *
     * @param string $query Terme de recherche
     * @param array $filters Filtres optionnels
     * @param int $limit Limite des résultats
     * @param int $offset Offset pour pagination
     *
     * @return array Documents trouvés
     */
    public function search(string $query, array $filters = [], int $limit = 10, int $offset = 0): array
    {
        $qb = $this->createQueryBuilder('d')
            ->leftJoin('d.patient', 'p')
            ->addSelect('p');
        
        // Recherche sur les champs principaux
        $qb->where('(
            LOWER(d.originalName) LIKE :query OR 
            LOWER(d.fileName) LIKE :query OR
            LOWER(d.mimeType) LIKE :query OR
            LOWER(p.nom) LIKE :query OR
            LOWER(p.prenom) LIKE :query
        )')
        ->setParameter('query', '%' . strtolower($query) . '%');

        // Appliquer les filtres supplémentaires
        if (!empty($filters['date_from'])) {
            $qb->andWhere('d.uploadedAt >= :date_from')
                ->setParameter('date_from', new \DateTime($filters['date_from']));
        }

        if (!empty($filters['date_to'])) {
            $qb->andWhere('d.uploadedAt <= :date_to')
                ->setParameter('date_to', new \DateTime($filters['date_to']));
        }

        if (!empty($filters['type'])) {
            $qb->andWhere('d.type = :type')
                ->setParameter('type', $filters['type']);
        }

        $qb->orderBy('d.uploadedAt', 'DESC')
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
        $qb = $this->createQueryBuilder('d')
            ->select('COUNT(d.id)')
            ->leftJoin('d.patient', 'p');
        
        // Même logique de recherche que dans search()
        $qb->where('(
            LOWER(d.originalName) LIKE :query OR 
            LOWER(d.fileName) LIKE :query OR
            LOWER(d.mimeType) LIKE :query OR
            LOWER(p.nom) LIKE :query OR
            LOWER(p.prenom) LIKE :query
        )')
        ->setParameter('query', '%' . strtolower($query) . '%');

        // Appliquer les mêmes filtres
        if (!empty($filters['date_from'])) {
            $qb->andWhere('d.uploadedAt >= :date_from')
                ->setParameter('date_from', new \DateTime($filters['date_from']));
        }

        if (!empty($filters['date_to'])) {
            $qb->andWhere('d.uploadedAt <= :date_to')
                ->setParameter('date_to', new \DateTime($filters['date_to']));
        }

        if (!empty($filters['type'])) {
            $qb->andWhere('d.type = :type')
                ->setParameter('type', $filters['type']);
        }

        return (int) $qb->getQuery()->getSingleScalarResult();
    }
}
