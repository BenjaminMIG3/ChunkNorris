---
name: Backend Pont Chat C2
overview: Plan 4/5 — Pont Chat HTTP (Holly C.2 / README §4). Après pont ingest vert. Backend relaie retrieval/LLM via port IA ; ACL owner ; réponse answer/sources/found.
todos:
  - id: chat-contract
    content: Figer contrat Chat dans api-contract.md + Scramble
    status: completed
  - id: chat-models-acl
    content: Models conversations/messages + Policies owner
    status: completed
  - id: chat-post-message
    content: POST question via port RAG mock + sources/found
    status: completed
  - id: chat-history
    content: GET conversations + messages
    status: completed
  - id: chat-proofs
    content: Tests simple / multi-docs / found false
    status: completed
  - id: chat-holly-swagger
    content: "DoD : Holly Tree C.2 → done + /docs/api Chat visible"
    status: completed
isProject: false
---

# Plan 4 — Pont Chat HTTP (C.2)

## Début / fin

| | |
|--|--|
| **Début** | Plan 3 Pont ingest (C.1) vert |
| **Fin** | Conversations + messages + historique + Feature mock (simple / multi-docs / found:false) |
| **Hors scope** | Implémentation retrieval/LLM (pôle IA) ; crédits/admin |

## Déjà fait

- Migrations `conversations` / `messages` / `message_sources` (A.0)

## Travaux

1. **Contrat** — Figer Chat dans [`docs/api-contract.md`](docs/api-contract.md) (`answer`, `sources`, `found`) + Scramble.
2. **Models + ACL** — Conversations owner-scoped ; Policies ; filtre `user_id` strict (ADR-001).
3. **Poster question** — `POST /api/conversations` ; `POST .../messages` → port `ChatRagClient` (embed+search+generate côté IA) ; ne passe au LLM que chunks top-K owner + docs `ready` (ADR-007) ; mapping erreurs IA → messages UX stables (ADR-008).
4. **Historique** — `GET /api/conversations` ; `GET .../messages`.
5. **Preuves** — Tests avec mock IA : 1 doc ; multi-docs ; sans info → `found: false` + message métier.

## Critère de sortie (DoD — obligatoire)

1. **Tests** — mock : simple / multi-docs / `found: false` verts.
2. **Swagger / Scramble** — endpoints Chat dans `/docs/api` + contrat `answer/sources/found` figé dans `api-contract.md`.
3. **Holly Tree** — `ChunkNorris` → Backend → **C.2.*** en `done`.
4. **Périmètre** — pas de crédits/admin.
