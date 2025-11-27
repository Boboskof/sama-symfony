<?php

namespace App\Controller;

use App\Entity\User;
use App\Repository\CommunicationRepository;
use App\Repository\PatientRepository;
use App\Repository\RendezVousRepository;
use App\Repository\StagiaireNoteRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/api/formateur')]
#[IsGranted('ROLE_USER')]
class FormateurController extends AbstractController
{
    #[Route('/dashboard', name: 'app_formateur_dashboard', methods: ['GET'])]
    public function dashboard(EntityManagerInterface $em): JsonResponse
    {
        $conn = $em->getConnection();

        // Totaux simples
        $totalStagiaires = (int) $em->createQuery('SELECT COUNT(u.id) FROM App\\Entity\\User u WHERE u.primaryRole = :role')
            ->setParameter('role', 'ROLE_STAGIAIRE')
            ->getSingleScalarResult();

        $totalPatients = (int) $em->createQuery('SELECT COUNT(p.id) FROM App\\Entity\\Patient p')
            ->getSingleScalarResult();

        $totalActions = (int) $em->createQuery('SELECT COUNT(a.id) FROM App\\Entity\\AuditLog a')
            ->getSingleScalarResult();

        // Activité aujourd'hui
        $startOfDay = (new \DateTimeImmutable('today'))->setTime(0, 0);
        $endOfDay = (new \DateTimeImmutable('today'))->setTime(23, 59, 59);
        $activiteAujourdhui = (int) $em->createQuery('SELECT COUNT(a.id) FROM App\\Entity\\AuditLog a WHERE a.createdAt BETWEEN :start AND :end')
            ->setParameter('start', $startOfDay)
            ->setParameter('end', $endOfDay)
            ->getSingleScalarResult();

        // Top stagiaires par nb d'actions récentes (7 jours)
        $since = (new \DateTimeImmutable('now'))->modify('-7 days');
        $topRows = $em->createQuery('SELECT u.id AS id, u.prenom AS prenom, u.nom AS nom, u.email AS email, COUNT(a.id) AS nbActions, MAX(a.createdAt) AS lastAt
                                      FROM App\\Entity\\AuditLog a
                                      JOIN a.user u
                                      WHERE u.primaryRole = :role AND a.createdAt >= :since
                                      GROUP BY u.id, u.prenom, u.nom, u.email
                                      ORDER BY nbActions DESC')
            ->setParameter('role', 'ROLE_STAGIAIRE')
            ->setParameter('since', $since)
            ->setMaxResults(5)
            ->getArrayResult();

        $topStagiaires = array_map(fn ($r) => [
            'stagiaire' => [
                'id' => $r['id'],
                'prenom' => (string) $r['prenom'],
                'nom' => (string) $r['nom'],
                'email' => (string) $r['email'],
            ],
            'nbActions' => (int) $r['nbActions'],
            'derniereActivite' => $r['lastAt'] instanceof \DateTimeInterface ? $r['lastAt']->format(\DateTimeInterface::ATOM) : null,
            'progression' => 0,
        ], $topRows);

        // Evolution activité sur 7 jours (counts par jour)
        $evolutionActivite = [];
        for ($i = 6; $i >= 0; $i--) {
            $dayStart = (new \DateTimeImmutable('today'))->modify("-{$i} days");
            $dayEnd = $dayStart->setTime(23, 59, 59);
            $count = (int) $em->createQuery('SELECT COUNT(a.id) FROM App\\Entity\\AuditLog a WHERE a.createdAt BETWEEN :s AND :e')
                ->setParameter('s', $dayStart)
                ->setParameter('e', $dayEnd)
                ->getSingleScalarResult();
            $evolutionActivite[] = [
                'date' => $dayStart->format('Y-m-d'),
                'valeur' => $count,
            ];
        }

        // Répartition actions (top 3)
        $rawRepartition = $em->createQuery('SELECT a.action AS label, COUNT(a.id) AS valeur
                                             FROM App\\Entity\\AuditLog a
                                             GROUP BY a.action
                                             ORDER BY valeur DESC')
            ->setMaxResults(3)
            ->getArrayResult();
        $palette = ['#10b981', '#3b82f6', '#ef4444'];
        $repartitionActions = [];
        foreach ($rawRepartition as $idx => $row) {
            $repartitionActions[] = [
                'label' => (string) $row['label'],
                'valeur' => (int) $row['valeur'],
                'couleur' => $palette[$idx % count($palette)],
            ];
        }

        return $this->json([
            'totalStagiaires' => $totalStagiaires,
            'totalPatients' => $totalPatients,
            'totalActions' => $totalActions,
            'activiteAujourdhui' => $activiteAujourdhui,
            'topStagiaires' => $topStagiaires,
            'alertes' => [],
            'evolutionActivite' => $evolutionActivite,
            'repartitionActions' => $repartitionActions,
        ]);
    }

    #[Route('/patients', name: 'app_formateur_patients', methods: ['GET'])]
    public function patients(Request $request, PatientRepository $patientRepository): JsonResponse
    {
        $page = max(1, (int) $request->query->get('page', 1));
        $perPage = max(1, min(100, (int) $request->query->get('per_page', 25)));

        $search = $request->query->get('search', '');
        $dateFrom = $request->query->get('date_from');
        $dateTo = $request->query->get('date_to');

        $result = $patientRepository->searchByCreatorsPrimaryRole(
            'ROLE_STAGIAIRE',
            $search,
            $dateFrom,
            $dateTo,
            $page,
            $perPage
        );

        $items = array_map(function ($p) {
            return [
                'id' => $p->getId(),
                'prenom' => $p->getPrenom(),
                'nom' => $p->getNom(),
                'genre' => $p->getGenre()?->value,
                'email' => $p->getEmail(),
                'telephone' => $p->getTelephone(),
                'dateNaissance' => $p->getDateNaissance()?->format('Y-m-d'),
                'ville' => $p->getVille(),
                'statut' => $p->getStatut()?->value,
                'statutLabel' => $p->getStatut()?->label(),
                'created_at' => $p->getCreatedAt()?->format('Y-m-d H:i:s'),
                'createdAt' => $p->getCreatedAt()?->format('Y-m-d H:i:s'),
                'createdBy' => $p->getCreatedBy() ? [
                    'id' => $p->getCreatedBy()->getId(),
                    'email' => $p->getCreatedBy()->getEmail(),
                    'nom' => $p->getCreatedBy()->getNom(),
                    'prenom' => $p->getCreatedBy()->getPrenom(),
                ] : null,
            ];
        }, $result['items']);

        return $this->json([
            'data' => $items,
            'pagination' => [
                'page' => $page,
                'limit' => $perPage,
                'total' => $result['total'],
                'pages' => (int) ceil($result['total'] / $perPage),
            ],
        ]);
    }

    #[Route('/rendez-vous', name: 'app_formateur_rendez_vous', methods: ['GET'])]
    public function rendezVous(Request $request, RendezVousRepository $rendezVousRepository): JsonResponse
    {
        $page = max(1, (int) $request->query->get('page', 1));
        $perPage = max(1, min(100, (int) $request->query->get('per_page', 25)));

        $result = $rendezVousRepository->findByCreatorsPrimaryRole('ROLE_STAGIAIRE', $page, $perPage);

        $items = array_map(function ($r) {
            return [
                'id' => $r->getId(),
                'start_at' => $r->getStartAt()?->format('Y-m-d H:i:s'),
                'end_at' => $r->getEndAt()?->format('Y-m-d H:i:s'),
                'statut' => $r->getStatut()?->value,
                'motif' => $r->getMotif(),
                'lieu' => $r->getLieu(),
                'created_at' => $r->getCreatedAt()?->format('Y-m-d H:i:s'),
                'created_by' => $r->getCreatedBy() ? [
                    'id' => $r->getCreatedBy()->getId(),
                    'email' => $r->getCreatedBy()->getEmail(),
                    'nom' => $r->getCreatedBy()->getNom(),
                    'prenom' => $r->getCreatedBy()->getPrenom(),
                ] : null,
                'patient' => $r->getPatient() ? [
                    'id' => $r->getPatient()->getId(),
                    'nom' => $r->getPatient()->getNom(),
                    'prenom' => $r->getPatient()->getPrenom(),
                    'genre' => $r->getPatient()->getGenre()->value,
                ] : null,
            ];
        }, $result['items']);

        return $this->json([
            'data' => $items,
            'pagination' => [
                'page' => $page,
                'per_page' => $perPage,
                'total' => $result['total'],
            ],
        ]);
    }

    #[Route('/communications', name: 'app_formateur_communications', methods: ['GET'])]
    public function communications(Request $request, CommunicationRepository $communicationRepository): JsonResponse
    {
        $page = max(1, (int) $request->query->get('page', 1));
        $perPage = max(1, min(100, (int) $request->query->get('per_page', 25)));

        $result = $communicationRepository->findByCreatorsPrimaryRole('ROLE_STAGIAIRE', $page, $perPage);

        $items = array_map(function ($c) {
            return [
                'id' => $c->getId(),
                'type' => $c->getType()?->value,
                'canal' => $c->getCanal()?->value,
                'statut' => $c->getStatut()?->value,
                'sujet' => $c->getSujet(),
                'to_email' => $c->getToEmail(),
                'to_phone' => $c->getToPhone(),
                'created_at' => $c->getCreatedAt()?->format('Y-m-d H:i:s'),
                'sent_at' => $c->getSentAt()?->format('Y-m-d H:i:s'),
                'patient' => $c->getPatient() ? [
                    'id' => $c->getPatient()->getId(),
                    'nom' => $c->getPatient()->getNom(),
                    'prenom' => $c->getPatient()->getPrenom(),
                    'genre' => $c->getPatient()->getGenre()->value,
                ] : null,
            ];
        }, $result['items']);

        return $this->json([
            'data' => $items,
            'pagination' => [
                'page' => $page,
                'per_page' => $perPage,
                'total' => $result['total'],
            ],
        ]);
    }

    #[Route('/stagiaire/{id}/stats', name: 'app_formateur_stagiaire_stats', methods: ['GET'])]
    public function stagiaireStats(string $id, EntityManagerInterface $em): JsonResponse
    {
        if (!$this->isGranted('ROLE_FORMATEUR') && !$this->isGranted('ROLE_ADMIN')) {
            return $this->json(['error' => 'Accès refusé'], 403);
        }

        $conn = $em->getConnection();

        $patients = (int) $em->createQuery('SELECT COUNT(p.id) FROM App\\Entity\\Patient p JOIN p.createdBy u WHERE u.id = :uid')
            ->setParameter('uid', $id)
            ->getSingleScalarResult();

        $documents = (int) $em->createQuery('SELECT COUNT(d.id) FROM App\\Entity\\Document d JOIN d.uploadedBy u WHERE u.id = :uid')
            ->setParameter('uid', $id)
            ->getSingleScalarResult();

        $communications = (int) $em->createQuery('SELECT COUNT(c.id) FROM App\\Entity\\Communication c JOIN c.createdBy u WHERE u.id = :uid')
            ->setParameter('uid', $id)
            ->getSingleScalarResult();

        $recentAudit = $em->createQuery('SELECT a FROM App\\Entity\\AuditLog a JOIN a.user u WHERE u.id = :uid ORDER BY a.createdAt DESC')
            ->setParameter('uid', $id)
            ->setMaxResults(10)
            ->getResult();

        $recent = array_map(function ($a) {
            return [
                'id' => (string) $a->getId(),
                'action' => $a->getAction(),
                'entityType' => $a->getEntityType(),
                'entityId' => $a->getEntityId(),
                'createdAt' => $a->getCreatedAt()->format(\DateTimeInterface::ATOM),
                'message' => method_exists($a, 'getMessage') ? $a->getMessage() : null,
            ];
        }, $recentAudit);

        return $this->json([
            'patients_created' => $patients,
            'documents_uploaded' => $documents,
            'communications_created' => $communications,
            'recent_audit' => $recent,
        ]);
    }
}
