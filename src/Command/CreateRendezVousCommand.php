<?php

namespace App\Command;

use App\Entity\Medecin;
use App\Entity\Patient;
use App\Entity\RendezVous;
use App\Enum\StatutRendezVous;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'app:create-rendez-vous',
    description: 'Créer des médecins et des rendez-vous pour les patients existants'
)]
class CreateRendezVousCommand extends Command
{
    public function __construct(
        private EntityManagerInterface $em
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        
        $io->title('🏥 Création de médecins et rendez-vous');
        
        // 1. Créer des médecins
        $io->section('👨‍⚕️ Création des médecins');
        
        $medecinsData = [
            ['prenom' => 'Dr. Jean', 'nom' => 'Martin', 'specialite' => 'Médecine générale', 'email' => 'jean.martin@hopital.fr'],
            ['prenom' => 'Dr. Marie', 'nom' => 'Dubois', 'specialite' => 'Cardiologie', 'email' => 'marie.dubois@hopital.fr'],
            ['prenom' => 'Dr. Pierre', 'nom' => 'Durand', 'specialite' => 'Dermatologie', 'email' => 'pierre.durand@hopital.fr'],
            ['prenom' => 'Dr. Sophie', 'nom' => 'Leroy', 'specialite' => 'Pédiatrie', 'email' => 'sophie.leroy@hopital.fr'],
            ['prenom' => 'Dr. Thomas', 'nom' => 'Moreau', 'specialite' => 'Gynécologie', 'email' => 'thomas.moreau@hopital.fr']
        ];
        
        $medecins = [];
        foreach ($medecinsData as $data) {
            $medecin = new Medecin();
            $medecin->setPrenom($data['prenom']);
            $medecin->setNom($data['nom']);
            $medecin->setSpecialite($data['specialite']);
            $medecin->setEmailPro($data['email']);
            
            $this->em->persist($medecin);
            $medecins[] = $medecin;
            
            $io->writeln("  ✅ {$data['prenom']} {$data['nom']} - {$data['specialite']}");
        }
        
        $this->em->flush();
        
        // 2. Récupérer tous les patients
        $io->section('👥 Récupération des patients');
        $patients = $this->em->getRepository(Patient::class)->findAll();
        $io->writeln("  📊 " . count($patients) . " patients trouvés");
        
        // 3. Créer des rendez-vous
        $io->section('📅 Création des rendez-vous');
        
        $statuts = [StatutRendezVous::PLANIFIE, StatutRendezVous::ANNULE, StatutRendezVous::TERMINE];
        
        $rendezVousCrees = 0;
        $dateBase = new \DateTime('2025-01-15 09:00:00');
        
        foreach ($patients as $patient) {
            // Créer 1-3 rendez-vous par patient
            $nbRendezVous = rand(1, 3);
            
            for ($i = 0; $i < $nbRendezVous; $i++) {
                // Date aléatoire dans les 30 prochains jours
                $dateRdv = clone $dateBase;
                $dateRdv->add(new \DateInterval('P' . rand(0, 30) . 'D'));
                $dateRdv->setTime(rand(9, 17), rand(0, 3) * 15); // Heures entre 9h et 17h, par tranches de 15min
                
                // Médecin aléatoire
                $medecin = $medecins[array_rand($medecins)];
                
                // Statut aléatoire
                $statut = $statuts[array_rand($statuts)];
                
                // Durée aléatoire (15, 30, 45, 60 minutes)
                $duree = [15, 30, 45, 60][array_rand([15, 30, 45, 60])];
                
                // Calculer l'heure de fin
                $endAt = clone $dateRdv;
                $endAt->add(new \DateInterval('PT' . $duree . 'M'));
                
                // Motifs aléatoires
                $motifs = [
                    'Consultation de routine',
                    'Contrôle de tension',
                    'Suivi médical',
                    'Première consultation',
                    'Urgence médicale',
                    'Bilan de santé',
                    'Prescription médicamenteuse'
                ];
                $motif = $motifs[array_rand($motifs)];
                
                $rendezVous = new RendezVous();
                $rendezVous->setPatient($patient);
                $rendezVous->setMedecin($medecin);
                $rendezVous->setStartAt($dateRdv);
                $rendezVous->setEndAt($endAt);
                $rendezVous->setStatut($statut);
                $rendezVous->setMotif($motif);
                
                $this->em->persist($rendezVous);
                $rendezVousCrees++;
                
                if ($rendezVousCrees % 10 == 0) {
                    $io->writeln("  📅 $rendezVousCrees rendez-vous créés...");
                }
            }
        }
        
        $this->em->flush();
        
        // 4. Statistiques finales
        $io->section('📊 Statistiques finales');
        
        $nbMedecins = count($medecins);
        $io->writeln("  👨‍⚕️ Médecins créés : $nbMedecins");
        
        $nbRendezVous = $this->em->getRepository(RendezVous::class)->count([]);
        $io->writeln("  📅 Rendez-vous créés : $nbRendezVous");
        
        // Répartition par statut
        $statuts = $this->em->getRepository(RendezVous::class)->createQueryBuilder('r')
            ->select('r.statut, COUNT(r.id) as nb_rdv')
            ->groupBy('r.statut')
            ->orderBy('nb_rdv', 'DESC')
            ->getQuery()
            ->getResult();
        
        $io->writeln("  📈 Répartition par statut :");
        foreach ($statuts as $statut) {
            $statutValue = $statut['statut'] instanceof StatutRendezVous ? $statut['statut']->value : $statut['statut'];
            $io->writeln("    - {$statutValue} : {$statut['nb_rdv']} rendez-vous");
        }
        
        // Répartition par motif
        $motifs = $this->em->getRepository(RendezVous::class)->createQueryBuilder('r')
            ->select('r.motif, COUNT(r.id) as nb_rdv')
            ->where('r.motif IS NOT NULL')
            ->groupBy('r.motif')
            ->orderBy('nb_rdv', 'DESC')
            ->getQuery()
            ->getResult();
        
        $io->writeln("  🏥 Répartition par motif :");
        foreach ($motifs as $motif) {
            $io->writeln("    - {$motif['motif']} : {$motif['nb_rdv']} rendez-vous");
        }
        
        // Top 5 patients avec le plus de rendez-vous
        $topPatients = $this->em->getRepository(RendezVous::class)->createQueryBuilder('r')
            ->select('p.prenom, p.nom, COUNT(r.id) as nb_rdv')
            ->join('r.patient', 'p')
            ->groupBy('p.id, p.prenom, p.nom')
            ->orderBy('nb_rdv', 'DESC')
            ->setMaxResults(5)
            ->getQuery()
            ->getResult();
        
        $io->writeln("  👥 Top 5 patients avec le plus de rendez-vous :");
        foreach ($topPatients as $patient) {
            $io->writeln("    - {$patient['prenom']} {$patient['nom']} : {$patient['nb_rdv']} rendez-vous");
        }
        
        $io->success('✅ Création terminée avec succès !');
        $io->note('🎯 Les patients sont maintenant liés à des rendez-vous.');
        
        return Command::SUCCESS;
    }
}
