<?php

namespace App\Repository;

use App\Entity\StagiaireNote;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<StagiaireNote>
 */
class StagiaireNoteRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, StagiaireNote::class);
    }

    /**
     * Trouve toutes les notes pour un stagiaire donné
     *
     * @param string|User $stagiaireId UUID du stagiaire ou objet User
     * @param string $order Tri par date (ASC ou DESC)
     * @return StagiaireNote[]
     */
    public function findByStagiaire(string|User $stagiaireId, string $order = 'DESC'): array
    {
        $qb = $this->createQueryBuilder('n')
            ->leftJoin('n.stagiaire', 's')
            ->addSelect('s')
            ->leftJoin('n.formateur', 'f')
            ->addSelect('f');

        if ($stagiaireId instanceof User) {
            $qb->andWhere('n.stagiaire = :stagiaire')
               ->setParameter('stagiaire', $stagiaireId);
        } else {
            $qb->andWhere('s.id = :stagiaireId')
               ->setParameter('stagiaireId', $stagiaireId);
        }

        $qb->orderBy('n.createdAt', $order === 'ASC' ? 'ASC' : 'DESC');

        return $qb->getQuery()->getResult();
    }

    /**
     * Trouve toutes les notes créées par un formateur
     *
     * @param string|User $formateurId UUID du formateur ou objet User
     * @param string $order Tri par date (ASC ou DESC)
     * @return StagiaireNote[]
     */
    public function findByFormateur(string|User $formateurId, string $order = 'DESC'): array
    {
        $qb = $this->createQueryBuilder('n')
            ->leftJoin('n.stagiaire', 's')
            ->addSelect('s')
            ->leftJoin('n.formateur', 'f')
            ->addSelect('f');

        if ($formateurId instanceof User) {
            $qb->andWhere('n.formateur = :formateur')
               ->setParameter('formateur', $formateurId);
        } else {
            $qb->andWhere('f.id = :formateurId')
               ->setParameter('formateurId', $formateurId);
        }

        $qb->orderBy('n.createdAt', $order === 'ASC' ? 'ASC' : 'DESC');

        return $qb->getQuery()->getResult();
    }

    /**
     * Trouve une note spécifique pour un stagiaire
     *
     * @param string $noteId UUID de la note
     * @param string|User $stagiaireId UUID du stagiaire ou objet User
     * @return StagiaireNote|null
     */
    public function findOneByStagiaire(string $noteId, string|User $stagiaireId): ?StagiaireNote
    {
        $qb = $this->createQueryBuilder('n')
            ->leftJoin('n.stagiaire', 's')
            ->addSelect('s')
            ->leftJoin('n.formateur', 'f')
            ->addSelect('f')
            ->andWhere('n.id = :noteId')
            ->setParameter('noteId', $noteId);

        if ($stagiaireId instanceof User) {
            $qb->andWhere('n.stagiaire = :stagiaire')
               ->setParameter('stagiaire', $stagiaireId);
        } else {
            $qb->andWhere('s.id = :stagiaireId')
               ->setParameter('stagiaireId', $stagiaireId);
        }

        return $qb->getQuery()->getOneOrNullResult();
    }
}

















