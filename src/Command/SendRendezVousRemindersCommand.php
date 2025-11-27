<?php

namespace App\Command;

use App\Enum\CanalCommunication;
use App\Service\CommunicationService;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Scheduler\Attribute\AsPeriodicTask;

/**
 * Commande pour envoyer automatiquement les rappels de rendez-vous
 *
 * Cette commande envoie des rappels pour les rendez-vous qui ont lieu dans les 24 prochaines heures
 * et qui n'ont pas encore reçu de rappel.
 *
 * Planification:
 * - Exécutée automatiquement toutes les heures via le scheduler Symfony
 * - Peut également être exécutée manuellement via la ligne de commande
 */
#[AsCommand(
    name: 'app:reminders:send',
    description: 'Envoyer automatiquement les rappels de rendez-vous (24h avant)'
)]
#[AsPeriodicTask(
    frequency: '1 hour',
    schedule: 'default'
)]
class SendRendezVousRemindersCommand extends Command
{
    public function __construct(
        private readonly CommunicationService $communicationService
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption(
                'dry-run',
                null,
                InputOption::VALUE_NONE,
                'Simuler l\'envoi sans envoyer réellement les rappels'
            )
            ->addOption(
                'limit',
                'l',
                InputOption::VALUE_REQUIRED,
                'Nombre maximum de rappels à envoyer (défaut: 100)',
                100
            )
            ->addOption(
                'canal',
                'c',
                InputOption::VALUE_REQUIRED,
                'Canal de communication (EMAIL, SMS, COURRIER). Défaut: EMAIL',
                'EMAIL'
            );
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        
        $dryRun = $input->getOption('dry-run');
        $limit = (int) $input->getOption('limit');
        $canalRaw = strtoupper((string) $input->getOption('canal'));
        $canal = CanalCommunication::tryFrom($canalRaw) ?? CanalCommunication::EMAIL;

        if ($dryRun) {
            $io->note('Mode simulation activé - aucun rappel ne sera envoyé');
        }

        $io->info(sprintf(
            'Recherche des rendez-vous nécessitant un rappel (canal: %s, limite: %d)...',
            $canal->value,
            $limit
        ));

        try {
            $result = $this->communicationService->sendAutomaticReminders($limit, $canal, $dryRun);

            if ($result['total'] === 0) {
                $io->success('Aucun rappel à envoyer');
                return Command::SUCCESS;
            }

            $processed = count($result['processed']);
            $errors = count($result['errors']);

            if ($errors > 0) {
                $io->warning(sprintf(
                    '%d rappel(s) envoyé(s), %d erreur(s)',
                    $processed,
                    $errors
                ));
                
                foreach ($result['errors'] as $error) {
                    $io->error($error);
                }
            } else {
                $io->success(sprintf(
                    '%d rappel(s) envoyé(s) avec succès',
                    $processed
                ));
            }

            if ($io->isVerbose()) {
                $io->section('Détails des rappels envoyés:');
                $io->table(
                    ['ID RDV', 'Date', 'Patient', 'Email', 'Statut'],
                    array_map(function ($item) {
                        return [
                            $item['rdv_id'] ?? 'N/A',
                            $item['start_at'] ?? 'N/A',
                            $item['patient'] ?? 'N/A',
                            $item['email'] ?? 'N/A',
                            $item['dry_run'] ?? false ? 'Simulation' : 'Envoyé'
                        ];
                    }, $result['processed'])
                );
            }

            return Command::SUCCESS;
        } catch (\Exception $e) {
            $io->error(sprintf(
                'Erreur lors de l\'envoi des rappels: %s',
                $e->getMessage()
            ));
            
            if ($io->isVerbose()) {
                $io->error($e->getTraceAsString());
            }

            return Command::FAILURE;
        }
    }
}










