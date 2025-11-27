<?php

namespace App\Tests\Functional;

use App\Entity\User;
use App\Service\AuditBuffer;
use App\Service\AuditService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Tests fonctionnels pour le buffer d'audit
 */
class AuditBufferTest extends WebTestCase
{
    private AuditBuffer $buffer;
    private AuditService $auditService;
    private EntityManagerInterface $entityManager;

    protected function setUp(): void
    {
        parent::setUp();
        
        $kernel = self::bootKernel();
        $container = $kernel->getContainer();
        
        $this->buffer = $container->get(AuditBuffer::class);
        $this->auditService = $container->get(AuditService::class);
        $this->entityManager = $container->get(EntityManagerInterface::class);
    }

    /**
     * Test que le buffer stocke les logs en mémoire
     */
    public function testBufferStoresLogs(): void
    {
        // Vérifier que le buffer est vide au début
        $this->assertTrue($this->buffer->isEmpty());

        // Ajouter un log au buffer
        $this->buffer->push([
            'user_id' => null,
            'action' => 'TEST',
            'entity' => 'TestEntity',
            'payload' => ['test' => 'data'],
        ]);

        // Vérifier que le buffer n'est plus vide
        $this->assertFalse($this->buffer->isEmpty());

        // Vider le buffer
        $rows = $this->buffer->drain();
        $this->assertCount(1, $rows);
        $this->assertEquals('TEST', $rows[0]['action']);

        // Vérifier que le buffer est vide après le vidage
        $this->assertTrue($this->buffer->isEmpty());
    }

    /**
     * Test que le buffer peut stocker plusieurs logs
     */
    public function testBufferStoresMultipleLogs(): void
    {
        // Ajouter plusieurs logs au buffer
        for ($i = 0; $i < 5; $i++) {
            $this->buffer->push([
                'user_id' => null,
                'action' => 'TEST',
                'entity' => 'TestEntity',
                'payload' => ['test' => $i],
            ]);
        }

        // Vérifier que le buffer contient 5 logs
        $this->assertFalse($this->buffer->isEmpty());

        // Vider le buffer
        $rows = $this->buffer->drain();
        $this->assertCount(5, $rows);
    }

    /**
     * Test que le buffer vide correctement les logs
     */
    public function testBufferDrain(): void
    {
        // Ajouter des logs au buffer
        $this->buffer->push(['action' => 'TEST1', 'entity' => 'Entity1']);
        $this->buffer->push(['action' => 'TEST2', 'entity' => 'Entity2']);

        // Vider le buffer
        $rows = $this->buffer->drain();

        // Vérifier que les logs sont retournés
        $this->assertCount(2, $rows);
        $this->assertEquals('TEST1', $rows[0]['action']);
        $this->assertEquals('TEST2', $rows[1]['action']);

        // Vérifier que le buffer est vide après le vidage
        $this->assertTrue($this->buffer->isEmpty());

        // Vider à nouveau doit retourner un array vide
        $rows = $this->buffer->drain();
        $this->assertCount(0, $rows);
    }
}

