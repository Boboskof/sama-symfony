<?php
/**
 * Script de test pour vérifier que les messages d'audit incluent bien le nom du patient
 * 
 * Usage: php scripts/test-audit-messages.php
 */

require __DIR__ . '/../vendor/autoload.php';

use Symfony\Component\Dotenv\Dotenv;

// Charger les variables d'environnement
$dotenv = new Dotenv();
$dotenv->load(__DIR__ . '/../.env');

// Créer le kernel Symfony
$kernel = new \App\Kernel($_ENV['APP_ENV'] ?? 'dev', (bool) ($_ENV['APP_DEBUG'] ?? true));
$kernel->boot();

$container = $kernel->getContainer();
$entityManager = $container->get('doctrine')->getManager();
$auditLogRepository = $entityManager->getRepository(\App\Entity\AuditLog::class);

echo "=== Test des Messages d'Audit avec Nom du Patient ===\n\n";

// Récupérer les 10 derniers logs d'audit pour Document, RendezVous, Communication
$logs = $auditLogRepository->createQueryBuilder('al')
    ->where('al.entityType IN (:types)')
    ->setParameter('types', [
        'App\\Entity\\Document',
        'App\\Entity\\RendezVous',
        'App\\Entity\\Communication',
        'App\\Entity\\Couverture',
        'App\\Entity\\Hospitalisation'
    ])
    ->andWhere('al.action IN (:actions)')
    ->setParameter('actions', ['CREATE', 'UPDATE'])
    ->orderBy('al.createdAt', 'DESC')
    ->setMaxResults(10)
    ->getQuery()
    ->getResult();

if (empty($logs)) {
    echo "⚠️  Aucun log d'audit trouvé pour Document, RendezVous, Communication, Couverture ou Hospitalisation.\n";
    echo "   Créez quelques entités pour générer des logs d'audit.\n";
    exit(0);
}

echo "📋 Vérification de " . count($logs) . " logs d'audit récents :\n\n";

$issues = [];
$success = 0;

foreach ($logs as $log) {
    $message = $log->getMessage();
    $entityType = $log->getEntityType();
    $action = $log->getAction();
    
    echo "━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━\n";
    echo "📝 Entité: " . basename(str_replace('\\', '/', $entityType)) . "\n";
    echo "   Action: $action\n";
    echo "   Message: " . ($message ?: '(vide)') . "\n";
    
    // Vérifier si le message contient le nom du patient pour les entités liées
    $shouldHavePatient = in_array($entityType, [
        'App\\Entity\\Document',
        'App\\Entity\\RendezVous',
        'App\\Entity\\Communication',
        'App\\Entity\\Couverture',
        'App\\Entity\\Hospitalisation'
    ]);
    
    if ($shouldHavePatient) {
        $hasPatientName = $message && (
            strpos($message, 'pour le patient') !== false ||
            strpos($message, 'patient "') !== false ||
            strpos($message, 'patient #') !== false
        );
        
        if ($hasPatientName) {
            echo "   ✅ Nom du patient présent dans le message\n";
            $success++;
        } else {
            echo "   ❌ Nom du patient MANQUANT dans le message\n";
            $issues[] = [
                'entity' => $entityType,
                'action' => $action,
                'message' => $message,
                'id' => (string) $log->getId()
            ];
        }
    } else {
        echo "   ℹ️  Entité non liée à un patient (pas de vérification)\n";
    }
    
    // Afficher les métadonnées du patient si disponibles
    $payload = $log->getPayload();
    if ($payload && isset($payload['metadata'])) {
        $meta = $payload['metadata'];
        if (isset($meta['patient_name']) || isset($meta['patient_id'])) {
            echo "   📊 Métadonnées patient:\n";
            if (isset($meta['patient_name'])) {
                echo "      - Nom: " . $meta['patient_name'] . "\n";
            }
            if (isset($meta['patient_id'])) {
                echo "      - ID: " . $meta['patient_id'] . "\n";
            }
        }
    }
    
    echo "\n";
}

echo "━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━\n";
echo "\n📊 Résumé:\n";
echo "   ✅ Messages corrects: $success\n";
echo "   ❌ Messages avec problème: " . count($issues) . "\n\n";

if (!empty($issues)) {
    echo "⚠️  Problèmes détectés:\n";
    foreach ($issues as $issue) {
        echo "   - " . basename(str_replace('\\', '/', $issue['entity'])) . " ($issue[action]): ID $issue[id]\n";
        echo "     Message actuel: " . ($issue['message'] ?: '(vide)') . "\n";
    }
    echo "\n";
    echo "💡 Solutions possibles:\n";
    echo "   1. Vérifier que DoctrineAuditListener::buildPatientMetadata() extrait bien le patient\n";
    echo "   2. Vérifier que AuditMessageBuilder utilise bien les métadonnées patient_name\n";
    echo "   3. Vérifier que AuditController utilise bien log->getMessage()\n";
    exit(1);
} else {
    echo "✅ Tous les messages d'audit incluent correctement le nom du patient !\n";
    exit(0);
}









