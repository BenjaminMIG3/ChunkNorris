#!/usr/bin/env bash
set -euo pipefail

# ==============================================================================
# DocuMind — setup frontend uniquement (React + Vite)
# Supporte : Arch Linux (dev) et Debian / Ubuntu (prod VPS)
# Usage    : ./scripts/setup_frontend.sh [--prod]
# Ne touche PAS au backend/
#
# Non interactif : aucune question (config via .env / defaults).
# Seule interaction possible : mot de passe sudo si Node/npm doit être installé.
# ==============================================================================

PROD_MODE=false
if [[ "${1:-}" == "--prod" ]]; then
    PROD_MODE=true
fi

# Force npm / create-vite / npx sans prompts
export CI=1
export npm_config_yes=true
export npm_config_fund=false
export npm_config_audit=false

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
PROJECT_DIR="$(cd "$SCRIPT_DIR/.." && pwd)"
FRONTEND_DIR="$PROJECT_DIR/frontend"
ROOT_ENV="$PROJECT_DIR/.env"
ROOT_ENV_EXAMPLE="$PROJECT_DIR/.env.example"
FRONTEND_ENV="$FRONTEND_DIR/.env"
FRONTEND_ENV_EXAMPLE="$FRONTEND_DIR/.env.example"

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

mkdir -p "$FRONTEND_DIR"

# ------------------------------------------------------------------------------
# .env racine (optionnel mais recommandé pour VITE_API_URL)
# ------------------------------------------------------------------------------
if [[ ! -f "$ROOT_ENV" && -f "$ROOT_ENV_EXAMPLE" ]]; then
    cp "$ROOT_ENV_EXAMPLE" "$ROOT_ENV"
    warn "Création de .env depuis .env.example"
fi
if [[ -f "$ROOT_ENV" ]]; then
    load_dotenv "$ROOT_ENV" || true
fi

# API consommée par la SPA (Vite n'expose que VITE_*)
# Défaut : artisan serve ; surcharge via .env racine (VITE_API_URL)
if [[ -z "${VITE_API_URL:-}" || "$VITE_API_URL" == "CHANGE_ME" ]]; then
    VITE_API_URL="http://localhost:8000"
fi
FRONTEND_URL="${FRONTEND_URL:-http://localhost:5173}"

# ------------------------------------------------------------------------------
# 1. Node.js + npm selon la distro
# ------------------------------------------------------------------------------
install_node_arch() {
    log "Détection : Arch Linux — installation Node.js / npm"
    sudo pacman -Syu --needed --noconfirm nodejs npm
}

install_node_debian() {
    log "Détection : Debian / Ubuntu — installation Node.js / npm"
    sudo apt-get update
    sudo DEBIAN_FRONTEND=noninteractive apt-get install -y nodejs npm ca-certificates curl
}

ensure_node() {
    if command -v node >/dev/null 2>&1 && command -v npm >/dev/null 2>&1; then
        ok "Node $(node -v) / npm $(npm -v) déjà présents"
        return 0
    fi
    if is_arch; then
        install_node_arch
    elif is_debian; then
        install_node_debian
    else
        err "Distribution non supportée : $DISTRO (Arch Linux ou Debian/Ubuntu requis)."
    fi
    command -v node >/dev/null 2>&1 || err "Node.js introuvable après installation."
    command -v npm >/dev/null 2>&1 || err "npm introuvable après installation."
    ok "Node $(node -v) / npm $(npm -v)"
}

ensure_node

# ------------------------------------------------------------------------------
# 2. Scaffold Vite React + TypeScript si besoin
# ------------------------------------------------------------------------------
scaffold_vite() {
    log "Création du projet React (Vite + TypeScript) dans frontend/..."
    local tmp app_dir
    tmp="$(mktemp -d /tmp/documind-fe.XXXXXX)"
    app_dir="$tmp/app"

    # create-vite v9+ demande linter/devtools en TTY → --no-interactive obligatoire
    (
        cd "$tmp"
        npx --yes create-vite@latest app \
            --template react-ts \
            --no-interactive \
            --no-devtools \
            --no-immediate \
            </dev/null
    )
    [[ -f "$app_dir/package.json" ]] || err "Scaffold Vite échoué (pas de package.json dans $app_dir)."

    # Ne pas écraser un .env local éventuel
    shopt -s dotglob nullglob
    for item in "$app_dir"/*; do
        local base
        base="$(basename "$item")"
        if [[ "$base" == ".env" && -f "$FRONTEND_ENV" ]]; then
            continue
        fi
        rm -rf "$FRONTEND_DIR/$base"
        cp -a "$item" "$FRONTEND_DIR/$base"
    done
    shopt -u dotglob nullglob
    rm -rf "$tmp"
    rm -f "$FRONTEND_DIR/.gitkeep"
    [[ -f "$FRONTEND_DIR/package.json" ]] || err "Copie du scaffold vers frontend/ échouée."
    ok "Scaffold Vite React-TS prêt."
}

if [[ ! -f "$FRONTEND_DIR/package.json" ]]; then
    scaffold_vite
else
    ok "frontend/package.json existant — pas de re-scaffold."
fi

# ------------------------------------------------------------------------------
# 3. .env frontend (placeholders + sync depuis .env racine)
# ------------------------------------------------------------------------------
if [[ ! -f "$FRONTEND_ENV_EXAMPLE" ]]; then
    cat > "$FRONTEND_ENV_EXAMPLE" <<'EOF'
# DocuMind frontend — copier vers .env et ajuster
# cp .env.example .env

VITE_API_URL=http://localhost:8000
VITE_APP_NAME=DocuMind
EOF
    ok "Créé $FRONTEND_ENV_EXAMPLE"
fi

if [[ ! -f "$FRONTEND_ENV" ]]; then
    cp "$FRONTEND_ENV_EXAMPLE" "$FRONTEND_ENV"
    warn "Création de frontend/.env depuis .env.example"
fi

upsert_env "$FRONTEND_ENV" "VITE_API_URL" "$VITE_API_URL"
upsert_env "$FRONTEND_ENV" "VITE_APP_NAME" "${VITE_APP_NAME:-DocuMind}"
# Aligne aussi le .env racine pour doc / cohérence
if [[ -f "$ROOT_ENV" ]]; then
    upsert_env "$ROOT_ENV" "VITE_API_URL" "$VITE_API_URL"
    upsert_env "$ROOT_ENV" "FRONTEND_URL" "$FRONTEND_URL"
fi
ok "frontend/.env synchronisé (VITE_API_URL=$VITE_API_URL)"

# ------------------------------------------------------------------------------
# 4. Dépendances npm + dev tools (OxLint + Prettier)
# ------------------------------------------------------------------------------
log "Installation des dépendances npm (non interactif)..."
(
    cd "$FRONTEND_DIR"
    if [[ -f package-lock.json ]]; then
        npm ci --no-fund --no-audit
    else
        npm install --no-fund --no-audit
    fi
    # Routeur prévu par le cahier des charges / README
    if ! npm ls react-router-dom >/dev/null 2>&1; then
        npm install --no-fund --no-audit react-router-dom
    fi
    # Dev tools : OxLint (rapide) + Prettier — pas d'ESLint par défaut
    npm install -D --no-fund --no-audit oxlint prettier
)
ok "Dépendances installées."

ensure_devtools_config() {
    if [[ ! -f "$FRONTEND_DIR/.oxlintrc.json" ]]; then
        cat > "$FRONTEND_DIR/.oxlintrc.json" <<'EOF'
{
  "$schema": "./node_modules/oxlint/configuration_schema.json",
  "plugins": ["react", "typescript"],
  "categories": {
    "correctness": "warn"
  },
  "ignorePatterns": ["dist", "node_modules"]
}
EOF
        ok "Créé frontend/.oxlintrc.json"
    fi

    if [[ ! -f "$FRONTEND_DIR/.prettierrc" && ! -f "$FRONTEND_DIR/.prettierrc.json" ]]; then
        cat > "$FRONTEND_DIR/.prettierrc.json" <<'EOF'
{
  "semi": true,
  "singleQuote": true,
  "trailingComma": "all",
  "printWidth": 100
}
EOF
        ok "Créé frontend/.prettierrc.json"
    fi

    if [[ ! -f "$FRONTEND_DIR/.prettierignore" ]]; then
        cat > "$FRONTEND_DIR/.prettierignore" <<'EOF'
dist
node_modules
coverage
package-lock.json
EOF
    fi

    (
        cd "$FRONTEND_DIR"
        npm pkg set scripts.lint="oxlint ."
        npm pkg set scripts.lint:fix="oxlint --fix ."
        npm pkg set scripts.format="prettier --write ."
        npm pkg set scripts.format:check="prettier --check ."
    )
    ok "Scripts npm : lint / lint:fix / format / format:check"
}

ensure_devtools_config

# ------------------------------------------------------------------------------
# 5. Build prod (optionnel)
# ------------------------------------------------------------------------------
if [[ "$PROD_MODE" == true ]]; then
    log "Build production (npm run build)..."
    (
        cd "$FRONTEND_DIR"
        npm run build
    )
    ok "Build → $FRONTEND_DIR/dist"
fi

# ------------------------------------------------------------------------------
# 6. Récap
# ------------------------------------------------------------------------------
ok "Setup frontend terminé !"
echo
echo "Stack : React + Vite + TypeScript"
echo "Dev tools : OxLint + Prettier (ESLint non inclus — ajouter seulement si besoin)"
echo "Dossier : $FRONTEND_DIR"
echo "Config  : $FRONTEND_ENV (VITE_API_URL=$VITE_API_URL)"
echo
echo "Dev     : cd frontend && npm run dev"
echo "          → $FRONTEND_URL"
echo "Lint    : cd frontend && npm run lint"
echo "Format  : cd frontend && npm run format"
echo "Build   : ./scripts/setup_frontend.sh --prod"
if [[ "$PROD_MODE" == true ]]; then
    echo "Dist    : $FRONTEND_DIR/dist"
fi
echo
echo "Astuce  : React DevTools = extension navigateur (Chrome/Firefox), pas un paquet npm."
