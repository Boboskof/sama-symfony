<?php

namespace App\Controller;

use App\Entity\ExerciseAnswer;
use App\Entity\ExerciseSubmission;
use App\Entity\User;
use App\Repository\ExerciseSubmissionRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/api/formateurs/submissions')]
#[IsGranted('ROLE_FORMATEUR')]
class FormateurSubmissionController extends AbstractController
{
    public function __construct(
        private ExerciseSubmissionRepository $submissionRepository,
        private EntityManagerInterface $em
    ) {
    }

    /**
     * Détail d'une copie (submission) avec réponses.
     */
    #[Route('/{id}', name: 'formateur_submissions_show', methods: ['GET'])]
    public function show(string $id): JsonResponse
    {
        $submission = $this->submissionRepository->find($id);
        if (!$submission instanceof ExerciseSubmission) {
            return $this->json(['error' => 'Submission non trouvée'], 404);
        }

        $assignment = $submission->getAssignment();
        $exercise = $assignment->getExercise();
        $stagiaire = $assignment->getStagiaire();

        $answers = [];
        foreach ($submission->getAnswers() as $answer) {
            /** @var ExerciseAnswer $answer */
            $question = $answer->getQuestion();
            $answers[] = [
                'answerId' => (string) $answer->getId(),
                'question' => [
                    'id' => (string) $question->getId(),
                    'position' => $question->getPosition(),
                    'type' => $question->getType()->value,
                    'prompt' => $question->getPrompt(),
                    'maxScore' => $question->getMaxScore(),
                ],
                'answer' => $answer->getAnswer(),
                'autoScore' => $answer->getAutoScore(),
                'trainerComment' => $answer->getTrainerComment(),
            ];
        }

        return $this->json([
            'id' => (string) $submission->getId(),
            'submittedAt' => $submission->getSubmittedAt()->format('Y-m-d H:i:s'),
            'autoScore' => $submission->getAutoScore(),
            'maxScore' => $submission->getMaxScore(),
            'finalScore' => $submission->getFinalScore(),
            'trainerFeedback' => $submission->getTrainerFeedback(),
            'validatedBy' => $submission->getValidatedBy() ? [
                'id' => (string) $submission->getValidatedBy()->getId(),
                'email' => $submission->getValidatedBy()->getEmail(),
                'nom' => $submission->getValidatedBy()->getNom(),
                'prenom' => $submission->getValidatedBy()->getPrenom(),
            ] : null,
            'assignment' => [
                'id' => (string) $assignment->getId(),
                'status' => $assignment->getStatus()->value,
                'dueAt' => $assignment->getDueAt()?->format('Y-m-d H:i:s'),
                'createdAt' => $assignment->getCreatedAt()->format('Y-m-d H:i:s'),
            ],
            'exercise' => [
                'id' => (string) $exercise->getId(),
                'title' => $exercise->getTitle(),
                'type' => $exercise->getType()->value,
                'difficulty' => $exercise->getDifficulty(),
                'estimatedDurationMinutes' => $exercise->getEstimatedDurationMinutes(),
                'ccpCode' => $exercise->getCcpCode(),
            ],
            'stagiaire' => $stagiaire ? [
                'id' => (string) $stagiaire->getId(),
                'email' => $stagiaire->getEmail(),
                'nom' => $stagiaire->getNom(),
                'prenom' => $stagiaire->getPrenom(),
            ] : null,
            'answers' => $answers,
        ]);
    }

    /**
     * Corriger une copie (ajuster les scores et donner un feedback).
     *
     * Payload attendu:
     * {
     *   "finalScore": 15.5,
     *   "trainerFeedback": "Bon travail",
     *   "answers": [
     *     { "answerId": "...", "autoScore": 1, "trainerComment": "..." }
     *   ]
     * }
     */
    #[Route('/{id}/review', name: 'formateur_submissions_review', methods: ['POST'])]
    public function review(string $id, Request $request): JsonResponse
    {
        $user = $this->getUser();
        if (!$user instanceof User) {
            return $this->json(['error' => 'Utilisateur non authentifié'], 401);
        }

        $submission = $this->submissionRepository->find($id);
        if (!$submission instanceof ExerciseSubmission) {
            return $this->json(['error' => 'Submission non trouvée'], 404);
        }

        // Sécurité : vérifier que le formateur est le créateur de l'exercice ou un admin
        $exercise = $submission->getAssignment()?->getExercise();
        if (!$exercise) {
            return $this->json(['error' => 'Exercice non trouvé'], 404);
        }

        if ($exercise->getCreatedBy()?->getId() !== $user->getId() && !$user->isAdmin()) {
            return $this->json(['error' => 'Accès refusé'], 403);
        }

        $data = json_decode($request->getContent(), true);
        if (!is_array($data)) {
            return $this->json(['error' => 'Payload JSON invalide'], 400);
        }

        // Mettre à jour finalScore / trainerFeedback
        if (isset($data['finalScore'])) {
            $submission->setFinalScore((float) $data['finalScore']);
        }
        if (array_key_exists('trainerFeedback', $data)) {
            $submission->setTrainerFeedback($data['trainerFeedback'] ?? null);
        }

        $submission->setValidatedBy($user);

        // Optionnel: ajuster autoScore et commentaires par réponse
        if (isset($data['answers']) && is_array($data['answers'])) {
            $answersById = [];
            foreach ($submission->getAnswers() as $answer) {
                $answersById[(string) $answer->getId()] = $answer;
            }

            $autoScoreTotal = 0.0;
            $maxScoreTotal = $submission->getMaxScore(); // on conserve le max d'origine

            foreach ($data['answers'] as $rawAnswer) {
                if (!isset($rawAnswer['answerId'])) {
                    continue;
                }
                $aid = (string) $rawAnswer['answerId'];
                if (!isset($answersById[$aid])) {
                    continue;
                }

                $answer = $answersById[$aid];

                if (isset($rawAnswer['autoScore'])) {
                    $answer->setAutoScore((float) $rawAnswer['autoScore']);
                }
                if (array_key_exists('trainerComment', $rawAnswer)) {
                    $answer->setTrainerComment($rawAnswer['trainerComment'] ?? null);
                }

                $autoScoreTotal += $answer->getAutoScore();
            }

            // Si le formateur a recalé les autoScore, on peut mettre à jour l'agrégat
            $submission->setAutoScore($autoScoreTotal);
            $submission->setMaxScore($maxScoreTotal);
        }

        $this->em->flush();

        return $this->json([
            'message' => 'Correction enregistrée',
            'finalScore' => $submission->getFinalScore(),
        ]);
    }
}


