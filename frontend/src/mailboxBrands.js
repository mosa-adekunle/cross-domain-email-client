const brands = {
  'receiptboss.ca': { color: '#00b895', tint: '#e0f6f0', logo: '/brands/receiptboss.svg' },
  'santasbag.ca': { color: '#E83A2F', tint: '#fdebe9', logo: '/brands/santasbag.svg' },
  'madenorth.dev': { color: '#d50012', tint: '#fde8ea', logo: '/brands/made-north.svg' },
  'davincicanvas.madenorth.dev': { color: '#ec1466', tint: '#fff1f7', logo: '/brands/davincicanvas.svg' },
};
const initialsByDomain = { 'delishearsentertainment.com': 'DE', 'madekunle.com': 'MA', 'ticketneon.com': 'TN', 'deadmonville.com': 'DV' };
export function mailboxBrand(domain) {
  const brand = brands[domain];
  if (!brand) return { initials: initialsByDomain[domain] || domain.slice(0, 2).toUpperCase() };
  return { logo: brand.logo, style: { '--mailbox-brand': brand.color, '--mailbox-tint': brand.tint } };
}
