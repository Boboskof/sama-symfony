<?php
declare(strict_types=1);

namespace App\Repository;

use App\Entity\Patient;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Persistence\ManagerRegistry;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\Tools\Pagination\Paginator;

/**
 * @extends ServiceEntityRepository<Patient>
 *
 * @method Patient|null find($id, $lockMode = null, $lockVersion = null)
 * @method Patient|null findOneBy(array $criteria, array $orderBy = null)
 * @method Patient[]    findAll()
 * @method Patient[]    findBy(array $criteria, array $orderBy = null, $limit = null, $offset = null)
 */
class PatientRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Patient::class);
    }

    /** Persiste une entité (optionnellement flush) */
    public function save(Patient $entity, bool $flush = false): void
    {
        $this->_em->persist($entity);
        if ($flush) {
            $this->_em->flush();
        }
    }

    /** Supprime une entité (optionnellement flush) */
    public function remove(Patient $entity, bool $flush = false): void
    {
        $this->_em->remove($entity);
        if ($flush) {
            $this->_em->flush();
        }
    }

    /** Recherche avec filtres et pagination */
    public function findWithFilters(string $search = '', int $page = 1, int $limit = 20): array
    {
        $qb = $this->createQueryBuilder('p');
        
        if ($search) {
            $qb->andWhere('p.prenom LIKE :search OR p.nom LIKE :search OR p.email LIKE :search')
               ->setParameter('search', '%' . $search . '%');
        }
        
        return $qb->orderBy('p.createdAt', 'DESC')
                  ->setFirstResult(($page - 1) * $limit)
                  ->setMaxResults($limit)
                  ->getQuery()
                  ->getResult();
    }

    /** Compte les résultats avec filtres */
    public function countWithFilters(string $search = ''): int
    {
        $qb = $this->createQueryBuilder('p');
        $qb->select('COUNT(p.id)');

        if ($search) {
            $qb->andWhere('p.prenom LIKE :search OR p.nom LIKE :search OR p.email LIKE :search')
               ->setParameter('search', '%' . $search . '%');
        }

        return $qb->getQuery()->getSingleScalarResult();
    }

    /** Recherche exacte par numéro de sécu (NIR) — espaces ignorés */
    public function findOneByNumeroSecu(string $numeroSecu): ?Patient
    {
        $nir = preg_replace('/\s+/', '', $numeroSecu);
        return $this->createQueryBuilder('p')
            ->andWhere('REPLACE(p.numeroSecu, \' \', \'\') = :nir')
            ->setParameter('nir', $nir)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * Recherche stricte par identité civile complète.
     * @return ArrayCollection
     */
    public function findByNomPrenomDateNaissance(string $nom, string $prenom, \DateTimeInterface $dateNaissance): ArrayCollection
    {
        $results = $this->createQueryBuilder('p')
            ->andWhere('LOWER(p.nom) = :nom')
            ->andWhere('LOWER(p.prenom) = :prenom')
            ->andWhere('p.dateNaissance = :dn')
            ->setParameters([
                'nom'    => mb_strtolower(trim($nom)),
                'prenom' => mb_strtolower(trim($prenom)),
                'dn'     => $dateNaissance,
            ])
            ->getQuery()
            ->getResult();
            
        return new ArrayCollection($results);
    }

    /**
     * Recherche libre (q sur nom/prénom/email/téléphone/ville) + filtres optionnels.
     * @return Patient[]
     */
    public function searchPatients(?string $q = null, ?\DateTimeInterface $dateNaissance = null, ?string $codePostal = null, int $limit = 20, int $offset = 0): array
    {
        $qb = $this->createQueryBuilder('p')->orderBy('p.createdAt', 'DESC');

        if ($q = trim((string)$q)) {
            $q = mb_strtolower($q);
            $qb->andWhere('LOWER(p.nom) LIKE :q OR LOWER(p.prenom) LIKE :q OR LOWER(p.email) LIKE :q OR LOWER(p.ville) LIKE :q OR p.telephone LIKE :qTel')
               ->setParameter('q', "%{$q}%")
               ->setParameter('qTel', "%{$q}%");
        }

        if ($dateNaissance) {
            $qb->andWhere('p.dateNaissance = :dn')->setParameter('dn', $dateNaissance);
        }

        if ($codePostal = trim((string)$codePostal)) {
            $qb->andWhere('p.codePostal = :cp')->setParameter('cp', $codePostal);
        }

        return $qb->setMaxResults($limit)->setFirstResult($offset)->getQuery()->getResult();
    }

    /**
     * Pagination robuste (retourne [results, total]).
     * Ex: [$rows, $total] = $repo->paginateSearch(q: 'dupont', page: 1, perPage: 25);
     *
     * @return array{0: Patient[], 1: int}
     */
    public function paginateSearch(?string $q = null, ?\DateTimeInterface $dateNaissance = null, ?string $codePostal = null, int $page = 1, int $perPage = 25): array
    {
        $page   = max(1, $page);
        $perPage = max(1, min(100, $perPage));
        $offset = ($page - 1) * $perPage;

        $qb = $this->createQueryBuilder('p')->orderBy('p.createdAt', 'DESC');

        if ($q = trim((string)$q)) {
            $q = mb_strtolower($q);
            $qb->andWhere('LOWER(p.nom) LIKE :q OR LOWER(p.prenom) LIKE :q OR LOWER(p.email) LIKE :q OR LOWER(p.ville) LIKE :q OR p.telephone LIKE :qTel')
               ->setParameter('q', "%{$q}%")
               ->setParameter('qTel', "%{$q}%");
        }

        if ($dateNaissance) {
            $qb->andWhere('p.dateNaissance = :dn')->setParameter('dn', $dateNaissance);
        }

        if ($codePostal = trim((string)$codePostal)) {
            $qb->andWhere('p.codePostal = :cp')->setParameter('cp', $codePostal);
        }

        $qb->setFirstResult($offset)->setMaxResults($perPage);

        $paginator = new Paginator($qb->getQuery(), fetchJoinCollection: false);
        $total = count($paginator);

        $results = [];
        foreach ($paginator as $row) {
            $results[] = $row;
        }

        return [$results, $total];
    }

    /**
     * Rechercher des patients avec une requête globale
     *
     * Cette méthode effectue une recherche sur tous les champs textuels
     * des patients avec support full-text et LIKE pour une recherche flexible.
     *
     * @param string $query Terme de recherche
     * @param array $filters Filtres optionnels
     * @param int $limit Limite des résultats
     * @param int $offset Offset pour pagination
     *
     * @return array Patients trouvés
     */
    public function search(string $query, array $filters = [], int $limit = 10, int $offset = 0): array
    {
        $qb = $this->createQueryBuilder('p');
        
        // Recherche sur les champs principaux
        $qb->where('(
            LOWER(p.nom) LIKE :query OR 
            LOWER(p.prenom) LIKE :query OR 
            LOWER(p.email) LIKE :query OR 
            LOWER(p.telephone) LIKE :query OR
            LOWER(p.numeroSecu) LIKE :query OR
            LOWER(p.ville) LIKE :query OR
            LOWER(p.codePostal) LIKE :query
        )')
        ->setParameter('query', '%' . strtolower($query) . '%');

        // Appliquer les filtres supplémentaires
        if (!empty($filters['date_from'])) {
            $qb->andWhere('p.createdAt >= :date_from')
                ->setParameter('date_from', new \DateTime($filters['date_from']));
        }

        if (!empty($filters['date_to'])) {
            $qb->andWhere('p.createdAt <= :date_to')
                ->setParameter('date_to', new \DateTime($filters['date_to']));
        }

        $qb->orderBy('p.nom', 'ASC')
            ->addOrderBy('p.prenom', 'ASC')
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
        $qb = $this->createQueryBuilder('p')
            ->select('COUNT(p.id)');
        
        // Même logique de recherche que dans search()
        $qb->where('(
            LOWER(p.nom) LIKE :query OR 
            LOWER(p.prenom) LIKE :query OR 
            LOWER(p.email) LIKE :query OR 
            LOWER(p.telephone) LIKE :query OR
            LOWER(p.numeroSecu) LIKE :query OR
            LOWER(p.ville) LIKE :query OR
            LOWER(p.codePostal) LIKE :query
        )')
        ->setParameter('query', '%' . strtolower($query) . '%');

        // Appliquer les mêmes filtres
        if (!empty($filters['date_from'])) {
            $qb->andWhere('p.createdAt >= :date_from')
                ->setParameter('date_from', new \DateTime($filters['date_from']));
        }

        if (!empty($filters['date_to'])) {
            $qb->andWhere('p.createdAt <= :date_to')
                ->setParameter('date_to', new \DateTime($filters['date_to']));
        }

        return (int) $qb->getQuery()->getSingleScalarResult();
    }

    /**
     * Recherche rapide pour l'autocomplétion
     *
     * @param string $query Terme de recherche
     * @param int $limit Limite des résultats
     *
     * @return array Patients trouvés
     */
    public function quickSearch(string $query, int $limit = 5): array
    {
        return $this->createQueryBuilder('p')
            ->where('(
                LOWER(p.nom) LIKE :query OR 
                LOWER(p.prenom) LIKE :query OR 
                LOWER(p.email) LIKE :query
            )')
            ->setParameter('query', '%' . strtolower($query) . '%')
            ->orderBy('p.nom', 'ASC')
            ->addOrderBy('p.prenom', 'ASC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    /**
     * Trouver des noms similaires pour les suggestions
     *
     * @param string $query Terme de recherche
     * @param int $limit Limite des résultats
     *
     * @return array Patients avec noms similaires
     */
    public function findSimilarNames(string $query, int $limit = 5): array
    {
        return $this->createQueryBuilder('p')
            ->where('(
                LOWER(p.nom) LIKE :query OR 
                LOWER(p.prenom) LIKE :query
            )')
            ->setParameter('query', '%' . strtolower($query) . '%')
            ->orderBy('p.nom', 'ASC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }
}
