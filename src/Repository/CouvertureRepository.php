<?php

namespace App\Repository;

use App\Entity\Couverture;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Couverture>
 *
 * @method Couverture|null find($id, $lockMode = null, $lockVersion = null)
 * @method Couverture|null findOneBy(array $criteria, array $orderBy = null)
 * @method Couverture[]    findAll()
 * @method Couverture[]    findBy(array $criteria, array $orderBy = null, $limit = null, $offset = null)
 */
class CouvertureRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Couverture::class);
    }

    /**
     * Trouve les couvertures actives d'un patient
     *
     * @param string $patientId ID du patient
     * @return Couverture[]
     */
    public function findActiveByPatient(string $patientId): array
    {
        return $this->createQueryBuilder('c')
            ->andWhere('c.patient = :patientId')
            ->andWhere('c.valide = :valide')
            ->setParameter('patientId', $patientId)
            ->setParameter('valide', true)
            ->orderBy('c.dateDebut', 'DESC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Trouve les couvertures par type pour un patient
     *
     * @param string $patientId ID du patient
     * @param string $type Type de couverture (AMO, AMC, CSS, AUTRE)
     * @return Couverture[]
     */
    public function findByPatientAndType(string $patientId, string $type): array
    {
        return $this->createQueryBuilder('c')
            ->join('c.mutuelle', 'm')
            ->andWhere('c.patient = :patientId')
            ->andWhere('m.type = :type')
            ->andWhere('c.valide = :valide')
            ->setParameter('patientId', $patientId)
            ->setParameter('type', $type)
            ->setParameter('valide', true)
            ->orderBy('c.dateDebut', 'DESC')
            ->getQuery()
            ->getResult();
    }
}


