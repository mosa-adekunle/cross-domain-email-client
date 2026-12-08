// Portal dashboard data helpers.
//
// The domain list comes from the same /api/domains and /api/mailboxes data the
// mail workspace already uses, ordered like the sidebar MAILBOXES list.
//
// Live data: domains listed in the API's ANALYTICS_DOMAINS (receiptboss.ca at
// first) report real visits through /api/collect, and /api/analytics/* returns
// them. Every other domain still shows SAMPLE DATA from the deterministic
// generator below until its site loads the tracker.
import { domainRank } from './mailboxGroups.js';

export const ALL_DOMAINS = '';
export const PORTAL_PATH = '/portal/dashboard';
export const RANGE_DAYS = 14;

const domainPattern = /^[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?(?:\.[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?)+$/;

// Sites tracked by the portal that have no mailbox in the mail app.
export const PORTAL_EXTRA_DOMAINS = Object.freeze(['ticketneon.com', 'deadmonville.com', 'davincicanvas.madenorth.dev']);

// Mail domains Mosa does not want on the portal (their mailboxes stay in Mail).
export const PORTAL_HIDDEN_DOMAINS = Object.freeze(['santasbag.ca', 'delishearsentertainment.com', 'madekunle.com']);

// Domains pinned to the top of the portal list, in this order (Mosa, Dec 8).
export const PORTAL_PINNED_DOMAINS = Object.freeze(['ticketneon.com']);
const portalRank = (name) => { const index = PORTAL_PINNED_DOMAINS.indexOf(name); return index < 0 ? PORTAL_PINNED_DOMAINS.length : index; };

export function portalDomains(domains = [], mailboxes = [], tracked = []) {
  const names = new Set([...PORTAL_EXTRA_DOMAINS, ...tracked]);
  for (const item of domains) if (item?.domain_name) names.add(String(item.domain_name).toLowerCase());
  for (const mailbox of mailboxes) {
    const name = mailbox?.domain_name || String(mailbox?.address || '').split('@')[1];
    if (name) names.add(String(name).toLowerCase());
  }
  return [...names].filter((name) => domainPattern.test(name) && !PORTAL_HIDDEN_DOMAINS.includes(name)).sort((a, b) => portalRank(a) - portalRank(b) || domainRank(a) - domainRank(b) || a.localeCompare(b));
}

export function readPortalDomain(search, available) {
  const value = (new URLSearchParams(search).get('domain') || '').toLowerCase();
  return available.includes(value) ? value : ALL_DOMAINS;
}

export function portalDomainUrl(href, domain) {
  const url = new URL(href);
  if (domain) url.searchParams.set('domain', domain);
  else url.searchParams.delete('domain');
  return url.pathname + url.search + url.hash;
}

// Small seeded PRNG (mulberry32) keyed by the domain name.
function seededRandom(seedText) {
  let seed = 2166136261;
  for (const char of seedText) seed = Math.imul(seed ^ char.charCodeAt(0), 16777619);
  return () => {
    seed = (seed + 0x6d2b79f5) | 0;
    let t = Math.imul(seed ^ (seed >>> 15), 1 | seed);
    t = (t + Math.imul(t ^ (t >>> 7), 61 | t)) ^ t;
    return ((t ^ (t >>> 14)) >>> 0) / 4294967296;
  };
}

const samplePages = ['/', '/pricing', '/login', '/signup', '/about', '/contact', '/blog', '/faq'];
const sampleEvents = ['page_view', 'signup_started', 'signup_completed', 'login', 'contact_submitted', 'checkout_started', 'download'];
const sampleReferrers = ['google.com', 'Direct', 'facebook.com', 'linkedin.com', 'bing.com', 'Email'];
const sampleCountries = ['Canada', 'United States', 'Nigeria', 'United Kingdom', 'India', 'Germany'];

function ranked(labels, random, total) {
  const weights = labels.map(() => random() ** 2 + 0.05);
  const sum = weights.reduce((a, b) => a + b, 0);
  return labels.map((label, i) => ({ label, count: Math.round((weights[i] / sum) * total) }))
    .sort((a, b) => b.count - a.count);
}

function dayLabels(today, days) {
  const labels = [];
  for (let i = days - 1; i >= 0; i -= 1) {
    const date = new Date(Date.UTC(today.getUTCFullYear(), today.getUTCMonth(), today.getUTCDate() - i));
    labels.push(date.toISOString().slice(0, 10));
  }
  return labels;
}

export function sampleDomainMetrics(domain, today = new Date()) {
  const random = seededRandom(domain);
  const base = 40 + Math.floor(random() * 260);
  const daily = dayLabels(today, RANGE_DAYS).map((date) => {
    const visitors = Math.max(0, Math.round(base * (0.6 + random() * 0.8)));
    return { date, visitors };
  });
  const visitors = daily.reduce((sum, day) => sum + day.visitors, 0);
  const pageViews = Math.round(visitors * (1.8 + random() * 2));
  const events = Math.round(pageViews * (1.2 + random()));
  const recent = Array.from({ length: 6 }, (_, i) => ({
    id: `${domain}-${i}`,
    domain,
    event: sampleEvents[Math.floor(random() * sampleEvents.length)],
    path: samplePages[Math.floor(random() * samplePages.length)],
    country: sampleCountries[Math.floor(random() * sampleCountries.length)],
    minutesAgo: Math.round(random() * 180) + i * 7,
  })).sort((a, b) => a.minutesAgo - b.minutesAgo);
  return {
    domain,
    daily,
    totals: {
      visitors,
      pageViews,
      events,
      avgSessionSeconds: Math.round(45 + random() * 240),
    },
    topPages: ranked(samplePages, random, pageViews).slice(0, 5),
    topEvents: ranked(sampleEvents, random, events).slice(0, 5),
    referrers: ranked(sampleReferrers, random, visitors).slice(0, 5),
    countries: ranked(sampleCountries, random, visitors).slice(0, 5),
    recent,
  };
}

function mergeRanked(lists) {
  const counts = new Map();
  for (const list of lists) for (const { label, count } of list) counts.set(label, (counts.get(label) || 0) + count);
  return [...counts.entries()].map(([label, count]) => ({ label, count })).sort((a, b) => b.count - a.count).slice(0, 5);
}

export function sampleAllMetrics(domains, today = new Date()) {
  const perDomain = domains.map((domain) => sampleDomainMetrics(domain, today));
  const daily = dayLabels(today, RANGE_DAYS).map((date, i) => ({
    date,
    visitors: perDomain.reduce((sum, item) => sum + item.daily[i].visitors, 0),
  }));
  const totals = perDomain.reduce((acc, item) => ({
    visitors: acc.visitors + item.totals.visitors,
    pageViews: acc.pageViews + item.totals.pageViews,
    events: acc.events + item.totals.events,
    sessionWeighted: acc.sessionWeighted + item.totals.avgSessionSeconds * item.totals.visitors,
  }), { visitors: 0, pageViews: 0, events: 0, sessionWeighted: 0 });
  return {
    domain: ALL_DOMAINS,
    perDomain,
    daily,
    totals: {
      visitors: totals.visitors,
      pageViews: totals.pageViews,
      events: totals.events,
      avgSessionSeconds: totals.visitors ? Math.round(totals.sessionWeighted / totals.visitors) : 0,
    },
    topPages: mergeRanked(perDomain.map((item) => item.topPages)),
    topEvents: mergeRanked(perDomain.map((item) => item.topEvents)),
    referrers: mergeRanked(perDomain.map((item) => item.referrers)),
    countries: mergeRanked(perDomain.map((item) => item.countries)),
    recent: perDomain.flatMap((item) => item.recent).sort((a, b) => a.minutesAgo - b.minutesAgo).slice(0, 8),
  };
}

export function formatDuration(seconds) {
  const s = Math.max(0, Math.round(Number(seconds) || 0));
  return `${Math.floor(s / 60)}m ${String(s % 60).padStart(2, '0')}s`;
}

// Pretty country name from an ISO code reported by Cloudflare.
export function countryName(code) {
  if (!code || !/^[A-Z]{2}$/.test(code)) return code || 'Unknown';
  try { return new Intl.DisplayNames(['en'], { type: 'region' }).of(code) || code; } catch { return code; }
}

export function formatDateTime(iso, timeZone) {
  if (!iso) return '';
  return new Intl.DateTimeFormat('en-CA', { dateStyle: 'medium', timeStyle: 'medium', ...(timeZone ? { timeZone } : {}) }).format(new Date(iso));
}

export function formatClock(iso, timeZone) {
  if (!iso) return '';
  return new Intl.DateTimeFormat('en-CA', { timeStyle: 'medium', ...(timeZone ? { timeZone } : {}) }).format(new Date(iso));
}

// Seconds as "45s", "3m 05s" or "1h 02m".
export function formatSpan(seconds) {
  const s = Math.max(0, Math.round(Number(seconds) || 0));
  if (s < 60) return `${s}s`;
  if (s < 3600) return `${Math.floor(s / 60)}m ${String(s % 60).padStart(2, '0')}s`;
  return `${Math.floor(s / 3600)}h ${String(Math.floor((s % 3600) / 60)).padStart(2, '0')}m`;
}

// Turns the API summary for a live domain into the dashboard's metrics shape.
export function liveMetrics(summary) {
  return {
    live: true,
    domain: summary.domain || ALL_DOMAINS,
    daily: summary.daily || [],
    totals: summary.totals || { visits: 0, visitors: 0, pageViews: 0, avgSessionSeconds: 0, bounceRate: 0 },
    topPages: summary.topPages || [],
    entryPages: summary.entryPages || [],
    exitPages: summary.exitPages || [],
    referrers: summary.referrers || [],
    devices: summary.devices || [],
    browsers: summary.browsers || [],
    countries: (summary.countries || []).map((item) => ({ ...item, label: countryName(item.label) })),
    perDomain: summary.perDomain || [],
    trackedDomains: summary.tracked_domains || [],
  };
}
