# Déploiement production — VPS Debian

Guide pas à pas pour installer **ChunkNorris** sur un VPS **Debian 13** (stack imposée : Apache 2, PHP-FPM, MariaDB, HTTPS Let’s Encrypt).

Scripts utilisés :

| Script | Rôle |
|--------|------|
| [`scripts/setup_backend.sh --prod`](../scripts/setup_backend.sh) | Apache, PHP-FPM, MariaDB, Laravel, vhost API |
| [`scripts/setup_frontend.sh --prod`](../scripts/setup_frontend.sh) | Node/npm si besoin + `npm run build` → `frontend/dist` |

Un seul [`.env`](../.env.example) à la **racine** du dépôt (jamais committer).

---

## 0. Prérequis

- VPS Debian 13 (ou Debian récent / Ubuntu LTS compatible)
- Accès SSH avec un utilisateur **sudo** (ne pas tout faire en `root`)
- Domaine pointant vers l’IP du VPS (`A` / `AAAA`)
- Ports **80** et **443** ouverts (firewall hébergeur + `ufw` si activé)
- Compte GitHub (clone du dépôt)
- Clés IA (`LLM_*`, `EMBED_*`) et optionnellement Stripe **live** (`sk_live_…`)

Valeurs à préparer (équipe EPITA) :

| Variable | Exemple |
|----------|---------|
| `SERVER_NAME` | `chunknorris.example.com` |
| `APP_URL` / `FRONTEND_URL` / `VITE_API_URL` | `https://chunknorris.example.com` |
| `VPS_PROD_URL` / `VPS_PROD_IP` | URL + IP publiques |
| `DB_PASSWORD` | mot de passe MariaDB fort |

---

## 1. Première connexion & durcissement minimal

```bash
ssh USER@VPS_IP
sudo apt-get update && sudo apt-get upgrade -y
sudo apt-get install -y git curl ca-certificates ufw fail2ban
```

Firewall (si tu utilises `ufw`) :

```bash
sudo ufw allow OpenSSH
sudo ufw allow 80/tcp
sudo ufw allow 443/tcp
sudo ufw enable
sudo ufw status
```

Créer un utilisateur dédié si besoin :

```bash
sudo adduser chunknorris
sudo usermod -aG sudo chunknorris
# reconnecte-toi en chunknorris
```

---

## 2. Cloner le dépôt

```bash
sudo mkdir -p /var/www
sudo chown "$USER":"$USER" /var/www
cd /var/www
git clone https://github.com/OWNER/ChunkNorris.git
cd ChunkNorris
```

Branche de prod (ex. `main`) :

```bash
git checkout main
git pull --ff-only
```

---

## 3. Configurer `.env` (production)

```bash
cp .env.example .env
nano .env   # ou vim
```

Renseigner **au minimum** :

```env
APP_NAME=ChunkNorris
APP_ENV=production
APP_DEBUG=false
APP_URL=https://TON_DOMAINE

SERVER_NAME=TON_DOMAINE
FRONTEND_URL=https://TON_DOMAINE
SANCTUM_STATEFUL_DOMAINS=TON_DOMAINE,www.TON_DOMAINE

VITE_API_URL=https://TON_DOMAINE
VITE_APP_NAME=ChunkNorris

DB_CONNECTION=mariadb
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=chunknorris
DB_USERNAME=chunknorris_user
DB_PASSWORD=MOT_DE_PASSE_FORT

QUEUE_CONNECTION=database
CACHE_STORE=database
SESSION_DRIVER=database
LOG_LEVEL=error

# IA (obligatoire pour RAG réel)
LLM_PROVIDER=...
LLM_API_URL=...
LLM_API_KEY=...
LLM_MODEL=...
EMBED_PROVIDER=...
EMBED_API_URL=...
EMBED_API_KEY=...
EMBED_MODEL=...
EMBED_DIM=1536

# Stripe (prod) — optionnel au premier go-live
STRIPE_SECRET_KEY=sk_live_...
STRIPE_PUBLISHABLE_KEY=pk_live_...
STRIPE_WEBHOOK_SECRET=whsec_...   # créé à l’étape 9
STRIPE_SUCCESS_PATH=/credits?checkout=success
STRIPE_CANCEL_PATH=/credits?checkout=cancel

# Métadonnées projet
GITHUB_URL=https://github.com/OWNER/ChunkNorris
VPS_PROD_URL=https://TON_DOMAINE
VPS_PROD_IP=IP_PUBLIQUE
```

`APP_KEY` : laissé vide → généré par `setup_backend.sh --prod`.

---

## 4. Setup backend (`--prod`)

```bash
cd /var/www/ChunkNorris
chmod +x scripts/setup_backend.sh scripts/setup_frontend.sh
./scripts/setup_backend.sh --prod
```

Ce script (Debian) :

1. Installe Apache, PHP-FPM, extensions, MariaDB, Composer
2. Crée / configure la base et l’utilisateur DB
3. `composer install --no-dev --optimize-autoloader`
4. Force `APP_ENV=production`, `APP_DEBUG=false`
5. Migrations Laravel
6. Génère le VirtualHost API → `backend/public`
7. Active le site Apache + reload

Vérifications :

```bash
curl -fsS http://TON_DOMAINE/api/health
# → {"status":"ok"}

curl -fsS -o /dev/null -w "%{http_code}\n" http://TON_DOMAINE/docs/api
```

Sécuriser MariaDB (une fois) :

```bash
sudo mariadb-secure-installation
```

---

## 5. Setup frontend (`--prod`)

```bash
cd /var/www/ChunkNorris
./scripts/setup_frontend.sh --prod
```

Produit `frontend/dist/` (SPA buildée avec `VITE_API_URL` du `.env`).

### Servir la SPA + l’API sur le même domaine

Le vhost généré pointe uniquement sur `backend/public`. Pour la démo HTTPS unique, ajoute un vhost (ou remplace) qui :

- sert `frontend/dist` en DocumentRoot ;
- laisse `/api` et `/docs` à Laravel.

Exemple à adapter (`/etc/apache2/sites-available/chunknorris-spa.conf`) :

```apache
<VirtualHost *:80>
    ServerName TON_DOMAINE

    DocumentRoot /var/www/ChunkNorris/frontend/dist

    <Directory /var/www/ChunkNorris/frontend/dist>
        Options -Indexes +FollowSymLinks
        AllowOverride All
        Require all granted
        # SPA React Router
        FallbackResource /index.html
    </Directory>

    Alias /api /var/www/ChunkNorris/backend/public/index.php
    Alias /docs /var/www/ChunkNorris/backend/public/index.php

    # Mieux : ProxyPassMatch vers le front controller Laravel
    <Directory /var/www/ChunkNorris/backend/public>
        Options -Indexes +FollowSymLinks
        AllowOverride All
        Require all granted
    </Directory>

    RewriteEngine On
    # API + OpenAPI → Laravel public
    RewriteRule ^/api(/.*)?$ /var/www/ChunkNorris/backend/public/index.php [L,PT]
    RewriteRule ^/docs(/.*)?$ /var/www/ChunkNorris/backend/public/index.php [L,PT]

    <FilesMatch "\.php$">
        SetHandler "proxy:unix:/run/php/php-fpm.sock|fcgi://localhost"
    </FilesMatch>

    ErrorLog ${APACHE_LOG_DIR}/chunknorris-error.log
    CustomLog ${APACHE_LOG_DIR}/chunknorris-access.log combined
</VirtualHost>
```

> Ajuste le socket PHP-FPM (`ls /run/php/php*-fpm.sock`). Active `rewrite` / `proxy_fcgi` si besoin :

```bash
sudo a2enmod rewrite proxy_fcgi setenvif
sudo a2ensite chunknorris-spa.conf
sudo apache2ctl configtest
sudo systemctl reload apache2
```

Alternative simple (2 hôtes) : `api.TON_DOMAINE` → Laravel ; `TON_DOMAINE` → `frontend/dist` (alors `VITE_API_URL=https://api.TON_DOMAINE`).

---

## 6. HTTPS (Let’s Encrypt)

DNS doit déjà résoudre vers le VPS.

```bash
sudo apt-get install -y certbot python3-certbot-apache
sudo certbot --apache -d TON_DOMAINE
# optionnel : -d www.TON_DOMAINE
```

Puis mets à jour `.env` si ce n’est pas déjà en `https://` :

```bash
# APP_URL, FRONTEND_URL, VITE_API_URL, VPS_PROD_URL
cd /var/www/ChunkNorris/backend
php artisan config:cache
```

Renouvellement : timer systemd Certbot (déjà géré après install). Test :

```bash
sudo certbot renew --dry-run
curl -fsS https://TON_DOMAINE/api/health
```

---

## 7. Filesystem Laravel & permissions

```bash
cd /var/www/ChunkNorris
sudo chown -R "$USER":www-data backend/storage backend/bootstrap/cache
sudo chmod -R 775 backend/storage backend/bootstrap/cache

# Storage documents / factures
php backend/artisan storage:link 2>/dev/null || true
```

Vérifie que PHP-FPM tourne sous `www-data` et peut écrire dans `storage/app`.

---

## 8. Queue worker (ingestion async + jobs)

`QUEUE_CONNECTION=database` → un worker permanent est **obligatoire** en prod (ADR-006).

Créer `/etc/supervisor/conf.d/chunknorris-worker.conf` :

```ini
[program:chunknorris-worker]
process_name=%(program_name)s_%(process_num)02d
command=php /var/www/ChunkNorris/backend/artisan queue:work database --sleep=1 --tries=3 --max-time=3600
autostart=true
autorestart=true
stopasgroup=true
killasgroup=true
user=www-data
numprocs=1
redirect_stderr=true
stdout_logfile=/var/log/chunknorris-worker.log
stopwaitsecs=3600
```

```bash
sudo apt-get install -y supervisor
sudo mkdir -p /var/log
sudo touch /var/log/chunknorris-worker.log
sudo chown www-data:www-data /var/log/chunknorris-worker.log
sudo supervisorctl reread
sudo supervisorctl update
sudo supervisorctl status chunknorris-worker:*
```

Après chaque `git pull` / deploy :

```bash
sudo supervisorctl restart chunknorris-worker:*
```

---

## 9. Stripe (production)

1. Dashboard Stripe → mode **Live** → API keys → `STRIPE_SECRET_KEY` / `STRIPE_PUBLISHABLE_KEY` dans `.env`
2. **Developers → Webhooks → Add endpoint**
   - URL : `https://TON_DOMAINE/api/webhooks/stripe`
   - Events : `checkout.session.completed`, `checkout.session.expired`,
     `payment_intent.payment_failed`, `charge.refunded`, `charge.dispute.created`
3. Copier le **Signing secret** `whsec_…` → `STRIPE_WEBHOOK_SECRET`
4. Recacher la config :

```bash
cd /var/www/ChunkNorris/backend
php artisan config:cache
```

Catalogue crédits : déjà seedable

```bash
php artisan db:seed --class=ProductCatalogSeeder --force
```

---

## 10. Seed démo (optionnel)

```bash
cd /var/www/ChunkNorris/backend
php artisan db:seed --force
# DemoUserSeeder + ProductCatalogSeeder
```

Change immédiatement les mots de passe des comptes démo.

---

## 11. Checklist go-live

| Contrôle | Commande / action |
|----------|-------------------|
| Health | `curl -fsS https://TON_DOMAINE/api/health` |
| OpenAPI | navigateur → `/docs/api` |
| SPA | page d’accueil HTTPS, assets OK |
| Auth | register / login Bearer |
| Upload + ingest | document → statut `ready` (worker up) |
| Chat | question + sources ; solde crédits décrémenté |
| Stripe | checkout test live / sandbox selon clés |
| Logs | `sudo tail -f /var/log/apache2/chunknorris-error.log` |
| Worker | `sudo supervisorctl status` |
| Debug off | `APP_DEBUG=false` dans `.env` |

---

## 12. Mise à jour (redeploy)

```bash
cd /var/www/ChunkNorris
git pull --ff-only

cd backend
composer install --no-dev --optimize-autoloader
php artisan migrate --force
php artisan config:cache
php artisan route:cache
php artisan view:cache 2>/dev/null || true

cd ../frontend
npm ci
npm run build

sudo supervisorctl restart chunknorris-worker:*
sudo systemctl reload apache2
```

Si le `.env` change : `php artisan config:cache` **obligatoire**.

---

## 13. Sauvegardes (minimum)

**MariaDB** (cron quotidien) :

```bash
sudo mkdir -p /var/backups/chunknorris
# crontab -e (user root)
0 3 * * * mysqldump -u chunknorris_user -p'MOT_DE_PASSE' chunknorris | gzip > /var/backups/chunknorris/db-$(date +\%F).sql.gz
```

**Fichiers** : `backend/storage/app` (documents + factures PDF/XML).

```bash
0 4 * * * tar -czf /var/backups/chunknorris/storage-$(date +\%F).tar.gz -C /var/www/ChunkNorris/backend/storage app
```

Conserver ≥ 7 jours, tester une restauration une fois.

Dump schéma livrable projet :

```bash
./scripts/dump_schema.sql.sh   # si présent / adapté
```

---

## 14. Dépannage rapide

| Symptôme | Piste |
|----------|--------|
| 500 Laravel | `tail` log Apache + `backend/storage/logs/laravel.log` ; permissions `storage/` |
| CORS / Sanctum | `FRONTEND_URL` + `SANCTUM_STATEFUL_DOMAINS` = domaine HTTPS exact |
| SPA blanche | `VITE_API_URL` mauvais **au moment du build** → rebuild `--prod` |
| Jobs bloqués | `supervisorctl status` ; table `jobs` / `failed_jobs` |
| Webhook Stripe 400 | mauvais `STRIPE_WEBHOOK_SECRET` ; URL HTTPS publique |
| Chat 402 | solde crédits ; seed packs / achat |
| Chat 503 | `LLM_*` / service IA |

---

## 15. Récap commandes « from scratch »

```bash
# Sur le VPS (user sudo)
sudo apt-get update && sudo apt-get upgrade -y
cd /var/www && git clone https://github.com/OWNER/ChunkNorris.git && cd ChunkNorris
cp .env.example .env && nano .env          # voir §3
./scripts/setup_backend.sh --prod
./scripts/setup_frontend.sh --prod
# Configurer Apache SPA+API (§5) puis :
sudo certbot --apache -d TON_DOMAINE
# Supervisor worker (§8)
# Stripe webhook (§9)
curl -fsS https://TON_DOMAINE/api/health
```

Références : [`README.md`](../README.md), [`docs/api-contract.md`](api-contract.md), [`docs/architecture.md`](architecture.md), [`.env.example`](../.env.example).
