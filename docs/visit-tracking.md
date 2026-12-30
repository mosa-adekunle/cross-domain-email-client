# Visit tracking (portal analytics)

First-party, cookie-less visit journeys for the owner's own sites, shown on
`/portal/dashboard`. Live (2026-12-08): **receiptboss.ca, madenorth.dev, deadmonville.com, ticketneon.com,
davincicanvas.madenorth.dev**. Any other portal domain still shows sample data.

## Where each site's tracker lives
| Site | Repo | Server | First-party paths |
| --- | --- | --- | --- |
| receiptboss.ca | receiptboss (`apps/web/src/visitTracking.ts`, nginx `/rb-visit`) | shared host ip-172-31-11-132 | `/rb-visit` |
| madenorth.dev | made-north (`docker/nginx.conf`, `resources/views/site.blade.php`) | shared host | `/mn-visit`, `/mn-visit.js` |
| deadmonville.com | made-north-games (`docker/nginx.conf`, `resources/views/partials/visit-tracking.blade.php`) | shared host | `/mn-visit`, `/mn-visit.js` |
| davincicanvas.madenorth.dev | davincicanvas (`server.mjs` `handleVisitTracking`) | shared host | `/mn-visit`, `/mn-visit.js` |
| ticketneon.com | ticket-neon (`web/src/app/mn-visit*`, `web/src/lib/visit-analytics.ts`) | Ticket Neon host ip-10-78-1-145 | `/mn-visit`, `/mn-visit.js` |

Sites on the shared host forward over the `made-north-games_edge` Docker network to `email-web:80`, passing
User-Agent and Cloudflare's `CF-Connecting-IP` / `CF-IPCountry` and setting `Origin` to the site.
`/mn-visit.js` is the hosted `track.js` served from the site itself, with `data-endpoint="/mn-visit"`.

Ticket Neon is on another server, so its relay goes through Cloudflare to `https://mail.madenorth.dev/api/collect`.
Cloudflare replaces `CF-Connecting-IP` there with the Ticket Neon server's address, so the relay sends the visitor's
address and country as `X-MN-Visitor-IP` / `X-MN-Visitor-Country` together with `X-MN-Relay-Key`. The API trusts
those headers only when the key matches `ANALYTICS_RELAY_KEY` (24+ characters, same value in the mail host `.env`
and Ticket Neon `web/.env`). Without the key every Ticket Neon visitor would share the relay's address.

## How it works
- **Collect:** sites send small `text/plain` JSON beacons to `POST https://mail.madenorth.dev/api/collect`
  (`pageview`, `leave`, `ping`). No preflight; always answers 204.
- **Visit:** one per browser tab. A random id is kept in `sessionStorage` and expires after 30 idle minutes.
  Each page view is stored in order with its time; `leave` (tab hidden/closed) records when the visitor left.
  30-second heartbeats while the tab is visible give an approximate exit time if the final beacon is lost.
- **Read (admin session only):** `GET /api/analytics/summary`, `/api/analytics/visits`, `/api/analytics/visits/{id}`.
- Tables: `analytics_visits`, `analytics_page_views` (migration `2026_12_07_000001`).

## Portal filters (owner decisions 2026-12-08)
- The owner's own visits are excluded from every number, chart and list unless "Include my visits" is ticked
  (API: `include_owner=1`). Traffic defaults to Humans (`traffic=humans|bots|all`). Both are remembered per browser.
- Bots that run the tracker are recorded with `is_bot` and `bot_reason` (automation, headless, crawler, script)
  instead of being dropped. Crawlers that never run JavaScript don't reach the tracker at all.

## Filtering and limits
- Only domains in `ANALYTICS_DOMAINS` (default: the five live sites above) are accepted, and the request `Origin`
  (or `Referer`) must be that domain or its `www.` host.
- Prefetch/prerender requests are dropped; bot visits are kept but flagged (see Portal filters).
- 120 requests/minute per visitor (keyed on a hash of `CF-Connecting-IP`, since REMOTE_ADDR is the shared gateway).

## Privacy
- No cookies, no raw IP address, no account ids.
- `visitor_id` (added 2026-12-08, owner decision: does NOT reset daily) = HMAC-SHA256 of domain + IP + user agent
  with a fixed secret (`ANALYTICS_VISITOR_SECRET`, falls back to APP_KEY). It is a persistent pseudonymous id:
  it recognises repeat visits from the same browser on the same network; a new network or browser gives a new id.
  The portal shows its first 6 characters (e.g. `#a3f9c2`). Visits before 2026-12-08 have none.
  `visitor_hash` (daily-rotating) is kept for older rows.
- "This is me": the portal's private link `https://<site>/#mn-owner=<token>` stores the token in that browser's
  localStorage and a first-party `mn_owner` cookie on the parent domain (so www and apex share it), and shows a
  short confirmation on the site. That cookie exists only in the owner's own browsers. Its visits (and earlier visits with the same visitor_id) get `is_owner`, shown as "You" and
  hideable. `#mn-owner=off` untags a browser. Anyone with the link is counted as the owner, so keep it private.
- Privacy policies must say repeat visits are recognised by a pseudonymous id derived from IP and browser.
- Only the URL **path** is sent; query strings and fragments are never sent. Id-like path segments become `:id`.
- Referrer is reduced to its host. Country comes from Cloudflare's `CF-IPCountry` header.
- Do Not Track / Global Privacy Control are NOT honoured (owner decision 2026-12-07): every real visit counts.
  Say so in each site's privacy policy, and review policies before collecting anything beyond visit journeys.
- ReceiptBoss retention: the portal scheduler runs `analytics:prune --domain=receiptboss.ca --days=395`
  daily at 03:15 UTC, deleting ReceiptBoss visits older than 395 days and their page views.
  The deletion threshold is fixed, regardless of the shared manual retention setting; records at the
  exact cutoff are retained until the next daily run. No other domain is pruned automatically.
- Manual retention: `php artisan analytics:prune` still deletes visits from all domains older than
  `ANALYTICS_RETENTION_DAYS` (default 395), and `--days=N` overrides that default.
  Use `--domain=receiptboss.ca` to scope a manual run to that exact stored domain.
  A dry run counts candidates without changing records: `php artisan analytics:prune --domain=receiptboss.ca --days=395 --dry-run`.
  To check the schedule after deployment, use `php artisan schedule:list`; never run an unscoped
  manual prune unless deletion across all domains is intended.
- Regression test: run `php tests/analytics-retention-smoke.php` from `backend/` in a development
  environment with Composer dependencies and PDO SQLite enabled. It creates an in-memory database only.
- Mention this analytics in each site's privacy policy (what is collected, why, how long it is kept).

## Adding another site
1. Add the domain to `ANALYTICS_DOMAINS` in the mail host `.env` (comma separated) and recreate `api`.
2. Add to the site: `<script defer src="https://mail.madenorth.dev/analytics/track.js"></script>`
   (or bundle the same logic, as ReceiptBoss does in `apps/web/src/visitTracking.ts`).
   Preferred for sites on the shared EC2 host: post to a same-origin path and let the site's nginx
   forward it to `http://email-web:80/api/collect` (ReceiptBoss uses `/rb-visit`, see its
   `infra/docker/nginx/default.conf`). Browser tracker blocking then has no third-party host to block.
3. If the site has a Content-Security-Policy, allow `connect-src https://mail.madenorth.dev` (and `script-src` for the hosted script).
