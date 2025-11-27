# Endpoint GET /api/formateurs/exercises/{id}/assignments

## Description

Cet endpoint permet de récupérer toutes les assignations d'un exercice donné, avec leurs statistiques et informations détaillées.

## Route

```
GET /api/formateurs/exercises/{id}/assignments
```

## Authentification

- **Rôle requis** : `ROLE_FORMATEUR`
- **Autorisation** : Seul le créateur de l'exercice (ou un admin) peut accéder aux assignations

## Paramètres

- `id` (path) : UUID de l'exercice (ExerciseTemplate)

## Réponse

### Succès (200)

```json
{
  "data": [
    {
      "id": "uuid-de-l-assignation",
      "status": "ASSIGNED|IN_PROGRESS|COMPLETED",
      "createdAt": "2024-01-15 10:30:00",
      "dueAt": "2024-01-20 23:59:59",
      "stagiaire": {
        "id": "uuid-stagiaire",
        "email": "stagiaire@example.com",
        "nom": "Dupont",
        "prenom": "Jean"
      },
      "assignedBy": {
        "id": "uuid-formateur",
        "email": "formateur@example.com",
        "nom": "Martin",
        "prenom": "Paul"
      },
      "submissionsCount": 1,
      "hasSubmission": true,
      "lastSubmission": {
        "id": "uuid-submission",
        "submittedAt": "2024-01-18 14:20:00",
        "autoScore": 8.5,
        "maxScore": 10.0,
        "finalScore": 9.0,
        "isReviewed": true
      }
    }
  ],
  "statistics": {
    "totalAssignments": 15,
    "totalSubmissions": 12,
    "completionRate": 80.0,
    "statusCounts": {
      "ASSIGNED": 3,
      "IN_PROGRESS": 5,
      "COMPLETED": 7
    }
  }
}
```

### Erreurs

#### 401 - Non authentifié
```json
{
  "error": "Utilisateur non authentifié"
}
```

#### 403 - Accès refusé
```json
{
  "error": "Accès refusé"
}
```

#### 404 - Exercice non trouvé
```json
{
  "error": "Exercice non trouvé"
}
```

## Structure des données

### Assignment (dans `data[]`)

| Champ | Type | Description |
|-------|------|-------------|
| `id` | string (UUID) | Identifiant unique de l'assignation |
| `status` | string | Statut de l'assignation : `ASSIGNED`, `IN_PROGRESS`, `COMPLETED` |
| `createdAt` | string | Date de création (format: `Y-m-d H:i:s`) |
| `dueAt` | string \| null | Date limite de rendu (format: `Y-m-d H:i:s`) ou `null` |
| `stagiaire` | object \| null | Informations du stagiaire assigné |
| `assignedBy` | object | Informations du formateur qui a assigné |
| `submissionsCount` | number | Nombre de copies rendues pour cette assignation |
| `hasSubmission` | boolean | `true` si au moins une copie a été rendue |
| `lastSubmission` | object \| undefined | Informations de la dernière copie rendue (si elle existe) |

### Stagiaire / AssignedBy

| Champ | Type | Description |
|-------|------|-------------|
| `id` | string (UUID) | Identifiant unique |
| `email` | string | Email |
| `nom` | string | Nom de famille |
| `prenom` | string | Prénom |

### LastSubmission

| Champ | Type | Description |
|-------|------|-------------|
| `id` | string (UUID) | Identifiant de la submission |
| `submittedAt` | string | Date de soumission (format: `Y-m-d H:i:s`) |
| `autoScore` | number | Score automatique calculé |
| `maxScore` | number | Score maximum possible |
| `finalScore` | number \| null | Score final après correction manuelle (null si non corrigé) |
| `isReviewed` | boolean | `true` si la copie a été corrigée manuellement |

### Statistics

| Champ | Type | Description |
|-------|------|-------------|
| `totalAssignments` | number | Nombre total d'assignations pour cet exercice |
| `totalSubmissions` | number | Nombre total de copies rendues |
| `completionRate` | number | Taux de complétion en pourcentage (0-100) |
| `statusCounts` | object | Nombre d'assignations par statut |

## Exemples d'utilisation

### Avec Axios

```typescript
import axios from 'axios';

async function getExerciseAssignments(exerciseId: string) {
  try {
    const response = await axios.get(
      `/api/formateurs/exercises/${exerciseId}/assignments`
    );
    return response.data;
  } catch (error) {
    if (axios.isAxiosError(error)) {
      if (error.response?.status === 404) {
        console.error('Exercice non trouvé');
      } else if (error.response?.status === 403) {
        console.error('Accès refusé');
      }
    }
    throw error;
  }
}
```

### Avec React Query

```typescript
import { useQuery } from '@tanstack/react-query';
import axios from 'axios';

interface Assignment {
  id: string;
  status: 'ASSIGNED' | 'IN_PROGRESS' | 'COMPLETED';
  createdAt: string;
  dueAt: string | null;
  stagiaire: {
    id: string;
    email: string;
    nom: string;
    prenom: string;
  } | null;
  assignedBy: {
    id: string;
    email: string;
    nom: string;
    prenom: string;
  };
  submissionsCount: number;
  hasSubmission: boolean;
  lastSubmission?: {
    id: string;
    submittedAt: string;
    autoScore: number;
    maxScore: number;
    finalScore: number | null;
    isReviewed: boolean;
  };
}

interface AssignmentsResponse {
  data: Assignment[];
  statistics: {
    totalAssignments: number;
    totalSubmissions: number;
    completionRate: number;
    statusCounts: Record<string, number>;
  };
}

export function useExerciseAssignments(exerciseId: string) {
  return useQuery<AssignmentsResponse>({
    queryKey: ['exercise-assignments', exerciseId],
    queryFn: async () => {
      const response = await axios.get(
        `/api/formateurs/exercises/${exerciseId}/assignments`
      );
      return response.data;
    },
    enabled: !!exerciseId,
  });
}

// Utilisation dans un composant
function ExerciseAssignmentsList({ exerciseId }: { exerciseId: string }) {
  const { data, isLoading, error } = useExerciseAssignments(exerciseId);

  if (isLoading) return <div>Chargement...</div>;
  if (error) return <div>Erreur: {error.message}</div>;
  if (!data) return null;

  return (
    <div>
      <h2>Assignations ({data.statistics.totalAssignments})</h2>
      <p>
        Taux de complétion: {data.statistics.completionRate}% (
        {data.statistics.totalSubmissions} / {data.statistics.totalAssignments})
      </p>

      <table>
        <thead>
          <tr>
            <th>Stagiaire</th>
            <th>Statut</th>
            <th>Date limite</th>
            <th>Copies rendues</th>
            <th>Dernière copie</th>
            <th>Score</th>
          </tr>
        </thead>
        <tbody>
          {data.data.map((assignment) => (
            <tr key={assignment.id}>
              <td>
                {assignment.stagiaire
                  ? `${assignment.stagiaire.prenom} ${assignment.stagiaire.nom}`
                  : 'Non assigné'}
              </td>
              <td>{assignment.status}</td>
              <td>
                {assignment.dueAt
                  ? new Date(assignment.dueAt).toLocaleDateString()
                  : 'Aucune'}
              </td>
              <td>{assignment.submissionsCount}</td>
              <td>
                {assignment.lastSubmission
                  ? new Date(
                      assignment.lastSubmission.submittedAt
                    ).toLocaleDateString()
                  : 'Aucune'}
              </td>
              <td>
                {assignment.lastSubmission ? (
                  <>
                    {assignment.lastSubmission.finalScore !== null
                      ? assignment.lastSubmission.finalScore
                      : assignment.lastSubmission.autoScore}
                    / {assignment.lastSubmission.maxScore}
                    {assignment.lastSubmission.isReviewed && ' ✓'}
                  </>
                ) : (
                  '-'
                )}
              </td>
            </tr>
          ))}
        </tbody>
      </table>
    </div>
  );
}
```

## Notes importantes

1. **Tri** : Les assignations sont triées par date de création décroissante (plus récentes en premier)

2. **Statut des assignations** :
   - `ASSIGNED` : Assignation créée, pas encore commencée
   - `IN_PROGRESS` : Le stagiaire a commencé l'exercice
   - `COMPLETED` : L'exercice est terminé

3. **Submissions** : Une assignation peut avoir plusieurs submissions (si le stagiaire peut refaire l'exercice). Seule la dernière est retournée dans `lastSubmission`.

4. **Taux de complétion** : Calculé comme `(totalSubmissions / totalAssignments) * 100`

5. **Sécurité** : Seul le créateur de l'exercice (ou un admin) peut voir les assignations. Les autres formateurs recevront une erreur 403.

