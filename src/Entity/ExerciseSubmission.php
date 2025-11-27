<?php

namespace App\Entity;

use App\Repository\ExerciseSubmissionRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity(repositoryClass: ExerciseSubmissionRepository::class)]
#[ORM\Table(name: 'exercise_submissions')]
class ExerciseSubmission
{
    #[ORM\Id]
    #[ORM\Column(type: 'uuid', unique: true)]
    #[ORM\GeneratedValue(strategy: 'CUSTOM')]
    #[ORM\CustomIdGenerator(class: 'doctrine.uuid_generator')]
    private ?Uuid $id = null;

    #[ORM\ManyToOne(targetEntity: ExerciseAssignment::class)]
    #[ORM\JoinColumn(nullable: false)]
    private ?ExerciseAssignment $assignment = null;

    #[ORM\Column(type: 'datetime_immutable')]
    private \DateTimeImmutable $submittedAt;

    #[ORM\Column(type: 'decimal', precision: 5, scale: 2, options: ['default' => 0])]
    private string $autoScore = '0.00';

    #[ORM\Column(type: 'decimal', precision: 5, scale: 2, options: ['default' => 0])]
    private string $maxScore = '0.00';

    #[ORM\Column(type: 'decimal', precision: 5, scale: 2, nullable: true)]
    private ?string $finalScore = null;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $trainerFeedback = null;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(nullable: true)]
    private ?User $validatedBy = null;

    #[ORM\OneToMany(mappedBy: 'submission', targetEntity: ExerciseAnswer::class, cascade: ['persist', 'remove'], orphanRemoval: true)]
    private Collection $answers;

    public function __construct()
    {
        $this->submittedAt = new \DateTimeImmutable();
        $this->answers = new ArrayCollection();
    }

    public function getId(): ?Uuid
    {
        return $this->id;
    }

    public function getAssignment(): ?ExerciseAssignment
    {
        return $this->assignment;
    }

    public function setAssignment(ExerciseAssignment $assignment): self
    {
        $this->assignment = $assignment;
        return $this;
    }

    public function getSubmittedAt(): \DateTimeImmutable
    {
        return $this->submittedAt;
    }

    public function setSubmittedAt(\DateTimeImmutable $submittedAt): self
    {
        $this->submittedAt = $submittedAt;
        return $this;
    }

    public function getAutoScore(): float
    {
        return (float) $this->autoScore;
    }

    public function setAutoScore(float $autoScore): self
    {
        $this->autoScore = number_format($autoScore, 2, '.', '');
        return $this;
    }

    public function getMaxScore(): float
    {
        return (float) $this->maxScore;
    }

    public function setMaxScore(float $maxScore): self
    {
        $this->maxScore = number_format($maxScore, 2, '.', '');
        return $this;
    }

    public function getFinalScore(): ?float
    {
        return $this->finalScore !== null ? (float) $this->finalScore : null;
    }

    public function setFinalScore(?float $finalScore): self
    {
        $this->finalScore = $finalScore !== null ? number_format($finalScore, 2, '.', '') : null;
        return $this;
    }

    public function getTrainerFeedback(): ?string
    {
        return $this->trainerFeedback;
    }

    public function setTrainerFeedback(?string $trainerFeedback): self
    {
        $this->trainerFeedback = $trainerFeedback;
        return $this;
    }

    public function getValidatedBy(): ?User
    {
        return $this->validatedBy;
    }

    public function setValidatedBy(?User $validatedBy): self
    {
        $this->validatedBy = $validatedBy;
        return $this;
    }

    /**
     * @return Collection<int, ExerciseAnswer>
     */
    public function getAnswers(): Collection
    {
        return $this->answers;
    }

    public function addAnswer(ExerciseAnswer $answer): self
    {
        if (!$this->answers->contains($answer)) {
            $this->answers->add($answer);
            $answer->setSubmission($this);
        }
        return $this;
    }

    public function removeAnswer(ExerciseAnswer $answer): self
    {
        if ($this->answers->removeElement($answer)) {
            if ($answer->getSubmission() === $this) {
                $answer->setSubmission(null);
            }
        }
        return $this;
    }
}




