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

## ADR-014 — Fournisseurs IA : Cohere (embeddings) + Scaleway (LLM), Gemini en secours LLM

- **Statut** : **proposé** (14/12/2026, pôle IA ; mis à jour le 17/12/2026) — passe à *accepté* après le test « 1 réponse » Scaleway, le choix final du modèle d'embeddings et l'accord Backend (dimension → schéma SQL).
- **Décision** :
  - `EMBED_PROVIDER` = **Cohere** — modèle **`embed-v5.0-fast`** en **1024 dimensions** (`output_dimension: 1024`), multilingue (corpus FR), `input_type` distinct documents / requêtes.
  - `LLM_PROVIDER` = **Scaleway** (API compatible OpenAI).
  - **Gemini** = fournisseur LLM de secours, activé uniquement via `.env` (point d'accès compatible OpenAI, à confirmer).
- **Pourquoi** :
  - Fournisseurs recommandés par l'enseignant (offres gratuites : Cohere 1 000 appels/mois, Scaleway 1 M tokens offerts).
  - Quotas exploités au mieux : Cohere compte des **appels** et vectorise par lots (indexation = peu d'appels) ; la génération consomme surtout des **tokens** (prompt = top-K chunks) → crédit Scaleway.
  - Deux clients seulement : un client embeddings Cohere + le client génération « compatible OpenAI » (`OpenAiCompatibleLlmClient`, déjà livré) qui couvre Scaleway, Gemini, OpenRouter, Mistral, Ollama.
  - Démontre l'exigence « changer de fournisseur sans modifier le code métier ».
- **Alternatives écartées** :
  - Tout Cohere : un seul quota d'appels consommé deux fois par question (embed + chat) → épuisement rapide en dev.
  - Tout Scaleway : un seul client, plus simple, et compatible tel quel avec `OpenAiCompatibleEmbeddingProvider` ; **repli** si le planning se resserre.
  - Scaleway embeddings + Cohere LLM : gaspille le quota d'appels Cohere à chaque question.
- **Résultats des tests Cohere (17/12/2026, Postman)** :
  - Endpoint natif `POST https://api.cohere.com/v2/embed`, auth `Bearer`. Corps : `model`, `texts` (tableau → **un vecteur par texte**), `input_type`, `embedding_types: ["float"]`.
  - Réponse : vecteurs dans `embeddings.float[i]` (même ordre que `texts`) ; tokens dans **`meta.billed_units.input_tokens`** (4 tokens pour « bonjour » + « bonne journée »).
  - Le jeu de champs de `meta.billed_units` varie selon le modèle (`image_tokens` présent avec `embed-v5.0-fast`, absent avec `embed-multilingual-light-v3.0`) → le parsing ne doit lire que `input_tokens`.
  - Erreurs : corps JSON `{ "id", "message" }`, message destiné au développeur (jamais affiché à l'utilisateur, ADR-008).
    - Clé API invalide → **`401 Unauthorized`**, `message` = « Incorrect API key provided… » (clé masquée) → erreur de **configuration**.
    - Champ inconnu dans le corps (ex. `text` au lieu de `texts`) → `message` = « unknown field… » (code HTTP non relevé, a priori `400`) → **bug** côté client.
    - Le corps est validé **avant** l'authentification : une requête mal formée masque une clé invalide.
  - Piège : le format `inputs[].content[]` (multimodal) fusionne les textes d'un même élément en **un seul** vecteur → utiliser `texts`.
  - Modèles candidats :

    | Modèle | Dimension | Multilingue | Testé |
    |---|---|---|---|
    | `embed-multilingual-light-v3.0` | **384** (mesuré) | oui | oui |
    | `embed-multilingual-v3.0` | **1024** (mesuré) | oui | oui |
    | **`embed-v5.0-fast`** (retenu) | 256 à 2048, réglable — **1024 mesuré** avec `output_dimension: 1024` (2048 par défaut) | oui, 100+ langues dont le FR (doc Cohere) | oui |

- **Pourquoi ce modèle et cette dimension** :
  - v5 = génération la plus récente (oct. 2026), multilingue ; modèle « Matryoshka » : réduire la dimension perd peu de qualité.
  - 1024 = compromis standard : 2048 double stockage et calcul pour un gain marginal ; 256/512 n'ont d'intérêt qu'à des millions de chunks (corpus de démo ≈ quelques centaines).
- **Conséquence** :
  - **Le modèle d'embeddings est structurant** : en changer impose de re-vectoriser tous les chunks et de migrer la colonne `VECTOR(EMBED_DIM)`. Aucun secours possible côté embeddings.
  - **L'API Cohere native n'est pas au format OpenAI** (`texts` / `embeddings.float` au lieu de `input` / `data[].embedding`) : `OpenAiCompatibleEmbeddingProvider` ne peut pas l'appeler. Le pôle IA livre un `CohereEmbeddingProvider` implémentant le contrat `EmbeddingProvider`, sélectionné par `EMBED_PROVIDER=cohere`.
  - Le contrat `EmbeddingProvider::embed(array $texts)` ne distingue pas documents et requêtes : pour exploiter `input_type` (`search_document` à l'ingestion, `search_query` à la question), le contrat doit évoluer → **accord Backend requis**.
  - Convention d'URL du dépôt : `EMBED_API_URL` = URL de **base**, le client ajoute le chemin (cf. `OpenAiCompatibleEmbeddingProvider`) → pour Cohere, `EMBED_API_URL=https://api.cohere.com`, le client ajoute `/v2/embed`.
  - Le `CohereEmbeddingProvider` doit **toujours** envoyer `output_dimension` = `EMBED_DIM` : sans ce paramètre, l'API renvoie 2048 valeurs, refusées par la colonne `VECTOR(1024)`.
  - Les formats de réponse diffèrent (usage tokens, erreurs) → normalisation dans la couche provider (suivi des coûts, §12 du sujet ; erreurs, ADR-008).
  - `.env.example` (actuellement `EMBED_PROVIDER=openai_compatible`, `EMBED_DIM=1536`) à mettre à jour une fois le modèle choisi — changement transverse, accord des pôles.
- **À vérifier avant acceptation** :
  - [x] Endpoint, corps de requête et emplacement des tokens Cohere.
  - [x] Dimensions mesurées (script Postman `embeddings.float[0].length`) : light v3 = 384, v3 = 1024 ; `embed-v5.0-fast` restant.
  - [x] Choix du modèle : `embed-v5.0-fast`, 1024 dimensions (`EMBED_MODEL=embed-v5.0-fast`, `EMBED_DIM=1024`).
  - [x] Format d'erreur Cohere : clé invalide = 401 + `{id, message}` ; corps invalide = « unknown field » (code à confirmer).
  - [ ] Limites de la clé d'essai Cohere (débit/minute, conditions d'usage).
  - [ ] Scaleway : test « 1 réponse », emplacement des tokens, format d'erreur ; carte bancaire requise ? comportement à l'épuisement du crédit.
  - [ ] Gemini : compatibilité OpenAI effective ; conditions d'usage des données sur l'offre gratuite.
  - [ ] Accord Backend sur l'évolution du contrat `EmbeddingProvider` (type d'entrée document / requête).
