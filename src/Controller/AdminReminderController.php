<?php

namespace App\Controller;

use App\Enum\CanalCommunication;
use App\Service\CommunicationService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/api/admin/reminders')]
#[IsGranted('ROLE_FORMATEUR')]
class AdminReminderController extends AbstractController
{
    public function __construct(
        private readonly CommunicationService $communicationService
    ) {
    }

    #[Route('/rendez-vous', name: 'app_admin_reminders_rdv_send', methods: ['POST'])]
    public function sendRdvReminders(Request $request): JsonResponse
    {
        $dryRun = filter_var($request->query->get('dry_run', 'false'), FILTER_VALIDATE_BOOLEAN);
        $limit = (int) ($request->query->get('limit', 100));
        $canalRaw = strtoupper((string) $request->query->get('canal', 'EMAIL'));
        $canal = CanalCommunication::tryFrom($canalRaw) ?? CanalCommunication::EMAIL;

        // Utiliser le service pour envoyer les rappels automatiques
        $result = $this->communicationService->sendAutomaticReminders($limit, $canal, $dryRun);

        if ($result['total'] === 0) {
            return $this->json([
                'processed' => 0,
                'dry_run' => $dryRun,
                'message' => 'Aucun rappel à envoyer'
            ]);
        }

        return $this->json([
            'processed' => count($result['processed']),
            'dry_run' => $dryRun,
            'canal' => $canal->value,
            'items' => $result['processed'],
            'errors' => $result['errors'],
            'total' => $result['total']
        ], Response::HTTP_OK);
    }
}
