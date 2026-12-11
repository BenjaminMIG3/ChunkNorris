# DocuMind (`DocuMind_WEB_2026`)

Assistant métier intelligent pour PME — **Projet Web EPITA 2A** (trinôme, ~15 h).

Chaque utilisateur centralise ses documents (TXT, PDF texte, DOCX), les interroge en langage naturel, et obtient une réponse **sourcée** via un pipeline **RAG**. L’IA ne répond qu’à partir des documents du propriétaire.

---

## Équipe

| Pôle | Membre | Périmètre |
|------|--------|-----------|
| **Frontend** | Karen KASSAB | SPA React, UX, auth UI, admin UI, déploiement HTTPS |
| **Backend** | Benjamin DUSUNCELI | API Laravel, MariaDB, documents, ACL, Apache |
| **IA** | Mohdammed TELLI | Embeddings, LLM, RAG, crédits / coûts IA |

## Configuration

Secrets et paramètres runtime dans **[`.env`](.env)** (exclu de Git) — modèle : [`.env.example`](.env.example).

```bash
cp .env.example .env   # une fois
# puis édite .env à la main (VPS, DB_PASSWORD, clés IA, …)
```

| Variable | Rôle |
|----------|------|
| `TEAM_MEMBER_A/B/C` | Noms du trinôme (A Frontend, B Backend, C IA) |
| `VPS_PROD_*` / `GITHUB_URL` | Démo prod + dépôt |
| `FIRST_COMMON_TEST` | Preuve du premier test commun |
| `SERVER_NAME` / `FRONTEND_URL` | Apache + CORS Sanctum |
| `DB_*` | MariaDB (`DB_PASSWORD` obligatoire avant setup) |
| `LLM_*` / `EMBED_*` / `RAG_TOP_K` | Fournisseurs IA séparés (cahier des charges) |

> Avant de coder : envoyer au professeur le lien GitHub, l’adresse du VPS de prod et la répartition.

---

## Architecture & stack

| Couche | Choix |
|--------|--------|
| Infra imposée | **Debian 13**, **Apache 2**, PHP à jour, **MariaDB**, **HTTPS** (Let’s Encrypt) |
| Backend | Laravel (API REST), Sanctum / Bearer token, Scramble (OpenAPI) |
| Frontend | React (Vite), SPA responsive |
| IA | Embeddings + LLM séparés (`.env` racine → sync `backend/.env`) |
| Fournisseurs possibles | Cohere, Scaleway, OpenRouter, OpenAI, Mistral, Ollama, LiteLLM… |
| Dev local | Arch Linux / Debian via [`scripts/setup_backend.sh`](scripts/setup_backend.sh) |

```text
DocuMind_WEB_2026/
├── .env.example             # Placeholders (versionné)
├── .env                     # Tes valeurs locales (gitignore)
├── backend/                 # API Laravel + MariaDB
├── frontend/                # SPA React (Vite)
├── scripts/
│   ├── setup_backend.sh     # Backend Arch / Debian (sans frontend)
│   ├── setup_frontend.sh    # Frontend Arch / Debian (sans backend)
│   └── apache/              # Template + VirtualHost généré
├── PROJET WEB EPITA 2A.pdf  # Cahier des charges
└── README.md
```

**Cloisonnement :** mono-utilisateur côté données — un utilisateur n’interroge que ses propres documents. Multi-entreprises / partage = bonus.

---

## Démarrage rapide

```bash
cp .env.example .env
# Éditer .env (équipe / VPS / clés IA) — DB_PASSWORD peut rester CHANGE_ME
chmod +x scripts/setup_backend.sh scripts/setup_frontend.sh

# Backend — interactif UNIQUEMENT si DB_PASSWORD vide/CHANGE_ME (obligatoire)
./scripts/setup_backend.sh
./scripts/setup_backend.sh --prod

# Frontend — NON interactif (valeurs depuis .env / défauts). Sudo seulement si Node absent.
./scripts/setup_frontend.sh
./scripts/setup_frontend.sh --prod   # + npm run build → frontend/dist
```

Les deux scripts sont indépendants (`setup_backend` ne touche pas au frontend, et inversement).

| Environnement | URLs |
|---------------|------|
| API Apache | `http://localhost/api/health` · `http://localhost/docs/api` |
| API Artisan | `cd backend && php artisan serve` → `:8000` |
| SPA Vite | `cd frontend && npm run dev` → `:5173` (`VITE_API_URL`) |
| Lint / format | `cd frontend && npm run lint` · `npm run format` (OxLint + Prettier) |

---

## Pipeline RAG (obligatoire)

**Au dépôt du document**

1. Upload (TXT / PDF texte / DOCX)
2. Extraction du texte + découpage en chunks
3. Embedding de chaque chunk
4. Stockage texte + vecteur + source + propriétaire

**À chaque question**

1. Embedding de la question (même modèle)
2. Filtrage par propriétaire + similarité vectorielle (top-K configurable)
3. Envoi **uniquement** des passages retenus au LLM (jamais le document entier)
4. Réponse + sources, ou message « information introuvable dans vos documents »

**Soutenance :** ≥ 20 documents variés ; 1 question simple ; 1 multi-documents ; 1 sans réponse.

---

## Découpage des tâches

### 1. Backend (Laravel + MariaDB) — rôles B / C (+ A auth)

#### Initialisation
- [x] Script multi-distro (`scripts/setup_backend.sh`)
- [x] Projet Laravel API-only
- [x] MariaDB (`DB_CONNECTION=mariadb`)
- [x] Sanctum + `/api/health`
- [x] CORS + Scramble (`/docs/api`)

#### Schéma & modèles
- [ ] MCD/MLD : `users`, `documents`, `chunks`/`embeddings`, `conversations`/`messages`, `credits`/`purchases`/`invoices`, `ai_usage`, `audit_logs`, rôles admin
- [ ] Migrations, Models Eloquent, Factories / Seeders
- [ ] Script SQL de création de base (livrable)

#### Comptes & sécurité
- [ ] Création de compte, **validation email**, connexion / déconnexion
- [ ] Profil, changement de mot de passe, **mot de passe oublié**
- [ ] Email unique comme identifiant ; messages d’erreur propres
- [ ] Mots de passe hashés, CSRF, XSS, validation serveur, SQL préparé
- [ ] Policies : accès strict aux documents du propriétaire
- [ ] HTTPS (Apache + Certbot) ; rate limiting (login, upload, IA)

#### Documents
- [ ] Upload + CRUD + métadonnées (titre, description, date, propriétaire)
- [ ] Formats : TXT, PDF texte, DOCX (OCR scannés = bonus)
- [ ] Stockage privé (`storage/app/private`) + téléchargement sécurisé
- [ ] Propagation des suppressions (fichiers + chunks + vecteurs)

#### API REST (Bearer)
- [ ] Auth token Bearer (session cookie web ≠ suffisant pour l’API)
- [ ] Liste / ajout / suppression documents
- [ ] Consultation historique IA

#### IA, coûts & e-commerce
- [ ] Jobs / queues pour ingestion asynchrone (statuts `pending` → `failed`)
- [ ] Contrat Laravel ↔ service embeddings / LLM
- [ ] Journalisation IA : user, date, modèle, tokens, coût estimé (grille paramétrable)
- [ ] Quota gratuit puis packs / abonnement (paiement simulé OK)
- [ ] Factures **PDF** + **XML** + historique d’achats
- [ ] Gestion erreurs IA (quota, timeout, indispo, réseau, réponse invalide) sans message technique côté UI

#### Admin & traçabilité
- [ ] Admin : utilisateurs (désactiver / supprimer), documents, stats, coûts IA
- [ ] Logs : connexion, dépôt/suppression doc, requête IA, achat — champs min. date, user, action, IP

#### Qualité & déploiement
- [ ] Pint + tests Feature (Auth, Documents, ACL, IA, API Bearer)
- [ ] VirtualHost **Apache** (SPA `frontend/dist` + proxy `/api`)
- [ ] `supervisor` / cron (queues, schedule) + sauvegardes MariaDB / fichiers

---

### 2. Frontend (React + Vite) — rôle A

#### Socle
- [ ] Init Vite + TypeScript, ESLint/Prettier, `react-router-dom`
- [ ] Client HTTP (`VITE_API_URL`) + intercepteurs (token / CSRF, erreurs 401/403/422/500)
- [ ] Typage depuis OpenAPI `/docs/api.json`

#### Auth & navigation
- [ ] Login, Register, validation email, mot de passe oublié
- [ ] Session (Context / Zustand / React Query) + routes protégées
- [ ] Layout responsive (nav, espace docs, menu user)

#### Documents & chat
- [ ] Upload (drag & drop), liste / détail, édition métadonnées, suppression
- [ ] Chat Q&A : réponse Markdown + **sources** ; cas « pas d’info »
- [ ] Indicateur de statut d’analyse ; empty states / toasts
- [ ] Quota / achat crédits / factures branchés à l’UI
- [ ] Espace admin (comptes, docs, stats, coûts)

#### Qualité
- [ ] A11y de base + responsive
- [ ] Build prod (`npm run build`) servi par Apache

---

### 3. Intelligence artificielle (RAG) — rôles B / C

#### Service & config
- [ ] Architecture (service dédié ou intégration Laravel) ; clés en `.env`
- [ ] Changer de fournisseur **sans** modifier le code métier
- [ ] Schémas JSON (ingest, search, chat) + `/health`

#### Ingestion & retrieval
- [ ] Extracteurs TXT / PDF texte / DOCX (+ OCR bonus)
- [ ] Chunking (taille, overlap, métadonnées page / doc)
- [ ] Embeddings + stockage vectoriel (**MariaDB VECTOR** recommandé)
- [ ] Recherche sémantique top-K + filtre `user_id` (FULLTEXT seul = insuffisant)

#### Génération
- [ ] Prompt strict anti-hallucination + citations de sources
- [ ] Historique de conversation / reformulation contextuelle
- [ ] Preuves H1 : ① un vecteur sur une phrase ; ② une réponse LLM à partir de ce passage

---

## Jalons indicatifs (15 h)

| Créneau | Objectif | Focus |
|---------|----------|--------|
| H0 → H1 | Cadrer | Git, HTTPS, comptes test, schéma SQL, 1er appel embed + LLM |
| H1 → H5 | Relier | Login + upload TXT + chat + sources dans le navigateur |
| H5 → H9 | Isoler | ACL, PDF/DOCX, filtre owner, coûts / timeouts |
| H9 → H12 | Compléter | Crédits, factures, admin, API Bearer |
| H12 → H15 | Livrer | Install fraîche, corpus ≥ 20 docs, démo RAG + cas d’échec |

À chaque jalon : merge, test sur la **même** version, preuve tirée de l’application. Relecture à deux avant merge (surtout code assisté par IA).

---

## Livrables

- [ ] Code source commenté (historique Git exploitable)
- [ ] Script SQL de création de base
- [ ] Documentation d’installation
- [ ] Guide utilisateur
- [ ] Démo fonctionnelle + présentation architecture + explication RAG

**Bonus possibles :** 2FA, ANN MariaDB, recherche hybride, reranking, OCR, multi-entreprises, partage, Swagger (déjà amorcé), Docker, tests auto, Stripe Sandbox.
