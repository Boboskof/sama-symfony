<?php

namespace App\Entity;

use ApiPlatform\Doctrine\Orm\Filter\BooleanFilter;
use ApiPlatform\Doctrine\Orm\Filter\OrderFilter;
use ApiPlatform\Doctrine\Orm\Filter\SearchFilter;
use ApiPlatform\Metadata\ApiFilter;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Patch;
use ApiPlatform\Metadata\Post;
use App\Repository\MutuelleRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Annotation\Groups;
use Symfony\Component\Uid\Uuid;

/**
 * Entité Mutuelle - Gestion des organismes de couverture sociale
 *
 * Cette entité représente les mutuelles et organismes de couverture sociale
 * français (AMO, AMC, CSS, AUTRE). Elle permet la sélection contrôlée des
 * organismes lors de la création des couvertures patients, évitant les erreurs
 * de saisie et standardisant les données.
 *
 * Types disponibles :
 * - AMO : Assurance Maladie Obligatoire (CPAM, MSA, etc.)
 * - AMC : Assurance Maladie Complémentaire (MGEN, Harmonie, etc.)
 * - CSS : Couverture Sociale Spécifique (AAH, RSA, etc.)
 * - AUTRE : Autres cas particuliers (CMU-C, AME, etc.)
 *
 * @author Borys web5
 * @version 1.0
 */
#[ORM\Entity(repositoryClass: MutuelleRepository::class)]
#[ORM\Table(name: 'mutuelles')]
#[ApiResource(
    normalizationContext: ['groups' => ['mutuelle:read']],
    denormalizationContext: ['groups' => ['mutuelle:write']],
    operations: [
        new GetCollection(),
        new Get(),
        new Post(),
        new Patch(),
        new Delete()
    ]
)]
#[ApiFilter(SearchFilter::class, properties: [
    'nom' => 'partial'
])]
#[ApiFilter(OrderFilter::class, properties: ['nom'], arguments: ['orderParameterName' => 'order'])]
#[ApiFilter(BooleanFilter::class, properties: ['active'])]
class Mutuelle
{
    /** @var Uuid|null Identifiant unique de la mutuelle (UUID v4) */
    #[ORM\Id]
    #[ORM\Column(type: 'uuid', unique: true)]
    #[ORM\GeneratedValue(strategy: 'CUSTOM')]
    #[ORM\CustomIdGenerator(class: 'doctrine.uuid_generator')]
    #[Groups(['mutuelle:read', 'couverture:read', 'patient:read'])]
    private ?Uuid $id = null;

    /** @var string Nom complet de la mutuelle/organisme */
    #[ORM\Column(length: 120)]
    #[Groups(['mutuelle:read', 'mutuelle:write', 'couverture:read', 'patient:read'])]
    private string $nom;




    /** @var bool Statut actif/inactif de la mutuelle (désactivation douce) */
    #[ORM\Column(type: 'boolean', options: ['default' => true])]
    #[Groups(['mutuelle:read', 'mutuelle:write'])]
    private bool $active = true;

    /** @var bool Indique si la mutuelle a été créée par un utilisateur (option "Autre") */
    #[ORM\Column(type: 'boolean', options: ['default' => false])]
    #[Groups(['mutuelle:read', 'mutuelle:write'])]
    private bool $userCreated = false;

    /** @var User|null Utilisateur qui a créé cette mutuelle (si userCreated = true) */
    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(nullable: true)]
    #[Groups(['mutuelle:read'])]
    private ?User $createdBy = null;

    // Relations inverses
    #[ORM\OneToMany(mappedBy: 'mutuelle', targetEntity: Couverture::class, cascade: ['remove'])]
    private Collection $couvertures;

    public function __construct()
    {
        $this->couvertures = new ArrayCollection();
    }

    // Getters/setters
    public function getId(): ?Uuid
    {
        return $this->id;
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




    public function isActive(): bool
    {
        return $this->active;
    }
    public function setActive(bool $active): self
    {
        $this->active = $active;
        return $this;
    }

    public function isUserCreated(): bool
    {
        return $this->userCreated;
    }
    public function setUserCreated(bool $userCreated): self
    {
        $this->userCreated = $userCreated;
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

    // Relations inverses
    public function getCouvertures(): Collection
    {
        return $this->couvertures;
    }

    public function addCouverture(Couverture $couverture): self
    {
        if (!$this->couvertures->contains($couverture)) {
            $this->couvertures[] = $couverture;
            $couverture->setMutuelle($this);
        }
        return $this;
    }

    public function removeCouverture(Couverture $couverture): self
    {
        // Retire simplement la couverture de la collection locale.
        // Ne pas appeler setMutuelle(null) pour éviter un type null non autorisé.
        $this->couvertures->removeElement($couverture);
        return $this;
    }

    public function __toString(): string
    {
        return $this->nom;
    }
}
