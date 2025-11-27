<?php

namespace App\Command;

use App\Repository\AuditLogRepository;
use App\Service\AuditMessageBuilder;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Commande pour régénérer les messages d'audit avec le nom du patient.
 *
 * Cette commande met à jour les logs d'audit existants qui n'ont pas de message
 * ou qui ont un message obsolète, en utilisant AuditMessageBuilder pour générer
 * des messages incluant le nom du patient.
 */
#[AsCommand(
    name: 'app:audit:regenerate-messages',
    description: 'Régénérer les messages d\'audit pour inclure le nom du patient'
)]
class RegenerateAuditMessagesCommand extends Command
{
    public function __construct(
        private AuditLogRepository $auditLogRepository,
        private AuditMessageBuilder $messageBuilder,
        private EntityManagerInterface $entityManager
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Afficher les changements sans les appliquer')
            ->addOption('limit', 'l', InputOption::VALUE_OPTIONAL, 'Nombre maximum de logs à traiter', '100')
            ->addOption('force', 'f', InputOption::VALUE_NONE, 'Forcer la régénération même si un message existe déjà')
            ->addOption('entity-type', null, InputOption::VALUE_OPTIONAL, 'Filtrer par type d\'entité (Document, RendezVous, etc.)')
        ;
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $dryRun = $input->getOption('dry-run');
        $limit = (int) $input->getOption('limit');
        $force = $input->getOption('force');
        $entityType = $input->getOption('entity-type');

        $io->title('Régénération des messages d\'audit');

        // Construire la requête
        $qb = $this->auditLogRepository->createQueryBuilder('al')
            ->where('al.action IN (:actions)')
            ->setParameter('actions', ['CREATE', 'UPDATE', 'DELETE']);

        // Filtrer par type d'entité si spécifié
        if ($entityType) {
            $qb->andWhere('al.entityType = :entityType')
                ->setParameter('entityType', $entityType);
        } else {
            // Par défaut, ne traiter que les entités liées à un patient
            $qb->andWhere('al.entityType IN (:entityTypes)')
                ->setParameter('entityTypes', [
                    'App\\Entity\\Document',
                    'App\\Entity\\RendezVous',
                    'App\\Entity\\Communication',
                    'App\\Entity\\Couverture',
                    'App\\Entity\\Hospitalisation',
                    'App\\Entity\\Patient'
                ]);
        }

        // Filtrer les logs sans message ou forcer la régénération
        if (!$force) {
            $qb->andWhere('al.message IS NULL OR al.message = \'\'');
        }

        $qb->orderBy('al.createdAt', 'DESC')
            ->setMaxResults($limit);

        $logs = $qb->getQuery()->getResult();

        if (empty($logs)) {
            $io->success('Aucun log à traiter.');
            return Command::SUCCESS;
        }

        $io->info(sprintf('Traitement de %d log(s)...', count($logs)));

        $updated = 0;
        $skipped = 0;
        $errors = 0;

        foreach ($logs as $log) {
            try {
                $oldMessage = $log->getMessage();
                
                // Régénérer le message
                $newMessage = $this->messageBuilder->build($log);
                
                // Vérifier si le message a changé
                if ($oldMessage === $newMessage && !$force) {
                    $skipped++;
                    continue;
                }

                if ($dryRun) {
                    $io->writeln(sprintf(
                        '<info>Log #%s</info> (%s - %s)',
                        $log->getId(),
                        $log->getEntityType(),
                        $log->getAction()
                    ));
                    if ($oldMessage) {
                        $io->writeln(sprintf('  Ancien: %s', $oldMessage));
                    }
                    $io->writeln(sprintf('  Nouveau: %s', $newMessage));
                    $io->newLine();
                } else {
                    $log->setMessage($newMessage);
                    $this->entityManager->persist($log);
                }

                $updated++;

                // Vérifier si le nouveau message contient le nom du patient
                $hasPatientName = strpos($newMessage, 'pour le patient') !== false ||
                                  strpos($newMessage, 'patient "') !== false ||
                                  strpos($newMessage, 'patient #') !== false ||
                                  strpos($newMessage, '– ') !== false; // Format avec tiret

                if (!$hasPatientName && in_array($log->getEntityType(), [
                    'App\\Entity\\Document',
                    'App\\Entity\\RendezVous',
                    'App\\Entity\\Communication',
                    'App\\Entity\\Couverture',
                    'App\\Entity\\Hospitalisation'
                ])) {
                    $io->warning(sprintf(
                        'Le message pour %s (%s) ne contient pas de nom de patient: %s',
                        $log->getEntityType(),
                        $log->getAction(),
                        $newMessage
                    ));
                }
            } catch (\Exception $e) {
                $errors++;
                $io->error(sprintf(
                    'Erreur pour le log #%s: %s',
                    $log->getId(),
                    $e->getMessage()
                ));
            }
        }

        if (!$dryRun && $updated > 0) {
            $this->entityManager->flush();
            $io->success(sprintf('%d message(s) mis à jour.', $updated));
        } elseif ($dryRun) {
            $io->note(sprintf(
                'Mode dry-run: %d message(s) seraient mis à jour.',
                $updated
            ));
        }

        if ($skipped > 0) {
            $io->info(sprintf('%d log(s) ignoré(s) (déjà à jour).', $skipped));
        }

        if ($errors > 0) {
            $io->warning(sprintf('%d erreur(s) rencontrée(s).', $errors));
        }

        return Command::SUCCESS;
    }
}









