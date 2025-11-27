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
 * Commande de diagnostic: statistiques sur les logs d'audit
 *
 * Utilité:
 * - Affiche des indicateurs (totaux, par utilisateur, action, entité, période)
 *   pour comprendre l'activité récente.
 * - Format `table` (par défaut) ou `json` pour exploitation automatisée.
 */
#[AsCommand(
    name: 'app:audit:stats',
    description: 'Afficher les statistiques des logs d\'audit'
)]
class AuditStatsCommand extends Command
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
                'Nombre de jours à analyser (défaut: 30)',
                30
            )
            ->addOption(
                'format',
                'f',
                InputOption::VALUE_REQUIRED,
                'Format de sortie (table, json)',
                'table'
            )
            ->setHelp('Cette commande affiche des statistiques détaillées sur les logs d\'audit.');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        $days = (int) $input->getOption('days');
        $format = $input->getOption('format');

        $io->title("Statistiques d'audit - {$days} derniers jours");

        try {
            // Utiliser le service pour obtenir les statistiques
            $stats = $this->auditService->getAuditStatisticsDetailed($days);

            $io->info("Période analysée : {$stats['period']['start_date']} à {$stats['period']['end_date']}");

            if ($format === 'json') {
                $this->outputJson($io, $stats);
            } else {
                $this->outputTable(
                    $io,
                    $stats['total_logs'],
                    $stats['by_user'],
                    $stats['by_action'],
                    $stats['by_entity'],
                    $stats['by_period']
                );
            }

            return Command::SUCCESS;

        } catch (\Exception $e) {
            $io->error("Erreur lors de l'analyse : {$e->getMessage()}");
            return Command::FAILURE;
        }
    }

    private function outputTable(SymfonyStyle $io, int $totalLogs, array $userStats, array $actionStats, array $entityStats, array $periodStats): void
    {
        $io->section('Résumé général');
        $io->table(
            ['Métrique', 'Valeur'],
            [
                ['Total des logs', $totalLogs],
                ['Utilisateurs actifs', count($userStats)],
                ['Types d\'actions', count($actionStats)],
                ['Entités modifiées', count($entityStats)]
            ]
        );

        if (!empty($userStats)) {
            $io->section('Top 10 des utilisateurs les plus actifs');
            $tableData = array_map(function ($stat) {
                return [
                    $stat['email'],
                    $stat['prenom'] . ' ' . $stat['nom'],
                    $stat['total_actions']
                ];
            }, array_slice($userStats, 0, 10));

            $io->table(['Email', 'Nom', 'Actions'], $tableData);
        }

        if (!empty($actionStats)) {
            $io->section('Répartition par type d\'action');
            $tableData = array_map(function ($stat) {
                return [$stat['action'], $stat['count']];
            }, $actionStats);

            $io->table(['Action', 'Nombre'], $tableData);
        }

        if (!empty($entityStats)) {
            $io->section('Entités les plus modifiées');
            $tableData = array_map(function ($stat) {
                return [$stat['entityType'], $stat['count']];
            }, $entityStats);

            $io->table(['Entité', 'Modifications'], $tableData);
        }

        if (!empty($periodStats)) {
            $io->section('Activité par jour (7 derniers jours)');
            $recentPeriods = array_slice($periodStats, -7);
            $tableData = array_map(function ($stat) {
                return [$stat['period'], $stat['count']];
            }, $recentPeriods);

            $io->table(['Date', 'Logs'], $tableData);
        }
    }

    private function outputJson(SymfonyStyle $io, array $data): void
    {
        $io->writeln(json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
    }
}
