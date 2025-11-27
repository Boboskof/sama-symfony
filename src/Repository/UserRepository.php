<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\Security\Core\Exception\UnsupportedUserException;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\PasswordUpgraderInterface;

/**
 * @extends ServiceEntityRepository<User>
 *
 * @method User|null find($id, $lockMode = null, $lockVersion = null)
 * @method User|null findOneBy(array $criteria, array $orderBy = null)
 * @method User[]    findAll()
 * @method User[]    findBy(array $criteria, array $orderBy = null, $limit = null, $offset = null)
 */
class UserRepository extends ServiceEntityRepository implements PasswordUpgraderInterface
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, User::class);
    }

    /** Persiste une entité (optionnellement flush) */
    public function save(User $entity, bool $flush = false): void
    {
        $em = $this->getEntityManager();
        $em->persist($entity);
        if ($flush) {
            $em->flush();
        }
    }

    /** Supprime une entité (optionnellement flush) */
    public function remove(User $entity, bool $flush = false): void
    {
        $em = $this->getEntityManager();
        $em->remove($entity);
        if ($flush) {
            $em->flush();
        }
    }

    /** Recherche par email (insensible à la casse) */
    public function findOneByEmail(string $email): ?User
    {
        return $this->createQueryBuilder('u')
            ->andWhere('LOWER(u.email) = :email')
            ->setParameter('email', mb_strtolower($email))
            ->getQuery()
            ->getOneOrNullResult();
    }

    /** Liste des comptes actifs, récents d’abord */
    public function findActifs(int $limit = 50): array
    {
        return $this->createQueryBuilder('u')
            ->andWhere('u.statut = :on')
            ->setParameter('on', true)
            ->orderBy('u.createdAt', 'DESC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    /** Recherche simple sur email/nom/prénom */
    public function search(string $q, int $limit = 20): array
    {
        $q = mb_strtolower(trim($q));
        return $this->createQueryBuilder('u')
            ->andWhere('LOWER(u.email) LIKE :q OR LOWER(u.nom) LIKE :q OR LOWER(u.prenom) LIKE :q')
            ->setParameter('q', "%{$q}%")
            ->orderBy('u.createdAt', 'DESC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    /** Re-hash automatique si l'algo change (best practice Symfony) */
    public function upgradePassword(PasswordAuthenticatedUserInterface $user, string $newHashedPassword): void
    {
        if (!$user instanceof User) {
            throw new UnsupportedUserException(sprintf('Instances de %s non supportées.', get_class($user)));
        }
        $user->setPassword($newHashedPassword);
        $this->save($user, true);
    }

    /**
     * Trouve les utilisateurs avec filtres
     *
     * @param string $search Terme de recherche
     * @param string $role Rôle à filtrer
     * @param string $typeStagiaire Type de stagiaire à filtrer
     * @param int $page Page courante
     * @param int $limit Limite par page
     * @return array Liste des utilisateurs
     */
    public function findWithFilters(string $search = '', string $role = '', string $typeStagiaire = '', int $page = 1, int $limit = 20): array
    {
        $qb = $this->createQueryBuilder('u');

        if (!empty($search)) {
            $qb->andWhere('u.prenom LIKE :search OR u.nom LIKE :search OR u.email LIKE :search')
               ->setParameter('search', '%' . $search . '%');
        }

        if (!empty($role)) {
            $qb->andWhere('u.primaryRole = :role')
               ->setParameter('role', $role);
        }

        if (!empty($typeStagiaire)) {
            $qb->andWhere('u.typeStagiaire = :typeStagiaire')
               ->setParameter('typeStagiaire', $typeStagiaire);
        }

        return $qb->orderBy('u.createdAt', 'DESC')
                  ->setFirstResult(($page - 1) * $limit)
                  ->setMaxResults($limit)
                  ->getQuery()
                  ->getResult();
    }

    /**
     * Compte les utilisateurs avec filtres
     *
     * @param string $search Terme de recherche
     * @param string $role Rôle à filtrer
     * @param string $typeStagiaire Type de stagiaire à filtrer
     * @return int Nombre total d'utilisateurs
     */
    public function countWithFilters(string $search = '', string $role = '', string $typeStagiaire = ''): int
    {
        $qb = $this->createQueryBuilder('u')
                  ->select('COUNT(u.id)');

        if (!empty($search)) {
            $qb->andWhere('u.prenom LIKE :search OR u.nom LIKE :search OR u.email LIKE :search')
               ->setParameter('search', '%' . $search . '%');
        }

        if (!empty($role)) {
            $qb->andWhere('u.primaryRole = :role')
               ->setParameter('role', $role);
        }

        if (!empty($typeStagiaire)) {
            $qb->andWhere('u.typeStagiaire = :typeStagiaire')
               ->setParameter('typeStagiaire', $typeStagiaire);
        }

        return (int) $qb->getQuery()->getSingleScalarResult();
    }

    /**
     * Retourne tous les utilisateurs ayant le rôle STAGIAIRE
     * triés par date de création (plus récents en premier).
     *
     * @return User[]
     */
    public function getAllStagiaires(): array
    {
        return $this->createQueryBuilder('u')
            ->andWhere('u.primaryRole = :role')
            ->setParameter('role', 'ROLE_STAGIAIRE')
            ->orderBy('u.nom', 'ASC')
            ->getQuery()
            ->getResult();
    }
}
