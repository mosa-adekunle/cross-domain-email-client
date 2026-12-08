// Site health badge helpers for the portal header (API: GET /api/site-health).
export const HEALTH_TIME_ZONE = 'America/Edmonton';
export const HEALTH_POLL_MS = 60_000;

const STATUS_LABEL = { up: 'Up', slow: 'Slow', down: 'Down' };

export function formatPolled(iso, now = new Date(), timeZone = HEALTH_TIME_ZONE) {
  if (!iso) return '';
  const date = new Date(iso);
  if (Number.isNaN(date.getTime())) return '';
  const day = (d) => new Intl.DateTimeFormat('en-CA', { timeZone, year: 'numeric', month: '2-digit', day: '2-digit' }).format(d);
  // Alberta is on permanent UTC-6 ("Alberta Time") since 2026 and tz data names it
  // inconsistently (MDT/CST), so label Edmonton times ABT, as the alert emails do.
  const clock = new Intl.DateTimeFormat('en-US', { timeZone, hour: 'numeric', minute: '2-digit' }).format(date);
  const zone = timeZone === HEALTH_TIME_ZONE ? 'ABT'
    : new Intl.DateTimeFormat('en-US', { timeZone, timeZoneName: 'short' }).formatToParts(date).find((p) => p.type === 'timeZoneName')?.value;
  const time = zone ? `${clock} ${zone}` : clock;
  if (day(date) === day(now)) return time;
  const dateLabel = new Intl.DateTimeFormat('en-US', { timeZone, month: 'short', day: 'numeric' }).format(date);
  return `${dateLabel}, ${time}`;
}

export function formatMs(ms) {
  if (ms == null) return '';
  return ms >= 1000 ? `${(ms / 1000).toFixed(ms >= 10000 ? 0 : 1)}s` : `${ms} ms`;
}

function siteDetail(site, timeZone) {
  if (!site?.status) return `${site?.domain || 'Site'}: not checked yet`;
  const bits = [`${site.domain}: ${STATUS_LABEL[site.status] || site.status}`];
  if (site.http_status) bits.push(`HTTP ${site.http_status}`);
  else if (site.status === 'down') bits.push('no response');
  if (site.response_ms != null) bits.push(formatMs(site.response_ms));
  if (site.error && !site.http_status) bits.push(site.error);
  bits.push(`polled ${formatPolled(site.checked_at, new Date(), timeZone)}`);
  return bits.join(' · ');
}

/**
 * Badge model for one domain, or for every monitored site when domain is ''.
 * Returns null when there is nothing to show for that domain.
 */
export function healthBadge(health, domain, now = new Date()) {
  if (!health?.sites) return null;
  const tz = health.timezone || HEALTH_TIME_ZONE;
  if (domain) {
    const site = health.sites.find((s) => s.domain === domain);
    if (!site) return null;
    if (!site.status) return { status: 'unknown', label: 'Health: not checked yet', title: siteDetail(site, tz) };
    const speed = site.status !== 'down' && site.response_ms != null ? ` · ${formatMs(site.response_ms)}` : '';
    return {
      status: site.status,
      label: `${STATUS_LABEL[site.status]}${speed} · ${formatPolled(site.checked_at, now, tz)}`,
      title: `Site health (slow over ${formatMs(health.slow_ms)}). ${siteDetail(site, tz)}`,
      sites: [site],
    };
  }
  const checked = health.sites.filter((s) => s.status);
  if (!checked.length) return { status: 'unknown', label: 'Health: not checked yet', title: 'No health checks have run yet.', sites: health.sites };
  const counts = { up: 0, slow: 0, down: 0 };
  checked.forEach((s) => { counts[s.status] = (counts[s.status] || 0) + 1; });
  const total = health.sites.length;
  const summary = counts.up === total
    ? `All ${total} up`
    : [counts.down && `${counts.down} down`, counts.slow && `${counts.slow} slow`, counts.up && `${counts.up} up`].filter(Boolean).join(' · ');
  return {
    status: health.overall?.status || 'unknown',
    label: `${summary} · ${formatPolled(health.overall?.checked_at, now, tz)}`,
    title: health.sites.map((s) => siteDetail(s, tz)).join('\n'),
    sites: health.sites,
  };
}
