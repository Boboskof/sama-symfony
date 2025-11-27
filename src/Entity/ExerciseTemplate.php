<?php

namespace App\Entity;

use App\Enum\ExerciseType;
use App\Repository\ExerciseTemplateRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity(repositoryClass: ExerciseTemplateRepository::class)]
#[ORM\Table(name: 'exercise_templates')]
class ExerciseTemplate
{
    #[ORM\Id]
    #[ORM\Column(type: 'uuid', unique: true)]
    #[ORM\GeneratedValue(strategy: 'CUSTOM')]
    #[ORM\CustomIdGenerator(class: 'doctrine.uuid_generator')]
    private ?Uuid $id = null;

    #[ORM\Column(length: 255)]
    private string $title;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $description = null;

    #[ORM\Column(type: 'string', length: 50, enumType: ExerciseType::class)]
    private ExerciseType $type;

    #[ORM\Column(type: 'smallint', options: ['default' => 1])]
    private int $difficulty = 1;

    #[ORM\Column(type: 'smallint', nullable: true)]
    private ?int $estimatedDurationMinutes = null;

    #[ORM\Column(type: 'string', length: 255, nullable: true)]
    private ?string $ccpCode = null;

    #[ORM\Column(type: 'json', nullable: true)]
    private ?array $competences = null;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(nullable: false)]
    private ?User $createdBy = null;

    #[ORM\Column(type: 'boolean', options: ['default' => false])]
    private bool $isPublished = false;

    #[ORM\Column(type: 'datetime_immutable')]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(type: 'datetime')]
    private \DateTimeInterface $updatedAt;

    #[ORM\OneToMany(mappedBy: 'exercise', targetEntity: ExerciseQuestion::class, cascade: ['persist', 'remove'], orphanRemoval: true)]
    private Collection $questions;

    public function __construct()
    {
        $now = new \DateTimeImmutable();
        $this->createdAt = $now;
        $this->updatedAt = $now;
        $this->questions = new ArrayCollection();
        $this->difficulty = 1;
        $this->isPublished = false;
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

    public function getTitle(): string
    {
        return $this->title;
    }

    public function setTitle(string $title): self
    {
        $this->title = $title;
        return $this;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function setDescription(?string $description): self
    {
        $this->description = $description;
        return $this;
    }

    public function getType(): ExerciseType
    {
        return $this->type;
    }

    public function setType(ExerciseType $type): self
    {
        $this->type = $type;
        return $this;
    }

    public function getDifficulty(): int
    {
        return $this->difficulty;
    }

    public function setDifficulty(int $difficulty): self
    {
        $this->difficulty = max(1, min(5, $difficulty));
        return $this;
    }

    public function getEstimatedDurationMinutes(): ?int
    {
        return $this->estimatedDurationMinutes;
    }

    public function setEstimatedDurationMinutes(?int $minutes): self
    {
        $this->estimatedDurationMinutes = $minutes;
        return $this;
    }

    public function getCcpCode(): ?string
    {
        return $this->ccpCode;
    }

    public function setCcpCode(?string $ccpCode): self
    {
        $this->ccpCode = $ccpCode;
        return $this;
    }

    public function getCompetences(): ?array
    {
        return $this->competences;
    }

    public function setCompetences(?array $competences): self
    {
        $this->competences = $competences;
        return $this;
    }

    public function getCreatedBy(): ?User
    {
        return $this->createdBy;
    }

    public function setCreatedBy(User $createdBy): self
    {
        $this->createdBy = $createdBy;
        return $this;
    }

    public function isPublished(): bool
    {
        return $this->isPublished;
    }

    public function setIsPublished(bool $isPublished): self
    {
        $this->isPublished = $isPublished;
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
     * @return Collection<int, ExerciseQuestion>
     */
    public function getQuestions(): Collection
    {
        return $this->questions;
    }

    public function addQuestion(ExerciseQuestion $question): self
    {
        if (!$this->questions->contains($question)) {
            $this->questions->add($question);
            $question->setExercise($this);
        }
        return $this;
    }

    public function removeQuestion(ExerciseQuestion $question): self
    {
        if ($this->questions->removeElement($question)) {
            if ($question->getExercise() === $this) {
                $question->setExercise(null);
            }
        }
        return $this;
    }
}


