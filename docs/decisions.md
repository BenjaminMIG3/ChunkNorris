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
- **Conséquence** : Laravel `useEnvironmentPath` (repo root) ; Vite `envDir` racine ; Compose monte `/.env` dans les conteneurs.

## ADR-013 — Runtime Docker Compose + deploy `production`

- **Décision** : local et VPS Debian démarrent via Docker Compose (Apache, PHP-FPM, MariaDB VECTOR, queue, SPA). Les scripts host `setup_*.sh` / `dev_all.sh` sont abandonnés. La prod se déploie par push sur la branche `production` (GitHub Actions SSH).
- **Pourquoi** : un seul chemin d’init sur Windows / Debian ; reproductibilité ; plus de dérive Apache/PHP/Supervisor hôtes.
- **Conséquence** : `DB_HOST=db` ; docs deploy = Compose + Certbot conteneur ; secrets Actions `PROD_*` ; pas de PHP/MariaDB host requis pour faire tourner l’app.
