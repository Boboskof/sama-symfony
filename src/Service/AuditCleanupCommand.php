<?php

namespace App\Service;

use App\Service\AuditService;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(
    name: 'app:audit:cleanup',
    description: 'Supprime les anciens logs d\'audit selon la politique de rétention',
)]
class AuditCleanupCommand extends Command
{
    public function __construct(private AuditService $auditService)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption(
                'days',
                null,
                InputOption::VALUE_OPTIONAL,
                'Nombre de jours de rétention (par défaut 2555 ≈ 7 ans)',
                2555
            );
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $days = (int) $input->getOption('days');
        $deleted = $this->auditService->cleanupOldLogs($days);

        $output->writeln(sprintf('Ancien logs supprimés: %d (rétention: %d jours)', $deleted, $days));

        return Command::SUCCESS;
    }
}
