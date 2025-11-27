<?php

namespace App\EventSubscriber;

use App\Service\AuditBuffer;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\TerminateEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Uid\Uuid;

/**
 * Subscriber pour écrire les logs d'audit en base une seule fois en fin de requête.
 *
 * Ce subscriber écoute l'événement TERMINATE du kernel Symfony pour vider
 * le buffer d'audit et persister tous les logs en une seule transaction DBAL.
 * Cela réduit considérablement le nombre de connexions PostgreSQL.
 *
 * @author Borys web5
 * @version 2.0
 */
final class KernelTerminateSubscriber implements EventSubscriberInterface
{
    public function __construct(
        private readonly AuditBuffer $buffer,
        private readonly EntityManagerInterface $em
    ) {
    }

    /**
     * Obtenir les événements écoutés
     *
     * @return array Configuration des événements
     */
    public static function getSubscribedEvents(): array
    {
        return [KernelEvents::TERMINATE => 'onTerminate'];
    }

    /**
     * Gestionnaire pour l'événement TERMINATE
     *
     * Vide le buffer d'audit et persiste tous les logs en une seule transaction DBAL.
     * Cet événement est déclenché après que la réponse a été envoyée au client,
     * ce qui permet de ne pas ralentir la réponse.
     *
     * @param TerminateEvent $event Événement de fin de requête
     *
     * @return void
     */
    public function onTerminate(TerminateEvent $event): void
    {
        if ($this->buffer->isEmpty()) {
            return;
        }

        $conn = $this->em->getConnection();
        $conn->beginTransaction();
        try {
            foreach ($this->buffer->drain() as $row) {
                // Convertir user_id (objet Uuid ou string) en UUID string si nécessaire
                $userId = null;
                if (isset($row['user'])) {
                    // Support legacy : user est un objet User
                    if (\is_object($row['user']) && method_exists($row['user'], 'getId')) {
                        $userObj = $row['user']->getId();
                        $userId = $userObj instanceof Uuid ? $userObj->toRfc4122() : (string) $userObj;
                    } elseif (\is_string($row['user'])) {
                        $userId = $row['user'];
                    }
                } elseif (isset($row['user_id'])) {
                    // user_id peut être un objet Uuid ou une string
                    $userId = $row['user_id'];
                    if ($userId instanceof Uuid) {
                        $userId = $userId->toRfc4122();
                    } elseif (\is_string($userId)) {
                        // Déjà une string, on la garde
                    } else {
                        $userId = null;
                    }
                }

                // Convertir entity_type (support entity_class pour compatibilité)
                $entityType = $row['entity_type'] ?? $row['entity'] ?? $row['entity_class'] ?? 'kernel.request';

                // Convertir entity_id (laisser vide si pas d'entité)
                $entityId = $row['entity_id'] ?? '';

                // Convertir payload en JSON si nécessaire
                $payload = $row['payload'] ?? [];
                if (!\is_string($payload)) {
                    $payload = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
                }

                // Convertir created_at en format PostgreSQL (TIMESTAMP(0) = sans microsecondes)
                $createdAt = $row['created_at'] ?? new \DateTimeImmutable();
                if ($createdAt instanceof \DateTimeInterface) {
                    $createdAt = $createdAt->format('Y-m-d H:i:s');
                }

                // Insérer directement en DBAL (plus performant que Doctrine ORM)
                // Structure conforme à la table audit_logs
                $conn->insert('audit_logs', [
                    // champs requis par le schéma
                    'id' => $row['id'] ?? Uuid::v4()->toRfc4122(),
                    'user_id' => $userId, // uuid ou null
                    'action' => (string) ($row['action'] ?? ''), // <= 32 chars
                    'entity_type' => (string) $entityType, // <= 64 chars
                    'entity_id' => (string) $entityId, // <= 36 chars (laisser vide si pas d'entité)
                    'payload' => $payload,
                    'ip' => isset($row['ip']) ? (string) $row['ip'] : null, // nullable
                    'created_at' => $createdAt,
                    'message' => isset($row['message']) ? (string) $row['message'] : null, // nullable
                ]);
            }
            $conn->commit();
        } catch (\Throwable $e) {
            $conn->rollBack();
            // Logger l'erreur si utile (sans ré-émission d'events)
            error_log('Erreur lors du vidage du buffer d\'audit: ' . $e->getMessage());
        }
    }
}

