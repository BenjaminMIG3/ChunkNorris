#!/usr/bin/env bash
set -euo pipefail

# ==============================================================================
# ChunkNorris — setup backend uniquement (Laravel + MariaDB + Apache)
# Supporte : Arch Linux (dev) et Debian / Ubuntu (prod VPS)
# Usage    : ./scripts/setup_backend.sh [--prod]
# Ne touche PAS au frontend/
# ==============================================================================

PROD_MODE=false
if [[ "${1:-}" == "--prod" ]]; then
    PROD_MODE=true
fi

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
PROJECT_DIR="$(cd "$SCRIPT_DIR/.." && pwd)"
BACKEND_DIR="$PROJECT_DIR/backend"
ROOT_ENV="$PROJECT_DIR/.env"
ROOT_ENV_EXAMPLE="$PROJECT_DIR/.env.example"
APACHE_TEMPLATE="$SCRIPT_DIR/apache/chunknorris.conf.in"
GENERATED_VHOST="$SCRIPT_DIR/apache/chunknorris.conf"

log()  { printf "\n\033[1;34m[INFO]\033[0m %s\n" "$1"; }
ok()   { printf "\033[1;32m[OK]\033[0m %s\n" "$1"; }
warn() { printf "\033[1;33m[WARN]\033[0m %s\n" "$1"; }
err()  { printf "\033[1;31m[ERR]\033[0m %s\n" "$1" >&2; exit 1; }

is_arch() {
    [[ "$DISTRO" == "arch" || "$DISTRO_LIKE" == *"arch"* ]]
}

is_debian() {
    [[ "$DISTRO" == "debian" || "$DISTRO" == "ubuntu" || "$DISTRO_LIKE" == *"debian"* ]]
}

# Charge un fichier .env (KEY=VALUE) sans exécuter d'autre shell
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
        # Retire guillemets simples/doubles autour de la valeur
        if [[ "$val" =~ ^\"(.*)\"$ ]]; then
            val="${BASH_REMATCH[1]}"
        elif [[ "$val" =~ ^\'(.*)\'$ ]]; then
            val="${BASH_REMATCH[1]}"
        fi
        printf -v "$key" '%s' "$val"
        export "$key"
    done < "$file"
}

# Upsert KEY=VALUE dans un fichier .env (safe pour URLs / caractères spéciaux)
upsert_env() {
    local file="$1" key="$2" value="$3"
    local tmp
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

if [[ "$EUID" -eq 0 ]]; then
    err "Ne lance pas ce script en root. Lance-le avec ton utilisateur normal (sudo sera utilisé si besoin)."
fi

if [[ ! -f /etc/os-release ]]; then
    err "Impossible de détecter la distribution (/etc/os-release introuvable)."
fi

# shellcheck disable=SC1091
source /etc/os-release
DISTRO="${ID:-unknown}"
DISTRO_LIKE="${ID_LIKE:-}"

# ------------------------------------------------------------------------------
# Config projet : .env racine (placeholders à éditer à la main)
# ------------------------------------------------------------------------------
if [[ ! -f "$ROOT_ENV" ]]; then
    [[ -f "$ROOT_ENV_EXAMPLE" ]] || err "Fichier manquant : .env.example"
    cp "$ROOT_ENV_EXAMPLE" "$ROOT_ENV"
    warn "Création de .env depuis .env.example — édite-le puis relance setup si besoin."
fi

load_dotenv "$ROOT_ENV" || err "Impossible de lire $ROOT_ENV"

DB_NAME="${DB_DATABASE:-${DB_NAME:-chunknorris}}"
DB_USER="${DB_USERNAME:-${DB_USER:-chunknorris_user}}"
DB_PASS="${DB_PASSWORD:-${DB_PASS:-}}"
DB_HOST="${DB_HOST:-127.0.0.1}"
DB_PORT="${DB_PORT:-3306}"
SERVER_NAME="${SERVER_NAME:-localhost}"
FRONTEND_URL="${FRONTEND_URL:-http://localhost:5173}"
SANCTUM_STATEFUL_DOMAINS="${SANCTUM_STATEFUL_DOMAINS:-localhost,localhost:5173,127.0.0.1,127.0.0.1:5173}"
APP_URL="${APP_URL:-http://${SERVER_NAME}}"

# Mot de passe DB : prompt interactif si absent / placeholder (comme avant)
if [[ -z "$DB_PASS" || "$DB_PASS" == "CHANGE_ME" ]]; then
    read -rsp "Mot de passe pour l'utilisateur MariaDB '$DB_USER' : " DB_PASS
    echo
    [[ -z "$DB_PASS" ]] && err "Le mot de passe ne peut pas être vide."
    upsert_env "$ROOT_ENV" "DB_PASSWORD" "$DB_PASS"
    export DB_PASSWORD="$DB_PASS"
    ok "DB_PASSWORD enregistré dans .env"
fi

# ------------------------------------------------------------------------------
# Helpers Apache / PHP-FPM
# ------------------------------------------------------------------------------
# Active Xdebug en mode coverage (CLI) pour php artisan test --coverage --min=80
enable_php_xdebug_coverage() {
    local ini="${1:-/etc/php/conf.d/xdebug.ini}"
    local dir
    dir="$(dirname "$ini")"
    if [[ ! -d "$dir" ]]; then
        warn "Dossier conf.d PHP introuvable ($dir) — Xdebug non configuré."
        return 0
    fi
    log "Configuration Xdebug (mode=coverage) → $ini"
    sudo tee "$ini" >/dev/null <<'EOF'
; ChunkNorris — coverage CLI (php artisan test --coverage --min=80)
zend_extension=xdebug
xdebug.mode=coverage
EOF
    if php -m 2>/dev/null | grep -qi '^xdebug$'; then
        ok "Xdebug chargé (coverage)."
    else
        warn "Xdebug installé mais non listé par php -m — vérifie $ini"
    fi
}

detect_php_fpm_sock() {
    local sock
    for sock in \
        /run/php-fpm/php-fpm.sock \
        /run/php/php-fpm.sock \
        /run/php/php*-fpm.sock \
        /var/run/php/php*-fpm.sock \
        /var/run/php-fpm/php-fpm.sock
    do
        # shellcheck disable=SC2086
        for candidate in $sock; do
            if [[ -S "$candidate" ]]; then
                printf '%s' "$candidate"
                return 0
            fi
        done
    done

    # Fallback selon distro (socket créé au démarrage du service)
    if is_arch; then
        printf '%s' "/run/php-fpm/php-fpm.sock"
    else
        local debian_sock
        debian_sock="$(ls -1 /run/php/php*-fpm.sock 2>/dev/null | head -n1 || true)"
        if [[ -n "$debian_sock" ]]; then
            printf '%s' "$debian_sock"
        else
            printf '%s' "/run/php/php-fpm.sock"
        fi
    fi
}

ensure_apache_modules_arch() {
    local conf="/etc/httpd/conf/httpd.conf"
    [[ -f "$conf" ]] || err "httpd.conf introuvable ($conf)."

    # php-apache (mod_php) exige mpm_prefork ; on reste sur mpm_event + php-fpm
    if grep -qE '^\s*LoadModule\s+mpm_prefork_module' "$conf"; then
        sudo sed -i -E 's/^(\s*LoadModule\s+mpm_prefork_module)/#\1/' "$conf"
    fi
    if grep -qE '^\s*#\s*LoadModule\s+mpm_event_module' "$conf"; then
        sudo sed -i -E 's/^(\s*)#\s*(LoadModule\s+mpm_event_module)/\1\2/' "$conf"
    fi

    enable_httpd_module() {
        local mod="$1"   # ex: rewrite → LoadModule rewrite_module
        local so="$2"    # ex: mod_rewrite.so
        if ! grep -qE "^\s*LoadModule\s+${mod}_module" "$conf"; then
            if grep -qE "^\s*#\s*LoadModule\s+${mod}_module" "$conf"; then
                sudo sed -i -E "s|^(\s*)#\s*(LoadModule\s+${mod}_module.*)|\1\2|" "$conf"
            else
                printf 'LoadModule %s_module modules/%s\n' "$mod" "$so" \
                    | sudo tee -a "$conf" >/dev/null
            fi
        fi
    }

    enable_httpd_module rewrite mod_rewrite.so
    enable_httpd_module headers mod_headers.so
    enable_httpd_module proxy mod_proxy.so
    enable_httpd_module proxy_fcgi mod_proxy_fcgi.so
    enable_httpd_module setenvif mod_setenvif.so
    enable_httpd_module dir mod_dir.so
    enable_httpd_module mime mod_mime.so
    enable_httpd_module alias mod_alias.so

    # Inclure les vhosts
    if grep -qE '^\s*#\s*Include\s+conf/extra/httpd-vhosts\.conf' "$conf"; then
        sudo sed -i -E 's|^(\s*)#\s*(Include\s+conf/extra/httpd-vhosts\.conf)|\1\2|' "$conf"
    fi
}

disable_nginx_if_present() {
    if systemctl list-unit-files nginx.service --no-legend 2>/dev/null | grep -q nginx; then
        if systemctl is-active --quiet nginx 2>/dev/null; then
            log "Arrêt de Nginx (conflit port 80 avec Apache)..."
            sudo systemctl disable --now nginx || true
            ok "Nginx arrêté."
        fi
    fi
}

generate_vhost() {
    local sock log_dir
    sock="$(detect_php_fpm_sock)"
    if is_arch; then
        log_dir="/var/log/httpd"
    else
        log_dir="/var/log/apache2"
    fi

    [[ -f "$APACHE_TEMPLATE" ]] || err "Template Apache manquant : $APACHE_TEMPLATE"
    sudo mkdir -p "$log_dir"

    sed \
        -e "s|__SERVER_NAME__|${SERVER_NAME}|g" \
        -e "s|__PROJECT_DIR__|${PROJECT_DIR}|g" \
        -e "s|__PHP_FPM_SOCK__|${sock}|g" \
        -e "s|__LOG_DIR__|${log_dir}|g" \
        "$APACHE_TEMPLATE" > "$GENERATED_VHOST"

    ok "VirtualHost généré → $GENERATED_VHOST (socket FPM: $sock)"
}

install_vhost_arch() {
    generate_vhost
    ensure_apache_modules_arch

    sudo mkdir -p /etc/httpd/conf/vhosts
    sudo cp "$GENERATED_VHOST" /etc/httpd/conf/vhosts/chunknorris.conf

    local vhosts_extra="/etc/httpd/conf/extra/httpd-vhosts.conf"
    if [[ -f "$vhosts_extra" ]] && ! grep -q 'vhosts/chunknorris.conf' "$vhosts_extra"; then
        sudo cp "$vhosts_extra" "${vhosts_extra}.bak.chunknorris"
        # Remplace les vhosts d'exemple (DocumentRoot fantômes) par ChunkNorris
        sudo tee "$vhosts_extra" >/dev/null <<'VHOSTS'
# ChunkNorris — géré par scripts/setup_backend.sh (backup : httpd-vhosts.conf.bak.chunknorris)
Include conf/vhosts/chunknorris.conf
VHOSTS
    fi

    # Droits de parcours jusqu'au projet (souvent dans $HOME)
    local path="$PROJECT_DIR"
    while [[ "$path" != "/" ]]; do
        sudo chmod o+x "$path" 2>/dev/null || chmod o+x "$path" 2>/dev/null || true
        path="$(dirname "$path")"
    done

    sudo systemctl enable --now php-fpm
    sudo systemctl enable --now httpd
    sudo apachectl configtest
    sudo systemctl reload httpd
    ok "Apache (httpd) + PHP-FPM actifs sur Arch."
}

install_vhost_debian() {
    generate_vhost
    disable_nginx_if_present

    sudo a2enmod rewrite headers proxy proxy_fcgi setenvif alias dir mime >/dev/null
    # Conf FPM fournie par le paquet php-fpm
    if [[ -f /etc/apache2/conf-available/php*-fpm.conf ]] || compgen -G "/etc/apache2/conf-available/php*-fpm.conf" >/dev/null; then
        local fpm_conf
        fpm_conf="$(basename "$(ls /etc/apache2/conf-available/php*-fpm.conf | head -n1)")"
        sudo a2enconf "${fpm_conf%.conf}" >/dev/null || true
    fi

    sudo cp "$GENERATED_VHOST" /etc/apache2/sites-available/chunknorris.conf
    sudo a2dissite 000-default >/dev/null 2>&1 || true
    sudo a2ensite chunknorris >/dev/null

    local web_user="www-data"
    sudo chown -R "$USER:$web_user" "$BACKEND_DIR/storage" "$BACKEND_DIR/bootstrap/cache"
    sudo chmod -R 775 "$BACKEND_DIR/storage" "$BACKEND_DIR/bootstrap/cache"

    # Parcours $HOME pour DocumentRoot sous /home/...
    local path="$PROJECT_DIR"
    while [[ "$path" != "/" ]]; do
        sudo chmod o+x "$path" 2>/dev/null || true
        path="$(dirname "$path")"
    done

    local php_fpm_service
    php_fpm_service="$(systemctl list-unit-files 'php*-fpm.service' --no-legend | awk '{print $1}' | head -n1 || true)"
    if [[ -n "$php_fpm_service" ]]; then
        sudo systemctl enable --now "$php_fpm_service"
    fi

    sudo systemctl enable --now apache2
    sudo apache2ctl configtest
    sudo systemctl reload apache2
    ok "Apache2 + PHP-FPM actifs sur Debian."

    if [[ "$PROD_MODE" == true ]]; then
        warn "HTTPS : sudo apt-get install -y certbot python3-certbot-apache && sudo certbot --apache -d ${SERVER_NAME}"
    fi
}

# ------------------------------------------------------------------------------
# 1. Installation des paquets (backend uniquement)
# ------------------------------------------------------------------------------
setup_arch() {
    log "Détection : Arch Linux (dev)"
    sudo pacman -Syu --needed --noconfirm \
        apache php php-fpm composer mariadb unzip git \
        php-gd php-intl php-sqlite xdebug

    local php_ini="/etc/php/php.ini"
    if [[ -f "$php_ini" ]]; then
        log "Activation des extensions PHP dans $php_ini..."
        for ext in pdo_mysql mysqli pdo_sqlite sqlite3 bcmath curl intl zip gd; do
            sudo sed -i "s/^;extension=${ext}/extension=${ext}/" "$php_ini"
        done
        # FPM lit aussi php.ini ; s'assurer que cgi.fix_path n'est pas bloquant
        ok "Extensions PHP activées."
    fi

    # Paquet Arch livre xdebug.ini commenté — on force mode coverage
    enable_php_xdebug_coverage "/etc/php/conf.d/xdebug.ini"

    # Socket FPM clair et accessible à httpd
    local fpm_www="/etc/php/php-fpm.d/www.conf"
    if [[ -f "$fpm_www" ]]; then
        sudo sed -i -E 's|^;?listen\s*=.*|listen = /run/php-fpm/php-fpm.sock|' "$fpm_www"
        sudo sed -i -E 's|^;?listen\.owner\s*=.*|listen.owner = http|' "$fpm_www"
        sudo sed -i -E 's|^;?listen\.group\s*=.*|listen.group = http|' "$fpm_www"
        sudo sed -i -E 's|^;?listen\.mode\s*=.*|listen.mode = 0660|' "$fpm_www"
        # Pool user
        sudo sed -i -E 's|^;?user\s*=.*|user = http|' "$fpm_www"
        sudo sed -i -E 's|^;?group\s*=.*|group = http|' "$fpm_www"
    fi

    if ! sudo test -d /var/lib/mysql/mysql; then
        log "Initialisation MariaDB..."
        sudo mariadb-install-db --user=mysql --basedir=/usr --datadir=/var/lib/mysql
    fi

    sudo systemctl enable --now mariadb
    ok "MariaDB démarré."

    install_vhost_arch
}

setup_debian() {
    log "Détection : Debian / Ubuntu$([ "$PROD_MODE" = true ] && echo ' (prod)' || echo ' (dev)')"
    sudo apt-get update
    sudo DEBIAN_FRONTEND=noninteractive apt-get install -y \
        apache2 mariadb-server unzip git curl ca-certificates lsb-release \
        php-fpm php-cli php-mysql php-mbstring php-xml php-curl php-zip \
        php-bcmath php-intl php-gd

    # Xdebug : coverage local uniquement (pas en --prod)
    if [[ "$PROD_MODE" != true ]]; then
        if sudo DEBIAN_FRONTEND=noninteractive apt-get install -y php-xdebug; then
            # Debian : conf souvent dans mods-available / conf.d
            if [[ -f /etc/php/*/mods-available/xdebug.ini ]]; then
                # active via phpenmod si dispo
                if command -v phpenmod >/dev/null 2>&1; then
                    sudo phpenmod xdebug || true
                fi
            fi
            local deb_ini
            deb_ini="$(ls -1 /etc/php/*/mods-available/xdebug.ini 2>/dev/null | head -n1 || true)"
            if [[ -n "$deb_ini" ]]; then
                enable_php_xdebug_coverage "$deb_ini"
                # conf.d symlink often points here; also write cli conf.d if present
                local cli_ini
                cli_ini="$(ls -1d /etc/php/*/cli/conf.d 2>/dev/null | head -n1 || true)"
                if [[ -n "$cli_ini" ]]; then
                    enable_php_xdebug_coverage "${cli_ini}/20-xdebug.ini"
                fi
            else
                enable_php_xdebug_coverage "/etc/php/conf.d/xdebug.ini"
            fi
        else
            warn "php-xdebug absent des dépôts — coverage via ./scripts/test_backend_coverage.sh (nix)"
        fi
    fi

    # Retirer Nginx s'il était installé par une ancienne version du script
    if dpkg -l nginx 2>/dev/null | grep -q '^ii'; then
        log "Suppression de Nginx (stack imposée : Apache)..."
        sudo DEBIAN_FRONTEND=noninteractive apt-get remove -y nginx nginx-common || true
        disable_nginx_if_present
    fi

    if ! command -v composer >/dev/null 2>&1; then
        log "Installation de Composer..."
        local expected_sig actual_sig
        expected_sig="$(curl -fsSL https://composer.github.io/installer.sig)"
        php -r "copy('https://getcomposer.org/installer', '/tmp/composer-setup.php');"
        actual_sig="$(php -r "echo hash_file('sha384', '/tmp/composer-setup.php');")"
        if [[ "$expected_sig" != "$actual_sig" ]]; then
            rm -f /tmp/composer-setup.php
            err "Signature Composer invalide."
        fi
        sudo php /tmp/composer-setup.php --install-dir=/usr/local/bin --filename=composer
        rm -f /tmp/composer-setup.php
        ok "Composer installé."
    fi

    if [[ "$PROD_MODE" == true ]]; then
        sudo DEBIAN_FRONTEND=noninteractive apt-get install -y \
            certbot python3-certbot-apache || warn "Certbot : installer manuellement si absent des dépôts."
    fi

    sudo systemctl enable --now mariadb
    install_vhost_debian
}

if is_arch; then
    setup_arch
elif is_debian; then
    setup_debian
else
    err "Distribution non supportée : $DISTRO (Arch Linux ou Debian/Ubuntu requis)."
fi

# ------------------------------------------------------------------------------
# 2. Base MariaDB
# ------------------------------------------------------------------------------
log "Configuration de la base '$DB_NAME' et de l'utilisateur '$DB_USER'..."
# MariaDB 11+/13 : le client active TLS par défaut ; les certificats auto
# locaux peuvent être « not yet valid » → --skip-ssl pour l’admin local.
sudo mariadb --skip-ssl <<EOF
CREATE DATABASE IF NOT EXISTS \`${DB_NAME}\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER IF NOT EXISTS '${DB_USER}'@'127.0.0.1' IDENTIFIED BY '${DB_PASS}';
CREATE USER IF NOT EXISTS '${DB_USER}'@'localhost' IDENTIFIED BY '${DB_PASS}';
GRANT ALL PRIVILEGES ON \`${DB_NAME}\`.* TO '${DB_USER}'@'127.0.0.1';
GRANT ALL PRIVILEGES ON \`${DB_NAME}\`.* TO '${DB_USER}'@'localhost';
FLUSH PRIVILEGES;
EOF
ok "Base de données et utilisateur configurés."

# ------------------------------------------------------------------------------
# 3. Backend Laravel
# ------------------------------------------------------------------------------
IS_NEW_BACKEND=false
mkdir -p "$BACKEND_DIR"
# .gitkeep (ou dossier « vide ») bloque composer create-project
rm -f "$BACKEND_DIR/.gitkeep"

if [[ ! -f "$BACKEND_DIR/composer.json" ]]; then
    log "Création du projet Laravel (API uniquement) dans $BACKEND_DIR..."
    # Scaffold hors du dossier cible puis copie (évite "directory is not empty")
    local_tmp="$(mktemp -d /tmp/chunknorris-be.XXXXXX)"
    composer create-project laravel/laravel "$local_tmp/app"
    shopt -s dotglob nullglob
    for item in "$local_tmp/app"/*; do
        base="$(basename "$item")"
        # .env unique à la racine du dépôt — ne pas importer celui du scaffold
        if [[ "$base" == ".env" || "$base" == ".env.example" ]]; then
            continue
        fi
        rm -rf "$BACKEND_DIR/$base"
        cp -a "$item" "$BACKEND_DIR/$base"
    done
    shopt -u dotglob nullglob
    rm -rf "$local_tmp"
    [[ -f "$BACKEND_DIR/composer.json" ]] || err "Création Laravel échouée (pas de composer.json)."
    IS_NEW_BACKEND=true

    rm -f "$BACKEND_DIR/package.json" "$BACKEND_DIR/vite.config.js" "$BACKEND_DIR/database/database.sqlite"
    rm -f "$BACKEND_DIR/.env" "$BACKEND_DIR/.env.example"
    rm -rf "$BACKEND_DIR/resources/css" "$BACKEND_DIR/resources/js" "$BACKEND_DIR/node_modules"
    ok "Projet Laravel créé (API uniquement)."
else
    log "backend/ existant — installation Composer..."
    (
        cd "$BACKEND_DIR"
        if [[ "$PROD_MODE" == true ]]; then
            composer install --no-dev --optimize-autoloader
        else
            composer install
        fi
    )
fi

# .env unique à la racine (Laravel via useEnvironmentPath)
log "Configuration Laravel depuis $ROOT_ENV ..."
upsert_env "$ROOT_ENV" "APP_NAME" "ChunkNorris"
upsert_env "$ROOT_ENV" "APP_URL" "$APP_URL"
upsert_env "$ROOT_ENV" "DB_CONNECTION" "${DB_CONNECTION:-mariadb}"
upsert_env "$ROOT_ENV" "DB_HOST" "$DB_HOST"
upsert_env "$ROOT_ENV" "DB_PORT" "$DB_PORT"
upsert_env "$ROOT_ENV" "DB_DATABASE" "$DB_NAME"
upsert_env "$ROOT_ENV" "DB_USERNAME" "$DB_USER"
upsert_env "$ROOT_ENV" "DB_PASSWORD" "$DB_PASS"
upsert_env "$ROOT_ENV" "FRONTEND_URL" "$FRONTEND_URL"
upsert_env "$ROOT_ENV" "SANCTUM_STATEFUL_DOMAINS" "$SANCTUM_STATEFUL_DOMAINS"

for key in \
    LLM_PROVIDER LLM_API_URL LLM_API_KEY LLM_MODEL \
    EMBED_PROVIDER EMBED_API_URL EMBED_API_KEY EMBED_MODEL EMBED_DIM \
    RAG_TOP_K
do
    upsert_env "$ROOT_ENV" "$key" "${!key-}"
done

(
    cd "$BACKEND_DIR"
    if ! grep -qE '^APP_KEY=.+' "$ROOT_ENV"; then
        php artisan key:generate --force
    fi
    if [[ "$IS_NEW_BACKEND" == true ]]; then
        if [[ "$PROD_MODE" == false ]]; then
            php artisan migrate:fresh --force
        fi
        php artisan install:api --no-interaction
        composer require dedoc/scramble --no-interaction
        php artisan vendor:publish --provider="Dedoc\Scramble\ScrambleServiceProvider" --tag="scramble-config" --no-interaction || true
        php artisan config:publish cors --no-interaction || true
        if [[ -f config/cors.php ]]; then
            sed -i "s/'allowed_origins' => \['\*'\]/'allowed_origins' => [env('FRONTEND_URL', 'http:\/\/localhost:5173')]/g" config/cors.php
            sed -i "s/'supports_credentials' => false/'supports_credentials' => true/g" config/cors.php
        fi
        if [[ -f routes/api.php ]] && ! grep -q "'/health'" routes/api.php; then
            cat <<'ROUTE' >> routes/api.php

Route::get('/health', function () {
    return response()->json(['status' => 'ok']);
});
ROUTE
        fi
    fi
    if [[ "$PROD_MODE" == true ]]; then
        upsert_env "$ROOT_ENV" "APP_ENV" "production"
        upsert_env "$ROOT_ENV" "APP_DEBUG" "false"
        php artisan config:cache
        php artisan route:cache
    fi
    php artisan migrate --force
)
ok "Laravel configuré (.env racine) et migrations exécutées."

# ------------------------------------------------------------------------------
# 4. Permissions backend
# ------------------------------------------------------------------------------
if is_debian; then
    log "Permissions www-data sur storage/ et bootstrap/cache/..."
    sudo chown -R "$USER":www-data "$BACKEND_DIR/storage" "$BACKEND_DIR/bootstrap/cache"
    sudo chmod -R 775 "$BACKEND_DIR/storage" "$BACKEND_DIR/bootstrap/cache"
elif is_arch; then
    sudo chown -R "$USER":http "$BACKEND_DIR/storage" "$BACKEND_DIR/bootstrap/cache" 2>/dev/null \
        || sudo chown -R "$USER":"$USER" "$BACKEND_DIR/storage" "$BACKEND_DIR/bootstrap/cache"
    sudo chmod -R 775 "$BACKEND_DIR/storage" "$BACKEND_DIR/bootstrap/cache"
fi

# ------------------------------------------------------------------------------
# 5. Récap
# ------------------------------------------------------------------------------
ok "Setup backend terminé !"
echo
echo "Stack : Apache + PHP-FPM + MariaDB + Laravel"
echo "VirtualHost : $GENERATED_VHOST"
echo "API via Apache : http://${SERVER_NAME}/api/health"
echo "Docs OpenAPI   : http://${SERVER_NAME}/docs/api"
echo "Artisan (alt.) : cd $BACKEND_DIR && php artisan serve"
echo "Coverage (≥80%) : cd backend && composer test:coverage"
echo "                  ou ./scripts/test_backend_coverage.sh"
if is_arch; then
    echo "Services : sudo systemctl status httpd php-fpm mariadb"
else
    echo "Services : sudo systemctl status apache2 'php*-fpm' mariadb"
    if [[ "$PROD_MODE" == true ]]; then
        echo "Prod HTTPS : sudo certbot --apache -d ${SERVER_NAME}"
    fi
fi
warn "Pense à exécuter 'sudo mariadb-secure-installation' si ce n'est pas encore fait."
echo "Config : édite $ROOT_ENV — source de vérité du projet."
echo "Relance : ./scripts/setup_backend.sh [--prod]"
