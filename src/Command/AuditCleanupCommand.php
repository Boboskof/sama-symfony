<?php

namespace App\Command;

use App\Service\AuditService;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Commande de maintenance: nettoyage des anciens logs d'audit
 *
 * Utilité:
 * - Supprime les logs antérieurs à N jours (rétention configurable) pour
 *   limiter la taille de la base et améliorer les performances de consultation.
 * - Option `--dry-run` pour simuler sans supprimer.
 */
#[AsCommand(
    name: 'app:audit:cleanup',
    description: 'Supprimer les anciens logs d\'audit pour libérer de l\'espace'
)]
class AuditCleanupCommand extends Command
{
    public function __construct(
        private AuditService $auditService
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption(
                'days',
                'd',
                InputOption::VALUE_REQUIRED,
                'Nombre de jours de rétention (défaut: 2555 = 7 ans)',
                2555
            )
            ->addOption(
                'dry-run',
                null,
                InputOption::VALUE_NONE,
                'Simuler la suppression sans l\'exécuter'
            )
            ->addOption(
                'force',
                'f',
                InputOption::VALUE_NONE,
                'Forcer la suppression sans demander de confirmation'
            )
            ->setHelp('
Cette commande supprime les logs d\'audit plus anciens que la date spécifiée.

Exemples:
  php bin/console app:audit:cleanup --days=30
  php bin/console app:audit:cleanup --days=365 --dry-run
            ');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        $days = (int) $input->getOption('days');
        $dryRun = $input->getOption('dry-run');
        $force = $input->getOption('force');

        $io->title('Nettoyage des logs d\'audit');
        $io->info("Suppression des logs antérieurs à {$days} jours");

        if ($dryRun) {
            $io->warning('Mode simulation activé - aucune suppression ne sera effectuée');
        }

        try {
            // Compter les logs à supprimer
            $result = $this->auditService->countLogsToCleanup($days);

            if ($result['count'] === 0) {
                $io->success('Aucun log à supprimer trouvé.');
                return Command::SUCCESS;
            }

            $io->info("Nombre de logs à supprimer : {$result['count']}");
            $io->info("Date de coupure : {$result['cutoff_date']}");

            if ($dryRun) {
                $io->success('Simulation terminée - aucun log supprimé');
                return Command::SUCCESS;
            }

            // Demander confirmation (sauf si --force est utilisé)
            if (!$force && !$io->confirm("Êtes-vous sûr de vouloir supprimer {$result['count']} logs d'audit ?", false)) {
                $io->info('Opération annulée.');
                return Command::SUCCESS;
            }

            // Effectuer la suppression via le service
            $deletedCount = $this->auditService->cleanupOldLogs($days);

            $io->success("Suppression terminée : {$deletedCount} logs supprimés");

            return Command::SUCCESS;

        } catch (\Exception $e) {
            $io->error("Erreur lors du nettoyage : {$e->getMessage()}");
            return Command::FAILURE;
        }
    }
}
