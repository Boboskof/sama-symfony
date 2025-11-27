<?php

namespace App\Tests\Command;

use App\Command\SendRendezVousRemindersCommand;
use App\Entity\Patient;
use App\Entity\RendezVous;
use App\Entity\User;
use App\Enum\CanalCommunication;
use App\Enum\TypeCommunication;
use App\Service\PlanningService;
use App\Repository\RendezVousRepository;
use App\Repository\UserRepository;
use App\Service\CommunicationService;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Symfony\Component\Console\Tester\CommandTester;

class SendRendezVousRemindersCommandTest extends TestCase
{
    public function testDryRunDoesNotSendAndMarksNothing(): void
    {
        $planning = $this->createMock(PlanningService::class);
        $communication = $this->createMock(CommunicationService::class);
        $rdvRepo = $this->createMock(RendezVousRepository::class);
        $userRepo = $this->createMock(UserRepository::class);
        $em = $this->createMock(EntityManagerInterface::class);
        $logger = $this->createMock(LoggerInterface::class);

        $patient = $this->createConfiguredMock(Patient::class, [
            'getPrenom' => 'John',
            'getNom' => 'Doe',
        ]);

        $rdv = $this->createMock(RendezVous::class);
        $rdv->method('getId')->willReturn(\Symfony\Component\Uid\Uuid::v7());
        $rdv->method('getPatient')->willReturn($patient);
        $rdv->method('getStartAt')->willReturn(new \DateTimeImmutable('+23 hours'));
        $rdv->method('getLieu')->willReturn('Cabinet A');
        $rdv->method('getMedecin')->willReturn(null);
        $rdv->method('getCreatedBy')->willReturn(null);

        $planning->method('getPendingReminders')->willReturn([$rdv]);

        $communication->expects($this->never())->method('sendCommunication');
        $planning->expects($this->never())->method('markReminderSent');

        $command = new SendRendezVousRemindersCommand($planning, $communication, $rdvRepo, $userRepo, $em, $logger);
        $tester = new CommandTester($command);
        $exit = $tester->execute(['--dry-run' => true, '--limit' => 10]);

        $this->assertSame(0, $exit);
        $this->assertStringContainsString('DRY-RUN', $tester->getDisplay());
    }

    public function testRealSendCallsCommunicationAndMarksSent(): void
    {
        $planning = $this->createMock(PlanningService::class);
        $communication = $this->createMock(CommunicationService::class);
        $rdvRepo = $this->createMock(RendezVousRepository::class);
        $userRepo = $this->createMock(UserRepository::class);
        $em = $this->createMock(EntityManagerInterface::class);
        $logger = $this->createMock(LoggerInterface::class);

        $patient = $this->createConfiguredMock(Patient::class, [
            'getPrenom' => 'Jane',
            'getNom' => 'Smith',
        ]);
        $creator = $this->createConfiguredMock(User::class, []);

        $rdv = $this->createMock(RendezVous::class);
        $rdv->method('getId')->willReturn(\Symfony\Component\Uid\Uuid::v7());
        $rdv->method('getPatient')->willReturn($patient);
        $rdv->method('getStartAt')->willReturn(new \DateTimeImmutable('+23 hours'));
        $rdv->method('getLieu')->willReturn('Cabinet B');
        $rdv->method('getMedecin')->willReturn(null);
        $rdv->method('getCreatedBy')->willReturn($creator);

        $planning->method('getPendingReminders')->willReturn([$rdv]);

        $communication->expects($this->once())
            ->method('sendCommunication')
            ->with(
                $this->identicalTo($patient),
                $this->equalTo(TypeCommunication::RAPPEL_RDV),
                $this->equalTo(CanalCommunication::EMAIL),
                $this->isType('array'),
                $this->identicalTo($creator),
                $this->identicalTo($rdv)
            );

        $planning->expects($this->once())->method('markReminderSent')->with($this->identicalTo($rdv));

        $command = new SendRendezVousRemindersCommand($planning, $communication, $rdvRepo, $userRepo, $em, $logger);
        $tester = new CommandTester($command);
        $exit = $tester->execute(['--canal' => 'EMAIL', '--limit' => 10]);

        $this->assertSame(0, $exit);
        $this->assertStringContainsString('Rappel envoyé', $tester->getDisplay());
    }
}
