<?php

namespace App\Command;

use App\Entity\Patient;
use App\Entity\Mutuelle;
use App\Entity\Couverture;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'app:create-couvertures',
    description: 'Créer des couvertures mutuelles pour les patients existants'
)]
class CreateCouverturesCommand extends Command
{
    public function __construct(
        private EntityManagerInterface $entityManager
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        
        $io->title('🏥 Création des couvertures mutuelles pour les patients');

        // Récupérer tous les patients
        $patients = $this->entityManager->getRepository(Patient::class)->findAll();
        $mutuelles = $this->entityManager->getRepository(Mutuelle::class)->findAll();
        
        if (empty($patients)) {
            $io->error('Aucun patient trouvé dans la base de données');
            return Command::FAILURE;
        }
        
        if (empty($mutuelles)) {
            $io->error('Aucune mutuelle trouvée dans la base de données');
            return Command::FAILURE;
        }

        $io->info(sprintf('📊 %d patients trouvés', count($patients)));
        $io->info(sprintf('🏥 %d mutuelles trouvées', count($mutuelles)));

        $couverturesCreees = 0;
        $errors = [];

        foreach ($patients as $patient) {
            try {
                // Vérifier si le patient a déjà des couvertures
                $existingCouvertures = $this->entityManager->getRepository(Couverture::class)
                    ->findBy(['patient' => $patient]);
                
                if (!empty($existingCouvertures)) {
                    $io->note(sprintf('⏭️  Patient %s %s a déjà %d couverture(s)', 
                        $patient->getPrenom(), 
                        $patient->getNom(), 
                        count($existingCouvertures)
                    ));
                    continue;
                }

                // Sélectionner une mutuelle aléatoire
                $mutuelle = $mutuelles[array_rand($mutuelles)];
                
                // Créer une couverture
                $couverture = new Couverture();
                $couverture->setPatient($patient);
                $couverture->setMutuelle($mutuelle);
                $couverture->setDateDebut(new \DateTime());
                
                // Date de fin aléatoire (entre 6 mois et 2 ans)
                $dateFin = new \DateTime();
                $dateFin->add(new \DateInterval('P' . rand(180, 730) . 'D'));
                $couverture->setDateFin($dateFin);
                
                // Numéro adhérent fictif
                $couverture->setNumeroAdherent('ADH' . str_pad(rand(1, 999999), 6, '0', STR_PAD_LEFT));
                
                // Statut valide aléatoire (majoritairement true)
                $valideOptions = [true, true, true, false]; // 75% de chance d'être valide
                $couverture->setValide($valideOptions[array_rand($valideOptions)]);

                $this->entityManager->persist($couverture);
                $couverturesCreees++;

                $io->text(sprintf('✅ Couverture créée pour %s %s - %s (%s)', 
                    $patient->getPrenom(), 
                    $patient->getNom(),
                    $mutuelle->getNom(),
                    $couverture->isValide() ? 'Valide' : 'Invalide'
                ));

            } catch (\Exception $e) {
                $errors[] = sprintf('Erreur pour patient %s %s: %s', 
                    $patient->getPrenom(), 
                    $patient->getNom(), 
                    $e->getMessage()
                );
                $io->error(sprintf('❌ Erreur pour %s %s: %s', 
                    $patient->getPrenom(), 
                    $patient->getNom(), 
                    $e->getMessage()
                ));
            }
        }

        // Sauvegarder en base
        try {
            $this->entityManager->flush();
            $io->success(sprintf('🎉 %d couvertures créées avec succès !', $couverturesCreees));
        } catch (\Exception $e) {
            $io->error('Erreur lors de la sauvegarde: ' . $e->getMessage());
            return Command::FAILURE;
        }

        // Afficher les erreurs s'il y en a
        if (!empty($errors)) {
            $io->warning('⚠️  Erreurs rencontrées:');
            foreach ($errors as $error) {
                $io->text('  - ' . $error);
            }
        }

        // Statistiques finales
        $totalCouvertures = $this->entityManager->getRepository(Couverture::class)->count([]);
        $io->info(sprintf('📊 Total couvertures en base: %d', $totalCouvertures));

        // Afficher la répartition par statut valide
        $stats = $this->entityManager->createQuery(
            'SELECT c.valide, COUNT(c.id) as nb FROM App\Entity\Couverture c GROUP BY c.valide'
        )->getResult();

        $io->section('📈 Répartition par statut:');
        foreach ($stats as $stat) {
            $status = $stat['valide'] ? 'Valides' : 'Invalides';
            $io->text(sprintf('  %s: %d couvertures', $status, $stat['nb']));
        }

        return Command::SUCCESS;
    }
}
