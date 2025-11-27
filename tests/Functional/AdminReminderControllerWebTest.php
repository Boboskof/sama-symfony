<?php

namespace App\Tests\Functional;

use App\Entity\Patient;
use App\Entity\RendezVous;
use App\Service\PlanningService;
use App\Service\CommunicationService;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

class AdminReminderControllerWebTest extends WebTestCase
{
    protected static function getKernelClass(): string
    {
        return \App\Kernel::class;
    }

    public function testDryRunEndpointReturnsProcessedList(): void
    {
        $client = static::createClient();
        $container = static::getContainer();

        // Stub services
        $patient = $this->createConfiguredMock(Patient::class, [
            'getPrenom' => 'Alice',
            'getNom' => 'Martin',
        ]);
        $rdv = $this->createMock(RendezVous::class);
        $rdv->method('getId')->willReturn(\Symfony\Component\Uid\Uuid::v7());
        $rdv->method('getPatient')->willReturn($patient);
        $rdv->method('getStartAt')->willReturn(new \DateTimeImmutable('+22 hours'));
        $rdv->method('getLieu')->willReturn('Cabinet');
        $rdv->method('getMedecin')->willReturn(null);
        $rdv->method('getCreatedBy')->willReturn(null);

        $planningMock = $this->createMock(PlanningService::class);
        $planningMock->method('getPendingReminders')->willReturn([$rdv]);

        $communicationMock = $this->createMock(CommunicationService::class);

        // Override services in test container
        $container->set(PlanningService::class, $planningMock);
        $container->set(CommunicationService::class, $communicationMock);

        // Authenticate via JWT without DB by stubbing the user provider
        $user = new \App\Entity\User();
        $user->setEmail('admin@test.local');
        $user->setPassword('x');
        $user->setPrenom('Admin');
        $user->setNom('Test');
        $user->setRoles(['ROLE_ADMIN']);

        $provider = new class($user) implements \Symfony\Component\Security\Core\User\UserProviderInterface {
            public function __construct(private \Symfony\Component\Security\Core\User\UserInterface $user) {}
            public function loadUserByIdentifier(string $identifier): \Symfony\Component\Security\Core\User\UserInterface { return $this->user; }
            public function refreshUser(\Symfony\Component\Security\Core\User\UserInterface $user): \Symfony\Component\Security\Core\User\UserInterface { return $this->user; }
            public function supportsClass(string $class): bool { return true; }
        };
        $container->set('security.user.provider.concrete.app_user_provider', $provider);

        /** @var \Lexik\Bundle\JWTAuthenticationBundle\Services\JWTTokenManagerInterface $jwt */
        $jwt = $container->get('lexik_jwt_authentication.jwt_manager');
        $token = $jwt->create($user);

        $client->request('POST', '/api/admin/reminders/rendez-vous?dry_run=true&limit=5', server: ['HTTP_Authorization' => 'Bearer '.$token]);

        $this->assertResponseIsSuccessful();
        $data = json_decode($client->getResponse()->getContent(), true);
        $this->assertTrue($data['dry_run']);
        $this->assertSame(1, $data['processed']);
        $this->assertCount(1, $data['items']);
    }
}
