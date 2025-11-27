# Statut des API - Création et gestion des exercices

## ✅ Endpoints déjà implémentés

### 1. Liste des exercices
**GET** `/api/formateurs/exercises`

**Query params :**
- `ccp` : Filtrer par code CCP
- `published` : Filtrer par statut de publication (true/false)

**Réponse :**
```json
{
  "data": [
    {
      "id": "uuid",
      "title": "Dossier patient incomplet – Mme X",
      "description": "...",
      "type": "CAS_PRATIQUE",
      "difficulty": 3,
      "estimatedDurationMinutes": 20,
      "ccpCode": "CCP1",
      "competences": ["..."],
      "isPublished": false,
      "createdAt": "2025-11-26 10:00:00"
    }
  ]
}
```

**Status :** ✅ **Implémenté** (ligne 38-81)

---

### 2. Créer un exercice (template + questions)
**POST** `/api/formateurs/exercises`

**Payload :**
```json
{
  "title": "Dossier patient incomplet – Mme X",
  "description": "Mme X doit être hospitalisée...",
  "type": "CAS_PRATIQUE",
  "difficulty": 3,
  "estimatedDurationMinutes": 20,
  "ccpCode": "CCP1",
  "competences": [
    "Vérifier la complétude d'un dossier",
    "Identifier les documents manquants"
  ],
  "isPublished": false,
  "questions": [
    {
      "type": "QCM",
      "prompt": "Quels documents manquent ?",
      "config": {
        "options": [
          { "value": "carte_identite", "label": "Carte d'identité" },
          { "value": "mutuelle", "label": "Attestation mutuelle" }
        ],
        "correctAnswers": ["mutuelle"]
      },
      "maxScore": 2.0
    }
  ]
}
```

**Réponse (201) :**
```json
{
  "id": "uuid-exercise-template"
}
```

**Status :** ✅ **Implémenté** (ligne 86-137)
- Crée le template
- Crée les questions (optionnel)
- Gère les erreurs de validation

---

### 3. Modifier un exercice
**PUT/PATCH** `/api/formateurs/exercises/{id}`

**Payload :** Même structure que POST (tous les champs optionnels)

**Réponse :**
```json
{
  "message": "Exercice mis à jour"
}
```

**Status :** ✅ **Implémenté** (ligne 142-219)
- Met à jour les champs du template
- Remplace les questions (supprime les anciennes, crée les nouvelles)
- Vérifie les permissions (seul le créateur ou admin peut modifier)

---

### 4. Publier un exercice
**POST** `/api/formateurs/exercises/{id}/publish`

**Réponse :**
```json
{
  "message": "Exercice publié"
}
```

**Status :** ✅ **Implémenté** (ligne 224-245)

---

### 5. Assigner un exercice à des stagiaires
**POST** `/api/formateurs/exercises/{id}/assign`

**Payload :**
```json
{
  "stagiaireIds": ["uuid-stagiaire-1", "uuid-stagiaire-2"],
  "dueAt": "2025-12-15T23:59:59Z" // optionnel
}
```

**Réponse (201) :**
```json
{
  "message": "Exercices assignés",
  "assignments": ["uuid-assignment-1", "uuid-assignment-2"]
}
```

**Status :** ✅ **Implémenté** (ligne 250-302)

---

### 6. Liste des copies rendues pour un exercice
**GET** `/api/formateurs/exercises/{id}/submissions`

**Réponse :**
```json
{
  "data": [
    {
      "id": "uuid-submission",
      "submittedAt": "2025-11-26 16:30:00",
      "autoScore": 8.5,
      "maxScore": 10.0,
      "finalScore": null,
      "stagiaire": {
        "id": "uuid",
        "email": "marie.stagiaire@fake.com",
        "nom": "Dubois",
        "prenom": "Marie"
      }
    }
  ]
}
```

**Status :** ✅ **Implémenté** (ligne 307-359)

---

### 7. Détail d'une copie rendue
**GET** `/api/formateurs/submissions/{id}`

**Réponse :** Voir guide `frontend-exercise-review-endpoints.md`

**Status :** ✅ **Implémenté** (ligne 364-438)

---

### 8. Corriger une copie
**POST** `/api/formateurs/submissions/{id}/review`

**Payload :**
```json
{
  "finalScore": 15.5,
  "trainerFeedback": "Très bon travail...",
  "answers": [
    {
      "answerId": "uuid-answer",
      "trainerComment": "Parfait !"
    }
  ]
}
```

**Status :** ✅ **Implémenté** (ligne 452-526)

---

### 3. Détail d'un exercice avec questions
**GET** `/api/formateurs/exercises/{id}`

**Réponse :**
```json
{
  "id": "uuid",
  "title": "Dossier patient incomplet – Mme X",
  "description": "...",
  "type": "CAS_PRATIQUE",
  "difficulty": 3,
  "estimatedDurationMinutes": 20,
  "ccpCode": "CCP1",
  "competences": ["..."],
  "isPublished": false,
  "createdAt": "2025-11-26 10:00:00",
  "updatedAt": "2025-11-26 10:00:00",
  "createdBy": {
    "id": "uuid",
    "email": "formateur@fake.com",
    "nom": "Formateur",
    "prenom": "Paul"
  },
  "questions": [
    {
      "id": "uuid-question",
      "position": 1,
      "type": "QCM",
      "prompt": "Quels documents manquent ?",
      "config": {
        "options": [...],
        "correctAnswers": [...]
      },
      "maxScore": 2.0
    }
  ],
  "questionsCount": 5
}
```

**Status :** ✅ **Implémenté** (ligne 139-189)

---

## 📊 Résumé

| Endpoint | Méthode | Status | Ligne |
|----------|---------|--------|-------|
| Liste exercices | GET `/api/formateurs/exercises` | ✅ | 38-81 |
| Créer exercice | POST `/api/formateurs/exercises` | ✅ | 86-137 |
| Détail exercice | GET `/api/formateurs/exercises/{id}` | ✅ | 139-189 |
| Modifier exercice | PUT/PATCH `/api/formateurs/exercises/{id}` | ✅ | 191-268 |
| Publier exercice | POST `/api/formateurs/exercises/{id}/publish` | ✅ | 270-291 |
| Assigner exercice | POST `/api/formateurs/exercises/{id}/assign` | ✅ | 296-348 |
| Liste copies | GET `/api/formateurs/exercises/{id}/submissions` | ✅ | 353-405 |
| Détail copie | GET `/api/formateurs/submissions/{id}` | ✅ | 410-484 |
| Corriger copie | POST `/api/formateurs/submissions/{id}/review` | ✅ | 498-572 |

---

## ✅ Tous les endpoints sont implémentés !

Tous les endpoints nécessaires pour créer, modifier, publier et gérer les exercices sont en place.

