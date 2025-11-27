<?php

namespace App\Repository;

use App\Entity\Notification;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * Repository pour la gestion des templates de notifications
 *
 * Ce repository fournit des méthodes spécialisées pour la recherche
 * et la gestion des templates de notifications médicales.
 *
 * @author Borys web5
 * @version 1.0
 */
class NotificationRepository extends ServiceEntityRepository
{
    /**
     * Constructeur du repository des notifications
     *
     * @param ManagerRegistry $registry Registry de gestion des entités
     */
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Notification::class);
    }

    /**
     * Rechercher un template par son code
     *
     * @param string $code Code du template
     *
     * @return Notification|null Template trouvé ou null
     */
    public function findByCode(string $code): ?Notification
    {
        return $this->createQueryBuilder('n')
            ->where('n.code = :code')
            ->setParameter('code', $code)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * Rechercher les templates par canal par défaut
     *
     * @param string $canal Canal de communication
     *
     * @return array Templates correspondants
     */
    public function findByCanalParDefaut(string $canal): array
    {
        return $this->createQueryBuilder('n')
            ->where('n.canalParDefaut = :canal')
            ->setParameter('canal', $canal)
            ->orderBy('n.libelle', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Obtenir tous les templates actifs
     *
     * @return array Liste des templates actifs
     */
    public function findActiveTemplates(): array
    {
        return $this->createQueryBuilder('n')
            ->orderBy('n.libelle', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Rechercher les templates par libellé (recherche partielle)
     *
     * @param string $libelle Libellé à rechercher
     *
     * @return array Templates correspondants
     */
    public function findByLibelleLike(string $libelle): array
    {
        return $this->createQueryBuilder('n')
            ->where('n.libelle LIKE :libelle')
            ->setParameter('libelle', '%' . $libelle . '%')
            ->orderBy('n.libelle', 'ASC')
            ->getQuery()
            ->getResult();
    }
}
