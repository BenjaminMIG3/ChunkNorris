#!/usr/bin/env bash
set -euo pipefail

# Premier certificat Let's Encrypt (prod) — à lancer UNE fois sur le VPS
# Prérequis : DNS → VPS, stack déjà up (HTTP :80), .env avec SERVER_NAME
#
# Usage :
#   ./scripts/docker_certbot_init.sh
#   EMAIL=admin@example.com ./scripts/docker_certbot_init.sh

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
PROJECT_DIR="$(cd "$SCRIPT_DIR/.." && pwd)"
cd "$PROJECT_DIR"

ROOT_ENV="$PROJECT_DIR/.env"
[[ -f "$ROOT_ENV" ]] || { echo "Manque .env" >&2; exit 1; }

SERVER_NAME="$(grep -E '^SERVER_NAME=' "$ROOT_ENV" | head -n1 | cut -d= -f2- | tr -d '\r' | tr -d '"' | tr -d "'")"
EMAIL="${EMAIL:-admin@${SERVER_NAME}}"
COMPOSE=(docker compose -f docker-compose.yml -f docker-compose.prod.yml)

[[ -n "$SERVER_NAME" && "$SERVER_NAME" != "localhost" ]] || {
    echo "SERVER_NAME invalide dans .env (attendu : domaine public)" >&2
    exit 1
}

echo "[INFO] Certificat pour ${SERVER_NAME} (email ${EMAIL})"
"${COMPOSE[@]}" run --rm --entrypoint certbot certbot certonly \
    --webroot -w /var/www/certbot \
    --email "$EMAIL" \
    --agree-tos \
    --no-eff-email \
    -d "$SERVER_NAME"

echo "[INFO] Reload Apache pour activer le vhost SSL…"
"${COMPOSE[@]}" up -d --force-recreate apache

echo "[OK] https://${SERVER_NAME}/api/health"
