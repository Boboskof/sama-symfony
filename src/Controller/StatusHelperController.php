<?php

namespace App\Controller;

use App\Service\StatusHelperService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/api/status-helpers', name: 'api_status_helpers_')]
class StatusHelperController extends AbstractController
{
    public function __construct(
        private StatusHelperService $statusHelperService
    ) {
    }

    /**
     * Obtenir toutes les informations de statut
     */
    #[Route('/config', name: 'config', methods: ['GET'])]
    #[IsGranted('ROLE_STAGIAIRE')]
    public function getStatusConfig(): JsonResponse
    {
        return $this->json([
            'statuses' => $this->statusHelperService->getStatusConfig(),
            'activeStatuses' => $this->statusHelperService->getActiveStatuses(),
            'terminalStatuses' => $this->statusHelperService->getTerminalStatuses()
        ]);
    }

    /**
     * Obtenir les informations d'un statut spécifique
     */
    #[Route('/{status}', name: 'status_info', methods: ['GET'])]
    #[IsGranted('ROLE_STAGIAIRE')]
    public function getStatusInfo(string $status): JsonResponse
    {
        if (!$this->statusHelperService->isValidStatus($status)) {
            return $this->json(['error' => 'Statut invalide'], 400);
        }

        return $this->json([
            'status' => $status,
            'info' => $this->statusHelperService->getStatusInfo($status),
            'isActive' => $this->statusHelperService->isActiveStatus($status),
            'isTerminal' => $this->statusHelperService->isTerminalStatus($status)
        ]);
    }

    /**
     * Obtenir le label d'un statut
     */
    #[Route('/{status}/label', name: 'status_label', methods: ['GET'])]
    #[IsGranted('ROLE_STAGIAIRE')]
    public function getStatusLabel(string $status): JsonResponse
    {
        return $this->json([
            'status' => $status,
            'label' => $this->statusHelperService->getStatusLabel($status)
        ]);
    }

    /**
     * Obtenir la couleur d'un statut
     */
    #[Route('/{status}/color', name: 'status_color', methods: ['GET'])]
    #[IsGranted('ROLE_STAGIAIRE')]
    public function getStatusColor(string $status): JsonResponse
    {
        return $this->json([
            'status' => $status,
            'color' => $this->statusHelperService->getStatusColor($status),
            'backgroundColor' => $this->statusHelperService->getStatusBackgroundColor($status)
        ]);
    }

    /**
     * Obtenir l'icône d'un statut
     */
    #[Route('/{status}/icon', name: 'status_icon', methods: ['GET'])]
    #[IsGranted('ROLE_STAGIAIRE')]
    public function getStatusIcon(string $status): JsonResponse
    {
        return $this->json([
            'status' => $status,
            'icon' => $this->statusHelperService->getStatusIcon($status)
        ]);
    }

    /**
     * Vérifier si un statut est valide
     */
    #[Route('/{status}/validate', name: 'status_validate', methods: ['GET'])]
    #[IsGranted('ROLE_STAGIAIRE')]
    public function validateStatus(string $status): JsonResponse
    {
        return $this->json([
            'status' => $status,
            'isValid' => $this->statusHelperService->isValidStatus($status)
        ]);
    }
}
