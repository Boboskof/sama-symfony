<?php

namespace App\Controller;

use App\Entity\Couverture;
use App\Entity\Patient;
use App\Entity\RendezVous;
use App\Repository\CommunicationRepository;
use App\Repository\CouvertureRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/api/status', name: 'api_status_')]
class StatusController extends AbstractController
{
    public function __construct(
        private CouvertureRepository $couvertureRepository,
        private CommunicationRepository $communicationRepository,
        private EntityManagerInterface $entityManager
    ) {
    }

    /**
     * Obtenir le statut des couvertures d'un patient
     */
    #[Route('/couvertures/patient/{patientId}', name: 'patient_couvertures', methods: ['GET'])]
    #[IsGranted('ROLE_STAGIAIRE')]
    public function getPatientCouvertureStatus(string $patientId): JsonResponse
    {
        $couvertures = $this->couvertureRepository->findBy(['patient' => $patientId]);

        $statusData = [];
        foreach ($couvertures as $couverture) {
            // Mise à jour automatique du statut
            $today = new \DateTime();
            $wasValid = $couverture->isValide();
            $newStatus = $this->calculateStatus($couverture, $today);

            if ($newStatus !== $wasValid) {
                $couverture->setValide($newStatus);
                $this->entityManager->persist($couverture);
            }

            $statusData[] = [
                'id' => $couverture->getId(),
                'mutuelle' => $couverture->getMutuelle()->getNom(),
                'numeroAdherent' => $couverture->getNumeroAdherent(),
                'dateDebut' => $couverture->getDateDebut()?->format('Y-m-d'),
                'dateFin' => $couverture->getDateFin()?->format('Y-m-d'),
                'valide' => $couverture->isValide(),
                'currentlyValid' => $couverture->isCurrentlyValid(),
                'statusText' => $couverture->getStatusText(),
                'isExpired' => $couverture->getDateFin() && $couverture->getDateFin() < new \DateTime(),
                'isFuture' => $couverture->getDateDebut() && $couverture->getDateDebut() > new \DateTime()
            ];
        }

        // Sauvegarder les changements
        $this->entityManager->flush();

        return $this->json([
            'patientId' => $patientId,
            'couvertures' => $statusData,
            'total' => count($statusData),
            'valides' => count(array_filter($statusData, fn ($c) => $c['currentlyValid'])),
            'expirees' => count(array_filter($statusData, fn ($c) => $c['isExpired'])),
            'futures' => count(array_filter($statusData, fn ($c) => $c['isFuture']))
        ]);
    }

    /**
     * Obtenir toutes les couvertures avec leur statut
     */
    #[Route('/couvertures', name: 'all_couvertures', methods: ['GET'])]
    #[IsGranted('ROLE_USER')]
    public function getAllCouvertureStatus(): JsonResponse
    {
        // Limiter l'assiette des stats pour les stagiaires à leurs propres patients
        $user = $this->getUser();
        if ($this->isGranted('ROLE_STAGIAIRE') && $user) {
            $couvertures = $this->entityManager->getRepository(Couverture::class)
                ->createQueryBuilder('c')
                ->leftJoin('c.patient', 'p')
                ->addSelect('p')
                ->andWhere('p.createdBy = :user')
                ->setParameter('user', $user)
                ->getQuery()
                ->getResult();
        } else {
            $couvertures = $this->couvertureRepository->findAll();
        }

        $statusData = [];
        foreach ($couvertures as $couverture) {
            $statusData[] = [
                'id' => $couverture->getId(),
                'patient' => [
                    'id' => $couverture->getPatient()->getId(),
                    'nom' => $couverture->getPatient()->getNom(),
                    'prenom' => $couverture->getPatient()->getPrenom(),
                    'genre' => $couverture->getPatient()->getGenre()->value
                ],
                'mutuelle' => $couverture->getMutuelle()->getNom(),
                'numeroAdherent' => $couverture->getNumeroAdherent(),
                'dateDebut' => $couverture->getDateDebut()?->format('Y-m-d'),
                'dateFin' => $couverture->getDateFin()?->format('Y-m-d'),
                'valide' => $couverture->isValide(),
                'currentlyValid' => $couverture->isCurrentlyValid(),
                'statusText' => $couverture->getStatusText(),
                'isExpired' => $couverture->getDateFin() && $couverture->getDateFin() < new \DateTime(),
                'isFuture' => $couverture->getDateDebut() && $couverture->getDateDebut() > new \DateTime()
            ];
        }

        // Compter les patients sans aucune couverture ("manquante")
        $qb = $this->entityManager->getRepository(Patient::class)
            ->createQueryBuilder('p')
            ->select('COUNT(p.id)')
            ->leftJoin('p.couvertures', 'c')
            ->andWhere('c.id IS NULL');
        if ($this->isGranted('ROLE_STAGIAIRE') && $user) {
            $qb->andWhere('p.createdBy = :user')->setParameter('user', $user);
        }
        $manquantes = (int) $qb->getQuery()->getSingleScalarResult();

        return $this->json([
            'couvertures' => $statusData,
            'total' => count($statusData),
            'valides' => count(array_filter($statusData, fn ($c) => $c['currentlyValid'])),
            'expirees' => count(array_filter($statusData, fn ($c) => $c['isExpired'])),
            'futures' => count(array_filter($statusData, fn ($c) => $c['isFuture'])),
            'manquantes' => $manquantes
        ]);
    }

    /**
     * Statistiques d'envoi de communications (filtrées par utilisateur si stagiaire)
     */
    #[Route('/communications', name: 'communications', methods: ['GET'])]
    #[IsGranted('ROLE_USER')]
    public function getCommunicationsStatus(): JsonResponse
    {
        $user = $this->getUser();
        $base = [];
        if ($this->isGranted('ROLE_STAGIAIRE') && $user && method_exists($user, 'getId')) {
            $base['created_by'] = (string) $user->getId();
        }

        $now = new \DateTimeImmutable();
        $startOfDay = new \DateTimeImmutable('today');

        $totalSent = $this->communicationRepository->countWithFilters($base + [
            'statut' => \App\Enum\StatutCommunication::ENVOYE->value,
        ]);

        $sentToday = $this->communicationRepository->countWithFilters($base + [
            'statut' => \App\Enum\StatutCommunication::ENVOYE->value,
            'date_from' => $startOfDay->format('Y-m-d 00:00:00'),
            'date_to' => $now->format('Y-m-d H:i:s'),
        ]);

        $failed = $this->communicationRepository->countWithFilters($base + [
            'statut' => \App\Enum\StatutCommunication::ECHEC->value,
        ]);

        return $this->json([
            'total_envoyees' => $totalSent,
            'envoyees_aujourdhui' => $sentToday,
            'echecs' => $failed,
        ]);
    }

    /**
     * Total de patients par stagiaire (ou total personnel si stagiaire)
     */
    #[Route('/stagiaires/patients', name: 'patients_per_stagiaire', methods: ['GET'])]
    #[IsGranted('ROLE_USER')]
    public function getPatientsPerStagiaire(): JsonResponse
    {
        $user = $this->getUser();

        $qb = $this->entityManager->getRepository(Patient::class)
            ->createQueryBuilder('p')
            ->leftJoin('p.createdBy', 'u')
            ->addSelect('u');

        if ($this->isGranted('ROLE_STAGIAIRE') && $user) {
            $qb->select('COUNT(p.id) as total')
               ->andWhere('u.id = :userId')
               ->setParameter('userId', method_exists($user, 'getId') ? $user->getId() : null);

            $total = (int) $qb->getQuery()->getSingleScalarResult();
            return $this->json([
                'me' => [
                    'user' => [
                        'id' => method_exists($user, 'getId') ? $user->getId() : null,
                        'email' => method_exists($user, 'getEmail') ? $user->getEmail() : null,
                        'nom' => method_exists($user, 'getNom') ? $user->getNom() : null,
                        'prenom' => method_exists($user, 'getPrenom') ? $user->getPrenom() : null,
                    ],
                    'total' => $total,
                ]
            ]);
        }

        $qb->select('u.id as user_id, u.email as email, u.nom as nom, u.prenom as prenom, COUNT(p.id) as total')
           ->groupBy('u.id')
           ->orderBy('u.nom', 'ASC')
           ->andWhere('u.primaryRole = :role')
           ->setParameter('role', 'ROLE_STAGIAIRE');

        $rows = $qb->getQuery()->getArrayResult();
        $items = array_map(fn ($r) => [
            'user' => [
                'id' => $r['user_id'],
                'email' => $r['email'],
                'nom' => $r['nom'],
                'prenom' => $r['prenom'],
            ],
            'total' => (int) $r['total'],
        ], $rows);

        return $this->json([
            'items' => $items,
            'total_stagiaires' => count($items),
        ]);
    }

    private function calculateStatus(Couverture $couverture, \DateTime $today): bool
    {
        // Si pas de date de début, considérer comme valide
        if (!$couverture->getDateDebut()) {
            return true;
        }

        // Si pas encore commencée, invalide
        if ($couverture->getDateDebut() > $today) {
            return false;
        }

        // Si pas de date de fin, considérer comme valide
        if (!$couverture->getDateFin()) {
            return true;
        }

        // Si expirée, invalide
        if ($couverture->getDateFin() < $today) {
            return false;
        }

        // Sinon, valide
        return true;
    }

    /**
     * Statistiques rendez-vous (sans "annulés")
     */
    #[Route('/rendez-vous', name: 'rdv_stats', methods: ['GET'])]
    #[IsGranted('ROLE_USER')]
    public function getRendezVousStats(): JsonResponse
    {
        try {
            $user = $this->getUser();
            $todayStart = new \DateTimeImmutable('today');
            $todayEnd = $todayStart->modify('+1 day');
            $in7 = $todayStart->modify('+7 days');

            $baseQB = fn () => $this->entityManager->getRepository(RendezVous::class)
                ->createQueryBuilder('r');

            $applyUser = function ($qb) use ($user) {
                if ($this->isGranted('ROLE_STAGIAIRE') && $user && method_exists($user, 'getId')) {
                    $qb->andWhere('r.createdBy = :userId')->setParameter('userId', $user->getId());
                }
                return $qb;
            };

            $countByStatus = function (\DateTimeInterface $from, \DateTimeInterface $to) use ($baseQB, $applyUser) {
                $qb = $applyUser($baseQB());
                $qb->select('r.statut as statut, COUNT(r.id) as total')
                   ->andWhere('r.startAt >= :from')
                   ->andWhere('r.startAt < :to')
                   ->setParameter('from', $from)
                   ->setParameter('to', $to)
                   ->groupBy('r.statut');
                $rows = $qb->getQuery()->getArrayResult();
                $map = [ 'PLANIFIE' => 0, 'CONFIRME' => 0, 'ABSENT' => 0 ];
                foreach ($rows as $r) {
                    $key = is_object($r['statut']) ? $r['statut']->value : (string) $r['statut'];
                    if (isset($map[$key])) {
                        $map[$key] = (int) $r['total'];
                    }
                }
                return [
                    'total' => array_sum($map),
                    'planifies' => $map['PLANIFIE'],
                    'confirmes' => $map['CONFIRME'],
                    'absents' => $map['ABSENT'],
                ];
            };

            $today = $countByStatus($todayStart, $todayEnd);
            $upcoming = $countByStatus($todayStart, $in7);

            $qbTotal = $applyUser($baseQB());
            $qbTotal->select('r.statut as statut, COUNT(r.id) as total')->groupBy('r.statut');
            $rows = $qbTotal->getQuery()->getArrayResult();
            $totaux = [ 'PLANIFIE' => 0, 'CONFIRME' => 0, 'ABSENT' => 0 ];
            foreach ($rows as $r) {
                $key = is_object($r['statut']) ? $r['statut']->value : (string) $r['statut'];
                if (isset($totaux[$key])) {
                    $totaux[$key] = (int) $r['total'];
                }
            }

            return $this->json([
                'today' => $today,
                'upcoming_7d' => $upcoming,
                'total_par_statut' => $totaux,
            ]);
        } catch (\Exception $e) {
            return $this->json([
                'error' => 'Erreur lors de la récupération des statistiques',
                'message' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Alertes couvertures: manquantes et expirées
     */
    #[Route('/couvertures/alerts', name: 'couvertures_alerts', methods: ['GET'])]
    #[IsGranted('ROLE_USER')]
    public function getCouvertureAlerts(): JsonResponse
    {
        $user = $this->getUser();
        $now = new \DateTime();

        // Patients sans aucune couverture
        $qbMissing = $this->entityManager->getRepository(Patient::class)
            ->createQueryBuilder('p')
            ->leftJoin('p.couvertures', 'c')
            ->andWhere('c.id IS NULL')
            ->orderBy('p.nom', 'ASC');
        if ($this->isGranted('ROLE_STAGIAIRE') && $user) {
            $qbMissing->andWhere('p.createdBy = :user')->setParameter('user', $user);
        }
        $missingPatients = $qbMissing->getQuery()->getResult();

        $manquantes = array_map(function (Patient $p) {
            return [
                'patient' => [
                    'id' => $p->getId(),
                    'nom' => $p->getNom(),
                    'prenom' => $p->getPrenom(),
                    'genre' => $p->getGenre()->value,
                ]
            ];
        }, $missingPatients);

        // Couvertures expirées
        $qbExpired = $this->entityManager->getRepository(Couverture::class)
            ->createQueryBuilder('c')
            ->leftJoin('c.patient', 'p')
            ->addSelect('p')
            ->andWhere('c.dateFin IS NOT NULL')
            ->andWhere('c.dateFin < :now')
            ->setParameter('now', $now)
            ->orderBy('p.nom', 'ASC');
        if ($this->isGranted('ROLE_STAGIAIRE') && $user) {
            $qbExpired->andWhere('p.createdBy = :user')->setParameter('user', $user);
        }
        $expired = $qbExpired->getQuery()->getResult();

        $expirees = array_map(function (Couverture $c) {
            return [
                'patient' => [
                    'id' => $c->getPatient()->getId(),
                    'nom' => $c->getPatient()->getNom(),
                    'prenom' => $c->getPatient()->getPrenom(),
                    'genre' => $c->getPatient()->getGenre()->value,
                ],
                'mutuelle' => $c->getMutuelle()->getNom(),
                'numeroAdherent' => $c->getNumeroAdherent(),
                'dateFin' => $c->getDateFin()?->format('Y-m-d')
            ];
        }, $expired);

        return $this->json([
            'manquantes' => $manquantes,
            'expirees' => $expirees,
        ]);
    }
}
