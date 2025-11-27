<?php

namespace App\Repository;

use App\Entity\Hospitalisation;
use App\Enum\StatutHospitalisation;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Hospitalisation>
 */
class HospitalisationRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Hospitalisation::class);
    }

    /**
     * Rechercher des hospitalisations par patient, statut et fenêtre temporelle
     *
     * @param string|null $patientId
     * @param StatutHospitalisation|null $statut
     * @param \DateTimeInterface|null $from
     * @param \DateTimeInterface|null $to
     * @param string|null $userId ID de l'utilisateur pour filtrer par créateur (pour les stagiaires)
     * @return Hospitalisation[]
     */
    public function search(?string $patientId, ?StatutHospitalisation $statut, ?\DateTimeInterface $from, ?\DateTimeInterface $to, ?string $userId = null): array
    {
        $qb = $this->createQueryBuilder('h')
            ->leftJoin('h.patient', 'p')
            ->addSelect('p')
            ->leftJoin('h.createdBy', 'u')
            ->addSelect('u')
            ->orderBy('h.plannedAdmissionDate', 'ASC');

        if ($patientId) {
            $qb->andWhere('p.id = :pid')->setParameter('pid', $patientId);
        }
        if ($statut) {
            $qb->andWhere('h.statut = :st')->setParameter('st', $statut);
        }
        if ($from) {
            $qb->andWhere('(h.plannedAdmissionDate >= :from OR h.admittedAt >= :from)')->setParameter('from', $from);
        }
        if ($to) {
            $qb->andWhere('(h.plannedDischargeDate <= :to OR h.dischargedAt <= :to)')->setParameter('to', $to);
        }
        // Filtrer par utilisateur créateur si fourni (pour les stagiaires)
        if ($userId) {
            $qb->andWhere('h.createdBy = :userId')->setParameter('userId', $userId);
        }

        return $qb->getQuery()->getResult();
    }

    /**
     * Vérifie s'il existe déjà une hospitalisation "active" pour le patient.
     * Active = statut in (PROPOSEE, PRE_ADMISSION, PLANIFIEE, ADMIS)
     *
     * @param string $patientId
     * @param string|null $excludeId  UUID d'une hospitalisation à exclure
     */
    public function hasActiveForPatient(string $patientId, ?string $excludeId = null): bool
    {
        $actives = [
            StatutHospitalisation::PROPOSEE->value,
            StatutHospitalisation::PRE_ADMISSION->value,
            StatutHospitalisation::PLANIFIEE->value,
            StatutHospitalisation::ADMIS->value,
        ];

        $qb = $this->createQueryBuilder('h')
            ->select('COUNT(h.id)')
            ->leftJoin('h.patient', 'p')
            ->andWhere('p.id = :pid')
            ->andWhere('h.statut IN (:actives)')
            ->setParameter('pid', $patientId)
            ->setParameter('actives', $actives);

        if ($excludeId) {
            $qb->andWhere('h.id <> :hid')->setParameter('hid', $excludeId);
        }

        return (int) $qb->getQuery()->getSingleScalarResult() > 0;
    }
}
