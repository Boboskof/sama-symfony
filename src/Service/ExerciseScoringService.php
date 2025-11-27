<?php

namespace App\Service;

use App\Entity\ExerciseQuestion;
use App\Enum\ExerciseQuestionType;

/**
 * Service de calcul automatique des scores pour les exercices.
 *
 * Gère l'auto-correction selon le type de question :
 * - QCM : compare les réponses sélectionnées avec les bonnes réponses
 * - CASE_A_COCHER : similaire au QCM
 * - TEXTE : pas d'auto-correction (retourne 0, nécessite correction manuelle)
 */
class ExerciseScoringService
{
    /**
     * Calcule le score automatique pour une question donnée.
     *
     * @param ExerciseQuestion $question La question à évaluer
     * @param mixed $answer La réponse fournie par le stagiaire (format dépend du type)
     *
     * @return array{autoScore: float, maxScore: float}
     */
    public function score(ExerciseQuestion $question, mixed $answer): array
    {
        $maxScore = $question->getMaxScore();

        return match ($question->getType()) {
            ExerciseQuestionType::QCM => $this->scoreQCM($question, $answer, $maxScore),
            ExerciseQuestionType::CASE_A_COCHER => $this->scoreCaseACocher($question, $answer, $maxScore),
            ExerciseQuestionType::TEXTE => [
                'autoScore' => 0.0,
                'maxScore' => $maxScore,
            ],
        };
    }

    /**
     * Score pour une question QCM.
     *
     * Format attendu pour $answer : { "selected": ["value1", "value2"] }
     * Format attendu dans $question->getConfig() : { "correctAnswers": ["value1", "value2"], "options": [...], "scoring": {...} }
     *
     * Modes de scoring supportés :
     * - "all_or_nothing" : Score max si toutes bonnes réponses ET aucune mauvaise, sinon 0
     * - "per_option" : Points par bonne réponse, pénalité par mauvaise réponse
     * - Par défaut : Score proportionnel (compatibilité)
     */
    private function scoreQCM(ExerciseQuestion $question, mixed $answer, float $maxScore): array
    {
        $config = $question->getConfig() ?? [];
        $correctAnswers = $config['correctAnswers'] ?? [];
        $scoringConfig = $config['scoring'] ?? [];

        if (empty($correctAnswers)) {
            // Pas de bonnes réponses définies → pas d'auto-correction possible
            return [
                'autoScore' => 0.0,
                'maxScore' => $maxScore,
            ];
        }

        // Extraire les réponses sélectionnées
        $selected = [];
        if (is_array($answer) && isset($answer['selected'])) {
            // Gérer le cas où selected est une string (QCM à choix unique)
            if (is_string($answer['selected'])) {
                $selected = [$answer['selected']];
            } elseif (is_array($answer['selected'])) {
                $selected = $answer['selected'];
            }
        } elseif (is_array($answer)) {
            // Fallback : si answer est directement un array, on le prend tel quel
            $selected = $answer;
        } elseif (is_string($answer)) {
            // Fallback : si answer est directement une string, on la convertit en array
            $selected = [$answer];
        }

        // Debug : logger pour comprendre les problèmes de scoring
        // À retirer en production ou activer seulement en mode dev
        if (isset($_ENV['APP_ENV']) && $_ENV['APP_ENV'] === 'dev') {
            error_log(sprintf(
                '[ExerciseScoring] Question %s: correctAnswers=%s, selected=%s, scoringMode=%s',
                (string) $question->getId(),
                json_encode($correctAnswers),
                json_encode($selected),
                $scoringConfig['mode'] ?? 'default'
            ));
        }

        // Normaliser (trier pour comparaison)
        $correctAnswersSorted = $correctAnswers;
        sort($correctAnswersSorted);
        $selectedSorted = $selected;
        sort($selectedSorted);

        // Déterminer le mode de scoring
        $scoringMode = $scoringConfig['mode'] ?? 'default';

        return match ($scoringMode) {
            'all_or_nothing' => $this->scoreAllOrNothing($correctAnswersSorted, $selectedSorted, $maxScore, $scoringConfig),
            'per_option' => $this->scorePerOption($correctAnswers, $selected, $maxScore, $scoringConfig),
            default => $this->scoreProportional($correctAnswers, $selected, $maxScore),
        };
    }

    /**
     * Mode "all_or_nothing" : Score max si parfait, sinon 0 (ou points_if_wrong si défini).
     */
    private function scoreAllOrNothing(array $correctAnswers, array $selected, float $maxScore, array $scoringConfig): array
    {
        // Parfait : toutes les bonnes réponses ET aucune mauvaise
        if ($correctAnswers === $selected) {
            $pointsIfCorrect = $scoringConfig['points_if_correct'] ?? $maxScore;
            return [
                'autoScore' => (float) $pointsIfCorrect,
                'maxScore' => $maxScore,
            ];
        }

        // Pas parfait
        $pointsIfWrong = $scoringConfig['points_if_wrong'] ?? 0.0;
        return [
            'autoScore' => (float) $pointsIfWrong,
            'maxScore' => $maxScore,
        ];
    }

    /**
     * Mode "per_option" : Points par bonne réponse, pénalité par mauvaise réponse.
     */
    private function scorePerOption(array $correctAnswers, array $selected, float $maxScore, array $scoringConfig): array
    {
        $pointsPerGood = (float) ($scoringConfig['points_per_good'] ?? 1.0);
        $pointsPerBad = (float) ($scoringConfig['points_per_bad'] ?? 0.0);
        $minScore = (float) ($scoringConfig['min_score'] ?? 0.0);

        $correctCount = count(array_intersect($selected, $correctAnswers));
        $wrongCount = count(array_diff($selected, $correctAnswers));

        $score = ($correctCount * $pointsPerGood) + ($wrongCount * $pointsPerBad);
        
        // Protection : si min_score est >= maxScore, c'est probablement une erreur de config
        // On utilise alors 0 comme minimum pour éviter de forcer le score au maximum
        $actualMinScore = ($minScore >= $maxScore) ? 0.0 : $minScore;
        $score = max($actualMinScore, min($score, $maxScore)); // Clamp entre min et max

        return [
            'autoScore' => round($score, 2),
            'maxScore' => $maxScore,
        ];
    }

    /**
     * Mode par défaut (proportionnel) : Compatibilité avec l'ancien système.
     */
    private function scoreProportional(array $correctAnswers, array $selected, float $maxScore): array
    {
        // Normaliser (trier pour comparaison)
        $correctAnswersSorted = $correctAnswers;
        sort($correctAnswersSorted);
        $selectedSorted = $selected;
        sort($selectedSorted);

        // Score : max si toutes les bonnes réponses sont sélectionnées ET aucune mauvaise réponse
        if ($correctAnswersSorted === $selectedSorted) {
            return [
                'autoScore' => $maxScore,
                'maxScore' => $maxScore,
            ];
        }

        // Score partiel : nombre de bonnes réponses / nombre total de bonnes réponses
        $correctCount = count(array_intersect($selected, $correctAnswers));
        $wrongCount = count(array_diff($selected, $correctAnswers));
        $totalCorrect = count($correctAnswers);

        if ($totalCorrect === 0) {
            return [
                'autoScore' => 0.0,
                'maxScore' => $maxScore,
            ];
        }

        // Score = (bonnes réponses / total) * maxScore - pénalité pour mauvaises réponses
        $baseScore = ($correctCount / $totalCorrect) * $maxScore;
        $penalty = ($wrongCount > 0) ? ($wrongCount * ($maxScore / $totalCorrect) * 0.5) : 0;
        $finalScore = max(0.0, $baseScore - $penalty);

        return [
            'autoScore' => round($finalScore, 2),
            'maxScore' => $maxScore,
        ];
    }

    /**
     * Score pour une question CASE_A_COCHER (similaire au QCM).
     */
    private function scoreCaseACocher(ExerciseQuestion $question, mixed $answer, float $maxScore): array
    {
        // Pour l'instant, même logique que QCM
        return $this->scoreQCM($question, $answer, $maxScore);
    }
}
