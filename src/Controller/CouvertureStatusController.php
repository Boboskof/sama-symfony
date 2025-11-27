<?php

namespace App\Controller;

use App\Service\CouvertureStatusService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/api/couverture-status', name: 'api_couverture_status_')]
class CouvertureStatusController extends AbstractController
{
    public function __construct(
        private CouvertureStatusService $couvertureStatusService
    ) {
    }

    /**
     * Mettre à jour le statut de toutes les couvertures
     */
    #[Route('/update-all', name: 'update_all', methods: ['POST'])]
    #[IsGranted('ROLE_FORMATEUR')]
    public function updateAllStatus(): JsonResponse
    {
        try {
            $stats = $this->couvertureStatusService->updateAllCouverturesStatus();

            return $this->json([
                'success' => true,
                'message' => 'Statuts des couvertures mis à jour',
                'statistics' => $stats,
                'timestamp' => (new \DateTime())->format('Y-m-d H:i:s')
            ]);
        } catch (\Exception $e) {
            return $this->json([
                'success' => false,
                'message' => 'Erreur lors de la mise à jour des statuts',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Obtenir les statistiques des couvertures
     */
    #[Route('/stats', name: 'stats', methods: ['GET'])]
    #[IsGranted('ROLE_STAGIAIRE')]
    public function getStats(): JsonResponse
    {
        try {
            // Simuler la mise à jour pour obtenir les stats actuelles
            $stats = $this->couvertureStatusService->updateAllCouverturesStatus();

            return $this->json([
                'success' => true,
                'statistics' => $stats,
                'timestamp' => (new \DateTime())->format('Y-m-d H:i:s')
            ]);
        } catch (\Exception $e) {
            return $this->json([
                'success' => false,
                'message' => 'Erreur lors de la récupération des statistiques',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Vérifier le statut des couvertures d'un patient
     */
    #[Route('/patient/{patientId}/check', name: 'check_patient', methods: ['POST'])]
    #[IsGranted('ROLE_STAGIAIRE')]
    public function checkPatientStatus(string $patientId): JsonResponse
    {
        try {
            $hasValid = $this->couvertureStatusService->hasValidCouvertures($patientId);
            $status = $this->couvertureStatusService->getPatientCouvertureStatus($patientId);

            return $this->json([
                'success' => true,
                'patientId' => $patientId,
                'hasValidCouvertures' => $hasValid,
                'status' => $status,
                'timestamp' => (new \DateTime())->format('Y-m-d H:i:s')
            ]);
        } catch (\Exception $e) {
            return $this->json([
                'success' => false,
                'message' => 'Erreur lors de la vérification du statut',
                'error' => $e->getMessage()
            ], 500);
        }
    }
}
