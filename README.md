# DocuMind (`DocuMind_WEB_2026`)

Plateforme web de gestion et d'analyse intelligente de documents.

## Architecture & Stack Technique

- **Backend :** Laravel (PHP 8.2+, API REST uniquement), Laravel Sanctum, Scramble (OpenAPI/Swagger)
- **Base de données :** MariaDB
- **Frontend :** React (Vite)
- **IA :** Service / pipeline de traitement documentaire (extraction, indexation, résumé, Q&A / RAG)
- **Hébergement :** Monorepo hébergé sur un **même VPS Linux (Debian)** sans Docker (**Nginx + PHP-FPM + MariaDB**)
- **Dev local :** Supporté sur **Arch Linux** et **Debian/Ubuntu** via [`scripts/setup.sh`](scripts/setup.sh)

```text
DocuMind_WEB_2026/
├── backend/            # API Laravel (PHP + MariaDB)
├── frontend/           # Application React (Vite)
├── scripts/            # Scripts d'initialisation (setup.sh)
├── .gitignore
└── README.md
```

---

## Démarrage rapide (Backend)

```bash
chmod +x scripts/setup.sh
./scripts/setup.sh          # Dev local (Arch Linux / Debian)
./scripts/setup.sh --prod   # Production (VPS Debian)
```

Une fois initialisé :
- API : `http://localhost:8000/api/health`
- Documentation OpenAPI (Swagger UI) : `http://localhost:8000/docs/api`

---

## Découpage complet des tâches

> **Note :** Cette checklist couvre l'ensemble des tâches techniques standards pour les 3 pôles. Elle pourra être complétée/affinée selon les spécifications exactes du cahier des charges.

---

### 1. Partie Backend (Laravel + MariaDB)

#### Initialisation & Configuration
- [x] Script d'initialisation multi-distro (`scripts/setup.sh` pour Arch Linux & Debian)
- [x] Création du projet Laravel orienté API uniquement (sans Vite/Blade frontend)
- [x] Configuration MariaDB (`DB_CONNECTION=mariadb`, base et utilisateur dédiés)
- [x] Installation de Laravel Sanctum (`install:api`) et route `/api/health`
- [x] Configuration CORS (`config/cors.php` avec `FRONTEND_URL` et `supports_credentials`)
- [x] Documentation OpenAPI automatique avec Scramble (`/docs/api` et `/docs/api.json`)

#### Base de données & Modélisation (MariaDB)
- [ ] Concevoir le schéma relationnel (MCD/MLD) : `users`, `documents`, `folders`/`categories`, `tags`, `document_analyses` (résumés, statuts), `conversations`, `messages`, etc.
- [ ] Écrire toutes les migrations Laravel avec clés étrangères, contraintes et index
- [ ] Créer les `Models` Eloquent avec relations (`hasMany`, `belongsTo`, `belongsToMany`) et casts
- [ ] Créer les `Factories` et `Seeders` pour le jeu de données de développement

#### Authentification, Utilisateurs & Sécurité
- [ ] Endpoints Auth : `POST /api/register`, `POST /api/login`, `POST /api/logout`, `GET /api/user`
- [ ] Gestion du profil utilisateur (mise à jour infos, changement de mot de passe)
- [ ] Gestion des rôles / permissions (si multi-rôles) et `Policies` Laravel (un utilisateur ne peut accéder qu'à ses documents)
- [ ] Validation stricte de toutes les entrées via des `FormRequest` dédiés
- [ ] Rate limiting sur les routes sensibles (login, upload, requêtes IA)

#### Gestion des Documents & Stockage
- [ ] Endpoint d'upload (`POST /api/documents`) avec validation MIME, extension et taille max
- [ ] Stockage sécurisé des fichiers dans `storage/app/private` (jamais exposés directement en public)
- [ ] CRUD complet des documents (`GET`, `POST`, `PATCH/PUT`, `DELETE`) avec pagination, tri et filtres
- [ ] Gestion des dossiers / catégories / tags et recherche par titre ou métadonnées
- [ ] Endpoint de téléchargement / prévisualisation sécurisé (vérification de propriété via Policy)

#### Intégration avec la brique IA
- [ ] Définir le contrat d'interface (API interne HTTP ou CLI/Queue) entre Laravel et le service IA
- [ ] Mettre en place des **Jobs / Queues Laravel** (`database` driver sur MariaDB) pour traiter les documents de manière asynchrone
- [ ] Suivi des statuts de traitement IA par document (`pending`, `processing`, `completed`, `failed`)
- [ ] Endpoints IA exposés au frontend :
  - [ ] Lancer/récupérer l'analyse ou le résumé d'un document
  - [ ] Poser une question sur un ou plusieurs documents (création et historique des conversations/messages)
- [ ] Gestion des erreurs, timeouts et retries en cas d'indisponibilité du service IA

#### Qualité, Tests & Déploiement VPS (Debian)
- [ ] Formatage du code avec Laravel Pint (`./vendor/bin/pint`)
- [ ] Tests automatisés PHPUnit/Pest (`Feature` tests sur Auth, CRUD Documents, Permissions, Endpoints IA)
- [ ] Configuration Nginx (sert `frontend/dist` sur `/` et proxy `/api` + `/docs` vers PHP-FPM)
- [ ] Configuration HTTPS avec Certbot (Let's Encrypt)
- [ ] Configuration `supervisor` pour `php artisan queue:work` et `cron` pour `php artisan schedule:run`
- [ ] Script/procédure de sauvegarde automatique de MariaDB (`mariadb-dump`) et de `storage/app/private`

---

### 2. Partie Frontend (React + Vite)

#### Initialisation & Architecture
- [ ] Initialiser le projet React dans `frontend/` (`npm create vite@latest`)
- [ ] Configurer TypeScript (recommandé), ESLint, Prettier et le routeur (`react-router-dom`)
- [ ] Configurer les variables d'environnement (`VITE_API_URL`) et un client HTTP centralisé (`axios` ou `fetch` wrapper)
- [ ] Mettre en place les intercepteurs HTTP (injection token Sanctum / cookies CSRF, gestion globale des erreurs `401`/`403`/`422`/`500`)
- [ ] Générer ou typer les modèles API à partir du schéma OpenAPI `/docs/api.json`

#### Authentification & Navigation
- [ ] Pages publiques : Connexion (`Login`), Inscription (`Register`), Mot de passe oublié (si prévu)
- [ ] Gestion de l'état d'authentification (Context / Zustand / React Query) et persistance de session
- [ ] Routes protégées (`PrivateRoute`) avec redirection automatique
- [ ] Layout principal responsive (Navbar, Sidebar dossiers/navigation, menu utilisateur, déconnexion)

#### Gestion Documentaire (UI/UX)
- [ ] Dashboard principal (vue d'ensemble, documents récents, statistiques rapides)
- [ ] Zone d'upload (drag & drop + sélecteur de fichiers, validation taille/format côté client, barre de progression)
- [ ] Liste / grille des documents avec pagination, tri, filtres (dossiers, tags, statut IA) et barre de recherche
- [ ] Page / modale de détail d'un document :
  - [ ] Prévisualisation du document (PDF viewer / texte / image)
  - [ ] Édition des métadonnées (titre, dossier, tags)
  - [ ] Bouton de téléchargement et suppression avec modale de confirmation
- [ ] Gestion des états UI : skeletons de chargement, états vides (*empty states*), notifications toast (succès/erreur)

#### Fonctionnalités IA côté Interface
- [ ] Indicateur temps réel (polling ou WebSocket/SSE) du statut d'analyse du document (`En attente`, `Analyse en cours`, `Prêt`, `Erreur`)
- [ ] Affichage structuré des résultats IA (résumé, points clés, mots-clés/catégories suggérés)
- [ ] Interface de **Chat / Q&A documentaire** :
  - [ ] Sélection d'un document ou d'un corpus de documents
  - [ ] Fil de conversation (historique des questions/réponses, rendu Markdown)
  - [ ] Affichage des sources / extraits cités par l'IA
  - [ ] Gestion des états de génération (loader / streaming / bouton régénérer)

#### Qualité, Tests & Build
- [ ] Accessibilité de base (navigation clavier, contrastes, labels ARIA) et responsive mobile/desktop
- [ ] Tests unitaires et composants (Vitest / React Testing Library) sur les flux critiques
- [ ] Build de production (`npm run build`) et vérification du déploiement statique sous Nginx

---

### 3. Partie Intelligence Artificielle (Traitement Documentaire & RAG)

#### Architecture & Service IA
- [ ] Choisir et structurer l'architecture du module IA (microservice Python **FastAPI** dédié sur le VPS en local `127.0.0.1:xxxx`, ou intégration directe API LLM)
- [ ] Sécuriser la communication interne avec Laravel (token interne partagé, écoute uniquement sur `127.0.0.1`)
- [ ] Définir les schémas d'entrée/sortie JSON (ingestion, indexation, résumé, Q&A) et endpoint `/health`
- [ ] Configurer la gestion des clés API / modèles (`.env`, choix modèle local vs API externe)

#### Ingestion & Extraction de texte
- [ ] Extracteurs multi-formats : PDF (texte natif), DOCX, TXT, Markdown
- [ ] Pipeline OCR (ex. Tesseract / PaddleOCR) pour les PDF scannés ou images
- [ ] Nettoyage et normalisation du texte extrait (suppression en-têtes/pieds de page répétitifs, encodage UTF-8)
- [ ] Gestion des erreurs de fichiers corrompus, protégés par mot de passe ou vides

#### Indexation & Recherche Sémantique (RAG)
- [ ] Stratégie de découpage (*chunking*) adaptée (taille de chunk, overlap, conservation des métadonnées : numéro de page, titre, ID document)
- [ ] Génération des embeddings vectoriels pour chaque chunk
- [ ] Stockage et interrogation des vecteurs (base vectorielle locale légère : Qdrant, Chroma, FAISS ou MariaDB Vector selon version)
- [ ] Recherche hybride / filtrage par `user_id` et `document_id` (cloisonnement strict des données entre utilisateurs)

#### Génération & Fonctionnalités IA Core
- [ ] **Résumé automatique :** prompt engineering structuré (résumé court, points clés, plan)
- [ ] **Classification / Tagging automatique :** suggestion de catégories et mots-clés
- [ ] **Q&A / Chat RAG :**
  - [ ] Récupération des passages les plus pertinents (*Top-K*, re-ranking éventuel)
  - [ ] Prompt système strict limitant les hallucinations (répondre uniquement à partir du contexte fourni, citer les sources/pages)
  - [ ] Prise en compte de l'historique de conversation (reformulation de question contextuelle)

#### Fiabilité, Performance & Évaluation
- [ ] Gestion des limites de tokens, timeouts, retries et fallback gracieux
- [ ] Logging des appels IA (latence, tokens consommés, erreurs) sans fuite de données sensibles
- [ ] Jeu de tests d'évaluation (documents variés : longs, scannés, multi-colonnes, tableaux) pour valider la qualité des extractions et des réponses
- [ ] Déploiement en service `systemd` sur le VPS Debian (démarrage automatique au boot et redémarrage sur crash)
