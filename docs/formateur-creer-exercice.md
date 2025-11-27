# Guide Formateur - Créer un exercice

## 📋 Vue d'ensemble

Un exercice = **1 modèle d'exercice (template)** + **N questions**

Ce guide t'explique comment créer un exercice complet, de la création du template à l'ajout des questions.

---

## 🎯 Étape 1 - Accéder à l'espace Formateur > Exercices

### Connexion
1. Connecte-toi avec un compte **formateur** (ex: `formateur@fake.com` / `formateur123`)
2. Dans le menu principal, va dans **"Formateur"** → **"Exercices"** ou **"Atelier d'exercices"**
3. Clique sur le bouton **"Nouveau exercice"** ou **"Créer un exercice"**

### Interface attendue
Tu arrives sur un formulaire de création d'exercice avec plusieurs sections :
- **Informations générales** (titre, description, type, etc.)
- **Questions** (liste des questions de l'exercice)
- **Métadonnées** (CCP, compétences, difficulté)

---

## 📝 Étape 2 - Remplir la fiche de l'exercice

### Section 1 : Informations générales

#### **Titre** (obligatoire)
Donne un titre clair et descriptif à ton exercice.

**Exemples :**
- `Dossier patient incomplet – Mme X`
- `Vérifier une identité à l'accueil`
- `Gérer un rendez-vous urgent`
- `Transcription d'appel téléphonique`

#### **Description / Énoncé** (recommandé)
Décris le cas concret en français. C'est ici que tu poses le contexte pour le stagiaire.

**Exemple :**
```
Mme X (Marie X, née le 22/03/1988) doit être hospitalisée le 14/03/2025 
pour une coloscopie programmée.

Voici les documents déjà fournis :
- Carte d'identité : ✅ présente
- Carte vitale : ✅ présente
- Attestation mutuelle : ❌ manquante
- Consentement éclairé : ❌ manquant

Le stagiaire doit :
1. Identifier les documents manquants
2. Contacter le patient pour les récupérer
3. Vérifier la complétude du dossier avant l'hospitalisation
```

#### **Type d'exercice** (obligatoire)
Sélectionne le type parmi :
- **`QCM`** : Questions à choix multiples
- **`CAS_PRATIQUE`** : Cas pratique avec questions ouvertes
- **`TRANSCRIPTION`** : Transcription d'un appel ou d'un document
- **`ETUDE_DOCUMENT`** : Analyse d'un document médical

**Recommandation :** Pour les exercices sur les dossiers patients, utilise **`CAS_PRATIQUE`**.

#### **Difficulté** (obligatoire)
Choisis un niveau de difficulté de **1 à 5** :
- **1** : Très facile (débutant)
- **2** : Facile
- **3** : Moyen
- **4** : Difficile
- **5** : Très difficile (expert)

**Exemple :** Un exercice "Vérifier une identité" = difficulté **2**, un exercice "Gérer un dossier complexe avec plusieurs erreurs" = difficulté **4**.

#### **Durée estimée** (optionnel mais recommandé)
Indique le temps estimé pour compléter l'exercice, en **minutes**.

**Exemples :**
- Exercice simple (5 questions QCM) : **10 minutes**
- Cas pratique complet : **20-30 minutes**
- Transcription longue : **15 minutes**

---

### Section 2 : Métadonnées pédagogiques

#### **CCP Code** (recommandé)
Associe ton exercice à un **CCP (Certificat de Compétences Professionnelles)**.

**Exemples de codes CCP :**
- `CCP1` : Accueil du patient
- `CCP2` : Gestion administrative
- `CCP3` : Communication
- `CCP4` : Gestion des rendez-vous

**Format :** Tu peux entrer juste le code (ex: `CCP1`) ou un libellé complet.

#### **Compétences** (recommandé)
Liste les compétences fines travaillées dans cet exercice.

**Format :** Tableau JSON ou liste de compétences.

**Exemple :**
```json
[
  "Vérifier la complétude d'un dossier",
  "Identifier les documents manquants",
  "Contacter un patient par téléphone",
  "Remplir un formulaire d'hospitalisation"
]
```

**💡 Astuce :** Pense à toujours lier ton exercice à **1 bloc de compétence SAMA** pour que ce soit logique pour toi et pour le jury lors de l'évaluation.

---

### Section 3 : Statut de publication

#### **Publier l'exercice** (checkbox)
- **Non coché** : Exercice en **brouillon** (visible uniquement par toi, non assignable)
- **Coché** : Exercice **publié** (visible et assignable aux stagiaires)

**Recommandation :** Laisse en brouillon tant que tu n'as pas ajouté toutes les questions. Une fois l'exercice complet, publie-le.

---

## ✅ Étape 3 - Enregistrer le template

1. Clique sur **"Enregistrer"** ou **"Créer l'exercice"**
2. Le système crée ton `ExerciseTemplate` (souvent en statut **brouillon / non publié**)
3. Tu es redirigé vers la page d'édition de l'exercice où tu peux ajouter les questions

**Note :** À ce stade, tu as créé le **modèle d'exercice**, mais il n'a pas encore de questions. C'est l'étape suivante.

---

## 📋 Exemple complet de formulaire rempli

```yaml
Titre: "Dossier patient incomplet – Mme X"
Description: |
  Mme X (Marie X, née le 22/03/1988) doit être hospitalisée le 14/03/2025 
  pour une coloscopie programmée.
  
  Documents fournis :
  - Carte d'identité : ✅ présente
  - Carte vitale : ✅ présente
  - Attestation mutuelle : ❌ manquante
  - Consentement éclairé : ❌ manquant

Type: CAS_PRATIQUE
Difficulté: 3
Durée estimée: 20 minutes
CCP Code: CCP1
Compétences: 
  - "Vérifier la complétude d'un dossier"
  - "Identifier les documents manquants"
  - "Contacter un patient par téléphone"
Publier: ❌ (brouillon)
```

---

## 🔄 Workflow recommandé

1. **Créer le template** (cette étape) → Enregistrer en brouillon
2. **Ajouter les questions** (étape suivante) → Voir guide "Ajouter des questions à un exercice"
3. **Tester l'exercice** → Faire l'exercice toi-même pour vérifier
4. **Publier l'exercice** → Rendre disponible pour les stagiaires
5. **Assigner aux stagiaires** → Distribuer l'exercice

---

## 📡 API Backend correspondante

Si tu développes le frontend, voici l'endpoint à utiliser :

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
  "questions": [] // Vide pour l'instant, on les ajoutera après
}
```

**Réponse (201 Created) :**
```json
{
  "id": "uuid-exercise-template"
}
```

---

## ⚠️ Points d'attention

1. **Titre unique** : Évite les titres trop génériques comme "Exercice 1". Sois descriptif.
2. **Description claire** : La description doit donner tous les éléments nécessaires au stagiaire pour répondre.
3. **CCP et compétences** : Toujours les remplir pour faciliter le suivi pédagogique.
4. **Brouillon vs Publié** : Ne publie que quand l'exercice est complet (questions + bonnes réponses).
5. **Réutilisabilité** : Un exercice créé peut être assigné à plusieurs stagiaires (voir guide "Architecture de réutilisabilité").

---

## 🎓 Prochaines étapes

Une fois le template créé, passe à l'étape suivante : **[Ajouter des questions à un exercice](./formateur-ajouter-questions.md)**



