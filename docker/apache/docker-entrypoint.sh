#!/usr/bin/env bash
set -euo pipefail

SERVER_NAME="${SERVER_NAME:-localhost}"
PHP_FPM_HOST="${PHP_FPM_HOST:-app}"
TEMPLATE="/usr/local/apache2/conf/extra/chunknorris.conf.template"
SSL_TEMPLATE="/usr/local/apache2/conf/extra/ssl-vhost.conf.template"
OUT="/usr/local/apache2/conf/extra/chunknorris.conf"
CERT_DIR="/etc/letsencrypt/live/${SERVER_NAME}"

HTTP_REDIRECT="# (pas de redirect HTTPS — certificats absents)"

if [[ -f "${CERT_DIR}/fullchain.pem" && -f "${CERT_DIR}/privkey.pem" ]]; then
    HTTP_REDIRECT=$(cat <<'EOF'
    RewriteCond %{REQUEST_URI} !^/\.well-known/acme-challenge/
    RewriteRule ^ https://%{SERVER_NAME}%{REQUEST_URI} [L,R=301]
EOF
)
fi

# Échappe & pour sed
escape_sed() { printf '%s' "$1" | sed -e 's/[\/&]/\\&/g'; }

SN_ESC="$(escape_sed "$SERVER_NAME")"
FPM_ESC="$(escape_sed "$PHP_FPM_HOST")"

# Génère le vhost :80 (redirect multi-lignes via fichier temporaire)
redir_file="$(mktemp)"
printf '%s\n' "$HTTP_REDIRECT" > "$redir_file"

sed \
    -e "s/__SERVER_NAME__/${SN_ESC}/g" \
    -e "s/__PHP_FPM_HOST__/${FPM_ESC}/g" \
    "$TEMPLATE" | awk -v rf="$redir_file" '
        /__HTTP_REDIRECT__/ {
            while ((getline line < rf) > 0) print line
            close(rf)
            next
        }
        { print }
    ' > "$OUT"

if [[ -f "${CERT_DIR}/fullchain.pem" && -f "${CERT_DIR}/privkey.pem" ]]; then
    sed \
        -e "s/__SERVER_NAME__/${SN_ESC}/g" \
        -e "s/__PHP_FPM_HOST__/${FPM_ESC}/g" \
        "$SSL_TEMPLATE" >> "$OUT"
    echo "[apache] SSL actif pour ${SERVER_NAME}"
else
    echo "[apache] SSL inactif (pas de certificats dans ${CERT_DIR})"
fi

rm -f "$redir_file"
mkdir -p /var/www/certbot/.well-known/acme-challenge /var/www/frontend/dist

echo "[apache] SERVER_NAME=${SERVER_NAME} PHP_FPM=${PHP_FPM_HOST}"
exec "$@"
