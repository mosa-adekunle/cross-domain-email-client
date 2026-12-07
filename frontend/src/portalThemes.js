// Brand themes for the portal dashboard, taken from each site's own code:
// - receiptboss.ca: receiptboss apps/web (LandingPage.css --rb-teal/--rb-ink, SiteFooter.css green)
// - madenorth.dev: made-north resources/css/app.css (--button-primary red, #07162e ink)
// - ticketneon.com: ticket-neon web/public/styles/base.css (--tn-pink, --tn-violet, --tn-panel)
// - deadmonville.com: made-north-games public/assets/deadmonville-info.css (#c5ff45 lime, #07110d/#31452f greens)
// - santasbag.ca: brand reds from the Santa's Bag logo already bundled at /brands/santasbag.svg
// Domains without a repo or reachable site use the neutral Made North theme.
//
// `bar` is the chart/meter fill and keeps at least 3:1 contrast on white.
export const NEUTRAL_THEME = Object.freeze({
  name: 'Made North (neutral)',
  accent: '#3867f6',
  bar: '#2f4a78',
  ink: '#07162e',
  tint: '#e8eef8',
  heroFrom: '#07162e',
  heroTo: '#2f4a78',
});

const themes = {
  'receiptboss.ca': { name: 'ReceiptBoss', accent: '#00b895', bar: '#008e77', ink: '#090d29', tint: '#e0f6f0', heroFrom: '#090d29', heroTo: '#008e77' },
  'madenorth.dev': { name: 'Made North', accent: '#d50012', bar: '#d50012', ink: '#07162e', tint: '#fde8ea', heroFrom: '#07162e', heroTo: '#b9000f' },
  'ticketneon.com': { name: 'Ticket Neon', accent: '#f337cc', bar: '#9749ff', ink: '#11142d', tint: '#f3eaff', heroFrom: '#11142d', heroTo: '#9749ff' },
  'deadmonville.com': { name: 'Deadmonville', accent: '#c5ff45', bar: '#456333', ink: '#07110d', tint: '#eef8dc', heroFrom: '#07110d', heroTo: '#31452f' },
  'santasbag.ca': { name: "Santa's Bag", accent: '#e83a2f', bar: '#c92a22', ink: '#3a0d0a', tint: '#fdebe9', heroFrom: '#c92a22', heroTo: '#ed3b2f' },
};

export function portalTheme(domain) {
  return themes[domain] || NEUTRAL_THEME;
}

export function hasBrandTheme(domain) {
  return Object.hasOwn(themes, domain);
}

export function portalThemeStyle(domain) {
  const t = portalTheme(domain);
  return {
    '--portal-accent': t.accent,
    '--portal-bar': t.bar,
    '--portal-ink': t.ink,
    '--portal-tint': t.tint,
    '--portal-hero-from': t.heroFrom,
    '--portal-hero-to': t.heroTo,
  };
}

export function portalPageTitle(domain) {
  return `Portal - ${domain || 'All domains'} - Made North Technologies`;
}
