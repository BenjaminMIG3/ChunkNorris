# Décisions (ADR courts)

> Format : **Décision** → **Pourquoi** → **Conséquence**.  
> Un agent ne remet pas en cause une entrée sans proposition écrite + accord équipe.

## ADR-001 — Mono-utilisateur côté données

- **Décision** : chaque utilisateur n’interroge que ses propres documents.
- **Pourquoi** : exigence cahier des charges ; limite le risque de fuite RAG.
- **Conséquence** : toute requête documents / chunks / chat filtre par `user_id`. Multi-entreprises / partage = bonus explicite, pas le défaut.

## ADR-002 — Embeddings et LLM séparés

- **Décision** : variables `EMBED_*` et `LLM_*` distinctes ; providers interchangeables.
- **Pourquoi** : cahier des charges ; coûts et modèles différents ; swap sans toucher au métier.
- **Conséquence** : pas de provider hardcodé ; pas de fusion des configs.

## ADR-003 — Stockage vectoriel MariaDB VECTOR

- **Décision** : privilégier MariaDB VECTOR pour les embeddings.
- **Pourquoi** : stack imposée MariaDB ; un seul datastore opérationnel pour le projet.
- **Conséquence** : FULLTEXT seul = insuffisant pour le RAG ; ANN / hybride = bonus.

## ADR-004 — Auth API Bearer (Sanctum)

- **Décision** : API consommée avec token Bearer Sanctum (session cookie SPA ≠ contrat API public).
- **Pourquoi** : front découplé, démo et clients futurs ; aligné livrable « API REST Bearer ».
- **Conséquence** : documenter auth dans le contrat API ; CORS / `SANCTUM_STATEFUL_DOMAINS` cohérents avec `FRONTEND_URL`.

## ADR-005 — OpenAPI via Scramble comme source typée front

- **Décision** : le front se base sur `/docs/api` et `/docs/api.json`.
- **Pourquoi** : évite la dérive des types quand plusieurs agents codent.
- **Conséquence** : tout endpoint livré doit apparaître dans Scramble ; [`api-contract.md`](api-contract.md) résume les contrats stables.

## ADR-006 — Ingestion asynchrone

- **Décision** : extract / chunk / embed via queues ; statuts visibles côté API.
- **Pourquoi** : PDF/DOCX + embeddings = latence ; UX non bloquante.
- **Conséquence** : jobs + supervisor/cron en prod ; le chat n’utilise que les docs `ready`.

## ADR-007 — Réponse RAG anti-hallucination

- **Décision** : prompt strict ; citations de sources ; refus si aucun chunk pertinent.
- **Pourquoi** : exigence métier + soutenance (cas sans réponse).
- **Conséquence** : pas de connaissance paramétrique du LLM présentée comme issue des documents.

## ADR-008 — Erreurs IA non techniques côté UI

- **Décision** : quota, timeout, indispo → messages utilisateur stables ; logs détaillés côté serveur.
- **Pourquoi** : UX PME ; sécurité (pas de fuite stack/provider).
- **Conséquence** : mapping d’erreurs dans l’API ; le front n’affiche pas les traces brutes.

## ADR-009 — `user_id` dénormalisé sur `chunks`

- **Décision** : chaque chunk porte `document_id` **et** `user_id`.
- **Pourquoi** : filtre owner-scoped du retrieval vectoriel sans JOIN (ADR-001).
- **Conséquence** : à l’ingest, recopier le `user_id` du document ; cascade delete depuis document/user.

## ADR-010 — Facturation atomisée + Stripe-ready

- **Décision** : `user_billing_profiles` ; `purchase` ≠ `payment` ≠ `invoice` ; parties dans `invoice_parties` ; TVA via `tax_regimes` ; Factur-X/UBL depuis snapshots ; webhooks idempotents (`payment_webhook_events`).
- **Pourquoi** : mentions fiscales FR / EN 16931 ; paiement simulé puis Stripe Sandbox sans reschema.
- **Conséquence** : pas de hard-delete user s’il a des factures ; fulfillment uniquement sur `payment.status = captured`.

## ADR-011 — Solde crédits + ledger

- **Décision** : `users.credit_balance` + mouvements immuables `credit_ledger` (pas de second compteur « free_queries »).
- **Pourquoi** : quota gratuit = bonus d’inscription en crédits ; historique auditable.
- **Conséquence** : toute conso / achat passe par une écriture ledger atomique avec le solde.

## ADR-012 — Un seul `.env` à la racine

- **Décision** : un unique `.env` / `.env.example` à la racine du dépôt ; pas de `backend/.env` ni `frontend/.env`.
- **Pourquoi** : une source de vérité pour l’équipe ; évite la dérive entre sync scripts et fichiers enfants.
- **Conséquence** : Laravel `useEnvironmentPath` (repo root) ; Vite `envDir` racine ; scripts setup n’écrivent que `/.env`.

## ADR-013 — Fournisseurs IA : Cohere (embeddings) + Scaleway (LLM), Gemini en secours LLM

- **Statut** : **proposé** (14/12/2026, pôle IA) — passe à *accepté* après les tests « 1 vecteur + 1 réponse » et accord Backend (dimension → schéma SQL).
- **Décision** :
  - `EMBED_PROVIDER` = **Cohere** — modèle **multilingue** (corpus FR), `input_type` distinct documents / requêtes.
  - `LLM_PROVIDER` = **Scaleway** (API compatible OpenAI).
  - **Gemini** = fournisseur LLM de secours, activé uniquement via `.env` (point d'accès compatible OpenAI, à confirmer).
- **Pourquoi** :
  - Fournisseurs recommandés par l'enseignant (offres gratuites : Cohere 1 000 appels/mois, Scaleway 1 M tokens offerts).
  - Quotas exploités au mieux : Cohere compte des **appels** et vectorise par lots (indexation = peu d'appels) ; la génération consomme surtout des **tokens** (prompt = top-K chunks) → crédit Scaleway.
  - Deux clients seulement à implémenter : un client embeddings Cohere + un client génération « compatible OpenAI » qui couvre Scaleway, Gemini, OpenRouter, Mistral, Ollama.
  - Démontre l'exigence « changer de fournisseur sans modifier le code métier ».
- **Alternatives écartées** :
  - Tout Cohere : un seul quota d'appels consommé deux fois par question (embed + chat) → épuisement rapide en dev.
  - Tout Scaleway : un seul client, plus simple ; **repli** si le planning se resserre.
  - Scaleway embeddings + Cohere LLM : gaspille le quota d'appels Cohere à chaque question.
- **Conséquence** :
  - **Le modèle d'embeddings est structurant** : en changer impose de re-vectoriser tous les chunks et de migrer la colonne `VECTOR(EMBED_DIM)`. Aucun secours possible côté embeddings.
  - Les formats de réponse diffèrent (usage tokens, erreurs) → normalisation dans la couche provider (suivi des coûts, §12 du sujet ; erreurs, ADR-008).
  - `.env.example` à compléter (valeurs `*_PROVIDER`, `*_MODEL`, `EMBED_DIM`) une fois les tests validés — changement transverse, accord des pôles.
- **À vérifier avant acceptation** :
  - [ ] Nom exact et dimension du modèle d'embeddings multilingue Cohere.
  - [ ] Limites de la clé d'essai Cohere (débit/minute, conditions d'usage).
  - [ ] Scaleway : carte bancaire requise ? comportement à l'épuisement du crédit ; modèles de chat disponibles.
  - [ ] Gemini : compatibilité OpenAI effective ; conditions d'usage des données sur l'offre gratuite.
  - [ ] Emplacement des tokens consommés et format d'erreur dans chaque réponse API.
