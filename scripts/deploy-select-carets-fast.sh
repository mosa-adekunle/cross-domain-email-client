#!/usr/bin/env bash
# Copy-only CSS update for the existing cross-domain mail web container.
# Does not rebuild/restart API, web, PostgreSQL or the shared gateway.
set -euo pipefail
cd "$(dirname "$0")/.."
[[ "$(git branch --show-current)" == main ]] || { echo "Checkout must be main." >&2; exit 1; }
DC=(sudo docker compose -p cross-domain-email -f compose.yaml)
if [[ "$(hostname -s)" == ip-172-31-11-132 ]]; then
  [[ "$(pwd -P)" == /home/ubuntu/cross-domain-email-client ]] || exit 1
  for file in compose.migration.yaml compose.routing.yaml; do
    test -s "$file" || { echo "Missing required $file" >&2; exit 1; }
    DC+=(-f "$file")
  done
fi
"${DC[@]}" config --quiet
CID="$("${DC[@]}" ps -q web)"
[[ -n "$CID" && "$(sudo docker inspect -f '{{.State.Running}}' "$CID")" == true ]] || {
  echo "Mail web container is not running." >&2; exit 1;
}
test -s frontend/public/select-carets.css
WORK="$(mktemp -d)"
trap 'rm -rf "$WORK"' EXIT
sudo docker cp "$CID:/usr/share/nginx/html/index.html" "$WORK/index.html"
cp "$WORK/index.html" "$WORK/previous.html"
python3 - "$WORK/index.html" <<'PY'
import pathlib,sys
p=pathlib.Path(sys.argv[1])
html=p.read_text()
tag='<link rel="stylesheet" href="/select-carets.css?v=20261201">'
if tag not in html:
    if '</head>' not in html: raise SystemExit("HTML head missing; refusing to patch.")
    html=html.replace('</head>',tag+'</head>',1)
p.write_text(html)
PY
sudo docker cp frontend/public/select-carets.css "$CID:/usr/share/nginx/html/select-carets.css"
if ! sudo docker cp "$WORK/index.html" "$CID:/usr/share/nginx/html/index.html"; then
  sudo docker cp "$WORK/previous.html" "$CID:/usr/share/nginx/html/index.html" || true
  exit 1
fi
sudo docker exec "$CID" grep -q 'select-carets.css?v=20261201' /usr/share/nginx/html/index.html
curl -fsS --max-time 20 https://mail.madenorth.dev/select-carets.css?v=20261201 | grep -q 'padding-inline-end: 40px'
echo "Mail select caret CSS is live without an image build or service restart."
echo "A future frontend image release will include these files from GitHub."
