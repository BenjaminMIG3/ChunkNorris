# Architecture DocuMind

> Vue d’ensemble pour humains et agents. Le contrat HTTP reste dans [`api-contract.md`](api-contract.md).

## Vue logique

```text
[SPA React] ──Bearer──► [Laravel API]
                            │
 synchrone                  ├── Auth / Users / Admin
                            ├── Documents (upload, CRUD, ACL)
                            ├── Crédits / factures / audit
                            │
 async (queues)             └── Ingestion RAG
                                  extract → chunk → embed → store
                            │
 Q&A                        └── Retrieval + LLM
                                  embed query → top-K (owner) → prompt → sources
```

## Pipeline RAG

### Ingestion (dépôt document)

1. Upload (TXT, PDF texte, DOCX) → stockage privé
2. Extraction texte
3. Chunking (taille / overlap + métadonnées doc / page)
4. Embedding **par chunk** (modèle `EMBED_*`)
5. Persistance : texte + vecteur + `document_id` + `user_id`
6. Statuts : `pending` → `processing` → `ready` | `failed`

### Question (chat)

1. Embedding de la question (**même** modèle `EMBED_*`)
2. Filtre strict `user_id` + similarité vectorielle (`RAG_TOP_K`)
3. Passage **uniquement** des chunks retenus au LLM (`LLM_*`)
4. Réponse + sources, ou « information introuvable dans vos documents »

## Ownership technique

| Module | Owner principal | Notes |
|--------|-----------------|-------|
| Auth, Sanctum, Policies, migrations | Backend | Schéma partagé avec IA pour `chunks` / vecteurs |
| Upload, fichiers, ACL documents | Backend | Suppression cascade fichiers + chunks |
| Extracteurs, chunking, embeddings, retrieval | IA | Contrat JSON / jobs avec Backend |
| SPA, client OpenAPI | Frontend | Consomme `/docs/api.json` |
| Apache, scripts setup, `.env` sync | Backend | Front build servi en prod |

## Données (cible)

Entités prévues : `users`, `documents`, `chunks` (embeddings), `conversations` / `messages`, crédits / achats / factures, `ai_usage`, `audit_logs`, rôles admin.

Détail colonnes / MLD : à figer avec le Backend puis référencer ici (lien migration ou SQL livrable).

## Frontières anti-couplage

- LLM et embeddings = **deux** configs ; le métier Laravel n’importe pas un SDK provider en dur.
- La SPA ne parle qu’à l’API REST (pas d’accès DB / stockage fichiers).
- Le service RAG ne lit jamais un document hors filtre propriétaire.
