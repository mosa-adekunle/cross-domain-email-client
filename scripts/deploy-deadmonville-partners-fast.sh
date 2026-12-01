#!/usr/bin/env bash
# Copy-only Deadmonville partner-page change, no rebuild/restart.
set -Eeuo pipefail
cd "$(dirname "$0")/.."
[[ "$(hostname -s)" == "ip-172-31-11-132" && "$(pwd -P)" == "/home/ubuntu/cross-domain-email-client" ]] || {
  echo "Use /home/ubuntu/cross-domain-email-client on the shared host." >&2; exit 1;
}
DC=(sudo docker compose -p cross-domain-email -f compose.yaml -f compose.migration.yaml -f compose.routing.yaml)
"${DC[@]}" config --quiet
CID="$("${DC[@]}" ps -q web)"
[[ -n "$CID" && "$(sudo docker inspect -f '{{.State.Running}}' "$CID")" == true ]] || {
  echo "Web container not running." >&2; exit 1;
}
SOURCE="frontend/public/partner-sites/index.html"
TARGET="/usr/share/nginx/html/partner-sites/index.html"
test -s "$SOURCE"
# Avoid publishing a link to the new site while Cloudflare still returns 525.
if ! curl --fail --silent --show-error --location --max-time 20 -o /dev/null https://deadmonville.com/; then
  echo "Deadmonville HTTPS is not ready; no live site files were changed." >&2
  exit 2
fi
grep -q 'href="https://deadmonville.com/"' "$SOURCE"
grep -q '"numberOfItems":8' "$SOURCE"
sudo docker exec -u root "$CID" test -f "$TARGET"
sudo docker cp "$SOURCE" "$CID:/tmp/deadmonville-partners.html"
sudo docker exec -u root "$CID" sh -ec '
  cp /tmp/deadmonville-partners.html "/usr/share/nginx/html/partner-sites/index.html"
  chmod 0644 "/usr/share/nginx/html/partner-sites/index.html"
'
expected="$(sha256sum "$SOURCE" | cut -d' ' -f1)"
actual="$(sudo docker exec "$CID" sha256sum "$TARGET" | cut -d' ' -f1)"
[[ "$expected" == "$actual" ]] || { echo "Copy checksum mismatch." >&2; exit 1; }
curl -fsSL --max-time 20 "https://mail.madenorth.dev/partner-sites/" | grep -q 'href="https://deadmonville.com/"' || {
  echo "Public URL did not show Deadmonville yet; check edge caching." >&2; exit 1;
}
echo "PASS: https://mail.madenorth.dev/partner-sites/ now links to Deadmonville."
echo "No build, restart, API, DB or shared gateway changes."
