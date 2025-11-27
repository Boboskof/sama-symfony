<?php

namespace App\Entity;

use ApiPlatform\Doctrine\Orm\Filter\DateFilter;
use ApiPlatform\Doctrine\Orm\Filter\ExistsFilter;
use ApiPlatform\Doctrine\Orm\Filter\SearchFilter;
use ApiPlatform\Metadata\ApiFilter;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Annotation\Groups;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity]
#[ORM\Table(name:'audit_logs')]
#[ORM\Index(name:'idx_audit_when', columns:['created_at'])]
#[ORM\Index(name:'idx_audit_entity', columns:['entity_type','entity_id'])]
#[ApiResource(
    operations: [
        new Get(normalizationContext: ['groups' => ['audit_log:read']]),
        // GetCollection désactivé : utiliser /api/audit/logs à la place
        // new GetCollection(normalizationContext: ['groups' => ['audit_log:list']])
    ],
    order: ['createdAt' => 'DESC']
)]
#[ApiFilter(SearchFilter::class, properties: [
    'user.id' => 'exact',
    'user.primaryRole' => 'exact',
    'action' => 'exact',
    'entityType' => 'partial'
])]
#[ApiFilter(DateFilter::class, properties: [
    'createdAt'
])]
#[ApiFilter(ExistsFilter::class, properties: [
    'user'
])]
class AuditLog
{
    #[ORM\Id]
    #[ORM\Column(type:'uuid', unique:true)]
    #[ORM\GeneratedValue(strategy: 'CUSTOM')]
    #[ORM\CustomIdGenerator(class: 'doctrine.uuid_generator')]
    #[Groups(['audit_log:read', 'audit_log:list'])]
    private ?Uuid $id = null;

    #[ORM\ManyToOne(targetEntity: User::class, inversedBy: 'auditLogs')]
    #[Groups(['audit_log:read', 'audit_log:list', 'user:read'])]
    private ?User $user = null;

    #[ORM\Column(length:32)]
    #[Groups(['audit_log:read', 'audit_log:list'])]
    private string $action; // CREATE, UPDATE, DELETE, SEND...

    #[ORM\Column(length:64)]
    #[Groups(['audit_log:read', 'audit_log:list'])]
    private string $entityType;

    #[ORM\Column(length:36)]
    #[Groups(['audit_log:read', 'audit_log:list'])]
    private string $entityId; // stocker l'UUID ciblé en string

    #[ORM\Column(type:'json', nullable:true)]
    #[Groups(['audit_log:read'])]
    private ?array $payload = null;

    #[ORM\Column(length:64, nullable:true)]
    #[Groups(['audit_log:read', 'audit_log:list'])]
    private ?string $ip = null;

    #[ORM\Column(name:'created_at', type:'datetime_immutable')]
    #[Groups(['audit_log:read', 'audit_log:list'])]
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

    #[ORM\Column(type:'text', nullable: true)]
    #[Groups(['audit_log:read', 'audit_log:list'])]
    private ?string $message = null;

    public function getMessage(): ?string
    {
        return $this->message;
    }
    public function setMessage(?string $m): self
    {
        $this->message = $m;
        return $this;
    }

    public function getUser(): ?User
    {
        return $this->user;
    }
    public function setUser(?User $user): self
    {
        $this->user = $user;
        return $this;
    }

    public function getAction(): string
    {
        return $this->action;
    }
    public function setAction(string $action): self
    {
        $this->action = $action;
        return $this;
    }

    public function getEntityType(): string
    {
        return $this->entityType;
    }
    public function setEntityType(string $entityType): self
    {
        $this->entityType = $entityType;
        return $this;
    }

    public function getEntityId(): string
    {
        return $this->entityId;
    }
    public function setEntityId(string $entityId): self
    {
        $this->entityId = $entityId;
        return $this;
    }

    public function getPayload(): ?array
    {
        return $this->payload;
    }
    public function setPayload(?array $payload): self
    {
        $this->payload = $payload;
        return $this;
    }

    public function getIp(): ?string
    {
        return $this->ip;
    }
    public function setIp(?string $ip): self
    {
        $this->ip = $ip;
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
