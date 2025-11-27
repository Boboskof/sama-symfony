# Guide Stagiaire - Voir et répondre aux exercices

## 📋 Vue d'ensemble

Ce guide explique comment un stagiaire peut :
1. **Voir ses exercices assignés**
2. **Consulter le détail d'un exercice** (description + questions)
3. **Démarrer un exercice**
4. **Répondre aux questions et soumettre**

---

## 1️⃣ Voir la liste de mes exercices

### Endpoint
**GET** `/api/stagiaires/exercises`

### Description
Récupère tous les exercices assignés au stagiaire connecté, avec leur statut (ASSIGNED, IN_PROGRESS, DONE).

### Réponse (200 OK)

```json
{
  "data": [
    {
      "assignmentId": "uuid-assignment-1",
      "status": "ASSIGNED",
      "dueAt": "2025-12-15 23:59:59",
      "createdAt": "2025-11-26 10:00:00",
      "exercise": {
        "id": "uuid-exercise-1",
        "title": "EXO 1 – Dossier patient incomplet (Mme TEST_EXO1)",
        "type": "CAS_PRATIQUE",
        "difficulty": 2,
        "estimatedDurationMinutes": 15,
        "ccpCode": "CCP1"
      }
    },
    {
      "assignmentId": "uuid-assignment-2",
      "status": "IN_PROGRESS",
      "dueAt": null,
      "createdAt": "2025-11-25 14:00:00",
      "exercise": {
        "id": "uuid-exercise-2",
        "title": "Vérifier une identité à l'accueil",
        "type": "QCM",
        "difficulty": 1,
        "estimatedDurationMinutes": 10,
        "ccpCode": "CCP1"
      }
    },
    {
      "assignmentId": "uuid-assignment-3",
      "status": "DONE",
      "dueAt": "2025-11-20 23:59:59",
      "createdAt": "2025-11-18 09:00:00",
      "exercise": {
        "id": "uuid-exercise-3",
        "title": "Gérer un rendez-vous urgent",
        "type": "CAS_PRATIQUE",
        "difficulty": 3,
        "estimatedDurationMinutes": 20,
        "ccpCode": "CCP2"
      }
    }
  ]
}
```

### Types TypeScript

```typescript
export interface StagiaireExercise {
  assignmentId: string;
  status: 'ASSIGNED' | 'IN_PROGRESS' | 'DONE';
  dueAt: string | null; // "YYYY-MM-DD HH:MM:SS"
  createdAt: string;
  exercise: {
    id: string;
    title: string;
    type: 'QCM' | 'CAS_PRATIQUE' | 'TRANSCRIPTION' | 'ETUDE_DOCUMENT';
    difficulty: number; // 1-5
    estimatedDurationMinutes: number | null;
    ccpCode: string | null;
  };
}

export interface StagiaireExercisesResponse {
  data: StagiaireExercise[];
}
```

### Exemple React

```tsx
import { useQuery } from '@tanstack/react-query';
import axios from 'axios';

function useStagiaireExercises() {
  return useQuery({
    queryKey: ['stagiaire-exercises'],
    queryFn: async () => {
      const res = await axios.get('/api/stagiaires/exercises');
      return res.data as StagiaireExercisesResponse;
    },
  });
}

function MesExercices() {
  const { data, isLoading, error } = useStagiaireExercises();

  if (isLoading) return <div>Chargement...</div>;
  if (error) return <div>Erreur lors du chargement</div>;

  return (
    <div>
      <h2>Mes exercices</h2>
      <div className="exercises-list">
        {data?.data.map((exercise) => (
          <div key={exercise.assignmentId} className="exercise-card">
            <h3>{exercise.exercise.title}</h3>
            <p>Type : {exercise.exercise.type}</p>
            <p>Difficulté : {exercise.exercise.difficulty}/5</p>
            <p>Durée estimée : {exercise.exercise.estimatedDurationMinutes} min</p>
            
            <div className="status-badge">
              {exercise.status === 'ASSIGNED' && <span className="badge badge-info">À faire</span>}
              {exercise.status === 'IN_PROGRESS' && <span className="badge badge-warning">En cours</span>}
              {exercise.status === 'DONE' && <span className="badge badge-success">Terminé</span>}
            </div>

            {exercise.dueAt && (
              <p className="due-date">
                Date limite : {new Date(exercise.dueAt).toLocaleDateString('fr-FR')}
              </p>
            )}

            <button onClick={() => navigate(`/exercises/${exercise.exercise.id}?assignment=${exercise.assignmentId}`)}>
              {exercise.status === 'ASSIGNED' ? 'Commencer' : exercise.status === 'IN_PROGRESS' ? 'Continuer' : 'Voir résultats'}
            </button>
          </div>
        ))}
      </div>
    </div>
  );
}
```

---

## 2️⃣ Voir le détail d'un exercice (avec questions)

### Endpoint
**GET** `/api/stagiaires/exercises/{exerciseId}`

### Description
Récupère le détail complet d'un exercice : description, questions, options (sans les bonnes réponses).

### Réponse (200 OK)

```json
{
  "id": "uuid-exercise",
  "title": "EXO 1 – Dossier patient incomplet (Mme TEST_EXO1)",
  "description": "Mme TEST_EXO1, née le 12/06/1980, doit être hospitalisée...",
  "type": "CAS_PRATIQUE",
  "difficulty": 2,
  "estimatedDurationMinutes": 15,
  "ccpCode": "CCP1",
  "competences": [
    "Vérifier la complétude d'un dossier administratif",
    "Identifier les pièces justificatives manquantes"
  ],
  "questions": [
    {
      "id": "uuid-question-1",
      "position": 1,
      "type": "CASE_A_COCHER",
      "prompt": "Q1 – D'après la situation, quels justificatifs manquent ?",
      "config": {
        "options": [
          "Pièce d'identité",
          "Attestation de mutuelle",
          "RIB",
          "Carte Vitale",
          "Justificatif de domicile"
        ]
      },
      "maxScore": 4.0
    },
    {
      "id": "uuid-question-2",
      "position": 2,
      "type": "QCM",
      "prompt": "Q2 – Le dossier est-il complet ?",
      "config": {
        "options": [
          "Oui, le dossier est complet",
          "Non, il manque des justificatifs"
        ]
      },
      "maxScore": 2.0
    },
    {
      "id": "uuid-question-3",
      "position": 3,
      "type": "QCM",
      "prompt": "Q3 – Quelle est l'attitude la plus adaptée ?",
      "config": {
        "options": [
          "Lui dire qu'elle a mal fait...",
          "Lui expliquer calmement...",
          "Ne rien dire...",
          "Annuler directement..."
        ]
      },
      "maxScore": 2.0
    },
    {
      "id": "uuid-question-4",
      "position": 4,
      "type": "TEXTE",
      "prompt": "Q4 – Propose une formulation pour expliquer à la patiente...",
      "config": {
        "scoring": {
          "mode": "manual",
          "max_score": 6
        },
        "guidelines": [
          "Mentionner les documents manquants",
          "Expliquer la raison",
          "Rester polie et claire"
        ]
      },
      "maxScore": 6.0
    }
  ]
}
```

### Types TypeScript

```typescript
export interface ExerciseDetail {
  id: string;
  title: string;
  description: string;
  type: 'QCM' | 'CAS_PRATIQUE' | 'TRANSCRIPTION' | 'ETUDE_DOCUMENT';
  difficulty: number;
  estimatedDurationMinutes: number | null;
  ccpCode: string | null;
  competences: string[] | null;
  questions: ExerciseQuestion[];
}

export interface ExerciseQuestion {
  id: string;
  position: number;
  type: 'QCM' | 'CASE_A_COCHER' | 'TEXTE';
  prompt: string;
  config: any; // Contient les options, mais PAS les bonnes réponses
  maxScore: number;
}
```

### Exemple React

```tsx
function useExerciseDetail(exerciseId: string | null) {
  return useQuery({
    queryKey: ['exercise-detail', exerciseId],
    queryFn: async () => {
      if (!exerciseId) return null;
      const res = await axios.get(`/api/stagiaires/exercises/${exerciseId}`);
      return res.data as ExerciseDetail;
    },
    enabled: !!exerciseId,
  });
}

function ExercisePage({ exerciseId, assignmentId }: { exerciseId: string; assignmentId: string }) {
  const { data: exercise, isLoading } = useExerciseDetail(exerciseId);
  const [answers, setAnswers] = useState<Record<string, any>>({});
  const [isStarted, setIsStarted] = useState(false);

  const startMutation = useMutation({
    mutationFn: async () => {
      await axios.post(`/api/stagiaires/exercises/assignments/${assignmentId}/start`);
    },
    onSuccess: () => setIsStarted(true),
  });

  const handleAnswerChange = (questionId: string, answer: any) => {
    setAnswers(prev => ({ ...prev, [questionId]: answer }));
  };

  if (isLoading) return <div>Chargement...</div>;
  if (!exercise) return <div>Exercice non trouvé</div>;

  if (!isStarted) {
    return (
      <div>
        <h2>{exercise.title}</h2>
        <p>{exercise.description}</p>
        <p>Durée estimée : {exercise.estimatedDurationMinutes} minutes</p>
        <button onClick={() => startMutation.mutate()}>
          Commencer l'exercice
        </button>
      </div>
    );
  }

  return (
    <div>
      <h2>{exercise.title}</h2>
      <p>{exercise.description}</p>

      {exercise.questions.map((question) => (
        <div key={question.id} className="question-block">
          <h3>Question {question.position}</h3>
          <p>{question.prompt}</p>

          {question.type === 'QCM' && (
            <div>
              {question.config.options.map((option: string, idx: number) => (
                <label key={idx}>
                  <input
                    type="radio"
                    name={`question-${question.id}`}
                    value={option}
                    checked={answers[question.id]?.selected === option}
                    onChange={(e) => handleAnswerChange(question.id, { selected: e.target.value })}
                  />
                  {option}
                </label>
              ))}
            </div>
          )}

          {question.type === 'CASE_A_COCHER' && (
            <div>
              {question.config.options.map((option: string, idx: number) => (
                <label key={idx}>
                  <input
                    type="checkbox"
                    checked={answers[question.id]?.selected?.includes(option) || false}
                    onChange={(e) => {
                      const current = answers[question.id]?.selected || [];
                      const newSelected = e.target.checked
                        ? [...current, option]
                        : current.filter((o: string) => o !== option);
                      handleAnswerChange(question.id, { selected: newSelected });
                    }}
                  />
                  {option}
                </label>
              ))}
            </div>
          )}

          {question.type === 'TEXTE' && (
            <textarea
              value={answers[question.id]?.text || ''}
              onChange={(e) => handleAnswerChange(question.id, { text: e.target.value })}
              rows={6}
              placeholder="Votre réponse..."
            />
          )}
        </div>
      ))}

      <SubmitButton assignmentId={assignmentId} answers={answers} questions={exercise.questions} />
    </div>
  );
}
```

---

## 3️⃣ Démarrer un exercice

### Endpoint
**POST** `/api/stagiaires/exercises/assignments/{assignmentId}/start`

### Description
Change le statut de l'assignation de `ASSIGNED` à `IN_PROGRESS`.

### Réponse (200 OK)

```json
{
  "message": "Exercice démarré"
}
```

### Exemple React

```tsx
const startMutation = useMutation({
  mutationFn: async (assignmentId: string) => {
    const res = await axios.post(`/api/stagiaires/exercises/assignments/${assignmentId}/start`);
    return res.data;
  },
  onSuccess: () => {
    // Rafraîchir la liste des exercices
    queryClient.invalidateQueries({ queryKey: ['stagiaire-exercises'] });
  },
});
```

---

## 4️⃣ Soumettre les réponses

### Endpoint
**POST** `/api/stagiaires/exercises/assignments/{assignmentId}/submit`

### Description
Soumet les réponses du stagiaire. Le backend calcule automatiquement les scores pour les questions QCM/CASE_A_COCHER.

### Payload (Body)

```json
{
  "answers": [
    {
      "questionId": "uuid-question-1",
      "answer": {
        "selected": ["Pièce d'identité", "Attestation de mutuelle"]
      }
    },
    {
      "questionId": "uuid-question-2",
      "answer": {
        "selected": "Non, il manque des justificatifs"
      }
    },
    {
      "questionId": "uuid-question-3",
      "answer": {
        "selected": "Lui expliquer calmement quels documents manquent..."
      }
    },
    {
      "questionId": "uuid-question-4",
      "answer": {
        "text": "Bonjour Mme TEST_EXO1, je vous informe que votre dossier nécessite encore quelques documents..."
      }
    }
  ]
}
```

### Format des réponses selon le type

#### QCM (une seule réponse)
```json
{
  "questionId": "uuid",
  "answer": {
    "selected": "Option choisie"
  }
}
```

#### CASE_A_COCHER (plusieurs réponses)
```json
{
  "questionId": "uuid",
  "answer": {
    "selected": ["Option 1", "Option 2"]
  }
}
```

#### TEXTE (texte libre)
```json
{
  "questionId": "uuid",
  "answer": {
    "text": "Réponse du stagiaire..."
  }
}
```

### Réponse (201 Created)

```json
{
  "message": "Exercice soumis",
  "submissionId": "uuid-submission",
  "autoScore": 8.0,
  "maxScore": 14.0
}
```

### Exemple React - Composant de soumission

```tsx
function SubmitButton({ 
  assignmentId, 
  answers, 
  questions 
}: { 
  assignmentId: string; 
  answers: Record<string, any>;
  questions: ExerciseQuestion[];
}) {
  const submitMutation = useMutation({
    mutationFn: async () => {
      // Préparer le payload
      const answersPayload = questions.map(q => ({
        questionId: q.id,
        answer: answers[q.id] || null,
      }));

      const res = await axios.post(
        `/api/stagiaires/exercises/assignments/${assignmentId}/submit`,
        { answers: answersPayload }
      );
      return res.data;
    },
    onSuccess: (data) => {
      alert(`Exercice soumis ! Score automatique : ${data.autoScore}/${data.maxScore}`);
      navigate(`/exercises/${assignmentId}/results`);
    },
  });

  const allAnswered = questions.every(q => answers[q.id] !== undefined);

  return (
    <div>
      <button
        onClick={() => submitMutation.mutate()}
        disabled={!allAnswered || submitMutation.isPending}
      >
        {submitMutation.isPending ? 'Envoi en cours...' : 'Soumettre l\'exercice'}
      </button>
      {!allAnswered && (
        <p className="warning">Veuillez répondre à toutes les questions avant de soumettre.</p>
      )}
    </div>
  );
}
```

---

## 5️⃣ Workflow complet côté stagiaire

### Étape 1 : Voir mes exercices
```
GET /api/stagiaires/exercises
→ Liste des exercices assignés avec statuts
```

### Étape 2 : Cliquer sur un exercice
```
GET /api/stagiaires/exercises/{exerciseId}
→ Détail de l'exercice avec questions
```

### Étape 3 : Démarrer l'exercice
```
POST /api/stagiaires/exercises/assignments/{assignmentId}/start
→ Statut passe à IN_PROGRESS
```

### Étape 4 : Répondre aux questions
- Le stagiaire remplit les réponses dans le formulaire
- Les réponses sont stockées localement (state React)

### Étape 5 : Soumettre
```
POST /api/stagiaires/exercises/assignments/{assignmentId}/submit
→ Création de la soumission
→ Calcul automatique des scores (QCM/CASE_A_COCHER)
→ Statut passe à DONE
```

### Étape 6 : Voir les résultats
- Le stagiaire peut voir son score automatique
- Pour les questions texte (Q4), le score final sera ajouté après correction par le formateur

---

## 7️⃣ Voir les résultats d'un exercice soumis

### Endpoint
**GET** `/api/stagiaires/exercises/submissions/{submissionId}`

### Description
Récupère les résultats détaillés d'une soumission : scores, commentaires du formateur, réponses corrigées.

### Réponse (200 OK)

```json
{
  "id": "uuid-submission",
  "submittedAt": "2025-11-26 16:30:00",
  "autoScore": 8.0,
  "maxScore": 14.0,
  "finalScore": 13.0,
  "trainerFeedback": "Très bon travail, bonne identification des documents manquants. Attention à la formulation de Q4.",
  "validatedBy": {
    "id": "uuid-formateur",
    "nom": "Formateur",
    "prenom": "Paul"
  },
  "exercise": {
    "id": "uuid-exercise",
    "title": "EXO 1 – Dossier patient incomplet (Mme TEST_EXO1)"
  },
  "answers": [
    {
      "id": "uuid-answer-1",
      "questionId": "uuid-question-1",
      "question": {
        "position": 1,
        "type": "CASE_A_COCHER",
        "prompt": "Q1 – Quels justificatifs manquent ?",
        "maxScore": 4.0
      },
      "answer": {
        "selected": ["Pièce d'identité", "Attestation de mutuelle"]
      },
      "autoScore": 4.0,
      "trainerComment": "Parfait !"
    },
    {
      "id": "uuid-answer-2",
      "questionId": "uuid-question-2",
      "question": {
        "position": 2,
        "type": "QCM",
        "prompt": "Q2 – Le dossier est-il complet ?",
        "maxScore": 2.0
      },
      "answer": {
        "selected": "Non, il manque des justificatifs"
      },
      "autoScore": 2.0,
      "trainerComment": null
    },
    {
      "id": "uuid-answer-4",
      "questionId": "uuid-question-4",
      "question": {
        "position": 4,
        "type": "TEXTE",
        "prompt": "Q4 – Propose une formulation...",
        "maxScore": 6.0
      },
      "answer": {
        "text": "Bonjour Mme TEST_EXO1..."
      },
      "autoScore": 0.0,
      "trainerComment": "Bonne base, mais manque de précision sur les modalités de transmission."
    }
  ]
}
```

### Exemple React

```tsx
function useSubmissionResults(submissionId: string | null) {
  return useQuery({
    queryKey: ['submission-results', submissionId],
    queryFn: async () => {
      if (!submissionId) return null;
      const res = await axios.get(`/api/stagiaires/exercises/submissions/${submissionId}`);
      return res.data;
    },
    enabled: !!submissionId,
  });
}

function SubmissionResults({ submissionId }: { submissionId: string }) {
  const { data: submission, isLoading } = useSubmissionResults(submissionId);

  if (isLoading) return <div>Chargement...</div>;
  if (!submission) return <div>Résultats non trouvés</div>;

  const isCorrected = submission.finalScore !== null;
  const displayScore = isCorrected ? submission.finalScore : submission.autoScore;

  return (
    <div className="submission-results">
      <h2>Résultats : {submission.exercise.title}</h2>
      
      <div className="score-summary">
        <div className="score-card">
          <h3>Score automatique</h3>
          <p className="score">{submission.autoScore} / {submission.maxScore}</p>
        </div>
        {isCorrected && (
          <div className="score-card">
            <h3>Score final</h3>
            <p className="score final">{submission.finalScore} / {submission.maxScore}</p>
            <p className="corrector">
              Corrigé par {submission.validatedBy.prenom} {submission.validatedBy.nom}
            </p>
          </div>
        )}
      </div>

      {submission.trainerFeedback && (
        <div className="trainer-feedback">
          <h3>Commentaire du formateur</h3>
          <p>{submission.trainerFeedback}</p>
        </div>
      )}

      <div className="answers-detail">
        <h3>Détail des réponses</h3>
        {submission.answers.map((answer: any) => (
          <div key={answer.id} className="answer-block">
            <h4>Question {answer.question.position}</h4>
            <p>{answer.question.prompt}</p>
            
            <div className="your-answer">
              <strong>Votre réponse :</strong>
              {answer.question.type === 'TEXTE' ? (
                <p>{answer.answer.text}</p>
              ) : (
                <p>{JSON.stringify(answer.answer)}</p>
              )}
            </div>

            <div className="score-detail">
              <span>Score : {answer.autoScore} / {answer.question.maxScore}</span>
            </div>

            {answer.trainerComment && (
              <div className="trainer-comment">
                <strong>Commentaire :</strong> {answer.trainerComment}
              </div>
            )}
          </div>
        ))}
      </div>
    </div>
  );
}
```

---

## 8️⃣ Voir ma progression globale

### Endpoint
**GET** `/api/stagiaires/exercises/profile/progression`

### Description
Récupère tous les exercices du stagiaire avec leurs scores (auto et final).

### Réponse (200 OK)

```json
{
  "data": [
    {
      "assignmentId": "uuid-assignment-1",
      "status": "DONE",
      "exercise": {
        "id": "uuid-exercise-1",
        "title": "EXO 1 – Dossier patient incomplet",
        "type": "CAS_PRATIQUE",
        "ccpCode": "CCP1"
      },
      "submission": {
        "id": "uuid-submission-1",
        "submittedAt": "2025-11-26 16:30:00",
        "autoScore": 8.0,
        "maxScore": 14.0,
        "finalScore": 13.0,
        "isCorrected": true
      }
    },
    {
      "assignmentId": "uuid-assignment-2",
      "status": "DONE",
      "exercise": {
        "id": "uuid-exercise-2",
        "title": "Vérifier une identité",
        "type": "QCM",
        "ccpCode": "CCP1"
      },
      "submission": {
        "id": "uuid-submission-2",
        "submittedAt": "2025-11-25 14:00:00",
        "autoScore": 10.0,
        "maxScore": 10.0,
        "finalScore": null,
        "isCorrected": false
      }
    }
  ]
}
```

### Exemple React

```tsx
function useProgression() {
  return useQuery({
    queryKey: ['stagiaire-progression'],
    queryFn: async () => {
      const res = await axios.get('/api/stagiaires/exercises/profile/progression');
      return res.data;
    },
  });
}

function ProgressionPage() {
  const { data, isLoading } = useProgression();

  if (isLoading) return <div>Chargement...</div>;

  const corrected = data?.data.filter((e: any) => e.submission?.isCorrected) || [];
  const pending = data?.data.filter((e: any) => e.submission && !e.submission.isCorrected) || [];

  return (
    <div>
      <h2>Ma progression</h2>
      
      <div className="stats">
        <div className="stat-card">
          <h3>Exercices terminés</h3>
          <p>{data?.data.filter((e: any) => e.submission).length || 0}</p>
        </div>
        <div className="stat-card">
          <h3>Corrigés</h3>
          <p>{corrected.length}</p>
        </div>
        <div className="stat-card">
          <h3>En attente de correction</h3>
          <p>{pending.length}</p>
        </div>
      </div>

      <div className="exercises-progression">
        {data?.data.map((item: any) => (
          <div key={item.assignmentId} className="progression-item">
            <h3>{item.exercise.title}</h3>
            {item.submission ? (
              <div>
                <p>Score auto : {item.submission.autoScore} / {item.submission.maxScore}</p>
                {item.submission.isCorrected ? (
                  <p>Score final : <strong>{item.submission.finalScore} / {item.submission.maxScore}</strong></p>
                ) : (
                  <p className="pending">En attente de correction</p>
                )}
                <button onClick={() => navigate(`/exercises/results/${item.submission.id}`)}>
                  Voir détails
                </button>
              </div>
            ) : (
              <p>Non commencé</p>
            )}
          </div>
        ))}
      </div>
    </div>
  );
}
```

---

## 6️⃣ Exemple complet - Composant React

```tsx
import { useState } from 'react';
import { useQuery, useMutation, useQueryClient } from '@tanstack/react-query';
import axios from 'axios';
import { useNavigate } from 'react-router-dom';

function ExercisePage({ exerciseId, assignmentId }: { exerciseId: string; assignmentId: string }) {
  const navigate = useNavigate();
  const queryClient = useQueryClient();
  const [answers, setAnswers] = useState<Record<string, any>>({});
  const [isStarted, setIsStarted] = useState(false);

  // Récupérer l'exercice
  const { data: exercise, isLoading } = useQuery({
    queryKey: ['exercise-detail', exerciseId],
    queryFn: async () => {
      const res = await axios.get(`/api/stagiaires/exercises/${exerciseId}`);
      return res.data as ExerciseDetail;
    },
  });

  // Démarrer l'exercice
  const startMutation = useMutation({
    mutationFn: async () => {
      await axios.post(`/api/stagiaires/exercises/assignments/${assignmentId}/start`);
    },
    onSuccess: () => {
      setIsStarted(true);
      queryClient.invalidateQueries({ queryKey: ['stagiaire-exercises'] });
    },
  });

  // Soumettre les réponses
  const submitMutation = useMutation({
    mutationFn: async () => {
      const answersPayload = exercise!.questions.map(q => ({
        questionId: q.id,
        answer: answers[q.id] || null,
      }));

      const res = await axios.post(
        `/api/stagiaires/exercises/assignments/${assignmentId}/submit`,
        { answers: answersPayload }
      );
      return res.data;
    },
    onSuccess: (data) => {
      alert(`Exercice soumis ! Score : ${data.autoScore}/${data.maxScore}`);
      navigate('/exercises');
    },
  });

  const handleAnswerChange = (questionId: string, answer: any) => {
    setAnswers(prev => ({ ...prev, [questionId]: answer }));
  };

  if (isLoading) return <div>Chargement...</div>;
  if (!exercise) return <div>Exercice non trouvé</div>;

  if (!isStarted) {
    return (
      <div className="exercise-intro">
        <h2>{exercise.title}</h2>
        <div className="exercise-meta">
          <p><strong>Type :</strong> {exercise.type}</p>
          <p><strong>Difficulté :</strong> {exercise.difficulty}/5</p>
          <p><strong>Durée estimée :</strong> {exercise.estimatedDurationMinutes} minutes</p>
          {exercise.ccpCode && <p><strong>CCP :</strong> {exercise.ccpCode}</p>}
        </div>
        <div className="exercise-description">
          <h3>Description</h3>
          <p>{exercise.description}</p>
        </div>
        {exercise.competences && (
          <div className="competences">
            <h3>Compétences travaillées</h3>
            <ul>
              {exercise.competences.map((comp, idx) => (
                <li key={idx}>{comp}</li>
              ))}
            </ul>
          </div>
        )}
        <button 
          onClick={() => startMutation.mutate()}
          disabled={startMutation.isPending}
          className="btn-primary"
        >
          {startMutation.isPending ? 'Démarrage...' : 'Commencer l\'exercice'}
        </button>
      </div>
    );
  }

  const allAnswered = exercise.questions.every(q => answers[q.id] !== undefined);

  return (
    <div className="exercise-page">
      <h2>{exercise.title}</h2>
      <div className="progress-bar">
        <div className="progress" style={{ width: `${(Object.keys(answers).length / exercise.questions.length) * 100}%` }} />
        <span>{Object.keys(answers).length} / {exercise.questions.length} questions répondues</span>
      </div>

      {exercise.questions.map((question) => (
        <div key={question.id} className="question-block">
          <h3>Question {question.position} <span className="points">({question.maxScore} pts)</span></h3>
          <p className="question-prompt">{question.prompt}</p>

          {question.type === 'QCM' && (
            <div className="qcm-options">
              {question.config.options.map((option: string, idx: number) => (
                <label key={idx} className="radio-option">
                  <input
                    type="radio"
                    name={`question-${question.id}`}
                    value={option}
                    checked={answers[question.id]?.selected === option}
                    onChange={(e) => handleAnswerChange(question.id, { selected: e.target.value })}
                  />
                  <span>{option}</span>
                </label>
              ))}
            </div>
          )}

          {question.type === 'CASE_A_COCHER' && (
            <div className="checkbox-options">
              {question.config.options.map((option: string, idx: number) => (
                <label key={idx} className="checkbox-option">
                  <input
                    type="checkbox"
                    checked={answers[question.id]?.selected?.includes(option) || false}
                    onChange={(e) => {
                      const current = answers[question.id]?.selected || [];
                      const newSelected = e.target.checked
                        ? [...current, option]
                        : current.filter((o: string) => o !== option);
                      handleAnswerChange(question.id, { selected: newSelected });
                    }}
                  />
                  <span>{option}</span>
                </label>
              ))}
            </div>
          )}

          {question.type === 'TEXTE' && (
            <div className="text-answer">
              <textarea
                value={answers[question.id]?.text || ''}
                onChange={(e) => handleAnswerChange(question.id, { text: e.target.value })}
                rows={8}
                placeholder="Votre réponse..."
                className="text-input"
              />
              {question.config?.guidelines && (
                <div className="guidelines">
                  <p><strong>Critères d'évaluation :</strong></p>
                  <ul>
                    {question.config.guidelines.map((guideline: string, idx: number) => (
                      <li key={idx}>{guideline}</li>
                    ))}
                  </ul>
                </div>
              )}
            </div>
          )}
        </div>
      ))}

      <div className="submit-section">
        <button
          onClick={() => submitMutation.mutate()}
          disabled={!allAnswered || submitMutation.isPending}
          className="btn-submit"
        >
          {submitMutation.isPending ? 'Envoi en cours...' : 'Soumettre l\'exercice'}
        </button>
        {!allAnswered && (
          <p className="warning">⚠️ Veuillez répondre à toutes les questions avant de soumettre.</p>
        )}
      </div>
    </div>
  );
}
```

---

## ✅ Checklist de développement

- [ ] Page "Mes exercices" avec liste des exercices assignés
- [ ] Page détail exercice avec description et questions
- [ ] Bouton "Commencer" qui appelle `/assignments/{id}/start`
- [ ] Formulaire de réponses selon le type de question (QCM, CASE_A_COCHER, TEXTE)
- [ ] Validation : toutes les questions doivent être répondues
- [ ] Bouton "Soumettre" qui appelle `/assignments/{id}/submit`
- [ ] Affichage du score automatique après soumission
- [ ] Page "Résultats" pour voir les détails d'une soumission (`/submissions/{id}`)
- [ ] Page "Progression" pour voir tous les exercices avec scores (`/profile/progression`)
- [ ] Gestion des erreurs (exercice non trouvé, accès refusé, etc.)

---

## 🎯 Points importants

1. **Sécurité** : Le backend vérifie que le stagiaire ne peut accéder qu'à SES exercices assignés
2. **Auto-scoring** : Les QCM et CASE_A_COCHER sont corrigés automatiquement
3. **Correction manuelle** : Les questions TEXTE nécessitent une correction par le formateur
4. **Statuts** : ASSIGNED → IN_PROGRESS → DONE
5. **Pas de bonnes réponses exposées** : Le backend ne renvoie jamais les bonnes réponses au stagiaire

---

Ce guide te permet de développer l'interface stagiaire complète pour voir et répondre aux exercices !

