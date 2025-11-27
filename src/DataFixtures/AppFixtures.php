<?php

namespace App\DataFixtures;

use App\Entity\User;
use App\Entity\Patient;
use App\Entity\RendezVous;
use App\Entity\Document;
use App\Entity\Notification;
use App\Entity\Mutuelle;
use App\Enum\TypeStagiaire;
use App\Enum\StatutRendezVous;
use App\Enum\TypeDocument;
use App\Enum\Genre;
use App\Enum\TypeCommunication;
use App\Enum\CanalCommunication;
use App\Enum\StatutPatient;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Persistence\ObjectManager;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Fixtures de données pour l'application médicale
 * 
 * Cette classe gère le chargement des données de test et d'initialisation
 * pour l'application. Elle crée des entités de base nécessaires au bon
 * fonctionnement du système.
 * 
 * Données créées :
 * - Rôles système (ADMIN, USER)
 * - Utilisateur administrateur par défaut
 * - Patients de test avec données réalistes
 * - Rendez-vous de démonstration
 * - Documents d'exemple pour les patients
 * 
 * @author Borys web5
 * @version 1.0
 */
class AppFixtures extends Fixture
{
    /** @var UserPasswordHasherInterface Service de hachage des mots de passe */
    private UserPasswordHasherInterface $hasher;

    /**
     * Constructeur des fixtures
     * 
     * @param UserPasswordHasherInterface $hasher Service de hachage des mots de passe
     */
    public function __construct(UserPasswordHasherInterface $hasher)
    {
        $this->hasher = $hasher;
    }

    /**
     * Charger les données de test dans la base de données
     * 
     * Cette méthode est appelée par Doctrine Fixtures pour créer les données
     * d'initialisation. Elle crée les rôles, utilisateurs, patients, rendez-vous
     * et documents de démonstration.
     * 
     * @param ObjectManager $em Gestionnaire d'entités Doctrine
     * 
     * @return void
     */
    public function load(ObjectManager $em): void
    {
        // Les rôles sont maintenant stockés en JSON dans l'entité User

        // Créer l'utilisateur admin si absent
        $admin = $em->getRepository(User::class)->findOneBy(['email' => 'admin@fake.com']);
        if (!$admin) {
            $admin = new User();
            $admin->setEmail('admin@fake.com')
                ->setPrenom('Admin')
                ->setNom('SAMA')
                ->setPassword($this->hasher->hashPassword($admin, 'admin123'))
                ->setRoles(['ROLE_ADMIN', 'ROLE_USER'])
                ->setPrimaryRole('ROLE_ADMIN');
            $em->persist($admin);
        }

        // Créer un utilisateur formateur par défaut si absent
        $formateur = $em->getRepository(User::class)->findOneBy(['email' => 'formateur@fake.com']);
        if (!$formateur) {
            $formateur = new User();
            $formateur->setEmail('formateur@fake.com')
                ->setPrenom('Paul')
                ->setNom('Formateur')
                ->setPassword($this->hasher->hashPassword($formateur, 'formateur123'))
                ->setRoles(['ROLE_FORMATEUR', 'ROLE_USER'])
                ->setPrimaryRole('ROLE_FORMATEUR');
            $em->persist($formateur);
        }

        // Créer des patients de test
        $patients = $this->createSamplePatients($em, $admin);

        // Créer des rendez-vous de test
        $this->createSampleRendezVous($em, $admin, $patients);

               // Créer des documents de test
               $this->createSampleDocuments($em, $admin, $patients);

        // Créer des templates de notifications
        $this->createNotificationTemplates($em);

        // Créer les mutuelles
        $this->createMutuelleFixtures($em);

        // Créer des utilisateurs stagiaires
        $this->createStagiaireFixtures($em);

        // Ajouter des médecins supplémentaires
        $this->createMedecinsFixtures($em, $admin);

        $em->flush();
    }

    /**
     * Créer des patients de test avec des données réalistes
     * 
     * Cette méthode privée crée un ensemble de patients de test avec des données
     * variées pour permettre de tester toutes les fonctionnalités de l'application.
     * 
     * @param ObjectManager $em Gestionnaire d'entités Doctrine
     * @param User $createdBy Utilisateur créateur des patients
     * 
     * @return array Liste des patients créés
     */
    private function createSamplePatients(ObjectManager $em, User $createdBy): array
    {
        $patients = [
            [
                'nom' => 'Dupont',
                'prenom' => 'Jean',
                'genre' => Genre::Mr,
                'dateNaissance' => new \DateTime('1985-03-15'),
                'numeroSecu' => '1 85 03 75 123 456 78',
                'telephone' => '06 12 34 56 78',
                'email' => 'jean.dupont@email.com',
                'adresse' => '123 rue de la Paix',
                'codePostal' => '75001',
                'ville' => 'Paris',
                'notes' => 'Patient régulier, allergie aux pénicillines',
                'statut' => StatutPatient::ACTIF
            ],
            [
                'nom' => 'Martin',
                'prenom' => 'Marie',
                'genre' => Genre::Mme,
                'dateNaissance' => new \DateTime('1992-07-22'),
                'numeroSecu' => '2 92 07 75 987 654 32',
                'telephone' => '06 98 76 54 32',
                'email' => 'marie.martin@email.com',
                'adresse' => '456 avenue des Champs',
                'codePostal' => '75008',
                'ville' => 'Paris',
                'notes' => 'Suivi gynécologique',
                'statut' => StatutPatient::ACTIF
            ],
            [
                'nom' => 'Bernard',
                'prenom' => 'Pierre',
                'genre' => Genre::Mr,
                'dateNaissance' => new \DateTime('1978-11-08'),
                'numeroSecu' => '1 78 11 75 555 123 45',
                'telephone' => '06 55 44 33 22',
                'email' => 'pierre.bernard@email.com',
                'adresse' => '789 boulevard Saint-Germain',
                'codePostal' => '75006',
                'ville' => 'Paris',
                'notes' => 'Hypertension artérielle',
                'statut' => StatutPatient::ACTIF
            ],
            [
                'nom' => 'Dubois',
                'prenom' => 'Sophie',
                'genre' => Genre::Mme,
                'dateNaissance' => new \DateTime('1995-04-12'),
                'numeroSecu' => '2 95 04 75 777 888 99',
                'telephone' => '06 77 88 99 00',
                'email' => 'sophie.dubois@email.com',
                'adresse' => '321 rue de Rivoli',
                'codePostal' => '75004',
                'ville' => 'Paris',
                'notes' => 'Consultation dermatologique',
                'statut' => StatutPatient::DECEDE
            ],
            [
                'nom' => 'Leroy',
                'prenom' => 'Thomas',
                'genre' => Genre::Mr,
                'dateNaissance' => new \DateTime('1988-09-30'),
                'numeroSecu' => '1 88 09 75 111 222 33',
                'telephone' => '06 11 22 33 44',
                'email' => 'thomas.leroy@email.com',
                'adresse' => '654 place de la République',
                'codePostal' => '75011',
                'ville' => 'Paris',
                'notes' => 'Sportif, suivi cardiologique',
                'statut' => StatutPatient::ACTIF
            ]
        ];

        $createdPatients = [];
        foreach ($patients as $patientData) {
            $normalizedSecu = preg_replace('/\s+/', '', $patientData['numeroSecu']);
            $existing = $em->getRepository(Patient::class)->findOneBy(['numeroSecu' => $normalizedSecu]);
            if ($existing) { $createdPatients[] = $existing; continue; }
            $patient = new Patient();
            $patient->setNom($patientData['nom'])
                ->setPrenom($patientData['prenom'])
                ->setGenre($patientData['genre'])
                ->setDateNaissance($patientData['dateNaissance'])
                ->setNumeroSecu($patientData['numeroSecu'])
                ->setTelephone($patientData['telephone'])
                ->setEmail($patientData['email'])
                ->setAdresseL1($patientData['adresse'])
                ->setCodePostal($patientData['codePostal'])
                ->setVille($patientData['ville'])
                ->setNotes(is_array($patientData['notes']) ? $patientData['notes'] : ($patientData['notes'] ? ['texte' => $patientData['notes']] : null))
                ->setStatut($patientData['statut'] ?? StatutPatient::ACTIF)
                ->setCreatedBy($createdBy);

            $em->persist($patient);
            $createdPatients[] = $patient;
        }

        return $createdPatients;
    }

    /**
     * Créer des rendez-vous de test avec des données variées
     * 
     * Cette méthode privée crée un ensemble de rendez-vous de test avec différents
     * statuts, patients et horaires pour tester la gestion des rendez-vous.
     * 
     * @param ObjectManager $em Gestionnaire d'entités Doctrine
     * @param User $createdBy Utilisateur créateur des rendez-vous
     * @param array $patients Liste des patients pour lesquels créer des rendez-vous
     * 
     * @return void
     */
    private function createSampleRendezVous(ObjectManager $em, User $createdBy, array $patients): void
    {
        if (empty($patients)) {
            return;
        }

        $rendezVousData = [
            [
                'patient' => $patients[0], // Jean Dupont
                'start_at' => new \DateTime('tomorrow 09:00'),
                'end_at' => new \DateTime('tomorrow 09:30'),
                'statut' => StatutRendezVous::PLANIFIE,
                'motif' => 'Consultation de routine',
                'lieu' => 'Cabinet principal'
            ],
            [
                'patient' => $patients[1], // Marie Martin
                'start_at' => new \DateTime('tomorrow 10:00'),
                'end_at' => new \DateTime('tomorrow 10:30'),
                'statut' => StatutRendezVous::PLANIFIE,
                'motif' => 'Suivi gynécologique',
                'lieu' => 'Cabinet principal'
            ],
            [
                'patient' => $patients[2], // Pierre Bernard
                'start_at' => new \DateTime('tomorrow 14:00'),
                'end_at' => new \DateTime('tomorrow 14:30'),
                'statut' => StatutRendezVous::PLANIFIE,
                'motif' => 'Contrôle tension',
                'lieu' => 'Cabinet principal'
            ],
            [
                'patient' => $patients[0], // Jean Dupont
                'start_at' => new \DateTime('+2 days 11:00'),
                'end_at' => new \DateTime('+2 days 11:30'),
                'statut' => StatutRendezVous::PLANIFIE,
                'motif' => 'Vaccination',
                'lieu' => 'Cabinet principal'
            ],
            [
                'patient' => $patients[3], // Sophie Dubois
                'start_at' => new \DateTime('+3 days 15:00'),
                'end_at' => new \DateTime('+3 days 15:30'),
                'statut' => StatutRendezVous::PLANIFIE,
                'motif' => 'Consultation dermatologique',
                'lieu' => 'Cabinet principal'
            ],
            [
                'patient' => $patients[4], // Thomas Leroy
                'start_at' => new \DateTime('-1 day 10:00'),
                'end_at' => new \DateTime('-1 day 10:30'),
                'statut' => StatutRendezVous::CONFIRME,
                'motif' => 'Bilan sportif',
                'lieu' => 'Cabinet principal'
            ],
            [
                'patient' => $patients[1], // Marie Martin
                'start_at' => new \DateTime('-2 days 14:00'),
                'end_at' => new \DateTime('-2 days 14:30'),
                'statut' => StatutRendezVous::ANNULE,
                'motif' => 'Consultation urgente (annulée)',
                'lieu' => 'Cabinet principal'
            ]
        ];

        foreach ($rendezVousData as $rdvData) {
            $rendezVous = new RendezVous();
            $rendezVous->setPatient($rdvData['patient'])
                ->setStartAt($rdvData['start_at'])
                ->setEndAt($rdvData['end_at'])
                ->setStatut($rdvData['statut'])
                ->setMotif($rdvData['motif'])
                ->setLieu($rdvData['lieu'])
                ->setCreatedBy($createdBy);

            $em->persist($rendezVous);
        }
    }

    /**
     * Créer des documents de test pour les patients
     *
     * Cette méthode privée crée un ensemble de documents de test avec différents
     * types de documents médicaux pour permettre de tester toutes les fonctionnalités
     * de gestion documentaire de l'application.
     *
     * @param ObjectManager $em Gestionnaire d'entités Doctrine
     * @param User $createdBy Utilisateur créateur des documents
     * @param array $patients Liste des patients pour lesquels créer des documents
     *
     * @return void
     */
    private function createSampleDocuments(ObjectManager $em, User $createdBy, array $patients): void
    {
        // Vérifier qu'il y a des patients disponibles
        if (empty($patients)) {
            return;
        }

        // Données des documents de test avec différents types
        $documentsData = [
            [
                'patient' => $patients[0], // Jean Dupont
                'type' => TypeDocument::ORDONNANCE,
                'original_name' => 'Ordonnance_Jean_Dupont_2024.pdf',
                'file_name' => 'patient1_ordonnance_20241020_ordonnance-jean-dupont-2024.pdf',
                'mime_type' => 'application/pdf',
                'size' => 245760,
                'tags' => ['ordonnance', '2024']
            ],
            [
                'patient' => $patients[0], // Jean Dupont
                'type' => TypeDocument::RADIOGRAPHIE,
                'original_name' => 'Radio_poumons_Jean_Dupont.jpg',
                'file_name' => 'patient1_radiographie_20241020_radio-poumons-jean-dupont.jpg',
                'mime_type' => 'image/jpeg',
                'size' => 1024000,
                'tags' => ['radio', 'poumons']
            ],
            [
                'patient' => $patients[1], // Marie Martin
                'type' => TypeDocument::FSE,
                'original_name' => 'FSE_Marie_Martin.pdf',
                'file_name' => 'patient2_fse_20241020_fse-marie-martin.pdf',
                'mime_type' => 'application/pdf',
                'size' => 512000,
                'tags' => ['fse', 'sang']
            ],
            [
                'patient' => $patients[2], // Pierre Bernard
                'type' => TypeDocument::CERTIFICAT,
                'original_name' => 'Certificat_medical_Pierre_Bernard.pdf',
                'file_name' => 'patient3_certificat_20241020_certificat-medical-pierre-bernard.pdf',
                'mime_type' => 'application/pdf',
                'size' => 128000,
                'tags' => ['certificat', 'medical']
            ],
            [
                'patient' => $patients[3], // Sophie Dubois
                'type' => TypeDocument::COMPTE_RENDU,
                'original_name' => 'Compte_rendu_dermatologie_Sophie_Dubois.pdf',
                'file_name' => 'patient4_compte_rendu_20241020_compte-rendu-dermatologie-sophie-dubois.pdf',
                'mime_type' => 'application/pdf',
                'size' => 768000,
                'tags' => ['compte-rendu', 'dermatologie']
            ],
            [
                'patient' => $patients[4], // Thomas Leroy
                'type' => TypeDocument::COMPTE_RENDU,
                'original_name' => 'Compte_rendu_cardiologie_Thomas_Leroy.pdf',
                'file_name' => 'patient5_compte_rendu_20241020_compte-rendu-cardiologie-thomas-leroy.pdf',
                'mime_type' => 'application/pdf',
                'size' => 456000,
                'tags' => ['compte-rendu', 'cardiologie', 'bilan']
            ]
        ];

        // Créer et persister chaque document de test
        foreach ($documentsData as $docData) {
            $document = new Document();
            $document->setPatient($docData['patient'])
                ->setType($docData['type'])
                ->setOriginalName($docData['original_name'])
                ->setFileName($docData['file_name'])
                ->setMimeType($docData['mime_type'])
                ->setSize($docData['size'])
                ->setTags($docData['tags'])
                ->setUploadedBy($createdBy);

            $em->persist($document);
        }
    }

    /**
     * Créer des templates de notifications par défaut
     *
     * Cette méthode privée crée les templates de notifications standards
     * pour les différents types de communications médicales.
     *
     * @param ObjectManager $em Gestionnaire d'entités Doctrine
     *
     * @return void
     */
    private function createNotificationTemplates(ObjectManager $em): void
    {
        $templates = [
            [
                'code' => 'RAPPEL_RDV',
                'libelle' => 'Rappel de rendez-vous',
                'canal_par_defaut' => 'EMAIL',
                'sujet' => 'Rappel de votre rendez-vous médical - Cabinet SAMA',
                'corps' => 'Bonjour {{ patient.prenom }},\n\nNous vous rappelons votre rendez-vous du {{ rendezVous.startAt|date(\'d/m/Y à H:i\') }}.\n\nCordialement,\nL\'équipe du Cabinet Médical SAMA'
            ],
            [
                'code' => 'CONFIRMATION_RDV',
                'libelle' => 'Confirmation de rendez-vous',
                'canal_par_defaut' => 'EMAIL',
                'sujet' => 'Confirmation de votre rendez-vous médical - Cabinet SAMA',
                'corps' => 'Bonjour {{ patient.prenom }},\n\nNous vous confirmons votre rendez-vous du {{ rendezVous.startAt|date(\'d/m/Y à H:i\') }}.\n\nCordialement,\nL\'équipe du Cabinet Médical SAMA'
            ],
            [
                'code' => 'DEMANDE_DOC',
                'libelle' => 'Demande de documents',
                'canal_par_defaut' => 'EMAIL',
                'sujet' => 'Demande de documents médicaux - Cabinet SAMA',
                'corps' => 'Bonjour {{ patient.prenom }},\n\nNous vous demandons de bien vouloir nous transmettre les documents suivants :\n\n{% for doc in documents_demandes %}- {{ doc.nom }}{% endfor %}\n\nCordialement,\nL\'équipe du Cabinet Médical SAMA'
            ],
            [
                'code' => 'ANNULATION_RDV',
                'libelle' => 'Annulation de rendez-vous',
                'canal_par_defaut' => 'EMAIL',
                'sujet' => 'Annulation de votre rendez-vous médical - Cabinet SAMA',
                'corps' => 'Bonjour {{ patient.prenom }},\n\nNous vous informons de l\'annulation de votre rendez-vous du {{ rendezVous.startAt|date(\'d/m/Y à H:i\') }}.\n\nNous vous contacterons pour reprogrammer.\n\nCordialement,\nL\'équipe du Cabinet Médical SAMA'
            ],
            [
                'code' => 'RESULTATS_ANALYSES',
                'libelle' => 'Résultats d\'analyses',
                'canal_par_defaut' => 'EMAIL',
                'sujet' => 'Vos résultats d\'analyses - Cabinet SAMA',
                'corps' => 'Bonjour {{ patient.prenom }},\n\nVos résultats d\'analyses sont disponibles.\n\nMerci de prendre rendez-vous pour consultation des résultats.\n\nCordialement,\nL\'équipe du Cabinet Médical SAMA'
            ]
        ];

        foreach ($templates as $templateData) {
            $exists = $em->getRepository(Notification::class)->findOneBy(['code' => $templateData['code']]);
            if ($exists) { continue; }

            $template = new Notification();
            $template->setCode($templateData['code'])
                ->setLibelle($templateData['libelle'])
                ->setCanalParDefaut($templateData['canal_par_defaut'])
                ->setSujet($templateData['sujet'])
                ->setCorps($templateData['corps']);

            $em->persist($template);
        }
    }

    /**
     * Créer les fixtures des mutuelles françaises
     *
     * Cette méthode privée crée les principales mutuelles et organismes
     * de couverture sociale français pour permettre la sélection
     * via checklist dans l'interface.
     *
     * @param ObjectManager $em Gestionnaire d'entités Doctrine
     *
     * @return void
     */
    private function createMutuelleFixtures(ObjectManager $em): void
    {
        $mutuelles = [
            // Grandes mutuelles généralistes / groupes
            ['nom' => 'Harmonie Mutuelle'],
            ['nom' => 'MGEN'],
            ['nom' => 'La Mutuelle Générale'],
            ['nom' => 'AÉSIO Mutuelle'],
            ['nom' => 'Apivia Macif Mutuelle'],
            ['nom' => 'Ociane Matmut'],
            ['nom' => 'MAAF Santé'],
            ['nom' => 'MMA Santé'],
            
            // Mutuelles à vocation familiale / généralistes
            ['nom' => 'La Mutuelle Familiale'],
            ['nom' => 'Mutuelle Bleue'],
            ['nom' => 'SMATIS'],
            ['nom' => 'Just Mutuelle'],
            ['nom' => 'Intégrance'],
            ['nom' => 'Prévifrance'],
            ['nom' => 'UMC'],
            ['nom' => 'Mieux-Être'],
            ['nom' => 'Mutuelle du Soleil'],
            ['nom' => 'Mutuelle de France Unie'],
            
            // Fonction publique & métiers
            ['nom' => 'MNT – Mutuelle Nationale'],
            ['nom' => 'MNH – Mutuelle Nationale des Hospitaliers'],
            ['nom' => 'MGEFI – Économie & Finances'],
            ['nom' => 'MGP – Police'],
            ['nom' => 'Intériale Mutuelle – Police & fonction publique'],
            ['nom' => 'MGAS – Affaires sociales'],
        ];

        foreach ($mutuelles as $mutuelleData) {
            $mutuelle = new Mutuelle();
            $mutuelle->setNom($mutuelleData['nom'])
                ->setActive(true);

            $em->persist($mutuelle);
        }
    }

    /**
     * Créer des utilisateurs stagiaires de test
     *
     * Cette méthode privée crée des utilisateurs stagiaires avec différents
     * types (secrétaire médical, AMA) pour tester les fonctionnalités
     * spécifiques aux stagiaires.
     *
     * @param ObjectManager $em Gestionnaire d'entités Doctrine
     *
     * @return void
     */
    private function createStagiaireFixtures(ObjectManager $em): void
    {
        $stagiaires = [
            [
                'email' => 'marie.stagiaire@fake.com',
                'prenom' => 'Marie',
                'nom' => 'Dubois',
                'typeStagiaire' => TypeStagiaire::SECRETAIRE_MEDICAL,
                'section' => 'SAMA 2025',
                'password' => 'stagiaire123'
            ],
            [
                'email' => 'pierre.stagiaire@fake.com',
                'prenom' => 'Pierre',
                'nom' => 'Martin',
                'typeStagiaire' => TypeStagiaire::AMA,
                'section' => 'SAMA 2025',
                'password' => 'stagiaire123'
            ],
            [
                'email' => 'sophie.stagiaire@fake.com',
                'prenom' => 'Sophie',
                'nom' => 'Leroy',
                'typeStagiaire' => TypeStagiaire::AUTRE,
                'section' => 'SAMA 2025',
                'password' => 'stagiaire123'
            ],
            [
                'email' => 'thomas.stagiaire@fake.com',
                'prenom' => 'Thomas',
                'nom' => 'Bernard',
                'typeStagiaire' => TypeStagiaire::SECRETAIRE_MEDICAL,
                'section' => 'SAMA 2025',
                'password' => 'stagiaire123'
            ],
            [
                'email' => 'laura.stagiaire@fake.com',
                'prenom' => 'Laura',
                'nom' => 'Moreau',
                'typeStagiaire' => TypeStagiaire::AMA,
                'section' => 'SAMA 2025',
                'password' => 'stagiaire123'
            ],
            [
                'email' => 'julie.ama@fake.com',
                'prenom' => 'Julie',
                'nom' => 'Rousseau',
                'typeStagiaire' => TypeStagiaire::AMA,
                'section' => 'SAMA 2025',
                'password' => 'stagiaire123'
            ],
            [
                'email' => 'alexandre.secretaire@fake.com',
                'prenom' => 'Alexandre',
                'nom' => 'Petit',
                'typeStagiaire' => TypeStagiaire::SECRETAIRE_MEDICAL,
                'section' => 'SAMA 2025',
                'password' => 'stagiaire123'
            ]
        ];

        foreach ($stagiaires as $stagiaireData) {
            $exists = $em->getRepository(User::class)->findOneBy(['email' => $stagiaireData['email']]);
            if ($exists) { continue; }

            $stagiaire = new User();
            $stagiaire->setEmail($stagiaireData['email'])
                ->setPrenom($stagiaireData['prenom'])
                ->setNom($stagiaireData['nom'])
                ->setPassword($this->hasher->hashPassword($stagiaire, $stagiaireData['password']))
                ->setTypeStagiaire($stagiaireData['typeStagiaire'])
                ->setSection($stagiaireData['section'])
                ->setRoles(['ROLE_STAGIAIRE', 'ROLE_USER'])
                ->setPrimaryRole('ROLE_STAGIAIRE');

            $em->persist($stagiaire);
        }
    }

    /**
     * Ajouter des médecins supplémentaires
     *
     * Cette méthode privée crée des médecins supplémentaires pour tester
     * les fonctionnalités de gestion des médecins.
     *
     * @param ObjectManager $em Gestionnaire d'entités Doctrine
     * @param User $createdBy Utilisateur créateur des médecins
     *
     * @return void
     */
    private function createMedecinsFixtures(ObjectManager $em, User $createdBy): void
    {
        $medecins = [
            // 2 généralistes
            ['nom' => 'Girard', 'prenom' => 'Luc', 'specialite' => 'Généraliste', 'email' => 'luc.girard@cabinet.local', 'phone' => '0140000001'],
            ['nom' => 'Marchand', 'prenom' => 'Claire', 'specialite' => 'Généraliste', 'email' => 'claire.marchand@cabinet.local', 'phone' => '0140000002'],
            // 2 spécialistes
            ['nom' => 'Renard', 'prenom' => 'Hugo', 'specialite' => 'Cardiologie', 'email' => 'hugo.renard@cabinet.local', 'phone' => '0140000003'],
            ['nom' => 'Perrin', 'prenom' => 'Elise', 'specialite' => 'Dermatologie', 'email' => 'elise.perrin@cabinet.local', 'phone' => '0140000004'],
            // +2 spécialistes supplémentaires
            ['nom' => 'Dubreuil', 'prenom' => 'Nina', 'specialite' => 'Neurologie', 'email' => 'nina.dubreuil@cabinet.local', 'phone' => '0140000005'],
            ['nom' => 'Lambert', 'prenom' => 'Olivier', 'specialite' => 'Rhumatologie', 'email' => 'olivier.lambert@cabinet.local', 'phone' => '0140000006'],
        ];

        foreach ($medecins as $m) {
            $medecin = new \App\Entity\Medecin();
            $medecin->setNom($m['nom'])
                ->setPrenom($m['prenom'])
                ->setSpecialite($m['specialite'])
                ->setEmailPro($m['email'])
                ->setPhonePro($m['phone']);
            // createdBy si nécessaire
            // $medecin->setCreatedBy($createdBy);
            $em->persist($medecin);
        }
    }
}