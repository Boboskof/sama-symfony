<?php

namespace App\Repository;

use App\Entity\Patient;
use App\Entity\RendezVous;
use App\Enum\StatutRendezVous;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\Tools\Pagination\Paginator;
use Doctrine\Persistence\ManagerRegistry;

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
            ->setParameter('patient', $patient)
            ->setParameter('now', new \DateTime())
            ->setParameter('statuts', [
                StatutRendezVous::PLANIFIE,
                StatutRendezVous::CONFIRME,
                StatutRendezVous::ANNULE,
                StatutRendezVous::ABSENT,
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
            ->setParameter('startOfDay', $startOfDay)
            ->setParameter('endOfDay', $endOfDay)
            ->setParameter('statut', StatutRendezVous::PLANIFIE)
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
            ->setParameter('startOfWeek', $startOfWeek)
            ->setParameter('endOfWeek', $endOfWeek)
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
            ->setParameter('patient', $patient)
            ->setParameter('startAt', $startAt)
            ->setParameter('endAt', $endAt)
            ->setParameter('statut', StatutRendezVous::PLANIFIE);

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
        ?\App\Entity\Medecin $medecin,
        \DateTimeInterface $startAt,
        \DateTimeInterface $endAt,
        ?RendezVous $excludeRendezVous = null
    ): array {
        $qb = $this->createQueryBuilder('rv')
            ->where('rv.statut = :statut')
            ->andWhere('(rv.startAt < :endAt AND rv.endAt > :startAt)')
            ->setParameter('startAt', $startAt)
            ->setParameter('endAt', $endAt)
            ->setParameter('statut', StatutRendezVous::PLANIFIE);

        // Filtrer par médecin si spécifié
        if ($medecin) {
            $qb->andWhere('rv.medecin = :medecin')
               ->setParameter('medecin', $medecin);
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
            ->setParameter('dateDebut', $dateDebut)
            ->setParameter('dateFin', $dateFin)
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
            ->setParameter('now', $now)
            ->setParameter('reminderTime', $reminderTime)
            ->setParameter('statut', StatutRendezVous::PLANIFIE)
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
            ->addSelect('p')
            ->leftJoin('r.medecin', 'm')
            ->addSelect('m');

        // Recherche sur les champs principaux (seulement si query non vide)
        if (!empty($query)) {
            $qb->where('(
                LOWER(p.nom) LIKE :query OR 
                LOWER(p.prenom) LIKE :query OR 
                LOWER(r.motif) LIKE :query OR
                LOWER(r.lieu) LIKE :query
            )')
            ->setParameter('query', '%' . strtolower($query) . '%');
        } else {
            // Si query vide, commencer avec WHERE 1=1 pour permettre les andWhere
            $qb->where('1=1');
        }

        // Appliquer les filtres supplémentaires
        // Support des filtres startAt['after'] et startAt['before'] de PlanningService
        if (!empty($filters['startAt']['after'])) {
            $qb->andWhere('r.startAt >= :date_from')
                ->setParameter('date_from', new \DateTime($filters['startAt']['after']));
        } elseif (!empty($filters['date_from'])) {
            $qb->andWhere('r.startAt >= :date_from')
                ->setParameter('date_from', new \DateTime($filters['date_from']));
        }

        if (!empty($filters['startAt']['before'])) {
            $qb->andWhere('r.startAt <= :date_to')
                ->setParameter('date_to', new \DateTime($filters['startAt']['before']));
        } elseif (!empty($filters['date_to'])) {
            $qb->andWhere('r.startAt <= :date_to')
                ->setParameter('date_to', new \DateTime($filters['date_to']));
        }

        if (!empty($filters['statut'])) {
            $qb->andWhere('r.statut = :statut')
                ->setParameter('statut', $filters['statut']);
        }

        // Filtrer par patient
        if (!empty($filters['patient.id'])) {
            $qb->andWhere('r.patient = :patient_id')
                ->setParameter('patient_id', $filters['patient.id']);
        }

        // Filtrer par médecin (praticien)
        if (!empty($filters['medecin.nom'])) {
            $qb->andWhere('m.nom LIKE :medecin_nom')
                ->setParameter('medecin_nom', '%' . $filters['medecin.nom'] . '%');
        }

        // Filtrer par créateur (pour les stagiaires)
        if (!empty($filters['createdBy.id'])) {
            $qb->andWhere('r.createdBy = :created_by')
                ->setParameter('created_by', $filters['createdBy.id']);
        }

        // Trier par date croissante pour afficher les rendez-vous les plus proches en premier
        // Si on filtre les rendez-vous passés (startAt < NOW), trier en DESC pour avoir les plus récents en premier
        if (!empty($filters['startAt']['before'])) {
            try {
                $beforeDate = new \DateTime($filters['startAt']['before']);
                $now = new \DateTime();
                // Si la date "before" est aujourd'hui ou avant, c'est pour les rendez-vous passés
                if ($beforeDate <= $now) {
                    $qb->orderBy('r.startAt', 'DESC'); // Plus récents en premier pour les passés
                } else {
                    $qb->orderBy('r.startAt', 'ASC');
                }
            } catch (\Exception $e) {
                // En cas d'erreur de parsing, utiliser le tri par défaut
                $qb->orderBy('r.startAt', 'ASC');
            }
        } else {
            $qb->orderBy('r.startAt', 'ASC');
        }
        
        $qb->setMaxResults($limit)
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
        if (!empty($query)) {
            $qb->where('(
                LOWER(p.nom) LIKE :query OR 
                LOWER(p.prenom) LIKE :query OR 
                LOWER(r.motif) LIKE :query OR
                LOWER(r.lieu) LIKE :query
            )')
            ->setParameter('query', '%' . strtolower($query) . '%');
        } else {
            $qb->where('1=1');
        }

        // Appliquer les mêmes filtres
        // Support des filtres startAt['after'] et startAt['before'] de PlanningService
        if (!empty($filters['startAt']['after'])) {
            $qb->andWhere('r.startAt >= :date_from')
                ->setParameter('date_from', new \DateTime($filters['startAt']['after']));
        } elseif (!empty($filters['date_from'])) {
            $qb->andWhere('r.startAt >= :date_from')
                ->setParameter('date_from', new \DateTime($filters['date_from']));
        }

        if (!empty($filters['startAt']['before'])) {
            $qb->andWhere('r.startAt <= :date_to')
                ->setParameter('date_to', new \DateTime($filters['startAt']['before']));
        } elseif (!empty($filters['date_to'])) {
            $qb->andWhere('r.startAt <= :date_to')
                ->setParameter('date_to', new \DateTime($filters['date_to']));
        }

        if (!empty($filters['statut'])) {
            $qb->andWhere('r.statut = :statut')
                ->setParameter('statut', $filters['statut']);
        }

        // Filtrer par patient
        if (!empty($filters['patient.id'])) {
            $qb->andWhere('r.patient = :patient_id')
                ->setParameter('patient_id', $filters['patient.id']);
        }

        // Filtrer par créateur (pour les stagiaires)
        if (!empty($filters['createdBy.id'])) {
            $qb->andWhere('r.createdBy = :created_by')
                ->setParameter('created_by', $filters['createdBy.id']);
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
            ->orderBy('r.startAt', 'ASC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    /**
     * Rendez-vous créés par des utilisateurs ayant un primaryRole donné (ex: ROLE_STAGIAIRE), paginés.
     *
     * @return array{items: RendezVous[], total: int}
     */
    public function findByCreatorsPrimaryRole(string $primaryRole, int $page = 1, int $perPage = 25): array
    {
        $page = max(1, $page);
        $perPage = max(1, min(100, $perPage));
        $offset = ($page - 1) * $perPage;

        $qb = $this->createQueryBuilder('r')
            ->leftJoin('r.createdBy', 'u')
            ->leftJoin('r.patient', 'p')
            ->addSelect('u', 'p')
            ->andWhere('u.primaryRole = :role')
            ->setParameter('role', $primaryRole)
            ->orderBy('r.startAt', 'ASC')
            ->setFirstResult($offset)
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

    /**
     * Trouver les rendez-vous d'un médecin dans une période donnée
     *
     * @param string $medecinId UUID du médecin
     * @param \DateTimeInterface $from Date de début incluse
     * @param \DateTimeInterface $to Date de fin exclue
     * @param array|null $statuts Liste de statuts optionnelle
     *
     * @return RendezVous[]
     */
    public function findByMedecinAndPeriod(
        \App\Entity\Medecin $medecin,
        \DateTimeInterface $from,
        \DateTimeInterface $to,
        ?array $statuts = null
    ): array {
        $qb = $this->createQueryBuilder('r')
            ->leftJoin('r.patient', 'p')->addSelect('p')
            ->leftJoin('r.medecin', 'm')->addSelect('m')
            ->where('r.medecin = :medecin')
            ->andWhere('r.startAt >= :from')
            ->andWhere('r.startAt < :to')
            ->setParameter('medecin', $medecin)
            ->setParameter('from', $from)
            ->setParameter('to', $to)
            ->orderBy('r.startAt', 'ASC');

        if ($statuts && count($statuts) > 0) {
            $qb->andWhere('r.statut IN (:statuts)')->setParameter('statuts', $statuts);
        }

        return $qb->getQuery()->getResult();
    }
}
