#!/usr/bin/env bash
set -euo pipefail

# ==============================================================================
# ChunkNorris — dev all-in-one : API + SPA + Stripe listen (+ webhook → .env)
# Usage : ./scripts/dev_all.sh
#         ./scripts/dev_all.sh --no-stripe
#         ./scripts/dev_all.sh --no-queue
# Ctrl+C arrête tous les processus enfants.
# ==============================================================================

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
PROJECT_DIR="$(cd "$SCRIPT_DIR/.." && pwd)"
BACKEND_DIR="$PROJECT_DIR/backend"
FRONTEND_DIR="$PROJECT_DIR/frontend"
ROOT_ENV="$PROJECT_DIR/.env"

API_HOST="${API_HOST:-127.0.0.1}"
API_PORT="${API_PORT:-8000}"
VITE_PORT="${VITE_PORT:-5173}"
STRIPE_FORWARD_URL="${STRIPE_FORWARD_URL:-http://localhost:${API_PORT}/api/webhooks/stripe}"
STRIPE_EVENTS="${STRIPE_EVENTS:-checkout.session.completed,checkout.session.expired,payment_intent.payment_failed,charge.refunded,charge.dispute.created}"

WITH_STRIPE=true
WITH_QUEUE=true
for arg in "$@"; do
    case "$arg" in
        --no-stripe) WITH_STRIPE=false ;;
        --no-queue) WITH_QUEUE=false ;;
        -h|--help)
            cat <<EOF
Usage: ./scripts/dev_all.sh [--no-stripe] [--no-queue]

  Lance php artisan serve, npm run dev, (optionnel) queue:work et stripe listen.
  Récupère le signing secret Stripe CLI et l’écrit dans /.env (STRIPE_WEBHOOK_SECRET).

Variables optionnelles : API_HOST, API_PORT, VITE_PORT, STRIPE_FORWARD_URL, STRIPE_EVENTS
EOF
            exit 0
            ;;
        *)
            printf '\033[1;31m[ERR]\033[0m Argument inconnu : %s\n' "$arg" >&2
            exit 1
            ;;
    esac
done

log()  { printf '\n\033[1;34m[INFO]\033[0m %s\n' "$1"; }
ok()   { printf '\033[1;32m[OK]\033[0m %s\n' "$1"; }
warn() { printf '\033[1;33m[WARN]\033[0m %s\n' "$1"; }
err()  { printf '\033[1;31m[ERR]\033[0m %s\n' "$1" >&2; exit 1; }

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

require_cmd() {
    command -v "$1" >/dev/null 2>&1 || err "Commande introuvable : $1"
}

port_busy() {
    local port="$1"
    if command -v ss >/dev/null 2>&1; then
        ss -ltn "sport = :$port" 2>/dev/null | grep -q ":$port"
        return $?
    fi
    return 1
}

PIDS=()
cleanup() {
    local pid
    log "Arrêt des processus…"
    for pid in "${PIDS[@]:-}"; do
        if kill -0 "$pid" 2>/dev/null; then
            kill "$pid" 2>/dev/null || true
            wait "$pid" 2>/dev/null || true
        fi
    done
}
trap cleanup EXIT
trap 'exit 130' INT TERM

[[ -f "$ROOT_ENV" ]] || err "Fichier manquant : $ROOT_ENV (cp .env.example .env)"
[[ -d "$BACKEND_DIR" ]] || err "Dossier backend/ introuvable"
[[ -d "$FRONTEND_DIR" ]] || err "Dossier frontend/ introuvable"
[[ -f "$BACKEND_DIR/artisan" ]] || err "Laravel non installé (backend/artisan manquant)"
[[ -f "$FRONTEND_DIR/package.json" ]] || err "Frontend package.json manquant"

require_cmd php
require_cmd npm

if port_busy "$API_PORT"; then
    err "Port $API_PORT déjà occupé — libère-le ou fixe API_PORT=…"
fi
if port_busy "$VITE_PORT"; then
    err "Port $VITE_PORT déjà occupé — libère-le ou fixe VITE_PORT=…"
fi

# --- Stripe webhook secret → .env ---------------------------------------------
if [[ "$WITH_STRIPE" == true ]]; then
    require_cmd stripe
    log "Récupération du Stripe webhook signing secret…"
    WHSEC="$(stripe listen --print-secret --events "$STRIPE_EVENTS" 2>/dev/null | tr -d '\r' | tail -n1)"
    [[ "$WHSEC" == whsec_* ]] || err "Impossible d’obtenir un whsec_… (stripe login ?)"

    upsert_env "$ROOT_ENV" "STRIPE_WEBHOOK_SECRET" "$WHSEC"
    ok "STRIPE_WEBHOOK_SECRET mis à jour dans .env"

    (
        cd "$BACKEND_DIR"
        php artisan config:clear --ansi >/dev/null
    )

    log "Stripe listen → $STRIPE_FORWARD_URL"
    stripe listen \
        --events "$STRIPE_EVENTS" \
        --forward-to "$STRIPE_FORWARD_URL" \
        --skip-update &
    PIDS+=("$!")
    sleep 1
    if ! kill -0 "${PIDS[-1]}" 2>/dev/null; then
        err "stripe listen a quitté immédiatement"
    fi
    ok "stripe listen PID ${PIDS[-1]}"
else
    warn "Stripe désactivé (--no-stripe)"
fi

# --- Backend ------------------------------------------------------------------
log "API Laravel → http://${API_HOST}:${API_PORT}"
(
    cd "$BACKEND_DIR"
    exec php artisan serve --host="$API_HOST" --port="$API_PORT"
) &
PIDS+=("$!")

for _ in $(seq 1 40); do
    if curl -fsS --max-time 1 "http://${API_HOST}:${API_PORT}/api/health" 2>/dev/null | grep -q '"ok"'; then
        break
    fi
    sleep 0.25
done
curl -fsS --max-time 3 "http://${API_HOST}:${API_PORT}/api/health" | grep -q '"ok"' \
    || err "API health KO sur le port $API_PORT"
ok "API up"

if [[ "$WITH_QUEUE" == true ]]; then
    log "Queue worker"
    (
        cd "$BACKEND_DIR"
        exec php artisan queue:work --sleep=1 --tries=3
    ) &
    PIDS+=("$!")
fi

# --- Frontend -----------------------------------------------------------------
if [[ ! -d "$FRONTEND_DIR/node_modules" ]]; then
    log "npm install (node_modules absent)"
    (cd "$FRONTEND_DIR" && npm install --no-audit --no-fund)
fi

log "SPA Vite → http://localhost:${VITE_PORT}"
(
    cd "$FRONTEND_DIR"
    exec npm run dev -- --host localhost --port "$VITE_PORT" --strictPort
) &
PIDS+=("$!")

echo
ok "Stack locale prête"
echo "  API     http://${API_HOST}:${API_PORT}"
echo "  OpenAPI http://${API_HOST}:${API_PORT}/docs/api"
echo "  SPA     http://localhost:${VITE_PORT}"
if [[ "$WITH_STRIPE" == true ]]; then
    echo "  Stripe  listen → $STRIPE_FORWARD_URL"
    echo "  whsec   injecté dans .env (ne pas committer)"
fi
echo
echo "Ctrl+C pour tout arrêter."

wait
