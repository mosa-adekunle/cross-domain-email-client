import React, { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import { mailboxBrand } from './mailboxBrands.js';
import {
  ALL_DOMAINS, RANGE_DAYS, formatDuration, portalDomainUrl, portalDomains, readPortalDomain,
  sampleAllMetrics, sampleDomainMetrics,
} from './portalData.js';
import { portalPageTitle, portalTheme, portalThemeStyle } from './portalThemes.js';
import { MADE_NORTH_LOGO, brandAsset } from './brandAssets.js';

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

function StatTile({ label, value, hint }) {
  return (
    <div className="portal-stat">
      <span className="portal-stat-label">{label}</span>
      <strong className="portal-stat-value">{value}</strong>
      <span className="portal-stat-hint">{hint}</span>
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
  const height = 220;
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
              {(i % 2 === 0 || i === daily.length - 1) && <text x={x + barW / 2} y={height - 8} textAnchor="middle" className="portal-axis">{shortDate.format(new Date(`${day.date}T00:00:00Z`))}</text>}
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

function RankedList({ title, items, unit }) {
  const max = Math.max(1, ...items.map((item) => item.count));
  return (
    <section className="panel portal-card">
      <h2>{title}</h2>
      <ol className="portal-ranked">
        {items.map((item) => (
          <li key={item.label}>
            <div className="portal-ranked-row"><span className="portal-ranked-label" title={item.label}>{item.label}</span><span className="portal-ranked-value">{number.format(item.count)}</span></div>
            <div className="portal-meter" aria-hidden="true"><span style={{ width: `${(item.count / max) * 100}%` }} /></div>
          </li>
        ))}
      </ol>
      <span className="visually-hidden">{unit}</span>
    </section>
  );
}

export default function PortalDashboard({ user, onLogout, signingOut, onExpired }) {
  const [domains, setDomains] = useState([]);
  const [loading, setLoading] = useState(true);
  const [loadError, setLoadError] = useState('');
  const [apiReady, setApiReady] = useState(false);
  const [selected, setSelected] = useState(ALL_DOMAINS);

  useEffect(() => {
    let active = true;
    api('/status').then((s) => active && setApiReady(s.status === 'ready')).catch(() => {});
    Promise.all([api('/domains'), api('/mailboxes')])
      .then(([domainResult, mailboxResult]) => {
        if (!active) return;
        const list = portalDomains(domainResult.domains, mailboxResult.mailboxes);
        setDomains(list);
        setSelected(readPortalDomain(window.location.search, list));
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

  const metrics = useMemo(() => (selected ? sampleDomainMetrics(selected) : sampleAllMetrics(domains)), [selected, domains]);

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
            <span>Domain</span>
            <select value={selected} onChange={(event) => choose(event.target.value)} disabled={loading}>
              <option value={ALL_DOMAINS}>All domains{domains.length ? ` (${domains.length})` : ''}</option>
              {domains.map((domain) => <option key={domain} value={domain}>{domain}</option>)}
            </select>
          </label>
          <div className="topbar-actions"><div className={`api-pill ${apiReady ? 'ready' : ''}`} role="status"><span className="server-dot" />{apiReady ? 'Connected' : 'Unavailable'}</div><button className="signout-button" type="button" onClick={onLogout} disabled={signingOut}>{signingOut ? 'Signing out…' : 'Sign out'}</button></div>
        </header>
        <main className="content portal-content">
          <div className="portal-heading">
            <div>
              <h1>{selected ? <><span className="portal-hero-badge"><DomainBadge domain={selected} /></span> {selected}</> : 'All domains'}</h1>
              <p>Visitors and events · last {RANGE_DAYS} days</p>
            </div>
            <span className="portal-sample-badge" title="Analytics collection is not connected yet">Sample data</span>
          </div>
          <p className="portal-notice" role="note"><strong>Sample data.</strong> These numbers are placeholders generated for layout only. Real visitor and event figures will appear once each site sends analytics to the portal.</p>
          {loadError && <div className="form-alert" role="alert">{loadError}</div>}

          <div className="portal-stats">
            <StatTile label="Visitors" value={number.format(metrics.totals.visitors)} hint={`Unique, last ${RANGE_DAYS} days`} />
            <StatTile label="Page views" value={number.format(metrics.totals.pageViews)} hint="All pages" />
            <StatTile label="Events" value={number.format(metrics.totals.events)} hint="Tracked interactions" />
            <StatTile label="Avg. session" value={formatDuration(metrics.totals.avgSessionSeconds)} hint="Time on site" />
          </div>

          <section className="panel portal-card">
            <h2>Daily visitors</h2>
            <VisitorsChart daily={metrics.daily} />
          </section>

          {!selected && metrics.perDomain?.length > 0 && (
            <section className="panel portal-card">
              <h2>By domain</h2>
              <table className="portal-table">
                <thead><tr><th scope="col">Domain</th><th scope="col">Visitors</th><th scope="col">Page views</th><th scope="col">Events</th><th scope="col">Avg. session</th></tr></thead>
                <tbody>
                  {metrics.perDomain.map((item) => (
                    <tr key={item.domain}>
                      <th scope="row"><button type="button" className="portal-table-domain" onClick={() => choose(item.domain)}><DomainBadge domain={item.domain} />{item.domain}</button></th>
                      <td>{number.format(item.totals.visitors)}</td>
                      <td>{number.format(item.totals.pageViews)}</td>
                      <td>{number.format(item.totals.events)}</td>
                      <td>{formatDuration(item.totals.avgSessionSeconds)}</td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </section>
          )}

          <div className="portal-grid-2">
            <RankedList title="Top pages" items={metrics.topPages} unit="page views" />
            <RankedList title="Top events" items={metrics.topEvents} unit="events" />
            <RankedList title="Referrers" items={metrics.referrers} unit="visitors" />
            <RankedList title="Countries" items={metrics.countries} unit="visitors" />
          </div>

          <section className="panel portal-card">
            <h2>Recent events</h2>
            <table className="portal-table">
              <thead><tr><th scope="col">Event</th>{!selected && <th scope="col">Domain</th>}<th scope="col">Page</th><th scope="col">Country</th><th scope="col">When</th></tr></thead>
              <tbody>
                {metrics.recent.map((item) => (
                  <tr key={item.id}>
                    <td><code>{item.event}</code></td>
                    {!selected && <td>{item.domain}</td>}
                    <td>{item.path}</td>
                    <td>{item.country}</td>
                    <td>{item.minutesAgo < 60 ? `${item.minutesAgo} min ago` : `${Math.floor(item.minutesAgo / 60)} h ago`}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          </section>
        </main>
      </div>
    </div>
  );
}
