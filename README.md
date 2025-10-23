# 🏥 SAMA - Système de Gestion Médicale

## 📋 Description

SAMA est une application Symfony complète pour la gestion d'un cabinet médical, incluant :
- **Gestion des patients** avec couvertures mutuelles
- **Système de rendez-vous** avec planning
- **Gestion des utilisateurs** (formateurs, stagiaires)
- **Audit et traçabilité** complète
- **API REST** avec authentification JWT
- **Interface frontend** React

## 🚀 Installation

### Prérequis
- PHP 8.2+
- Composer
- PostgreSQL
- Node.js (pour le frontend)

### Installation Backend

```bash
# Cloner le projet
git clone <repository-url>
cd sama_symfony

# Installer les dépendances
composer install

# Configuration de l'environnement
cp .env .env.local
# Éditer .env.local avec vos paramètres de base de données

# Créer la base de données
php bin/console doctrine:database:create

# Exécuter les migrations
php bin/console doctrine:migrations:migrate

# Charger les données de test
php bin/console doctrine:fixtures:load

# Créer les utilisateurs de base
php bin/console app:bootstrap-admin

# Créer des rendez-vous de test
php bin/console app:create-rendez-vous

# Créer des couvertures mutuelles
php bin/console app:create-couvertures
```

### Installation Frontend

```bash
# Dans le dossier frontend
npm install
npm run dev
```

## 🔧 Configuration

### Variables d'environnement importantes

```env
# Base de données
DATABASE_URL="postgresql://user:password@localhost:5432/sama_db"

# JWT
JWT_SECRET_KEY="your-secret-key"
JWT_PUBLIC_KEY="your-public-key"
JWT_PASSPHRASE="your-passphrase"

# CORS (pour le frontend)
CORS_ALLOW_ORIGIN="http://localhost:5173"
```

## 📊 Entités principales

### 👤 **User**
- Formateurs et stagiaires
- Authentification JWT
- Rôles et permissions

### 🏥 **Patient**
- Informations personnelles complètes
- Couvertures mutuelles (relation 1:1)
- Créé par un stagiaire (audit)

### 🏛️ **Mutuelle**
- Mutuelles de santé
- API Platform pour gestion

### 📋 **Couverture**
- Lien patient-mutuelle
- Numéro d'adhérent
- Dates de validité

### 📅 **RendezVous**
- Planning médical
- Statuts (planifié, confirmé, annulé)
- Lié aux patients et médecins

### 📝 **AuditLog**
- Traçabilité complète
- Actions utilisateurs
- Historique des modifications

## 🔌 API Endpoints

### Authentification
```
POST /api/login_check
GET  /api/me
POST /api/token/refresh
```

### Patients
```
GET    /api/patients
POST   /api/patients
GET    /api/patients/{id}
PUT    /api/patients/{id}
DELETE /api/patients/{id}
```

### Couvertures
```
GET    /api/couvertures
POST   /api/couvertures
GET    /api/couvertures/{id}
PUT    /api/couvertures/{id}
DELETE /api/couvertures/{id}
```

### Filtres disponibles
```
# Patients par créateur
GET /api/patients?createdBy.id={uuid}

# Couvertures par patient
GET /api/couvertures?patient.id={uuid}

# Couvertures par mutuelle
GET /api/couvertures?mutuelle.id={uuid}

# Couvertures valides
GET /api/couvertures?valide=true
```

## 🛠️ Commandes utiles

```bash
# Nettoyer les caches
php bin/console cache:clear

# Optimiser l'autoloader
composer dump-autoload --optimize

# Vérifier la configuration
php bin/console debug:config api_platform

# Lister les routes
php bin/console debug:router

# Vérifier les migrations
php bin/console doctrine:migrations:status
```

## 🧪 Tests

```bash
# Tests unitaires
php bin/phpunit

# Tests avec données de test
php bin/console doctrine:fixtures:load --env=test
```

## 📁 Structure du projet

```
src/
├── Command/           # Commandes Symfony
├── Controller/        # Contrôleurs API
├── Entity/           # Entités Doctrine
├── Enum/             # Énumérations
├── EventListener/    # Écouteurs d'événements
├── Repository/       # Repositories Doctrine
├── Service/          # Services métier
└── Story/           # Stories pour les tests
```

## 🔒 Sécurité

- **Authentification JWT** avec LexikJWTAuthenticationBundle
- **CORS** configuré pour le frontend
- **Validation** des données avec Symfony Validator
- **Audit** complet des actions utilisateurs
- **Filtrage** des données par utilisateur

## 🚀 Déploiement

### Production

```bash
# Optimiser pour la production
composer install --no-dev --optimize-autoloader

# Vider les caches
php bin/console cache:clear --env=prod

# Optimiser les caches
php bin/console cache:warmup --env=prod
```

## 📚 Documentation

- **API Platform** : Documentation automatique disponible sur `/api/docs`
- **Entités** : Toutes les entités sont documentées avec des annotations
- **Filtres** : Filtres de recherche et de tri configurés
- **Validation** : Contraintes de validation sur toutes les entités

## 🤝 Contribution

1. Fork le projet
2. Créer une branche feature
3. Commiter les changements
4. Pousser vers la branche
5. Ouvrir une Pull Request

## 📄 Licence

Ce projet est sous licence MIT. Voir le fichier LICENSE pour plus de détails.

---

**🎉 Projet SAMA - Système de Gestion Médicale complet et fonctionnel !**
