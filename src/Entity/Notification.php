<?php

namespace App\Entity;

use ApiPlatform\Metadata\ApiResource;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

/**
 * Entité Notification (Template) - Gabarits de messages réutilisables
 *
 * Rôle:
 * - Centralise des modèles de messages identifiés par un `code` unique.
 * - Fournit un `canalParDefaut`, un `sujet` et un `corps` pour pré-remplir
 *   les communications.
 * - Peut être référencée par plusieurs `Communication`.
 */
#[ORM\Entity]
#[ORM\Table(name:'notification_templates')]
#[ApiResource()]
class Notification
{
    #[ORM\Id]
    #[ORM\Column(type:'uuid', unique:true)]
    #[ORM\GeneratedValue(strategy: 'CUSTOM')]
    #[ORM\CustomIdGenerator(class: 'doctrine.uuid_generator')]
    private ?Uuid $id = null;

    #[ORM\Column(length:64, unique:true)]
    private string $code;

    #[ORM\Column(length:120)]
    private string $libelle;

    #[ORM\Column(length:16)]
    private string $canalParDefaut = 'EMAIL';

    #[ORM\Column(length:180)]
    private string $sujet;

    #[ORM\Column(type:'text')]
    private string $corps;

    // Relations inverses
    #[ORM\OneToMany(mappedBy: 'template', targetEntity: Communication::class, cascade: ['remove'])]
    private Collection $communications;

    public function __construct()
    {
        $this->communications = new ArrayCollection();
    }

    // Getters/setters
    public function getId(): ?Uuid
    {
        return $this->id;
    }

    public function getCode(): string
    {
        return $this->code;
    }
    public function setCode(string $code): self
    {
        $this->code = $code;
        return $this;
    }

    public function getLibelle(): string
    {
        return $this->libelle;
    }
    public function setLibelle(string $libelle): self
    {
        $this->libelle = $libelle;
        return $this;
    }

    public function getCanalParDefaut(): string
    {
        return $this->canalParDefaut;
    }
    public function setCanalParDefaut(string $canalParDefaut): self
    {
        $this->canalParDefaut = $canalParDefaut;
        return $this;
    }

    public function getSujet(): string
    {
        return $this->sujet;
    }
    public function setSujet(string $sujet): self
    {
        $this->sujet = $sujet;
        return $this;
    }

    public function getCorps(): string
    {
        return $this->corps;
    }
    public function setCorps(string $corps): self
    {
        $this->corps = $corps;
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
            $communication->setTemplate($this);
        }
        return $this;
    }
    public function removeCommunication(Communication $communication): self
    {
        if ($this->communications->removeElement($communication)) {
            if ($communication->getTemplate() === $this) {
                $communication->setTemplate(null);
            }
        }
        return $this;
    }
}
