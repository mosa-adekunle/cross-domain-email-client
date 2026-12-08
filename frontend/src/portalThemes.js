// Brand themes for the portal dashboard, taken from each site's own code.
//
// receiptboss.ca  (receiptboss apps/web)
//   #00b895 --green in App.css :root / --rb-teal, logo + favicon + theme-color, primary buttons
//   #009579 button hover/darker teal (App.css), #090d29 --rb-ink, #e3faf1 landing mint background
// madenorth.dev   (made-north resources/css/app.css)
//   #d50012 / #d50112 --button-primary + logo red, #071d2c --navy (header buttons, CTA band)
// ticketneon.com  (ticket-neon web/public/styles/base.css)
//   brand gradient #fc54b8 -> #c161f7 -> #648bff, --tn-pink #f337cc, --tn-violet #9749ff, page #090a1b
// deadmonville.com (made-north-games public/assets/deadmonville-info.css)
//   lime #c5ff45 brand text / #baff36 CTA, page greens #07110d -> #182c17, #456333 border green
// davincicanvas.madenorth.dev (davincicanvas public/styles.css, index.html)
//   #ec1466 --pink + theme-color, #c90a53 darker pink (settings badge), #17203a --ink,
//   #fff1f7 active-card tint, CTA gradient #fa8b00 -> #ee166e; logo mark public/assets/partners/canvas.svg
// santasbag.ca    reds from the Santa's Bag logo bundled at src/assets/brands/santasbag.svg
// Anything else uses the neutral Made North theme.
export const NEUTRAL_THEME = Object.freeze({
  name: 'Made North (neutral)',
  accent: '#3867f6',
  bar: '#2f4a78',
  barActive: '#07162e',
  ink: '#07162e',
  tint: '#e8eef8',
  hero: 'linear-gradient(120deg, #07162e, #2f4a78)',
  heroText: '#ffffff',
});

const themes = {
  'receiptboss.ca': {
    name: 'ReceiptBoss', accent: '#00b895', bar: '#00b895', barActive: '#009579', ink: '#090d29', tint: '#e3faf1',
    hero: 'linear-gradient(120deg, #00b895, #009579)', heroText: '#ffffff',
  },
  'madenorth.dev': {
    name: 'Made North', accent: '#d50012', bar: '#d50012', barActive: '#b9000f', ink: '#071d2c', tint: '#fde8ea',
    hero: 'linear-gradient(120deg, #071d2c 35%, #d50012)', heroText: '#ffffff',
  },
  'ticketneon.com': {
    name: 'Ticket Neon', accent: '#f337cc', bar: '#c161f7', barActive: '#9749ff', ink: '#090a1b', tint: '#f6ecff',
    hero: 'linear-gradient(105deg, #fc54b8, #c161f7 54%, #648bff)', heroText: '#ffffff',
  },
  'deadmonville.com': {
    name: 'Deadmonville', accent: '#c5ff45', bar: '#456333', barActive: '#07110d', ink: '#07110d', tint: '#eef8dc',
    hero: 'radial-gradient(ellipse at 50% 0, #182c17 0, #07110d 70%)', heroText: '#c5ff45',
  },
  'davincicanvas.madenorth.dev': {
    name: 'Da Vinci Canvas', accent: '#ec1466', bar: '#ec1466', barActive: '#c90a53', ink: '#17203a', tint: '#fff1f7',
    hero: 'linear-gradient(110deg, #fa8b00, #ee166e 78%)', heroText: '#ffffff',
  },
  'santasbag.ca': {
    name: "Santa's Bag", accent: '#e83a2f', bar: '#e83a2f', barActive: '#c92a22', ink: '#3a0d0a', tint: '#fdebe9',
    hero: 'linear-gradient(120deg, #c92a22, #ed3b2f)', heroText: '#ffffff',
  },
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
    '--portal-bar-active': t.barActive,
    '--portal-ink': t.ink,
    '--portal-tint': t.tint,
    '--portal-hero': t.hero,
    '--portal-hero-text': t.heroText,
  };
}

export function portalPageTitle(domain) {
  return `Portal - ${domain || 'All domains'} - Made North Technologies`;
}
