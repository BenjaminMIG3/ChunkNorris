# ChunkNorris · Interface React

L’application utilise React, TypeScript, Vite et React Router. Le navigateur communique uniquement avec Laravel. Aucun jeu de données de démonstration ne remplace une réponse en production.

## Démarrage local

Stack via **Docker Compose** (ADR-013) — voir le [guide racine](../README.md). Un seul [`.env`](../.env.example) à la racine.

```bash
cp .env.example .env   # une fois, puis éditer DB_PASSWORD / LLM_* / EMBED_*
docker compose up --build
```

| Service | URL |
|---------|-----|
| API (Apache) | http://localhost/api/health |
| OpenAPI | http://localhost/docs/api |
| SPA Vite | http://localhost:5173 |

Valeurs de développement attendues dans le fichier commun :

```dotenv
APP_URL=http://localhost
FRONTEND_URL=http://localhost:5173
VITE_API_URL=http://localhost
VITE_APP_NAME=ChunkNorris
```

Vite lit ce fichier à la construction et au démarrage. Ne jamais mettre de secret dans une variable `VITE_*`. L’interface ajoute elle-même le suffixe `/api`. Le protocole, le nom d’hôte et le port de l’interface doivent correspondre à `FRONTEND_URL` pour CORS. Redémarrer le service `frontend` (ou Vite) après modification.

Seed démo (Alice / Bruno, catalogue) depuis le conteneur app, si besoin :

```bash
docker compose exec app php artisan db:seed
```

Le contrat est décrit dans [la documentation API](../docs/api-contract.md) et dans [Scramble](http://localhost/docs/api).

## Parcours à vérifier

1. Créer un compte. Suivre le lien signé fourni par Laravel dans le courriel ou le journal de développement si le transport de courrier est configuré sur `log`. Après confirmation JSON, revenir à la connexion. Tester les identifiants invalides, la récupération du mot de passe puis la modification du profil. Un changement d’adresse nécessite une nouvelle vérification.
2. Ajouter un TXT contenant « Le délai de remboursement est de trente jours ». Attendre le statut Prêt. Modifier la description, télécharger le document, vérifier la persistance après actualisation. Avec un second compte, vérifier qu’il reste privé.
3. Demander « remboursement », ouvrir la source, reprendre le fil dans Historique. Vérifier la déduction d’un crédit et poser une question absente du corpus. Pour la soutenance, prévoir au moins 20 documents variés totalisant plusieurs dizaines de pages et tester aussi une question croisant plusieurs documents.
4. Sélectionner un pack, annuler puis confirmer un achat simulé. Contrôler le solde, les mouvements, les téléchargements PDF et XML. Si aucun pack n’est actif, vérifier avec le backend que le catalogue de test a été initialisé (`ProductCatalogSeeder`).
5. Utiliser un compte administrateur fourni par l’équipe pour vérifier les statistiques, les coûts par opération et l’activité. Réserver les essais de désactivation et de suppression à des comptes jetables. Le serveur refuse l’autosuppression et la suppression d’un utilisateur facturé.
6. Supprimer le document de test, se déconnecter et vérifier le retour à la connexion. Tester au clavier et sur mobile, notamment le menu, Échap, les formulaires et les sources. Dans le chat, Entrée envoie, Maj + Entrée ajoute une ligne.

## Architecture et limites du contrat bbf931f

- `src/services/api.ts` gère les requêtes JSON, FormData, les fichiers binaires et les erreurs. Le jeton Sanctum est stocké dans sessionStorage pour l’onglet. La déconnexion appelle Laravel et supprime la copie locale. Une réponse 401 ferme la session. Les actions payantes ne sont pas relancées automatiquement. En cas de coupure, consulter les mouvements et l’historique avant de réessayer.
- `src/services/hooks.ts` partage l’état de session et la lecture des données. Les listes de documents et leur détail vérifient les analyses en attente toutes les quatre secondes. La recherche filtre la page affichée. Les totaux du tableau de bord viennent de la pagination et du profil. L’API ne fournit pas de compteur personnel de questions sur 30 jours.
- Laravel vérifie l’adresse via une URL signée valable 60 minutes. Le renvoi exige un jeton, alors que la connexion initiale non vérifiée est refusée. Le renvoi est accessible depuis un profil connecté. Aucun renvoi anonyme n’est disponible. La réinitialisation utilise la route React `/reset-password?token=…&email=…`.
- Les services Laravel actifs sont `FakeDocumentIngestClient` et `FakeChatRagClient`. Le premier lit les octets du fichier et produit un seul passage. Le second recherche des mots. L’extraction PDF/DOCX et la recherche sémantique complète restent à fournir. Vérifier aussi la compatibilité des vecteurs simulés (au plus huit valeurs JSON) avec la colonne MariaDB VECTOR configurée. Les compteurs de tokens et les coûts sont estimés côté serveur.
- L’API ne propose ni modification ni suppression de conversations. Les citations conservent leur extrait si le document a été supprimé. Les réponses et extraits sont affichés en texte brut.
- Les paiements sont simulés. Le catalogue fournit les prix HT. Le montant TTC est fourni après l’achat. L’historique repose sur les factures et les 20 derniers mouvements. Le serveur fournit un XML simplifié dont la conformité fiscale reste à valider.
- Les administrateurs peuvent gérer les utilisateurs. La ressource utilisateur ne donne pas le statut de désactivation individuel. Aucun accès global de gestion des documents, détail de chaque consommation IA ou historique complet d’audit n’est exposé. Les statistiques donnent des agrégats et les 20 derniers événements. La journalisation de l’inscription et de la déconnexion reste à compléter côté serveur.

## Contrôles dans frontend

```bash
npm test
npm run lint
npm run format:check
npm run build
```

Les tests utilisent Node, des réponses HTTP contrôlées et le rendu React côté serveur. Les parcours avec Laravel et les vérifications visuelles nécessitent les services réels et un navigateur. Pour le déploiement, servir `dist/` en HTTPS et rediriger les routes de l’interface vers `index.html`, en laissant les routes Laravel au serveur API.
