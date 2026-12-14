#!/usr/bin/env bash
set -euo pipefail

# Mesure coverage backend (seuil 80 %).
# Préfère pcov/xdebug système ; sinon PHP 8.4 + pcov via nix.

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
BACKEND_DIR="$(cd "$SCRIPT_DIR/../backend" && pwd)"
MIN_COVERAGE="${MIN_COVERAGE:-80}"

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

echo "[ERR] Aucun driver de coverage (installe xdebug/pcov, ou nix)." >&2
echo "  Arch : sudo pacman -S xdebug" >&2
echo "  Puis : cd backend && php artisan test --coverage --min=$MIN_COVERAGE" >&2
exit 1
