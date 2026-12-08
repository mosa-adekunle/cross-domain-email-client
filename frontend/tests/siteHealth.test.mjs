import test from 'node:test';
import assert from 'node:assert/strict';
import { formatMs, formatPolled, healthBadge } from '../src/siteHealth.js';

const now = new Date('2026-12-08T20:00:00Z');
// Alberta's offset comes from the runtime's tz data (it changed in 2026), so
// build the expected clock text the same way instead of hardcoding MST/MDT.
const clock = (iso) => new Intl.DateTimeFormat('en-US', { timeZone: 'America/Edmonton', hour: 'numeric', minute: '2-digit', timeZoneName: 'short' }).format(new Date(iso));
const T = clock('2026-12-08T19:55:00Z');
const health = {
  slow_ms: 3000, timezone: 'America/Edmonton',
  overall: { status: 'down', checked_at: '2026-12-08T19:55:00Z' },
  sites: [
    { domain: 'ticketneon.com', status: 'up', http_status: 200, response_ms: 420, checked_at: '2026-12-08T19:55:00Z' },
    { domain: 'receiptboss.ca', status: 'down', http_status: null, response_ms: 15000, error: 'cURL 28: timed out', checked_at: '2026-12-08T19:55:00Z' },
    { domain: 'madenorth.dev', status: 'slow', http_status: 200, response_ms: 4200, checked_at: '2026-12-08T19:54:00Z' },
  ],
};

test('poll time is shown in Edmonton time', () => {
  assert.equal(formatPolled('2026-12-08T19:55:00Z', now), T);
  assert.equal(formatPolled('2026-12-07T19:55:00Z', now), `Dec 7, ${clock('2026-12-07T19:55:00Z')}`);
  assert.equal(formatPolled(null, now), '');
});

test('response time formatting', () => {
  assert.equal(formatMs(420), '420 ms');
  assert.equal(formatMs(4200), '4.2s');
  assert.equal(formatMs(15000), '15s');
});

test('per-domain badge', () => {
  const up = healthBadge(health, 'ticketneon.com', now);
  assert.equal(up.status, 'up');
  assert.equal(up.label, `Up · 420 ms · ${T}`);
  const down = healthBadge(health, 'receiptboss.ca', now);
  assert.equal(down.label, `Down · ${T}`);
  assert.match(down.title, /no response.*timed out/);
  assert.equal(healthBadge(health, 'unknown.example', now), null);
});

test('All domains badge summarises the worst first', () => {
  const all = healthBadge(health, '', now);
  assert.equal(all.status, 'down');
  assert.equal(all.label, `1 down · 1 slow · 1 up · ${T}`);
  assert.equal(all.sites.length, 3);
  const ok = healthBadge({ ...health, overall: { status: 'up', checked_at: health.overall.checked_at }, sites: [health.sites[0]] }, '', now);
  assert.equal(ok.label, `All 1 up · ${T}`);
});

test('no checks yet', () => {
  const none = healthBadge({ sites: [{ domain: 'a.com', status: null }] }, '', now);
  assert.equal(none.status, 'unknown');
  assert.equal(healthBadge(null, '', now), null);
});
