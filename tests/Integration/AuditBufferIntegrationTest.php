<?php

namespace App\Tests\Integration;

use App\Entity\AuditLog;
use App\Entity\User;
use App\Repository\AuditLogRepository;
use App\Service\AuditBuffer;
use App\Service\AuditService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Tests d'intégration pour le buffer d'audit
 */
class AuditBufferIntegrationTest extends WebTestCase
{
    private AuditBuffer $buffer;
    private AuditService $auditService;
    private EntityManagerInterface $entityManager;
    private AuditLogRepository $auditLogRepository;

    protected function setUp(): void
    {
        parent::setUp();
        
        $kernel = self::bootKernel();
        $container = $kernel->getContainer();
        
        $this->buffer = $container->get(AuditBuffer::class);
        $this->auditService = $container->get(AuditService::class);
        $this->entityManager = $container->get(EntityManagerInterface::class);
        $this->auditLogRepository = $this->entityManager->getRepository(AuditLog::class);
    }


    /**
     * Test que le buffer fonctionne avec plusieurs logs
     */
    public function testBufferWithMultipleLogs(): void
    {
        // Vérifier que le buffer est vide au début
        $this->assertTrue($this->buffer->isEmpty());

        // Ajouter plusieurs logs au buffer
        $user = $this->entityManager->getRepository(User::class)->findOneBy([]);
        
        for ($i = 0; $i < 3; $i++) {
            $this->auditService->logAction(
                $user,
                'TEST',
                'TestEntity',
                "test-id-{$i}",
                null,
                ['test' => $i],
                "Test log {$i}"
            );
        }

        // Vérifier que le buffer contient 3 logs
        $this->assertFalse($this->buffer->isEmpty());

        // Vider le buffer (simuler KernelTerminateSubscriber)
        $rows = $this->buffer->drain();
        $this->assertCount(3, $rows);
    }
}
