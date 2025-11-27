<?php

namespace App\Entity;

use ApiPlatform\Doctrine\Orm\Filter\ExistsFilter;
use ApiPlatform\Doctrine\Orm\Filter\OrderFilter;
use ApiPlatform\Doctrine\Orm\Filter\SearchFilter;
use ApiPlatform\Metadata\ApiFilter;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\GetCollection;
use App\Enum\TypeStagiaire;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Serializer\Annotation\Groups;
use Symfony\Component\Uid\Uuid;

/**
 * Entité User - Gestion des utilisateurs du système
 *
 * Cette entité représente les utilisateurs de l'application médicale SAMA.
 * Elle implémente les interfaces de sécurité Symfony pour l'authentification
 * et la gestion des rôles. Chaque utilisateur peut créer et gérer des patients,
 * rendez-vous, documents et communications.
 *
 * @author Borys web5
 * @version 1.0
 */
#[ORM\Entity]
#[ORM\Table(name: 'users', indexes: [
    new ORM\Index(name: 'idx_user_created_at', columns: ['created_at'])
])]
#[UniqueEntity(fields: ['email'], message: 'Cet e-mail est déjà utilisé.')]
#[ApiResource(
    operations: [
        new GetCollection(
            uriTemplate: '/users/stagiaires',
            controller: \App\Controller\UserController::class . '::listStagiaires',
            read: false,
            security: "is_granted('ROLE_FORMATEUR')",
            normalizationContext: ['groups' => ['user:read']]
        ),
        // Désactiver l'endpoint API Platform standard /api/users
        // Utiliser l'endpoint personnalisé /api/users du UserController à la place
        // new GetCollection(), // Désactivé pour forcer l'utilisation de l'endpoint personnalisé
    ],
    normalizationContext: ['groups' => ['user:read']],
    denormalizationContext: ['groups' => ['user:write']]
)]
#[ApiFilter(SearchFilter::class, properties: [
    'email' => 'partial',
    'prenom' => 'partial',
    'nom' => 'partial',
    'typeStagiaire' => 'exact',
    'section' => 'partial'
])]
#[ApiFilter(OrderFilter::class, properties: ['email', 'nom', 'createdAt'], arguments: ['orderParameterName' => 'order'])]
#[ApiFilter(ExistsFilter::class, properties: ['typeStagiaire', 'section'])]
class User implements UserInterface, PasswordAuthenticatedUserInterface
{
    /** @var Uuid|null Identifiant unique de l'utilisateur (UUID v4) */
    #[ORM\Id]
    #[ORM\Column(type: 'uuid', unique: true)]
    #[ORM\GeneratedValue(strategy: 'CUSTOM')]
    #[ORM\CustomIdGenerator(class: 'doctrine.uuid_generator')]
    #[Groups(['user:read'])]
    private ?Uuid $id = null;

    /** @var string Adresse email unique de l'utilisateur (utilisée pour l'authentification) */
    #[ORM\Column(length: 180, unique: true)]
    #[Groups(['user:read', 'user:write'])]
    private string $email;

    /** @var string Hash du mot de passe (argon2i/bcrypt) - Ne jamais exposer en API */
    #[ORM\Column(type: 'string')]
    private string $password;

    /** @var string Prénom de l'utilisateur */
    #[ORM\Column(length: 100)]
    #[Groups(['user:read', 'user:write'])]
    private string $prenom;

    /** @var string Nom de famille de l'utilisateur */
    #[ORM\Column(length: 100)]
    #[Groups(['user:read', 'user:write'])]
    private string $nom;

    /** @var bool Statut actif/inactif de l'utilisateur (désactivation douce) */
    #[ORM\Column(type: 'boolean', options: ['default' => true])]
    #[Groups(['user:read'])]
    private bool $statut = true;

    // ========== RELATIONS ==========

    /** @var array<string> Rôles de l'utilisateur (array JSON standard Symfony) */
    #[ORM\Column(type: 'json')]
    #[Groups(['user:read'])]
    private array $roles = [];

    /** @var Collection<AuditLog> Logs d'audit générés par cet utilisateur */
    #[ORM\OneToMany(mappedBy: 'user', targetEntity: AuditLog::class, cascade: ['remove'])]
    private Collection $auditLogs;

    /** @var Collection<Patient> Patients créés par cet utilisateur */
    #[ORM\OneToMany(mappedBy: 'createdBy', targetEntity: Patient::class, cascade: ['remove'])]
    private Collection $patients;

    /** @var Collection<RendezVous> Rendez-vous créés par cet utilisateur */
    #[ORM\OneToMany(mappedBy: 'createdBy', targetEntity: RendezVous::class, cascade: ['remove'])]
    private Collection $rendezVous;

    /** @var Collection<Document> Documents uploadés par cet utilisateur */
    #[ORM\OneToMany(mappedBy: 'uploadedBy', targetEntity: Document::class, cascade: ['remove'])]
    private Collection $documents;

    /** @var Collection<Communication> Communications créées par cet utilisateur */
    #[ORM\OneToMany(mappedBy: 'createdBy', targetEntity: Communication::class, cascade: ['remove'])]
    private Collection $communications;

    /** @var Collection<Medecin> Médecins créés par cet utilisateur */
    #[ORM\OneToMany(mappedBy: 'createdBy', targetEntity: Medecin::class, cascade: ['remove'])]
    private Collection $medecins;

    /** @var Collection<StagiaireNote> Notes reçues par ce stagiaire */
    #[ORM\OneToMany(mappedBy: 'stagiaire', targetEntity: StagiaireNote::class, cascade: ['remove'])]
    private Collection $notesRecues;

    /** @var Collection<StagiaireNote> Notes créées par ce formateur */
    #[ORM\OneToMany(mappedBy: 'formateur', targetEntity: StagiaireNote::class, cascade: ['remove'])]
    private Collection $notesCrees;

    /** @var \DateTimeImmutable Date de création du compte utilisateur */
    #[ORM\Column(name: 'created_at', type: 'datetime_immutable')]
    #[Groups(['user:read'])]
    private \DateTimeImmutable $createdAt;

    /** @var TypeStagiaire|null Type de stagiaire (visible uniquement pour le rôle STAGIAIRE) */
    #[ORM\Column(type: 'string', enumType: TypeStagiaire::class, nullable: true)]
    #[Groups(['user:read', 'user:write'])]
    private ?TypeStagiaire $typeStagiaire = null;

    /** @var string|null Section de formation du stagiaire (ex: BTS, BAC PRO, etc.) */
    #[ORM\Column(length: 100, nullable: true)]
    #[Groups(['user:read', 'user:write'])]
    private ?string $section = null;

    /** @var string|null Rôle principal de l'utilisateur (ROLE_STAGIAIRE, ROLE_FORMATEUR, ROLE_ADMIN) */
    #[ORM\Column(length: 32, nullable: true)]
    #[Groups(['user:read', 'user:write'])]
    private ?string $primaryRole = null;

    public function __construct()
    {
        $this->createdAt = new \DateTimeImmutable();

        // Initialiser les collections
        $this->roles = ['ROLE_USER']; // Rôle par défaut
        $this->auditLogs = new ArrayCollection();
        $this->patients = new ArrayCollection();
        $this->rendezVous = new ArrayCollection();
        $this->documents = new ArrayCollection();
        $this->communications = new ArrayCollection();
        $this->medecins = new ArrayCollection();
        $this->notesRecues = new ArrayCollection();
        $this->notesCrees = new ArrayCollection();

        // valeur par défaut pour le genre si tu veux:
        // $this->genre = Genre::Mr;
    }

    // ========== Getters/Setters ==========
    public function getId(): ?Uuid
    {
        return $this->id;
    }

    public function getEmail(): string
    {
        return $this->email;
    }
    public function setEmail(string $email): self
    {
        $this->email = strtolower($email);
        return $this;
    }

    public function getUserIdentifier(): string
    {
        return $this->email;
    } // UserInterface

    /** @deprecated use getUserIdentifier() */
    public function getUsername(): string
    {
        return $this->email;
    }

    public function getPassword(): string
    {
        return $this->password;
    } // PasswordAuthenticatedUserInterface
    public function setPassword(string $hash): self
    {
        $this->password = $hash;
        return $this;
    }

    public function getPrenom(): string
    {
        return $this->prenom;
    }
    public function setPrenom(string $prenom): self
    {
        $this->prenom = $prenom;
        return $this;
    }

    public function getNom(): string
    {
        return $this->nom;
    }
    public function setNom(string $nom): self
    {
        $this->nom = $nom;
        return $this;
    }

    public function isActif(): bool
    {
        return $this->statut;
    }
    public function setStatut(bool $statut): self
    {
        $this->statut = $statut;
        return $this;
    }

    public function getRoles(): array
    {
        // Toujours ajouter ROLE_USER par défaut
        $roles = $this->roles;
        if (!in_array('ROLE_USER', $roles, true)) {
            $roles[] = 'ROLE_USER';
        }
        return array_values(array_unique($roles));
    }

    // Getters/setters pour les rôles
    public function setRoles(array $roles): self
    {
        $this->roles = $roles;
        return $this;
    }

    public function addRole(string $role): self
    {
        if (!in_array($role, $this->roles, true)) {
            $this->roles[] = $role;
        }
        return $this;
    }

    public function removeRole(string $role): self
    {
        $this->roles = array_values(array_filter($this->roles, fn ($r) => $r !== $role));
        return $this;
    }


    public function getAuditLogs(): Collection
    {
        return $this->auditLogs;
    }
    public function addAuditLog(AuditLog $auditLog): self
    {
        if (!$this->auditLogs->contains($auditLog)) {
            $this->auditLogs[] = $auditLog;
            $auditLog->setUser($this);
        }
        return $this;
    }
    public function removeAuditLog(AuditLog $auditLog): self
    {
        if ($this->auditLogs->removeElement($auditLog)) {
            if ($auditLog->getUser() === $this) {
                $auditLog->setUser(null);
            }
        }
        return $this;
    }

    public function getPatients(): Collection
    {
        return $this->patients;
    }
    public function addPatient(Patient $patient): self
    {
        if (!$this->patients->contains($patient)) {
            $this->patients[] = $patient;
            $patient->setCreatedBy($this);
        }
        return $this;
    }
    public function removePatient(Patient $patient): self
    {
        if ($this->patients->removeElement($patient)) {
            if ($patient->getCreatedBy() === $this) {
                $patient->setCreatedBy(null);
            }
        }
        return $this;
    }

    public function getRendezVous(): Collection
    {
        return $this->rendezVous;
    }
    public function addRendezVou(RendezVous $rendezVou): self
    {
        if (!$this->rendezVous->contains($rendezVou)) {
            $this->rendezVous[] = $rendezVou;
            $rendezVou->setCreatedBy($this);
        }
        return $this;
    }
    public function removeRendezVou(RendezVous $rendezVou): self
    {
        if ($this->rendezVous->removeElement($rendezVou)) {
            if ($rendezVou->getCreatedBy() === $this) {
                $rendezVou->setCreatedBy(null);
            }
        }
        return $this;
    }

    public function getDocuments(): Collection
    {
        return $this->documents;
    }
    public function addDocument(Document $document): self
    {
        if (!$this->documents->contains($document)) {
            $this->documents[] = $document;
            $document->setUploadedBy($this);
        }
        return $this;
    }
    public function removeDocument(Document $document): self
    {
        if ($this->documents->removeElement($document)) {
            if ($document->getUploadedBy() === $this) {
                $document->setUploadedBy(null);
            }
        }
        return $this;
    }

    public function getCommunications(): Collection
    {
        return $this->communications;
    }
    public function addCommunication(Communication $communication): self
    {
        if (!$this->communications->contains($communication)) {
            $this->communications[] = $communication;
            $communication->setCreatedBy($this);
        }
        return $this;
    }
    public function removeCommunication(Communication $communication): self
    {
        if ($this->communications->removeElement($communication)) {
            if ($communication->getCreatedBy() === $this) {
                $communication->setCreatedBy(null);
            }
        }
        return $this;
    }

    public function getMedecins(): Collection
    {
        return $this->medecins;
    }
    public function addMedecin(Medecin $medecin): self
    {
        if (!$this->medecins->contains($medecin)) {
            $this->medecins[] = $medecin;
            $medecin->setCreatedBy($this);
        }
        return $this;
    }
    public function removeMedecin(Medecin $medecin): self
    {
        if ($this->medecins->removeElement($medecin)) {
            if ($medecin->getCreatedBy() === $this) {
                $medecin->setCreatedBy(null);
            }
        }
        return $this;
    }

    public function getNotesRecues(): Collection
    {
        return $this->notesRecues;
    }
    public function addNoteRecue(StagiaireNote $note): self
    {
        if (!$this->notesRecues->contains($note)) {
            $this->notesRecues->add($note);
            $note->setStagiaire($this);
        }
        return $this;
    }
    public function removeNoteRecue(StagiaireNote $note): self
    {
        if ($this->notesRecues->removeElement($note)) {
            // La relation sera gérée par Doctrine
        }
        return $this;
    }

    public function getNotesCrees(): Collection
    {
        return $this->notesCrees;
    }
    public function addNoteCree(StagiaireNote $note): self
    {
        if (!$this->notesCrees->contains($note)) {
            $this->notesCrees->add($note);
            $note->setFormateur($this);
        }
        return $this;
    }
    public function removeNoteCree(StagiaireNote $note): self
    {
        if ($this->notesCrees->removeElement($note)) {
            // La relation sera gérée par Doctrine
        }
        return $this;
    }

    public function eraseCredentials(): void
    {
        // Si tu stockes un plainPassword temporaire, nettoie-le ici.
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }
    public function setCreatedAt(\DateTimeImmutable $dt): self
    {
        $this->createdAt = $dt;
        return $this;
    }

    public function getTypeStagiaire(): ?TypeStagiaire
    {
        return $this->typeStagiaire;
    }
    public function setTypeStagiaire(?TypeStagiaire $typeStagiaire): self
    {
        $this->typeStagiaire = $typeStagiaire;
        return $this;
    }

    public function getSection(): ?string
    {
        return $this->section;
    }
    public function setSection(?string $section): self
    {
        $this->section = $section;
        return $this;
    }

    public function getPrimaryRole(): ?string
    {
        // Si primaryRole est défini, l'utiliser
        if ($this->primaryRole !== null) {
            return $this->primaryRole;
        }

        // Sinon, calculer à partir des rôles (ordre de priorité: ADMIN > FORMATEUR > STAGIAIRE > USER)
        $roles = $this->getRoles();
        if (in_array('ROLE_ADMIN', $roles, true)) {
            return 'ROLE_ADMIN';
        }
        if (in_array('ROLE_FORMATEUR', $roles, true)) {
            return 'ROLE_FORMATEUR';
        }
        if (in_array('ROLE_STAGIAIRE', $roles, true)) {
            return 'ROLE_STAGIAIRE';
        }
        return 'ROLE_USER';
    }
    public function setPrimaryRole(?string $primaryRole): self
    {
        $this->primaryRole = $primaryRole;
        return $this;
    }

    /**
     * Vérifie si l'utilisateur est un stagiaire
     * (retourne false si l'utilisateur est formateur ou admin)
     *
     * @return bool True si l'utilisateur a le rôle STAGIAIRE et n'est pas formateur/admin
     */
    public function isStagiaire(): bool
    {
        // Si l'utilisateur est admin ou formateur, il n'est pas considéré comme stagiaire
        if ($this->isAdmin() || $this->isFormateur()) {
            return false;
        }
        return in_array('ROLE_STAGIAIRE', $this->getRoles(), true);
    }

    /**
     * Vérifie si l'utilisateur est un formateur
     *
     * @return bool True si l'utilisateur a le rôle FORMATEUR
     */
    public function isFormateur(): bool
    {
        return in_array('ROLE_FORMATEUR', $this->getRoles(), true);
    }

    /**
     * Vérifie si l'utilisateur est un administrateur
     *
     * @return bool True si l'utilisateur a le rôle ADMIN
     */
    public function isAdmin(): bool
    {
        return in_array('ROLE_ADMIN', $this->getRoles(), true);
    }
}
