<?php

namespace App\Controller;

use App\Entity\User;
use App\Repository\HospitalisationRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Contrôleur optimisé pour la liste des hospitalisations
 * Charge uniquement les données essentielles pour éviter les timeouts
 */
#[Route('/api/hospitalisations/list', name: 'hospitalisation_list_optimized', methods: ['GET'], priority: 10)]
#[IsGranted('ROLE_USER')]
class HospitalisationListController extends AbstractController
{
    public function __construct(
        private HospitalisationRepository $hospitalisationRepository,
        private Security $security
    ) {
    }

    public function __invoke(Request $request): JsonResponse
    {
        $page = max(1, (int) $request->query->get('page', 1));
        $limit = min(50, max(1, (int) $request->query->get('limit', 10)));
        $offset = ($page - 1) * $limit;

        // Récupérer l'utilisateur connecté
        $currentUser = $this->security->getUser();
        
        // OPTIMISATION: Requête avec JOIN pour éviter N+1
        $qb = $this->hospitalisationRepository->createQueryBuilder('h')
            ->leftJoin('h.patient', 'p')
            ->addSelect('p') // Charger le patient en une seule requête
            ->leftJoin('h.createdBy', 'u')
            ->addSelect('u') // Charger le créateur en une seule requête
            ->orderBy('h.createdAt', 'DESC');
        
        // Filtrer par utilisateur connecté si c'est un stagiaire
        if ($currentUser instanceof User && $currentUser->isStagiaire()) {
            $qb->andWhere('h.createdBy = :user')
               ->setParameter('user', $currentUser);
        }
        
        $qb->setFirstResult($offset)
           ->setMaxResults($limit);

        $hospitalisations = $qb->getQuery()->getResult();

        // OPTIMISATION: Sérialisation manuelle avec seulement les champs essentiels
        $data = array_map(function ($h) {
            $patient = $h->getPatient();
            $createdBy = $h->getCreatedBy();
            
            return [
                'id' => (string) $h->getId(),
                'statut' => $h->getStatut()->value,
                'uniteService' => $h->getUniteService(),
                'plannedAdmissionDate' => $h->getPlannedAdmissionDate()?->format('Y-m-d\TH:i:sP'),
                'plannedDischargeDate' => $h->getPlannedDischargeDate()?->format('Y-m-d\TH:i:sP'),
                'admittedAt' => $h->getAdmittedAt()?->format('Y-m-d\TH:i:sP'),
                'dischargedAt' => $h->getDischargedAt()?->format('Y-m-d\TH:i:sP'),
                'createdAt' => $h->getCreatedAt()->format('Y-m-d\TH:i:sP'),
                // OPTIMISATION: Seulement les champs essentiels du patient
                'patient' => $patient ? [
                    'id' => (string) $patient->getId(),
                    'nom' => $patient->getNom(),
                    'prenom' => $patient->getPrenom(),
                    'nomComplet' => trim(($patient->getNom() ?? '') . ' ' . ($patient->getPrenom() ?? '')),
                    'genre' => $patient->getGenre()->value,
                ] : null,
                // OPTIMISATION: Seulement les champs essentiels du créateur
                'createdBy' => $createdBy ? [
                    'id' => (string) $createdBy->getId(),
                    'nom' => $createdBy->getNom(),
                    'prenom' => $createdBy->getPrenom(),
                ] : null,
            ];
        }, $hospitalisations);

        // Compter le total (sans pagination pour la performance)
        $countQb = $this->hospitalisationRepository->createQueryBuilder('h')
            ->select('COUNT(h.id)');
        
        // Appliquer le même filtre pour le comptage
        if ($currentUser instanceof User && $currentUser->isStagiaire()) {
            $countQb->andWhere('h.createdBy = :user')
                    ->setParameter('user', $currentUser);
        }
        
        $total = $countQb->getQuery()->getSingleScalarResult();

        return $this->json([
            'hydra:member' => $data,
            'hydra:totalItems' => (int) $total,
            'hydra:view' => [
                'hydra:first' => $page === 1 ? null : '/api/hospitalisations/list?page=1&limit=' . $limit,
                'hydra:last' => $page >= ceil($total / $limit) ? null : '/api/hospitalisations/list?page=' . ceil($total / $limit) . '&limit=' . $limit,
                'hydra:next' => $page * $limit < $total ? '/api/hospitalisations/list?page=' . ($page + 1) . '&limit=' . $limit : null,
                'hydra:previous' => $page > 1 ? '/api/hospitalisations/list?page=' . ($page - 1) . '&limit=' . $limit : null,
            ],
        ]);
    }
}

