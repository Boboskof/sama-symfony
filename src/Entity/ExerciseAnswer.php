<?php

namespace App\Entity;

use App\Repository\ExerciseAnswerRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity(repositoryClass: ExerciseAnswerRepository::class)]
#[ORM\Table(name: 'exercise_answers')]
class ExerciseAnswer
{
    #[ORM\Id]
    #[ORM\Column(type: 'uuid', unique: true)]
    #[ORM\GeneratedValue(strategy: 'CUSTOM')]
    #[ORM\CustomIdGenerator(class: 'doctrine.uuid_generator')]
    private ?Uuid $id = null;

    #[ORM\ManyToOne(targetEntity: ExerciseSubmission::class, inversedBy: 'answers')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ?ExerciseSubmission $submission = null;

    #[ORM\ManyToOne(targetEntity: ExerciseQuestion::class)]
    #[ORM\JoinColumn(nullable: false)]
    private ?ExerciseQuestion $question = null;

    #[ORM\Column(type: 'json', nullable: true)]
    private ?array $answer = null;

    #[ORM\Column(type: 'decimal', precision: 5, scale: 2, options: ['default' => 0])]
    private string $autoScore = '0.00';

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $trainerComment = null;

    public function getId(): ?Uuid
    {
        return $this->id;
    }

    public function getSubmission(): ?ExerciseSubmission
    {
        return $this->submission;
    }

    public function setSubmission(?ExerciseSubmission $submission): self
    {
        $this->submission = $submission;
        return $this;
    }

    public function getQuestion(): ?ExerciseQuestion
    {
        return $this->question;
    }

    public function setQuestion(ExerciseQuestion $question): self
    {
        $this->question = $question;
        return $this;
    }

    public function getAnswer(): ?array
    {
        return $this->answer;
    }

    public function setAnswer(?array $answer): self
    {
        $this->answer = $answer;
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

    public function getTrainerComment(): ?string
    {
        return $this->trainerComment;
    }

    public function setTrainerComment(?string $trainerComment): self
    {
        $this->trainerComment = $trainerComment;
        return $this;
    }
}




