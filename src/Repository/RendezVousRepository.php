<?php

namespace App\Repository;

use App\Entity\RendezVous;
use App\Entity\Patient;
use App\Enum\StatutRendezVous;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Doctrine\ORM\Tools\Pagination\Paginator;

/**
 * @extends ServiceEntityRepository<RendezVous>
 */
class RendezVousRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, RendezVous::class);
    }

    public function save(RendezVous $entity, bool $flush = false): void
    {
        $this->getEntityManager()->persist($entity);
        if ($flush) {
            $this->getEntityManager()->flush();
        }
    }

    public function remove(RendezVous $entity, bool $flush = false): void
    {
        $this->getEntityManager()->remove($entity);
        if ($flush) {
            $this->getEntityManager()->flush();
        }
    }

    /**
     * Recherche des rendez-vous avec filtres
     */
    public function searchRendezVous(
        ?\DateTimeInterface $dateDebut = null,
        ?\DateTimeInterface $dateFin = null,
        ?Patient $patient = null,
        ?string $praticien = null,
        ?StatutRendezVous $statut = null,
        int $page = 1,
        int $perPage = 25
    ): array {
        $page = max(1, $page);
        $perPage = max(1, min(100, $perPage));
        $offset = ($page - 1) * $perPage;

        $qb = $this->createQueryBuilder('rv')
            ->leftJoin('rv.patient', 'p')
            ->addSelect('p')
            ->orderBy('rv.startAt', 'ASC');

        if ($dateDebut) {
            $qb->andWhere('rv.startAt >= :dateDebut')
               ->setParameter('dateDebut', $dateDebut);
        }

        if ($dateFin) {
            $qb->andWhere('rv.startAt <= :dateFin')
               ->setParameter('dateFin', $dateFin);
        }

        if ($patient) {
            $qb->andWhere('rv.patient = :patient')
               ->setParameter('patient', $patient);
        }

        if ($praticien) {
            $qb->andWhere('rv.medecin IS NULL AND :praticien IS NOT NULL')
               ->setParameter('praticien', $praticien);
        }

        if ($statut) {
            $qb->andWhere('rv.statut = :statut')
               ->setParameter('statut', $statut);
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
     * Rendez-vous à venir pour un patient
     */
    public function findUpcomingForPatient(Patient $patient, int $limit = 10): array
    {
        return $this->createQueryBuilder('rv')
            ->where('rv.patient = :patient')
            ->andWhere('rv.startAt > :now')
            ->andWhere('rv.statut IN (:statuts)')
            ->setParameters([
                'patient' => $patient,
                'now' => new \DateTime(),
                'statuts' => [StatutRendezVous::PLANIFIE]
            ])
            ->orderBy('rv.startAt', 'ASC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    /**
     * Rendez-vous du jour
     */
    public function findToday(): array
    {
        $startOfDay = new \DateTime();
        $startOfDay->setTime(0, 0, 0);
        
        $endOfDay = new \DateTime();
        $endOfDay->setTime(23, 59, 59);

        return $this->createQueryBuilder('rv')
            ->leftJoin('rv.patient', 'p')
            ->addSelect('p')
            ->where('rv.startAt BETWEEN :startOfDay AND :endOfDay')
            ->andWhere('rv.statut = :statut')
            ->setParameters([
                'startOfDay' => $startOfDay,
                'endOfDay' => $endOfDay,
                'statut' => StatutRendezVous::PLANIFIE
            ])
            ->orderBy('rv.startAt', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Rendez-vous par semaine
     */
    public function findWeek(\DateTimeInterface $date): array
    {
        $startOfWeek = clone $date;
        $startOfWeek->modify('monday this week')->setTime(0, 0, 0);
        
        $endOfWeek = clone $date;
        $endOfWeek->modify('sunday this week')->setTime(23, 59, 59);

        return $this->createQueryBuilder('rv')
            ->leftJoin('rv.patient', 'p')
            ->addSelect('p')
            ->where('rv.startAt BETWEEN :startOfWeek AND :endOfWeek')
            ->setParameters([
                'startOfWeek' => $startOfWeek,
                'endOfWeek' => $endOfWeek
            ])
            ->orderBy('rv.startAt', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Vérifier les conflits de créneaux pour un patient
     */
    public function findConflictsForPatient(
        Patient $patient,
        \DateTimeInterface $startAt,
        \DateTimeInterface $endAt,
        ?RendezVous $excludeRendezVous = null
    ): array {
        $qb = $this->createQueryBuilder('rv')
            ->where('rv.patient = :patient')
            ->andWhere('rv.statut = :statut')
            ->andWhere('(rv.startAt < :endAt AND rv.endAt > :startAt)')
            ->setParameters([
                'patient' => $patient,
                'startAt' => $startAt,
                'endAt' => $endAt,
                'statut' => StatutRendezVous::PLANIFIE
            ]);

        if ($excludeRendezVous) {
            $qb->andWhere('rv.id != :excludeId')
               ->setParameter('excludeId', $excludeRendezVous->getId());
        }

        return $qb->getQuery()->getResult();
    }

    /**
     * Vérifier les conflits de créneaux pour un praticien
     */
    public function findConflictsForPractitioner(
        ?string $praticien,
        \DateTimeInterface $startAt,
        \DateTimeInterface $endAt,
        ?RendezVous $excludeRendezVous = null
    ): array {
        $qb = $this->createQueryBuilder('rv')
            ->where('rv.statut = :statut')
            ->andWhere('(rv.startAt < :endAt AND rv.endAt > :startAt)')
            ->setParameters([
                'startAt' => $startAt,
                'endAt' => $endAt,
                'statut' => StatutRendezVous::PLANIFIE
            ]);

        if ($praticien) {
            $qb->andWhere('rv.medecin IS NULL AND :praticien IS NOT NULL')
               ->setParameter('praticien', $praticien);
        }

        if ($excludeRendezVous) {
            $qb->andWhere('rv.id != :excludeId')
               ->setParameter('excludeId', $excludeRendezVous->getId());
        }

        return $qb->getQuery()->getResult();
    }

    /**
     * Statistiques des rendez-vous
     */
    public function getStatistics(\DateTimeInterface $dateDebut, \DateTimeInterface $dateFin): array
    {
        $qb = $this->createQueryBuilder('rv')
            ->select([
                'rv.statut',
                'COUNT(rv.id) as count',
                'AVG(TIMESTAMPDIFF(MINUTE, rv.startAt, rv.endAt)) as avg_duration'
            ])
            ->where('rv.startAt BETWEEN :dateDebut AND :dateFin')
            ->setParameters([
                'dateDebut' => $dateDebut,
                'dateFin' => $dateFin
            ])
            ->groupBy('rv.statut');

        $results = $qb->getQuery()->getResult();

        $stats = [
            'total' => 0,
            'planifies' => 0,
            'termines' => 0,
            'annules' => 0,
            'avg_duration' => 0
        ];

        foreach ($results as $result) {
            $count = (int) $result['count'];
            $stats['total'] += $count;
            
            switch ($result['statut']) {
                case StatutRendezVous::PLANIFIE:
                    $stats['planifies'] = $count;
                    break;
                case StatutRendezVous::TERMINE:
                    $stats['termines'] = $count;
                    break;
                case StatutRendezVous::ANNULE:
                    $stats['annules'] = $count;
                    break;
            }
        }

        if (!empty($results)) {
            $stats['avg_duration'] = round(array_sum(array_column($results, 'avg_duration')) / count($results), 2);
        }

        return $stats;
    }

    /**
     * Rendez-vous avec rappels en attente
     */
    public function findPendingReminders(): array
    {
        $now = new \DateTime();
        $reminderTime = clone $now;
        $reminderTime->modify('+24 hours'); // Rappel 24h avant

        return $this->createQueryBuilder('rv')
            ->leftJoin('rv.patient', 'p')
            ->addSelect('p')
            ->where('rv.startAt BETWEEN :now AND :reminderTime')
            ->andWhere('rv.statut = :statut')
            ->andWhere('rv.reminderSent = false OR rv.reminderSent IS NULL')
            ->setParameters([
                'now' => $now,
                'reminderTime' => $reminderTime,
                'statut' => StatutRendezVous::PLANIFIE
            ])
            ->orderBy('rv.startAt', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Rechercher des rendez-vous avec une requête globale
     *
     * @param string $query Terme de recherche
     * @param array $filters Filtres optionnels
     * @param int $limit Limite des résultats
     * @param int $offset Offset pour pagination
     *
     * @return array Rendez-vous trouvés
     */
    public function search(string $query, array $filters = [], int $limit = 10, int $offset = 0): array
    {
        $qb = $this->createQueryBuilder('r')
            ->leftJoin('r.patient', 'p')
            ->addSelect('p');
        
        // Recherche sur les champs principaux
        $qb->where('(
            LOWER(p.nom) LIKE :query OR 
            LOWER(p.prenom) LIKE :query OR 
            LOWER(r.motif) LIKE :query OR
            LOWER(r.lieu) LIKE :query
        )')
        ->setParameter('query', '%' . strtolower($query) . '%');

        // Appliquer les filtres supplémentaires
        if (!empty($filters['date_from'])) {
            $qb->andWhere('r.startAt >= :date_from')
                ->setParameter('date_from', new \DateTime($filters['date_from']));
        }

        if (!empty($filters['date_to'])) {
            $qb->andWhere('r.startAt <= :date_to')
                ->setParameter('date_to', new \DateTime($filters['date_to']));
        }

        if (!empty($filters['statut'])) {
            $qb->andWhere('r.statut = :statut')
                ->setParameter('statut', $filters['statut']);
        }

        $qb->orderBy('r.startAt', 'DESC')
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
        $qb = $this->createQueryBuilder('r')
            ->select('COUNT(r.id)')
            ->leftJoin('r.patient', 'p');
        
        // Même logique de recherche que dans search()
        $qb->where('(
            LOWER(p.nom) LIKE :query OR 
            LOWER(p.prenom) LIKE :query OR 
            LOWER(r.motif) LIKE :query OR
            LOWER(r.lieu) LIKE :query
        )')
        ->setParameter('query', '%' . strtolower($query) . '%');

        // Appliquer les mêmes filtres
        if (!empty($filters['date_from'])) {
            $qb->andWhere('r.startAt >= :date_from')
                ->setParameter('date_from', new \DateTime($filters['date_from']));
        }

        if (!empty($filters['date_to'])) {
            $qb->andWhere('r.startAt <= :date_to')
                ->setParameter('date_to', new \DateTime($filters['date_to']));
        }

        if (!empty($filters['statut'])) {
            $qb->andWhere('r.statut = :statut')
                ->setParameter('statut', $filters['statut']);
        }

        return (int) $qb->getQuery()->getSingleScalarResult();
    }

    /**
     * Recherche rapide pour l'autocomplétion
     *
     * @param string $query Terme de recherche
     * @param int $limit Limite des résultats
     *
     * @return array Rendez-vous trouvés
     */
    public function quickSearch(string $query, int $limit = 5): array
    {
        return $this->createQueryBuilder('r')
            ->leftJoin('r.patient', 'p')
            ->addSelect('p')
            ->where('(
                LOWER(p.nom) LIKE :query OR 
                LOWER(p.prenom) LIKE :query OR
                LOWER(r.motif) LIKE :query
            )')
            ->setParameter('query', '%' . strtolower($query) . '%')
            ->orderBy('r.startAt', 'DESC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }
}