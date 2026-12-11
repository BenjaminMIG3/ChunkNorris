# Contrat API DocuMind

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

## Implémenté

### `GET /api/health` — public

```json
{ "status": "ok" }
```

### `GET /api/user` — Bearer

Utilisateur authentifié (forme Laravel Sanctum / modèle User — à figer ci-dessous dès le schéma profil stabilisé).

---

## À figer (ne pas inventer côté agent)

Tant qu’une section est **TBD**, proposer le schéma dans une PR / message d’équipe **avant** d’écrire le code consommateur (front ou service IA).

### Auth — TBD

| Méthode | Chemin | Notes |
|---------|--------|--------|
| `POST` | `/api/register` | email unique, validation email |
| `POST` | `/api/login` | → token Bearer |
| `POST` | `/api/logout` | invalidation token |
| `POST` | `/api/forgot-password` | |
| `POST` | `/api/reset-password` | |
| `POST` | `/api/email/verification-notification` | |

### Documents — TBD

| Méthode | Chemin | Notes |
|---------|--------|--------|
| `GET` | `/api/documents` | liste du propriétaire |
| `POST` | `/api/documents` | multipart : fichier + métadonnées |
| `GET` | `/api/documents/{id}` | |
| `PATCH` | `/api/documents/{id}` | métadonnées |
| `DELETE` | `/api/documents/{id}` | cascade fichiers + chunks |
| `GET` | `/api/documents/{id}/download` | stream sécurisé |

Champs document (cible) : `id`, `title`, `description`, `status` (`pending`\|`processing`\|`ready`\|`failed`), `created_at`, `updated_at`, …

### Chat / RAG — TBD

| Méthode | Chemin | Notes |
|---------|--------|--------|
| `GET` | `/api/conversations` | historique |
| `POST` | `/api/conversations` | créer fil |
| `POST` | `/api/conversations/{id}/messages` | question → réponse + sources |
| `GET` | `/api/conversations/{id}/messages` | |

Réponse message (cible) :

```json
{
  "answer": "…",
  "sources": [
    { "document_id": 1, "chunk_id": 10, "title": "…", "excerpt": "…" }
  ],
  "found": true
}
```

Si rien de pertinent : `found: false`, `answer` = message métier d’absence d’info, `sources: []`.

### Crédits / facturation — TBD

Packs, solde, achat simulé, factures PDF/XML, historique.

### Admin — TBD

Users (désactiver / supprimer), documents globaux, stats, coûts IA — rôle admin uniquement.

### Usage IA / audit — TBD

Journal : user, date, modèle, tokens, coût estimé ; audit : date, user, action, IP.

---

## Contrat Laravel ↔ service IA (interne)

Indépendant du HTTP public si le RAG est un service dédié. Schémas cibles à aligner avec le pôle IA :

| Opération | Entrée (concept) | Sortie (concept) |
|-----------|------------------|------------------|
| `embed` | texte(s) | vecteur(s) dim = `EMBED_DIM` |
| `ingest` | `document_id`, texte / chemin | statut job |
| `search` | `user_id`, query embed, `top_k` | chunks + scores |
| `generate` | question + passages | texte + mapping sources |
| `health` | — | ok / dépendances |

Aucun agent front ne consomme ce contrat interne directement.
