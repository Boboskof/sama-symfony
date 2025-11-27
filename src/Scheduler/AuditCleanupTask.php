<?php

namespace App\Scheduler;

use Symfony\Component\Scheduler\Attribute\AsSchedule;
use Symfony\Component\Scheduler\RecurringMessage;
use Symfony\Component\Scheduler\Schedule;
use Symfony\Component\Scheduler\ScheduleProviderInterface;

/**
 * Tâche planifiée pour le nettoyage automatique des logs d'audit
 * 
 * Exécute le nettoyage tous les dimanches à 3h du matin
 * pour supprimer les logs de plus de 90 jours.
 */
#[AsSchedule]
class AuditCleanupTask implements ScheduleProviderInterface
{
    public function getSchedule(): Schedule
    {
        return (new Schedule())
            ->add(
                RecurringMessage::cron(
                    // Tous les dimanches à 3h du matin (format cron: minute heure jour mois jour-semaine)
                    expression: '0 3 * * 0',
                    message: new AuditCleanupMessage()
                )
            );
    }
}

/**
 * Message pour déclencher le nettoyage d'audit
 */
class AuditCleanupMessage
{
    public function __construct(
        public readonly int $days = 90
    ) {
    }
}

