<?php

namespace App\Service;

use App\Entity\AuditLog;
use App\Entity\User;
use App\Repository\PatientRepository;
use Doctrine\ORM\EntityManagerInterface;

class AuditMessageBuilder
{
    private const TIMEZONE = 'Europe/Paris';
    private const DATE_FORMAT = 'dd/MM/yyyy HH:mm';

    public function __construct(
        private ?PatientRepository $patientRepository = null,
        private ?EntityManagerInterface $entityManager = null
    ) {}

    /**
     * Construit un message lisible à partir d'un AuditLog
     */
    public function build(AuditLog $log): string
    {
        $action = $log->getAction();
        $entity = $log->getEntityType();
        $payload = $log->getPayload() ?? [];
        $meta = $payload['metadata'] ?? [];
        $before = $payload['before'] ?? [];
        $after = $payload['after'] ?? [];
        $user = $log->getUser();
        $when = $this->formatWhen($log->getCreatedAt());
        $ip = $meta['ip'] ?? $log->getIp();
        $userName = $this->formatUser($user);
        $entityId = $log->getEntityId();

        // Cas simples LOGIN / LOGOUT / LOGIN_FAILED
        if ($action === 'LOGIN') {
            // Utiliser la description du payload si disponible, sinon message par défaut
            $description = $payload['description'] ?? null;
            if ($description) {
                return sprintf('%s à %s (IP %s).', $description, $when, (string) $ip);
            }
            return sprintf('L\'utilisateur %s s\'est connecté à %s (IP %s).', $userName, $when, (string) $ip);
        }
        if ($action === 'LOGOUT') {
            // Utiliser la description du payload si disponible, sinon message par défaut
            $description = $payload['description'] ?? null;
            if ($description) {
                return sprintf('%s à %s.', $description, $when);
            }
            return sprintf('L\'utilisateur %s s\'est déconnecté à %s.', $userName, $when);
        }
        if ($action === 'LOGIN_FAILED') {
            // Utiliser la description du payload si disponible, sinon message par défaut
            $description = $payload['description'] ?? null;
            if ($description) {
                return sprintf('%s à %s (IP %s).', $description, $when, (string) $ip);
            }
            $email = $meta['email'] ?? 'email inconnu';
            return sprintf('Tentative de connexion échouée pour %s à %s (IP %s).', $email, $when, (string) $ip);
        }

        // Patient
        if ($entity === 'App\\Entity\\Patient') {
            $fullName = $after['fullName']
                ?? $this->composeName($after['prenom'] ?? null, $after['nom'] ?? null)
                ?? ($meta['patient_name'] ?? null);
            if (!$fullName && $this->patientRepository) {
                // Recherche ponctuelle si le nom n'est pas en payload/metadata
                try {
                    $patient = $this->patientRepository->find($entityId);
                    if ($patient) {
                        $fullName = $this->composeName($patient->getPrenom(), $patient->getNom()) ?? null;
                    }
                } catch (\Throwable) {
                    // ignorer toute erreur de lookup
                }
            }
            // Format cohérent avec les autres entités : nom du patient dans une phrase séparée
            $patientSuffix = $fullName 
                ? (' "' . $fullName . '"') 
                : (' #' . $entityId);
            
            if ($action === 'CREATE') {
                return sprintf('Le stagiaire %s a créé le patient%s à %s.', $userName, $patientSuffix, $when);
            }
            if ($action === 'UPDATE') {
                $diff = $this->formatDiff($before, $after);
                return sprintf('Le stagiaire %s a modifié le patient%s : %s.', $userName, $patientSuffix, $diff ?: 'modifications mineures');
            }
        }

        // Hospitalisation
        if ($entity === 'App\\Entity\\Hospitalisation') {
            // Utiliser extractPatientInfo pour être cohérent avec les autres entités
            $patientInfo = $this->extractPatientInfo($meta, $after, $before, $entity, $entityId);
            $status = $after['statut'] ?? $after['status'] ?? null;
            $from = $before['statut'] ?? null;
            $to = $after['statut'] ?? null;

            // Format cohérent : "pour le patient \"Nom\"" comme les autres entités
            $patientSuffix = $patientInfo['name'] 
                ? (' pour le patient "' . $patientInfo['name'] . '"') 
                : ($patientInfo['id'] ? (' pour le patient #' . $patientInfo['id']) : '');

            if ($action === 'CREATE') {
                return sprintf('%s a créé une hospitalisation%s (statut %s) à %s.', $userName, $patientSuffix, (string) $status, $when);
            }

            // Transition de statut si détectée
            if ($from !== null && $to !== null && $from !== $to) {
                return sprintf('%s a fait passer l\'hospitalisation%s de %s → %s à %s.', $userName, $patientSuffix, $from, $to, $when);
            }

            if ($action === 'UPDATE') {
                $diff = $this->formatDiff($before, $after);
                return sprintf('%s a modifié une hospitalisation%s : %s.', $userName, $patientSuffix, $diff ?: 'modifications mineures');
            }
        }

        // Document
        if ($entity === 'App\\Entity\\Document') {
            $patientInfo = $this->extractPatientInfo($meta, $after, $before, $entity, $entityId);
            $patientSuffix = $patientInfo['name'] 
                ? (' pour le patient "' . $patientInfo['name'] . '"') 
                : ($patientInfo['id'] ? (' pour le patient #' . $patientInfo['id']) : '');

            if ($action === 'CREATE') {
                return sprintf('%s a créé un document%s à %s.', $userName, $patientSuffix, $when);
            }
            if ($action === 'UPDATE') {
                $diff = $this->formatDiff($before, $after);
                return sprintf('%s a modifié un document%s : %s.', $userName, $patientSuffix, $diff ?: 'modifications mineures');
            }
            if ($action === 'DELETE') {
                return sprintf('%s a supprimé un document%s à %s.', $userName, $patientSuffix, $when);
            }
        }

        // Communication
        if ($entity === 'App\\Entity\\Communication') {
            $patientInfo = $this->extractPatientInfo($meta, $after, $before, $entity, $entityId);
            $patientSuffix = $patientInfo['name'] 
                ? (' pour le patient "' . $patientInfo['name'] . '"') 
                : ($patientInfo['id'] ? (' pour le patient #' . $patientInfo['id']) : '');

            if ($action === 'CREATE') {
                return sprintf('%s a créé une communication%s à %s.', $userName, $patientSuffix, $when);
            }
            if ($action === 'UPDATE') {
                $diff = $this->formatDiff($before, $after);
                return sprintf('%s a modifié une communication%s : %s.', $userName, $patientSuffix, $diff ?: 'modifications mineures');
            }
            if ($action === 'DELETE') {
                return sprintf('%s a supprimé une communication%s à %s.', $userName, $patientSuffix, $when);
            }
        }

        // RendezVous
        if ($entity === 'App\\Entity\\RendezVous') {
            $patientInfo = $this->extractPatientInfo($meta, $after, $before, $entity, $entityId);
            $patientSuffix = $patientInfo['name'] 
                ? (' pour le patient "' . $patientInfo['name'] . '"') 
                : ($patientInfo['id'] ? (' pour le patient #' . $patientInfo['id']) : '');

            if ($action === 'CREATE') {
                return sprintf('%s a créé un rendez-vous%s à %s.', $userName, $patientSuffix, $when);
            }
            if ($action === 'UPDATE') {
                $diff = $this->formatDiff($before, $after);
                return sprintf('%s a modifié un rendez-vous%s : %s.', $userName, $patientSuffix, $diff ?: 'modifications mineures');
            }
            if ($action === 'DELETE') {
                return sprintf('%s a supprimé un rendez-vous%s à %s.', $userName, $patientSuffix, $when);
            }
        }

        // Couverture
        if ($entity === 'App\\Entity\\Couverture') {
            $patientInfo = $this->extractPatientInfo($meta, $after, $before, $entity, $entityId);
            $patientSuffix = $patientInfo['name'] 
                ? (' pour le patient "' . $patientInfo['name'] . '"') 
                : ($patientInfo['id'] ? (' pour le patient #' . $patientInfo['id']) : '');

            if ($action === 'CREATE') {
                return sprintf('%s a créé une couverture%s à %s.', $userName, $patientSuffix, $when);
            }
            if ($action === 'UPDATE') {
                $diff = $this->formatDiff($before, $after);
                return sprintf('%s a modifié une couverture%s : %s.', $userName, $patientSuffix, $diff ?: 'modifications mineures');
            }
            if ($action === 'DELETE') {
                return sprintf('%s a supprimé une couverture%s à %s.', $userName, $patientSuffix, $when);
            }
        }

        // Générique fallback
        return sprintf('%s a effectué %s sur %s (#%s) à %s.', $userName, strtolower($action), $this->shortClass($entity), $entityId, $when);
    }

    private function formatWhen(\DateTimeImmutable $dt): string
    {
        $zoned = $dt->setTimezone(new \DateTimeZone(self::TIMEZONE));
        // intl extension for localized format if available
        if (class_exists(\IntlDateFormatter::class)) {
            $fmt = new \IntlDateFormatter('fr_FR', \IntlDateFormatter::SHORT, \IntlDateFormatter::SHORT, self::TIMEZONE, null, 'dd/MM/yyyy HH:mm');
            return $fmt->format($zoned) ?: $zoned->format('d/m/Y H:i');
        }
        return $zoned->format('d/m/Y H:i');
    }

    private function formatUser(?User $user): string
    {
        if (!$user) {
            return 'Utilisateur inconnu';
        }
        $prenom = method_exists($user, 'getPrenom') ? $user->getPrenom() : null;
        $nom = method_exists($user, 'getNom') ? $user->getNom() : null;
        $email = method_exists($user, 'getEmail') ? $user->getEmail() : null;
        $full = trim(($prenom ?: '') . ' ' . ($nom ?: ''));
        return $full !== '' ? $full : ($email ?: (string) $user->getId());
    }

    private function composeName(?string $prenom, ?string $nom): ?string
    {
        $full = trim(($prenom ?: '') . ' ' . ($nom ?: ''));
        return $full !== '' ? $full : null;
    }

    private function shortClass(string $fqcn): string
    {
        $pos = strrpos($fqcn, '\\');
        return $pos !== false ? substr($fqcn, $pos + 1) : $fqcn;
    }

    private function formatDiff(array $before, array $after): string
    {
        $changes = [];
        foreach ($after as $k => $v) {
            if (array_key_exists($k, $before)) {
                $b = $this->scalarize($before[$k]);
                $a = $this->scalarize($v);
                if ($b !== $a) {
                    $changes[] = sprintf('%s: %s → %s', $k, $b, $a);
                }
            }
        }
        if (empty($changes)) {
            return '';
        }
        return implode(', ', array_slice($changes, 0, 3));
    }

    private function scalarize(mixed $v): string
    {
        if (is_scalar($v) || $v === null) {
            return (string) ($v ?? 'null');
        }
        if ($v instanceof \DateTimeInterface) {
            return $v->format(\DateTimeInterface::ATOM);
        }
        return json_encode($v, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?: '[complexe]';
    }

    /**
     * Extraire les informations du patient depuis les métadonnées, snapshots ou entité.
     *
     * @param array $meta Métadonnées du payload
     * @param array $after Snapshot après modification
     * @param array $before Snapshot avant modification
     * @param string $entityType Type d'entité
     * @param string $entityId ID de l'entité
     *
     * @return array{id: string|null, name: string|null}
     */
    private function extractPatientInfo(array $meta, array $after, array $before, string $entityType, string $entityId): array
    {
        // 1. Essayer depuis les métadonnées (méthode préférée)
        if (isset($meta['patient_name']) || isset($meta['patient_id'])) {
            return [
                'id' => $meta['patient_id'] ?? null,
                'name' => $meta['patient_name'] ?? null
            ];
        }

        // 2. Essayer depuis le snapshot 'after' (patient peut être un objet ou un tableau)
        $patientData = $after['patient'] ?? null;
        $patientId = null;
        
        if ($patientData) {
            if (is_array($patientData)) {
                // Patient peut être stocké comme ['class' => 'App\Entity\Patient', 'id' => '...']
                // ou comme ['id' => '...', 'prenom' => '...', 'nom' => '...']
                if (isset($patientData['id'])) {
                    $patientId = (string) $patientData['id'];
                }
                
                // Si on a prenom et nom dans le snapshot, les utiliser
                if (isset($patientData['prenom']) || isset($patientData['nom'])) {
                    $patientName = $this->composeName(
                        $patientData['prenom'] ?? null,
                        $patientData['nom'] ?? null
                    );
                    if ($patientName) {
                        return [
                            'id' => $patientId,
                            'name' => $patientName
                        ];
                    }
                }
            }
        }

        // 3. Essayer depuis le snapshot 'before' si 'after' n'a rien
        if (!$patientId) {
            $patientData = $before['patient'] ?? null;
            if ($patientData && is_array($patientData)) {
                if (isset($patientData['id'])) {
                    $patientId = (string) $patientData['id'];
                }
                
                // Si on a prenom et nom dans le snapshot, les utiliser
                if (isset($patientData['prenom']) || isset($patientData['nom'])) {
                    $patientName = $this->composeName(
                        $patientData['prenom'] ?? null,
                        $patientData['nom'] ?? null
                    );
                    if ($patientName) {
                        return [
                            'id' => $patientId,
                            'name' => $patientName
                        ];
                    }
                }
            }
        }

        // 4. Si on a un patient_id mais pas de nom, charger le patient depuis la base
        if ($patientId && $this->patientRepository) {
            try {
                $patient = $this->patientRepository->find($patientId);
                if ($patient && method_exists($patient, 'getPrenom') && method_exists($patient, 'getNom')) {
                    $patientName = $this->composeName($patient->getPrenom(), $patient->getNom());
                    return [
                        'id' => $patientId,
                        'name' => $patientName
                    ];
                }
            } catch (\Throwable) {
                // Ignorer les erreurs de lookup
            }
        }

        // 5. Dernier recours : charger l'entité depuis la base de données et extraire le patient
        if ($this->entityManager && $entityId) {
            try {
                $entityClass = $entityType;
                if (class_exists($entityClass)) {
                    $entity = $this->entityManager->find($entityClass, $entityId);
                    if ($entity && method_exists($entity, 'getPatient')) {
                        $patient = $entity->getPatient();
                        if ($patient && method_exists($patient, 'getPrenom') && method_exists($patient, 'getNom')) {
                            $patientName = $this->composeName($patient->getPrenom(), $patient->getNom());
                            $patientId = method_exists($patient, 'getId') ? (string) $patient->getId() : null;
                            return [
                                'id' => $patientId,
                                'name' => $patientName
                            ];
                        }
                    }
                }
            } catch (\Throwable) {
                // Ignorer les erreurs de lookup
            }
        }

        // Si on a seulement l'ID sans nom, retourner quand même l'ID
        if ($patientId) {
            return [
                'id' => $patientId,
                'name' => null
            ];
        }

        return ['id' => null, 'name' => null];
    }
}
