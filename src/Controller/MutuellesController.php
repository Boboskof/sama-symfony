<?php

namespace App\Controller;

use App\Repository\MutuelleRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/api')]
#[IsGranted('ROLE_USER')]
class MutuellesController extends AbstractController
{
    public function __construct(
        private MutuelleRepository $mutuelleRepository
    ) {}

    #[Route('/mutuelles-list', name: 'api_mutuelles_list', methods: ['GET'])]
    public function list(): JsonResponse
    {
        $mutuelles = $this->mutuelleRepository->findBy(['active' => true], ['nom' => 'ASC']);

        $data = array_map(function($mutuelle) {
            return [
                'id' => $mutuelle->getId(),
                'nom' => $mutuelle->getNom(),
                'active' => $mutuelle->isActive()
            ];
        }, $mutuelles);

        return $this->json([
            'data' => $data,
            'total' => count($data)
        ]);
    }

    #[Route('/mutuelles/simple/{type}', name: 'api_mutuelles_simple_by_type', methods: ['GET'])]
    public function listByType(string $type): JsonResponse
    {
        $mutuelles = $this->mutuelleRepository->findBy(
            ['type' => $type, 'active' => true], 
            ['nom' => 'ASC']
        );

        $data = array_map(function($mutuelle) {
            return [
                'id' => $mutuelle->getId(),
                'nom' => $mutuelle->getNom(),
                'active' => $mutuelle->isActive()
            ];
        }, $mutuelles);

        return $this->json([
            'data' => $data,
            'total' => count($data),
            'type' => $type
        ]);
    }
}
