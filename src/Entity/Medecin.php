<?php

namespace App\Entity;

use ApiPlatform\Metadata\ApiResource;
use App\Repository\MedecinRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Annotation\Groups;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity(repositoryClass: MedecinRepository::class)]
#[ORM\Table(name: 'medecins')]
#[ApiResource(
    normalizationContext: ['groups' => ['medecin:read']],
    denormalizationContext: ['groups' => ['medecin:write']]
)]
class Medecin
{
    #[ORM\Id]
    #[ORM\Column(type: 'uuid', unique: true)]
    #[ORM\GeneratedValue(strategy: 'CUSTOM')]
    #[ORM\CustomIdGenerator(class: 'doctrine.uuid_generator')]
    #[Groups(['medecin:read'])]
    private ?Uuid $id = null;

    #[ORM\Column(length: 100)]
    #[Groups(['medecin:read', 'medecin:write'])]
    private string $nom;

    #[ORM\Column(length: 100)]
    #[Groups(['medecin:read', 'medecin:write'])]
    private string $prenom;

    #[ORM\Column(length: 120, nullable: true)]
    #[Groups(['medecin:read', 'medecin:write'])]
    private ?string $specialite = null;

    #[ORM\Column(length: 180, nullable: true)]
    #[Groups(['medecin:read', 'medecin:write'])]
    private ?string $emailPro = null;

    #[ORM\Column(length: 30, nullable: true)]
    #[Groups(['medecin:read', 'medecin:write'])]
    private ?string $phonePro = null;

    #[ORM\Column(type: 'boolean', options: ['default' => true])]
    #[Groups(['medecin:read', 'medecin:write'])]
    private bool $disponible = true;

    #[ORM\ManyToOne(targetEntity: User::class, inversedBy: 'medecins')]
    #[ORM\JoinColumn(nullable: true)]
    private ?User $createdBy = null;

    // --- Getters / Setters ---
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

    public function getPrenom(): string
    {
        return $this->prenom;
    }
    public function setPrenom(string $prenom): self
    {
        $this->prenom = $prenom;
        return $this;
    }

    public function getSpecialite(): ?string
    {
        return $this->specialite;
    }
    public function setSpecialite(?string $specialite): self
    {
        $this->specialite = $specialite;
        return $this;
    }

    public function getEmailPro(): ?string
    {
        return $this->emailPro;
    }
    public function setEmailPro(?string $emailPro): self
    {
        $this->emailPro = $emailPro ? strtolower($emailPro) : null;
        return $this;
    }

    public function getPhonePro(): ?string
    {
        return $this->phonePro;
    }
    public function setPhonePro(?string $phonePro): self
    {
        $this->phonePro = $phonePro;
        return $this;
    }

    public function isDisponible(): bool
    {
        return $this->disponible;
    }
    public function setDisponible(bool $disponible): self
    {
        $this->disponible = $disponible;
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
}
