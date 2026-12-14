#!/usr/bin/env bash
set -euo pipefail

# Dump structure MariaDB ChunkNorris (sans données) — livrable / backup schéma.
ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
ENV_FILE="$ROOT/.env"

if [[ ! -f "$ENV_FILE" ]]; then
  echo "Missing $ENV_FILE" >&2
  exit 1
fi

# shellcheck disable=SC1090
set -a
source <(grep -E '^(DB_HOST|DB_PORT|DB_DATABASE|DB_USERNAME|DB_PASSWORD)=' "$ENV_FILE" | sed 's/\r$//')
set +a

OUT="${1:-$ROOT/scripts/sql/schema_chunknorris.sql}"
mkdir -p "$(dirname "$OUT")"

mysqldump --skip-ssl \
  -h "${DB_HOST:-127.0.0.1}" \
  -P "${DB_PORT:-3306}" \
  -u "${DB_USERNAME}" \
  -p"${DB_PASSWORD}" \
  --no-data \
  --routines \
  --triggers \
  "${DB_DATABASE}" > "$OUT"

echo "Schema dumped → $OUT"
