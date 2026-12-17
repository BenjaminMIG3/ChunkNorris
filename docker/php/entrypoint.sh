#!/usr/bin/env bash
set -euo pipefail

ROOT_ENV="${ROOT_ENV:-/var/www/.env}"
BACKEND_DIR="${BACKEND_DIR:-/var/www/backend}"
APP_ENV_VALUE="${APP_ENV:-local}"

log()  { printf '\n\033[1;34m[entrypoint]\033[0m %s\n' "$1"; }
warn() { printf '\033[1;33m[entrypoint]\033[0m %s\n' "$1"; }

load_dotenv() {
    local file="$1" line key val
    [[ -f "$file" ]] || return 1
    while IFS= read -r line || [[ -n "$line" ]]; do
        line="${line%$'\r'}"
        [[ -z "$line" || "$line" =~ ^[[:space:]]*# ]] && continue
        [[ "$line" == *=* ]] || continue
        key="${line%%=*}"
        val="${line#*=}"
        key="${key%"${key##*[![:space:]]}"}"
        key="${key#"${key%%[![:space:]]*}"}"
        [[ "$key" =~ ^[A-Za-z_][A-Za-z0-9_]*$ ]] || continue
        if [[ "$val" =~ ^\"(.*)\"$ ]]; then
            val="${BASH_REMATCH[1]}"
        elif [[ "$val" =~ ^\'(.*)\'$ ]]; then
            val="${BASH_REMATCH[1]}"
        fi
        printf -v "$key" '%s' "$val"
        export "$key"
    done < "$file"
}

upsert_env() {
    local file="$1" key="$2" value="$3" tmp
    touch "$file"
    tmp="$(mktemp)"
    if grep -qE "^#?[[:space:]]*${key}=" "$file"; then
        awk -v k="$key" -v v="$value" '
            BEGIN { re = "^#?[[:space:]]*" k "=" }
            $0 ~ re { print k "=" v; next }
            { print }
        ' "$file" > "$tmp"
        mv "$tmp" "$file"
    else
        rm -f "$tmp"
        printf '%s=%s\n' "$key" "$value" >> "$file"
    fi
}

wait_for_db() {
    local i
    log "Attente MariaDB (${DB_HOST:-db}:${DB_PORT:-3306})…"
    for i in $(seq 1 60); do
        if php -r 'try {
            new PDO(
                sprintf("mysql:host=%s;port=%s;dbname=%s", getenv("DB_HOST") ?: "db", getenv("DB_PORT") ?: "3306", getenv("DB_DATABASE") ?: "chunknorris"),
                getenv("DB_USERNAME") ?: "chunknorris_user",
                getenv("DB_PASSWORD") ?: "",
                [PDO::ATTR_TIMEOUT => 2]
            );
            exit(0);
        } catch (Throwable $e) { exit(1); }' 2>/dev/null; then
            log "MariaDB prêt"
            return 0
        fi
        sleep 2
    done
    echo "[entrypoint] MariaDB injoignable après 120s" >&2
    exit 1
}

wait_for_vendor() {
    local i
    log "Attente vendor/autoload.php (service app)…"
    for i in $(seq 1 120); do
        if [[ -f vendor/autoload.php ]]; then
            log "vendor prêt"
            return 0
        fi
        sleep 2
    done
    echo "[entrypoint] vendor/autoload.php absent après 240s" >&2
    exit 1
}

ensure_vendor() {
    if [[ -f vendor/autoload.php ]]; then
        return 0
    fi

    # Queue / workers : ne pas lancer composer en parallèle du bind-mount
    if [[ "${SKIP_COMPOSER:-0}" == "1" ]]; then
        wait_for_vendor
        return 0
    fi

    log "composer install…"
    mkdir -p vendor
    # Verrou fichier : un seul composer à la fois sur le volume partagé
    (
        flock -w 300 9 || { echo "[entrypoint] timeout flock composer" >&2; exit 1; }
        if [[ ! -f vendor/autoload.php ]]; then
            if [[ "$APP_ENV_VALUE" == "production" ]]; then
                composer install --no-dev --optimize-autoloader --no-interaction --prefer-dist
            else
                composer install --no-interaction --prefer-dist
            fi
        fi
    ) 9>"vendor/.composer.lock"
}

cd "$BACKEND_DIR"

if [[ ! -f "$ROOT_ENV" ]]; then
    if [[ -f /var/www/.env.example ]]; then
        warn ".env absent — copie depuis .env.example"
        cp /var/www/.env.example "$ROOT_ENV"
    else
        echo "[entrypoint] Fichier manquant : $ROOT_ENV" >&2
        exit 1
    fi
fi

# Force DB_HOST docker si encore en localhost
if grep -qE '^DB_HOST=(127\.0\.0\.1|localhost)\s*$' "$ROOT_ENV" 2>/dev/null; then
    upsert_env "$ROOT_ENV" "DB_HOST" "db"
fi

load_dotenv "$ROOT_ENV"
APP_ENV_VALUE="${APP_ENV:-$APP_ENV_VALUE}"
export DB_HOST="${DB_HOST:-db}"
export DB_PORT="${DB_PORT:-3306}"
export DB_DATABASE="${DB_DATABASE:-chunknorris}"
export DB_USERNAME="${DB_USERNAME:-chunknorris_user}"
export DB_PASSWORD="${DB_PASSWORD:-root}"

ensure_vendor
wait_for_db

if [[ "${SKIP_KEYGEN:-0}" != "1" ]]; then
    if ! grep -qE '^APP_KEY=base64:' "$ROOT_ENV" 2>/dev/null; then
        log "Génération APP_KEY…"
        php artisan key:generate --force --ansi
    fi
else
    log "Attente APP_KEY…"
    for _ in $(seq 1 60); do
        grep -qE '^APP_KEY=base64:' "$ROOT_ENV" 2>/dev/null && break
        sleep 2
    done
    grep -qE '^APP_KEY=base64:' "$ROOT_ENV" 2>/dev/null \
        || { echo "[entrypoint] APP_KEY toujours vide" >&2; exit 1; }
fi

log "storage dirs + link + permissions…"
mkdir -p \
    storage/app/public \
    storage/app/private \
    storage/framework/cache/data \
    storage/framework/sessions \
    storage/framework/views \
    storage/logs \
    bootstrap/cache
php artisan storage:link --force --ansi 2>/dev/null || true
chown -R www-data:www-data storage bootstrap/cache 2>/dev/null || true
chmod -R ug+rwx storage bootstrap/cache 2>/dev/null || true

if [[ "${SKIP_MIGRATE:-0}" != "1" ]]; then
    log "Migrations…"
    php artisan migrate --force --ansi
else
    log "Migrations ignorées (SKIP_MIGRATE=1)"
fi

# Boutique crédits : packs/unité (updateOrCreate, sûr à relancer)
if [[ "${SKIP_SEED_CATALOG:-0}" != "1" ]]; then
    log "Catalogue produits (crédits)…"
    php artisan db:seed --class=ProductCatalogSeeder --force --ansi || log "Seed catalogue échoué (non bloquant)"
fi

# Identité vendeur facture (BILLING_SELLER_* dans .env racine) — sûr à relancer
if [[ "${SKIP_SEED_BILLING:-0}" != "1" ]]; then
    log "Identité vendeur facturation (.env)…"
    php artisan db:seed --class=BillingSellerEnvSeeder --force --ansi || log "Seed vendeur échoué (non bloquant)"
    # Recharger le shell : le seed a pu écrire le .env après le premier load_dotenv
    load_dotenv "$ROOT_ENV" || true
fi

if [[ "$APP_ENV_VALUE" == "production" && "${SKIP_CACHE:-0}" != "1" ]]; then
    log "Caches prod…"
    php artisan config:cache --ansi
    php artisan route:cache --ansi
    php artisan view:cache --ansi 2>/dev/null || true
else
    php artisan config:clear --ansi >/dev/null 2>&1 || true
fi

log "Démarrage : $*"
exec "$@"
