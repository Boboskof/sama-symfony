# Guide Formateur - Exemple d'exercice complet

## 📋 Exercice de référence : "Dossier patient incomplet (Mme TEST_EXO1)"

Ce guide te montre comment créer un exercice complet avec 4 questions de types différents.

---

## 1️⃣ Créer le modèle d'exercice (ExerciseTemplate)

### Étape 1 : Accéder au formulaire de création

1. Connecte-toi en tant que **formateur**
2. Va dans **"Formateur"** → **"Exercices"** → **"Nouveau exercice"**

### Étape 2 : Remplir le formulaire

#### **Titre**
```
EXO 1 – Dossier patient incomplet (Mme TEST_EXO1)
```

#### **Description / Énoncé**
```
Mme TEST_EXO1, née le 12/06/1980, doit être hospitalisée pour une coloscopie programmée le 14/03.

Elle s'est présentée au bureau des admissions pour préparer son dossier.

Dans le logiciel, tu constates que les documents suivants ont été ajoutés à son dossier :
– Carte Vitale
– Justificatif de domicile

Tu dois vérifier si son dossier administratif est complet et, si besoin, identifier ce qu'il manque et expliquer la situation à la patiente.
```

#### **Type**
```
CAS_PRATIQUE
```

#### **Difficulté**
```
2 (sur 5)
```

#### **Durée estimée**
```
15 minutes
```

#### **CCP Code**
```
CCP1
```

#### **Compétences** (format JSON ou texte)
```json
[
  "CCP1 – Accueil du patient et activités administratives courantes",
  "Vérifier la complétude d'un dossier administratif",
  "Identifier les pièces justificatives manquantes",
  "Informer le patient de façon claire et professionnelle"
]
```

#### **Statut de publication**
- ❌ **Non publié** (brouillon) pour l'instant

### Étape 3 : Sauvegarder

Clique sur **"Enregistrer"** ou **"Créer l'exercice"**.

✅ Le template est créé (sans questions pour l'instant).

---

## 2️⃣ Ajouter les 4 questions

### 🧩 Question 1 : QCM Multiple (documents manquants)

#### **Type de question**
```
QCM (ou CASE_A_COCHER selon ton enum)
```

#### **Intitulé / Prompt**
```
Q1 – D'après la situation et les règles de préparation d'une hospitalisation programmée, quels justificatifs manquent dans le dossier de Mme TEST_EXO1 ?
```

#### **Position**
```
1
```

#### **Score maximum**
```
4 points
```

#### **Configuration JSON** (champ `config`)
```json
{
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
}
```

**Explication du scoring :**
- ✅ +2 points par bonne réponse cochée
- ❌ -1 point par mauvaise réponse cochée
- Minimum : 0 points

**Bonnes réponses :**
- ✅ Pièce d'identité
- ✅ Attestation de mutuelle

**Réponses incorrectes (ne pas cocher) :**
- ❌ RIB
- ❌ Carte Vitale (déjà présente)
- ❌ Justificatif de domicile (déjà présent)

---

### 🧩 Question 2 : QCM Simple (dossier complet ?)

#### **Type de question**
```
QCM
```

#### **Intitulé / Prompt**
```
Q2 – Avec les documents actuellement présents (Carte Vitale + justificatif de domicile), peut-on considérer que le dossier administratif de Mme TEST_EXO1 est complet pour programmer son hospitalisation ?
```

#### **Position**
```
2
```

#### **Score maximum**
```
2 points
```

#### **Configuration JSON**
```json
{
  "options": [
    "Oui, le dossier est complet",
    "Non, il manque des justificatifs"
  ],
  "correctAnswers": [
    "Non, il manque des justificatifs"
  ],
  "scoring": {
    "mode": "all_or_nothing",
    "points_if_correct": 2,
    "points_if_wrong": 0
  }
}
```

**Explication du scoring :**
- ✅ 2 points si réponse correcte
- ❌ 0 point si réponse incorrecte

**Bonne réponse :**
- ✅ "Non, il manque des justificatifs"

---

### 🧩 Question 3 : QCM Simple (attitude professionnelle)

#### **Type de question**
```
QCM
```

#### **Intitulé / Prompt**
```
Q3 – Quelle est l'attitude la plus adaptée face à Mme TEST_EXO1 lorsque tu constates que des justificatifs manquent ?
```

#### **Position**
```
3
```

#### **Score maximum**
```
2 points
```

#### **Configuration JSON**
```json
{
  "options": [
    "Lui dire qu'elle a \"mal fait les choses\" et qu'elle doit revenir quand son dossier sera complet.",
    "Lui expliquer calmement quels documents manquent, pourquoi ils sont nécessaires, et lui proposer des solutions pour les fournir.",
    "Ne rien dire et laisser le service d'hospitalisation gérer la situation plus tard.",
    "Annuler directement son hospitalisation sans la prévenir."
  ],
  "correctAnswers": [
    "Lui expliquer calmement quels documents manquent, pourquoi ils sont nécessaires, et lui proposer des solutions pour les fournir."
  ],
  "scoring": {
    "mode": "all_or_nothing",
    "points_if_correct": 2,
    "points_if_wrong": 0
  }
}
```

**Explication du scoring :**
- ✅ 2 points si bonne attitude choisie
- ❌ 0 point sinon

**Bonne réponse :**
- ✅ Option 2 : "Lui expliquer calmement..."

---

### 🧩 Question 4 : Texte libre (formulation à l'oral)

#### **Type de question**
```
TEXTE
```

#### **Intitulé / Prompt**
```
Q4 – Propose une formulation que tu utiliserais pour expliquer à Mme TEST_EXO1 quels documents manquent, pourquoi ils sont nécessaires et comment elle peut les fournir (par exemple au guichet ou par mail).

Tu dois rester professionnelle, rassurante et claire.
```

#### **Position**
```
4
```

#### **Score maximum**
```
6 points
```

#### **Configuration JSON**
```json
{
  "scoring": {
    "mode": "manual",
    "max_score": 6
  },
  "guidelines": [
    "Mentionner les documents manquants (2 pts)",
    "Expliquer la raison (dossier administratif, prise en charge) (2 pts)",
    "Rester polie, rassurante et claire (2 pts)"
  ]
}
```

**Explication du scoring :**
- ⚠️ **Correction manuelle** par le formateur
- `autoScore = 0` (pas d'auto-correction possible pour du texte libre)
- Le formateur remplira `finalScore` après lecture

**Critères d'évaluation :**
- ✅ 2 pts → Infos complètes (docs manquants bien cités)
- ✅ 2 pts → Ton / politesse / formulation professionnelle
- ✅ 2 pts → Clarté (explications simples)

---

## 3️⃣ Résumé des scores

| Question | Type | Score max | Auto-scoring |
|----------|------|-----------|--------------|
| Q1 | QCM Multiple | 4 pts | ✅ Oui |
| Q2 | QCM Simple | 2 pts | ✅ Oui |
| Q3 | QCM Simple | 2 pts | ✅ Oui |
| Q4 | Texte libre | 6 pts | ❌ Non (manuel) |
| **TOTAL** | | **14 pts** | |

### Calcul de la note finale

**Option 1 : Sur 20**
```
Note finale = (score / 14) * 20
```

**Option 2 : Sur 14**
```
Note finale = score / 14
```

**Exemple :**
- Stagiaire obtient 12/14
- Note sur 20 : (12/14) * 20 = **17.14/20**

---

## 4️⃣ Publier et assigner l'exercice

### Étape 1 : Enregistrer les questions

1. Après avoir ajouté les 4 questions, clique sur **"Enregistrer"**
2. Vérifie que toutes les questions sont bien présentes

### Étape 2 : Publier l'exercice

1. Dans la liste des exercices, trouve **"EXO 1 – Dossier patient incomplet"**
2. Clique sur le bouton **"Publier"** (ou coche "Publier" dans l'édition)
3. L'exercice devient visible et assignable

### Étape 3 : Assigner aux stagiaires

1. Clique sur **"Assigner"** (ou **"Assigner l'exercice"**)
2. Sélectionne un ou plusieurs stagiaires :
   ```
   ☑ Marie Dubois
   ☑ Pierre Martin
   ☐ Sophie Leroy
   ```
3. Optionnel : Ajoute une **date limite** (ex: `2025-12-15`)
4. Clique sur **"Assigner"**

✅ Les stagiaires recevront une notification et verront l'exercice dans **"Mes exercices"**.

---

## 5️⃣ Côté stagiaire - Workflow

### Ce que voit le stagiaire

1. **Accès** : "Mes exercices" → "EXO 1 – Dossier patient incomplet"
2. **Lecture** : Description du cas + 4 questions
3. **Réponses** :
   - Q1 : Cocher plusieurs cases (QCM multiple)
   - Q2 : Choisir une option (Oui/Non)
   - Q3 : Choisir une attitude
   - Q4 : Rédiger un texte libre
4. **Soumission** : Clique sur "Soumettre l'exercice"

### Ce qui se passe côté backend

1. **Auto-scoring** pour Q1, Q2, Q3 :
   - Q1 : Calcul selon les bonnes/mauvaises réponses cochées
   - Q2 : 2 pts si correct, 0 sinon
   - Q3 : 2 pts si correct, 0 sinon
   - Q4 : `autoScore = 0` (attente correction manuelle)

2. **Score automatique total** : Exemple `8/14` (si Q1=4, Q2=2, Q3=2, Q4=0)

3. **Soumission créée** avec :
   - `autoScore` : 8.0
   - `maxScore` : 14.0
   - `finalScore` : null (en attente de correction)

---

## 6️⃣ Côté formateur - Correction

### Étape 1 : Voir les copies rendues

1. Va dans **"Exercices"** → **"EXO 1"** → **"Copies rendues"**
2. Tu vois la liste des stagiaires qui ont rendu :
   ```
   Marie Dubois - 8/14 (auto) - Non corrigé
   Pierre Martin - 6/14 (auto) - Non corrigé
   ```

### Étape 2 : Corriger une copie

1. Clique sur **"Voir la copie"** de Marie Dubois
2. Tu vois :
   - **Q1** : Réponses cochées + score auto (4/4) ✅
   - **Q2** : Réponse choisie + score auto (2/2) ✅
   - **Q3** : Réponse choisie + score auto (2/2) ✅
   - **Q4** : Texte libre + score auto (0/6) ⚠️

3. **Corriger Q4** :
   - Lis la réponse du stagiaire
   - Évalue selon les critères (infos complètes, ton, clarté)
   - Attribue un score (ex: 5/6)
   - Ajoute un commentaire si besoin

4. **Finaliser la correction** :
   - Score final : 8 + 5 = **13/14**
   - Feedback global : "Très bon travail, bonne identification des documents manquants. Attention à la formulation de Q4, manque de précision sur les modalités de transmission."
   - Clique sur **"Enregistrer la correction"**

### Étape 3 : Le stagiaire voit sa note

Le stagiaire peut maintenant voir :
- Score final : **13/14** (ou **18.57/20**)
- Commentaires par question
- Feedback global du formateur

---

## ⚙️ Support backend des modes de scoring

Le backend supporte maintenant **3 modes de scoring** :

1. **`all_or_nothing`** : Score max si toutes les bonnes réponses ET aucune mauvaise, sinon 0 (ou `points_if_wrong`)
2. **`per_option`** : Points par bonne réponse (`points_per_good`), pénalité par mauvaise (`points_per_bad`), avec minimum (`min_score`)
3. **`default`** (ou non spécifié) : Score proportionnel (compatibilité avec l'ancien système)

Le service `ExerciseScoringService` calcule automatiquement le score selon le mode défini dans `config.scoring.mode`.

---

## 📡 API Backend - Payload complet

### Créer l'exercice (POST `/api/formateurs/exercises`)

```json
{
  "title": "EXO 1 – Dossier patient incomplet (Mme TEST_EXO1)",
  "description": "Mme TEST_EXO1, née le 12/06/1980, doit être hospitalisée pour une coloscopie programmée le 14/03.\n\nElle s'est présentée au bureau des admissions pour préparer son dossier.\n\nDans le logiciel, tu constates que les documents suivants ont été ajoutés à son dossier :\n– Carte Vitale\n– Justificatif de domicile\n\nTu dois vérifier si son dossier administratif est complet et, si besoin, identifier ce qu'il manque et expliquer la situation à la patiente.",
  "type": "CAS_PRATIQUE",
  "difficulty": 2,
  "estimatedDurationMinutes": 15,
  "ccpCode": "CCP1",
  "competences": [
    "CCP1 – Accueil du patient et activités administratives courantes",
    "Vérifier la complétude d'un dossier administratif",
    "Identifier les pièces justificatives manquantes",
    "Informer le patient de façon claire et professionnelle"
  ],
  "isPublished": false,
  "questions": [
    {
      "position": 1,
      "type": "CASE_A_COCHER",
      "prompt": "Q1 – D'après la situation et les règles de préparation d'une hospitalisation programmée, quels justificatifs manquent dans le dossier de Mme TEST_EXO1 ?",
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
    },
    {
      "position": 2,
      "type": "QCM",
      "prompt": "Q2 – Avec les documents actuellement présents (Carte Vitale + justificatif de domicile), peut-on considérer que le dossier administratif de Mme TEST_EXO1 est complet pour programmer son hospitalisation ?",
      "config": {
        "options": [
          "Oui, le dossier est complet",
          "Non, il manque des justificatifs"
        ],
        "correctAnswers": [
          "Non, il manque des justificatifs"
        ],
        "scoring": {
          "mode": "all_or_nothing",
          "points_if_correct": 2,
          "points_if_wrong": 0
        }
      },
      "maxScore": 2.0
    },
    {
      "position": 3,
      "type": "QCM",
      "prompt": "Q3 – Quelle est l'attitude la plus adaptée face à Mme TEST_EXO1 lorsque tu constates que des justificatifs manquent ?",
      "config": {
        "options": [
          "Lui dire qu'elle a \"mal fait les choses\" et qu'elle doit revenir quand son dossier sera complet.",
          "Lui expliquer calmement quels documents manquent, pourquoi ils sont nécessaires, et lui proposer des solutions pour les fournir.",
          "Ne rien dire et laisser le service d'hospitalisation gérer la situation plus tard.",
          "Annuler directement son hospitalisation sans la prévenir."
        ],
        "correctAnswers": [
          "Lui expliquer calmement quels documents manquent, pourquoi ils sont nécessaires, et lui proposer des solutions pour les fournir."
        ],
        "scoring": {
          "mode": "all_or_nothing",
          "points_if_correct": 2,
          "points_if_wrong": 0
        }
      },
      "maxScore": 2.0
    },
    {
      "position": 4,
      "type": "TEXTE",
      "prompt": "Q4 – Propose une formulation que tu utiliserais pour expliquer à Mme TEST_EXO1 quels documents manquent, pourquoi ils sont nécessaires et comment elle peut les fournir (par exemple au guichet ou par mail).\n\nTu dois rester professionnelle, rassurante et claire.",
      "config": {
        "scoring": {
          "mode": "manual",
          "max_score": 6
        },
        "guidelines": [
          "Mentionner les documents manquants (2 pts)",
          "Expliquer la raison (dossier administratif, prise en charge) (2 pts)",
          "Rester polie, rassurante et claire (2 pts)"
        ]
      },
      "maxScore": 6.0
    }
  ]
}
```

---

## ✅ Checklist de création

- [ ] Template créé avec titre, description, type, difficulté, durée, CCP, compétences
- [ ] Q1 ajoutée (QCM multiple, config avec scoring per_option)
- [ ] Q2 ajoutée (QCM simple, config avec scoring all_or_nothing)
- [ ] Q3 ajoutée (QCM simple, config avec scoring all_or_nothing)
- [ ] Q4 ajoutée (Texte libre, config avec scoring manual)
- [ ] Exercice enregistré
- [ ] Exercice publié
- [ ] Exercice assigné à des stagiaires
- [ ] Test effectué (faire l'exercice soi-même)

---

## 🎓 Points pédagogiques

1. **Mix de types de questions** : QCM + Texte libre permet d'évaluer connaissances ET compétences
2. **Scoring progressif** : Q1 avec pénalités, Q2-Q3 tout ou rien, Q4 manuel
3. **Cas concret** : Situation réaliste d'accueil patient
4. **Compétences transversales** : Technique (vérifier dossier) + Relationnel (communication)

---

Ce guide te permet de créer un exercice complet et fonctionnel, prêt à être utilisé avec tes stagiaires !

