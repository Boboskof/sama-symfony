<?php

namespace App\Entity;

use ApiPlatform\Doctrine\Orm\Filter\DateFilter;
use ApiPlatform\Doctrine\Orm\Filter\ExistsFilter;
use ApiPlatform\Doctrine\Orm\Filter\OrderFilter;
use ApiPlatform\Doctrine\Orm\Filter\SearchFilter;
use ApiPlatform\Metadata\ApiFilter;
use ApiPlatform\Metadata\ApiResource;
use App\Enum\StatutRendezVous;
use App\Repository\RendezVousRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Annotation\Groups;
use Symfony\Component\Serializer\Annotation\MaxDepth;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity(repositoryClass: RendezVousRepository::class)]
#[ORM\Table(name:'rendez_vous', indexes:[
    new ORM\Index(name:'idx_rdv_time', columns:['start_at','end_at'])
])]
#[ApiResource(
    shortName: 'RendezVous',
    normalizationContext: ['groups' => ['rdv:read']],
    denormalizationContext: ['groups' => ['rdv:write']]
)]
#[ApiFilter(SearchFilter::class, properties: [
    'patient.nom' => 'partial',
    'patient.prenom' => 'partial',
    'medecin.nom' => 'partial',
    'medecin.prenom' => 'partial',
    'statut' => 'exact',
    'motif' => 'partial'
])]
#[ApiFilter(OrderFilter::class, properties: ['startAt', 'endAt', 'createdAt', 'medecin.nom', 'medecin.prenom'], arguments: ['orderParameterName' => 'order'])]
#[ApiFilter(DateFilter::class, properties: ['startAt', 'endAt', 'createdAt'])]
#[ApiFilter(ExistsFilter::class, properties: ['medecin', 'statut'])]
class RendezVous
{
    #[ORM\Id]
    #[ORM\Column(type:'uuid', unique:true)]
    #[ORM\GeneratedValue(strategy: 'CUSTOM')]
    #[ORM\CustomIdGenerator(class: 'doctrine.uuid_generator')]
    #[Groups(['rdv:read'])]
    private ?Uuid $id = null;

    #[ORM\ManyToOne(targetEntity: Patient::class, inversedBy: 'rendezVous')]
    #[ORM\JoinColumn(nullable:false)]
    #[Groups(['rdv:read', 'rdv:write'])]
    #[MaxDepth(1)]
    private ?Patient $patient = null;

    #[ORM\ManyToOne(targetEntity: Medecin::class)]
    #[Groups(['rdv:read', 'rdv:write'])]
    #[MaxDepth(1)]
    private ?Medecin $medecin = null;

    #[ORM\ManyToOne(targetEntity: User::class, inversedBy: 'rendezVous')]
    #[Groups(['rdv:read'])]
    #[MaxDepth(1)]
    private ?User $createdBy = null;

    // Relations inverses
    #[ORM\OneToMany(mappedBy: 'rendezVous', targetEntity: Communication::class, cascade: ['remove'])]
    private Collection $communications;

    #[ORM\Column(type:'datetime')]
    #[Groups(['rdv:read', 'rdv:write'])]
    private ?\DateTimeInterface $startAt = null;

    #[ORM\Column(type:'datetime')]
    #[Groups(['rdv:read', 'rdv:write'])]
    private ?\DateTimeInterface $endAt = null;

    #[ORM\Column(type:'string', enumType: StatutRendezVous::class)]
    #[Groups(['rdv:read', 'rdv:write'])]
    private StatutRendezVous $statut = StatutRendezVous::PLANIFIE;

    #[ORM\Column(length:255, nullable:true)]
    #[Groups(['rdv:read', 'rdv:write'])]
    private ?string $motif = null;

    #[ORM\Column(length:120, nullable:true)]
    #[Groups(['rdv:read', 'rdv:write'])]
    private ?string $lieu = null;

    #[ORM\Column(type:'text', nullable:true)]
    #[Groups(['rdv:read', 'rdv:write'])]
    private ?string $notes = null;

    #[ORM\Column(type:'datetime_immutable')]
    #[Groups(['rdv:read'])]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(type:'boolean', options: ['default' => false])]
    #[Groups(['rdv:read'])]
    private bool $reminderSent = false;

    #[ORM\Column(type:'datetime', nullable: true)]
    #[Groups(['rdv:read'])]
    private ?\DateTimeInterface $updatedAt = null;

    public function __construct()
    {
        $this->createdAt = new \DateTimeImmutable();
        $this->communications = new ArrayCollection();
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
    public function setPatient(Patient $patient): self
    {
        $this->patient = $patient;
        return $this;
    }

    public function getMedecin(): ?Medecin
    {
        return $this->medecin;
    }
    public function setMedecin(?Medecin $medecin): self
    {
        $this->medecin = $medecin;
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

    public function getStartAt(): ?\DateTimeInterface
    {
        return $this->startAt;
    }
    public function setStartAt(\DateTimeInterface $startAt): self
    {
        $this->startAt = $startAt;
        return $this;
    }

    public function getEndAt(): ?\DateTimeInterface
    {
        return $this->endAt;
    }
    public function setEndAt(\DateTimeInterface $endAt): self
    {
        $this->endAt = $endAt;
        return $this;
    }

    public function getStatut(): StatutRendezVous
    {
        return $this->statut;
    }
    public function setStatut(StatutRendezVous $statut): self
    {
        $this->statut = $statut;
        return $this;
    }

    public function getMotif(): ?string
    {
        return $this->motif;
    }
    public function setMotif(?string $motif): self
    {
        $this->motif = $motif;
        return $this;
    }

    public function getLieu(): ?string
    {
        return $this->lieu;
    }
    public function setLieu(?string $lieu): self
    {
        $this->lieu = $lieu;
        return $this;
    }

    public function getNotes(): ?string
    {
        return $this->notes;
    }
    public function setNotes(?string $notes): self
    {
        $this->notes = $notes;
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

    public function isReminderSent(): bool
    {
        return $this->reminderSent;
    }
    public function setReminderSent(bool $reminderSent): self
    {
        $this->reminderSent = $reminderSent;
        return $this;
    }

    public function getUpdatedAt(): ?\DateTimeInterface
    {
        return $this->updatedAt;
    }
    public function setUpdatedAt(?\DateTimeInterface $updatedAt): self
    {
        $this->updatedAt = $updatedAt;
        return $this;
    }

    // Relations inverses - Communications
    public function getCommunications(): Collection
    {
        return $this->communications;
    }
    public function addCommunication(Communication $communication): self
    {
        if (!$this->communications->contains($communication)) {
            $this->communications[] = $communication;
            $communication->setRendezVous($this);
        }
        return $this;
    }
    public function removeCommunication(Communication $communication): self
    {
        if ($this->communications->removeElement($communication)) {
            if ($communication->getRendezVous() === $this) {
                $communication->setRendezVous(null);
            }
        }
        return $this;
    }
}
