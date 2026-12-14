---
name: Backend Pont Ingest C1
overview: Plan 3/5 — Pont ingestion Backend↔IA (Holly C.1). Après Documents verts. Orchestration + jobs + mock IA uniquement — pas d’embed/LLM métier.
todos:
  - id: ingest-status-enum
    content: Enum transitions pending/processing/ready/failed
    status: completed
  - id: ingest-port-mock
    content: Port DocumentIngestClient + fake tests
    status: completed
  - id: ingest-job
    content: Job dispatch à l’upload + maj statut
    status: completed
  - id: ingest-proofs
    content: Tests Feature/job ready|failed via mock
    status: completed
  - id: ingest-holly-swagger
    content: "DoD : Holly Tree C.1 → done + statut document dans OpenAPI"
    status: completed
isProject: false
---

# Plan 3 — Pont ingestion (C.1)

## Début / fin

| | |
|--|--|
| **Début** | Plan 2 Documents (B) vert |
| **Fin** | Machine à états document + Job dispatch + preuves mock IA (pending→processing→ready\|failed) |
| **Hors scope** | Extract/chunk/embed réels (pôle IA) ; endpoints Chat ; crédits |

## Déjà fait

- Tables `chunks` + VECTOR (A.0) ; status column sur `documents`

## Travaux

1. **Statuts** — Enum / transitions `pending` → `processing` → `ready` | `failed` ; exposés dans JSON document (ADR-006).
2. **Ports** — Interface étroite type `DocumentIngestClient` (contrat interne `ingest` dans api-contract) ; config via `.env` ; **fake/mock** en tests CI (pas de hit réseau).
3. **Job** — À l’upload (ou juste après) : dispatch job ; appelle le port ; succès → `ready` + `processed_at` ; échec → `failed` + `error_code` + log serveur (pas de détail provider au client, ADR-008).
4. **API polling** — Relecture `GET /api/documents/{id}` suffit (pas d’endpoint dédié sauf besoin contrat) ; chat interdit tant que ≠ `ready` (gardé pour Plan 4).
5. **Preuves** — Feature/job test : upload → processing → ready|failed avec mock.

## Frontière anti-couplage

Laravel n’importe pas de SDK embed ; pôle IA fournit l’implémentation réelle derrière le même port plus tard.

## Critère de sortie (DoD — obligatoire)

1. **Tests** — upload → processing → ready|failed (mock) verts.
2. **Swagger / Scramble** — champs `status` / erreurs document à jour dans `/docs/api` + `api-contract.md` (contrat interne `ingest` documenté).
3. **Holly Tree** — `ChunkNorris` → Backend → **C.1.*** en `done`.
4. **Périmètre** — pas d’endpoints Chat ; pas d’embed/LLM réel.
