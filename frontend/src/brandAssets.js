// Logos are bundled into the JavaScript as data: URLs (allowed by the CSP's
// img-src) so they cannot break if the server's static /brands/ or root SVG
// files are missing or rewritten. The public/ copies remain for Partner Sites.
import madeNorthLogo from './assets/made-north-technologies-logo.svg?inline';
import madeNorthMark from './assets/brands/made-north.svg?inline';
import receiptBossMark from './assets/brands/receiptboss.svg?inline';
import santasBagMark from './assets/brands/santasbag.svg?inline';
import daVinciCanvasMark from './assets/brands/davincicanvas.svg?inline';

export const MADE_NORTH_LOGO = madeNorthLogo;

const byPath = {
  '/made-north-technologies-logo.svg': madeNorthLogo,
  '/brands/made-north.svg': madeNorthMark,
  '/brands/receiptboss.svg': receiptBossMark,
  '/brands/santasbag.svg': santasBagMark,
  '/brands/davincicanvas.svg': daVinciCanvasMark,
};

export function brandAsset(path) {
  return byPath[path] || path;
}
