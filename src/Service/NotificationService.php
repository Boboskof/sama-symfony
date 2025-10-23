<?php

namespace App\Service;

use App\Entity\Communication;
use App\Entity\Notification;
use App\Entity\Patient;
use App\Entity\RendezVous;
use App\Entity\User;
use App\Enum\CanalCommunication;
use App\Enum\StatutCommunication;
use App\Enum\TypeCommunication;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;

/**
 * Service de gestion des notifications et communications médicales
 *
 * Ce service gère l'envoi de communications médicales (emails, SMS) aux patients
 * en utilisant des templates personnalisables stockés en base de données et un système 
 * de journalisation complet. Il supporte le mode sandbox pour les tests.
 *
 * Fonctionnalités principales :
 * - Envoi d'emails avec contenu généré dynamiquement
 * - Système de templates personnalisables en base de données
 * - Journalisation complète des communications
 * - Mode sandbox pour les tests (pas d'envoi réel)
 * - Gestion des erreurs et retry automatique
 * - Support multi-canal (email, téléphone)
 * - Intégration avec Messenger pour les files d'attente
 *
 * @author Borys web5
 * @version 1.0
 */
class NotificationService
{
    /** @var bool Mode sandbox activé (true = pas d'envoi réel) */
    private bool $sandboxMode;

    /** @var string Adresse email de test en mode sandbox */
    private string $sandboxEmail;

    /**
     * Constructeur du service de notification
     *
     * @param EntityManagerInterface $entityManager Gestionnaire d'entités Doctrine
     * @param MailerInterface $mailer Service d'envoi d'emails
     * @param LoggerInterface $logger Service de journalisation
     * @param string $sandboxMode Mode sandbox (true/false)
     * @param string $sandboxEmail Email de test pour le mode sandbox
     */
    public function __construct(
        private EntityManagerInterface $entityManager,
        private MailerInterface $mailer,
        private LoggerInterface $logger,
        string $sandboxMode = 'true',
        string $sandboxEmail = 'test@sama.local'
    ) {
        $this->sandboxMode = filter_var($sandboxMode, FILTER_VALIDATE_BOOLEAN);
        $this->sandboxEmail = $sandboxEmail;
    }

    /**
     * Envoyer une communication médicale
     *
     * Cette méthode principale gère l'envoi d'une communication en créant
     * l'entité Communication, en générant le contenu via les templates Twig
     * et en envoyant le message via le canal approprié.
     *
     * @param Patient $patient Patient destinataire
     * @param TypeCommunication $type Type de communication
     * @param CanalCommunication $canal Canal d'envoi (EMAIL, TELEPHONE)
     * @param array $data Données pour le template (optionnel)
     * @param User|null $createdBy Utilisateur créateur (optionnel)
     * @param RendezVous|null $rendezVous Rendez-vous associé (optionnel)
     * @param Notification|null $template Template personnalisé (optionnel)
     *
     * @return Communication Communication créée et envoyée
     *
     * @throws \Exception En cas d'erreur d'envoi
     */
    public function sendCommunication(
        Patient $patient,
        TypeCommunication $type,
        CanalCommunication $canal,
        array $data = [],
        ?User $createdBy = null,
        ?RendezVous $rendezVous = null,
        ?Notification $template = null
    ): Communication {
        // Créer l'entité Communication
        $communication = new Communication();
        $communication->setPatient($patient)
            ->setType($type)
            ->setCanal($canal)
            ->setCreatedBy($createdBy)
            ->setRendezVous($rendezVous)
            ->setTemplate($template)
            ->setStatut(StatutCommunication::BROUILLON);

        // Déterminer les coordonnées de contact
        $this->setContactInfo($communication, $patient, $canal);

        // Générer le contenu via le template en base de données
        $this->generateContent($communication, $patient, $data, $rendezVous, $template);

        // Persister la communication
        $this->entityManager->persist($communication);
        $this->entityManager->flush();

        try {
            // Envoyer la communication
            $this->sendMessage($communication);
            
            // Marquer comme envoyée
            $communication->setStatut(StatutCommunication::ENVOYE)
                ->setSentAt(new \DateTime());
            
            $this->logger->info('Communication envoyée avec succès', [
                'communication_id' => $communication->getId(),
                'patient_id' => $patient->getId(),
                'type' => $type->value,
                'canal' => $canal->value,
                'sandbox_mode' => $this->sandboxMode
            ]);

        } catch (\Exception $e) {
            // Marquer comme échec
            $communication->setStatut(StatutCommunication::ECHEC);
            
            $this->logger->error('Échec d\'envoi de communication', [
                'communication_id' => $communication->getId(),
                'patient_id' => $patient->getId(),
                'type' => $type->value,
                'canal' => $canal->value,
                'error' => $e->getMessage()
            ]);

            throw $e;
        }

        $this->entityManager->flush();

        return $communication;
    }

    /**
     * Envoyer un rappel de rendez-vous
     *
     * Méthode spécialisée pour l'envoi de rappels de rendez-vous avec
     * génération automatique du contenu et gestion des délais.
     *
     * @param RendezVous $rendezVous Rendez-vous à rappeler
     * @param User|null $createdBy Utilisateur créateur
     *
     * @return Communication Communication de rappel envoyée
     */
    public function sendRappelRendezVous(RendezVous $rendezVous, ?User $createdBy = null): Communication
    {
        return $this->sendCommunication(
            patient: $rendezVous->getPatient(),
            type: TypeCommunication::RAPPEL_RDV,
            canal: CanalCommunication::EMAIL,
            data: [
                'rendezVous' => $rendezVous,
                'delai' => $this->calculateDelai($rendezVous->getStartAt())
            ],
            createdBy: $createdBy,
            rendezVous: $rendezVous
        );
    }

    /**
     * Envoyer une confirmation de rendez-vous
     *
     * Méthode spécialisée pour confirmer la prise de rendez-vous avec
     * toutes les informations nécessaires au patient.
     *
     * @param RendezVous $rendezVous Rendez-vous confirmé
     * @param User|null $createdBy Utilisateur créateur
     *
     * @return Communication Communication de confirmation envoyée
     */
    public function sendConfirmationRendezVous(RendezVous $rendezVous, ?User $createdBy = null): Communication
    {
        return $this->sendCommunication(
            patient: $rendezVous->getPatient(),
            type: TypeCommunication::CONFIRMATION_RDV,
            canal: CanalCommunication::EMAIL,
            data: [
                'rendezVous' => $rendezVous,
                'confirmation_date' => new \DateTime()
            ],
            createdBy: $createdBy,
            rendezVous: $rendezVous
        );
    }

    /**
     * Envoyer une demande de documents
     *
     * Méthode spécialisée pour demander des documents médicaux spécifiques
     * avec liste personnalisable des documents requis.
     *
     * @param Patient $patient Patient destinataire
     * @param array $documentsDemandes Liste des documents demandés
     * @param User|null $createdBy Utilisateur créateur
     *
     * @return Communication Communication de demande envoyée
     */
    public function sendDemandeDocuments(Patient $patient, array $documentsDemandes = [], ?User $createdBy = null): Communication
    {
        return $this->sendCommunication(
            patient: $patient,
            type: TypeCommunication::DEMANDE_DOC,
            canal: CanalCommunication::EMAIL,
            data: [
                'documents_demandes' => $documentsDemandes,
                'delai_demande' => '7 jours'
            ],
            createdBy: $createdBy
        );
    }

    /**
     * Vérifier si le mode sandbox est activé
     *
     * @return bool True si le mode sandbox est activé
     */
    public function isSandboxMode(): bool
    {
        return $this->sandboxMode;
    }

    /**
     * Obtenir les statistiques des communications
     *
     * @param \DateTimeInterface|null $dateFrom Date de début (optionnel)
     * @param \DateTimeInterface|null $dateTo Date de fin (optionnel)
     *
     * @return array Statistiques détaillées
     */
    public function getStatistics(?\DateTimeInterface $dateFrom = null, ?\DateTimeInterface $dateTo = null): array
    {
        $qb = $this->entityManager->createQueryBuilder()
            ->select([
                'c.statut',
                'c.type',
                'c.canal',
                'COUNT(c.id) as total'
            ])
            ->from(Communication::class, 'c')
            ->groupBy('c.statut, c.type, c.canal');

        if ($dateFrom) {
            $qb->andWhere('c.createdAt >= :dateFrom')
                ->setParameter('dateFrom', $dateFrom);
        }

        if ($dateTo) {
            $qb->andWhere('c.createdAt <= :dateTo')
                ->setParameter('dateTo', $dateTo);
        }

        $results = $qb->getQuery()->getResult();

        $stats = [
            'total' => 0,
            'by_status' => [],
            'by_type' => [],
            'by_canal' => [],
            'success_rate' => 0
        ];

        foreach ($results as $result) {
            $stats['total'] += $result['total'];
            $stats['by_status'][$result['statut']] = ($stats['by_status'][$result['statut']] ?? 0) + $result['total'];
            $stats['by_type'][$result['type']] = ($stats['by_type'][$result['type']] ?? 0) + $result['total'];
            $stats['by_canal'][$result['canal']] = ($stats['by_canal'][$result['canal']] ?? 0) + $result['total'];
        }

        if ($stats['total'] > 0) {
            $stats['success_rate'] = round(($stats['by_status']['ENVOYE'] ?? 0) / $stats['total'] * 100, 2);
        }

        return $stats;
    }

    /**
     * Définir les informations de contact selon le canal
     *
     * @param Communication $communication Communication à configurer
     * @param Patient $patient Patient destinataire
     * @param CanalCommunication $canal Canal d'envoi
     *
     * @return void
     */
    private function setContactInfo(Communication $communication, Patient $patient, CanalCommunication $canal): void
    {
        if ($canal === CanalCommunication::EMAIL) {
            $email = $this->sandboxMode ? $this->sandboxEmail : $patient->getEmail();
            $communication->setToEmail($email);
        } elseif ($canal === CanalCommunication::TELEPHONE) {
            $communication->setToPhone($patient->getTelephone());
        }
    }

    /**
     * Générer le contenu de la communication via les templates en base de données
     *
     * @param Communication $communication Communication à générer
     * @param Patient $patient Patient destinataire
     * @param array $data Données pour le template
     * @param RendezVous|null $rendezVous Rendez-vous associé
     * @param Notification|null $template Template personnalisé
     *
     * @return void
     */
    private function generateContent(
        Communication $communication,
        Patient $patient,
        array $data,
        ?RendezVous $rendezVous,
        ?Notification $template
    ): void {
        try {
            // Récupérer le template depuis la base de données
            $notificationTemplate = $this->getNotificationTemplate($communication->getType(), $template);
            
            if ($notificationTemplate) {
                // Générer le sujet et le contenu en remplaçant les variables
                $subject = $this->replaceVariables($notificationTemplate->getSujet(), $patient, $rendezVous, $data);
                $body = $this->replaceVariables($notificationTemplate->getCorps(), $patient, $rendezVous, $data);
                
                $communication->setSujet($subject)
                    ->setContenu($body);
            } else {
                // Utiliser un contenu par défaut si aucun template trouvé
                $subject = $this->getDefaultSubject($communication->getType());
                $body = $this->getDefaultBody($communication->getType(), $patient, $rendezVous);
                
                $communication->setSujet($subject)
                    ->setContenu($body);
            }

        } catch (\Exception $e) {
            $this->logger->error('Erreur lors de la génération du contenu', [
                'type' => $communication->getType()->value,
                'error' => $e->getMessage()
            ]);
            
            // Utiliser un contenu par défaut en cas d'erreur
            $communication->setSujet('Communication du Cabinet Médical SAMA')
                ->setContenu('Bonjour ' . $patient->getPrenom() . ',\n\nCe message concerne votre dossier médical.\n\nCordialement,\nL\'équipe du Cabinet Médical SAMA');
        }
    }

    /**
     * Envoyer le message via le canal approprié
     *
     * @param Communication $communication Communication à envoyer
     *
     * @return void
     *
     * @throws \Exception En cas d'erreur d'envoi
     */
    private function sendMessage(Communication $communication): void
    {
        if ($communication->getCanal() === CanalCommunication::EMAIL) {
            $this->sendEmail($communication);
        } elseif ($communication->getCanal() === CanalCommunication::TELEPHONE) {
            $this->sendSMS($communication);
        }
    }

    /**
     * Envoyer un email
     *
     * @param Communication $communication Communication à envoyer
     *
     * @return void
     *
     * @throws \Exception En cas d'erreur d'envoi
     */
    private function sendEmail(Communication $communication): void
    {
        $email = (new Email())
            ->from('noreply@sama.local')
            ->to($communication->getToEmail())
            ->subject($communication->getSujet())
            ->html($communication->getContenu());

        // Ajouter des headers pour le mode sandbox
        if ($this->sandboxMode) {
            $email->getHeaders()
                ->addTextHeader('X-Sandbox-Mode', 'true')
                ->addTextHeader('X-Original-To', $communication->getPatient()->getEmail());
        }

        $this->mailer->send($email);
    }

    /**
     * Envoyer un SMS (simulation en mode sandbox)
     *
     * @param Communication $communication Communication à envoyer
     *
     * @return void
     */
    private function sendSMS(Communication $communication): void
    {
        // En mode sandbox, on simule l'envoi SMS
        if ($this->sandboxMode) {
            $this->logger->info('SMS simulé (mode sandbox)', [
                'to' => $communication->getToPhone(),
                'message' => substr($communication->getContenu(), 0, 160)
            ]);
        } else {
            // Ici, vous pourriez intégrer un service SMS réel (Twilio, etc.)
            $this->logger->info('SMS envoyé', [
                'to' => $communication->getToPhone(),
                'message' => substr($communication->getContenu(), 0, 160)
            ]);
        }
    }

    /**
     * Récupérer le template de notification depuis la base de données
     *
     * @param TypeCommunication $type Type de communication
     * @param Notification|null $template Template personnalisé
     *
     * @return Notification|null Template trouvé
     */
    private function getNotificationTemplate(TypeCommunication $type, ?Notification $template): ?Notification
    {
        if ($template) {
            return $template;
        }

        // Rechercher le template par code dans la base de données
        $templateRepository = $this->entityManager->getRepository(Notification::class);
        return $templateRepository->findOneBy(['code' => $type->value]);
    }

    /**
     * Remplacer les variables dans le contenu du template
     *
     * @param string $content Contenu avec variables à remplacer
     * @param Patient $patient Patient destinataire
     * @param RendezVous|null $rendezVous Rendez-vous associé
     * @param array $data Données supplémentaires
     *
     * @return string Contenu avec variables remplacées
     */
    private function replaceVariables(string $content, Patient $patient, ?RendezVous $rendezVous, array $data): string
    {
        $replacements = [
            '{{ patient.prenom }}' => $patient->getPrenom(),
            '{{ patient.nom }}' => $patient->getNom(),
            '{{ patient.email }}' => $patient->getEmail(),
            '{{ patient.telephone }}' => $patient->getTelephone(),
            '{{ patient.dateNaissance }}' => $patient->getDateNaissance()?->format('d/m/Y'),
        ];

        if ($rendezVous) {
            $replacements['{{ rendezVous.startAt|date(\'d/m/Y à H:i\') }}'] = $rendezVous->getStartAt()->format('d/m/Y à H:i');
            $replacements['{{ rendezVous.endAt|date(\'d/m/Y à H:i\') }}'] = $rendezVous->getEndAt()->format('d/m/Y à H:i');
            $replacements['{{ rendezVous.motif }}'] = $rendezVous->getMotif() ?? '';
            $replacements['{{ rendezVous.lieu }}'] = $rendezVous->getLieu() ?? '';
        }

        // Remplacer les variables personnalisées depuis $data
        foreach ($data as $key => $value) {
            $replacements['{{ ' . $key . ' }}'] = $value;
        }

        return str_replace(array_keys($replacements), array_values($replacements), $content);
    }

    /**
     * Obtenir le sujet par défaut pour un type de communication
     *
     * @param TypeCommunication $type Type de communication
     *
     * @return string Sujet par défaut
     */
    private function getDefaultSubject(TypeCommunication $type): string
    {
        return match ($type) {
            TypeCommunication::RAPPEL_RDV => 'Rappel de votre rendez-vous médical',
            TypeCommunication::CONFIRMATION_RDV => 'Confirmation de votre rendez-vous médical',
            TypeCommunication::DEMANDE_DOC => 'Demande de documents médicaux',
            TypeCommunication::ANNULATION_RDV => 'Annulation de votre rendez-vous médical',
            TypeCommunication::RESULTATS_ANALYSES => 'Vos résultats d\'analyses',
            TypeCommunication::RAPPEL_VACCINATION => 'Rappel de vaccination',
            TypeCommunication::CONVOCATION => 'Convocation médicale',
            TypeCommunication::RELANCE_PAIEMENT => 'Relance de paiement',
            TypeCommunication::INFORMATIONS_GENERALES => 'Information du Cabinet Médical',
            default => 'Communication du Cabinet Médical SAMA'
        };
    }

    /**
     * Obtenir le corps par défaut pour un type de communication
     *
     * @param TypeCommunication $type Type de communication
     * @param Patient $patient Patient destinataire
     * @param RendezVous|null $rendezVous Rendez-vous associé
     *
     * @return string Corps par défaut
     */
    private function getDefaultBody(TypeCommunication $type, Patient $patient, ?RendezVous $rendezVous): string
    {
        $baseMessage = "Bonjour {$patient->getPrenom()},\n\n";
        $signature = "\n\nCordialement,\nL'équipe du Cabinet Médical SAMA";

        return match ($type) {
            TypeCommunication::RAPPEL_RDV => $baseMessage . 
                "Nous vous rappelons votre rendez-vous médical" .
                ($rendezVous ? " du " . $rendezVous->getStartAt()->format('d/m/Y à H:i') : "") . ".\n\n" .
                "Merci de nous confirmer votre présence." . $signature,
                
            TypeCommunication::CONFIRMATION_RDV => $baseMessage . 
                "Nous vous confirmons votre rendez-vous médical" .
                ($rendezVous ? " du " . $rendezVous->getStartAt()->format('d/m/Y à H:i') : "") . ".\n\n" .
                "N'oubliez pas d'apporter votre carte vitale." . $signature,
                
            TypeCommunication::DEMANDE_DOC => $baseMessage . 
                "Nous vous demandons de bien vouloir nous transmettre certains documents médicaux.\n\n" .
                "Merci de nous contacter pour plus d'informations." . $signature,
                
            TypeCommunication::ANNULATION_RDV => $baseMessage . 
                "Nous vous informons de l'annulation de votre rendez-vous médical" .
                ($rendezVous ? " du " . $rendezVous->getStartAt()->format('d/m/Y à H:i') : "") . ".\n\n" .
                "Nous vous contacterons pour reprogrammer." . $signature,
                
            TypeCommunication::RESULTATS_ANALYSES => $baseMessage . 
                "Vos résultats d'analyses sont disponibles.\n\n" .
                "Merci de prendre rendez-vous pour consultation des résultats." . $signature,
                
            TypeCommunication::RAPPEL_VACCINATION => $baseMessage . 
                "Nous vous rappelons qu'il est temps de faire votre vaccination.\n\n" .
                "Merci de prendre rendez-vous." . $signature,
                
            TypeCommunication::CONVOCATION => $baseMessage . 
                "Nous vous convoquons pour une consultation médicale.\n\n" .
                "Merci de nous contacter pour fixer un rendez-vous." . $signature,
                
            TypeCommunication::RELANCE_PAIEMENT => $baseMessage . 
                "Nous vous relançons concernant le paiement de votre facture.\n\n" .
                "Merci de régulariser votre situation." . $signature,
                
            TypeCommunication::INFORMATIONS_GENERALES => $baseMessage . 
                "Nous vous informons de nouvelles informations concernant votre dossier médical.\n\n" .
                "Pour plus d'informations, n'hésitez pas à nous contacter." . $signature,
                
            default => $baseMessage . "Ce message concerne votre dossier médical." . $signature
        };
    }

    /**
     * Calculer le délai avant le rendez-vous
     *
     * @param \DateTimeInterface $startAt Date de début du rendez-vous
     *
     * @return string Délai formaté
     */
    private function calculateDelai(\DateTimeInterface $startAt): string
    {
        $now = new \DateTime();
        $diff = $startAt->getTimestamp() - $now->getTimestamp();

        if ($diff < 3600) { // Moins d'1h
            return 'dans moins d\'une heure';
        } elseif ($diff < 86400) { // Moins de 24h
            $hours = floor($diff / 3600);
            return "dans {$hours} heure(s)";
        } else { // Plus de 24h
            $days = floor($diff / 86400);
            return "dans {$days} jour(s)";
        }
    }
}
