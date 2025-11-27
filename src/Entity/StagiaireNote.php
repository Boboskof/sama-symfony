<?php

namespace App\Entity;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Post;
use ApiPlatform\Doctrine\Orm\Filter\OrderFilter;
use ApiPlatform\Doctrine\Orm\Filter\SearchFilter;
use ApiPlatform\Metadata\ApiFilter;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Annotation\Groups;
use Symfony\Component\Uid\Uuid;

/**
 * Entité StagiaireNote - Notes privées des formateurs pour les stagiaires
 *
 * Permet aux formateurs de laisser des messages privés pour les stagiaires.
 * Chaque note est liée à un formateur (auteur) et un stagiaire (destinataire).
 */
#[ORM\Entity]
#[ORM\Table(name: 'stagiaire_notes', indexes: [
    new ORM\Index(name: 'idx_stagiaire_note_stagiaire', columns: ['stagiaire_id']),
    new ORM\Index(name: 'idx_stagiaire_note_formateur', columns: ['formateur_id']),
    new ORM\Index(name: 'idx_stagiaire_note_created_at', columns: ['created_at'])
])]
#[ORM\HasLifecycleCallbacks]
#[ApiResource(
    operations: [
        new GetCollection(
            security: "is_granted('ROLE_FORMATEUR')",
            normalizationContext: ['groups' => ['stagiaire_note:read']]
        ),
        new Get(
            security: "is_granted('ROLE_FORMATEUR')",
            normalizationContext: ['groups' => ['stagiaire_note:read']]
        ),
        new Post(
            security: "is_granted('ROLE_FORMATEUR')",
            denormalizationContext: ['groups' => ['stagiaire_note:write']]
        ),
        new Delete(
            security: "is_granted('ROLE_FORMATEUR')",
            normalizationContext: ['groups' => ['stagiaire_note:read']]
        ),
    ],
    normalizationContext: ['groups' => ['stagiaire_note:read']],
    denormalizationContext: ['groups' => ['stagiaire_note:write']]
)]
#[ApiFilter(OrderFilter::class, properties: ['createdAt'], arguments: ['orderParameterName' => 'order'])]
#[ApiFilter(SearchFilter::class, properties: ['categorie' => 'exact', 'importance' => 'exact'])]
class StagiaireNote
{
    #[ORM\Id]
    #[ORM\Column(type: 'uuid', unique: true)]
    #[ORM\GeneratedValue(strategy: 'CUSTOM')]
    #[ORM\CustomIdGenerator(class: 'doctrine.uuid_generator')]
    #[Groups(['stagiaire_note:read'])]
    private ?Uuid $id = null;

    /** @var User Stagiaire destinataire de la note */
    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(nullable: false, name: 'stagiaire_id')]
    #[Groups(['stagiaire_note:read', 'stagiaire_note:write'])]
    private User $stagiaire;

    /** @var User Formateur auteur de la note */
    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(nullable: false, name: 'formateur_id')]
    #[Groups(['stagiaire_note:read'])]
    private User $formateur;

    /** @var string Contenu de la note */
    #[ORM\Column(type: 'text')]
    #[Groups(['stagiaire_note:read', 'stagiaire_note:write'])]
    private string $contenu;

    /** @var \DateTimeImmutable Date de création de la note */
    #[ORM\Column(type: 'datetime_immutable')]
    #[Groups(['stagiaire_note:read'])]
    private \DateTimeImmutable $createdAt;

    /** @var string Catégorie de la note (ex: FEEDBACK, ALERTE, INFORMATION) */
    #[ORM\Column(length: 50)]
    #[Groups(['stagiaire_note:read', 'stagiaire_note:write'])]
    private string $categorie = 'GENERAL';

    /** @var string Importance de la note (INFO, WARNING, URGENT) */
    #[ORM\Column(length: 20)]
    #[Groups(['stagiaire_note:read', 'stagiaire_note:write'])]
    private string $importance = 'INFO';

    public function __construct()
    {
        $this->createdAt = new \DateTimeImmutable();
    }

    #[ORM\PrePersist]
    public function onPrePersist(): void
    {
        if ($this->createdAt === null) {
            $this->createdAt = new \DateTimeImmutable();
        }
    }

    public function getId(): ?Uuid
    {
        return $this->id;
    }

    public function getStagiaire(): User
    {
        return $this->stagiaire;
    }

    public function setStagiaire(User $stagiaire): self
    {
        $this->stagiaire = $stagiaire;
        return $this;
    }

    public function getFormateur(): User
    {
        return $this->formateur;
    }

    public function setFormateur(User $formateur): self
    {
        $this->formateur = $formateur;
        return $this;
    }

    public function getContenu(): string
    {
        return $this->contenu;
    }

    public function setContenu(string $contenu): self
    {
        $this->contenu = $contenu;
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

    public function getCategorie(): string
    {
        return $this->categorie;
    }

    public function setCategorie(string $categorie): self
    {
        $this->categorie = $categorie;
        return $this;
    }

    public function getImportance(): string
    {
        return $this->importance;
    }

    public function setImportance(string $importance): self
    {
        $this->importance = $importance;
        return $this;
    }
}

