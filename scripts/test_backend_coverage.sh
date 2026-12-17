#!/usr/bin/env bash
set -euo pipefail

# Mesure coverage backend (seuil 80 %).
# 1) docker compose exec app (si stack Docker up)
# 2) sinon pcov/xdebug système
# 3) sinon nix php84+pcov

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
PROJECT_DIR="$(cd "$SCRIPT_DIR/.." && pwd)"
BACKEND_DIR="$PROJECT_DIR/backend"
MIN_COVERAGE="${MIN_COVERAGE:-80}"

run_in_docker() {
    docker compose -f "$PROJECT_DIR/docker-compose.yml" exec -T app \
        php artisan test --coverage --min="$MIN_COVERAGE" "$@"
}

if command -v docker >/dev/null 2>&1; then
    if docker compose -f "$PROJECT_DIR/docker-compose.yml" ps --status running 2>/dev/null | grep -qE '\bapp\b'; then
        echo "[INFO] Coverage via docker compose exec app"
        run_in_docker "$@"
        exit 0
    fi
fi

has_coverage_driver() {
    php -m 2>/dev/null | grep -qiE '^(pcov|xdebug)$'
}

run_with_php() {
    local php_bin="$1"
    shift
    (
        cd "$BACKEND_DIR"
        "$php_bin" artisan config:clear --ansi >/dev/null
        "$php_bin" artisan test --coverage --min="$MIN_COVERAGE" "$@"
    )
}

if has_coverage_driver; then
    echo "[INFO] Driver coverage détecté (pcov/xdebug)"
    run_with_php php "$@"
    exit 0
fi

if command -v nix-shell >/dev/null 2>&1; then
    echo "[INFO] Pas de pcov/xdebug système — utilisation de nix (php84 + pcov)"
    nix-shell -p '(php84.withExtensions ({ enabled, all }: enabled ++ [ all.pcov ]))' --run \
        "cd \"$BACKEND_DIR\" && php artisan config:clear --ansi >/dev/null && php artisan test --coverage --min=$MIN_COVERAGE $*"
    exit 0
fi

echo "[ERR] Aucun driver de coverage (Docker app up, xdebug/pcov, ou nix)." >&2
echo "  Docker : docker compose up -d app db && ./scripts/test_backend_coverage.sh" >&2
echo "  Arch   : sudo pacman -S xdebug" >&2
exit 1
