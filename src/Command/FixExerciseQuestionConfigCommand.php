<?php

namespace App\Command;

use App\Entity\ExerciseQuestion;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'app:fix-exercise-question-config',
    description: 'Corrige les configurations de scoring incorrectes dans les questions d\'exercices'
)]
class FixExerciseQuestionConfigCommand extends Command
{
    public function __construct(
        private EntityManagerInterface $em
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('question-id', null, InputOption::VALUE_OPTIONAL, 'ID de la question à corriger')
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Afficher les corrections sans les appliquer');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $dryRun = $input->getOption('dry-run');
        $questionId = $input->getOption('question-id');

        $qb = $this->em->getRepository(ExerciseQuestion::class)->createQueryBuilder('q');
        if ($questionId) {
            $qb->andWhere('q.id = :id')->setParameter('id', $questionId);
        }

        $questions = $qb->getQuery()->getResult();
        $fixed = 0;
        $wouldFix = 0;

        foreach ($questions as $question) {
            $config = $question->getConfig();
            if (!is_array($config) || !isset($config['scoring'])) {
                continue;
            }

            $scoring = $config['scoring'];
            $needsFix = false;
            $fixes = [];

            // Vérifier min_score
            if (isset($scoring['min_score']) && isset($scoring['max_score'])) {
                if ($scoring['min_score'] >= $scoring['max_score']) {
                    $needsFix = true;
                    $fixes[] = "min_score ({$scoring['min_score']}) >= max_score ({$scoring['max_score']}), corrigé à 0";
                    $scoring['min_score'] = 0;
                }
            }

            // Vérifier points_per_bad pour mode per_option
            if (($scoring['mode'] ?? '') === 'per_option' && isset($scoring['points_per_bad'])) {
                if ($scoring['points_per_bad'] > 0) {
                    $needsFix = true;
                    $oldValue = $scoring['points_per_bad'];
                    $scoring['points_per_bad'] = -abs($scoring['points_per_bad']); // Forcer négatif
                    $fixes[] = "points_per_bad ({$oldValue}) est positif, corrigé à {$scoring['points_per_bad']}";
                }
            }

            if ($needsFix) {
                $io->section("Question: " . (string) $question->getId());
                $io->text("Prompt: " . substr($question->getPrompt(), 0, 80) . "...");
                foreach ($fixes as $fix) {
                    $io->warning($fix);
                }

                if ($dryRun) {
                    $wouldFix++;
                } else {
                    $config['scoring'] = $scoring;
                    $question->setConfig($config);
                    $this->em->persist($question);
                    $fixed++;
                }
            }
        }

        if (!$dryRun && $fixed > 0) {
            $this->em->flush();
            $io->success("{$fixed} question(s) corrigée(s)");
        } elseif ($dryRun && $wouldFix > 0) {
            $io->info("Mode dry-run : {$wouldFix} question(s) seraient corrigée(s)");
        } else {
            $io->info("Aucune correction nécessaire");
        }

        return Command::SUCCESS;
    }
}

