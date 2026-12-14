---
name: Backend Auth A2
overview: "Plan 1/5 — Terminer A.2 Auth (profondeur complète) jusqu’aux preuves Feature vertes. Prérequis déjà faits : A.0 migrations + A.1 socle. Ne touche ni documents, ni RAG, ni chat."
todos:
  - id: auth-contract
    content: Figer schémas Auth dans docs/api-contract.md (+ Scramble)
    status: completed
  - id: auth-user-model
    content: User HasApiTokens + factory/seeder Alice/Bruno
    status: completed
  - id: auth-register-verify
    content: POST register + vérification e-mail
    status: completed
  - id: auth-bearer
    content: login / logout / GET user Bearer
    status: completed
  - id: auth-account
    content: Profil, changement MDP, forgot/reset
    status: completed
  - id: auth-hardening-tests
    content: Rate limit + Feature tests Auth
    status: completed
  - id: auth-holly-swagger
    content: "DoD : Holly Tree A.2 → done + /docs/api Auth visible"
    status: completed
isProject: false
---

# Plan 1 — Auth Bearer (A.2)

## Contexte vérifié

- Holly Tree `ChunkNorris` → arbre **Backend** : A.0 et A.1 = `done` ; A.2 entier = `todo`.
- Repo local : [`backend/routes/api.php`](backend/routes/api.php) n’a que `GET /health` + stub `GET /user` ; pas de controllers Auth ; [`User`](backend/app/Models/User.php) minimal (pas Sanctum `HasApiTokens`, pas `role`/`credit_balance`).
- Contrat Auth encore **TBD** dans [`docs/api-contract.md`](docs/api-contract.md) — à figer **dans le même changement** que le code (règle AGENTS + Scramble).

## Début / fin logique

| | |
|--|--|
| **Début** | A.0 + A.1 verts (déjà le cas) |
| **Fin** | Suite Feature Auth verte + endpoints Auth documentés OpenAPI ; checklist README 1.1→1.6 / Holly A.2.1→A.2.5 cochable |
| **Hors scope** | Documents, storage, jobs ingest, chat, crédits, admin |

## Décisions figées pour ce plan

- Auth API = Bearer Sanctum (ADR-004).
- Vérification e-mail **requise** avant login utile (Holly : « Validation e-mail »).
- Schémas JSON Auth figés dans `api-contract.md` (register/login/logout/forgot/reset/verify + profil) avant ou avec les routes — pas d’invention côté front.

## Travaux

1. **Modèle / factory** — Étendre `User` : `HasApiTokens`, fillable/casts pour `role`, `disabled_at`, `credit_balance` ; factory + seeder Alice/Bruno (Holly A.2.1).
2. **Inscription** — `POST /api/register` + FormRequest ; création user ; envoi notification vérif ; route confirmation (Holly A.2.2).
3. **Session** — `POST /api/login` → token ; `POST /api/logout` ; peaufiner `GET /api/user` ; maj Scramble + `api-contract.md` (Holly A.2.3).
4. **Compte** — lecture/MAJ profil ; changement MDP ; forgot + reset (Holly A.2.4).
5. **Durcissement** — hash (casts Laravel), messages stables, rate limit login/register/reset ; refus user `disabled_at` (Holly A.2.5).
6. **Preuves** — Feature tests : happy path + email dupliqué / mauvais MDP / token invalide / non vérifié / 401.

## Couches (rules backend)

Controllers minces → FormRequests → Actions/Services → Policies si besoin ; `declare(strict_types=1)` ; Pint ; pas de secrets.

## Critère de sortie (DoD — obligatoire)

1. **Tests** — `cd backend && php artisan test` : suite Auth verte.
2. **Swagger / Scramble** — routes Auth visibles dans `/docs/api` et `/docs/api.json` ; schémas figés dans [`docs/api-contract.md`](docs/api-contract.md) (même changement que le code).
3. **Holly Tree** — projet `ChunkNorris` → arbre **Backend** → nœuds **A.2.*** (et feuilles) passés en `done` (pas seulement le README).
4. **Périmètre** — aucune route Documents/Chat ajoutée.
