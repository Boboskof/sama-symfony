<?php
namespace App\Entity;

use App\Repository\PatientRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\ApiFilter;
use ApiPlatform\Doctrine\Orm\Filter\SearchFilter;
use ApiPlatform\Doctrine\Orm\Filter\OrderFilter;
use ApiPlatform\Doctrine\Orm\Filter\DateFilter;
use Symfony\Component\Serializer\Annotation\Groups;
use Symfony\Component\Serializer\Annotation\MaxDepth;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use App\Enum\Genre;

/**
 * Entité Patient - Gestion des patients du cabinet médical
 * 
 * Cette entité représente les patients du cabinet médical SAMA.
 * Elle contient toutes les informations personnelles, médicales et administratives
 * nécessaires au suivi des patients : identité, coordonnées, couverture sociale,
 * rendez-vous, documents et communications.
 * 
 * @author Borys web5
 * @version 1.0
 */
#[ORM\Entity(repositoryClass: PatientRepository::class)]
#[ORM\Table(name:'patients', indexes: [
    new ORM\Index(name:'idx_patient_identite', columns:['nom','prenom','date_naissance']),
    new ORM\Index(name:'idx_patient_ville', columns:['ville']),
])]
#[ORM\HasLifecycleCallbacks]
#[UniqueEntity(fields: ['email'], message: 'Cette adresse email est déjà utilisée.')]
#[ApiResource(
    normalizationContext: ['groups' => ['patient:read']],
    denormalizationContext: ['groups' => ['patient:write']]
)]
#[ApiFilter(SearchFilter::class, properties: [
    'nom' => 'partial',
    'prenom' => 'partial',
    'email' => 'partial',
    'telephone' => 'partial',
    'ville' => 'partial',
    'codePostal' => 'exact',
    'numeroSecu' => 'partial',
    'organismeSecu' => 'partial',
    'createdBy' => 'exact',
    'couvertures.mutuelle.nom' => 'partial',
    'couvertures.numeroAdherent' => 'partial'
])]
#[ApiFilter(OrderFilter::class, properties: ['createdAt', 'nom', 'prenom', 'dateNaissance'], arguments: ['orderParameterName' => 'order'])]
#[ApiFilter(DateFilter::class, properties: ['dateNaissance', 'createdAt'])]
class Patient
{
    /** @var Uuid|null Identifiant unique du patient (UUID v4) */
    #[ORM\Id]
    #[ORM\Column(type:'uuid', unique:true)]
    #[ORM\GeneratedValue(strategy: 'CUSTOM')]
    #[ORM\CustomIdGenerator(class: 'doctrine.uuid_generator')]
    #[Groups(['patient:read'])]
    private ?Uuid $id = null;

    /** @var string|null Numéro de sécurité sociale (format: 1 85 03 75 123 456 78) */
    #[ORM\Column(length: 20, unique: true, nullable: true)]
    #[Groups(['patient:read', 'patient:write'])]
    private ?string $numeroSecu = null;

    /** @var string|null Organisme de sécurité sociale (CPAM, MSA, etc.) */
    #[ORM\Column(length: 100, nullable: true)]
    #[Groups(['patient:read', 'patient:write'])]
    private ?string $organismeSecu = null;

    /** @var string|null Prénom du patient */
    #[ORM\Column(length: 100, nullable: true)]
    #[Assert\NotBlank(message: 'Le prénom est obligatoire.')]
    #[Groups(['patient:read', 'patient:write'])]
    private ?string $prenom = null;

    /** @var string|null Nom de famille du patient */
    #[ORM\Column(length: 100, nullable: true)]
    #[Assert\NotBlank(message: 'Le nom est obligatoire.')]
    #[Groups(['patient:read', 'patient:write'])]
    private ?string $nom = null;

    /** @var Genre Genre du patient (Mr, Mme, Dr, etc.) */
    #[ORM\Column(type: 'string', enumType: Genre::class)]
    #[Groups(['patient:read', 'patient:write'])]
    private Genre $genre;

    /** @var \DateTimeInterface|null Date de naissance du patient */
    #[ORM\Column(name:'date_naissance', type:'date', nullable: true)]
    #[Groups(['patient:read', 'patient:write'])]
    private ?\DateTimeInterface $dateNaissance = null;

    /** @var string|null Adresse email du patient (optionnelle) */
    #[ORM\Column(length: 180, nullable: true)]
    #[Assert\Email(message: 'L\'adresse email n\'est pas valide.')]
    #[Groups(['patient:read', 'patient:write'])]
    private ?string $email = null;

    /** @var string|null Numéro de téléphone du patient (optionnel) */
    #[ORM\Column(length: 30, nullable: true)]
    #[Assert\Regex(pattern: '/^0\d{9}$/', message: 'Le numéro de téléphone doit commencer par 0 et contenir 10 chiffres.')]
    #[Groups(['patient:read', 'patient:write'])]
    private ?string $telephone = null;

    /** @var string|null Première ligne d'adresse (rue, numéro) */
    #[ORM\Column(length: 255, nullable: true)]
    #[Groups(['patient:read', 'patient:write'])]
    private ?string $adresseL1 = null;

    /** @var string|null Deuxième ligne d'adresse (complément, appartement) */
    #[ORM\Column(length: 255, nullable: true)]
    #[Groups(['patient:read', 'patient:write'])]
    private ?string $adresseL2 = null;

    /** @var string|null Code postal de l'adresse */
    #[ORM\Column(length: 12, nullable: true)]
    #[Groups(['patient:read', 'patient:write'])]
    private ?string $codePostal = null;

    /** @var string|null Ville de résidence */
    #[ORM\Column(length: 120, nullable: true)]
    #[Groups(['patient:read', 'patient:write'])]
    private ?string $ville = null;

    /** @var string|null Notes médicales et observations sur le patient */
    #[ORM\Column(type:'text', nullable: true)]
    #[Groups(['patient:read', 'patient:write'])]
    private ?string $notes = null;

    /** @var \DateTimeImmutable Date de création du dossier patient */
    #[ORM\Column(type:'datetime_immutable')]
    #[Groups(['patient:read'])]
    private \DateTimeImmutable $createdAt;

    /** @var \DateTimeInterface Date de dernière modification du dossier */
    #[ORM\Column(type:'datetime')]
    #[Groups(['patient:read'])]
    private \DateTimeInterface $updatedAt;

    // Relations
    #[ORM\ManyToOne(targetEntity: User::class, inversedBy: 'patients')]
    #[ORM\JoinColumn(nullable: true)]
    #[Groups(['patient:read'])]
    #[MaxDepth(1)]
    private ?User $createdBy = null;


    // Relations inverses
    #[ORM\OneToMany(mappedBy: 'patient', targetEntity: RendezVous::class, cascade: ['remove'])]
    private Collection $rendezVous;

    #[ORM\OneToMany(mappedBy: 'patient', targetEntity: Document::class, cascade: ['remove'])]
    private Collection $documents;

    #[ORM\OneToMany(mappedBy: 'patient', targetEntity: Communication::class, cascade: ['remove'])]
    private Collection $communications;

    #[ORM\OneToMany(mappedBy: 'patient', targetEntity: Couverture::class, cascade: ['remove'])]
    #[Groups(['patient:read'])]
    private Collection $couvertures;

    public function __construct()
    {
        $now = new \DateTimeImmutable();
        $this->createdAt = $now;
        $this->updatedAt = $now;
        $this->genre = Genre::Mr; // Valeur par défaut
        
        // Initialiser les collections
        $this->rendezVous = new ArrayCollection();
        $this->documents = new ArrayCollection();
        $this->communications = new ArrayCollection();
        $this->couvertures = new ArrayCollection();
    }

    #[ORM\PreUpdate]
    public function touchUpdatedAt(): void
    {
        $this->updatedAt = new \DateTime();
    }

    // ===== Getters / Setters =====
    public function getId(): ?Uuid { return $this->id; }

    #[Groups(['patient:read'])]
    public function getNumeroSecu(): ?string { return $this->numeroSecu; }
    public function setNumeroSecu(?string $numeroSecu): self { $this->numeroSecu = $numeroSecu ? preg_replace('/\s+/', '', $numeroSecu) : null; return $this; }

    #[Groups(['patient:read'])]
    public function getOrganismeSecu(): ?string { return $this->organismeSecu; }
    public function setOrganismeSecu(?string $organismeSecu): self { $this->organismeSecu = $organismeSecu; return $this; }

    #[Groups(['patient:read'])]
    public function getPrenom(): ?string { return $this->prenom; }
    public function setPrenom(?string $prenom): self { $this->prenom = $prenom; return $this; }

    #[Groups(['patient:read'])]
    public function getNom(): ?string { return $this->nom; }
    public function setNom(?string $nom): self { $this->nom = $nom; return $this; }

    public function getGenre(): Genre { return $this->genre; }
    public function setGenre(Genre $genre): self { $this->genre = $genre; return $this; }

    public function getDateNaissance(): ?\DateTimeInterface { return $this->dateNaissance; }
    public function setDateNaissance(?\DateTimeInterface $d): self { $this->dateNaissance = $d; return $this; }

    #[Groups(['patient:read'])]
    public function getEmail(): ?string { return $this->email; }
    public function setEmail(?string $email): self { $this->email = $email ? strtolower($email) : null; return $this; }

    #[Groups(['patient:read'])]
    public function getTelephone(): ?string { return $this->telephone; }
    public function setTelephone(?string $telephone): self { 
        $this->telephone = $telephone ? preg_replace('/[^0-9]/', '', $telephone) : null; 
        return $this; 
    }

    #[Groups(['patient:read'])]
    public function getAdresseL1(): ?string { return $this->adresseL1; }
    public function setAdresseL1(?string $adresseL1): self { $this->adresseL1 = $adresseL1; return $this; }

    #[Groups(['patient:read'])]
    public function getAdresseL2(): ?string { return $this->adresseL2; }
    public function setAdresseL2(?string $adresseL2): self { $this->adresseL2 = $adresseL2; return $this; }

    #[Groups(['patient:read'])]
    public function getCodePostal(): ?string { return $this->codePostal; }
    public function setCodePostal(?string $codePostal): self { $this->codePostal = $codePostal; return $this; }

    #[Groups(['patient:read'])]
    public function getVille(): ?string { return $this->ville; }
    public function setVille(?string $ville): self { $this->ville = $ville; return $this; }

    #[Groups(['patient:read'])]
    public function getNotes(): ?string { return $this->notes; }
    public function setNotes(?string $notes): self { $this->notes = $notes; return $this; }

    public function getCreatedAt(): \DateTimeImmutable { return $this->createdAt; }
    public function setCreatedAt(\DateTimeImmutable $dt): self { $this->createdAt = $dt; return $this; }

    public function getUpdatedAt(): \DateTimeInterface { return $this->updatedAt; }
    public function setUpdatedAt(\DateTimeInterface $dt): self { $this->updatedAt = $dt; return $this; }

    public function getCreatedBy(): ?User { return $this->createdBy; }
    public function setCreatedBy(?User $createdBy): self { $this->createdBy = $createdBy; return $this; }


    // Relations inverses - Getters
    public function getRendezVous(): Collection
    {
        return $this->rendezVous;
    }

    public function getDocuments(): Collection
    {
        return $this->documents;
    }

    public function getCommunications(): Collection
    {
        return $this->communications;
    }

    public function getCouvertures(): Collection
    {
        return $this->couvertures;
    }

    public function addCouverture(Couverture $couverture): self
    {
        if (!$this->couvertures->contains($couverture)) {
            $this->couvertures[] = $couverture;
            $couverture->setPatient($this);
        }
        return $this;
    }

    public function removeCouverture(Couverture $couverture): self
    {
        if ($this->couvertures->removeElement($couverture)) {
            if ($couverture->getPatient() === $this) {
                $couverture->setPatient(null);
            }
        }
        return $this;
    }
}
