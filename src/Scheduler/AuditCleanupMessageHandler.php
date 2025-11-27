<?php

namespace App\Scheduler;

use App\Service\AuditService;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/**
 * Handler pour traiter les messages de nettoyage d'audit
 */
#[AsMessageHandler]
class AuditCleanupMessageHandler
{
    public function __construct(
        private AuditService $auditService
    ) {
    }

    public function __invoke(AuditCleanupMessage $message): void
    {
        // Exécuter le nettoyage via le service
        $this->auditService->cleanupOldLogs($message->days);
    }
}











