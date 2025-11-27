<?php

namespace App\Service;

use App\Entity\Communication;
use App\Entity\Patient;
use App\Entity\RendezVous;
use App\Entity\User;
use App\Enum\CanalCommunication;
use App\Enum\StatutCommunication;
use App\Enum\TypeCommunication;
use App\Repository\UserRepository;
use App\Service\PlanningService;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;

class CommunicationService
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private MailerInterface $mailer,
        private PlanningService $planningService,
        private UserRepository $userRepository,
        private LoggerInterface $logger
    ) {
    }

    public function sendCommunication(
        Patient $patient,
        TypeCommunication $type,
        CanalCommunication $canal,
        array $data = [],
        ?User $createdBy = null,
        ?RendezVous $rendezVous = null
    ): Communication {
        $communication = new Communication();
        $communication->setPatient($patient);
        $communication->setRendezVous($rendezVous);
        $communication->setCreatedBy($createdBy);
        $communication->setType($type);
        $communication->setCanal($canal);

        if ($canal === CanalCommunication::EMAIL) {
            $communication->setToEmail($patient->getEmail());
        } elseif ($canal === CanalCommunication::TELEPHONE) {
            $communication->setToPhone($patient->getTelephone());
        }

        $this->generateContent($communication, $data);

        if ($canal === CanalCommunication::EMAIL) {
            $this->sendEmail($communication);
        } elseif ($canal === CanalCommunication::TELEPHONE) {
            $this->sendSms($communication);
        }

        $communication->setStatut(StatutCommunication::ENVOYE);
        $communication->setSentAt(new \DateTime());

        $this->entityManager->persist($communication);
        $this->entityManager->flush();

        return $communication;
    }

    public function sendRappelRendezVous(RendezVous $rendezVous, User $createdBy): Communication
    {
        $patient = $rendezVous->getPatient();

        $communication = new Communication();
        $communication->setPatient($patient);
        $communication->setRendezVous($rendezVous);
        $communication->setCreatedBy($createdBy);
        $communication->setType(TypeCommunication::RAPPEL_RDV);
        $communication->setCanal(CanalCommunication::EMAIL);
        $communication->setToEmail($patient->getEmail());

        $sujet = 'Rappel de rendez-vous - ' . $rendezVous->getStartAt()->format('d/m/Y à H:i');
        $contenu = $this->generateRappelRdvContent($rendezVous);

        $communication->setSujet($sujet);
        $communication->setContenu($contenu);

        $this->sendEmail($communication);

        $communication->setStatut(StatutCommunication::ENVOYE);
        $communication->setSentAt(new \DateTime());

        $this->entityManager->persist($communication);
        $this->entityManager->flush();

        return $communication;
    }

    public function sendConfirmationRendezVous(RendezVous $rendezVous, User $createdBy): Communication
    {
        $patient = $rendezVous->getPatient();

        $communication = new Communication();
        $communication->setPatient($patient);
        $communication->setRendezVous($rendezVous);
        $communication->setCreatedBy($createdBy);
        $communication->setType(TypeCommunication::CONFIRMATION_RDV);
        $communication->setCanal(CanalCommunication::EMAIL);
        $communication->setToEmail($patient->getEmail());

        $sujet = 'Confirmation de rendez-vous - ' . $rendezVous->getStartAt()->format('d/m/Y à H:i');
        $contenu = $this->generateConfirmationRdvContent($rendezVous);

        $communication->setSujet($sujet);
        $communication->setContenu($contenu);

        $this->sendEmail($communication);

        $communication->setStatut(StatutCommunication::ENVOYE);
        $communication->setSentAt(new \DateTime());

        $this->entityManager->persist($communication);
        $this->entityManager->flush();

        return $communication;
    }

    public function sendAnnulationRendezVous(RendezVous $rendezVous, User $createdBy, ?string $motif = null): Communication
    {
        $patient = $rendezVous->getPatient();

        $communication = new Communication();
        $communication->setPatient($patient);
        $communication->setRendezVous($rendezVous);
        $communication->setCreatedBy($createdBy);
        $communication->setType(TypeCommunication::ANNULATION_RDV);
        $communication->setCanal(CanalCommunication::EMAIL);
        $communication->setToEmail($patient->getEmail());

        $sujet = 'Annulation de rendez-vous - ' . $rendezVous->getStartAt()->format('d/m/Y à H:i');
        $contenu = $this->generateAnnulationRdvContent($rendezVous, $motif);

        $communication->setSujet($sujet);
        $communication->setContenu($contenu);

        $this->sendEmail($communication);

        $communication->setStatut(StatutCommunication::ENVOYE);
        $communication->setSentAt(new \DateTime());

        $this->entityManager->persist($communication);
        $this->entityManager->flush();

        return $communication;
    }

    public function sendDemandeDocuments(Patient $patient, array $documents, User $createdBy): Communication
    {
        $communication = new Communication();
        $communication->setPatient($patient);
        $communication->setCreatedBy($createdBy);
        $communication->setType(TypeCommunication::DEMANDE_DOC);
        $communication->setCanal(CanalCommunication::EMAIL);
        $communication->setToEmail($patient->getEmail());

        $sujet = 'Demande de documents médicaux';
        $contenu = $this->generateDemandeDocumentsContent($patient, $documents);

        $communication->setSujet($sujet);
        $communication->setContenu($contenu);

        $this->sendEmail($communication);

        $communication->setStatut(StatutCommunication::ENVOYE);
        $communication->setSentAt(new \DateTime());

        $this->entityManager->persist($communication);
        $this->entityManager->flush();

        return $communication;
    }

    public function getStatistics(?\DateTime $dateFrom = null, ?\DateTime $dateTo = null): array
    {
        $qb = $this->entityManager->createQueryBuilder()
            ->select('c')
            ->from(Communication::class, 'c');

        if ($dateFrom) {
            $qb->andWhere('c.createdAt >= :dateFrom')
               ->setParameter('dateFrom', $dateFrom);
        }

        if ($dateTo) {
            $qb->andWhere('c.createdAt <= :dateTo')
               ->setParameter('dateTo', $dateTo);
        }

        $communications = $qb->getQuery()->getResult();

        $stats = [
            'total' => count($communications),
            'by_type' => [],
            'by_canal' => [],
            'by_statut' => []
        ];

        foreach ($communications as $comm) {
            $type = $comm->getType()->value;
            $canal = $comm->getCanal()->value;
            $statut = $comm->getStatut()->value;

            $stats['by_type'][$type] = ($stats['by_type'][$type] ?? 0) + 1;
            $stats['by_canal'][$canal] = ($stats['by_canal'][$canal] ?? 0) + 1;
            $stats['by_statut'][$statut] = ($stats['by_statut'][$statut] ?? 0) + 1;
        }

        return $stats;
    }

    public function isSandboxMode(): bool
    {
        // En mode dev, activer le sandbox par défaut (sauf si explicitement désactivé)
        if ($_ENV['APP_ENV'] === 'dev') {
            return ($_ENV['NOTIFICATION_SANDBOX'] ?? 'true') !== 'false';
        }
        // En production, utiliser la variable d'environnement
        return ($_ENV['NOTIFICATION_SANDBOX'] ?? 'false') === 'true';
    }

    private function generateContent(Communication $communication, array $data): void
    {
        $type = $communication->getType();
        $patient = $communication->getPatient();
        $rendezVous = $communication->getRendezVous();

        switch ($type) {
            case TypeCommunication::RAPPEL_RDV:
                if ($rendezVous) {
                    $communication->setSujet('Rappel de rendez-vous - ' . $rendezVous->getStartAt()->format('d/m/Y à H:i'));
                    $communication->setContenu($this->generateRappelRdvContent($rendezVous));
                }
                break;
            case TypeCommunication::CONFIRMATION_RDV:
                if ($rendezVous) {
                    $communication->setSujet('Confirmation de rendez-vous - ' . $rendezVous->getStartAt()->format('d/m/Y à H:i'));
                    $communication->setContenu($this->generateConfirmationRdvContent($rendezVous));
                }
                break;
            case TypeCommunication::DEMANDE_DOC:
                $communication->setSujet('Demande de documents médicaux');
                if (!empty($data['contenu'])) {
                    $communication->setContenu($data['contenu']);
                } else {
                    $communication->setContenu($this->generateDemandeDocumentsContent($patient, $data['documents'] ?? []));
                }
                break;
            case TypeCommunication::ANNULATION_RDV:
                if ($rendezVous) {
                    $communication->setSujet('Annulation de rendez-vous - ' . $rendezVous->getStartAt()->format('d/m/Y à H:i'));
                    $communication->setContenu($this->generateAnnulationRdvContent($rendezVous, $data['motif'] ?? null));
                }
                break;
            default:
                $communication->setSujet('Communication médicale');
                $communication->setContenu('Message pour ' . $patient->getPrenom() . ' ' . $patient->getNom());
        }
    }

    private function generateRappelRdvContent(RendezVous $rendezVous): string
    {
        $patient = $rendezVous->getPatient();
        $medecin = $rendezVous->getMedecin();

        return "
Bonjour {$patient->getPrenom()} {$patient->getNom()},

Ceci est un rappel pour votre rendez-vous médical :

📅 Date : " . $rendezVous->getStartAt()->format('d/m/Y à H:i') . '
⏰ Durée : ' . $rendezVous->getStartAt()->format('H:i') . ' - ' . $rendezVous->getEndAt()->format('H:i') . '
👨‍⚕️ Médecin : ' . ($medecin ? $medecin->getPrenom() . ' ' . $medecin->getNom() : 'Non défini') . '
🏥 Lieu : ' . ($rendezVous->getLieu() ?? 'À confirmer') . '
📋 Motif : ' . ($rendezVous->getMotif() ?? 'Consultation') . "

Merci de confirmer votre présence ou de nous contacter en cas d'empêchement.

Cordialement,
L'équipe médicale
        ";
    }

    private function generateConfirmationRdvContent(RendezVous $rendezVous): string
    {
        $patient = $rendezVous->getPatient();
        $medecin = $rendezVous->getMedecin();

        return "
Bonjour {$patient->getPrenom()} {$patient->getNom()},

Votre rendez-vous médical est confirmé :

📅 Date : " . $rendezVous->getStartAt()->format('d/m/Y à H:i') . '
⏰ Durée : ' . $rendezVous->getStartAt()->format('H:i') . ' - ' . $rendezVous->getEndAt()->format('H:i') . '
👨‍⚕️ Médecin : ' . ($medecin ? $medecin->getPrenom() . ' ' . $medecin->getNom() : 'Non défini') . '
🏥 Lieu : ' . ($rendezVous->getLieu() ?? 'À confirmer') . '
📋 Motif : ' . ($rendezVous->getMotif() ?? 'Consultation') . "

Merci de votre confiance.

Cordialement,
L'équipe médicale
        ";
    }

    private function generateDemandeDocumentsContent(Patient $patient, array $documents): string
    {
        $docList = '';
        foreach ($documents as $doc) {
            $docList .= '• ' . ($doc['nom'] ?? 'Document') . "\n";
            if (!empty($doc['description'])) {
                $docList .= '  ' . $doc['description'] . "\n";
            }
        }

        return "
Bonjour {$patient->getPrenom()} {$patient->getNom()},

Nous avons besoin des documents suivants pour votre dossier médical :

{$docList}

Merci de nous les transmettre lors de votre prochaine visite ou par email.

Cordialement,
L'équipe médicale
        ";
    }

    private function generateAnnulationRdvContent(RendezVous $rendezVous, ?string $motif = null): string
    {
        $patient = $rendezVous->getPatient();
        $motifTxt = $motif ? "Motif: {$motif}\n\n" : '';

        return "
Bonjour {$patient->getPrenom()} {$patient->getNom()},

Votre rendez-vous du " . $rendezVous->getStartAt()->format('d/m/Y à H:i') . " a été annulé.

{$motifTxt}Si besoin, vous pouvez reprendre un rendez-vous via le secrétariat.

Cordialement,
L'équipe médicale
        ";
    }

    private function sendEmail(Communication $communication): void
    {
        if ($this->isSandboxMode()) {
            error_log('SANDBOX EMAIL: ' . $communication->getSujet() . ' -> ' . $communication->getToEmail());
            return;
        }

        $email = (new Email())
            ->from('no-reply@sama.local')
            ->to($communication->getToEmail())
            ->subject($communication->getSujet())
            ->text($communication->getContenu());

        $this->mailer->send($email);
    }

    private function sendSms(Communication $communication): void
    {
        if ($this->isSandboxMode()) {
            error_log('SANDBOX SMS: ' . $communication->getContenu() . ' -> ' . $communication->getToPhone());
            return;
        }

        error_log('SMS: ' . $communication->getContenu() . ' -> ' . $communication->getToPhone());
    }

    /**
     * Envoyer automatiquement les rappels de rendez-vous
     *
     * Cette méthode récupère tous les rendez-vous nécessitant un rappel (dans les 24h)
     * et envoie une communication de rappel pour chacun d'eux.
     *
     * @param int $limit Nombre maximum de rappels à envoyer (défaut: 100)
     * @param CanalCommunication $canal Canal de communication à utiliser (défaut: EMAIL)
     * @param bool $dryRun Mode test : ne pas envoyer réellement les rappels
     *
     * @return array Résultat avec 'processed' (rappels traités) et 'errors' (erreurs)
     */
    public function sendAutomaticReminders(
        int $limit = 100,
        CanalCommunication $canal = CanalCommunication::EMAIL,
        bool $dryRun = false
    ): array {
        // Récupérer les rendez-vous nécessitant des rappels
        $pending = $this->planningService->getPendingReminders();

        if (empty($pending)) {
            return [
                'processed' => [],
                'errors' => [],
                'total' => 0
            ];
        }

        $processed = [];
        $errors = [];
        $count = 0;

        foreach ($pending as $rendezVous) {
            if ($count >= $limit) {
                break;
            }

            if (!$rendezVous instanceof RendezVous) {
                continue;
            }

            try {
                $patient = $rendezVous->getPatient();
                if (!$patient) {
                    $this->logger->warning('Rendez-vous sans patient', [
                        'rdv_id' => (string) $rendezVous->getId()
                    ]);
                    continue;
                }

                if ($dryRun) {
                    $processed[] = [
                        'rdv_id' => (string) $rendezVous->getId(),
                        'start_at' => $rendezVous->getStartAt()?->format('Y-m-d H:i'),
                        'patient' => $patient->getPrenom() . ' ' . $patient->getNom(),
                        'email' => $patient->getEmail(),
                        'dry_run' => true,
                    ];
                } else {
                    $createdBy = $rendezVous->getCreatedBy() ?? $this->userRepository->findOneBy([]);
                    
                    if (!$createdBy instanceof User) {
                        $this->logger->warning('Rendez-vous sans créateur, utilisation d\'un utilisateur par défaut', [
                            'rdv_id' => (string) $rendezVous->getId()
                        ]);
                        $createdBy = $this->userRepository->findOneBy([]);
                    }

                    // Envoyer le rappel
                    $this->sendCommunication(
                        patient: $patient,
                        type: TypeCommunication::RAPPEL_RDV,
                        canal: $canal,
                        data: [
                            'start_at' => $rendezVous->getStartAt()?->format(\DateTimeInterface::ATOM),
                            'lieu' => $rendezVous->getLieu(),
                            'medecin' => $rendezVous->getMedecin() ? [
                                'nom' => $rendezVous->getMedecin()->getNom(),
                                'prenom' => $rendezVous->getMedecin()->getPrenom(),
                            ] : null,
                        ],
                        createdBy: $createdBy,
                        rendezVous: $rendezVous
                    );

                    // Marquer le rappel comme envoyé
                    $this->planningService->markReminderSent($rendezVous);

                    $processed[] = [
                        'rdv_id' => (string) $rendezVous->getId(),
                        'start_at' => $rendezVous->getStartAt()?->format('Y-m-d H:i'),
                        'patient' => $patient->getPrenom() . ' ' . $patient->getNom(),
                        'email' => $patient->getEmail(),
                        'dry_run' => false,
                    ];
                }

                $count++;
            } catch (\Throwable $e) {
                $this->logger->error('Erreur lors de l\'envoi du rappel', [
                    'rdv_id' => (string) $rendezVous->getId(),
                    'error' => $e->getMessage(),
                    'trace' => $e->getTraceAsString(),
                ]);
                
                $errors[] = [
                    'rdv_id' => (string) $rendezVous->getId(),
                    'patient' => ($rendezVous->getPatient()?->getPrenom() ?? '') . ' ' . ($rendezVous->getPatient()?->getNom() ?? 'Inconnu'),
                    'error' => $e->getMessage(),
                ];
            }
        }

        return [
            'processed' => $processed,
            'errors' => $errors,
            'total' => count($pending)
        ];
    }
}
