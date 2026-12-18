# Contrat API ChunkNorris

> **Référence multi-agents.** Toute évolution HTTP/JSON = mise à jour ici + routes Scramble dans le même changement.  
> Source générée : `GET /docs/api.json` · UI : `/docs/api`.

## Conventions globales

| Élément | Règle |
|---------|--------|
| Base | Préfixe `/api` |
| Auth | `Authorization: Bearer <token>` (Sanctum) sauf routes publiques |
| Content-Type | `application/json` (sauf upload multipart) |
| Erreurs | JSON : `message` (string) ; validation : `errors` (objet champ → messages) |
| ACL | Ressources documents / chat / embeddings : propriétaire uniquement (403 sinon) |
| Pas d’exposition | Stack traces, clés providers, chemins disque, SQL |

Statuts HTTP usuels : `200` / `201` / `204` · `401` · `403` · `404` · `422` · `429` · `502`/`503` (IA indispo).

---

## Schéma partagé — `User`

```json
{
  "id": 1,
  "name": "Alice Martin",
  "email": "alice@example.com",
  "email_verified_at": "2026-12-14T12:00:00+00:00",
  "role": "user", // "user" | "ceo" | "admin"
  "credit_balance": 0,
  "created_at": "2026-12-14T12:00:00+00:00",
  "updated_at": "2026-12-14T12:00:00+00:00"
}
```

Champs absents du JSON public : `password`, `remember_token`, `disabled_at`.

---

## Implémenté

### `GET /api/health` — public

```json
{ "status": "ok" }
```

### Auth

Rate limit : `throttle:auth` (5 req/min/IP) sur register, login, forgot/reset password, renvoi de vérif.

#### `POST /api/register` — public

Body : `{ "name", "email", "password", "password_confirmation" }`  
Règles : email unique ; password ≥ 8, confirmé.  
Réponse `201` :

```json
{
  "message": "Inscription réussie. Vérifiez votre adresse e-mail.",
  "user": { "...": "User" }
}
```

Pas de token tant que l’e-mail n’est pas vérifié. Envoie la notification de vérification.

#### `POST /api/login` — public

Body : `{ "email", "password" }`  
Réponse `200` :

```json
{
  "token": "<plainTextToken>",
  "token_type": "Bearer",
  "user": { "...": "User" }
}
```

| Cas | HTTP | `message` |
|-----|------|-----------|
| Identifiants invalides | `422` | via `errors.email` (« Identifiants incorrects. ») |
| E-mail non vérifié | `403` | `Veuillez vérifier votre adresse e-mail.` |
| Compte désactivé | `403` | `Compte désactivé.` |

#### `POST /api/logout` — Bearer

Réponse `204` (invalide le token courant).

#### `GET /api/user` — Bearer

Réponse `200` : objet `User` (auth sans exiger e-mail vérifié, pour permettre le renvoi de vérif).

#### `PATCH /api/user` — Bearer

Body (partiel) : `{ "name"? , "email"? }`  
Si `email` change : `email_verified_at` remis à `null` + renvoi de la notification.  
Réponse `200` : `User`.

#### `PUT /api/user/password` — Bearer

Body : `{ "current_password", "password", "password_confirmation" }`  
Réponse `200` : `{ "message": "Mot de passe mis à jour." }`

#### `GET /api/user/billing-profile` — Bearer

Profil de facturation **acheteur** (mentions client sur les factures).  
Si aucune ligne `user_billing_profiles` : valeurs par défaut dérivées du compte (`legal_name` = `name`, `email`, `country` = `FR`).  
Réponse `200` :

```json
{
  "legal_name": "PME Exemple",
  "email": "facturation@exemple.fr",
  "address_line": "10 rue de la Paix",
  "city": "Lyon",
  "postal_code": "69001",
  "country": "FR",
  "vat_number": "FR12345678901"
}
```

`stripe_customer_id` n’est jamais exposé.

#### `PUT /api/user/billing-profile` — Bearer

Body : `{ "legal_name", "email", "address_line"?, "city"?, "postal_code"?, "country", "vat_number"? }`  
`country` : code ISO 2 lettres (ex. `FR`). Upsert atomique owner-scoped.  
Réponse `200` : même schéma que le `GET`.

#### `GET /api/company` — Bearer

Informations **partagées de l’entreprise** (visibles en lecture par tous les utilisateurs authentifiés).  
Retourne l’entreprise rattachée à l’utilisateur (`company_id`), ou l’entreprise principale si non rattaché, ou des valeurs par défaut vides si aucune entreprise n’a encore été enregistrée (`country` = `"FR"`).  
Réponse `200` :

```json
{
  "id": 1,
  "legal_name": "PME Exemple",
  "email": "contact@exemple.fr",
  "address_line": "10 rue de la Paix",
  "city": "Lyon",
  "postal_code": "69001",
  "country": "FR",
  "vat_number": "FR12345678901"
}
```

#### `PUT /api/company` — Bearer + rôle `ceo`

Body : `{ "legal_name", "email", "address_line"?, "city"?, "postal_code"?, "country", "vat_number"? }`  
Réservé au rôle `ceo` (`403` sinon). Crée ou met à jour l’entreprise et rattache l’utilisateur (`company_id`).  
Réponse `200` : même schéma que `GET /api/company`.

#### `POST /api/forgot-password` — public

Body : `{ "email" }`  
Réponse `200` toujours (pas d’énumération) : `{ "message": "Si un compte existe, un e-mail de réinitialisation a été envoyé." }`

#### `POST /api/reset-password` — public

Body : `{ "token", "email", "password", "password_confirmation" }`  
Réponse `200` : `{ "message": "Mot de passe réinitialisé." }`  
Lien e-mail : `{FRONTEND_URL}/reset-password?token=…&email=…` (la SPA appelle ensuite cette API).

#### `GET /api/email/verify/{id}/{hash}` — public, URL signée

Query : `expires`, `signature` (middleware `signed`).  
- Client JSON (`Accept: application/json`) : `200` `{ "message": "Adresse e-mail vérifiée." }` (idempotent si déjà vérifié). Signature invalide / expirée : `403`.
- Navigateur (lien e-mail) : redirection `302` vers `{FRONTEND_URL}/verify-email/{id}/{hash}?expires=…&signature=…` (page SPA qui rappelle cette API en JSON).

Lien dans l’e-mail : `{FRONTEND_URL}/verify-email/{id}/{hash}?expires=…&signature=…`.

#### `POST /api/email/verification-notification` — Bearer

Renvoie la notification si non vérifié.  
Réponse `200` : `{ "message": "Lien de vérification envoyé." }`  
Déjà vérifié : `200` : `{ "message": "Adresse e-mail déjà vérifiée." }`

### Documents — Bearer

Schéma `Document` :

```json
{
  "id": 1,
  "title": "Contrat",
  "description": null,
  "original_filename": "contrat.txt",
  "mime_type": "text/plain",
  "byte_size": 1200,
  "status": "pending",
  "error_code": null,
  "processed_at": null,
  "created_at": "…",
  "updated_at": "…"
}
```

`status` : `pending` | `processing` | `ready` | `failed`.

| Méthode | Chemin | Réponse |
|---------|--------|---------|
| `GET` | `/api/documents` | pagination `data[]` Document (owner only) |
| `POST` | `/api/documents` | multipart `file` + `title?` + `description?` → `201` Document ; dispatch ingest async |
| `GET` | `/api/documents/{id}` | Document |
| `PATCH` | `/api/documents/{id}` | `title?` / `description?` |
| `DELETE` | `/api/documents/{id}` | `204` + fichier + chunks |
| `GET` | `/api/documents/{id}/download` | stream fichier |

Hors owner → `403`.

### Chat / RAG — Bearer

| Méthode | Chemin | Notes |
|---------|--------|--------|
| `GET` | `/api/conversations` | liste owner |
| `POST` | `/api/conversations` | `{ "title"? }` → `201` |
| `GET` | `/api/conversations/{id}/messages` | historique + sources |
| `POST` | `/api/conversations/{id}/messages` | `{ "content" }` → réponse RAG |

`POST .../messages` → `201` :

```json
{
  "answer": "…",
  "sources": [
    { "document_id": 1, "chunk_id": 10, "title": "…", "excerpt": "…" }
  ],
  "found": true,
  "message": { "id": 2, "role": "assistant", "content": "…", "found": true, "sources": [] }
}
```

Si rien de pertinent : `found: false`, `answer` = `Information introuvable dans vos documents`, `sources: []`.  
Débite 1 crédit. Solde insuffisant → `402`. IA indispo → `503` (message UX stable).

### Crédits — Bearer

| Méthode | Chemin | Notes |
|---------|--------|--------|
| `GET` | `/api/credits` | `{ credit_balance, ledger[] }` |
| `GET` | `/api/credits/products` | catalogue actif (unité + packs) : `type`=`credits_unit`\|`credits_pack`, HT/TVA/TTC, `price_per_credit_ht_cents` |
| `POST` | `/api/credits/checkout` | `{ product_id }` → session Stripe Checkout (`pending`) ; solde **après** webhook `captured` |
| `POST` | `/api/credits/payments/{payment}/cancel` | annule un paiement `pending` (expire session Stripe) → `failed` / `user_cancelled` |
| `POST` | `/api/credits/payments/{payment}/confirm` | repli UX : lit la session Stripe ; si `paid` → crédits + facture (idempotent) |
| `POST` | `/api/credits/purchase-simulated` | `{ product_id }` → `purchase` + `payment` (captured) + `invoice` + ledger |

Réponse checkout `201` : `{ checkout_url, purchase_id, payment_id, session_id }`.  
Stripe non configuré → `503` message UX stable.  
Cancel `200` : `{ message, payment_id, purchase_id, status }` ; hors owner → `403` ; non pending → `422`.  
Confirm `200` : `{ status, payment_id, purchase_id, credit_balance, invoice|null }` (`status`=`pending`\|`captured`\|…) ; hors owner → `403`.  
Réponse achat simulé `201` : `{ message, credit_balance, purchase_id, payment_id, invoice: { id, number, amount_ttc_cents } }`.

### Webhooks — public

| Méthode | Chemin | Notes |
|---------|--------|--------|
| `POST` | `/api/webhooks/stripe` | raw body + header `Stripe-Signature` ; `{ received: true }` ; idempotent via `payment_webhook_events` |

Événements traités : `checkout.session.completed` (paid → crédits + facture), `checkout.session.expired` / `payment_intent.payment_failed` (pending → `failed`), `charge.refunded` (reverse ledger + facture `credited`), `charge.dispute.created` (idem reverse, statut `disputed`).

À l’inscription : bonus `SIGNUP_BONUS_CREDITS` (défaut 20) via ledger `signup_bonus`.

### Factures — Bearer

| Méthode | Chemin | Notes |
|---------|--------|--------|
| `GET` | `/api/invoices` | liste owner (`data[]`) ; query `status`=`issued`\|`paid`\|`credited`\|`cancelled`, `q` recherche libellé/n° |
| `GET` | `/api/invoices/{id}/pdf` | download PDF (snapshot) |
| `GET` | `/api/invoices/{id}/xml` | download XML profil Factur-X (snapshot simplifié) |

Chaque item : `number`, `status`, `status_label`, `label` (produit), `description` (libellé clair), `credits`, `payment_method_label`, `payment_provider`, montants HT/TVA/TTC, `issued_at`.  
Hors owner → `403`. PDF/XML stockés sous `storage/app/private/invoices/{user_id}/`.

### Admin — Bearer + rôle `admin`

| Méthode | Chemin | Notes |
|---------|--------|--------|
| `GET` | `/api/admin/users` | liste paginée |
| `PATCH` | `/api/admin/users/{id}/role` | `{ "role": "user" \| "ceo" \| "admin" }` ; interdit sur soi-même (`422`) |
| `POST` | `/api/admin/users/{id}/disable` | `disabled_at` + révocation tokens |
| `DELETE` | `/api/admin/users/{id}` | hard-delete refusé si factures (`422`) |
| `GET` | `/api/admin/stats` | users/docs + `ai_usage` coûts + audit récent |

### Audit & usage IA (serveur)

Écritures `audit_logs` : `auth.login`, `document.upload`, `document.delete`, `chat.query`, `credits.purchase_simulated`, `credits.purchase_stripe`, `credits.checkout_cancelled`, `credits.refund_stripe`, `credits.chargeback_stripe`, `admin.user.disable`, `admin.user.delete`, `admin.user.role_update`.  
Écritures `ai_usage` : `ingest` (job document), `generate` (chat).

---

## Contrat Laravel ↔ service IA (interne)

Orchestration **backend** (`DocumentIngestOrchestrator`, `ChatRagOrchestrator`) ; le pôle IA branche les ports PHP (ou `AI_DRIVER=http` OpenAI-compatible).

| Port PHP | Rôle | Défaut |
|----------|------|--------|
| `DocumentTextExtractor` | extract fichier → texte | Fake (CI) / TXT natif (`http`) ; **PDF/DOCX = IA** |
| `TextChunker` | texte → chunks | `OverlappingTextChunker` (`CHUNK_SIZE` / `CHUNK_OVERLAP`) |
| `EmbeddingProvider` | textes → vecteurs `EMBED_DIM` | Fake / `OpenAiCompatibleEmbeddingProvider` |
| `LlmClient` | question + passages → réponse | Fake / `OpenAiCompatibleLlmClient` |

| Opération orchestrée | Flux |
|----------------------|------|
| ingest (job) | extract → chunk → embed → store (`user_id` + `document_id`) |
| search | embed question → top-K owner + docs `ready` (MariaDB `VEC_DISTANCE_COSINE` / cosine PHP en tests) |
| generate | passages retenus **uniquement** → LLM ; sinon « information introuvable… » |

Config : `AI_DRIVER=fake|http`, `EMBED_*`, `LLM_*`, `RAG_TOP_K`, `RAG_MIN_SCORE`.  
Aucun agent front ne consomme ce contrat interne directement.
