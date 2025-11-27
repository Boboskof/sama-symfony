<?php

namespace App\Controller;

use App\Entity\ExerciseAnswer;
use App\Entity\ExerciseAssignment;
use App\Entity\ExerciseSubmission;
use App\Entity\User;
use App\Enum\ExerciseAssignmentStatus;
use App\Repository\ExerciseAssignmentRepository;
use App\Repository\ExerciseSubmissionRepository;
use App\Repository\ExerciseTemplateRepository;
use App\Service\ExerciseScoringService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/api/stagiaires/exercises')]
#[IsGranted('ROLE_STAGIAIRE')]
class StagiaireExerciseController extends AbstractController
{
    public function __construct(
        private ExerciseTemplateRepository $templateRepository,
        private ExerciseAssignmentRepository $assignmentRepository,
        private ExerciseSubmissionRepository $submissionRepository,
        private ExerciseScoringService $scoringService,
        private EntityManagerInterface $em
    ) {
    }

    /**
     * Liste les exercices disponibles pour le stagiaire (assignés).
     */
    #[Route('', name: 'stagiaire_exercises_list', methods: ['GET'])]
    public function list(): JsonResponse
    {
        $user = $this->getUser();
        if (!$user instanceof User) {
            return $this->json(['error' => 'Utilisateur non authentifié'], 401);
        }

        $assignments = $this->assignmentRepository->createQueryBuilder('a')
            ->leftJoin('a.exercise', 'e')->addSelect('e')
            ->andWhere('a.stagiaire = :stagiaire')
            ->setParameter('stagiaire', $user)
            ->orderBy('a.createdAt', 'DESC')
            ->getQuery()
            ->getResult();

        $data = array_map(function (ExerciseAssignment $a) {
            $exercise = $a->getExercise();
            return [
                'assignmentId' => (string) $a->getId(),
                'status' => $a->getStatus()->value,
                'dueAt' => $a->getDueAt()?->format('Y-m-d H:i:s'),
                'createdAt' => $a->getCreatedAt()->format('Y-m-d H:i:s'),
                'exercise' => [
                    'id' => (string) $exercise->getId(),
                    'title' => $exercise->getTitle(),
                    'type' => $exercise->getType()->value,
                    'difficulty' => $exercise->getDifficulty(),
                    'estimatedDurationMinutes' => $exercise->getEstimatedDurationMinutes(),
                    'ccpCode' => $exercise->getCcpCode(),
                ],
            ];
        }, $assignments);

        return $this->json(['data' => $data]);
    }

    /**
     * Détail d'un exercice (template + questions, sans les réponses correctes).
     */
    #[Route('/{id}', name: 'stagiaire_exercises_show', methods: ['GET'])]
    public function show(string $id): JsonResponse
    {
        $exercise = $this->templateRepository->find($id);
        if (!$exercise) {
            return $this->json(['error' => 'Exercice non trouvé'], 404);
        }

        $questions = [];
        foreach ($exercise->getQuestions() as $q) {
            $questions[] = [
                'id' => (string) $q->getId(),
                'position' => $q->getPosition(),
                'type' => $q->getType()->value,
                'prompt' => $q->getPrompt(),
                // le front peut utiliser config pour afficher les options, mais NE PAS exposer de flags de correction sensibles ici si tu les y mets
                'config' => $q->getConfig(),
                'maxScore' => $q->getMaxScore(),
            ];
        }

        return $this->json([
            'id' => (string) $exercise->getId(),
            'title' => $exercise->getTitle(),
            'description' => $exercise->getDescription(),
            'type' => $exercise->getType()->value,
            'difficulty' => $exercise->getDifficulty(),
            'estimatedDurationMinutes' => $exercise->getEstimatedDurationMinutes(),
            'ccpCode' => $exercise->getCcpCode(),
            'competences' => $exercise->getCompetences(),
            'questions' => $questions,
        ]);
    }

    /**
     * Démarrer un exercice (assignment passe en IN_PROGRESS).
     */
    #[Route('/assignments/{id}/start', name: 'stagiaire_exercises_start', methods: ['POST'])]
    public function start(string $id): JsonResponse
    {
        $user = $this->getUser();
        if (!$user instanceof User) {
            return $this->json(['error' => 'Utilisateur non authentifié'], 401);
        }

        $assignment = $this->assignmentRepository->find($id);
        if (!$assignment) {
            return $this->json(['error' => 'Assignation non trouvée'], 404);
        }

        if ($assignment->getStagiaire()?->getId() !== $user->getId()) {
            return $this->json(['error' => 'Accès refusé à cette assignation'], 403);
        }

        $assignment->setStatus(ExerciseAssignmentStatus::IN_PROGRESS);
        $this->em->flush();

        return $this->json(['message' => 'Exercice démarré']);
    }

    /**
     * Soumettre des réponses pour une assignation.
     *
     * Payload attendu:
     * {
     *   "answers": [
     *     { "questionId": "...", "answer": { ... } },
     *     ...
     *   ]
     * }
     *
     * Auto-score très simple pour l'instant (0, sera enrichi plus tard).
     */
    #[Route('/assignments/{id}/submit', name: 'stagiaire_exercises_submit', methods: ['POST'])]
    public function submit(string $id, Request $request): JsonResponse
    {
        $user = $this->getUser();
        if (!$user instanceof User) {
            return $this->json(['error' => 'Utilisateur non authentifié'], 401);
        }

        $assignment = $this->assignmentRepository->find($id);
        if (!$assignment) {
            return $this->json(['error' => 'Assignation non trouvée'], 404);
        }

        if ($assignment->getStagiaire()?->getId() !== $user->getId()) {
            return $this->json(['error' => 'Accès refusé à cette assignation'], 403);
        }

        $data = json_decode($request->getContent(), true);
        if (!is_array($data) || !isset($data['answers']) || !is_array($data['answers'])) {
            return $this->json(['error' => 'Payload invalide, attendu { answers: [...] }'], 400);
        }

        $submission = new ExerciseSubmission();
        $submission->setAssignment($assignment);

        $autoScoreTotal = 0.0;
        $maxScoreTotal = 0.0;

        $questions = [];
        foreach ($assignment->getExercise()->getQuestions() as $q) {
            $questions[(string) $q->getId()] = $q;
        }

        foreach ($data['answers'] as $rawAnswer) {
            if (!isset($rawAnswer['questionId'])) {
                continue;
            }
            $qid = (string) $rawAnswer['questionId'];
            if (!isset($questions[$qid])) {
                continue;
            }

            $question = $questions[$qid];
            $answerEntity = new ExerciseAnswer();
            $answerEntity->setSubmission($submission);
            $answerEntity->setQuestion($question);
            $answerEntity->setAnswer($rawAnswer['answer'] ?? null);

            // Calculer le score automatique via le service dédié
            $score = $this->scoringService->score($question, $rawAnswer['answer'] ?? null);
            $autoScore = $score['autoScore'];
            $maxScore = $score['maxScore'];

            $answerEntity->setAutoScore($autoScore);
            $this->em->persist($answerEntity);

            $autoScoreTotal += $autoScore;
            $maxScoreTotal += $maxScore;
            $submission->addAnswer($answerEntity);
        }

        $submission->setAutoScore($autoScoreTotal);
        $submission->setMaxScore($maxScoreTotal);
        $assignment->setStatus(ExerciseAssignmentStatus::DONE);

        $this->em->persist($submission);
        $this->em->flush();

        return $this->json([
            'message' => 'Exercice soumis',
            'submissionId' => (string) $submission->getId(),
            'autoScore' => $submission->getAutoScore(),
            'maxScore' => $submission->getMaxScore(),
        ], 201);
    }

    /**
     * Voir les résultats d'une soumission (score, commentaires du formateur).
     */
    #[Route('/submissions/{id}', name: 'stagiaire_submissions_show', methods: ['GET'])]
    public function showSubmission(string $id): JsonResponse
    {
        $user = $this->getUser();
        if (!$user instanceof User) {
            return $this->json(['error' => 'Utilisateur non authentifié'], 401);
        }

        $submission = $this->submissionRepository->find($id);
        if (!$submission) {
            return $this->json(['error' => 'Copie non trouvée'], 404);
        }

        $assignment = $submission->getAssignment();
        if ($assignment->getStagiaire()?->getId() !== $user->getId()) {
            return $this->json(['error' => 'Accès refusé'], 403);
        }

        $exercise = $assignment->getExercise();
        $answers = [];
        foreach ($submission->getAnswers() as $answer) {
            $question = $answer->getQuestion();
            $answers[] = [
                'id' => (string) $answer->getId(),
                'questionId' => (string) $question->getId(),
                'question' => [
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

        // Trier par position
        usort($answers, fn($a, $b) => $a['question']['position'] <=> $b['question']['position']);

        return $this->json([
            'id' => (string) $submission->getId(),
            'submittedAt' => $submission->getSubmittedAt()->format('Y-m-d H:i:s'),
            'autoScore' => $submission->getAutoScore(),
            'maxScore' => $submission->getMaxScore(),
            'finalScore' => $submission->getFinalScore(),
            'trainerFeedback' => $submission->getTrainerFeedback(),
            'validatedBy' => $submission->getValidatedBy() ? [
                'id' => (string) $submission->getValidatedBy()->getId(),
                'nom' => $submission->getValidatedBy()->getNom(),
                'prenom' => $submission->getValidatedBy()->getPrenom(),
            ] : null,
            'exercise' => [
                'id' => (string) $exercise->getId(),
                'title' => $exercise->getTitle(),
            ],
            'answers' => $answers,
        ]);
    }

    /**
     * Récupérer la progression du stagiaire (tous ses exercices avec scores).
     */
    #[Route('/profile/progression', name: 'stagiaire_progression', methods: ['GET'])]
    public function progression(): JsonResponse
    {
        $user = $this->getUser();
        if (!$user instanceof User) {
            return $this->json(['error' => 'Utilisateur non authentifié'], 401);
        }

        $assignments = $this->assignmentRepository->createQueryBuilder('a')
            ->leftJoin('a.exercise', 'e')->addSelect('e')
            ->andWhere('a.stagiaire = :stagiaire')
            ->setParameter('stagiaire', $user)
            ->orderBy('a.createdAt', 'DESC')
            ->getQuery()
            ->getResult();

        // Récupérer les soumissions pour chaque assignment
        $submissionsByAssignment = [];
        $assignmentIds = array_map(fn($a) => $a->getId(), $assignments);
        if (!empty($assignmentIds)) {
            $submissions = $this->submissionRepository->createQueryBuilder('s')
                ->andWhere('s.assignment IN (:assignments)')
                ->setParameter('assignments', $assignmentIds)
                ->getQuery()
                ->getResult();
            foreach ($submissions as $sub) {
                $submissionsByAssignment[(string) $sub->getAssignment()->getId()] = $sub;
            }
        }

        $data = array_map(function (ExerciseAssignment $a) use ($submissionsByAssignment) {
            $exercise = $a->getExercise();
            $submission = $submissionsByAssignment[(string) $a->getId()] ?? null;
            
            return [
                'assignmentId' => (string) $a->getId(),
                'status' => $a->getStatus()->value,
                'exercise' => [
                    'id' => (string) $exercise->getId(),
                    'title' => $exercise->getTitle(),
                    'type' => $exercise->getType()->value,
                    'ccpCode' => $exercise->getCcpCode(),
                ],
                'submission' => $submission ? [
                    'id' => (string) $submission->getId(),
                    'submittedAt' => $submission->getSubmittedAt()->format('Y-m-d H:i:s'),
                    'autoScore' => $submission->getAutoScore(),
                    'maxScore' => $submission->getMaxScore(),
                    'finalScore' => $submission->getFinalScore(),
                    'isCorrected' => $submission->getFinalScore() !== null,
                ] : null,
            ];
        }, $assignments);

        return $this->json(['data' => $data]);
    }
}


