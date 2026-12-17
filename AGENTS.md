# ChunkNorris — contexte agents

> Source de vérité courte pour toute IA (Cursor, Claude Code, etc.).
> Détails : [`docs/`](docs/). Ne pas dupliquer ce fichier ailleurs.

## Mission

Assistant métier PME : documents personnels → Q&A **sourcé** via RAG.
L’IA ne répond qu’à partir des documents du **propriétaire** authentifié.

## Répartition (ne pas franchir)

| Pôle | Owner | Arbres autorisés | Hors périmètre |
|------|--------|------------------|----------------|
| Frontend | Karen KASSAB | `frontend/` | `backend/` (sauf typage OpenAPI consommé) |
| Backend | Benjamin DUSUNCELI | `backend/`, `scripts/`, `docker/` — **profondeur** (Auth→Docs→RAG→Chat) avant largeur (crédits/admin) | UX React, prompts LLM métier |
| IA / RAG | Mohdammed TELLI | services embeddings/LLM, chunking, retrieval | schéma SQL sans accord Backend |

Changements **transverses** (auth, ACL, contrat API, `.env.example`, Compose) : accord des pôles concernés **avant** merge.

## Stack (versions = dépôt)

| Couche | Choix |
|--------|--------|
| Runtime | **Docker Compose** (local + VPS Debian) |
| Infra | Apache 2, PHP-FPM 8.4, MariaDB ≥ 11.7, HTTPS (Certbot) — dans les conteneurs |
| API | Laravel (API-only), Sanctum Bearer, Scramble OpenAPI |
| SPA | React + Vite + TypeScript |
| Vecteurs | MariaDB VECTOR (préféré) |
| LLM / Embed | **fournisseurs séparés** (`LLM_*` ≠ `EMBED_*` dans `.env`) |
| Deploy | branche `production` → GitHub Actions SSH |

Secrets : un seul `.env` à la racine (gitignore). Modèle : [`.env.example`](.env.example). Laravel et Vite le lisent directement (pas de `backend/.env` / `frontend/.env`). En Docker : `DB_HOST=db`.

## Règles non négociables

1. **Contrat API d’abord** — aucun nouvel endpoint / champ JSON sans mise à jour de [`docs/api-contract.md`](docs/api-contract.md) (et routes Scramble) dans le **même** changement.
2. **Cloisonnement** — toute requête documents / RAG filtre par `user_id` du token ; pas de fuite cross-user.
3. **RAG strict** — le LLM ne reçoit que les chunks top-K retenus ; si rien de pertinent → réponse « information introuvable dans vos documents » + pas d’invention.
4. **Providers IA interchangeables** — pas de clé / URL hardcodées ; config via `.env` uniquement.
5. **Décisions figées** — lire [`docs/decisions.md`](docs/decisions.md) ; ne pas « améliorer » une ADR sans discussion d’équipe.
6. **Pas de secrets** dans Git (`.env`, clés API, dumps).

## Commandes usuelles

```bash
cp .env.example .env          # puis éditer (LLM_*, EMBED_* si AI_DRIVER=http ; DB_PASSWORD=root en local)
docker compose up --build     # API + SPA Vite + MariaDB + queue (+ override local)

# Backend (dans Compose)
docker compose exec app php artisan test
./scripts/test_backend_coverage.sh
docker compose exec app vendor/bin/pint --dirty

# Frontend (hors image, ou service frontend)
cd frontend && npm run lint && npm run format
cd frontend && npm run build

# Prod VPS
docker compose -f docker-compose.yml -f docker-compose.prod.yml up -d --build
./scripts/docker_certbot_init.sh
```

| Service | URL (local) |
|---------|-------------|
| Health | `GET http://localhost/api/health` |
| OpenAPI UI | `http://localhost/docs/api` |
| SPA Vite | `http://localhost:5173` |

## Documentation détaillée

| Doc | Rôle |
|-----|------|
| [`docs/architecture.md`](docs/architecture.md) | Pipeline ingestion / retrieval / génération |
| [`docs/api-contract.md`](docs/api-contract.md) | Endpoints + schémas (référence multi-agents) |
| [`docs/decisions.md`](docs/decisions.md) | Décisions et raisons (ADR courts) |
| [`README.md`](README.md) | Install, jalons, livrables EPITA |
| [`docs/deploy-debian-vps.md`](docs/deploy-debian-vps.md) | Docker prod VPS + GitHub Actions + Certbot |

Compléments locaux (générés / outillage) :

- `backend/AGENTS.md` — guidelines Laravel Boost (ne remplace pas ce fichier)
- `frontend/` — conventions SPA côté Frontend

## Conventions

- **Commits** : messages courts, focus *pourquoi* ; un sujet = un commit logique.
- **Branches** : travail par pôle / feature ; **`production`** = déploiement auto VPS ; relecture à deux avant merge (surtout code assisté).
- **Nommage** : Laravel idiomatique (`snake_case` DB, `camelCase` JSON API si déjà établi — suivre `api-contract.md`).
- **Lint** : Pint (PHP) ; OxLint + Prettier (front). Pas de formatage hors outil du pôle.
- **Erreurs API** : JSON stable (`message`, `errors` validation) ; **aucun** détail technique IA/DB exposé au client.

## Checklist agent (avant de proposer un diff)

- [ ] Périmètre respecté (table ci-dessus)
- [ ] `docs/api-contract.md` à jour si surface HTTP / JSON touchée
- [ ] ACL propriétaire préservée sur documents / chunks / chat
- [ ] Pas de secret introduit ; `.env.example` mis à jour si nouvelle variable
- [ ] Coverage backend lignes ≥ 80 % (`./scripts/test_backend_coverage.sh`) si code `backend/` touché
- [ ] Décision contraire à une ADR ? → documenter ou demander, ne pas contourner
