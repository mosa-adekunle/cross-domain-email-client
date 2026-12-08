import React, { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import { mailboxBrand } from './mailboxBrands.js';
import {
  ALL_DOMAINS, RANGE_DAYS, countryName, formatClock, formatDateTime, formatDuration, formatSpan, liveMetrics,
  portalDomainUrl, portalDomains, readPortalDomain, sampleDomainMetrics,
} from './portalData.js';
import { portalPageTitle, portalTheme, portalThemeStyle } from './portalThemes.js';
import { MADE_NORTH_LOGO, brandAsset } from './brandAssets.js';
import { HEALTH_POLL_MS, formatMs, formatPolled, healthBadge } from './siteHealth.js';

async function api(path) {
  const response = await fetch(`/api${path}`, { cache: 'no-store', credentials: 'same-origin', headers: { Accept: 'application/json' } });
  const body = await response.json().catch(() => ({}));
  if (!response.ok) {
    const error = new Error(body.message || `Request failed (${response.status})`);
    error.status = response.status;
    throw error;
  }
  return body;
}

const number = new Intl.NumberFormat('en-CA');
const shortDate = new Intl.DateTimeFormat('en-CA', { month: 'short', day: 'numeric', timeZone: 'UTC' });

function DomainBadge({ domain }) {
  const brand = mailboxBrand(domain);
  return brand.logo
    ? <img className="mailbox-domain-logo" src={brandAsset(brand.logo)} alt="" width="22" height="22" />
    : <span className="mailbox-domain-initials" aria-hidden="true">{brand.initials}</span>;
}

const iconPaths = {
  user: <><circle cx="12" cy="8" r="4" /><path d="M4 21c0-4.4 3.6-7 8-7s8 2.6 8 7" /></>,
  layers: <><path d="m12 3 9 5-9 5-9-5 9-5Z" /><path d="m3 13 9 5 9-5" /><path d="m3 17.5 9 5 9-5" /></>,
  eye: <><path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12Z" /><circle cx="12" cy="12" r="3" /></>,
  clock: <><circle cx="12" cy="12" r="9" /><path d="M12 7v5l3 2" /></>,
  bars: <><path d="M4 20V10M9.3 20V4M14.6 20v-7M20 20V8" /></>,
  list: <><path d="M9 6h12M9 12h12M9 18h12" /><path d="M4 6h.01M4 12h.01M4 18h.01" /></>,
  file: <><path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8Z" /><path d="M14 3v5h5M9 13h6M9 17h6" /></>,
  enter: <><path d="M3 12h12M11 8l4 4-4 4" /><path d="M15 4h4a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2h-4" /></>,
  exit: <><path d="M10 4H6a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h4" /><path d="M9 12h12M17 8l4 4-4 4" /></>,
  link: <><path d="M10 14a4 4 0 0 0 5.7 0l3-3a4 4 0 0 0-5.7-5.7l-1 1" /><path d="M14 10a4 4 0 0 0-5.7 0l-3 3a4 4 0 0 0 5.7 5.7l1-1" /></>,
  monitor: <><rect x="3" y="4" width="18" height="12" rx="2" /><path d="M8 20h8M12 16v4" /></>,
  globe: <><circle cx="12" cy="12" r="9" /><path d="M3 12h18M12 3c2.5 2.7 3.8 5.7 3.8 9s-1.3 6.3-3.8 9c-2.5-2.7-3.8-5.7-3.8-9S9.5 5.7 12 3Z" /></>,
  refresh: <><path d="M21 12a9 9 0 1 1-2.64-6.36" /><path d="M21 3v6h-6" /></>,
  table: <><rect x="3" y="4" width="18" height="16" rx="2" /><path d="M3 10h18M9 10v10" /></>,
};

function Icon({ name, size = 20 }) {
  return <svg width={size} height={size} viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.8" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">{iconPaths[name]}</svg>;
}

function CardTitle({ icon, children }) {
  return <h2 className="portal-card-title"><span className="portal-card-icon"><Icon name={icon} size={19} /></span>{children}</h2>;
}

function StatTile({ icon, label, value, hint }) {
  return (
    <div className="portal-stat">
      <span className="portal-stat-icon"><Icon name={icon} size={26} /></span>
      <div className="portal-stat-text">
        <span className="portal-stat-label">{label}</span>
        <strong className="portal-stat-value">{value}</strong>
        <span className="portal-stat-hint">{hint}</span>
      </div>
    </div>
  );
}

function VisitorsChart({ daily }) {
  const [hover, setHover] = useState(null);
  const box = useRef(null);
  const [width, setWidth] = useState(700);
  useEffect(() => {
    // Draw at the container's real pixel width so axis text is never scaled.
    const node = box.current;
    if (!node || typeof ResizeObserver === 'undefined') return undefined;
    const observer = new ResizeObserver(([entry]) => setWidth(Math.max(280, Math.round(entry.contentRect.width))));
    observer.observe(node);
    return () => observer.disconnect();
  }, []);
  const max = Math.max(1, ...daily.map((day) => day.visitors));
  const height = 170;
  const pad = { top: 12, right: 8, bottom: 26, left: 48 };
  const plotW = width - pad.left - pad.right;
  const plotH = height - pad.top - pad.bottom;
  const slot = plotW / daily.length;
  const barW = Math.max(4, Math.min(48, slot - 8));
  const ticks = max > 1 ? [0, Math.round(max / 2), max] : [0, 1];
  const active = hover === null ? null : daily[hover];
  return (
    <div className="portal-chart" ref={box}>
      <svg viewBox={`0 0 ${width} ${height}`} role="img" aria-label={`Daily visitors for the last ${RANGE_DAYS} days`} onMouseLeave={() => setHover(null)}>
        {ticks.map((tick, index) => {
          const y = pad.top + plotH - (tick / max) * plotH;
          return <g key={index}><line x1={pad.left} x2={width - pad.right} y1={y} y2={y} className="portal-grid" /><text x={pad.left - 8} y={y + 4} textAnchor="end" className="portal-axis">{number.format(tick)}</text></g>;
        })}
        {daily.map((day, i) => {
          const h = (day.visitors / max) * plotH;
          const x = pad.left + i * slot + (slot - barW) / 2;
          const y = pad.top + plotH - h;
          const r = Math.min(4, barW / 2, h);
          return (
            <g key={day.date} onMouseEnter={() => setHover(i)}>
              <rect x={pad.left + i * slot} y={pad.top} width={slot} height={plotH} fill="transparent" />
              <path className={`portal-bar ${hover === i ? 'active' : ''}`} d={`M${x},${pad.top + plotH} V${y + r} Q${x},${y} ${x + r},${y} H${x + barW - r} Q${x + barW},${y} ${x + barW},${y + r} V${pad.top + plotH} Z`} />
              {(slot >= 52 || i % 2 === 0 || i === daily.length - 1) && <text x={x + barW / 2} y={height - 8} textAnchor="middle" className="portal-axis">{shortDate.format(new Date(`${day.date}T00:00:00Z`))}</text>}
            </g>
          );
        })}
      </svg>
      {active && (
        <div className="portal-tooltip" style={{ left: `${((pad.left + hover * slot + slot / 2) / width) * 100}%` }} role="status">
          <span>{shortDate.format(new Date(`${active.date}T00:00:00Z`))}</span>
          <strong>{number.format(active.visitors)} visitors</strong>
        </div>
      )}
    </div>
  );
}

function RankedList({ title, icon, items, unit }) {
  const max = Math.max(1, ...items.map((item) => item.count));
  return (
    <section className="panel portal-card">
      <CardTitle icon={icon}>{title}</CardTitle>
      {!items.length && <p className="portal-empty">No data yet.</p>}
      <ol className="portal-ranked">
        {items.map((item) => (
          <li key={item.label} title={`${item.label}: ${number.format(item.count)} ${unit}`}>
            <span className="portal-ranked-label">{item.label}</span>
            <span className="portal-meter" aria-hidden="true"><span style={{ width: `${(item.count / max) * 100}%` }} /></span>
            <span className="portal-ranked-value">{number.format(item.count)}</span>
          </li>
        ))}
      </ol>
      <span className="visually-hidden">{unit}</span>
    </section>
  );
}

// Share of visits as a ring: one hue, stepping lighter per slice, with the
// leading slice's share in the middle. The legend carries names and numbers.
function DonutCard({ title, icon, items, unit }) {
  const total = items.reduce((sum, item) => sum + item.count, 0);
  const top = items.slice(0, 5);
  const rest = total - top.reduce((sum, item) => sum + item.count, 0);
  const slices = rest > 0 ? [...top, { label: 'Other', count: rest }] : top;
  const r = 38;
  const circumference = 2 * Math.PI * r;
  const gap = slices.length > 1 ? 2 : 0;
  let offset = 0;
  const pct = (count) => (total ? Math.round((count / total) * 100) : 0);
  return (
    <section className="panel portal-card">
      <CardTitle icon={icon}>{title}</CardTitle>
      {!total ? <p className="portal-empty">No data yet.</p> : (
        <div className="portal-donut-wrap">
          <svg className="portal-donut" viewBox="0 0 100 100" role="img" aria-label={`${title}: ${slices.map((s) => `${s.label} ${pct(s.count)}%`).join(', ')}`}>
            <circle cx="50" cy="50" r={r} className="portal-donut-track" />
            {slices.map((slice, i) => {
              const length = (slice.count / total) * circumference;
              const dash = Math.max(0.01, length - gap);
              const el = <circle key={slice.label} cx="50" cy="50" r={r} className="portal-donut-slice" style={{ opacity: 1 - i * 0.15 }} strokeDasharray={`${dash} ${circumference - dash}`} strokeDashoffset={-offset} transform="rotate(-90 50 50)"><title>{`${slice.label}: ${number.format(slice.count)} ${unit} (${pct(slice.count)}%)`}</title></circle>;
              offset += length;
              return el;
            })}
            <text x="50" y="50" className="portal-donut-value" textAnchor="middle" dominantBaseline="central">{pct(slices[0].count)}%</text>
          </svg>
          <ul className="portal-donut-legend">
            {slices.map((slice, i) => (
              <li key={slice.label}>
                <span className="portal-donut-dot" style={{ opacity: 1 - i * 0.15 }} aria-hidden="true" />
                <span className="portal-donut-label">{slice.label}</span>
                <span className="portal-donut-count">{number.format(slice.count)}</span>
                <span className="portal-donut-pct">({pct(slice.count)}%)</span>
              </li>
            ))}
          </ul>
        </div>
      )}
    </section>
  );
}


const VISITS_PER_PAGE = 20;
const browserTimeZone = (() => { try { return Intl.DateTimeFormat().resolvedOptions().timeZone || 'UTC'; } catch { return 'UTC'; } })();

function visitWhere(visit) {
  return [visit.country ? countryName(visit.country) : null, visit.device, visit.browser && visit.os ? `${visit.browser} on ${visit.os}` : visit.browser].filter(Boolean).join(' · ');
}

function ordinal(n) {
  const rem = n % 100;
  const suffix = rem >= 11 && rem <= 13 ? 'th' : ({ 1: 'st', 2: 'nd', 3: 'rd' }[n % 10] || 'th');
  return `${n}${suffix}`;
}

// Pseudonymous visitor label, e.g. "#a3f9c2". Same browser + network = same label.
function VisitorChip({ visit, onSelect }) {
  if (visit.isOwner) {
    return <button type="button" className="portal-visitor-chip owner" onClick={onSelect ? (event) => { event.stopPropagation(); onSelect(visit.visitor); } : undefined} disabled={!onSelect || !visit.visitor} title="Your own browser">You</button>;
  }
  if (!visit.visitor) return <span className="portal-muted" title="Recorded before visitor ids were added">n/a</span>;
  const hue = parseInt(visit.visitor.slice(0, 2), 16) * 360 / 256;
  return (
    <button type="button" className="portal-visitor-chip" style={{ '--chip-hue': hue }} disabled={!onSelect} title={`Anonymous visitor ${visit.visitor}. Click to see all their visits.`}
      onClick={onSelect ? (event) => { event.stopPropagation(); onSelect(visit.visitor); } : undefined}>
      #{visit.visitor.slice(0, 6)}
    </button>
  );
}

function visitorSummary(visit) {
  if (!visit.visitor) return null;
  const count = visit.visitorVisits > 1 ? `${ordinal(visit.visitNumber || 1)} of ${visit.visitorVisits} visits` : 'First visit';
  return count;
}

function OwnerLinks({ onClose }) {
  const [links, setLinks] = useState(null);
  const [copied, setCopied] = useState('');
  const [loadError, setLoadError] = useState('');
  useEffect(() => {
    api('/analytics/owner-links')
      .then((body) => setLinks(body.links || []))
      .catch((err) => { setLinks([]); setLoadError(err.status === 404 ? 'The server is running an older API without owner links. Rebuild the api container and try again.' : `Could not load your links (${err.message}).`); });
  }, []);
  const copy = (url) => {
    navigator.clipboard?.writeText(url).then(() => { setCopied(url); setTimeout(() => setCopied(''), 1500); }).catch(() => {});
  };
  return (
    <div className="portal-owner-box" role="region" aria-label="Mark your own browsers">
      <div className="portal-card-head"><strong>Mark your own browsers</strong><button type="button" className="portal-button" onClick={onClose}>Done</button></div>
      <p>Open the link once in every browser you use (phone, Firefox, Chrome…). Visits from those browsers are then tagged <span className="portal-visitor-chip owner static">You</span>, including earlier visits with the same visitor id. The site shows a short confirmation when it worked; then refresh this page. Keep these links private: anyone who opens one is counted as you.</p>
      {!links && <p className="portal-empty">Loading…</p>}
      {loadError && <div className="form-alert error" role="alert">{loadError}</div>}
      {links && !links.length && !loadError && <p className="portal-empty">No tracked sites are configured (ANALYTICS_DOMAINS is empty).</p>}
      {links?.map((link) => (
        <div key={link.domain} className="portal-owner-link">
          <code title={link.url}>{link.domain}</code>
          <a className="portal-button" href={link.url} target="_blank" rel="noreferrer">Open in this browser</a>
          <button type="button" className="portal-button" onClick={() => copy(link.url)}>{copied === link.url ? 'Copied' : 'Copy link'}</button>
          <a className="portal-owner-forget" href={link.forgetUrl} target="_blank" rel="noreferrer" title="Open in a browser to stop tagging it as you">Untag</a>
        </div>
      ))}
    </div>
  );
}

function LeftCell({ visit }) {
  if (visit.active) return <span className="portal-live-dot">On site now</span>;
  return <span title={visit.leftAtSource === 'estimated' ? 'Estimated from the last activity signal' : 'Reported by the browser'}>{formatDateTime(visit.leftAt)}{visit.leftAtSource === 'estimated' ? ' (approx.)' : ''}</span>;
}

// Sortable columns, like jQuery tablesorter but in React. Sorting happens on the
// server so it covers every page of visits, not just the 20 on screen.
const VISIT_COLUMNS = [
  { key: 'arrived', label: 'Arrived', first: 'desc' },
  { key: 'visitor', label: 'Visitor', first: 'asc' },
  { key: 'domain', label: 'Domain', first: 'asc', allDomainsOnly: true },
  { key: 'journey', label: 'Journey', first: 'asc' },
  { key: 'pages', label: 'Pages', first: 'desc' },
  { key: 'duration', label: 'Time on site', first: 'desc' },
  { key: 'left', label: 'Left', first: 'desc' },
  { key: 'from', label: 'From', first: 'asc' },
];

const sortDescriptions = {
  arrived: ['oldest first', 'newest first'], visitor: ['by visitor A–Z', 'by visitor Z–A'], domain: ['by domain A–Z', 'by domain Z–A'],
  journey: ['by entry page A–Z', 'by entry page Z–A'], pages: ['fewest pages first', 'most pages first'],
  duration: ['shortest first', 'longest first'], left: ['left earliest first', 'left latest first'], from: ['by source A–Z', 'by source Z–A'],
};

function SortHeader({ column, sort, onSort }) {
  const activeSort = sort.key === column.key;
  const ariaSort = activeSort ? (sort.dir === 'asc' ? 'ascending' : 'descending') : 'none';
  return (
    <th scope="col" aria-sort={ariaSort} className={`portal-sortable ${activeSort ? 'sorted' : ''}`}>
      <button type="button" onClick={() => onSort(column)} title={`Sort by ${column.label.toLowerCase()}`}>
        {column.label}
        <span className="portal-sort-arrow" aria-hidden="true">{activeSort ? (sort.dir === 'asc' ? '▲' : '▼') : '⇅'}</span>
      </button>
    </th>
  );
}

const TRAFFIC_OPTIONS = [['humans', 'Humans'], ['bots', 'Bots'], ['all', 'All']];

// Dashboard-wide filters: apply to the stats, the daily chart, every list and the Visits table.
function PortalFilters({ traffic, onTraffic, includeOwn, onIncludeOwn, counts }) {
  const countFor = (key) => (key === 'humans' ? counts?.humans : key === 'bots' ? counts?.bots : counts ? counts.humans + counts.bots : undefined);
  return (
    <div className="portal-filters" role="group" aria-label="Analytics filters">
      <div className="portal-segmented" role="radiogroup" aria-label="Traffic">
        {TRAFFIC_OPTIONS.map(([key, label]) => (
          <button key={key} type="button" role="radio" aria-checked={traffic === key} className={traffic === key ? 'active' : ''} onClick={() => onTraffic(key)}>
            {label}{countFor(key) !== undefined && <span className="portal-segmented-count">{number.format(countFor(key))}</span>}
          </button>
        ))}
      </div>
      <label className="portal-check"><input type="checkbox" checked={includeOwn} onChange={(event) => onIncludeOwn(event.target.checked)} /> Include my visits</label>
      <span className="portal-card-hint">{includeOwn ? 'Your own visits are counted.' : 'Your own visits are left out of every number and chart.'}</span>
    </div>
  );
}

function VisitsPanel({ domain, showDomain, onOpen, refreshKey, includeOwn, traffic, visitor, onVisitor }) {
  const [page, setPage] = useState(1);
  const [data, setData] = useState(null);
  const [error, setError] = useState('');
  const [ownerOpen, setOwnerOpen] = useState(false);
  const [sort, setSort] = useState({ key: 'arrived', dir: 'desc' });
  const onSort = useCallback((column) => {
    setSort((current) => (current.key === column.key
      ? { key: column.key, dir: current.dir === 'asc' ? 'desc' : 'asc' }
      : { key: column.key, dir: column.first }));
  }, []);
  useEffect(() => { setPage(1); }, [domain, includeOwn, traffic, visitor, sort]);
  useEffect(() => {
    let active = true;
    setError('');
    const query = new URLSearchParams({ page: String(page), per_page: String(VISITS_PER_PAGE) });
    if (domain) query.set('domain', domain);
    if (includeOwn) query.set('include_owner', '1');
    query.set('traffic', traffic);
    if (visitor) query.set('visitor', visitor);
    query.set('sort', sort.key);
    query.set('dir', sort.dir);
    api(`/analytics/visits?${query}`)
      .then((body) => active && setData(body))
      .catch(() => active && setError('Unable to load visits.'));
    return () => { active = false; };
  }, [domain, page, refreshKey, includeOwn, traffic, visitor, sort]);
  const pages = data ? Math.max(1, Math.ceil(data.total / data.perPage)) : 1;
  return (
    <section className="panel portal-card">
      <div className="portal-card-head">
        <CardTitle icon="list">Visits</CardTitle>
        <div className="portal-visits-tools">
          <span className="portal-card-hint">{data ? `${number.format(data.total)} recorded · ${sortDescriptions[sort.key][sort.dir === 'asc' ? 0 : 1]} · ${browserTimeZone}` : 'Loading…'}</span>
          <button type="button" className="portal-button" onClick={() => setOwnerOpen((open) => !open)} aria-expanded={ownerOpen}>This is me…</button>
        </div>
      </div>
      {ownerOpen && <OwnerLinks onClose={() => setOwnerOpen(false)} />}
      {visitor && (
        <div className="portal-filter-pill" role="status">
          Showing visits by anonymous visitor <strong>#{visitor.slice(0, 6)}</strong>
          <button type="button" className="portal-button" onClick={() => onVisitor('')}>Show everyone</button>
        </div>
      )}
      {error && <div className="form-alert" role="alert">{error}</div>}
      {data && !data.visits.length && <p className="portal-empty">{traffic === 'bots' ? 'No bot visits recorded in this view.' : 'No visits match these filters yet. They appear here as soon as someone opens the site.'}</p>}
      {data && data.visits.length > 0 && (
        <table className="portal-table portal-visits">
          <thead><tr>{VISIT_COLUMNS.filter((column) => showDomain || !column.allDomainsOnly).map((column) => <SortHeader key={column.key} column={column} sort={sort} onSort={onSort} />)}</tr></thead>
          <tbody>
            {data.visits.map((visit) => (
              <tr key={visit.id} className={`portal-visit-row ${visit.isOwner ? 'is-owner' : ''}`} onClick={() => onOpen(visit.id)}>
                <td><button type="button" className="portal-visit-open" onClick={(event) => { event.stopPropagation(); onOpen(visit.id); }}>{formatDateTime(visit.startedAt)}</button></td>
                <td className="portal-visitor-cell"><VisitorChip visit={visit} onSelect={visit.visitor ? onVisitor : undefined} />{visit.isBot && <span className="portal-bot-chip" title={`Flagged as a bot (${visit.botReason || 'automated'})`}>Bot · {visit.botReason || 'auto'}</span>}{visit.visitorVisits > 1 && <span className="portal-muted"> {ordinal(visit.visitNumber || 1)} visit</span>}</td>
                {showDomain && <td>{visit.domain}</td>}
                <td className="portal-visit-path" title={`${visit.entryPath} → ${visit.exitPath}`}><span className="portal-path-chip">{visit.entryPath}</span>{visit.pageCount > 1 && visit.exitPath !== visit.entryPath && <><span className="portal-path-sep" aria-label="then">›</span><span className="portal-path-chip">{visit.exitPath}</span></>}</td>
                <td>{number.format(visit.pageCount)}</td>
                <td>{formatSpan(visit.durationSeconds)}</td>
                <td><LeftCell visit={visit} /></td>
                <td className="portal-visit-from" title={visitWhere(visit)}>{visit.referrer}</td>
              </tr>
            ))}
          </tbody>
        </table>
      )}
      {data && pages > 1 && (
        <div className="portal-pager">
          <button type="button" className="portal-button" disabled={page <= 1} onClick={() => setPage((value) => value - 1)}>Previous</button>
          <span>Page {page} of {pages}</span>
          <button type="button" className="portal-button" disabled={page >= pages} onClick={() => setPage((value) => value + 1)}>Next</button>
        </div>
      )}
    </section>
  );
}

function VisitJourney({ visitId, onClose, onVisitor }) {
  const [visit, setVisit] = useState(null);
  const [error, setError] = useState('');
  const [reloadKey, setReloadKey] = useState(0);
  const [refreshing, setRefreshing] = useState(false);
  const closeRef = useRef(null);
  useEffect(() => { setVisit(null); }, [visitId]);
  useEffect(() => {
    let active = true;
    setError('');
    setRefreshing(true);
    api(`/analytics/visits/${encodeURIComponent(visitId)}`)
      .then((body) => active && setVisit(body.visit))
      .catch(() => active && setError('Unable to load this visit.'))
      .finally(() => active && setRefreshing(false));
    return () => { active = false; };
  }, [visitId, reloadKey]);
  useEffect(() => {
    closeRef.current?.focus();
    const onKey = (event) => { if (event.key === 'Escape') onClose(); };
    window.addEventListener('keydown', onKey);
    return () => window.removeEventListener('keydown', onKey);
  }, [onClose]);
  return (
    <div className="portal-drawer-backdrop" onClick={onClose}>
      <aside className="portal-drawer" role="dialog" aria-modal="true" aria-labelledby="portal-journey-title" onClick={(event) => event.stopPropagation()}>
        <header className="portal-drawer-head">
          <div>
            <h2 id="portal-journey-title">Visit journey</h2>
            {visit && <p>{visit.domain} · {formatDateTime(visit.startedAt)}</p>}
          </div>
          <div className="portal-drawer-actions">
            <button type="button" className={`portal-icon-button ${refreshing ? 'spinning' : ''}`} onClick={() => setReloadKey((key) => key + 1)} disabled={refreshing} aria-label="Refresh visit journey" title="Refresh journey">
              <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true"><path d="M21 12a9 9 0 1 1-2.64-6.36" /><path d="M21 3v6h-6" /></svg>
            </button>
            <button ref={closeRef} type="button" className="portal-button" onClick={onClose} aria-label="Close visit journey">Close</button>
          </div>
        </header>
        {error && <div className="form-alert" role="alert">{error}</div>}
        {!visit && !error && <p className="portal-empty">Loading…</p>}
        {visit && (
          <>
            <dl className="portal-visit-facts">
              <div><dt>Arrived</dt><dd>{formatDateTime(visit.startedAt)}</dd></div>
              <div><dt>Left</dt><dd><LeftCell visit={visit} /></dd></div>
              <div><dt>Time on site</dt><dd>{formatSpan(visit.durationSeconds)}</dd></div>
              <div><dt>Pages viewed</dt><dd>{visit.pageCount}</dd></div>
              <div><dt>Came from</dt><dd>{visit.referrer}{visit.utm?.source ? ` (utm: ${[visit.utm.source, visit.utm.medium, visit.utm.campaign].filter(Boolean).join(' / ')})` : ''}</dd></div>
              <div><dt>Device</dt><dd>{visitWhere(visit) || 'Unknown'}</dd></div>
              <div className="portal-visit-fact-wide"><dt>Visitor</dt><dd className="portal-visitor-line">
                <VisitorChip visit={visit} />
                {visit.visitor && <span>{visit.isOwner ? 'Your browser · ' : ''}{visitorSummary(visit)}</span>}
                {visit.visitor && visit.visitorVisits > 1 && <button type="button" className="portal-button" onClick={() => { onVisitor(visit.visitor); onClose(); }}>See all their visits</button>}
              </dd></div>
            </dl>
            <ol className="portal-journey">
              {visit.pages.map((page) => (
                <li key={page.sequence}>
                  <span className="portal-journey-step" aria-hidden="true">{page.sequence}</span>
                  <div className="portal-journey-body">
                    <code>{page.path}</code>
                    {page.title && <span className="portal-journey-title">{page.title}</span>}
                    <span className="portal-journey-time">{formatClock(page.viewedAt)}{visit.active && page.sequence === visit.pages.length ? ' · viewing now' : page.seconds !== null ? ` · ${formatSpan(page.seconds)} on page` : ''}</span>
                  </div>
                </li>
              ))}
              <li className="portal-journey-exit">
                <span className="portal-journey-step" aria-hidden="true">{visit.active ? '•' : '⏏'}</span>
                <div className="portal-journey-body">
                  {visit.active
                    ? <strong>Still on the site</strong>
                    : <><strong>Left the site</strong><span className="portal-journey-time">{formatDateTime(visit.leftAt)}{visit.leftAtSource === 'estimated' ? ' (approx., last activity)' : ''}</span></>}
                </div>
              </li>
            </ol>
          </>
        )}
      </aside>
    </div>
  );
}

// Latest uptime check next to "Live data · Refresh". Polls the API every minute;
// for All domains it opens a per-site list.
function SiteHealthBadge({ domain, refreshKey, onExpired }) {
  const [health, setHealth] = useState(null);
  const [open, setOpen] = useState(false);
  const [now, setNow] = useState(() => new Date());
  const wrapRef = useRef(null);
  useEffect(() => {
    let active = true;
    const load = () => api('/site-health')
      .then((body) => { if (active) { setHealth(body); setNow(new Date()); } })
      .catch((err) => { if (active && err.status === 401) onExpired(); });
    load();
    const timer = setInterval(load, HEALTH_POLL_MS);
    return () => { active = false; clearInterval(timer); };
  }, [refreshKey, onExpired]);
  useEffect(() => { setOpen(false); }, [domain]);
  useEffect(() => {
    if (!open) return undefined;
    const close = (event) => { if (!wrapRef.current?.contains(event.target)) setOpen(false); };
    const esc = (event) => { if (event.key === 'Escape') setOpen(false); };
    document.addEventListener('mousedown', close);
    document.addEventListener('keydown', esc);
    return () => { document.removeEventListener('mousedown', close); document.removeEventListener('keydown', esc); };
  }, [open]);
  const badge = healthBadge(health, domain, now);
  if (!badge) return null;
  const tz = health.timezone;
  return (
    <div className="portal-health-wrap" ref={wrapRef}>
      <button type="button" className={`portal-health-badge health-${badge.status}`} title={badge.title} aria-expanded={open} onClick={() => setOpen((v) => !v)}>
        <span className="portal-health-dot" aria-hidden="true" />
        <span className="portal-health-label"><span className="portal-health-kicker">Site health</span>{badge.label}</span>
      </button>
      {open && badge.sites && (
        <div className="portal-health-pop" role="dialog" aria-label="Site health">
          <div className="portal-health-pop-head">Site health <span>slow over {formatMs(health.slow_ms)} · checked every 5 min</span></div>
          <ul>
            {badge.sites.map((site) => (
              <li key={site.domain} className={`health-${site.status || 'unknown'}`}>
                <span className="portal-health-dot" aria-hidden="true" />
                <span className="portal-health-site">{site.domain}</span>
                <span className="portal-health-meta">
                  {site.status ? <>{site.status === 'up' ? 'Up' : site.status === 'slow' ? 'Slow' : 'Down'}{site.http_status ? ` · HTTP ${site.http_status}` : site.status === 'down' ? ' · no response' : ''}{site.response_ms != null ? ` · ${formatMs(site.response_ms)}` : ''}</> : 'Not checked yet'}
                  {site.error && !site.http_status && <em>{site.error}</em>}
                </span>
                <span className="portal-health-time">{formatPolled(site.checked_at, now, tz)}</span>
              </li>
            ))}
          </ul>
        </div>
      )}
    </div>
  );
}

export default function PortalDashboard({ user, onLogout, signingOut, onExpired }) {
  const [domains, setDomains] = useState([]);
  const [loading, setLoading] = useState(true);
  const [loadError, setLoadError] = useState('');
  const [apiReady, setApiReady] = useState(false);
  const [selected, setSelected] = useState(ALL_DOMAINS);
  const [summary, setSummary] = useState(null);
  const [openVisit, setOpenVisit] = useState(null);
  const [refreshKey, setRefreshKey] = useState(0);
  const [visitorFilter, setVisitorFilter] = useState('');
  // Owner decision 2026-12-08: own visits are excluded unless "Include my visits"
  // is ticked; traffic defaults to Humans. Both choices are remembered.
  const [includeOwn, setIncludeOwn] = useState(() => { try { return localStorage.getItem('portal_include_own') === '1'; } catch { return false; } });
  const changeIncludeOwn = useCallback((value) => {
    setIncludeOwn(value);
    try { localStorage.setItem('portal_include_own', value ? '1' : '0'); } catch { /* ignore */ }
  }, []);
  const [traffic, setTraffic] = useState(() => { try { const v = localStorage.getItem('portal_traffic'); return ['humans', 'bots', 'all'].includes(v) ? v : 'humans'; } catch { return 'humans'; } });
  const changeTraffic = useCallback((value) => {
    setTraffic(value);
    try { localStorage.setItem('portal_traffic', value); } catch { /* ignore */ }
  }, []);
  useEffect(() => { setVisitorFilter(''); }, [selected]);

  useEffect(() => {
    let active = true;
    api('/status').then((s) => active && setApiReady(s.status === 'ready')).catch(() => {});
    Promise.all([api('/domains'), api('/mailboxes')])
      .then(([domainResult, mailboxResult]) => {
        if (!active) return;
        // Sites sending live visits are always listed, even without a mailbox.
        return api('/analytics/summary?days=1').catch(() => ({})).then((live) => {
          if (!active) return;
          const list = portalDomains(domainResult.domains, mailboxResult.mailboxes, live.tracked_domains || []);
          setDomains(list);
          setSelected(readPortalDomain(window.location.search, list));
        });
      })
      .catch((err) => {
        if (!active) return;
        if (err.status === 401) onExpired();
        setLoadError('Unable to load your domains.');
      })
      .finally(() => active && setLoading(false));
    return () => { active = false; };
  }, [onExpired]);

  useEffect(() => {
    const onPop = () => setSelected(readPortalDomain(window.location.search, domains));
    window.addEventListener('popstate', onPop);
    return () => window.removeEventListener('popstate', onPop);
  }, [domains]);

  useEffect(() => {
    document.title = portalPageTitle(selected);
  }, [selected]);

  const choose = useCallback((domain) => {
    setSelected(domain);
    window.history.pushState(null, '', portalDomainUrl(window.location.href, domain));
  }, []);

  useEffect(() => {
    let active = true;
    setSummary(null);
    const query = new URLSearchParams({ days: String(RANGE_DAYS), tz: browserTimeZone });
    if (selected) query.set('domain', selected);
    if (includeOwn) query.set('include_owner', '1');
    query.set('traffic', traffic);
    api(`/analytics/summary?${query}`)
      .then((body) => active && setSummary(body))
      .catch((err) => {
        if (!active) return;
        if (err.status === 401) onExpired();
        setSummary({ tracked: false, failed: true });
      });
    return () => { active = false; };
  }, [selected, refreshKey, onExpired, includeOwn, traffic]);

  const closeVisit = useCallback(() => setOpenVisit(null), []);
  const trackedDomains = summary?.tracked_domains || [];
  // Remember which domains are live so the filter bar stays put while reloading.
  const [knownTracked, setKnownTracked] = useState([]);
  useEffect(() => { if (summary?.tracked_domains) setKnownTracked(summary.tracked_domains); }, [summary]);
  const showFilters = selected ? knownTracked.includes(selected) : knownTracked.length > 0;
  // Live when the API reports this domain (or, for All domains, any domain) as tracked.
  const live = Boolean(summary?.tracked && (selected || trackedDomains.length));
  const metrics = useMemo(() => {
    if (live) return liveMetrics(summary);
    if (selected) return sampleDomainMetrics(selected);
    return null;
  }, [live, summary, selected]);

  return (
    <div className="shell portal-shell" style={portalThemeStyle(selected)} data-portal-theme={portalTheme(selected).name}>
      <aside className="sidebar">
        <div className="identity identity-with-logo"><img className="brand-logo" src={MADE_NORTH_LOGO} alt="Made North Technologies" width="2048" height="682" /></div>
        <nav aria-label="Portal" className="folder-nav">
          <a className="nav-link selected" aria-current="page" href="/portal/dashboard">
            <svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.8" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true"><rect x="3" y="3" width="7" height="9" rx="1.5" /><rect x="14" y="3" width="7" height="5" rx="1.5" /><rect x="14" y="12" width="7" height="9" rx="1.5" /><rect x="3" y="16" width="7" height="5" rx="1.5" /></svg>
            <span>Dashboard</span>
          </a>
          <a className="nav-link" href="/">
            <svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.8" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true"><rect x="3" y="5" width="18" height="14" rx="2" /><path d="m3 7 9 6 9-6" /></svg>
            <span>Mail</span>
          </a>
        </nav>
        <div className="section-label mailbox-label">DOMAINS</div>
        <nav aria-label="Domains" className="mailbox-nav">
          <button type="button" className={`mailbox-link ${selected === ALL_DOMAINS ? 'selected' : ''}`} aria-current={selected === ALL_DOMAINS ? 'page' : undefined} onClick={() => choose(ALL_DOMAINS)}>All domains</button>
          {domains.map((domain) => (
            <button key={domain} type="button" className={`mailbox-link portal-domain-link ${selected === domain ? 'selected' : ''}`} style={mailboxBrand(domain).style} aria-current={selected === domain ? 'page' : undefined} onClick={() => choose(domain)}>
              <DomainBadge domain={domain} /><span>{domain}</span>
            </button>
          ))}
          {!loading && !domains.length && <span className="sidebar-hint">Add domains in Mail settings</span>}
        </nav>
        <div className="sidebar-bottom"><a className="sidebar-partners" href="/partner-sites/">Partner Sites</a><span className="account-avatar">{(user.name || 'A').charAt(0).toUpperCase()}</span><span className="account-name" title={user.name}>Signed in as <strong>{user.name}</strong></span></div>
      </aside>
      <div className="main">
        <header className="topbar">
          <label className="portal-domain-select">
            <span>Domain:</span>
            <select value={selected} onChange={(event) => choose(event.target.value)} disabled={loading}>
              <option value={ALL_DOMAINS}>All domains{domains.length ? ` (${domains.length})` : ''}</option>
              {domains.map((domain) => <option key={domain} value={domain}>{domain}</option>)}
            </select>
          </label>
          <div className="topbar-actions"><div className={`api-pill ${apiReady ? 'ready' : ''}`} role="status"><span className="server-dot" />{apiReady ? 'Connected' : 'Unavailable'}</div><button className="signout-button" type="button" onClick={onLogout} disabled={signingOut}>{signingOut ? 'Signing out…' : 'Sign out'}</button></div>
        </header>
        <main className="content portal-content">
          <div className="portal-heading">
            <svg className="portal-heading-wave" viewBox="0 0 600 120" preserveAspectRatio="none" aria-hidden="true"><path d="M0 120 C120 120 170 30 300 40 C420 50 470 0 600 10 V120 Z" /><path d="M120 120 C230 110 300 60 410 70 C500 78 540 40 600 45 V120 Z" /></svg>
            <div className="portal-heading-main">
              <span className="portal-hero-icon">{selected ? <DomainBadge domain={selected} /> : <Icon name="globe" size={30} />}</span>
              <div>
                <h1>{selected || 'All domains'}</h1>
                <p>{live ? 'Website analytics' : 'Visitors and events'} · Last {RANGE_DAYS} days</p>
              </div>
            </div>
            <div className="portal-heading-actions">
              <SiteHealthBadge domain={selected} refreshKey={refreshKey} onExpired={onExpired} />
              {summary && (live
                ? <button type="button" className="portal-live-badge" title="Real visits recorded by the tracker. Click to refresh." onClick={() => setRefreshKey((key) => key + 1)}><Icon name="refresh" size={16} />Live data · Refresh</button>
                : <span className="portal-sample-badge" title="Analytics collection is not connected yet">Sample data</span>)}
            </div>
          </div>
          {summary && !live && (
            <p className="portal-notice" role="note">
              <strong>Sample data.</strong> {summary.failed
                ? 'Live analytics could not be loaded, so these numbers are placeholders.'
                : `These numbers are placeholders for layout only. ${selected || 'This domain'} is not sending visits yet${trackedDomains.length ? ` (live now: ${trackedDomains.join(', ')})` : ''}.`}
            </p>
          )}
          {loadError && <div className="form-alert" role="alert">{loadError}</div>}
          {showFilters && <PortalFilters traffic={traffic} onTraffic={changeTraffic} includeOwn={includeOwn} onIncludeOwn={changeIncludeOwn} counts={summary?.trafficCounts} />}
          {!summary && <p className="portal-empty">Loading analytics…</p>}

          {metrics && (
            <div className="portal-stats">
              {live ? <>
                <StatTile icon="user" label="Visitors" value={number.format(metrics.totals.visitors)} hint={`Unique ${traffic === 'bots' ? 'bots' : traffic === 'all' ? 'visitors and bots' : 'anonymous visitors'}${includeOwn ? ' · incl. you' : ''}`} />
                <StatTile icon="layers" label="Visits" value={number.format(metrics.totals.visits)} hint={`${Math.round((metrics.totals.bounceRate || 0) * 100)}% viewed one page`} />
                <StatTile icon="eye" label="Page views" value={number.format(metrics.totals.pageViews)} hint="All pages" />
                <StatTile icon="clock" label="Avg. visit" value={formatDuration(metrics.totals.avgSessionSeconds)} hint="Time on site" />
              </> : <>
                <StatTile icon="user" label="Visitors" value={number.format(metrics.totals.visitors)} hint={`Unique, last ${RANGE_DAYS} days`} />
                <StatTile icon="eye" label="Page views" value={number.format(metrics.totals.pageViews)} hint="All pages" />
                <StatTile icon="layers" label="Events" value={number.format(metrics.totals.events)} hint="Tracked interactions" />
                <StatTile icon="clock" label="Avg. session" value={formatDuration(metrics.totals.avgSessionSeconds)} hint="Time on site" />
              </>}
            </div>
          )}

          {metrics && (
            <section className="panel portal-card">
              <CardTitle icon="bars">Daily visitors (last {RANGE_DAYS} days)</CardTitle>
              <VisitorsChart daily={metrics.daily} />
            </section>
          )}

          {!selected && summary && (
            <section className="panel portal-card">
              <CardTitle icon="table">By domain</CardTitle>
              <table className="portal-table">
                <thead><tr><th scope="col">Domain</th><th scope="col">Visitors</th><th scope="col">Visits</th><th scope="col">Page views</th><th scope="col">Avg. visit</th></tr></thead>
                <tbody>
                  {domains.map((domain) => {
                    const row = metrics?.perDomain?.find((item) => item.domain === domain);
                    const tracked = trackedDomains.includes(domain);
                    return (
                      <tr key={domain}>
                        <th scope="row"><button type="button" className="portal-table-domain" onClick={() => choose(domain)}><DomainBadge domain={domain} />{domain}</button></th>
                        {tracked ? <>
                          <td>{number.format(row?.visitors || 0)}</td>
                          <td>{number.format(row?.visits || 0)}</td>
                          <td>{number.format(row?.pageViews || 0)}</td>
                          <td>{formatDuration(row?.avgSessionSeconds || 0)}</td>
                        </> : <td colSpan="4" className="portal-muted">Not connected yet</td>}
                      </tr>
                    );
                  })}
                </tbody>
              </table>
            </section>
          )}

          {live && <VisitsPanel domain={selected} showDomain={!selected} onOpen={setOpenVisit} refreshKey={refreshKey} includeOwn={includeOwn} traffic={traffic} visitor={visitorFilter} onVisitor={setVisitorFilter} />}

          {metrics && live && (
            <div className="portal-grid-2">
              <RankedList title="Top pages" icon="file" items={metrics.topPages} unit="page views" />
              <RankedList title="Entry pages" icon="enter" items={metrics.entryPages} unit="visits" />
              <RankedList title="Exit pages" icon="exit" items={metrics.exitPages} unit="visits" />
              <RankedList title="Referrers" icon="link" items={metrics.referrers} unit="visits" />
              <DonutCard title="Devices" icon="monitor" items={metrics.devices} unit="visits" />
              <DonutCard title="Countries" icon="globe" items={metrics.countries} unit="visits" />
            </div>
          )}

          {metrics && !live && (
            <>
              <div className="portal-grid-2">
                <RankedList title="Top pages" icon="file" items={metrics.topPages} unit="page views" />
                <RankedList title="Top events" icon="layers" items={metrics.topEvents} unit="events" />
                <RankedList title="Referrers" icon="link" items={metrics.referrers} unit="visitors" />
                <DonutCard title="Countries" icon="globe" items={metrics.countries} unit="visitors" />
              </div>
              <section className="panel portal-card">
                <CardTitle icon="list">Recent events</CardTitle>
                <table className="portal-table">
                  <thead><tr><th scope="col">Event</th><th scope="col">Page</th><th scope="col">Country</th><th scope="col">When</th></tr></thead>
                  <tbody>
                    {metrics.recent.map((item) => (
                      <tr key={item.id}>
                        <td><code>{item.event}</code></td>
                        <td>{item.path}</td>
                        <td>{item.country}</td>
                        <td>{item.minutesAgo < 60 ? `${item.minutesAgo} min ago` : `${Math.floor(item.minutesAgo / 60)} h ago`}</td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </section>
            </>
          )}
        </main>
        {openVisit && <VisitJourney visitId={openVisit} onClose={closeVisit} onVisitor={setVisitorFilter} />}
      </div>
    </div>
  );
}
