<?php

namespace App\Entity;

use App\Enum\ExerciseAssignmentStatus;
use App\Repository\ExerciseAssignmentRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity(repositoryClass: ExerciseAssignmentRepository::class)]
#[ORM\Table(name: 'exercise_assignments')]
class ExerciseAssignment
{
    #[ORM\Id]
    #[ORM\Column(type: 'uuid', unique: true)]
    #[ORM\GeneratedValue(strategy: 'CUSTOM')]
    #[ORM\CustomIdGenerator(class: 'doctrine.uuid_generator')]
    private ?Uuid $id = null;

    #[ORM\ManyToOne(targetEntity: ExerciseTemplate::class)]
    #[ORM\JoinColumn(nullable: false)]
    private ?ExerciseTemplate $exercise = null;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(nullable: true)]
    private ?User $stagiaire = null;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(nullable: false)]
    private ?User $assignedBy = null;

    #[ORM\Column(type: 'string', length: 50, enumType: ExerciseAssignmentStatus::class)]
    private ExerciseAssignmentStatus $status = ExerciseAssignmentStatus::ASSIGNED;

    #[ORM\Column(type: 'datetime', nullable: true)]
    private ?\DateTimeInterface $dueAt = null;

    #[ORM\Column(type: 'datetime_immutable')]
    private \DateTimeImmutable $createdAt;

    public function __construct()
    {
        $this->createdAt = new \DateTimeImmutable();
        $this->status = ExerciseAssignmentStatus::ASSIGNED;
    }

    public function getId(): ?Uuid
    {
        return $this->id;
    }

    public function getExercise(): ?ExerciseTemplate
    {
        return $this->exercise;
    }

    public function setExercise(ExerciseTemplate $exercise): self
    {
        $this->exercise = $exercise;
        return $this;
    }

    public function getStagiaire(): ?User
    {
        return $this->stagiaire;
    }

    public function setStagiaire(?User $stagiaire): self
    {
        $this->stagiaire = $stagiaire;
        return $this;
    }

    public function getAssignedBy(): ?User
    {
        return $this->assignedBy;
    }

    public function setAssignedBy(User $assignedBy): self
    {
        $this->assignedBy = $assignedBy;
        return $this;
    }

    public function getStatus(): ExerciseAssignmentStatus
    {
        return $this->status;
    }

    public function setStatus(ExerciseAssignmentStatus $status): self
    {
        $this->status = $status;
        return $this;
    }

    public function getDueAt(): ?\DateTimeInterface
    {
        return $this->dueAt;
    }

    public function setDueAt(?\DateTimeInterface $dueAt): self
    {
        $this->dueAt = $dueAt;
        return $this;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }
}




