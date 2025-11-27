<?php

namespace App\Entity;

use ApiPlatform\Doctrine\Orm\Filter\BooleanFilter;
use ApiPlatform\Doctrine\Orm\Filter\DateFilter;
use ApiPlatform\Doctrine\Orm\Filter\OrderFilter;
use ApiPlatform\Doctrine\Orm\Filter\SearchFilter;
use ApiPlatform\Metadata\ApiFilter;
use ApiPlatform\Metadata\ApiResource;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Annotation\Groups;
use Symfony\Component\Uid\Uuid;

/**
 * Entité Couverture - Gestion des couvertures sociales des patients
 *
 * Rôle:
 * - Lie un patient à une mutuelle (obligatoires tous deux) avec un numéro
 *   d'adhérent et des dates de validité.
 * - Un patient peut avoir plusieurs couvertures (ex: AMO + AMC).
 *
 * Notes:
 * - Les associations `patient` et `mutuelle` sont non-nullables au niveau
 *   base de données; la dissociation nécessite soit suppression soit
 *   réaffectation.
 *
 * @author Borys web5
 * @version 1.0
 */
#[ORM\Entity]
#[ORM\Table(name: 'couvertures')]
#[ORM\UniqueConstraint(name: 'uniq_patient_mutuelle', columns: ['patient_id', 'mutuelle_id'])]
#[ApiResource(
    normalizationContext: ['groups' => ['couverture:read']],
    denormalizationContext: ['groups' => ['couverture:write']]
)]
#[ApiFilter(SearchFilter::class, properties: [
    'numeroAdherent' => 'partial',
    'patient.id' => 'exact',
    'patient.nom' => 'partial',
    'patient.prenom' => 'partial',
    'mutuelle.id' => 'exact',
    'mutuelle.nom' => 'partial'
])]
#[ApiFilter(OrderFilter::class, properties: ['dateDebut', 'dateFin', 'numeroAdherent'], arguments: ['orderParameterName' => 'order'])]
#[ApiFilter(DateFilter::class, properties: ['dateDebut', 'dateFin'])]
#[ApiFilter(BooleanFilter::class, properties: ['valide'])]
class Couverture
{
    /** @var Uuid|null Identifiant unique de la couverture (UUID v4) */
    #[ORM\Id]
    #[ORM\Column(type: 'uuid', unique: true)]
    #[ORM\GeneratedValue(strategy: 'CUSTOM')]
    #[ORM\CustomIdGenerator(class: 'doctrine.uuid_generator')]
    #[Groups(['couverture:read'])]
    private ?Uuid $id = null;

    /** @var Patient Patient propriétaire de cette couverture */
    #[ORM\ManyToOne(targetEntity: Patient::class, inversedBy: 'couvertures')]
    #[ORM\JoinColumn(nullable: false)]
    #[Groups(['couverture:read', 'couverture:write'])]
    private Patient $patient;

    /** @var Mutuelle Mutuelle/organisme de cette couverture */
    #[ORM\ManyToOne(targetEntity: Mutuelle::class, inversedBy: 'couvertures')]
    #[ORM\JoinColumn(nullable: false)]
    #[Groups(['couverture:read', 'couverture:write'])]
    private Mutuelle $mutuelle;

    /** @var string Numéro d'adhérent/contrat de la couverture */
    #[ORM\Column(length: 50)]
    #[Groups(['couverture:read', 'couverture:write'])]
    private string $numeroAdherent;

    /** @var \DateTimeInterface|null Date de début de validité de la couverture */
    #[ORM\Column(type: 'date', nullable: true)]
    #[Groups(['couverture:read', 'couverture:write'])]
    private ?\DateTimeInterface $dateDebut = null;

    /** @var \DateTimeInterface|null Date de fin de validité de la couverture */
    #[ORM\Column(type: 'date', nullable: true)]
    #[Groups(['couverture:read', 'couverture:write'])]
    private ?\DateTimeInterface $dateFin = null;

    /** @var bool Statut valide/invalide de la couverture */
    #[ORM\Column(type: 'boolean', options: ['default' => true])]
    #[Groups(['couverture:read', 'couverture:write'])]
    private bool $valide = true;

    // Getters/setters
    public function getId(): ?Uuid
    {
        return $this->id;
    }

    public function getPatient(): Patient
    {
        return $this->patient;
    }
    public function setPatient(?Patient $patient): self
    {
        $this->patient = $patient;
        return $this;
    }

    public function getMutuelle(): Mutuelle
    {
        return $this->mutuelle;
    }
    public function setMutuelle(Mutuelle $mutuelle): self
    {
        $this->mutuelle = $mutuelle;
        return $this;
    }

    public function getNumeroAdherent(): string
    {
        return $this->numeroAdherent;
    }
    public function setNumeroAdherent(string $numeroAdherent): self
    {
        $this->numeroAdherent = $numeroAdherent;
        return $this;
    }

    public function getDateDebut(): ?\DateTimeInterface
    {
        return $this->dateDebut;
    }
    public function setDateDebut(?\DateTimeInterface $dateDebut): self
    {
        $this->dateDebut = $dateDebut;
        return $this;
    }

    public function getDateFin(): ?\DateTimeInterface
    {
        return $this->dateFin;
    }
    public function setDateFin(?\DateTimeInterface $dateFin): self
    {
        $this->dateFin = $dateFin;
        return $this;
    }

    public function isValide(): bool
    {
        return $this->valide;
    }
    public function setValide(bool $valide): self
    {
        $this->valide = $valide;
        return $this;
    }

    /**
     * Calcule le statut de validité en temps réel basé sur les dates
     *
     * @return bool True si la couverture est valide, false sinon
     */
    public function isCurrentlyValid(): bool
    {
        $today = new \DateTime();

        // Si pas de date de début, considérer comme valide
        if (!$this->dateDebut) {
            return true;
        }

        // Si pas encore commencée, invalide
        if ($this->dateDebut > $today) {
            return false;
        }

        // Si pas de date de fin, considérer comme valide
        if (!$this->dateFin) {
            return true;
        }

        // Si expirée, invalide
        if ($this->dateFin < $today) {
            return false;
        }

        // Sinon, valide
        return true;
    }

    /**
     * Retourne le statut textuel de la couverture
     *
     * @return string Statut de la couverture (VALIDE, EXPIRÉE, FUTURE)
     */
    public function getStatusText(): string
    {
        $today = new \DateTime();

        if (!$this->dateDebut) {
            return 'VALIDE';
        }

        if ($this->dateDebut > $today) {
            return 'FUTURE';
        }

        if ($this->dateFin && $this->dateFin < $today) {
            return 'EXPIRÉE';
        }

        return 'VALIDE';
    }

}
