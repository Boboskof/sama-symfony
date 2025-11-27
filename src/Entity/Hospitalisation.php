<?php

namespace App\Entity;

use ApiPlatform\Doctrine\Orm\Filter\DateFilter;
use ApiPlatform\Doctrine\Orm\Filter\OrderFilter;
use ApiPlatform\Doctrine\Orm\Filter\SearchFilter;
use ApiPlatform\Metadata\ApiFilter;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\GetCollection as GetCollectionOp;
use ApiPlatform\Metadata\Delete;
use App\Enum\StatutHospitalisation;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Annotation\Groups;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity]
#[ORM\Table(name: 'hospitalisations', indexes: [
    new ORM\Index(name: 'idx_hosp_patient_status', columns: ['patient_id', 'statut']),
    new ORM\Index(name: 'idx_hosp_dates', columns: ['planned_admission_date','planned_discharge_date'])
])]
#[ORM\HasLifecycleCallbacks]
#[ApiResource(
    normalizationContext: ['groups' => ['hospitalisation:read', 'patient:read'], 'enable_max_depth' => true],
    denormalizationContext: ['groups' => ['hospitalisation:write']],
    operations: [
        new Get(normalizationContext: ['groups' => ['hospitalisation:read', 'patient:read'], 'enable_max_depth' => true]),
        new GetCollection(normalizationContext: ['groups' => ['hospitalisation:read', 'patient:read'], 'enable_max_depth' => true]),
        new GetCollectionOp(
            uriTemplate: '/hospitalisations/search',
            controller: \App\Controller\HospitalisationSearchController::class,
            normalizationContext: ['groups' => ['hospitalisation:read', 'patient:read'], 'enable_max_depth' => true],
            name: 'hospitalisation_search'
        ),
        // POST désactivé car géré par HospitalisationActionController
        new \ApiPlatform\Metadata\Patch(security: 'is_granted("ROLE_USER")', normalizationContext: ['groups' => ['hospitalisation:read', 'patient:read'], 'enable_max_depth' => true]),
        new Delete(
            security: 'is_granted("ROLE_FORMATEUR") or is_granted("ROLE_ADMIN") or object.getCreatedBy() === user',
            securityMessage: 'Suppression autorisée seulement pour le formateur, l\'admin ou le créateur de l\'hospitalisation.'
        )
    ]
)]
#[ApiFilter(SearchFilter::class, properties: [
    'patient.id' => 'exact',
    'statut' => 'exact',
    'uniteService' => 'partial',
])]
#[ApiFilter(DateFilter::class, properties: [
    'preAdmissionDate',
    'plannedAdmissionDate',
    'plannedDischargeDate',
    'admittedAt',
    'dischargedAt'
])]
#[ApiFilter(OrderFilter::class, properties: [
    'plannedAdmissionDate' => 'ASC',
    'admittedAt' => 'DESC',
    'dischargedAt' => 'DESC'
], arguments: ['orderParameterName' => 'order'])]
class Hospitalisation
{
    #[ORM\Id]
    #[ORM\Column(type: 'uuid', unique: true)]
    #[ORM\GeneratedValue(strategy: 'CUSTOM')]
    #[ORM\CustomIdGenerator(class: 'doctrine.uuid_generator')]
    #[Groups(['hospitalisation:read'])]
    private ?Uuid $id = null;

    #[ORM\ManyToOne(targetEntity: Patient::class, inversedBy: 'hospitalisations')]
    #[ORM\JoinColumn(nullable: false)]
    #[Groups(['hospitalisation:read','hospitalisation:write'])]
    private Patient $patient;

    #[ORM\Column(type: 'string', enumType: StatutHospitalisation::class)]
    #[Groups(['hospitalisation:read','hospitalisation:write'])]
    private StatutHospitalisation $statut = StatutHospitalisation::PROPOSEE;

    #[ORM\Column(length: 120, nullable: true)]
    #[Groups(['hospitalisation:read','hospitalisation:write'])]
    private ?string $motifAdministratif = null;

    #[ORM\Column(name: 'pre_admission_date', type: 'datetime', nullable: true)]
    #[Groups(['hospitalisation:read','hospitalisation:write'])]
    private ?\DateTimeInterface $preAdmissionDate = null;

    #[ORM\Column(name: 'planned_admission_date', type: 'datetime', nullable: true)]
    #[Groups(['hospitalisation:read','hospitalisation:write'])]
    private ?\DateTimeInterface $plannedAdmissionDate = null;

    #[ORM\Column(name: 'planned_discharge_date', type: 'datetime', nullable: true)]
    #[Groups(['hospitalisation:read','hospitalisation:write'])]
    private ?\DateTimeInterface $plannedDischargeDate = null;

    #[ORM\Column(type: 'datetime', nullable: true)]
    #[Groups(['hospitalisation:read'])]
    private ?\DateTimeInterface $admittedAt = null;

    #[ORM\Column(type: 'datetime', nullable: true)]
    #[Groups(['hospitalisation:read'])]
    private ?\DateTimeInterface $dischargedAt = null;

    #[ORM\Column(length: 120, nullable: true)]
    #[Groups(['hospitalisation:read','hospitalisation:write'])]
    private ?string $uniteService = null;

    #[ORM\Column(length: 60, nullable: true)]
    #[Groups(['hospitalisation:read','hospitalisation:write'])]
    private ?string $chambre = null;

    #[ORM\Column(length: 60, nullable: true)]
    #[Groups(['hospitalisation:read','hospitalisation:write'])]
    private ?string $lit = null;

    #[ORM\Column(type: 'json', nullable: true)]
    #[Groups(['hospitalisation:read','hospitalisation:write'])]
    private ?array $mutuelleSnapshot = null;

    #[ORM\Column(type: 'json', nullable: true)]
    #[Groups(['hospitalisation:read','hospitalisation:write'])]
    private ?array $checklist = null; // ex: {piece_identite:true, attestation_mutuelle:false, consentement:true}

    #[ORM\Column(length: 180, nullable: true)]
    #[Groups(['hospitalisation:read','hospitalisation:write'])]
    private ?string $contactUrgenceNom = null;

    #[ORM\Column(length: 30, nullable: true)]
    #[Groups(['hospitalisation:read','hospitalisation:write'])]
    private ?string $contactUrgenceTelephone = null;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[Groups(['hospitalisation:read'])]
    private ?User $createdBy = null;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[Groups(['hospitalisation:read'])]
    private ?User $updatedBy = null;

    #[ORM\Column(length: 180, nullable: true)]
    #[Groups(['hospitalisation:read','hospitalisation:write'])]
    private ?string $decisionPar = null; // médecin simulé

    #[ORM\Column(type: 'datetime', nullable: true)]
    #[Groups(['hospitalisation:read','hospitalisation:write'])]
    private ?\DateTimeInterface $decisionAt = null;

    #[ORM\ManyToOne(targetEntity: RendezVous::class)]
    #[Groups(['hospitalisation:read','hospitalisation:write'])]
    private ?RendezVous $rendezVousPreAdmission = null;

    #[ORM\Column(type: 'datetime_immutable')]
    #[Groups(['hospitalisation:read'])]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(type: 'datetime')]
    #[Groups(['hospitalisation:read'])]
    private \DateTimeInterface $updatedAt;

    public function __construct()
    {
        $now = new \DateTimeImmutable();
        $this->createdAt = $now;
        $this->updatedAt = $now;
    }

    #[ORM\PreUpdate]
    public function touchUpdatedAt(): void
    {
        $this->updatedAt = new \DateTime();
    }

    public function getId(): ?Uuid
    {
        return $this->id;
    }

    public function getPatient(): Patient
    {
        return $this->patient;
    }
    public function setPatient(Patient $patient): self
    {
        $this->patient = $patient;
        return $this;
    }

    public function getStatut(): StatutHospitalisation
    {
        return $this->statut;
    }
    public function setStatut(StatutHospitalisation $statut): self
    {
        $this->statut = $statut;
        return $this;
    }

    public function getMotifAdministratif(): ?string
    {
        return $this->motifAdministratif;
    }
    public function setMotifAdministratif(?string $motif): self
    {
        $this->motifAdministratif = $motif;
        return $this;
    }

    public function getPreAdmissionDate(): ?\DateTimeInterface
    {
        return $this->preAdmissionDate;
    }
    public function setPreAdmissionDate(?\DateTimeInterface $d): self
    {
        $this->preAdmissionDate = $d;
        return $this;
    }

    public function getPlannedAdmissionDate(): ?\DateTimeInterface
    {
        return $this->plannedAdmissionDate;
    }
    public function setPlannedAdmissionDate(?\DateTimeInterface $d): self
    {
        $this->plannedAdmissionDate = $d;
        return $this;
    }

    public function getPlannedDischargeDate(): ?\DateTimeInterface
    {
        return $this->plannedDischargeDate;
    }
    public function setPlannedDischargeDate(?\DateTimeInterface $d): self
    {
        $this->plannedDischargeDate = $d;
        return $this;
    }

    public function getAdmittedAt(): ?\DateTimeInterface
    {
        return $this->admittedAt;
    }
    public function setAdmittedAt(?\DateTimeInterface $d): self
    {
        $this->admittedAt = $d;
        return $this;
    }

    public function getDischargedAt(): ?\DateTimeInterface
    {
        return $this->dischargedAt;
    }
    public function setDischargedAt(?\DateTimeInterface $d): self
    {
        $this->dischargedAt = $d;
        return $this;
    }

    public function getUniteService(): ?string
    {
        return $this->uniteService;
    }
    public function setUniteService(?string $u): self
    {
        $this->uniteService = $u;
        return $this;
    }

    public function getChambre(): ?string
    {
        return $this->chambre;
    }
    public function setChambre(?string $c): self
    {
        $this->chambre = $c;
        return $this;
    }

    public function getLit(): ?string
    {
        return $this->lit;
    }
    public function setLit(?string $l): self
    {
        $this->lit = $l;
        return $this;
    }

    public function getMutuelleSnapshot(): ?array
    {
        return $this->mutuelleSnapshot;
    }
    public function setMutuelleSnapshot(?array $s): self
    {
        $this->mutuelleSnapshot = $s;
        return $this;
    }

    public function getChecklist(): ?array
    {
        return $this->checklist;
    }
    public function setChecklist(?array $c): self
    {
        $this->checklist = $c;
        return $this;
    }

    public function getContactUrgenceNom(): ?string
    {
        return $this->contactUrgenceNom;
    }
    public function setContactUrgenceNom(?string $n): self
    {
        $this->contactUrgenceNom = $n;
        return $this;
    }

    public function getContactUrgenceTelephone(): ?string
    {
        return $this->contactUrgenceTelephone;
    }
    public function setContactUrgenceTelephone(?string $t): self
    {
        $this->contactUrgenceTelephone = $t;
        return $this;
    }

    public function getCreatedBy(): ?User
    {
        return $this->createdBy;
    }
    public function setCreatedBy(?User $u): self
    {
        $this->createdBy = $u;
        return $this;
    }

    public function getUpdatedBy(): ?User
    {
        return $this->updatedBy;
    }
    public function setUpdatedBy(?User $u): self
    {
        $this->updatedBy = $u;
        return $this;
    }

    public function getDecisionPar(): ?string
    {
        return $this->decisionPar;
    }
    public function setDecisionPar(?string $d): self
    {
        $this->decisionPar = $d;
        return $this;
    }

    public function getDecisionAt(): ?\DateTimeInterface
    {
        return $this->decisionAt;
    }
    public function setDecisionAt(?\DateTimeInterface $d): self
    {
        $this->decisionAt = $d;
        return $this;
    }

    public function getRendezVousPreAdmission(): ?RendezVous
    {
        return $this->rendezVousPreAdmission;
    }
    public function setRendezVousPreAdmission(?RendezVous $r): self
    {
        $this->rendezVousPreAdmission = $r;
        return $this;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }
    public function getUpdatedAt(): \DateTimeInterface
    {
        return $this->updatedAt;
    }

    /**
     * Retourne le tag d'association standard pour les documents liés
     * Exemple: "Hospitalisation #<UUID>"
     */
    public function getDocumentTag(): ?string
    {
        return $this->id ? ('Hospitalisation #' . (string) $this->id) : null;
    }
}
