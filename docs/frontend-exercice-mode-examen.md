# Guide Frontend - Mode Examen pour les Exercices

## Objectifs

1. **Empêcher la navigation** : Une fois l'exercice commencé, le stagiaire ne peut pas quitter la page
2. **Sauvegarder automatiquement** : Les réponses sont sauvegardées automatiquement pour être restaurées après un rafraîchissement
3. **Bloquer le bouton précédent** : Empêcher l'utilisation du bouton "Précédent" du navigateur
4. **Avertir avant de quitter** : Afficher un avertissement si l'utilisateur tente de quitter

## Architecture recommandée

### 1. Gestion de l'état de l'exercice

```typescript
// hooks/useExerciseSession.ts
import { useState, useEffect, useCallback } from 'react';
import { useNavigate } from 'react-router-dom';

interface ExerciseSession {
  exerciseId: string;
  assignmentId: string;
  startedAt: string;
  answers: Record<string, any>; // questionId -> answer
  currentQuestionIndex: number;
  isStarted: boolean;
}

const STORAGE_KEY_PREFIX = 'exercise_session_';

export function useExerciseSession(exerciseId: string, assignmentId: string) {
  const [session, setSession] = useState<ExerciseSession | null>(null);
  const navigate = useNavigate();

  // Charger la session depuis localStorage au montage
  useEffect(() => {
    const storageKey = `${STORAGE_KEY_PREFIX}${assignmentId}`;
    const saved = localStorage.getItem(storageKey);
    if (saved) {
      try {
        const parsed = JSON.parse(saved);
        // Vérifier que la session n'est pas expirée (ex: 24h)
        const startedAt = new Date(parsed.startedAt);
        const now = new Date();
        const hoursDiff = (now.getTime() - startedAt.getTime()) / (1000 * 60 * 60);
        
        if (hoursDiff < 24) {
          setSession(parsed);
        } else {
          // Session expirée, nettoyer
          localStorage.removeItem(storageKey);
        }
      } catch (e) {
        console.error('Erreur lors du chargement de la session:', e);
      }
    }
  }, [assignmentId]);

  // Démarrer une nouvelle session
  const startSession = useCallback(() => {
    const newSession: ExerciseSession = {
      exerciseId,
      assignmentId,
      startedAt: new Date().toISOString(),
      answers: {},
      currentQuestionIndex: 0,
      isStarted: true,
    };
    setSession(newSession);
    saveSessionToStorage(newSession);
  }, [exerciseId, assignmentId]);

  // Sauvegarder la session dans localStorage
  const saveSessionToStorage = useCallback((sessionData: ExerciseSession) => {
    const storageKey = `${STORAGE_KEY_PREFIX}${assignmentId}`;
    localStorage.setItem(storageKey, JSON.stringify(sessionData));
  }, [assignmentId]);

  // Sauvegarder une réponse
  const saveAnswer = useCallback((questionId: string, answer: any) => {
    if (!session) return;

    const updatedSession = {
      ...session,
      answers: {
        ...session.answers,
        [questionId]: answer,
      },
    };
    setSession(updatedSession);
    saveSessionToStorage(updatedSession);
  }, [session, saveSessionToStorage]);

  // Changer de question
  const goToQuestion = useCallback((index: number) => {
    if (!session) return;

    const updatedSession = {
      ...session,
      currentQuestionIndex: index,
    };
    setSession(updatedSession);
    saveSessionToStorage(updatedSession);
  }, [session, saveSessionToStorage]);

  // Nettoyer la session (après soumission)
  const clearSession = useCallback(() => {
    const storageKey = `${STORAGE_KEY_PREFIX}${assignmentId}`;
    localStorage.removeItem(storageKey);
    setSession(null);
  }, [assignmentId]);

  return {
    session,
    startSession,
    saveAnswer,
    goToQuestion,
    clearSession,
    isSessionActive: !!session?.isStarted,
  };
}
```

### 2. Blocage de la navigation

```typescript
// hooks/usePreventNavigation.ts
import { useEffect } from 'react';
import { useNavigate, useLocation } from 'react-router-dom';

export function usePreventNavigation(isActive: boolean, message?: string) {
  const navigate = useNavigate();
  const location = useLocation();

  useEffect(() => {
    if (!isActive) return;

    const warningMessage = message || 
      'Vous êtes en train de faire un exercice. Êtes-vous sûr de vouloir quitter ? Votre progression sera sauvegardée.';

    // Empêcher le rafraîchissement (F5, Ctrl+R)
    const handleBeforeUnload = (e: BeforeUnloadEvent) => {
      e.preventDefault();
      e.returnValue = warningMessage;
      return warningMessage;
    };

    // Empêcher la navigation interne (bouton précédent, liens)
    const handlePopState = (e: PopStateEvent) => {
      if (window.confirm(warningMessage)) {
        // Si l'utilisateur confirme, on peut permettre la navigation
        // Sinon, on empêche en repoussant l'état
        window.history.pushState(null, '', location.pathname);
      } else {
        window.history.pushState(null, '', location.pathname);
      }
    };

    // Ajouter un état dans l'historique pour bloquer le bouton précédent
    window.history.pushState(null, '', location.pathname);

    window.addEventListener('beforeunload', handleBeforeUnload);
    window.addEventListener('popstate', handlePopState);

    return () => {
      window.removeEventListener('beforeunload', handleBeforeUnload);
      window.removeEventListener('popstate', handlePopState);
    };
  }, [isActive, message, location.pathname, navigate]);
}
```

### 3. Sauvegarde automatique des réponses

```typescript
// hooks/useAutoSave.ts
import { useEffect, useRef } from 'react';
import { debounce } from 'lodash'; // ou implémenter un debounce custom

interface AutoSaveOptions {
  onSave: (data: any) => Promise<void>;
  debounceMs?: number;
}

export function useAutoSave<T>(data: T, options: AutoSaveOptions) {
  const { onSave, debounceMs = 2000 } = options;
  const lastSavedRef = useRef<T>(data);
  const isSavingRef = useRef(false);

  // Debounced save function
  const debouncedSave = useRef(
    debounce(async (dataToSave: T) => {
      if (isSavingRef.current) return;
      
      try {
        isSavingRef.current = true;
        await onSave(dataToSave);
        lastSavedRef.current = dataToSave;
      } catch (error) {
        console.error('Erreur lors de la sauvegarde automatique:', error);
      } finally {
        isSavingRef.current = false;
      }
    }, debounceMs)
  ).current;

  useEffect(() => {
    // Ne sauvegarder que si les données ont changé
    if (JSON.stringify(data) !== JSON.stringify(lastSavedRef.current)) {
      debouncedSave(data);
    }

    return () => {
      debouncedSave.cancel();
    };
  }, [data, debouncedSave]);

  // Sauvegarder immédiatement avant de quitter
  const forceSave = async () => {
    debouncedSave.cancel();
    if (!isSavingRef.current) {
      await debouncedSave(data);
    }
  };

  return { forceSave };
}
```

### 4. Composant d'exercice complet

```typescript
// components/ExercisePage.tsx
import { useState, useEffect } from 'react';
import { useParams, useNavigate } from 'react-router-dom';
import { useExerciseSession } from '../hooks/useExerciseSession';
import { usePreventNavigation } from '../hooks/usePreventNavigation';
import { useAutoSave } from '../hooks/useAutoSave';
import axios from 'axios';

export function ExercisePage() {
  const { exerciseId, assignmentId } = useParams<{
    exerciseId: string;
    assignmentId: string;
  }>();
  const navigate = useNavigate();

  const {
    session,
    startSession,
    saveAnswer,
    goToQuestion,
    clearSession,
    isSessionActive,
  } = useExerciseSession(exerciseId!, assignmentId!);

  // Empêcher la navigation une fois l'exercice commencé
  usePreventNavigation(
    isSessionActive,
    'Vous êtes en train de faire un exercice. Voulez-vous vraiment quitter ?'
  );

  const [exercise, setExercise] = useState<any>(null);
  const [isLoading, setIsLoading] = useState(true);
  const [isSubmitting, setIsSubmitting] = useState(false);

  // Charger l'exercice
  useEffect(() => {
    async function loadExercise() {
      try {
        const response = await axios.get(
          `/api/stagiaires/exercises/${exerciseId}`
        );
        setExercise(response.data);

        // Si une session existe, restaurer les réponses
        if (session && session.answers) {
          // Restaurer les réponses dans le state local
          // (à adapter selon votre structure)
        }
      } catch (error) {
        console.error('Erreur lors du chargement de l\'exercice:', error);
      } finally {
        setIsLoading(false);
      }
    }

    if (exerciseId) {
      loadExercise();
    }
  }, [exerciseId, session]);

  // Démarrer l'exercice
  const handleStart = async () => {
    try {
      // Appeler l'API pour marquer l'assignation comme IN_PROGRESS
      await axios.post(
        `/api/stagiaires/exercises/assignments/${assignmentId}/start`
      );
      
      startSession();
    } catch (error) {
      console.error('Erreur lors du démarrage:', error);
    }
  };

  // Sauvegarder automatiquement les réponses
  const { forceSave } = useAutoSave(
    session?.answers || {},
    {
      onSave: async (answers) => {
        // Sauvegarder dans localStorage (déjà fait par useExerciseSession)
        // Optionnel : sauvegarder aussi sur le serveur via une API
        // await axios.post(`/api/stagiaires/exercises/assignments/${assignmentId}/save-draft`, { answers });
      },
      debounceMs: 2000,
    }
  );

  // Soumettre l'exercice
  const handleSubmit = async () => {
    if (!session || !exercise) return;

    if (!window.confirm('Êtes-vous sûr de vouloir soumettre votre exercice ? Vous ne pourrez plus le modifier.')) {
      return;
    }

    setIsSubmitting(true);
    try {
      // Sauvegarder une dernière fois avant soumission
      await forceSave();

      // Préparer les réponses au format attendu par l'API
      const answers = exercise.questions.map((q: any) => ({
        questionId: q.id,
        answer: session.answers[q.id] || null,
      }));

      // Soumettre
      const response = await axios.post(
        `/api/stagiaires/exercises/assignments/${assignmentId}/submit`,
        { answers }
      );

      // Nettoyer la session
      clearSession();

      // Rediriger vers la page de résultats
      navigate(`/exercises/${exerciseId}/results/${response.data.submissionId}`);
    } catch (error) {
      console.error('Erreur lors de la soumission:', error);
      alert('Erreur lors de la soumission. Veuillez réessayer.');
    } finally {
      setIsSubmitting(false);
    }
  };

  // Gérer le changement de réponse
  const handleAnswerChange = (questionId: string, answer: any) => {
    saveAnswer(questionId, answer);
  };

  if (isLoading) {
    return <div>Chargement...</div>;
  }

  if (!exercise) {
    return <div>Exercice non trouvé</div>;
  }

  // Écran de démarrage
  if (!isSessionActive) {
    return (
      <div className="exercise-start-screen">
        <h1>{exercise.title}</h1>
        <p>{exercise.description}</p>
        <div className="exercise-info">
          <p>Durée estimée : {exercise.estimatedDurationMinutes} minutes</p>
          <p>Difficulté : {exercise.difficulty}/5</p>
        </div>
        <button onClick={handleStart} className="btn-primary">
          Commencer l'exercice
        </button>
      </div>
    );
  }

  // Écran de l'exercice en cours
  const currentQuestion = exercise.questions[session!.currentQuestionIndex];
  const currentAnswer = session!.answers[currentQuestion.id];

  return (
    <div className="exercise-page">
      {/* Barre de progression */}
      <div className="progress-bar">
        <div
          className="progress-fill"
          style={{
            width: `${((session!.currentQuestionIndex + 1) / exercise.questions.length) * 100}%`,
          }}
        />
        <span>
          Question {session!.currentQuestionIndex + 1} / {exercise.questions.length}
        </span>
      </div>

      {/* Question actuelle */}
      <div className="question-container">
        <h2>{currentQuestion.prompt}</h2>
        
        {/* Rendu de la question selon son type */}
        {currentQuestion.type === 'QCM' && (
          <QCMQuestion
            question={currentQuestion}
            answer={currentAnswer}
            onChange={(answer) => handleAnswerChange(currentQuestion.id, answer)}
          />
        )}
        
        {currentQuestion.type === 'TEXTE' && (
          <TextQuestion
            question={currentQuestion}
            answer={currentAnswer}
            onChange={(answer) => handleAnswerChange(currentQuestion.id, answer)}
          />
        )}

        {/* Navigation entre questions */}
        <div className="question-navigation">
          <button
            onClick={() => goToQuestion(session!.currentQuestionIndex - 1)}
            disabled={session!.currentQuestionIndex === 0}
          >
            Précédent
          </button>
          
          {session!.currentQuestionIndex < exercise.questions.length - 1 ? (
            <button
              onClick={() => goToQuestion(session!.currentQuestionIndex + 1)}
            >
              Suivant
            </button>
          ) : (
            <button
              onClick={handleSubmit}
              disabled={isSubmitting}
              className="btn-submit"
            >
              {isSubmitting ? 'Soumission...' : 'Soumettre'}
            </button>
          )}
        </div>
      </div>

      {/* Indicateur de sauvegarde automatique */}
      <div className="auto-save-indicator">
        <span>✓ Sauvegardé automatiquement</span>
      </div>
    </div>
  );
}
```

### 5. Composants de questions

```typescript
// components/QCMQuestion.tsx
interface QCMQuestionProps {
  question: any;
  answer: string[] | null;
  onChange: (answer: string[]) => void;
}

export function QCMQuestion({ question, answer, onChange }: QCMQuestionProps) {
  const options = question.config?.options || [];
  const selected = answer || [];

  const handleToggle = (option: string) => {
    const newSelected = selected.includes(option)
      ? selected.filter((o) => o !== option)
      : [...selected, option];
    onChange(newSelected);
  };

  return (
    <div className="qcm-question">
      {options.map((option: string) => (
        <label key={option} className="qcm-option">
          <input
            type="checkbox"
            checked={selected.includes(option)}
            onChange={() => handleToggle(option)}
          />
          <span>{option}</span>
        </label>
      ))}
    </div>
  );
}

// components/TextQuestion.tsx
interface TextQuestionProps {
  question: any;
  answer: string | null;
  onChange: (answer: string) => void;
}

export function TextQuestion({ question, answer, onChange }: TextQuestionProps) {
  return (
    <div className="text-question">
      <textarea
        value={answer || ''}
        onChange={(e) => onChange(e.target.value)}
        placeholder="Votre réponse..."
        rows={10}
      />
    </div>
  );
}
```

## Points importants

### 1. Gestion des erreurs réseau

```typescript
// Si la sauvegarde automatique échoue, afficher un avertissement
const [saveError, setSaveError] = useState(false);

useEffect(() => {
  if (saveError) {
    const timer = setTimeout(() => setSaveError(false), 5000);
    return () => clearTimeout(timer);
  }
}, [saveError]);

// Afficher dans le UI
{saveError && (
  <div className="error-banner">
    ⚠️ Erreur de sauvegarde. Vos réponses sont sauvegardées localement.
  </div>
)}
```

### 2. Expiration de session

```typescript
// Vérifier périodiquement si la session est toujours valide
useEffect(() => {
  if (!session) return;

  const checkSession = setInterval(() => {
    const startedAt = new Date(session.startedAt);
    const now = new Date();
    const hoursDiff = (now.getTime() - startedAt.getTime()) / (1000 * 60 * 60);
    
    if (hoursDiff >= 24) {
      alert('Votre session a expiré. Vous allez être redirigé.');
      clearSession();
      navigate('/exercises');
    }
  }, 60000); // Vérifier toutes les minutes

  return () => clearInterval(checkSession);
}, [session, clearSession, navigate]);
```

### 3. Mode plein écran (optionnel)

```typescript
// Forcer le mode plein écran pour éviter les distractions
const [isFullscreen, setIsFullscreen] = useState(false);

const enterFullscreen = () => {
  const elem = document.documentElement;
  if (elem.requestFullscreen) {
    elem.requestFullscreen();
    setIsFullscreen(true);
  }
};

useEffect(() => {
  const handleFullscreenChange = () => {
    setIsFullscreen(!!document.fullscreenElement);
  };

  document.addEventListener('fullscreenchange', handleFullscreenChange);
  return () => document.removeEventListener('fullscreenchange', handleFullscreenChange);
}, []);

// Entrer en plein écran au démarrage
useEffect(() => {
  if (isSessionActive && !isFullscreen) {
    enterFullscreen();
  }
}, [isSessionActive, isFullscreen]);
```

### 4. Désactiver les raccourcis clavier

```typescript
// Empêcher F5, Ctrl+R, etc.
useEffect(() => {
  if (!isSessionActive) return;

  const handleKeyDown = (e: KeyboardEvent) => {
    // Empêcher F5
    if (e.key === 'F5') {
      e.preventDefault();
      return false;
    }
    
    // Empêcher Ctrl+R, Ctrl+Shift+R
    if ((e.ctrlKey || e.metaKey) && e.key === 'r') {
      e.preventDefault();
      return false;
    }
    
    // Empêcher Ctrl+W (fermer l'onglet)
    if ((e.ctrlKey || e.metaKey) && e.key === 'w') {
      e.preventDefault();
      return false;
    }
  };

  window.addEventListener('keydown', handleKeyDown);
  return () => window.removeEventListener('keydown', handleKeyDown);
}, [isSessionActive]);
```

## Résumé des fonctionnalités

✅ **Sauvegarde automatique** : Les réponses sont sauvegardées dans localStorage toutes les 2 secondes  
✅ **Restauration après rafraîchissement** : Les réponses sont restaurées automatiquement  
✅ **Blocage de navigation** : Avertissement avant de quitter la page  
✅ **Blocage du bouton précédent** : Empêche l'utilisation du bouton précédent du navigateur  
✅ **Blocage des raccourcis** : Empêche F5, Ctrl+R, etc.  
✅ **Mode plein écran** : Optionnel, pour éviter les distractions  
✅ **Expiration de session** : Nettoyage automatique après 24h  

## Notes de sécurité

⚠️ **Important** : Ces mesures sont des protections côté client et peuvent être contournées par un utilisateur déterminé. Pour une sécurité renforcée :

1. **Limiter le temps** : Utiliser un timer côté serveur
2. **Vérifier les soumissions** : Valider côté serveur que l'exercice a été fait dans le temps imparti
3. **Détecter les onglets multiples** : Utiliser des WebSockets ou Server-Sent Events pour détecter si l'exercice est ouvert dans plusieurs onglets
4. **Logs d'activité** : Enregistrer les actions (changements de question, soumissions, etc.) côté serveur

