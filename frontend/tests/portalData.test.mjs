import test from 'node:test';
import assert from 'node:assert/strict';
import { portalDomains, readPortalDomain, portalDomainUrl, sampleDomainMetrics, sampleAllMetrics, formatDuration, RANGE_DAYS } from '../src/portalData.js';

test('Domains come from configured domains and mailboxes in sidebar order', () => {
  const domains = [{ domain_name: 'madekunle.com' }, { domain_name: 'ReceiptBoss.ca' }, { domain_name: 'zeta.io' }];
  const mailboxes = [{ address: 'hi@santasbag.ca' }, { address: 'x@madenorth.dev', domain_name: 'madenorth.dev' }, { address: 'bad' }];
  assert.deepEqual(portalDomains(domains, mailboxes), ['receiptboss.ca', 'santasbag.ca', 'madenorth.dev', 'madekunle.com', 'deadmonville.com', 'ticketneon.com', 'zeta.io']);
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
