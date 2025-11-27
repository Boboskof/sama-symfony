# Architecture des exercices - Réutilisabilité

## ✅ Oui, les exercices sont conçus pour être réutilisables !

## 📐 Structure de réutilisabilité

```
┌─────────────────────────────────┐
│   ExerciseTemplate (MODÈLE)      │  ← Créé UNE FOIS par le formateur
│   - title: "Vérifier identité"  │
│   - questions: [...]             │
│   - isPublished: true            │
└──────────────┬──────────────────┘
               │
               │ (1 template peut être assigné à N stagiaires)
               │
       ┌───────┴────────┐
       │                │
       ▼                ▼
┌──────────────┐  ┌──────────────┐
│ Assignment 1 │  │ Assignment 2 │  ← Assignations différentes
│ Stagiaire A  │  │ Stagiaire B  │     pour chaque stagiaire
└──────┬───────┘  └──────┬───────┘
       │                │
       ▼                ▼
┌──────────────┐  ┌──────────────┐
│ Submission 1 │  │ Submission 2 │  ← Copies rendues différentes
│ Réponses A   │  │ Réponses B   │     pour chaque stagiaire
└──────────────┘  └──────────────┘
```

## 🔄 Flux de réutilisation

### 1. Création du template (une seule fois)
```php
// Formateur crée un exercice
$template = new ExerciseTemplate();
$template->setTitle("Vérifier une identité à l'accueil");
$template->setType(ExerciseType::CAS_PRATIQUE);
$template->addQuestion($question1);
$template->addQuestion($question2);
$template->setIsPublished(true); // Rendre disponible
```

### 2. Assignation à plusieurs stagiaires
```php
// Assigner le MÊME template à plusieurs stagiaires
$stagiaires = [$stagiaire1, $stagiaire2, $stagiaire3];

foreach ($stagiaires as $stagiaire) {
    $assignment = new ExerciseAssignment();
    $assignment->setExercise($template); // ← MÊME template
    $assignment->setStagiaire($stagiaire); // ← Stagiaire différent
    $assignment->setAssignedBy($formateur);
    // Chaque stagiaire a sa propre assignment
}
```

### 3. Chaque stagiaire rend sa copie
```php
// Stagiaire 1 rend sa copie
$submission1 = new ExerciseSubmission();
$submission1->setAssignment($assignment1); // ← Assignment du stagiaire 1
$submission1->setAnswers([...]); // ← Réponses du stagiaire 1

// Stagiaire 2 rend sa copie
$submission2 = new ExerciseSubmission();
$submission2->setAssignment($assignment2); // ← Assignment du stagiaire 2
$submission2->setAnswers([...]); // ← Réponses du stagiaire 2
```

## 📊 Relations Doctrine

### ExerciseTemplate (1) → (N) ExerciseAssignment
```php
// Un template peut avoir plusieurs assignments
$template->getAssignments(); // Retourne toutes les assignations
```

### ExerciseAssignment (1) → (1) ExerciseSubmission
```php
// Chaque assignment a une seule soumission (quand le stagiaire rend)
$assignment->getSubmission(); // La copie rendue par ce stagiaire
```

## 🎯 Avantages de cette architecture

1. **Réutilisabilité** : Un exercice créé une fois peut être assigné à 10, 50, 100 stagiaires
2. **Indépendance** : Chaque stagiaire a sa propre copie, ses propres réponses, son propre score
3. **Traçabilité** : On sait qui a fait quel exercice, quand, avec quels résultats
4. **Évolutivité** : On peut modifier le template (avant publication) sans affecter les copies déjà rendues
5. **Statistiques** : On peut comparer les résultats de tous les stagiaires sur le même exercice

## 💡 Exemple concret

### Scénario : Exercice "Vérifier une identité"

1. **Formateur crée l'exercice** (une fois)
   - Template ID: `abc-123`
   - Questions: 5 questions sur la vérification d'identité

2. **Formateur assigne à 3 stagiaires**
   - Assignment 1: Template `abc-123` → Stagiaire Marie
   - Assignment 2: Template `abc-123` → Stagiaire Pierre
   - Assignment 3: Template `abc-123` → Stagiaire Sophie

3. **Chaque stagiaire rend sa copie**
   - Submission 1: Marie → Score 8/10
   - Submission 2: Pierre → Score 6/10
   - Submission 3: Sophie → Score 9/10

4. **Le formateur peut** :
   - Voir toutes les copies du même exercice
   - Comparer les résultats
   - Réassigner le même exercice à d'autres stagiaires plus tard
   - Modifier le template (si pas encore publié) pour créer une version améliorée

## 🔧 Modification d'un template existant

⚠️ **Attention** : Si un template a déjà des assignments/soumissions, la modification affecte :
- ✅ Les **nouveaux** assignments (après modification)
- ❌ **Pas** les soumissions déjà rendues (elles gardent l'ancienne version)

**Recommandation** : Pour modifier un exercice déjà utilisé, créer un nouveau template plutôt que modifier l'existant.

## 📝 Champs réutilisables dans ExerciseTemplate

Tous ces champs sont définis **une fois** dans le template et réutilisés pour chaque assignment :

- `title` : Titre de l'exercice
- `description` : Description
- `type` : Type d'exercice (QCM, CAS_PRATIQUE, etc.)
- `difficulty` : Difficulté (1-5)
- `estimatedDurationMinutes` : Durée estimée
- `ccpCode` : Code CCP associé
- `competences` : Compétences travaillées
- `questions` : Liste des questions (avec leurs configs, bonnes réponses, etc.)

Ces champs sont **partagés** par tous les stagiaires qui font cet exercice.

## 🎓 Champs individuels dans ExerciseSubmission

Ces champs sont **uniques** pour chaque stagiaire :

- `submittedAt` : Date de rendu
- `autoScore` : Score automatique calculé
- `finalScore` : Score final (après correction formateur)
- `trainerFeedback` : Commentaire global du formateur
- `answers` : Réponses spécifiques du stagiaire
- `validatedBy` : Formateur qui a corrigé

## ✅ Conclusion

**Oui, les exercices sont 100% réutilisables !**

- Un `ExerciseTemplate` = un modèle d'exercice réutilisable
- Plusieurs `ExerciseAssignment` = plusieurs assignations du même template
- Plusieurs `ExerciseSubmission` = plusieurs copies rendues (une par stagiaire)

C'est exactement comme un devoir scolaire : le prof crée le sujet une fois, le distribue à toute la classe, et chaque élève rend sa copie avec ses propres réponses.



