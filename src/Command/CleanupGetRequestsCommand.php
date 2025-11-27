<?php

namespace App\Command;

use Doctrine\DBAL\Connection;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'app:audit:cleanup-get-requests',
    description: 'Supprimer les anciens logs d\'audit HTTP_REQUEST (GET, POST, etc.)'
)]
class CleanupGetRequestsCommand extends Command
{
    public function __construct(
        private Connection $connection
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('all', 'a', InputOption::VALUE_NONE, 'Supprimer tous les logs HTTP_REQUEST (GET, POST, PUT, etc.)')
            ->addOption('method', 'm', InputOption::VALUE_OPTIONAL, 'Supprimer uniquement les logs avec une méthode spécifique (GET, POST, etc.)', 'GET')
            ->addOption('force', 'f', InputOption::VALUE_NONE, 'Forcer la suppression sans demander de confirmation')
        ;
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        $all = $input->getOption('all');
        $method = $input->getOption('method');
        $force = $input->getOption('force');

        if ($all) {
            $io->title('Nettoyage de tous les logs HTTP_REQUEST');
        } else {
            $io->title("Nettoyage des logs HTTP_REQUEST avec méthode {$method}");
        }

        try {
            if ($all) {
                // Compter tous les HTTP_REQUEST
                $count = $this->connection->executeQuery(
                    "SELECT COUNT(*) FROM audit_logs WHERE action = 'HTTP_REQUEST'"
                )->fetchOne();

                if ($count == 0) {
                    $io->success('Aucun log HTTP_REQUEST à supprimer.');
                    return Command::SUCCESS;
                }

                $io->info("Nombre de logs HTTP_REQUEST à supprimer : {$count}");

                if (!$force && !$io->confirm("Êtes-vous sûr de vouloir supprimer tous les {$count} logs HTTP_REQUEST ?", false)) {
                    $io->info('Opération annulée.');
                    return Command::SUCCESS;
                }

                // Supprimer tous les HTTP_REQUEST
                $deleted = $this->connection->executeStatement(
                    "DELETE FROM audit_logs WHERE action = 'HTTP_REQUEST'"
                );
            } else {
                // Compter les logs avec la méthode spécifiée
                $count = $this->connection->executeQuery(
                    "SELECT COUNT(*) FROM audit_logs WHERE action = 'HTTP_REQUEST' AND payload::text LIKE ?",
                    ["%\"method\":\"{$method}\"%"]
                )->fetchOne();

                if ($count == 0) {
                    $io->success("Aucun log HTTP_REQUEST avec méthode {$method} à supprimer.");
                    return Command::SUCCESS;
                }

                $io->info("Nombre de logs HTTP_REQUEST ({$method}) à supprimer : {$count}");

                // Supprimer les logs avec la méthode spécifiée
                $deleted = $this->connection->executeStatement(
                    "DELETE FROM audit_logs WHERE action = 'HTTP_REQUEST' AND payload::text LIKE ?",
                    ["%\"method\":\"{$method}\"%"]
                );
            }

            $io->success("Suppression terminée : {$deleted} logs supprimés");

            return Command::SUCCESS;
        } catch (\Exception $e) {
            $io->error("Erreur lors du nettoyage : {$e->getMessage()}");
            return Command::FAILURE;
        }
    }
}

