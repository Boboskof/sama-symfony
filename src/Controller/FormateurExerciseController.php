<?php

namespace App\Controller;

use App\Entity\ExerciseAssignment;
use App\Entity\ExerciseQuestion;
use App\Entity\ExerciseTemplate;
use App\Entity\User;
use App\Enum\ExerciseQuestionType;
use App\Enum\ExerciseType;
use App\Repository\ExerciseAssignmentRepository;
use App\Repository\ExerciseSubmissionRepository;
use App\Repository\ExerciseTemplateRepository;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/api/formateurs/exercises')]
#[IsGranted('ROLE_FORMATEUR')]
class FormateurExerciseController extends AbstractController
{
    public function __construct(
        private ExerciseTemplateRepository $templateRepository,
        private ExerciseAssignmentRepository $assignmentRepository,
        private ExerciseSubmissionRepository $submissionRepository,
        private UserRepository $userRepository,
        private EntityManagerInterface $em
    ) {
    }

    /**
     * Liste des exercices créés par le formateur (avec filtres simples).
     */
    #[Route('', name: 'formateur_exercises_list', methods: ['GET'])]
    public function list(Request $request): JsonResponse
    {
        $user = $this->getUser();
        if (!$user instanceof User) {
            return $this->json(['error' => 'Utilisateur non authentifié'], 401);
        }

        $ccp = $request->query->get('ccp');
        $published = $request->query->get('published');

        $qb = $this->templateRepository->createQueryBuilder('e')
            ->andWhere('e.createdBy = :creator')
            ->setParameter('creator', $user)
            ->orderBy('e.createdAt', 'DESC');

        if ($ccp) {
            $qb->andWhere('e.ccpCode = :ccp')->setParameter('ccp', $ccp);
        }

        if ($published !== null) {
            $isPublished = filter_var($published, FILTER_VALIDATE_BOOLEAN);
            $qb->andWhere('e.isPublished = :pub')->setParameter('pub', $isPublished);
        }

        $templates = $qb->getQuery()->getResult();

        $data = array_map(function (ExerciseTemplate $t) {
            return [
                'id' => (string) $t->getId(),
                'title' => $t->getTitle(),
                'description' => $t->getDescription(),
                'type' => $t->getType()->value,
                'difficulty' => $t->getDifficulty(),
                'estimatedDurationMinutes' => $t->getEstimatedDurationMinutes(),
                'ccpCode' => $t->getCcpCode(),
                'competences' => $t->getCompetences(),
                'isPublished' => $t->isPublished(),
                'createdAt' => $t->getCreatedAt()->format('Y-m-d H:i:s'),
            ];
        }, $templates);

        return $this->json(['data' => $data]);
    }

    /**
     * Créer un exercice (template + questions basiques).
     */
    #[Route('', name: 'formateur_exercises_create', methods: ['POST'])]
    public function create(Request $request): JsonResponse
    {
        $user = $this->getUser();
        if (!$user instanceof User) {
            return $this->json(['error' => 'Utilisateur non authentifié'], 401);
        }

        $data = json_decode($request->getContent(), true);
        if (!is_array($data)) {
            return $this->json(['error' => 'Payload JSON invalide'], 400);
        }

        try {
            $template = new ExerciseTemplate();
            $template->setTitle($data['title'] ?? 'Nouvel exercice');
            $template->setDescription($data['description'] ?? null);
            $template->setType(ExerciseType::from($data['type'] ?? ExerciseType::QCM->value));
            $template->setDifficulty((int) ($data['difficulty'] ?? 1));
            $template->setEstimatedDurationMinutes(isset($data['estimatedDurationMinutes']) ? (int) $data['estimatedDurationMinutes'] : null);
            
            // CCP Code : extraire le code si c'est un libellé complet (ex: "CCP1 - ..." -> "CCP1")
            $ccpCode = $data['ccpCode'] ?? null;
            if ($ccpCode && str_contains($ccpCode, ' - ')) {
                $ccpCode = explode(' - ', $ccpCode)[0];
            }
            $template->setCcpCode($ccpCode);
            
            $template->setCompetences($data['competences'] ?? null);
            $template->setCreatedBy($user);
            $template->setIsPublished((bool) ($data['isPublished'] ?? false));

            // Questions (optionnel)
            $questions = $data['questions'] ?? [];
            $position = 1;
            foreach ($questions as $q) {
                $question = new ExerciseQuestion();
                $question->setExercise($template);
                $question->setPosition($position++);
                $question->setType(ExerciseQuestionType::from($q['type'] ?? ExerciseQuestionType::QCM->value));
                $question->setPrompt($q['prompt'] ?? '');
                
                // Config : s'assurer que c'est un array valide
                $config = $q['config'] ?? null;
                if ($config !== null && !is_array($config)) {
                    // Si c'est une string JSON, la décoder
                    if (is_string($config)) {
                        $decoded = json_decode($config, true);
                        $config = json_last_error() === JSON_ERROR_NONE ? $decoded : null;
                    } else {
                        $config = null;
                    }
                }
                $question->setConfig($config);
                
                $question->setMaxScore(isset($q['maxScore']) ? (float) $q['maxScore'] : 1.0);
                $template->addQuestion($question);
                $this->em->persist($question);
            }

            $this->em->persist($template);
            $this->em->flush();

            return $this->json([
                'id' => (string) $template->getId(),
            ], 201);
        } catch (\ValueError $e) {
            return $this->json(['error' => 'Type d\'exercice ou de question invalide', 'message' => $e->getMessage()], 400);
        } catch (\Exception $e) {
            return $this->json(['error' => 'Erreur lors de la création de l\'exercice', 'message' => $e->getMessage()], 500);
        }
    }

    /**
     * Récupérer un exercice avec ses questions.
     */
    #[Route('/{id}', name: 'formateur_exercises_show', methods: ['GET'])]
    public function show(string $id): JsonResponse
    {
        $user = $this->getUser();
        if (!$user instanceof User) {
            return $this->json(['error' => 'Utilisateur non authentifié'], 401);
        }

        $template = $this->templateRepository->find($id);
        if (!$template) {
            return $this->json(['error' => 'Exercice non trouvé'], 404);
        }

        // Sécurité : seul le créateur ou un admin peut voir l'exercice
        if ($template->getCreatedBy()?->getId() !== $user->getId() && !$user->isAdmin()) {
            return $this->json(['error' => 'Accès refusé'], 403);
        }

        // Récupérer les questions triées par position
        $questions = $template->getQuestions()->toArray();
        usort($questions, fn($a, $b) => $a->getPosition() <=> $b->getPosition());

        $questionsData = array_map(function (ExerciseQuestion $q) {
            return [
                'id' => (string) $q->getId(),
                'position' => $q->getPosition(),
                'type' => $q->getType()->value,
                'prompt' => $q->getPrompt(),
                'config' => $q->getConfig(),
                'maxScore' => $q->getMaxScore(),
            ];
        }, $questions);

        return $this->json([
            'id' => (string) $template->getId(),
            'title' => $template->getTitle(),
            'description' => $template->getDescription(),
            'type' => $template->getType()->value,
            'difficulty' => $template->getDifficulty(),
            'estimatedDurationMinutes' => $template->getEstimatedDurationMinutes(),
            'ccpCode' => $template->getCcpCode(),
            'competences' => $template->getCompetences(),
            'isPublished' => $template->isPublished(),
            'createdAt' => $template->getCreatedAt()->format('Y-m-d H:i:s'),
            'updatedAt' => $template->getUpdatedAt()->format('Y-m-d H:i:s'),
            'createdBy' => $template->getCreatedBy() ? [
                'id' => (string) $template->getCreatedBy()->getId(),
                'email' => $template->getCreatedBy()->getEmail(),
                'nom' => $template->getCreatedBy()->getNom(),
                'prenom' => $template->getCreatedBy()->getPrenom(),
            ] : null,
            'questions' => $questionsData,
            'questionsCount' => count($questionsData),
        ]);
    }

    /**
     * Mettre à jour un exercice (template + questions remplacées).
     */
    #[Route('/{id}', name: 'formateur_exercises_update', methods: ['PUT', 'PATCH'])]
    public function update(string $id, Request $request): JsonResponse
    {
        $user = $this->getUser();
        if (!$user instanceof User) {
            return $this->json(['error' => 'Utilisateur non authentifié'], 401);
        }

        $template = $this->templateRepository->find($id);
        if (!$template) {
            return $this->json(['error' => 'Exercice non trouvé'], 404);
        }

        if ($template->getCreatedBy()?->getId() !== $user->getId() && !$user->isAdmin()) {
            return $this->json(['error' => 'Accès refusé'], 403);
        }

        $data = json_decode($request->getContent(), true);
        if (!is_array($data)) {
            return $this->json(['error' => 'Payload JSON invalide'], 400);
        }

        try {
            if (isset($data['title'])) {
                $template->setTitle($data['title']);
            }
            if (isset($data['description'])) {
                $template->setDescription($data['description']);
            }
            if (isset($data['type'])) {
                $template->setType(ExerciseType::from($data['type']));
            }
            if (isset($data['difficulty'])) {
                $template->setDifficulty((int) $data['difficulty']);
            }
            if (isset($data['estimatedDurationMinutes'])) {
                $template->setEstimatedDurationMinutes((int) $data['estimatedDurationMinutes']);
            }
            if (isset($data['ccpCode'])) {
                // CCP Code : extraire le code si c'est un libellé complet (ex: "CCP1 - ..." -> "CCP1")
                $ccpCode = $data['ccpCode'];
                if (str_contains($ccpCode, ' - ')) {
                    $ccpCode = explode(' - ', $ccpCode)[0];
                }
                $template->setCcpCode($ccpCode);
            }
            if (array_key_exists('competences', $data)) {
                $template->setCompetences($data['competences']);
            }
            if (isset($data['isPublished'])) {
                $template->setIsPublished((bool) $data['isPublished']);
            }

            // Remplacement simple des questions
            if (isset($data['questions']) && is_array($data['questions'])) {
                foreach ($template->getQuestions() as $existing) {
                    $this->em->remove($existing);
                }
                $template->getQuestions()->clear();

                $position = 1;
                foreach ($data['questions'] as $q) {
                    $question = new ExerciseQuestion();
                    $question->setExercise($template);
                    $question->setPosition($position++);
                    $question->setType(ExerciseQuestionType::from($q['type'] ?? ExerciseQuestionType::QCM->value));
                    $question->setPrompt($q['prompt'] ?? '');
                    
                    // Config : s'assurer que c'est un array valide
                    $config = $q['config'] ?? null;
                    if ($config !== null && !is_array($config)) {
                        // Si c'est une string JSON, la décoder
                        if (is_string($config)) {
                            $decoded = json_decode($config, true);
                            $config = json_last_error() === JSON_ERROR_NONE ? $decoded : null;
                        } else {
                            $config = null;
                        }
                    }
                    $question->setConfig($config);
                    
                    $question->setMaxScore(isset($q['maxScore']) ? (float) $q['maxScore'] : 1.0);
                    $template->addQuestion($question);
                    $this->em->persist($question);
                }
            }

            $this->em->flush();

            return $this->json(['message' => 'Exercice mis à jour']);
        } catch (\ValueError $e) {
            return $this->json(['error' => 'Type d\'exercice ou de question invalide', 'message' => $e->getMessage()], 400);
        } catch (\Exception $e) {
            return $this->json(['error' => 'Erreur lors de la mise à jour de l\'exercice', 'message' => $e->getMessage()], 500);
        }
    }

    /**
     * Publier un exercice.
     */
    #[Route('/{id}/publish', name: 'formateur_exercises_publish', methods: ['POST'])]
    public function publish(string $id): JsonResponse
    {
        $user = $this->getUser();
        if (!$user instanceof User) {
            return $this->json(['error' => 'Utilisateur non authentifié'], 401);
        }

        $template = $this->templateRepository->find($id);
        if (!$template) {
            return $this->json(['error' => 'Exercice non trouvé'], 404);
        }

        if ($template->getCreatedBy()?->getId() !== $user->getId() && !$user->isAdmin()) {
            return $this->json(['error' => 'Accès refusé'], 403);
        }

        $template->setIsPublished(true);
        $this->em->flush();

        return $this->json(['message' => 'Exercice publié']);
    }

    /**
     * Assigner un exercice à une liste de stagiaires.
     */
    #[Route('/{id}/assign', name: 'formateur_exercises_assign', methods: ['POST'])]
    public function assign(string $id, Request $request): JsonResponse
    {
        $user = $this->getUser();
        if (!$user instanceof User) {
            return $this->json(['error' => 'Utilisateur non authentifié'], 401);
        }

        $template = $this->templateRepository->find($id);
        if (!$template) {
            return $this->json(['error' => 'Exercice non trouvé'], 404);
        }

        $data = json_decode($request->getContent(), true);
        if (!is_array($data) || !isset($data['stagiaireIds']) || !is_array($data['stagiaireIds'])) {
            return $this->json(['error' => 'Payload invalide, attendu { stagiaireIds: [], dueAt?: string }'], 400);
        }

        $dueAt = null;
        if (!empty($data['dueAt'])) {
            try {
                $dueAt = new \DateTime($data['dueAt']);
            } catch (\Exception $e) {
                return $this->json(['error' => 'Format de date dueAt invalide'], 400);
            }
        }

        $created = [];
        foreach ($data['stagiaireIds'] as $stagiaireId) {
            $stagiaire = $this->userRepository->find($stagiaireId);
            if (!$stagiaire instanceof User) {
                continue;
            }

            $assignment = new ExerciseAssignment();
            $assignment->setExercise($template);
            $assignment->setStagiaire($stagiaire);
            $assignment->setAssignedBy($user);
            if ($dueAt) {
                $assignment->setDueAt($dueAt);
            }

            $this->em->persist($assignment);
            $created[] = (string) $assignment->getId();
        }

        $this->em->flush();

        return $this->json([
            'message' => 'Exercices assignés',
            'assignments' => $created,
        ], 201);
    }

    /**
     * Liste les assignations pour un exercice donné avec statistiques.
     */
    #[Route('/{id}/assignments', name: 'formateur_exercises_assignments', methods: ['GET'])]
    public function listAssignments(string $id): JsonResponse
    {
        $user = $this->getUser();
        if (!$user instanceof User) {
            return $this->json(['error' => 'Utilisateur non authentifié'], 401);
        }

        $exercise = $this->templateRepository->find($id);
        if (!$exercise) {
            return $this->json(['error' => 'Exercice non trouvé'], 404);
        }

        // Sécurité : seul le créateur ou un admin peut voir les assignations
        if ($exercise->getCreatedBy()?->getId() !== $user->getId() && !$user->isAdmin()) {
            return $this->json(['error' => 'Accès refusé'], 403);
        }

        // Récupérer toutes les assignations pour cet exercice
        $qb = $this->assignmentRepository->createQueryBuilder('a')
            ->leftJoin('a.stagiaire', 's')->addSelect('s')
            ->leftJoin('a.assignedBy', 'f')->addSelect('f')
            ->leftJoin('a.exercise', 'e')
            ->andWhere('e = :exercise')
            ->setParameter('exercise', $exercise)
            ->orderBy('a.createdAt', 'DESC');

        $assignments = $qb->getQuery()->getResult();

        // Compter les submissions pour chaque assignment
        $data = [];
        foreach ($assignments as $assignment) {
            if (!$assignment instanceof ExerciseAssignment) {
                continue;
            }

            $stagiaire = $assignment->getStagiaire();
            $assignedBy = $assignment->getAssignedBy();

            // Compter les submissions pour cette assignation
            $submissionsCount = $this->submissionRepository->createQueryBuilder('s')
                ->select('COUNT(s.id)')
                ->andWhere('s.assignment = :assignment')
                ->setParameter('assignment', $assignment)
                ->getQuery()
                ->getSingleScalarResult();

            // Récupérer la dernière submission si elle existe
            $lastSubmission = $this->submissionRepository->createQueryBuilder('s')
                ->andWhere('s.assignment = :assignment')
                ->setParameter('assignment', $assignment)
                ->orderBy('s.submittedAt', 'DESC')
                ->setMaxResults(1)
                ->getQuery()
                ->getOneOrNullResult();

            $assignmentData = [
                'id' => (string) $assignment->getId(),
                'status' => $assignment->getStatus()->value,
                'createdAt' => $assignment->getCreatedAt()->format('Y-m-d H:i:s'),
                'dueAt' => $assignment->getDueAt()?->format('Y-m-d H:i:s'),
                'stagiaire' => $stagiaire ? [
                    'id' => (string) $stagiaire->getId(),
                    'email' => $stagiaire->getEmail(),
                    'nom' => $stagiaire->getNom(),
                    'prenom' => $stagiaire->getPrenom(),
                ] : null,
                'assignedBy' => $assignedBy ? [
                    'id' => (string) $assignedBy->getId(),
                    'email' => $assignedBy->getEmail(),
                    'nom' => $assignedBy->getNom(),
                    'prenom' => $assignedBy->getPrenom(),
                ] : null,
                'submissionsCount' => (int) $submissionsCount,
                'hasSubmission' => $submissionsCount > 0,
            ];

            // Ajouter les infos de la dernière submission si elle existe
            if ($lastSubmission) {
                $assignmentData['lastSubmission'] = [
                    'id' => (string) $lastSubmission->getId(),
                    'submittedAt' => $lastSubmission->getSubmittedAt()->format('Y-m-d H:i:s'),
                    'autoScore' => (float) $lastSubmission->getAutoScore(),
                    'maxScore' => (float) $lastSubmission->getMaxScore(),
                    'finalScore' => $lastSubmission->getFinalScore() ? (float) $lastSubmission->getFinalScore() : null,
                    'isReviewed' => $lastSubmission->getFinalScore() !== null,
                ];
            }

            $data[] = $assignmentData;
        }

        // Statistiques globales
        $totalAssignments = count($assignments);
        $totalSubmissions = $this->submissionRepository->createQueryBuilder('s')
            ->select('COUNT(s.id)')
            ->leftJoin('s.assignment', 'a')
            ->leftJoin('a.exercise', 'e')
            ->andWhere('e = :exercise')
            ->setParameter('exercise', $exercise)
            ->getQuery()
            ->getSingleScalarResult();

        $statusCounts = [];
        foreach ($assignments as $assignment) {
            if (!$assignment instanceof ExerciseAssignment) {
                continue;
            }
            $status = $assignment->getStatus()->value;
            $statusCounts[$status] = ($statusCounts[$status] ?? 0) + 1;
        }

        return $this->json([
            'data' => $data,
            'statistics' => [
                'totalAssignments' => $totalAssignments,
                'totalSubmissions' => (int) $totalSubmissions,
                'completionRate' => $totalAssignments > 0 ? round(($totalSubmissions / $totalAssignments) * 100, 2) : 0,
                'statusCounts' => $statusCounts,
            ],
        ]);
    }

    /**
     * Liste les copies rendues pour un exercice donné.
     */
    #[Route('/{id}/submissions', name: 'formateur_exercises_submissions', methods: ['GET'])]
    public function listSubmissions(string $id): JsonResponse
    {
        $user = $this->getUser();
        if (!$user instanceof User) {
            return $this->json(['error' => 'Utilisateur non authentifié'], 401);
        }

        $exercise = $this->templateRepository->find($id);
        if (!$exercise) {
            return $this->json(['error' => 'Exercice non trouvé'], 404);
        }

        // Sécurité simple : seul le créateur ou un admin peut voir les copies
        if ($exercise->getCreatedBy()?->getId() !== $user->getId() && !$user->isAdmin()) {
            return $this->json(['error' => 'Accès refusé'], 403);
        }

        $qb = $this->submissionRepository->createQueryBuilder('s')
            ->leftJoin('s.assignment', 'a')->addSelect('a')
            ->leftJoin('a.stagiaire', 'u')->addSelect('u')
            ->leftJoin('a.exercise', 'e')
            ->andWhere('e = :exercise')
            ->setParameter('exercise', $exercise)
            ->orderBy('s.submittedAt', 'DESC');

        $submissions = $qb->getQuery()->getResult();

        $data = [];
        foreach ($submissions as $submission) {
            if (!$submission instanceof \App\Entity\ExerciseSubmission) {
                continue;
            }
            $assignment = $submission->getAssignment();
            $stagiaire = $assignment->getStagiaire();

            $data[] = [
                'id' => (string) $submission->getId(),
                'submittedAt' => $submission->getSubmittedAt()->format('Y-m-d H:i:s'),
                'autoScore' => $submission->getAutoScore(),
                'maxScore' => $submission->getMaxScore(),
                'finalScore' => $submission->getFinalScore(),
                'stagiaire' => $stagiaire ? [
                    'id' => (string) $stagiaire->getId(),
                    'email' => $stagiaire->getEmail(),
                    'nom' => $stagiaire->getNom(),
                    'prenom' => $stagiaire->getPrenom(),
                ] : null,
            ];
        }

        return $this->json(['data' => $data]);
    }

    /**
     * Debug : Voir le config exact sauvegardé pour un exercice (temporaire, pour debug).
     */
    #[Route('/{id}/debug-config', name: 'formateur_exercises_debug_config', methods: ['GET'])]
    public function debugConfig(string $id): JsonResponse
    {
        $user = $this->getUser();
        if (!$user instanceof User) {
            return $this->json(['error' => 'Utilisateur non authentifié'], 401);
        }

        $template = $this->templateRepository->find($id);
        if (!$template) {
            return $this->json(['error' => 'Exercice non trouvé'], 404);
        }

        if ($template->getCreatedBy()?->getId() !== $user->getId() && !$user->isAdmin()) {
            return $this->json(['error' => 'Accès refusé'], 403);
        }

        $questions = [];
        foreach ($template->getQuestions() as $q) {
            $config = $q->getConfig();
            $questions[] = [
                'id' => (string) $q->getId(),
                'position' => $q->getPosition(),
                'prompt' => $q->getPrompt(),
                'type' => $q->getType()->value,
                'config' => $config,
                'configJson' => $config ? json_encode($config, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) : null,
                'hasCorrectAnswers' => isset($config['correctAnswers']),
                'correctAnswers' => $config['correctAnswers'] ?? null,
                'options' => $config['options'] ?? null,
            ];
        }

        return $this->json([
            'exerciseId' => (string) $template->getId(),
            'title' => $template->getTitle(),
            'questions' => $questions,
        ]);
    }

    /**
     * Détail d'une copie rendue (submission) avec toutes les réponses.
     */
    #[Route('/submissions/{id}', name: 'formateur_submissions_show', methods: ['GET'])]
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

        $exercise = $submission->getAssignment()?->getExercise();
        if (!$exercise) {
            return $this->json(['error' => 'Exercice non trouvé'], 404);
        }

        // Sécurité : seul le créateur de l'exercice ou un admin peut voir la copie
        if ($exercise->getCreatedBy()?->getId() !== $user->getId() && !$user->isAdmin()) {
            return $this->json(['error' => 'Accès refusé'], 403);
        }

        $assignment = $submission->getAssignment();
        $stagiaire = $assignment->getStagiaire();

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
                    'config' => $question->getConfig(),
                    'maxScore' => $question->getMaxScore(),
                ],
                'answer' => $answer->getAnswer(),
                'autoScore' => $answer->getAutoScore(),
                'trainerComment' => $answer->getTrainerComment(),
            ];
        }

        // Trier par position de la question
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
                'email' => $submission->getValidatedBy()->getEmail(),
                'nom' => $submission->getValidatedBy()->getNom(),
                'prenom' => $submission->getValidatedBy()->getPrenom(),
            ] : null,
            'stagiaire' => $stagiaire ? [
                'id' => (string) $stagiaire->getId(),
                'email' => $stagiaire->getEmail(),
                'nom' => $stagiaire->getNom(),
                'prenom' => $stagiaire->getPrenom(),
            ] : null,
            'exercise' => [
                'id' => (string) $exercise->getId(),
                'title' => $exercise->getTitle(),
                'type' => $exercise->getType()->value,
            ],
            'answers' => $answers,
        ]);
    }

}


