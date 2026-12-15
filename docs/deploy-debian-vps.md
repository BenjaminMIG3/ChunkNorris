# Déploiement production — VPS Debian (Docker Compose)

Stack **100 % conteneurisée** : Apache 2, PHP-FPM 8.3, MariaDB ≥ 11.7 (VECTOR), queue worker, SPA buildée, Certbot.

Déploiement continu : push sur la branche **`production`** → GitHub Actions SSH → `docker compose … up -d --build`.

---

## 0. Prérequis

- VPS Debian (13 recommandé) + accès SSH **sudo**
- Domaine `A`/`AAAA` → IP VPS **`217.216.77.39`** (`holy-tree.duckdns.org`)
- Ports **80** / **443** ouverts
- Compte GitHub + secrets Actions (voir §5)
- Clés IA (`LLM_*`, `EMBED_*`) et optionnellement Stripe live

| Variable | Exemple prod |
|----------|----------------|
| `VPS_PROD_IP` | `217.216.77.39` |
| `SERVER_NAME` | `benjamin.dusunceli.13h37.io` |
| `APP_URL` / `FRONTEND_URL` / `VITE_API_URL` | `https://benjamin.dusunceli.13h37.io` |
| `DB_HOST` | `db` (nom du service Compose) |
| `DB_PASSWORD` | mot de passe fort |
| Secret Actions `PROD_HOST` | `217.216.77.39` |
| Nginx edge | conf [`docker/nginx/benjamin.dusunceli.13h37.io.conf`](../docker/nginx/benjamin.dusunceli.13h37.io.conf) → `127.0.0.1:8080` |

---

## 1. Bootstrap une fois (SSH)

```bash
ssh USER@VPS_IP
sudo apt-get update && sudo apt-get upgrade -y
sudo apt-get install -y git curl ca-certificates ufw

sudo ufw allow OpenSSH
sudo ufw allow 80/tcp
sudo ufw allow 443/tcp
sudo ufw enable
```

Installer Docker + cloner (script fourni) :

```bash
# depuis une machine qui a déjà le dépôt, ou après un clone minimal :
export REPO_URL=https://github.com/OWNER/ChunkNorris.git
export BRANCH=production
export APP_DIR=/var/www/ChunkNorris
# copier scripts/vps_bootstrap_docker.sh sur le VPS puis :
bash scripts/vps_bootstrap_docker.sh
```

Le script installe Docker Engine + Compose plugin, clone `production`, et s’arrête si `.env` manque.

---

## 2. `.env` production

```bash
cd /var/www/ChunkNorris
cp .env.example .env
nano .env
```

Minimum :

```env
APP_NAME=ChunkNorris
APP_ENV=production
APP_DEBUG=false
APP_URL=https://holy-tree.duckdns.org
APP_KEY=   # laissé vide → généré au 1er démarrage du conteneur app

SERVER_NAME=holy-tree.duckdns.org
FRONTEND_URL=https://holy-tree.duckdns.org
SANCTUM_STATEFUL_DOMAINS=holy-tree.duckdns.org

VITE_API_URL=https://holy-tree.duckdns.org
VITE_APP_NAME=ChunkNorris

DB_CONNECTION=mariadb
DB_HOST=db
DB_PORT=3306
DB_DATABASE=chunknorris
DB_USERNAME=chunknorris_user
DB_PASSWORD=MOT_DE_PASSE_FORT
DB_ROOT_PASSWORD=MOT_DE_PASSE_ROOT

QUEUE_CONNECTION=database
CACHE_STORE=database
SESSION_DRIVER=database
LOG_LEVEL=error

LLM_PROVIDER=...
LLM_API_URL=...
LLM_API_KEY=...
LLM_MODEL=...
EMBED_PROVIDER=...
EMBED_API_URL=...
EMBED_API_KEY=...
EMBED_MODEL=...
EMBED_DIM=1536
```

Ne jamais committer `.env`.

---

## 3. Premier `compose up` + HTTPS

```bash
cd /var/www/ChunkNorris
docker compose -f docker-compose.yml -f docker-compose.prod.yml up -d --build

# Nginx hôte (TLS Let’s Encrypt déjà en place) → Apache Docker :8080
sudo cp docker/nginx/benjamin.dusunceli.13h37.io.conf \
  /etc/nginx/sites-available/benjamin.dusunceli.13h37.io
sudo nginx -t && sudo systemctl reload nginx

curl -fsS https://benjamin.dusunceli.13h37.io/api/health
# → {"status":"ok"}
```

HTTPS : terminé par **nginx hôte** (certificat `/etc/letsencrypt/live/benjamin.dusunceli.13h37.io/`). Le conteneur Apache écoute en HTTP sur `8080` uniquement.

---

## 4. Commandes utiles

```bash
cd /var/www/ChunkNorris
COMPOSE="docker compose -f docker-compose.yml -f docker-compose.prod.yml"

$COMPOSE ps
$COMPOSE logs -f app apache queue
$COMPOSE exec app php artisan migrate --force
$COMPOSE exec app php artisan config:cache
$COMPOSE restart queue
```

Backups manuels (courts) :

```bash
$COMPOSE exec -T db mariadb-dump -u root -p"$DB_ROOT_PASSWORD" chunknorris > backup.sql
# volume fichiers : docker volume ls | grep app_storage
```

---

## 5. GitHub Actions (auto-deploy)

Workflow : [`.github/workflows/deploy-production.yml`](../.github/workflows/deploy-production.yml)

**Trigger** : push sur `production`.

**Secrets** repository (Settings → Secrets and variables → Actions) :

| Secret | Contenu |
|--------|---------|
| `PROD_HOST` | IP ou hostname SSH du VPS |
| `PROD_USER` | user sudo/docker (ex. `chunknorris`) |
| `PROD_SSH_KEY` | clé privée OpenSSH (PEM) dont la publique est dans `~/.ssh/authorized_keys` |
| `PROD_PATH` | chemin clone (défaut doc : `/var/www/ChunkNorris`) |

Sur le VPS, la clé deploy doit pouvoir `git pull` (deploy key ou HTTPS + credential).

Après chaque deploy le workflow :

1. `git fetch` + `checkout production` + `pull --ff-only`
2. `docker compose -f docker-compose.yml -f docker-compose.prod.yml up -d --build`
3. `migrate --force` + caches Artisan

---

## 6. Stripe (prod)

1. Clés live dans `.env` (`STRIPE_*`)
2. Webhook Dashboard → `https://TON_DOMAINE/api/webhooks/stripe`
3. Events : `checkout.session.completed`, `checkout.session.expired`, `payment_intent.payment_failed`, `charge.refunded`, `charge.dispute.created`
4. `docker compose … exec app php artisan config:cache`

---

## 7. Dépannage

| Symptoôme | Piste |
|-----------|--------|
| 502 / API down | `logs app` ; FPM up ? `curl` depuis apache vers health |
| Migrate VECTOR KO | image `mariadb:11.7` + `EMBED_DIM` cohérent |
| HTTPS KO | certificats absents → `docker_certbot_init.sh` ; DNS |
| Jobs bloqués | `logs queue` ; table `jobs` / `failed_jobs` |
| Actions KO | secrets SSH, user dans groupe `docker`, `PROD_PATH` |
