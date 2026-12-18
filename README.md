# ChunkNorris (`ChunkNorris`)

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

Secrets et paramètres runtime dans **un seul [`.env`](.env)** à la racine (exclu de Git) — modèle : [`.env.example`](.env.example). Laravel (`useEnvironmentPath`) et Vite (`envDir`) le lisent directement.

```bash
cp .env.example .env   # une fois
# puis édite .env à la main (VPS, clés IA, … — DB_PASSWORD=root en local)
# Supprimer d'éventuels backend/.env ou frontend/.env résiduels
```

| Variable | Rôle |
|----------|------|
| `TEAM_MEMBER_A/B/C` | Noms du trinôme (A Frontend, B Backend, C IA) |
| `VPS_PROD_*` / `GITHUB_URL` | Démo prod + dépôt |
| `FIRST_COMMON_TEST` | Preuve du premier test commun |
| `SERVER_NAME` / `FRONTEND_URL` | Apache + CORS Sanctum |
| `DB_*` | MariaDB (`DB_PASSWORD=root` en local ; fort en prod) |
| `LLM_*` / `EMBED_*` / `RAG_TOP_K` | Fournisseurs IA séparés (cahier des charges) |

> Avant de coder : envoyer au professeur le lien GitHub, l’adresse du VPS de prod et la répartition.

---

## Architecture & stack

| Couche | Choix |
|--------|--------|
| Infra imposée | **Debian 13**, **Apache 2**, PHP à jour, **MariaDB**, **HTTPS** (Let’s Encrypt) — via **Docker Compose** |
| Backend | Laravel (API REST), Sanctum / Bearer token, Scramble (OpenAPI) |
| Frontend | React (Vite), SPA responsive |
| IA | Embeddings + LLM séparés (`.env` unique à la racine) |
| Fournisseurs possibles | Cohere, Scaleway, OpenRouter, OpenAI, Mistral, Ollama, LiteLLM… |
| Dev / prod | [`docker compose up`](docker-compose.yml) ; deploy auto branche [`production`](docs/deploy-debian-vps.md) |

```text
ChunkNorris/
├── .env.example             # Modèle unique (versionné) — Laravel + Vite
├── .env                     # Valeurs locales (gitignore)
├── docker-compose.yml       # Stack commune
├── docker-compose.override.yml  # Local (Vite, bind-mounts)
├── docker-compose.prod.yml  # Prod (HTTPS, certbot)
├── docker/                  # Dockerfiles PHP-FPM + Apache
├── backend/                 # API Laravel
├── frontend/                # SPA React (Vite)
├── scripts/                 # certbot init, bootstrap VPS, coverage
├── PROJET WEB EPITA 2A.pdf  # Cahier des charges
└── README.md
```

**Cloisonnement :** mono-utilisateur côté données — un utilisateur n’interroge que ses propres documents. Multi-entreprises / partage = bonus.

---

## Démarrage rapide

```bash
cp .env.example .env
# Éditer .env : LLM_*, EMBED_* … (DB_PASSWORD=root déjà OK en local)
# DB_HOST=db (Docker)

docker compose up --build
# → API http://localhost/api/health
# → OpenAPI http://localhost/docs/api
# → SPA Vite http://localhost:5173
```

**Production VPS Debian** : [`docs/deploy-debian-vps.md`](docs/deploy-debian-vps.md) — Docker Engine, `.env` prod, Certbot, GitHub Actions sur `production`, Stripe live.

| Environnement | URLs |
|---------------|------|
| API (Apache conteneur) | `http://localhost/api/health` · `http://localhost/docs/api` |
| SPA Vite (compose) | `http://localhost:5173` (`VITE_API_URL=http://localhost`) |
| Stripe webhooks (local) | `stripe listen --forward-to http://localhost/api/webhooks/stripe` |
| Lint / format | `cd frontend && npm run lint` · `npm run format` (OxLint + Prettier) |

### Comptes de démonstration (seed local)

Exécuter les migrations et le seed (`DatabaseSeeder` / `DemoUserSeeder`) :

```bash
docker compose exec app php artisan migrate --seed
```

Mot de passe commun en local : `password` (e-mails déjà vérifiés).

| E-mail | Rôle | Crédits | Usage de test |
|--------|------|---------|---------------|
| `admin@example.com` | `admin` | `0` | Back-office (`/admin`), stats globales, désactivation/suppression, promotion/changement de rôle (`user` ↔ `ceo` ↔ `admin`) |
| `ceo@example.com` | `ceo` | `100` | Modification des infos entreprise (`/settings/company`), upload/RAG, achat de crédits & factures |
| `alice@example.com` | `user` | `100` | Utilisateur standard : upload/RAG, crédits, lecture seule sur `/settings/company`, test d’isolation face à Bruno |
| `bruno@example.com` | `user` | `50` | Second utilisateur standard : vérifier le cloisonnement multi-utilisateurs (docs/chat) et la lecture seule entreprise |

> **Ne pas utiliser ces identifiants en production.** En environnement `production`, créer un compte dédié ou changer immédiatement les mots de passe.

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

### 1. Backend (Laravel + MariaDB) — Benjamin

> **Profondeur > largeur** : terminer une sous-étape (#####) avant la suivante ; terminer une tranche (####) avant la suivante.

```text
0 Socle
└─ 1 Auth
   └─ 1.1 Données users
      └─ 1.2 Inscription + e-mail
         └─ 1.3 Session Bearer
            └─ 1.4 Compte (profil / MDP)
               └─ 1.5 Durcissement
                  └─ 1.6 Preuves Auth
                     └─ 2 Documents + ACL
                        └─ 2.1 Données documents
                           └─ 2.2 Policy owner
                              └─ 2.3 Upload + stockage
                                 └─ 2.4 CRUD + download
                                    └─ 2.5 Suppression cascade
                                       └─ 2.6 Preuves Documents
                                          └─ 3 Pont RAG
                                             └─ 3.1 Statuts
                                                └─ 3.2 Schéma chunks
                                                   └─ 3.3 Job ingest
                                                      └─ 3.4 API statut
                                                         └─ 3.5 Preuves Pont
                                                            └─ 4 Chat
                                                               └─ 4.1 Données conversations
                                                                  └─ 4.2 Poster une question
                                                                     └─ 4.3 Historique
                                                                        └─ 4.4 Erreurs IA UX
                                                                           └─ 4.5 Preuves Chat
                                                                              └─ 5 Élargir
                                                                                 └─ 5.1 Crédits (+ Stripe Checkout)
                                                                                    └─ 5.2 Admin
                                                                                       └─ 5.3 Audit
                                                                                          └─ 5.4 Prod & qualité
```

#### 0. Socle

- [x] Outillage
  - [x] Docker Compose (Apache / PHP-FPM / MariaDB)
  - [x] Projet Laravel API-only
  - [x] MariaDB branchée (`.env`)
- [x] Surface HTTP minimale
  - [x] Sanctum installé
  - [x] `GET /api/health`
  - [x] CORS + Scramble (`/docs/api`)

#### 1. Auth (profondeur complète avant Documents)

##### 1.1 Données `users`
- [x] Schéma
  - [x] Migration : email unique, password hash, timestamps
  - [x] Champs vérif e-mail / reset token selon Laravel
- [x] Eloquent
  - [x] Model `User` + casts / hidden
  - [x] Factory + seeder (Alice / Bruno de démo)

##### 1.2 Inscription + validation e-mail
- [x] `POST /api/register`
  - [x] FormRequest (email unique, règles MDP)
  - [x] Création user + réponse stable
- [x] Vérification e-mail
  - [x] Envoi notification
  - [x] Route de confirmation
  - [x] Refus login si non vérifié (si retenu)

##### 1.3 Session Bearer
- [x] `POST /api/login` → token Sanctum
- [x] `POST /api/logout` → invalidation
- [x] `GET /api/user` → profil courant
- [x] Documenter dans Scramble + `docs/api-contract.md`

##### 1.4 Compte (après Bearer OK)
- [x] Profil
  - [x] Lecture / mise à jour infos
- [x] Mot de passe
  - [x] Changement (ancien + nouveau)
  - [x] Mot de passe oublié (demande + reset)

##### 1.5 Durcissement Auth
- [x] Hash bcrypt/argon
- [x] Messages d’erreur propres (pas de fuite « user exists » abusive)
- [x] Rate limit login / register / reset
- [x] CSRF / XSS / validation serveur (baseline Laravel)

##### 1.6 Preuves Auth
- [x] Feature : register → verify → login → me → logout
- [x] Feature : mauvais MDP / email dupliqué / token invalide

#### 2. Documents + ACL (après Auth 1.6 vert)

##### 2.1 Données `documents`
- [ ] Migration
  - [ ] `user_id`, titre, description, chemin fichier, MIME, dates
  - [ ] `status` ingestion (`pending`|`processing`|`ready`|`failed`) — défaut `pending`
- [ ] Model + relations `User::documents()`
- [ ] Factory / seeder minimal

##### 2.2 Policy propriétaire
- [ ] `DocumentPolicy` (view / update / delete)
- [ ] 403 systématique si `document.user_id !== auth.id`
- [ ] Enregistrement Policy + tests 403 avant d’ouvrir l’upload large

##### 2.3 Upload + stockage
- [ ] `POST /api/documents` multipart
  - [ ] Validation MIME / extension / taille
  - [ ] Formats : TXT, PDF texte, DOCX
- [ ] Écriture `storage/app/private/...`
- [ ] Métadonnées persistées + lien owner

##### 2.4 CRUD + download
- [ ] `GET /api/documents` (pagination, tri)
- [ ] `GET /api/documents/{id}`
- [ ] `PATCH /api/documents/{id}` (titre / description)
- [ ] `GET /api/documents/{id}/download` (stream + ACL)

##### 2.5 Suppression
- [ ] `DELETE /api/documents/{id}`
  - [ ] Supprime fichier disque
  - [ ] Hook prévu pour chunks (activé en tranche 3)

##### 2.6 Preuves Documents
- [ ] Feature : upload → list → show → patch → download → delete
- [ ] Feature : user B ne lit / ne touche pas le doc de user A

#### 3. Pont RAG (après Documents 2.6 vert)

##### 3.1 Machine à états document
- [ ] Transitions `pending` → `processing` → `ready` | `failed`
- [ ] Exposition du statut dans le JSON document

##### 3.2 Schéma `chunks` (accord pôle IA)
- [ ] Migration minimale : `document_id`, `user_id`, texte, vecteur, métadonnées page
- [ ] Model + cascade depuis `documents`

##### 3.3 Job d’ingestion
- [ ] Dispatch à l’upload
- [ ] Appel contrat interne `ingest` (pôle IA)
- [ ] Gestion échec → `failed` + log serveur

##### 3.4 API statut pour le front
- [ ] Relecture doc / éventuel endpoint léger de polling
- [ ] Pas de chat tant que doc ≠ `ready`

##### 3.5 Preuves Pont RAG
- [ ] Feature (ou test job) : upload → processing → ready|failed

#### 4. Chat API (après Pont 3.5 vert)

##### 4.1 Données conversations
- [ ] Migrations `conversations` / `messages`
- [ ] Relations user / messages / sources

##### 4.2 Poster une question
- [ ] `POST /api/conversations` (+ ou thread existant)
- [ ] `POST /api/conversations/{id}/messages`
  - [ ] Retrieval **owner-scoped** top-K
  - [ ] LLM uniquement sur chunks retenus
  - [ ] Réponse `{ answer, sources, found }`

##### 4.3 Historique
- [ ] `GET /api/conversations`
- [ ] `GET /api/conversations/{id}/messages`

##### 4.4 Erreurs IA côté API
- [ ] Mapping quota / timeout / indispo / réponse invalide
- [ ] `message` utilisateur stable (aucun détail provider)

##### 4.5 Preuves Chat
- [ ] Question simple (1 doc)
- [ ] Question multi-docs
- [ ] Question sans info → `found: false`

#### 5. Élargissement (uniquement si 1→4 verts)

##### 5.1 Crédits & facturation
- [x] Quota gratuit
  - [x] Compteur requêtes / solde (`credit_balance` + ledger)
- [x] Catalogue produits (seed `ProductCatalogSeeder`)
  - [x] Achat à l’unité `UNIT_1` (`type=credits_unit`)
  - [x] Packs `PACK_25` / `50` / `100` / `300` / `1000` (`type=credits_pack`, prix dégressifs HT)
  - [x] `GET /api/credits/products` → HT / TVA / TTC / `price_per_credit_ht_cents`
- [x] Achat simulé `POST /api/credits/purchase-simulated` (CI / sans Stripe)
- [x] Stripe Checkout Sandbox
  - [x] `POST /api/credits/checkout` (session + Customer)
  - [x] `POST /api/webhooks/stripe` (idempotent → crédits + facture)
  - [x] Succès `checkout.session.completed` + `paid` → `FulfillCapturedPurchase` (crédits + facture PDF/XML)
  - [x] Échec session `checkout.session.expired` → payment/purchase `failed` (pas de crédits ni facture)
  - [x] Config `.env` (`STRIPE_SECRET_KEY`, `STRIPE_PUBLISHABLE_KEY`, `STRIPE_WEBHOOK_SECRET`) + `stripe listen` → Apache Docker
- [x] Stripe — suite
  - [x] Webhook `payment_intent.payment_failed` → `payment.status=failed` + `failure_code`
  - [x] Remboursements / chargebacks (`charge.refunded`, `charge.dispute.created`) → reverse ledger + facture `credited`
  - [x] `POST /api/credits/payments/{payment}/cancel` (expire session + `user_cancelled`)
- [x] Facture PDF + XML + historique
- [x] Table `ai_usage` (user, date, modèle, tokens, coût)

##### 5.2 Admin
- [ ] Rôle admin
- [ ] Users : désactiver / supprimer
- [ ] Vue documents / stats / coûts IA

##### 5.3 Audit
- [ ] Log actions (login, upload, delete, requête IA, achat)
- [ ] Champs : date, user, action, IP

##### 5.4 Prod & qualité
- [ ] Script SQL livrable
- [x] Filet de tests Feature + **coverage lignes ≥ 80 %** (`./scripts/test_backend_coverage.sh` / `composer test:coverage`)
- [ ] Pint + HTTPS Certbot · supervisor queues · backups MariaDB / fichiers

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
- [ ] Espace admin (comptes, docs, stats, coûts)

#### Crédits, paiements & Stripe (API backend **prête** — UI à faire)

> Contrats : [`docs/api-contract.md`](docs/api-contract.md). OpenAPI : `/docs/api.json`.

##### Boutique & solde
- [x] Afficher le solde `GET /api/credits` (+ ledger) ; badge nav
- [x] UX chat : solde insuffisant → **HTTP 402** « Crédits insuffisants. » + CTA boutique
- [x] Page boutique : `GET /api/credits/products`
  - [x] Distinguer **unité** (`credits_unit`) vs **packs** (`credits_pack`)
  - [x] Afficher HT, TVA, TTC, €/crédit (`price_per_credit_ht_cents`)

##### Checkout Stripe
- [x] Achat : `POST /api/credits/checkout` `{ product_id }` → `window.location = checkout_url`
- [x] Stocker `payment_id` / `session_id` (sessionStorage) pour cancel / retour
- [x] Retour `?checkout=success|cancel|failed` (`STRIPE_SUCCESS_PATH` / `STRIPE_CANCEL_PATH`)
  - [x] Success : bannière + refresh solde / ledger (+ lien factures)
  - [x] Cancel query : message neutre (pas de crédit)
- [x] Abandon panier explicite : `POST /api/credits/payments/{payment_id}/cancel` → statut `failed`
- [x] Fallback dev sans clés Stripe : « Achat simulé » → `POST /api/credits/purchase-simulated`

##### Factures & suite UX
- [x] Historique : `GET /api/invoices` + download PDF/XML
- [x] Afficher facture `credited` après remboursement / litige (solde déjà reversé côté API)
- [x] Message UX si paiement refusé (`?checkout=failed` / cancel)
- [x] `STRIPE_PUBLISHABLE_KEY` optionnel (Checkout redirect n’impose pas Stripe.js)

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
| H9 → H12 | Compléter | Crédits, factures, admin, API Bearer ; boutique packs + Stripe Checkout |
| H12 → H15 | Livrer | Install fraîche, corpus ≥ 20 docs, démo RAG + cas d’échec ; démo paiement Sandbox |

À chaque jalon : merge, test sur la **même** version, preuve tirée de l’application. Relecture à deux avant merge (surtout code assisté par IA).

---

## Livrables

- [ ] Code source commenté (historique Git exploitable)
- [ ] Script SQL de création de base
- [ ] Documentation d’installation
- [ ] Guide utilisateur
- [ ] Démo fonctionnelle + présentation architecture + explication RAG

**Bonus possibles :** 2FA, ANN MariaDB, recherche hybride, reranking, OCR, multi-entreprises, partage, Swagger (déjà amorcé), Docker, tests auto.

### Paiements & Stripe — état

| Couche | État | Détail |
|--------|------|--------|
| Backend catalogue | **Fait** | Unité + 5 packs, pricing HT dégressif, seed + OpenAPI |
| Backend Stripe MVP | **Fait** | Checkout + webhook `completed`/`expired` ; crédits + facture au `captured` |
| Backend Stripe suite | **Fait** | `payment_failed`, refund/dispute reverse, `POST .../payments/{id}/cancel` |
| Backend simulé | **Fait** | `purchase-simulated` pour CI / sans clés |
| Frontend boutique MVP | **Fait** | UI packs/unité, redirect Checkout, retour success/cancel, factures |
| Frontend Stripe suite | **Fait** | UX échec (`failed`/`cancel`), statut facture `credited`, abandon panier |
| Ops local | **Fait** | `docker compose up` + variables `STRIPE_*` dans [`.env.example`](.env.example) |

Référence contrats : [`docs/api-contract.md`](docs/api-contract.md) (crédits / checkout / webhooks / factures).
