#!/usr/bin/env bash
# Copy-only rollout for inbox preview text and formatted email image handling.
# Run from EC2 after git pull: sudo bash scripts/deploy-inbox-rendering-fast.sh
set -euo pipefail
cd "$(dirname "$0")/.."

DC=(docker compose -p cross-domain-email -f compose.yaml)
PUBLIC_URL=http://127.0.0.1:8080
if [[ "$(hostname -s)" == ip-172-31-11-132 ]]; then
  [[ "$(pwd -P)" == /home/ubuntu/cross-domain-email-client ]] || exit 1
  for file in compose.migration.yaml compose.routing.yaml; do
    test -s "$file" || { echo "Missing shared-server override: $file" >&2; exit 1; }
    DC+=(-f "$file")
  done
  PUBLIC_URL=https://mail.madenorth.dev
fi

"${DC[@]}" config --quiet
test -n "$("${DC[@]}" ps -q api)"

files=(
  backend/app/Support/ArchivedHtmlPreview.php
  backend/app/Support/EmailTextPreview.php
  backend/app/Http/Controllers/MessageDetailController.php
  backend/app/Http/Controllers/MessageListController.php
  backend/app/Console/Commands/SyncR2Mail.php
)

for file in "${files[@]}"; do
  target="/var/www/html/${file#backend/}"
  "${DC[@]}" cp "$file" "api:$target"
done

"${DC[@]}" restart api

curl --fail --silent --show-error "$PUBLIC_URL/healthz" >/dev/null
curl --fail --silent --show-error "$PUBLIC_URL/api/status" >/dev/null
echo "Inbox rendering fixes deployed; API restarted without rebuilding containers."
