---
name: Backend Documents B
overview: Plan 2/5 — Documents + ACL (Holly B / README §2). Démarre uniquement après Plan 1 Auth vert. Ne touche ni ingest IA, ni chat, ni crédits.
todos:
  - id: docs-contract
    content: Figer contrat Documents dans api-contract.md + Scramble
    status: completed
  - id: docs-model-policy
    content: Model Document + DocumentPolicy + tests 403
    status: completed
  - id: docs-upload
    content: POST multipart TXT/PDF/DOCX → storage privé
    status: completed
  - id: docs-crud-download
    content: list/show/patch + download stream ACL
    status: completed
  - id: docs-delete-tests
    content: DELETE fichier + Feature CRUD/ACL
    status: completed
  - id: docs-holly-swagger
    content: "DoD : Holly Tree B.* → done + /docs/api Documents visible"
    status: completed
isProject: false
---

# Plan 2 — Documents + ACL (B)

## Début / fin

| | |
|--|--|
| **Début** | Plan 1 Auth (A.2) entièrement vert |
| **Fin** | CRUD documents + download + delete fichier + Feature ACL 403 verts |
| **Hors scope** | Job ingest, chunks métier, chat, crédits, admin |

## Déjà fait (ne pas refaire)

- Migration `documents` (A.0 / Holly `done`)
- Auth Bearer utilisable (prérequis Plan 1)

## Travaux

1. **Contrat** — Figer section Documents dans [`docs/api-contract.md`](docs/api-contract.md) + Scramble (même changement que les routes).
2. **Model + Policy** — `Document` + `User::documents()` ; `DocumentPolicy` view/update/delete ; 403 si `user_id !== auth.id` (ADR-001).
3. **Upload** — `POST /api/documents` multipart ; MIME/taille ; TXT, PDF texte, DOCX ; écriture `storage/app/private/...` ; status défaut `pending`.
4. **CRUD + download** — `GET` liste (paginée) / show / `PATCH` titre-description ; `GET .../download` stream + ACL.
5. **Delete + preuves** — `DELETE` : fichier disque ; hook/notifier pont IA **stub** seulement (implémentation réelle = Plan 3) ; Feature upload→CRUD→download→delete + user B ne touche pas doc A.

## Critère de sortie (DoD — obligatoire)

1. **Tests** — Feature Documents + ACL 403 verts.
2. **Swagger / Scramble** — endpoints Documents dans `/docs/api` + section figée dans `docs/api-contract.md` (même PR/changement).
3. **Holly Tree** — `ChunkNorris` → Backend → **B.*** (feuilles livrées) en `done`.
4. **Périmètre** — aucune route chat / job ingest réel.
