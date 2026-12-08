import test from 'node:test';
import assert from 'node:assert/strict';
import { portalDomains, readPortalDomain, portalDomainUrl, sampleDomainMetrics, sampleAllMetrics, formatDuration, RANGE_DAYS } from '../src/portalData.js';

test('Domains come from configured domains and mailboxes in sidebar order, minus hidden ones', () => {
  const domains = [{ domain_name: 'madekunle.com' }, { domain_name: 'ReceiptBoss.ca' }, { domain_name: 'zeta.io' }];
  const mailboxes = [{ address: 'hi@santasbag.ca' }, { address: 'x@madenorth.dev', domain_name: 'madenorth.dev' }, { address: 'bad' }];
  assert.deepEqual(portalDomains(domains, mailboxes), ['ticketneon.com', 'receiptboss.ca', 'madenorth.dev', 'davincicanvas.madenorth.dev', 'deadmonville.com', 'zeta.io']);
});

test('Selected domain is read from the URL only when it is a known domain', () => {
  const list = ['receiptboss.ca', 'madenorth.dev'];
  assert.equal(readPortalDomain('?domain=madenorth.dev', list), 'madenorth.dev');
  assert.equal(readPortalDomain('?domain=evil.com', list), '');
  assert.equal(readPortalDomain('', list), '');
});

test('Domain URL keeps other params and clears for all domains', () => {
  assert.equal(portalDomainUrl('https://mail.madenorth.dev/portal/dashboard?utm=x', 'receiptboss.ca'), '/portal/dashboard?utm=x&domain=receiptboss.ca');
  assert.equal(portalDomainUrl('https://mail.madenorth.dev/portal/dashboard?domain=a.ca', ''), '/portal/dashboard');
});

test('Sample metrics are deterministic and all-domains totals add up', () => {
  const today = new Date('2026-12-07T12:00:00Z');
  const a = sampleDomainMetrics('receiptboss.ca', today);
  assert.deepEqual(a, sampleDomainMetrics('receiptboss.ca', today));
  assert.equal(a.daily.length, RANGE_DAYS);
  assert.equal(a.daily.at(-1).date, '2026-12-07');
  const all = sampleAllMetrics(['receiptboss.ca', 'madenorth.dev'], today);
  assert.equal(all.totals.visitors, a.totals.visitors + sampleDomainMetrics('madenorth.dev', today).totals.visitors);
  assert.equal(all.daily.reduce((s, d) => s + d.visitors, 0), all.totals.visitors);
});

test('Durations format as minutes and seconds', () => {
  assert.equal(formatDuration(125), '2m 05s');
  assert.equal(formatDuration(undefined), '0m 00s');
});

test('Live helpers format spans, countries and API summaries', async () => {
  const { formatSpan, countryName, liveMetrics, formatClock } = await import('../src/portalData.js');
  assert.equal(formatSpan(42), '42s');
  assert.equal(formatSpan(185), '3m 05s');
  assert.equal(formatSpan(3720), '1h 02m');
  assert.equal(countryName('CA'), 'Canada');
  assert.equal(countryName(null), 'Unknown');
  assert.equal(formatClock('2026-12-07T20:37:12Z', 'UTC').replace(/\s/g, ' '), '8:37:12 p.m.');
  const live = liveMetrics({ domain: 'receiptboss.ca', countries: [{ label: 'CA', count: 2 }], totals: { visits: 2 } });
  assert.equal(live.live, true);
  assert.deepEqual(live.countries, [{ label: 'Canada', count: 2 }]);
  assert.deepEqual(live.topPages, []);
});

test('Live-tracked domains are listed even without a mailbox', () => {
  assert.ok(portalDomains([], [], ['receiptboss.ca']).includes('receiptboss.ca'));
});
