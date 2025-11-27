<?php

namespace App\Entity;

use App\Enum\{CanalCommunication, StatutCommunication, TypeCommunication};
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Annotation\Groups;
use Symfony\Component\Uid\Uuid;

/**
 * Entité Communication - Trace et contenu des messages envoyés aux patients
 *
 * Rôle:
 * - Représente un envoi (ou brouillon) d'information: rappels, confirmations,
 *   demandes de documents, etc.
 * - Porte le canal, le type, le statut, les destinataires et le contenu.
 * - Lie éventuellement un patient, un rendez-vous et un template de notification.
 *
 * Notes de conception:
 * - `patient` et `rendezVous` peuvent être nuls pour permettre certains envois
 *   non directement reliés (ex: informations générales).
 * - `template` référence l'entité `Notification` (gabarit), mais le sujet/corps
 *   peuvent être surchargés.
 * - Les enums garantissent l'intégrité métier (type, canal, statut).
 */
#[ORM\Entity]
#[ORM\Table(name:'communications', indexes:[
    new ORM\Index(name:'idx_comm_patient_type', columns:['patient_id','type']),
    new ORM\Index(name:'idx_comm_status', columns:['statut'])
])]
class Communication
{
    #[ORM\Id]
    #[ORM\Column(type:'uuid', unique:true)]
    #[ORM\GeneratedValue(strategy: 'CUSTOM')]
    #[ORM\CustomIdGenerator(class: 'doctrine.uuid_generator')]
    #[Groups(['communication:read', 'communication:write'])]
    private ?Uuid $id = null;

    #[ORM\ManyToOne(targetEntity: Patient::class, inversedBy: 'communications')]
    #[ORM\JoinColumn(nullable:true)]
    #[Groups(['communication:read', 'communication:write'])]
    private ?Patient $patient = null;

    #[ORM\ManyToOne(targetEntity: RendezVous::class, inversedBy: 'communications')]
    #[Groups(['communication:read', 'communication:write'])]
    private ?RendezVous $rendezVous = null;

    #[ORM\ManyToOne(targetEntity: User::class, inversedBy: 'communications')]
    #[Groups(['communication:read', 'communication:write'])]
    private ?User $createdBy = null;

    #[ORM\ManyToOne(targetEntity: Notification::class, inversedBy: 'communications')]
    private ?Notification $template = null;

    #[ORM\Column(type:'string', enumType: TypeCommunication::class)]
    #[Groups(['communication:read', 'communication:write'])]
    private TypeCommunication $type;

    #[ORM\Column(type:'string', enumType: CanalCommunication::class)]
    #[Groups(['communication:read', 'communication:write'])]
    private CanalCommunication $canal;

    #[ORM\Column(length:180, nullable:true)]
    #[Groups(['communication:read', 'communication:write'])]
    private ?string $toEmail = null;

    #[ORM\Column(length:30, nullable:true)]
    #[Groups(['communication:read', 'communication:write'])]
    private ?string $toPhone = null;

    #[ORM\Column(length:180, nullable:true)]
    #[Groups(['communication:read', 'communication:write'])]
    private ?string $sujet = null;

    #[ORM\Column(type:'text', nullable:true)]
    #[Groups(['communication:read', 'communication:write'])]
    private ?string $contenu = null;

    #[ORM\Column(type:'string', enumType: StatutCommunication::class)]
    #[Groups(['communication:read', 'communication:write'])]
    private StatutCommunication $statut = StatutCommunication::BROUILLON;

    #[ORM\Column(type:'datetime', nullable:true)]
    #[Groups(['communication:read', 'communication:write'])]
    private ?\DateTimeInterface $sentAt = null;

    #[ORM\Column(type:'datetime_immutable')]
    #[Groups(['communication:read', 'communication:write'])]
    private \DateTimeImmutable $createdAt;

    public function __construct()
    {
        $this->createdAt = new \DateTimeImmutable();
    }

    // Getters/setters
    public function getId(): ?Uuid
    {
        return $this->id;
    }

    public function getPatient(): ?Patient
    {
        return $this->patient;
    }
    public function setPatient(?Patient $patient): self
    {
        $this->patient = $patient;
        return $this;
    }

    public function getRendezVous(): ?RendezVous
    {
        return $this->rendezVous;
    }
    public function setRendezVous(?RendezVous $rendezVous): self
    {
        $this->rendezVous = $rendezVous;
        return $this;
    }

    public function getCreatedBy(): ?User
    {
        return $this->createdBy;
    }
    public function setCreatedBy(?User $createdBy): self
    {
        $this->createdBy = $createdBy;
        return $this;
    }

    public function getTemplate(): ?Notification
    {
        return $this->template;
    }
    public function setTemplate(?Notification $template): self
    {
        $this->template = $template;
        return $this;
    }

    public function getType(): TypeCommunication
    {
        return $this->type;
    }
    public function setType(TypeCommunication $type): self
    {
        $this->type = $type;
        return $this;
    }

    public function getCanal(): CanalCommunication
    {
        return $this->canal;
    }
    public function setCanal(CanalCommunication $canal): self
    {
        $this->canal = $canal;
        return $this;
    }

    public function getToEmail(): ?string
    {
        return $this->toEmail;
    }
    public function setToEmail(?string $toEmail): self
    {
        $this->toEmail = $toEmail ? strtolower($toEmail) : null;
        return $this;
    }

    public function getToPhone(): ?string
    {
        return $this->toPhone;
    }
    public function setToPhone(?string $toPhone): self
    {
        $this->toPhone = $toPhone;
        return $this;
    }

    public function getSujet(): ?string
    {
        return $this->sujet;
    }
    public function setSujet(?string $sujet): self
    {
        $this->sujet = $sujet;
        return $this;
    }

    public function getContenu(): ?string
    {
        return $this->contenu;
    }
    public function setContenu(?string $contenu): self
    {
        $this->contenu = $contenu;
        return $this;
    }

    public function getStatut(): StatutCommunication
    {
        return $this->statut;
    }
    public function setStatut(StatutCommunication $statut): self
    {
        $this->statut = $statut;
        return $this;
    }

    public function getSentAt(): ?\DateTimeInterface
    {
        return $this->sentAt;
    }
    public function setSentAt(?\DateTimeInterface $sentAt): self
    {
        $this->sentAt = $sentAt;
        return $this;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }
    public function setCreatedAt(\DateTimeImmutable $createdAt): self
    {
        $this->createdAt = $createdAt;
        return $this;
    }
}
