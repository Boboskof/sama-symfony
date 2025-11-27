# Guide Frontend - Filtres des Documents

## Endpoints disponibles

### 1. Liste des documents d'un patient
```
GET /api/documents/patient/{patientId}
```

### 2. Liste de tous les documents
```
GET /api/documents
```

### 3. Archiver un document
```
POST /api/documents/{id}/archive
```

### 4. Restaurer un document archivé
```
POST /api/documents/{id}/restore
```

## Paramètres de filtrage

Tous les paramètres sont optionnels et peuvent être combinés :

| Paramètre | Type | Description | Exemple |
|-----------|------|-------------|---------|
| `type` | string | Type de document (AUTRE, CARTE_IDENTITE, CARTE_VITALE, etc.) | `?type=CARTE_VITALE` |
| `date_from` | string (YYYY-MM-DD) | Date de début (incluse) | `?date_from=2024-01-01` |
| `date_to` | string (YYYY-MM-DD) | Date de fin (incluse, toute la journée) | `?date_to=2024-12-31` |
| `archived` | boolean/string | Filtrer par statut d'archivage | `?archived=false` ou `?archived=true` |
| `search` | string | Recherche dans les noms de fichiers | `?search=ordonnance` |
| `page` | number | Numéro de page (défaut: 1) | `?page=2` |
| `per_page` | number | Nombre d'éléments par page (défaut: 25, max: 100) | `?per_page=50` |

## Format de réponse

```json
{
  "data": [
    {
      "id": "uuid",
      "originalName": "Nom du document",
      "fileName": "fichier_normalise.pdf",
      "type": "CARTE_VITALE",
      "uploadedAt": "2024-01-15T10:30:00+00:00",
      "archivedAt": null,
      "is_archived": false,
      "size": 1024000,
      "mimeType": "application/pdf"
    }
  ],
  "pagination": {
    "current_page": 1,
    "per_page": 25,
    "total": 150,
    "total_pages": 6
  },
  "filters": {
    "type": "CARTE_VITALE",
    "date_from": "2024-01-01",
    "date_to": "2024-12-31",
    "archived": false,
    "search": "ordonnance"
  }
}
```

## Exemples d'utilisation

### Exemple 1 : Filtrer par type de document

```typescript
// Avec axios
const response = await axios.get('/api/documents/patient/patient-id', {
  params: {
    type: 'CARTE_VITALE',
    page: 1,
    per_page: 25
  }
});
```

### Exemple 2 : Filtrer par période

```typescript
const response = await axios.get('/api/documents', {
  params: {
    date_from: '2024-01-01',
    date_to: '2024-12-31',
    archived: false
  }
});
```

### Exemple 3 : Recherche textuelle

```typescript
const response = await axios.get('/api/documents/patient/patient-id', {
  params: {
    search: 'ordonnance',
    page: 1
  }
});
```

### Exemple 4 : Filtrer les documents archivés

```typescript
// Documents archivés uniquement
const archived = await axios.get('/api/documents', {
  params: {
    archived: true
  }
});

// Documents non archivés uniquement
const active = await axios.get('/api/documents', {
  params: {
    archived: false
  }
});
```

### Exemple 5 : Combinaison de filtres

```typescript
const response = await axios.get('/api/documents/patient/patient-id', {
  params: {
    type: 'CARTE_IDENTITE',
    date_from: '2024-01-01',
    date_to: '2024-12-31',
    archived: false,
    search: 'passeport',
    page: 1,
    per_page: 50
  }
});
```

## Hook React avec React Query

```typescript
import { useQuery } from '@tanstack/react-query';
import axios from 'axios';

interface DocumentFilters {
  type?: string;
  date_from?: string; // Format: YYYY-MM-DD
  date_to?: string;   // Format: YYYY-MM-DD
  archived?: boolean;
  search?: string;
  page?: number;
  per_page?: number;
}

interface DocumentListResponse {
  data: Document[];
  pagination: {
    current_page: number;
    per_page: number;
    total: number;
    total_pages: number;
  };
  filters: DocumentFilters;
}

export function useDocuments(
  patientId?: string,
  filters: DocumentFilters = {}
) {
  const endpoint = patientId 
    ? `/api/documents/patient/${patientId}`
    : '/api/documents';

  return useQuery<DocumentListResponse>({
    queryKey: ['documents', patientId, filters],
    queryFn: async () => {
      const response = await axios.get(endpoint, {
        params: filters
      });
      return response.data;
    }
  });
}

// Utilisation
function DocumentsList({ patientId }: { patientId?: string }) {
  const [filters, setFilters] = useState<DocumentFilters>({
    archived: false,
    page: 1,
    per_page: 25
  });

  const { data, isLoading, error } = useDocuments(patientId, filters);

  if (isLoading) return <div>Chargement...</div>;
  if (error) return <div>Erreur: {error.message}</div>;

  return (
    <div>
      {/* Filtres */}
      <select 
        value={filters.type || ''} 
        onChange={(e) => setFilters({ ...filters, type: e.target.value || undefined })}
      >
        <option value="">Tous les types</option>
        <option value="CARTE_VITALE">Carte Vitale</option>
        <option value="CARTE_IDENTITE">Carte d'identité</option>
        {/* ... autres types */}
      </select>

      <input
        type="date"
        value={filters.date_from || ''}
        onChange={(e) => setFilters({ ...filters, date_from: e.target.value || undefined })}
        placeholder="Date de début"
      />

      <input
        type="date"
        value={filters.date_to || ''}
        onChange={(e) => setFilters({ ...filters, date_to: e.target.value || undefined })}
        placeholder="Date de fin"
      />

      <input
        type="text"
        value={filters.search || ''}
        onChange={(e) => setFilters({ ...filters, search: e.target.value || undefined })}
        placeholder="Rechercher..."
      />

      <label>
        <input
          type="checkbox"
          checked={filters.archived === true}
          onChange={(e) => setFilters({ 
            ...filters, 
            archived: e.target.checked ? true : undefined 
          })}
        />
        Afficher les archivés
      </label>

      {/* Liste des documents */}
      {data?.data.map((doc) => (
        <div key={doc.id}>
          <h3>{doc.originalName}</h3>
          <p>Type: {doc.type}</p>
          <p>Date: {new Date(doc.uploadedAt).toLocaleDateString()}</p>
        </div>
      ))}

      {/* Pagination */}
      {data?.pagination && (
        <div>
          <button
            disabled={data.pagination.current_page === 1}
            onClick={() => setFilters({ ...filters, page: (filters.page || 1) - 1 })}
          >
            Précédent
          </button>
          <span>
            Page {data.pagination.current_page} sur {data.pagination.total_pages}
          </span>
          <button
            disabled={data.pagination.current_page >= data.pagination.total_pages}
            onClick={() => setFilters({ ...filters, page: (filters.page || 1) + 1 })}
          >
            Suivant
          </button>
        </div>
      )}
    </div>
  );
}
```

## Notes importantes

### Format des dates
- **Format attendu** : `YYYY-MM-DD` (ex: `2024-01-15`)
- **Comportement** :
  - `date_from` : inclut toute la journée à partir de 00:00:00
  - `date_to` : inclut toute la journée jusqu'à 23:59:59

### Paramètre `archived`
Le backend accepte plusieurs formats :
- `true` / `false` (booléen)
- `"true"` / `"false"` (string)
- `"1"` / `"0"` (string)
- `"yes"` / `"on"` (string)

**Recommandation** : Utiliser des booléens JavaScript (`true`/`false`) ou des strings `"true"`/`"false"`.

### Paramètre `type`
Les valeurs possibles dépendent des enums `TypeDocument` et `TypeDocumentMedical` :
- `AUTRE`
- `CARTE_IDENTITE`
- `CARTE_VITALE`
- `CARTE_MUTUELLE`
- `ORDONNANCE`
- `FSE`
- `RADIOGRAPHIE`
- `CONTACTS_URGENCE`
- Et autres types médicaux...

### Recherche textuelle
La recherche se fait dans :
- `originalName` (nom original du fichier)
- `fileName` (nom normalisé du fichier)

La recherche est **insensible à la casse** et utilise `LIKE` avec `%search%`.

### Pagination
- **Page par défaut** : 1
- **Par page par défaut** : 25
- **Maximum par page** : 100
- Les paramètres `page` et `per_page` sont toujours disponibles dans la réponse `pagination`

## Gestion des erreurs

```typescript
try {
  const response = await axios.get('/api/documents', { params: filters });
  // Traiter la réponse
} catch (error) {
  if (axios.isAxiosError(error)) {
    if (error.response?.status === 404) {
      console.error('Patient non trouvé');
    } else if (error.response?.status === 400) {
      console.error('Paramètres invalides:', error.response.data);
    } else {
      console.error('Erreur serveur:', error.response?.data);
    }
  }
}
```

## Exemple complet avec debounce pour la recherche

```typescript
import { useState, useEffect, useMemo } from 'react';
import { useQuery } from '@tanstack/react-query';
import axios from 'axios';

function useDebounce<T>(value: T, delay: number): T {
  const [debouncedValue, setDebouncedValue] = useState<T>(value);

  useEffect(() => {
    const handler = setTimeout(() => {
      setDebouncedValue(value);
    }, delay);

    return () => {
      clearTimeout(handler);
    };
  }, [value, delay]);

  return debouncedValue;
}

export function useDocumentsWithDebounce(
  patientId?: string,
  filters: DocumentFilters = {}
) {
  const debouncedSearch = useDebounce(filters.search, 500);
  const debouncedFilters = useMemo(() => ({
    ...filters,
    search: debouncedSearch
  }), [filters, debouncedSearch]);

  return useDocuments(patientId, debouncedFilters);
}
```

## Archivage et restauration

### Archiver un document

```typescript
// Archiver un document
const archiveDocument = async (documentId: string) => {
  try {
    const response = await axios.post(`/api/documents/${documentId}/archive`);
    return response.data;
  } catch (error) {
    console.error('Erreur lors de l\'archivage:', error);
    throw error;
  }
};
```

### Restaurer un document archivé

```typescript
// Restaurer un document archivé
const restoreDocument = async (documentId: string) => {
  try {
    const response = await axios.post(`/api/documents/${documentId}/restore`);
    return response.data;
  } catch (error) {
    console.error('Erreur lors de la restauration:', error);
    throw error;
  }
};
```

### Exemple avec React Query

```typescript
import { useMutation, useQueryClient } from '@tanstack/react-query';
import axios from 'axios';

export function useArchiveDocument() {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: async (documentId: string) => {
      const response = await axios.post(`/api/documents/${documentId}/archive`);
      return response.data;
    },
    onSuccess: () => {
      // Invalider les requêtes de documents pour rafraîchir la liste
      queryClient.invalidateQueries({ queryKey: ['documents'] });
    }
  });
}

export function useRestoreDocument() {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: async (documentId: string) => {
      const response = await axios.post(`/api/documents/${documentId}/restore`);
      return response.data;
    },
    onSuccess: () => {
      // Invalider les requêtes de documents pour rafraîchir la liste
      queryClient.invalidateQueries({ queryKey: ['documents'] });
    }
  });
}

// Utilisation dans un composant
function DocumentActions({ document }: { document: Document }) {
  const archiveMutation = useArchiveDocument();
  const restoreMutation = useRestoreDocument();

  const handleArchive = () => {
    archiveMutation.mutate(document.id);
  };

  const handleRestore = () => {
    restoreMutation.mutate(document.id);
  };

  return (
    <div>
      {document.is_archived ? (
        <button 
          onClick={handleRestore}
          disabled={restoreMutation.isPending}
        >
          {restoreMutation.isPending ? 'Restauration...' : 'Restaurer'}
        </button>
      ) : (
        <button 
          onClick={handleArchive}
          disabled={archiveMutation.isPending}
        >
          {archiveMutation.isPending ? 'Archivage...' : 'Archiver'}
        </button>
      )}
    </div>
  );
}
```

### Comportement de l'archivage

- **Document archivé** : `archivedAt` contient une date, `is_archived` est `true`
- **Document non archivé** : `archivedAt` est `null`, `is_archived` est `false`
- **Par défaut** : Les listes de documents n'affichent que les documents non archivés (sauf si `archived=true` est spécifié)
- **Quotas** : Les documents archivés ne comptent pas dans les quotas de stockage

## Types TypeScript

```typescript
interface Document {
  id: string;
  originalName: string;
  fileName: string;
  type: string;
  uploadedAt: string;
  archivedAt: string | null;
  is_archived: boolean;
  size: number;
  mimeType: string;
  patient?: {
    id: string;
    nom: string;
    prenom: string;
  };
  uploadedBy?: {
    id: string;
    email: string;
    nom: string;
    prenom: string;
  };
}

interface DocumentFilters {
  type?: string;
  date_from?: string;
  date_to?: string;
  archived?: boolean;
  search?: string;
  page?: number;
  per_page?: number;
}

interface DocumentListResponse {
  data: Document[];
  pagination: {
    current_page: number;
    per_page: number;
    total: number;
    total_pages: number;
  };
  filters: DocumentFilters;
  statistics?: {
    total_documents: number;
    total_size: number;
    archived_count: number;
    active_count: number;
    by_type: Record<string, number>;
  };
  quota?: {
    total_size: number;
    max_quota: number;
    remaining_quota: number;
    percentage_used: number;
  };
}
```

