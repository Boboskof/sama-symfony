<?php

namespace App\Command;

use App\Entity\Document;
use App\Service\DocumentStorageService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'app:test-document-archive',
    description: 'Teste la fonctionnalité d\'archivage des documents'
)]
class TestDocumentArchiveCommand extends Command
{
    public function __construct(
        private EntityManagerInterface $em,
        private DocumentStorageService $documentStorageService
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('document-id', null, InputOption::VALUE_OPTIONAL, 'ID du document à tester')
            ->addOption('list', null, InputOption::VALUE_NONE, 'Lister les documents disponibles');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        // Si on veut juste lister les documents
        if ($input->getOption('list')) {
            $documents = $this->em->getRepository(Document::class)->findBy([], ['uploadedAt' => 'DESC'], 10);
            
            if (empty($documents)) {
                $io->warning('Aucun document trouvé dans la base de données.');
                return Command::SUCCESS;
            }

            $io->title('Documents disponibles (10 premiers)');
            $rows = [];
            foreach ($documents as $doc) {
                $rows[] = [
                    $doc->getId(),
                    $doc->getOriginalName() ?? 'N/A',
                    $doc->getType(),
                    $doc->getArchivedAt() ? 'Oui' : 'Non',
                    $doc->getArchivedAt()?->format('Y-m-d H:i:s') ?? 'N/A'
                ];
            }
            $io->table(
                ['ID', 'Nom', 'Type', 'Archivé', 'Date archivage'],
                $rows
            );
            return Command::SUCCESS;
        }

        $documentId = $input->getOption('document-id');

        // Si pas d'ID fourni, prendre le premier document disponible
        if (!$documentId) {
            $document = $this->em->getRepository(Document::class)->findOneBy([]);
            if (!$document) {
                $io->error('Aucun document trouvé dans la base de données. Utilisez --list pour voir les documents disponibles.');
                return Command::FAILURE;
            }
            $documentId = $document->getId();
            $io->info("Aucun ID fourni, utilisation du premier document trouvé: {$documentId}");
        } else {
            $document = $this->em->getRepository(Document::class)->find($documentId);
            if (!$document) {
                $io->error("Document avec l'ID {$documentId} non trouvé.");
                return Command::FAILURE;
            }
        }

        $io->title('Test d\'archivage de document');
        $io->section('État initial');
        $io->table(
            ['Propriété', 'Valeur'],
            [
                ['ID', (string) $document->getId()],
                ['Nom', $document->getOriginalName() ?? 'N/A'],
                ['Type', $document->getType()],
                ['Archivé', $document->getArchivedAt() ? 'Oui' : 'Non'],
                ['Date archivage', $document->getArchivedAt()?->format('Y-m-d H:i:s') ?? 'N/A'],
            ]
        );

        // Test d'archivage
        $wasArchived = $document->getArchivedAt() !== null;
        
        if ($wasArchived) {
            $io->section('Test de restauration (le document est actuellement archivé)');
            try {
                $document = $this->documentStorageService->restoreDocument($document);
                $this->em->refresh($document);
                
                $io->success('Document restauré avec succès !');
                $io->table(
                    ['Propriété', 'Valeur'],
                    [
                        ['Archivé', $document->getArchivedAt() ? 'Oui' : 'Non'],
                        ['Date archivage', $document->getArchivedAt()?->format('Y-m-d H:i:s') ?? 'null'],
                    ]
                );
            } catch (\Exception $e) {
                $io->error('Erreur lors de la restauration: ' . $e->getMessage());
                return Command::FAILURE;
            }

            // Maintenant tester l'archivage
            $io->section('Test d\'archivage');
            try {
                $document = $this->documentStorageService->archiveDocument($document);
                $this->em->refresh($document);
                
                $io->success('Document archivé avec succès !');
                $io->table(
                    ['Propriété', 'Valeur'],
                    [
                        ['Archivé', $document->getArchivedAt() ? 'Oui' : 'Non'],
                        ['Date archivage', $document->getArchivedAt()?->format('Y-m-d H:i:s') ?? 'null'],
                    ]
                );
            } catch (\Exception $e) {
                $io->error('Erreur lors de l\'archivage: ' . $e->getMessage());
                return Command::FAILURE;
            }
        } else {
            $io->section('Test d\'archivage');
            try {
                $document = $this->documentStorageService->archiveDocument($document);
                $this->em->refresh($document);
                
                $io->success('Document archivé avec succès !');
                $io->table(
                    ['Propriété', 'Valeur'],
                    [
                        ['Archivé', $document->getArchivedAt() ? 'Oui' : 'Non'],
                        ['Date archivage', $document->getArchivedAt()?->format('Y-m-d H:i:s') ?? 'null'],
                    ]
                );
            } catch (\Exception $e) {
                $io->error('Erreur lors de l\'archivage: ' . $e->getMessage());
                return Command::FAILURE;
            }

            // Maintenant tester la restauration
            $io->section('Test de restauration');
            try {
                $document = $this->documentStorageService->restoreDocument($document);
                $this->em->refresh($document);
                
                $io->success('Document restauré avec succès !');
                $io->table(
                    ['Propriété', 'Valeur'],
                    [
                        ['Archivé', $document->getArchivedAt() ? 'Oui' : 'Non'],
                        ['Date archivage', $document->getArchivedAt()?->format('Y-m-d H:i:s') ?? 'null'],
                    ]
                );
            } catch (\Exception $e) {
                $io->error('Erreur lors de la restauration: ' . $e->getMessage());
                return Command::FAILURE;
            }
        }

        $io->success('Tous les tests sont passés avec succès ! ✅');
        return Command::SUCCESS;
    }
}

