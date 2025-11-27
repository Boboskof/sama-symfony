<?php

namespace App\EventListener;

use App\Entity\AuditLog;
use App\Entity\User;
use App\Service\AuditService;
use Doctrine\ORM\Event\PostPersistEventArgs;
use Doctrine\ORM\Event\PostRemoveEventArgs;
use Doctrine\ORM\Event\PostUpdateEventArgs;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;

/**
 * Listener pour l'audit automatique des entités Doctrine
 *
 * Ce listener écoute les événements Doctrine (postPersist, postUpdate, postRemove)
 * et enregistre automatiquement les actions dans l'AuditLog.
 *
 * @author Borys web5
 * @version 1.0
 */
class DoctrineAuditListener
{
    /** @var array Entités à exclure de l'audit */
    private const EXCLUDED_ENTITIES = [
        AuditLog::class,
    ];

    public function __construct(
        private AuditService $auditService,
        private TokenStorageInterface $tokenStorage,
        private bool $auditEnabled = true
    ) {
    }

    /**
     * Gestionnaire pour l'événement postPersist (création d'entité)
     *
     * @param PostPersistEventArgs $args
     * @return void
     */
    public function postPersist(PostPersistEventArgs $args): void
    {
        if (!$this->shouldProcess($args->getObject())) {
            return;
        }

        try {
            $entity = $args->getObject();
            $this->auditService->logAction(
                $this->getCurrentUser(),
                'CREATE',
                $entity::class,
                $this->getEntityId($entity),
                null,
                $this->createEntitySnapshot($entity),
                'Entité créée',
                $this->buildPatientMetadata($entity)
            );
        } catch (\Exception $e) {
            error_log('Erreur audit postPersist: ' . $e->getMessage());
        }
    }

    /**
     * Gestionnaire pour l'événement postUpdate (après modification d'entité)
     *
     * @param PostUpdateEventArgs $args
     * @return void
     */
    public function postUpdate(PostUpdateEventArgs $args): void
    {
        if (!$this->shouldProcess($args->getObject())) {
            return;
        }

        try {
            $entity = $args->getObject();
            $changeSet = $args->getObjectManager()->getUnitOfWork()->getEntityChangeSet($entity);

            // Créer les snapshots avant/après
            $beforeData = [];
            $afterData = [];
            foreach ($changeSet as $field => $changes) {
                $beforeData[$field] = $this->serializeValue($changes[0]);
                $afterData[$field] = $this->serializeValue($changes[1]);
            }

            if (!empty($beforeData) || !empty($afterData)) {
                $this->auditService->logAction(
                    $this->getCurrentUser(),
                    'UPDATE',
                    $entity::class,
                    $this->getEntityId($entity),
                    $beforeData,
                    $afterData,
                    'Entité modifiée',
                    $this->buildPatientMetadata($entity)
                );
            }
        } catch (\Exception $e) {
            error_log('Erreur audit postUpdate: ' . $e->getMessage());
        }
    }

    /**
     * Gestionnaire pour l'événement postRemove (suppression d'entité)
     *
     * @param PostRemoveEventArgs $args
     * @return void
     */
    public function postRemove(PostRemoveEventArgs $args): void
    {
        if (!$this->shouldProcess($args->getObject())) {
            return;
        }

        try {
            $entity = $args->getObject();
            $this->auditService->logAction(
                $this->getCurrentUser(),
                'DELETE',
                $entity::class,
                $this->getEntityId($entity),
                $this->createEntitySnapshot($entity),
                null,
                'Entité supprimée'
            );
        } catch (\Exception $e) {
            error_log('Erreur audit postRemove: ' . $e->getMessage());
        }
    }

    /**
     * Vérifier si une entité doit être traitée (audit activé + entité non exclue)
     *
     * @param object $entity Entité à vérifier
     *
     * @return bool True si l'entité doit être auditée
     */
    private function shouldProcess(object $entity): bool
    {
        if (!$this->auditEnabled) {
            return false;
        }

        $entityClass = get_class($entity);
        return !in_array($entityClass, self::EXCLUDED_ENTITIES, true);
    }

    /**
     * Construire les métadonnées spécifiques pour les entités liées à un Patient
     *
     * @param object $entity Entité à analyser
     *
     * @return array Métadonnées avec patient_id et patient_name si disponible
     */
    private function buildPatientMetadata(object $entity): array
    {
        // Si l'entité est un Patient, retourner ses propres métadonnées
        if ($entity instanceof \App\Entity\Patient) {
            return [
                'patient_id' => (string) $this->getEntityId($entity),
                'patient_name' => trim(($entity->getPrenom() ?? '') . ' ' . ($entity->getNom() ?? ''))
            ];
        }

        // Pour les entités qui ont une relation avec Patient, extraire le patient
        $patient = null;
        
        if (method_exists($entity, 'getPatient')) {
            $patient = $entity->getPatient();
        }

        if ($patient instanceof \App\Entity\Patient) {
            $patientName = trim(($patient->getPrenom() ?? '') . ' ' . ($patient->getNom() ?? ''));
            return [
                'patient_id' => (string) $this->getEntityId($patient),
                'patient_name' => $patientName ?: null
            ];
        }

        return [];
    }

    /**
     * Obtenir l'utilisateur actuellement connecté
     *
     * @return User|null Utilisateur connecté ou null
     */
    private function getCurrentUser(): ?User
    {
        $token = $this->tokenStorage->getToken();

        if (!$token) {
            return null;
        }

        $user = $token->getUser();

        return $user instanceof User ? $user : null;
    }

    /**
     * Obtenir l'ID de l'entité
     *
     * @param object $entity Entité
     *
     * @return string|null ID de l'entité
     */
    private function getEntityId(object $entity): ?string
    {
        // Essayer différentes méthodes pour obtenir l'ID
        if (method_exists($entity, 'getId')) {
            $id = $entity->getId();
            return $id ? (string) $id : null;
        }

        if (method_exists($entity, 'getUuid')) {
            $uuid = $entity->getUuid();
            return $uuid ? (string) $uuid : null;
        }

        return null;
    }

    /**
     * Créer un snapshot minimal d'une entité
     *
     * @param object $entity Entité à snapshot
     *
     * @return array Snapshot des données de l'entité
     */
    private function createEntitySnapshot(object $entity): array
    {
        $snapshot = [];
        $reflection = new \ReflectionClass($entity);

        // Obtenir les données via les getters
        foreach ($reflection->getMethods(\ReflectionMethod::IS_PUBLIC) as $method) {
            if (str_starts_with($method->getName(), 'get') &&
                $method->getNumberOfParameters() === 0) {

                $propertyName = lcfirst(substr($method->getName(), 3));

                try {
                    $value = $method->invoke($entity);
                    $snapshot[$propertyName] = $this->serializeValue($value);
                } catch (\Exception $e) {
                    // Ignorer les méthodes qui échouent
                    continue;
                }
            }
        }

        return $snapshot;
    }

    /**
     * Sérialiser une valeur pour le snapshot
     *
     * @param mixed $value Valeur à sérialiser
     *
     * @return mixed Valeur sérialisée
     */
    private function serializeValue(mixed $value): mixed
    {
        if ($value === null) {
            return null;
        }

        if (is_scalar($value)) {
            return $value;
        }

        if ($value instanceof \DateTimeInterface) {
            return $value->format('Y-m-d H:i:s');
        }

        if ($value instanceof \Symfony\Component\Uid\Uuid) {
            return (string) $value;
        }

        if (is_object($value)) {
            // Pour les entités Patient, inclure aussi prenom et nom pour faciliter l'extraction
            if ($value instanceof \App\Entity\Patient) {
                return [
                    'class' => get_class($value),
                    'id' => $value->getId(),
                    'prenom' => $value->getPrenom(),
                    'nom' => $value->getNom()
                ];
            }
            
            // Pour les autres entités liées, ne garder que l'ID
            if (method_exists($value, 'getId')) {
                return [
                    'class' => get_class($value),
                    'id' => $value->getId()
                ];
            }

            // Pour les collections Doctrine, ne pas essayer de les convertir en string
            if ($value instanceof \Doctrine\Common\Collections\Collection) {
                return [
                    'class' => get_class($value),
                    'count' => $value->count(),
                    'type' => 'collection'
                ];
            }

            return [
                'class' => get_class($value),
                'value' => method_exists($value, '__toString') ? (string) $value : '[object]'
            ];
        }

        if (is_array($value)) {
            return array_map([$this, 'serializeValue'], $value);
        }

        return (string) $value;
    }
}
