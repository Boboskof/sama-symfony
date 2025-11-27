# Guide Frontend - Endpoints de correction des exercices (Formateur)

## 📋 Vue d'ensemble

Deux nouveaux endpoints permettent au formateur de :
1. **Voir le détail d'une copie** rendue par un stagiaire
2. **Corriger et commenter** cette copie (fixer le score final, ajouter des feedbacks)

---

## 1️⃣ GET `/api/formateurs/submissions/{id}` - Détail d'une copie

### Description
Récupère toutes les informations d'une copie soumise : réponses du stagiaire, scores automatiques, exercice associé, etc.

### Méthode
`GET`

### Route
`/api/formateurs/submissions/{submissionId}`

### Headers
```
Authorization: Bearer <token>
```

### Réponse (200 OK)

```json
{
  "id": "uuid-submission",
  "submittedAt": "2025-11-26 16:30:00",
  "autoScore": 8.5,
  "maxScore": 10.0,
  "finalScore": null,
  "trainerFeedback": null,
  "validatedBy": null,
  "stagiaire": {
    "id": "uuid-stagiaire",
    "email": "paul.dupont@example.com",
    "nom": "Dupont",
    "prenom": "Paul"
  },
  "exercise": {
    "id": "uuid-exercise",
    "title": "Vérifier une identité à l'accueil",
    "type": "QCM"
  },
  "answers": [
    {
      "id": "uuid-answer-1",
      "questionId": "uuid-question-1",
      "question": {
        "position": 1,
        "type": "QCM",
        "prompt": "Quels éléments vérifier à l'accueil ?",
        "config": {
          "options": [
            { "value": "nom_prenom_naissance", "label": "Nom, prénom, date de naissance" },
            { "value": "assurance_auto", "label": "Numéro de police d'assurance auto" }
          ],
          "correctAnswers": ["nom_prenom_naissance"]
        },
        "maxScore": 1.0
      },
      "answer": {
        "selected": ["nom_prenom_naissance"]
      },
      "autoScore": 1.0,
      "trainerComment": null
    },
    {
      "id": "uuid-answer-2",
      "questionId": "uuid-question-2",
      "question": {
        "position": 2,
        "type": "TEXTE",
        "prompt": "Décrivez la procédure d'accueil d'un nouveau patient.",
        "config": null,
        "maxScore": 5.0
      },
      "answer": {
        "text": "Je vérifie l'identité avec la carte d'identité..."
      },
      "autoScore": 0.0,
      "trainerComment": null
    }
  ]
}
```

### Types TypeScript recommandés

```typescript
export interface ExerciseSubmissionDetail {
  id: string;
  submittedAt: string; // "YYYY-MM-DD HH:MM:SS"
  autoScore: number;
  maxScore: number;
  finalScore: number | null;
  trainerFeedback: string | null;
  validatedBy: {
    id: string;
    email: string;
    nom: string;
    prenom: string;
  } | null;
  stagiaire: {
    id: string;
    email: string;
    nom: string;
    prenom: string;
  };
  exercise: {
    id: string;
    title: string;
    type: 'QCM' | 'CAS_PRATIQUE' | 'TRANSCRIPTION' | 'ETUDE_DOCUMENT';
  };
  answers: ExerciseAnswerDetail[];
}

export interface ExerciseAnswerDetail {
  id: string;
  questionId: string;
  question: {
    position: number;
    type: 'QCM' | 'TEXTE' | 'CASE_A_COCHER';
    prompt: string;
    config: any | null; // contient les options QCM, bonnes réponses, etc.
    maxScore: number;
  };
  answer: any; // format dépend du type : { selected: [...] } pour QCM, { text: "..." } pour TEXTE
  autoScore: number;
  trainerComment: string | null;
}
```

### Exemple d'utilisation (React)

```tsx
import { useQuery } from '@tanstack/react-query';
import axios from 'axios';

function useSubmissionDetail(submissionId: string | null) {
  return useQuery({
    queryKey: ['submission', submissionId],
    queryFn: async () => {
      if (!submissionId) return null;
      const res = await axios.get(`/api/formateurs/submissions/${submissionId}`);
      return res.data as ExerciseSubmissionDetail;
    },
    enabled: !!submissionId,
  });
}

// Dans un composant
function SubmissionReviewPage({ submissionId }: { submissionId: string }) {
  const { data: submission, isLoading, error } = useSubmissionDetail(submissionId);

  if (isLoading) return <div>Chargement...</div>;
  if (error) return <div>Erreur lors du chargement</div>;
  if (!submission) return <div>Copie non trouvée</div>;

  return (
    <div>
      <h2>Copie de {submission.stagiaire.prenom} {submission.stagiaire.nom}</h2>
      <p>Exercice : {submission.exercise.title}</p>
      <p>Score automatique : {submission.autoScore} / {submission.maxScore}</p>
      <p>Score final : {submission.finalScore ?? 'Non corrigé'}</p>

      {submission.answers.map((answer) => (
        <div key={answer.id}>
          <h3>Question {answer.question.position}</h3>
          <p>{answer.question.prompt}</p>
          <p>Réponse : {JSON.stringify(answer.answer)}</p>
          <p>Score auto : {answer.autoScore} / {answer.question.maxScore}</p>
          {answer.trainerComment && (
            <p>Commentaire formateur : {answer.trainerComment}</p>
          )}
        </div>
      ))}
    </div>
  );
}
```

---

## 2️⃣ POST `/api/formateurs/submissions/{id}/review` - Corriger une copie

### Description
Permet au formateur de :
- Fixer le **score final** (peut différer de l'autoScore)
- Ajouter un **feedback global** sur la copie
- Ajouter des **commentaires par réponse** (trainerComment)

### Méthode
`POST`

### Route
`/api/formateurs/submissions/{submissionId}/review`

### Headers
```
Authorization: Bearer <token>
Content-Type: application/json
```

### Payload (Body)

```json
{
  "finalScore": 15.5,
  "trainerFeedback": "Très bon travail sur la vérification d'identité. Attention à la structuration des messages téléphoniques.",
  "answers": [
    {
      "answerId": "uuid-answer-1",
      "trainerComment": "Parfait, tous les éléments requis sont présents."
    },
    {
      "answerId": "uuid-answer-2",
      "trainerComment": "Bonne base, mais manque de détails sur la procédure de vérification de la carte vitale."
    }
  ]
}
```

### Paramètres

| Champ | Type | Requis | Description |
|-------|------|--------|-------------|
| `finalScore` | `number` | Non | Score final attribué (si non fourni, utilise `autoScore`) |
| `trainerFeedback` | `string` | Non | Commentaire global sur la copie |
| `answers` | `array` | Non | Liste de commentaires par réponse |
| `answers[].answerId` | `string` | Oui (si `answers` fourni) | ID de la réponse à commenter |
| `answers[].trainerComment` | `string` | Non | Commentaire pour cette réponse spécifique |

### Réponse (200 OK)

```json
{
  "message": "Copie corrigée",
  "finalScore": 15.5
}
```

### Types TypeScript recommandés

```typescript
export interface ReviewSubmissionPayload {
  finalScore?: number;
  trainerFeedback?: string;
  answers?: Array<{
    answerId: string;
    trainerComment?: string;
  }>;
}

export interface ReviewSubmissionResponse {
  message: string;
  finalScore: number;
}
```

### Exemple d'utilisation (React)

```tsx
import { useMutation, useQueryClient } from '@tanstack/react-query';
import axios from 'axios';

function useReviewSubmission() {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: async ({ submissionId, payload }: {
      submissionId: string;
      payload: ReviewSubmissionPayload;
    }) => {
      const res = await axios.post(
        `/api/formateurs/submissions/${submissionId}/review`,
        payload
      );
      return res.data as ReviewSubmissionResponse;
    },
    onSuccess: (_, variables) => {
      // Invalider le cache pour recharger la copie corrigée
      queryClient.invalidateQueries({ queryKey: ['submission', variables.submissionId] });
      queryClient.invalidateQueries({ queryKey: ['submissions'] });
    },
  });
}

// Dans un composant
function SubmissionReviewForm({ submission }: { submission: ExerciseSubmissionDetail }) {
  const [finalScore, setFinalScore] = useState<number | null>(submission.finalScore ?? submission.autoScore);
  const [trainerFeedback, setTrainerFeedback] = useState(submission.trainerFeedback ?? '');
  const [answerComments, setAnswerComments] = useState<Record<string, string>>({});

  const reviewMutation = useReviewSubmission();

  const handleSubmit = async (e: React.FormEvent) => {
    e.preventDefault();

    const answers = Object.entries(answerComments)
      .filter(([_, comment]) => comment.trim())
      .map(([answerId, trainerComment]) => ({
        answerId,
        trainerComment,
      }));

    await reviewMutation.mutateAsync({
      submissionId: submission.id,
      payload: {
        finalScore: finalScore ?? undefined,
        trainerFeedback: trainerFeedback.trim() || undefined,
        answers: answers.length > 0 ? answers : undefined,
      },
    });

    alert('Copie corrigée avec succès !');
  };

  return (
    <form onSubmit={handleSubmit}>
      <div>
        <label>
          Score final :
          <input
            type="number"
            step="0.1"
            min="0"
            max={submission.maxScore}
            value={finalScore ?? ''}
            onChange={(e) => setFinalScore(e.target.value ? parseFloat(e.target.value) : null)}
          />
          / {submission.maxScore}
        </label>
        <small>Score automatique : {submission.autoScore}</small>
      </div>

      <div>
        <label>
          Feedback global :
          <textarea
            value={trainerFeedback}
            onChange={(e) => setTrainerFeedback(e.target.value)}
            rows={4}
            placeholder="Commentaire général sur la copie..."
          />
        </label>
      </div>

      <div>
        <h3>Commentaires par question</h3>
        {submission.answers.map((answer) => (
          <div key={answer.id}>
            <p><strong>Question {answer.question.position}</strong></p>
            <p>{answer.question.prompt}</p>
            <p>Réponse : {JSON.stringify(answer.answer)}</p>
            <label>
              Commentaire :
              <textarea
                value={answerComments[answer.id] ?? ''}
                onChange={(e) => setAnswerComments({
                  ...answerComments,
                  [answer.id]: e.target.value,
                })}
                rows={2}
                placeholder="Commentaire pour cette réponse..."
              />
            </label>
          </div>
        ))}
      </div>

      <button type="submit" disabled={reviewMutation.isPending}>
        {reviewMutation.isPending ? 'Enregistrement...' : 'Enregistrer la correction'}
      </button>
    </form>
  );
}
```

---

## 🔄 Workflow complet

1. **Formateur ouvre la liste des copies** → `GET /api/formateurs/exercises/{id}/submissions`
2. **Formateur clique sur une copie** → `GET /api/formateurs/submissions/{id}` (affiche le détail)
3. **Formateur corrige** → `POST /api/formateurs/submissions/{id}/review` (enregistre les scores/commentaires)
4. **Le stagiaire peut voir sa copie corrigée** (via un endpoint stagiaire à créer si besoin, ou via le même endpoint avec permissions adaptées)

---

## ⚠️ Notes importantes

- **Sécurité** : Seul le créateur de l'exercice (ou un admin) peut corriger les copies.
- **Score final** : Si `finalScore` n'est pas fourni, le système utilise `autoScore` par défaut.
- **Commentaires** : Les `trainerComment` sont optionnels, tu peux commenter seulement certaines réponses.
- **Validation** : Après correction, `validatedBy` est automatiquement mis à jour avec l'ID du formateur qui a corrigé.



