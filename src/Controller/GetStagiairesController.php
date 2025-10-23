<?php

namespace App\Controller;

use App\Repository\UserRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

final class GetStagiairesController extends AbstractController
{
    #[Route('/api/users/stagiaires', name: 'api_users_stagiaires_list', methods: ['GET'])]
    #[IsGranted('ROLE_FORMATEUR')]
    public function __invoke(UserRepository $userRepository): JsonResponse
    {
        $stagiaires = $userRepository
            ->createQueryBuilder('u')
            ->andWhere('u.primaryRole = :role')
            ->setParameter('role', 'ROLE_STAGIAIRE')
            ->orderBy('u.nom', 'ASC')
            ->getQuery()
            ->getResult();

        return $this->json($stagiaires, 200, [], ['groups' => ['user:read']]);
    }
}


