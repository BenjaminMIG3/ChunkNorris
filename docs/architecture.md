# Architecture ChunkNorris

> Vue d’ensemble pour humains et agents. Le contrat HTTP reste dans [`api-contract.md`](api-contract.md).

## Vue logique (profondeur d’abord)

Chaîne unique (pas d’éventail de modules frères) :

```text
[SPA] ──Bearer──► [Laravel]
└─ 1 Auth
   └─ 1.1 users
      └─ 1.2 register + e-mail
         └─ 1.3 login Bearer
            └─ 1.4 profil / MDP
               └─ 1.5 durcissement
                  └─ 1.6 preuves
                     └─ 2 Documents + ACL
                        └─ 2.1 schéma documents
                           └─ 2.2 policy owner
                              └─ 2.3 upload privé
                                 └─ 2.4 CRUD + download
                                    └─ 2.5 delete cascade
                                       └─ 2.6 preuves
                                          └─ 3 Pont RAG
                                             └─ 3.1 statuts
                                                └─ 3.2 chunks
                                                   └─ 3.3 job ingest
                                                      │  └─ extract → chunk → embed → store (+ user_id)
                                                      └─ 3.4 API statut
                                                         └─ 3.5 preuves
                                                            └─ 4 Chat
                                                               └─ 4.1 conversations
                                                                  └─ 4.2 question
                                                                     │  └─ embed → top-K owner → LLM → sources|refus
                                                                     └─ 4.3 historique
                                                                        └─ 4.4 erreurs IA UX
                                                                           └─ 4.5 preuves
                                                                              └─ 5 Élargir
                                                                                 └─ crédits → admin → audit → prod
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
| Extracteurs PDF/DOCX, chunking avancé, embeddings, LLM | IA | Ports PHP (`DocumentTextExtractor`, `TextChunker`, `EmbeddingProvider`, `LlmClient`) ; orchestration + retrieval owner-scoped = Backend |
| SPA, client OpenAPI | Frontend | Consomme `/docs/api.json` |
| Docker Compose, Apache/PHP images, `.env` racine | Backend | Runtime ADR-013 ; SPA buildée dans image Apache (prod) ; un seul `.env` (ADR-012) |

## Données (MLD figé)

Schéma créé via migrations Laravel (`backend/database/migrations/2026_12_11_1400*`).

| Domaine | Tables |
|---------|--------|
| Auth / compte | `users` (+ `role`, `disabled_at`, `credit_balance`), `user_billing_profiles` |
| Documents / RAG | `documents`, `chunks` (`embedding` = MariaDB `VECTOR(EMBED_DIM)` ; SQLite = longText tests) |
| Chat | `conversations`, `messages`, `message_sources` |
| TVA / catalogue | `tax_regimes`, `products` |
| Paiement | `purchases`, `payments`, `payment_webhook_events` |
| Facture | `invoice_sequences`, `invoices`, `invoice_parties`, `invoice_lines` |
| Crédits / IA / audit | `credit_ledger`, `pricing_rates`, `ai_usage`, `audit_logs` |

Structure seule : `php artisan migrate` (pas de seed requis).  
Seeder TVA optionnel plus tard : `TaxRegimeSeeder`.

Config associée : `backend/config/chunknorris.php` + variables `BILLING_*` / `EMBED_DIM` dans [`.env.example`](../.env.example).

## Frontières anti-couplage

- LLM et embeddings = **deux** configs ; le métier Laravel n’importe pas un SDK provider en dur.
- La SPA ne parle qu’à l’API REST (pas d’accès DB / stockage fichiers).
- Le service RAG ne lit jamais un document hors filtre propriétaire.
