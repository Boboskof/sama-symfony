<?php

namespace App\Entity;

use App\Enum\ExerciseQuestionType;
use App\Repository\ExerciseQuestionRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity(repositoryClass: ExerciseQuestionRepository::class)]
#[ORM\Table(name: 'exercise_questions')]
class ExerciseQuestion
{
    #[ORM\Id]
    #[ORM\Column(type: 'uuid', unique: true)]
    #[ORM\GeneratedValue(strategy: 'CUSTOM')]
    #[ORM\CustomIdGenerator(class: 'doctrine.uuid_generator')]
    private ?Uuid $id = null;

    #[ORM\ManyToOne(targetEntity: ExerciseTemplate::class, inversedBy: 'questions')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ?ExerciseTemplate $exercise = null;

    #[ORM\Column(type: 'integer')]
    private int $position = 0;

    #[ORM\Column(type: 'string', length: 50, enumType: ExerciseQuestionType::class)]
    private ExerciseQuestionType $type;

    #[ORM\Column(type: 'text')]
    private string $prompt;

    #[ORM\Column(type: 'json', nullable: true)]
    private ?array $config = null;

    #[ORM\Column(type: 'decimal', precision: 5, scale: 2, options: ['default' => 1])]
    private string $maxScore = '1.00';

    public function getId(): ?Uuid
    {
        return $this->id;
    }

    public function getExercise(): ?ExerciseTemplate
    {
        return $this->exercise;
    }

    public function setExercise(?ExerciseTemplate $exercise): self
    {
        $this->exercise = $exercise;
        return $this;
    }

    public function getPosition(): int
    {
        return $this->position;
    }

    public function setPosition(int $position): self
    {
        $this->position = $position;
        return $this;
    }

    public function getType(): ExerciseQuestionType
    {
        return $this->type;
    }

    public function setType(ExerciseQuestionType $type): self
    {
        $this->type = $type;
        return $this;
    }

    public function getPrompt(): string
    {
        return $this->prompt;
    }

    public function setPrompt(string $prompt): self
    {
        $this->prompt = $prompt;
        return $this;
    }

    public function getConfig(): ?array
    {
        return $this->config;
    }

    public function setConfig(?array $config): self
    {
        $this->config = $config;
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
}




