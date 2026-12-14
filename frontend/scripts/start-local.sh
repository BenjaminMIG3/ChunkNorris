#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")/.."
frontend=$PWD
backend=$frontend/../backend
api=http://localhost:8000
origin=http://localhost:5173
for service in httpd php-fpm mariadb; do
  printf '%s : ' "$service"
  systemctl is-active "$service" || true
done
# Apache et PHP-FPM ne sont pas requis par le serveur local Laravel.
if ! curl -fsS --max-time 4 http://localhost/api/health | grep -q '"ok"'; then
  echo "Apache indisponible sur le port 80. Utilisation de Laravel sur le port 8000."
fi
php scripts/local-db.php "$@"
if ! npm ls --depth=0 >/dev/null 2>&1; then
  npm install --no-audit --no-fund
fi
pids=()
cleanup() {
  for pid in "${pids[@]}"; do kill "$pid" 2>/dev/null || true; done
}
trap cleanup EXIT
trap 'exit 130' INT TERM
(
  cd "$backend/public"
  exec php -S 127.0.0.1:8000 ../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php
) &
server=$!
pids+=("$server")
for attempt in {1..30}; do
  sleep .2
  kill -0 "$server" 2>/dev/null || { echo "Port 8000 indisponible."; exit 1; }
  if curl -fs --max-time 2 "$api/api/health" | grep -q '"ok"'; then break; fi
done
curl -fsS --max-time 5 "$api/api/health" | grep -q '"ok"'
curl -fsS --max-time 30 "$api/docs/api" -o /dev/null
curl -fsS --max-time 30 "$api/docs/api.json" | php -r '
$spec=json_decode(stream_get_contents(STDIN),true);
if(empty($spec["paths"]))exit(1);
echo count($spec["paths"])." chemins OpenAPI.\n";'
curl -fsS -X OPTIONS -H "Origin: $origin" -H 'Access-Control-Request-Method: POST' \
  -H 'Access-Control-Request-Headers: authorization,content-type' -D - -o /dev/null "$api/api/login" |
  grep -Fi "Access-Control-Allow-Origin: $origin"
(cd "$backend" && exec php artisan queue:work) &
pids+=("$!")
"$frontend/node_modules/.bin/vite" --host localhost --port 5173 --strictPort --open &
pids+=("$!")
wait -n
