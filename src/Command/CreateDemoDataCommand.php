<?php

namespace App\Command;

use App\Entity\Couverture;
use App\Entity\Document;
use App\Entity\Hospitalisation;
use App\Entity\Medecin;
use App\Entity\Mutuelle;
use App\Entity\Patient;
use App\Entity\RendezVous;
use App\Entity\User;
use App\Enum\Genre;
use App\Enum\StatutHospitalisation;
use App\Enum\StatutPatient;
use App\Enum\StatutRendezVous;
use App\Enum\TypeDocumentMedical;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Commande pour créer des données de démonstration pour les exercices pratiques.
 *
 * Crée :
 * - Patients avec différents profils (mineur, dossier incomplet, sécu invalide, etc.)
 * - Rendez-vous variés
 * - Hospitalisations (dont une avec pré-admission partielle)
 * - Documents (certains manquants pour simuler des dossiers incomplets)
 * - Agenda médecin bien rempli
 */
#[AsCommand(
    name: 'app:create-demo-data',
    description: 'Crée des données de démonstration pour les exercices pratiques (patients, RDV, hospitalisations, documents)'
)]
class CreateDemoDataCommand extends Command
{
    public function __construct(
        private EntityManagerInterface $em
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $io->title('Création des données de démonstration');

        // Récupérer ou créer un formateur pour être le créateur
        $formateur = $this->em->getRepository(User::class)->findOneBy(['email' => 'formateur@fake.com']);
        if (!$formateur) {
            $io->error('Formateur non trouvé. Lancez d\'abord les fixtures (php bin/console doctrine:fixtures:load)');
            return Command::FAILURE;
        }

        // 1. Patient avec dossier incomplet (manque carte identité et mutuelle)
        $io->section('1. Patient avec dossier incomplet');
        $patientIncomplet = $this->createPatient(
            nom: 'Durand',
            prenom: 'Claire',
            genre: Genre::Mme,
            dateNaissance: new \DateTime('1990-05-20'),
            numeroSecu: '2 90 05 75 111 222 33',
            email: 'claire.durand@demo.com',
            telephone: '06 11 22 33 44',
            ville: 'Paris',
            codePostal: '75015',
            createdBy: $formateur
        );
        // Pas de carte identité, pas de mutuelle → dossier incomplet
        $io->success("Patient créé : {$patientIncomplet->getPrenom()} {$patientIncomplet->getNom()} (dossier incomplet)");

        // 2. Patient avec numéro de sécu invalide (format faux)
        $io->section('2. Patient avec numéro de sécu invalide');
        $patientSecuFaux = $this->createPatient(
            nom: 'Moreau',
            prenom: 'Antoine',
            genre: Genre::Mr,
            dateNaissance: new \DateTime('1985-12-10'),
            numeroSecu: '1 85 12 99 999 999 99', // Format invalide (département 99)
            email: 'antoine.moreau@demo.com',
            telephone: '06 99 88 77 66',
            ville: 'Lyon',
            codePostal: '69001',
            createdBy: $formateur
        );
        $io->success("Patient créé : {$patientSecuFaux->getPrenom()} {$patientSecuFaux->getNom()} (sécu invalide)");

        // 3. Patient mineur
        $io->section('3. Patient mineur');
        $patientMineur = $this->createPatient(
            nom: 'Petit',
            prenom: 'Lucas',
            genre: Genre::Mr,
            dateNaissance: new \DateTime('2015-08-15'), // 10 ans
            numeroSecu: '1 15 08 75 444 555 66',
            email: null, // Mineur, pas d'email
            telephone: '06 44 55 66 77',
            ville: 'Paris',
            codePostal: '75012',
            createdBy: $formateur
        );
        $patientMineur->setContactUrgenceNom('Petit Marie');
        $patientMineur->setContactUrgenceTelephone('06 77 88 99 00');
        $this->em->persist($patientMineur);
        $io->success("Patient mineur créé : {$patientMineur->getPrenom()} {$patientMineur->getNom()} (né le {$patientMineur->getDateNaissance()->format('d/m/Y')})");

        // 4. Patient "Mme X" (anonyme pour exercices)
        $io->section('4. Patient anonyme (Mme X)');
        $patientX = $this->createPatient(
            nom: 'X',
            prenom: 'Marie',
            genre: Genre::Mme,
            dateNaissance: new \DateTime('1988-03-22'),
            numeroSecu: '2 88 03 75 777 888 99',
            email: 'marie.x@demo.com',
            telephone: '06 77 88 99 11',
            ville: 'Paris',
            codePostal: '75010',
            createdBy: $formateur
        );
        $io->success("Patient créé : {$patientX->getPrenom()} {$patientX->getNom()}");

        // 5. Patient "M. Y" (anonyme pour exercices)
        $io->section('5. Patient anonyme (M. Y)');
        $patientY = $this->createPatient(
            nom: 'Y',
            prenom: 'Jean',
            genre: Genre::Mr,
            dateNaissance: new \DateTime('1975-11-05'),
            numeroSecu: '1 75 11 75 333 444 55',
            email: 'jean.y@demo.com',
            telephone: '06 33 44 55 66',
            ville: 'Paris',
            codePostal: '75020',
            createdBy: $formateur
        );
        $io->success("Patient créé : {$patientY->getPrenom()} {$patientY->getNom()}");

        $this->em->flush();

        // 6. Rendez-vous variés
        $io->section('6. Création de rendez-vous variés');
        $this->createRendezVous($patientIncomplet, new \DateTime('+1 day 09:00'), new \DateTime('+1 day 09:30'), 'Consultation de routine', $formateur);
        $this->createRendezVous($patientSecuFaux, new \DateTime('+1 day 10:00'), new \DateTime('+1 day 10:30'), 'Vérification dossier', $formateur);
        $this->createRendezVous($patientMineur, new \DateTime('+2 days 14:00'), new \DateTime('+2 days 14:30'), 'Consultation pédiatrique', $formateur);
        $this->createRendezVous($patientX, new \DateTime('+3 days 11:00'), new \DateTime('+3 days 11:30'), 'Suivi', $formateur);
        $this->createRendezVous($patientY, new \DateTime('+4 days 15:00'), new \DateTime('+4 days 15:30'), 'Bilan annuel', $formateur);
        $io->success('5 rendez-vous créés');

        // 7. Hospitalisations
        $io->section('7. Création d\'hospitalisations');
        $medecin = $this->em->getRepository(Medecin::class)->findOneBy(['emailPro' => 'luc.girard@cabinet.local']);
        $medecinNom = $medecin ? ($medecin->getPrenom() . ' ' . $medecin->getNom()) : 'Dr. Girard';

        // Hospitalisation complète (planifiée avec dates)
        $hospComplete = new Hospitalisation();
        $hospComplete->setPatient($patientX)
            ->setPlannedAdmissionDate(new \DateTime('+5 days'))
            ->setPlannedDischargeDate(new \DateTime('+7 days'))
            ->setMotifAdministratif('Chirurgie programmée')
            ->setUniteService('Chirurgie générale')
            ->setStatut(StatutHospitalisation::PLANIFIEE)
            ->setDecisionPar($medecinNom)
            ->setDecisionAt(new \DateTime())
            ->setCreatedBy($formateur);
        $this->em->persist($hospComplete);

        // Hospitalisation avec pré-admission partielle (date de sortie non définie)
        $hospPartielle = new Hospitalisation();
        $hospPartielle->setPatient($patientY)
            ->setPreAdmissionDate(new \DateTime('+6 days'))
            ->setPlannedAdmissionDate(new \DateTime('+6 days'))
            ->setPlannedDischargeDate(null) // Pré-admission, sortie non encore programmée
            ->setMotifAdministratif('Observation')
            ->setUniteService('Médecine interne')
            ->setStatut(StatutHospitalisation::PRE_ADMISSION)
            ->setDecisionPar($medecinNom)
            ->setDecisionAt(new \DateTime())
            ->setCreatedBy($formateur);
        $this->em->persist($hospPartielle);
        $io->success('2 hospitalisations créées (dont 1 avec pré-admission partielle)');

        // 8. Documents (certains manquants pour simuler dossiers incomplets)
        $io->section('8. Création de documents');
        
        // Patient incomplet : pas de carte identité, pas de mutuelle
        // On ajoute juste une carte vitale pour qu'il ait quelque chose
        $this->createDocument($patientIncomplet, TypeDocumentMedical::CARTE_VITALE, 'carte_vitale_durand.pdf', $formateur);
        
        // Patient avec sécu invalide : a tous les documents sauf mutuelle
        $this->createDocument($patientSecuFaux, TypeDocumentMedical::CARTE_IDENTITE, 'carte_identite_moreau.pdf', $formateur);
        $this->createDocument($patientSecuFaux, TypeDocumentMedical::CARTE_VITALE, 'carte_vitale_moreau.pdf', $formateur);
        $patientSecuFaux->setContactUrgenceNom('Moreau Sophie');
        $patientSecuFaux->setContactUrgenceTelephone('06 11 11 11 11');
        $this->em->persist($patientSecuFaux);
        
        // Patient mineur : a tous les documents
        $this->createDocument($patientMineur, TypeDocumentMedical::CARTE_IDENTITE, 'carte_identite_petit.pdf', $formateur);
        $this->createDocument($patientMineur, TypeDocumentMedical::CARTE_VITALE, 'carte_vitale_petit.pdf', $formateur);
        // Mutuelle pour le mineur
        $mutuelle = $this->em->getRepository(Mutuelle::class)->findOneBy(['nom' => 'Harmonie Mutuelle']);
        if ($mutuelle) {
            $couverture = new Couverture();
            $couverture->setPatient($patientMineur)
                ->setMutuelle($mutuelle)
                ->setNumeroAdherent('HM123456789')
                ->setDateDebut(new \DateTime('2024-01-01'))
                ->setDateFin(new \DateTime('2025-12-31'))
                ->setValide(true);
            $this->em->persist($couverture);
        }
        
        // Patient X : dossier complet
        $this->createDocument($patientX, TypeDocumentMedical::CARTE_IDENTITE, 'carte_identite_x.pdf', $formateur);
        $this->createDocument($patientX, TypeDocumentMedical::CARTE_VITALE, 'carte_vitale_x.pdf', $formateur);
        $patientX->setContactUrgenceNom('X Pierre');
        $patientX->setContactUrgenceTelephone('06 22 22 22 22');
        $this->em->persist($patientX);
        if ($mutuelle) {
            $couvertureX = new Couverture();
            $couvertureX->setPatient($patientX)
                ->setMutuelle($mutuelle)
                ->setNumeroAdherent('HM987654321')
                ->setDateDebut(new \DateTime('2024-01-01'))
                ->setDateFin(new \DateTime('2025-12-31'))
                ->setValide(true);
            $this->em->persist($couvertureX);
        }
        
        // Patient Y : manque carte vitale
        $this->createDocument($patientY, TypeDocumentMedical::CARTE_IDENTITE, 'carte_identite_y.pdf', $formateur);
        $patientY->setContactUrgenceNom('Y Anne');
        $patientY->setContactUrgenceTelephone('06 33 33 33 33');
        $this->em->persist($patientY);
        
        $io->success('Documents créés (certains manquants pour simuler dossiers incomplets)');

        // 9. Agenda médecin bien rempli
        $io->section('9. Remplissage de l\'agenda médecin');
        if ($medecin) {
            $patients = [$patientIncomplet, $patientSecuFaux, $patientMineur, $patientX, $patientY];
            $heures = ['09:00', '09:30', '10:00', '10:30', '11:00', '11:30', '14:00', '14:30', '15:00', '15:30', '16:00', '16:30'];
            
            $dateBase = new \DateTime('+1 week');
            $rdvCount = 0;
            foreach (['lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi'] as $jour) {
                $date = clone $dateBase;
                if ($jour === 'mardi') $date->modify('+1 day');
                elseif ($jour === 'mercredi') $date->modify('+2 days');
                elseif ($jour === 'jeudi') $date->modify('+3 days');
                elseif ($jour === 'vendredi') $date->modify('+4 days');
                
                foreach ($heures as $heure) {
                    $patient = $patients[array_rand($patients)];
                    $start = clone $date;
                    [$h, $m] = explode(':', $heure);
                    $start->setTime((int)$h, (int)$m);
                    $end = clone $start;
                    $end->modify('+30 minutes');
                    
                    $this->createRendezVous($patient, $start, $end, "RDV {$jour} {$heure}", $formateur);
                    $rdvCount++;
                }
            }
            $io->success("Agenda rempli : {$rdvCount} rendez-vous créés pour la semaine du {$dateBase->format('d/m/Y')}");
        } else {
            $io->warning('Médecin non trouvé, agenda non rempli');
        }

        $this->em->flush();

        $io->success('✅ Données de démonstration créées avec succès !');
        $io->note('Résumé :');
        $io->listing([
            '1 patient avec dossier incomplet (Durand Claire)',
            '1 patient avec numéro de sécu invalide (Moreau Antoine)',
            '1 patient mineur (Petit Lucas)',
            '2 patients anonymes (Mme X, M. Y)',
            '5+ rendez-vous variés',
            '2 hospitalisations (dont 1 avec pré-admission partielle)',
            'Documents créés (certains manquants)',
            'Agenda médecin rempli pour une semaine',
        ]);

        return Command::SUCCESS;
    }

    private function createPatient(
        string $nom,
        string $prenom,
        Genre $genre,
        \DateTime $dateNaissance,
        string $numeroSecu,
        ?string $email,
        string $telephone,
        string $ville,
        string $codePostal,
        User $createdBy
    ): Patient {
        // Vérifier si le patient existe déjà (par numéro de sécu)
        $normalizedSecu = preg_replace('/\s+/', '', $numeroSecu);
        $existing = $this->em->getRepository(Patient::class)->findOneBy(['numeroSecu' => $normalizedSecu]);
        if ($existing) {
            return $existing; // Retourner le patient existant
        }

        $patient = new Patient();
        $patient->setNom($nom)
            ->setPrenom($prenom)
            ->setGenre($genre)
            ->setDateNaissance($dateNaissance)
            ->setNumeroSecu($numeroSecu)
            ->setEmail($email)
            ->setTelephone($telephone)
            ->setVille($ville)
            ->setCodePostal($codePostal)
            ->setAdresseL1("123 rue de la Démo")
            ->setStatut(StatutPatient::ACTIF)
            ->setCreatedBy($createdBy);
        
        $this->em->persist($patient);
        return $patient;
    }

    private function createRendezVous(
        Patient $patient,
        \DateTime $startAt,
        \DateTime $endAt,
        string $motif,
        User $createdBy
    ): void {
        $rdv = new RendezVous();
        $rdv->setPatient($patient)
            ->setStartAt($startAt)
            ->setEndAt($endAt)
            ->setStatut(StatutRendezVous::PLANIFIE)
            ->setMotif($motif)
            ->setLieu('Cabinet principal')
            ->setCreatedBy($createdBy);
        
        $this->em->persist($rdv);
    }

    private function createDocument(
        Patient $patient,
        TypeDocumentMedical $type,
        string $originalName,
        User $uploadedBy
    ): void {
        $document = new Document();
        $document->setPatient($patient)
            ->setType($type->value) // Convertir l'enum en string
            ->setOriginalName($originalName)
            ->setFileName('demo_' . strtolower(str_replace(' ', '_', $originalName)))
            ->setMimeType('application/pdf')
            ->setSize(102400) // 100 KB
            ->setUploadedBy($uploadedBy);
        
        $this->em->persist($document);
    }
}

