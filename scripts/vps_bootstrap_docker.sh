#!/usr/bin/env bash
set -euo pipefail

# Bootstrap VPS Debian — Docker Engine + clone + premier up (prod)
# Usage (sur le VPS) :
#   curl -fsSL … | bash   # ou
#   ./scripts/vps_bootstrap_docker.sh
#
# Variables :
#   REPO_URL   (défaut : remote git courant / à renseigner)
#   APP_DIR    (défaut : /var/www/ChunkNorris)
#   BRANCH     (défaut : production)

APP_DIR="${APP_DIR:-/var/www/ChunkNorris}"
BRANCH="${BRANCH:-production}"
REPO_URL="${REPO_URL:-}"

log()  { printf '\n\033[1;34m[INFO]\033[0m %s\n' "$1"; }
ok()   { printf '\033[1;32m[OK]\033[0m %s\n' "$1"; }
err()  { printf '\033[1;31m[ERR]\033[0m %s\n' "$1" >&2; exit 1; }

[[ "$(id -u)" -ne 0 ]] || err "Ne pas lancer en root — utilise un user sudo"

log "Installation Docker Engine (Debian)…"
sudo apt-get update
sudo apt-get install -y ca-certificates curl git
sudo install -m 0755 -d /etc/apt/keyrings
if [[ ! -f /etc/apt/keyrings/docker.asc ]]; then
    sudo curl -fsSL https://download.docker.com/linux/debian/gpg -o /etc/apt/keyrings/docker.asc
    sudo chmod a+r /etc/apt/keyrings/docker.asc
fi

. /etc/os-release
echo "deb [arch=$(dpkg --print-architecture) signed-by=/etc/apt/keyrings/docker.asc] https://download.docker.com/linux/debian ${VERSION_CODENAME} stable" \
    | sudo tee /etc/apt/sources.list.d/docker.list > /dev/null

sudo apt-get update
sudo apt-get install -y docker-ce docker-ce-cli containerd.io docker-buildx-plugin docker-compose-plugin
sudo usermod -aG docker "$USER" || true
ok "Docker installé"

if [[ ! -d "$APP_DIR/.git" ]]; then
    [[ -n "$REPO_URL" ]] || err "REPO_URL requis pour le clone initial"
    log "Clone ${REPO_URL} → ${APP_DIR}"
    sudo mkdir -p "$(dirname "$APP_DIR")"
    sudo chown "$USER":"$USER" "$(dirname "$APP_DIR")"
    git clone -b "$BRANCH" "$REPO_URL" "$APP_DIR" || {
        git clone "$REPO_URL" "$APP_DIR"
        git -C "$APP_DIR" checkout -B "$BRANCH" "origin/${BRANCH}" 2>/dev/null \
            || git -C "$APP_DIR" checkout -B "$BRANCH"
    }
else
    log "Dépôt déjà présent — git pull"
    git -C "$APP_DIR" fetch --all --prune
    git -C "$APP_DIR" checkout "$BRANCH"
    git -C "$APP_DIR" pull --ff-only origin "$BRANCH" || true
fi

cd "$APP_DIR"
if [[ ! -f .env ]]; then
    cp .env.example .env
    echo
    echo "Édite .env (DB_PASSWORD, APP_KEY vide OK, SERVER_NAME, URLs https, LLM_*, EMBED_*) :"
    echo "  nano $APP_DIR/.env"
    echo "Puis :"
    echo "  cd $APP_DIR"
    echo "  docker compose -f docker-compose.yml -f docker-compose.prod.yml up -d --build"
    echo "  ./scripts/docker_certbot_init.sh"
    exit 0
fi

log "docker compose up (prod)…"
docker compose -f docker-compose.yml -f docker-compose.prod.yml up -d --build
ok "Stack démarrée — lance ./scripts/docker_certbot_init.sh si HTTPS pas encore actif"
