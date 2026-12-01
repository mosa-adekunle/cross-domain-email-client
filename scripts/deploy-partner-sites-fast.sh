#!/usr/bin/env bash
# Deploy public Partner Sites and the footer link to Cross Domain Mail.
# Rebuilds only the frontend compilation stage, never the API image.
set -Eeuo pipefail
cd "$(dirname "$0")/.."
DC=(sudo docker compose -p cross-domain-email -f compose.yaml)
if [[ "$(hostname -s)" == ip-172-31-11-132 ]]; then
  [[ "$(pwd -P)" == /home/ubuntu/cross-domain-email-client ]] || {
    echo "Unexpected shared-server checkout." >&2; exit 1;
  }
  for file in compose.migration.yaml compose.routing.yaml; do
    test -s "$file" || { echo "Missing $file" >&2; exit 1; }
    DC+=(-f "$file")
  done
fi
"${DC[@]}" config --quiet
CID="$("${DC[@]}" ps -q web)"
[[ -n "$CID" && "$(sudo docker inspect -f '{{.State.Running}}' "$CID")" == true ]] || {
  echo "Mail web container is not running." >&2; exit 1;
}
echo "Compiling frontend only (cached Node build stage)..."
sudo docker build --target frontend-build --file docker/web/Dockerfile --tag cdec-partner-frontend .
BUILD_CID="$(sudo docker create cdec-partner-frontend)"
TMP="$(mktemp -d)"
cleanup() {
  sudo docker rm -f "$BUILD_CID" >/dev/null 2>&1 || true
  rm -rf "$TMP"
}
trap cleanup EXIT
sudo docker cp "$BUILD_CID:/build/dist/." "$TMP/"
test -s "$TMP/partner-sites/index.html"
test -s "$TMP/partner-sites/partner-sites.css"
test -s "$TMP/sitemap.xml"
test -s "$TMP/robots.txt"
grep -Rq 'Partner Sites' "$TMP/assets"
sudo docker cp "$TMP/." "$CID:/usr/share/nginx/html/"
sudo docker exec "$CID" nginx -t
curl -fsS --max-time 20 https://mail.madenorth.dev/partner-sites/ | grep -q 'ticketneon.com'
echo "Public Mail Partner Sites and footer links deployed. API, database and Caddy unchanged."
echo "Copy-only deployment persists through a normal restart, not recreation from an older image."
