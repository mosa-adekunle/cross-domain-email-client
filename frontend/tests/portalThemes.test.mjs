import test from 'node:test';
import assert from 'node:assert/strict';
import { portalPageTitle, portalTheme, portalThemeStyle, hasBrandTheme, NEUTRAL_THEME } from '../src/portalThemes.js';

// eslint-disable-next-line no-unused-vars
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

test('Brand primaries match the colours in each site\'s code', () => {
  assert.equal(portalTheme('receiptboss.ca').bar, '#00b895');
  assert.equal(portalTheme('madenorth.dev').bar, '#d50012');
  assert.equal(portalTheme('deadmonville.com').heroText, '#c5ff45');
  assert.match(portalTheme('ticketneon.com').hero, /#fc54b8.*#c161f7.*#648bff/);
  assert.equal(portalTheme('davincicanvas.madenorth.dev').accent, '#ec1466');
});
