import test from 'node:test';
import assert from 'node:assert/strict';
import { portalPageTitle, portalTheme, portalThemeStyle, hasBrandTheme, NEUTRAL_THEME } from '../src/portalThemes.js';

const luminance = (hex) => {
  const [r, g, b] = [1, 3, 5].map((i) => parseInt(hex.slice(i, i + 2), 16) / 255).map((c) => (c <= 0.03928 ? c / 12.92 : ((c + 0.055) / 1.055) ** 2.4));
  return 0.2126 * r + 0.7152 * g + 0.0722 * b;
};
const contrastOnWhite = (hex) => 1.05 / (luminance(hex) + 0.05);

test('Page title follows "Portal - <domain> - Made North Technologies"', () => {
  assert.equal(portalPageTitle('receiptboss.ca'), 'Portal - receiptboss.ca - Made North Technologies');
  assert.equal(portalPageTitle(''), 'Portal - All domains - Made North Technologies');
});

test('Branded domains get their own theme; others fall back to neutral', () => {
  assert.equal(portalTheme('receiptboss.ca').accent, '#00b895');
  assert.equal(portalTheme('madenorth.dev').accent, '#d50012');
  assert.ok(hasBrandTheme('santasbag.ca'));
  assert.equal(portalTheme('madekunle.com'), NEUTRAL_THEME);
  assert.equal(portalThemeStyle('')['--portal-bar'], NEUTRAL_THEME.bar);
});

test('Chart fills stay readable on white (>= 3:1)', () => {
  for (const domain of ['receiptboss.ca', 'madenorth.dev', 'ticketneon.com', 'deadmonville.com', 'santasbag.ca', 'other.example']) {
    assert.ok(contrastOnWhite(portalTheme(domain).bar) >= 3, domain);
  }
});
