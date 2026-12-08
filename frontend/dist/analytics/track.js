/*
 * Made North first-party visit tracker (no cookies, no third parties).
 *
 * Add to any site listed in the portal's ANALYTICS_DOMAINS:
 *   <script defer src="https://mail.madenorth.dev/analytics/track.js"></script>
 *
 * Records one "visit" per browser tab: each page path in order with the time
 * it was opened, and the time the visitor left (tab hidden/closed). A random
 * visit id lives in sessionStorage only and expires after 30 idle minutes.
 * Query strings and fragments are never sent. Counts every real visit,
 * including browsers that send Do Not Track / GPC (owner decision 2026-12-07). ReceiptBoss bundles the same logic in visitTracking.ts.
 */
(function () {
  'use strict';
  var script = document.currentScript;
  var endpoint = (script && script.getAttribute('data-endpoint')) ||
    (script && script.src ? new URL('/api/collect', script.src).href : 'https://mail.madenorth.dev/api/collect');
  var KEY = 'mn_visit';
  var IDLE_MS = 30 * 60 * 1000;
  var HEARTBEAT_MS = 30 * 1000;
  var nav = navigator;
  if (window.__mnVisitTracker) return;
  if (/^(localhost|127\.|\[::1\])/.test(location.hostname) || location.protocol !== 'https:') return;
  window.__mnVisitTracker = true;

  // Private "this is me" link from the portal: #mn-owner=TOKEN (or =off).
  // Kept in localStorage and a parent-domain cookie so www and apex share it.
  var cookieDomain = location.hostname.replace(/^www\./, '');
  function ownerCookie(value) {
    var base = '; Domain=' + cookieDomain + '; Path=/; SameSite=Lax; Secure';
    if (value === undefined) { var m = /(?:^|;\s*)mn_owner=([A-Za-z0-9]+)/.exec(document.cookie); return m ? m[1] : null; }
    document.cookie = value ? 'mn_owner=' + value + '; Max-Age=157680000' + base : 'mn_owner=; Max-Age=0' + base;
  }
  function notice(text) {
    var el = document.createElement('div');
    el.setAttribute('role', 'status'); el.textContent = text;
    el.style.cssText = 'position:fixed;left:50%;bottom:24px;transform:translateX(-50%);z-index:2147483647;background:#0b1f33;color:#fff;padding:12px 18px;border-radius:12px;font:600 14px/1.4 system-ui,sans-serif;box-shadow:0 8px 30px rgba(0,0,0,.25);max-width:90vw;text-align:center';
    var attach = function () { document.body.appendChild(el); setTimeout(function () { el.remove(); }, 6000); };
    if (document.body) attach(); else addEventListener('DOMContentLoaded', attach, { once: true });
  }
  var owner = null;
  try {
    var ownerMatch = /(?:^#|&)mn-owner=([A-Za-z0-9]+)/.exec(location.hash);
    if (ownerMatch) {
      history.replaceState(history.state, '', location.pathname + location.search);
      if (ownerMatch[1] === 'off') {
        localStorage.removeItem('mn_owner'); ownerCookie(null);
        notice('This browser is no longer marked as you in Made North analytics.');
      } else {
        localStorage.setItem('mn_owner', ownerMatch[1]); ownerCookie(ownerMatch[1]);
        notice('Done: visits from this browser are now marked as "You" in your Made North portal.');
      }
    }
    owner = (ownerMatch && ownerMatch[1] === 'off') ? null : (localStorage.getItem('mn_owner') || ownerCookie());
    if (owner) { localStorage.setItem('mn_owner', owner); if (!ownerCookie()) ownerCookie(owner); }
  } catch (e) { owner = ownerCookie(); }
  var currentPath = null;
  var visibleSince = document.visibilityState === 'visible' ? Date.now() : 0;
  var engagedMs = 0;
  var lastInteraction = Date.now();
  var timer = 0;

  function uuid() {
    if (window.crypto && crypto.randomUUID) return crypto.randomUUID();
    var b = crypto.getRandomValues(new Uint8Array(16));
    b[6] = (b[6] & 15) | 64; b[8] = (b[8] & 63) | 128;
    var h = Array.prototype.map.call(b, function (x) { return (x + 256).toString(16).slice(1); }).join('');
    return h.slice(0, 8) + '-' + h.slice(8, 12) + '-' + h.slice(12, 16) + '-' + h.slice(16, 20) + '-' + h.slice(20);
  }
  function read() { try { return JSON.parse(sessionStorage.getItem(KEY) || 'null'); } catch (e) { return null; } }
  function save(state) { try { sessionStorage.setItem(KEY, JSON.stringify(state)); } catch (e) { /* private mode */ } }
  // Returns the visit, starting a new one after 30 idle minutes.
  function visit(forceCheck) {
    var state = read();
    var now = Date.now();
    var fresh = !state || !state.id || now - state.last > IDLE_MS;
    if (fresh) state = { id: uuid(), last: now };
    else if (!forceCheck) state.last = now;
    if (!forceCheck || fresh) save(state);
    return { id: state.id, fresh: fresh };
  }
  function send(payload) {
    var body = JSON.stringify(payload);
    try {
      if (nav.sendBeacon && nav.sendBeacon(endpoint, body)) return;
    } catch (e) { /* fall through */ }
    try { fetch(endpoint, { method: 'POST', body: body, keepalive: true, mode: 'no-cors', credentials: 'omit' }); } catch (e) { /* ignore */ }
  }
  function engagedSeconds() {
    var total = engagedMs + (visibleSince ? Date.now() - visibleSince : 0);
    return Math.round(total / 1000);
  }
  function pageview() {
    var path = location.pathname || '/';
    if (path === currentPath) return;
    var v = visit(false);
    var payload = { t: 'pageview', v: v.id, p: path, ti: document.title.slice(0, 200), w: screen.width };
    if (nav.webdriver) payload.wd = true; // recorded, flagged as a bot
    if (owner) payload.o = owner;
    if (currentPath === null) {
      payload.r = document.referrer || '';
      var q = new URLSearchParams(location.search);
      payload.u = { s: q.get('utm_source'), m: q.get('utm_medium'), c: q.get('utm_campaign') };
    }
    currentPath = path;
    engagedMs = 0;
    visibleSince = document.visibilityState === 'visible' ? Date.now() : 0;
    // Let single-page apps update document.title for the new route first.
    setTimeout(function () { payload.ti = document.title.slice(0, 200); send(payload); }, 50);
  }
  function leave() {
    if (currentPath === null) return;
    var v = visit(true);
    if (v.fresh) return;
    send({ t: 'leave', v: v.id, e: engagedSeconds() });
    if (visibleSince) { engagedMs += Date.now() - visibleSince; visibleSince = 0; }
  }
  function heartbeat() {
    if (document.visibilityState !== 'visible' || Date.now() - lastInteraction > IDLE_MS) return;
    var v = visit(false);
    if (v.fresh) { currentPath = null; pageview(); return; }
    send({ t: 'ping', v: v.id, e: engagedSeconds() });
  }

  ['pushState', 'replaceState'].forEach(function (name) {
    var original = history[name];
    history[name] = function () {
      var result = original.apply(this, arguments);
      setTimeout(pageview, 0);
      return result;
    };
  });
  addEventListener('popstate', function () { setTimeout(pageview, 0); });
  ['pointerdown', 'keydown', 'scroll', 'touchstart'].forEach(function (type) {
    addEventListener(type, function () { lastInteraction = Date.now(); }, { passive: true, capture: true });
  });
  document.addEventListener('visibilitychange', function () {
    if (document.visibilityState === 'hidden') { leave(); return; }
    visibleSince = Date.now();
    lastInteraction = Date.now();
    var v = visit(true);
    if (v.fresh) { currentPath = null; pageview(); } else { visit(false); send({ t: 'ping', v: v.id }); }
  });
  addEventListener('pagehide', leave);
  addEventListener('pageshow', function (event) { if (event.persisted) { currentPath = null; pageview(); } });
  timer = setInterval(heartbeat, HEARTBEAT_MS);
  void timer;
  pageview();
})();
