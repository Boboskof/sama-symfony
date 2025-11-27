# Debug - Les bonnes réponses ne sont pas sauvegardées

## 🔍 Problème

Les réponses cochées (bonnes réponses) à la création de l'exercice ne sont pas enregistrées dans la BDD.

## ✅ Vérifications à faire

### 1. Vérifier le payload envoyé depuis le frontend

Dans la console du navigateur (F12), vérifie le payload de la requête POST `/api/formateurs/exercises`.

**Format attendu pour une question QCM :**

```json
{
  "title": "Mon exercice",
  "questions": [
    {
      "position": 1,
      "type": "CASE_A_COCHER",
      "prompt": "Q1 – Quels justificatifs manquent ?",
      "config": {
        "options": [
          "Pièce d'identité",
          "Attestation de mutuelle",
          "RIB",
          "Carte Vitale",
          "Justificatif de domicile"
        ],
        "correctAnswers": [
          "Pièce d'identité",
          "Attestation de mutuelle"
        ],
        "scoring": {
          "mode": "per_option",
          "points_per_good": 2,
          "points_per_bad": -1,
          "min_score": 0
        }
      },
      "maxScore": 4.0
    }
  ]
}
```

**⚠️ Points critiques :**
- `config` doit être un **objet JSON**, pas une string
- `correctAnswers` doit être un **array** de strings (les valeurs exactes des options)
- Les valeurs dans `correctAnswers` doivent **correspondre exactement** aux valeurs dans `options`

### 2. Vérifier ce qui est sauvegardé en base

#### Option A : Via Symfony CLI

```bash
php bin/console dbal:run-sql "SELECT id, prompt, config FROM exercise_questions WHERE exercise_id = (SELECT id FROM exercise_templates WHERE title LIKE '%TEST_EXO1%' LIMIT 1)"
```

#### Option B : Via un endpoint de debug (à ajouter temporairement)

Ajoute temporairement dans `FormateurExerciseController` :

```php
#[Route('/{id}/debug', name: 'formateur_exercises_debug', methods: ['GET'])]
public function debug(string $id): JsonResponse
{
    $template = $this->templateRepository->find($id);
    if (!$template) {
        return $this->json(['error' => 'Exercice non trouvé'], 404);
    }

    $questions = [];
    foreach ($template->getQuestions() as $q) {
        $questions[] = [
            'id' => (string) $q->getId(),
            'position' => $q->getPosition(),
            'prompt' => $q->getPrompt(),
            'config' => $q->getConfig(), // Voir ce qui est réellement stocké
            'configRaw' => json_encode($q->getConfig()), // Version JSON brute
        ];
    }

    return $this->json(['questions' => $questions]);
}
```

Puis appelle : `GET /api/formateurs/exercises/{id}/debug`

### 3. Vérifier le format des bonnes réponses

**Format correct pour QCM simple :**
```json
{
  "options": ["Option A", "Option B", "Option C"],
  "correctAnswers": ["Option B"]  // ✅ Array avec la valeur exacte
}
```

**Format correct pour CASE_A_COCHER (multiple) :**
```json
{
  "options": ["Option A", "Option B", "Option C"],
  "correctAnswers": ["Option A", "Option C"]  // ✅ Array avec plusieurs valeurs
}
```

**❌ Formats incorrects :**
```json
// ❌ Index au lieu de valeurs
{
  "correctAnswers": [0, 1]  // Ne fonctionne pas
}

// ❌ String au lieu d'array
{
  "correctAnswers": "Option B"  // Ne fonctionne pas
}

// ❌ Valeurs qui ne correspondent pas exactement
{
  "options": ["Pièce d'identité"],
  "correctAnswers": ["Piece d'identite"]  // ❌ Caractères différents
}
```

## 🔧 Solutions possibles

### Solution 1 : Vérifier le format du payload frontend

Dans ton composant React, assure-toi que le `config` est bien un objet JavaScript, pas une string :

```tsx
// ❌ INCORRECT
const config = JSON.stringify({
  options: [...],
  correctAnswers: [...]
});

// ✅ CORRECT
const config = {
  options: [...],
  correctAnswers: [...]
};
```

### Solution 2 : Vérifier la correspondance des valeurs

Les valeurs dans `correctAnswers` doivent **exactement** correspondre aux valeurs dans `options` :

```tsx
const options = [
  "Pièce d'identité",
  "Attestation de mutuelle",
  "RIB"
];

// ✅ CORRECT
const correctAnswers = [
  "Pièce d'identité",  // Correspond exactement
  "Attestation de mutuelle"
];

// ❌ INCORRECT
const correctAnswers = [
  "piece_identite",  // Ne correspond pas
  "Attestation mutuelle"  // Ne correspond pas exactement
];
```

### Solution 3 : Ajouter des logs de debug

Dans `FormateurExerciseController::create()`, ajoute temporairement :

```php
foreach ($questions as $q) {
    // Log pour debug
    error_log('Question config reçue: ' . json_encode($q['config'] ?? null));
    
    $question = new ExerciseQuestion();
    // ... reste du code
    
    $question->setConfig($config);
    error_log('Question config sauvegardée: ' . json_encode($question->getConfig()));
}
```

Puis vérifie les logs : `tail -f var/log/dev.log`

## 📋 Checklist de vérification

- [ ] Le payload contient bien `config` comme objet (pas string)
- [ ] `config.correctAnswers` est un array
- [ ] Les valeurs dans `correctAnswers` correspondent exactement aux valeurs dans `options`
- [ ] Le champ `config` en base contient bien les `correctAnswers` (vérifier via SQL ou endpoint debug)
- [ ] Pas d'erreur dans les logs Symfony lors de la création

## 🧪 Test rapide

Crée un exercice simple avec ce payload exact :

```json
{
  "title": "Test config",
  "type": "CAS_PRATIQUE",
  "difficulty": 1,
  "questions": [
    {
      "position": 1,
      "type": "QCM",
      "prompt": "Test question",
      "config": {
        "options": ["A", "B", "C"],
        "correctAnswers": ["B"]
      },
      "maxScore": 1.0
    }
  ]
}
```

Puis vérifie en base que `config` contient bien `{"options":["A","B","C"],"correctAnswers":["B"]}`.

## 💡 Si le problème persiste

1. **Vérifie les logs Symfony** : `var/log/dev.log` pour voir les erreurs
2. **Vérifie la requête HTTP** : Dans la console navigateur, onglet Network, regarde le payload exact envoyé
3. **Vérifie la base de données** : Connecte-toi à PostgreSQL et regarde directement la table `exercise_questions`



