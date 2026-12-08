<?php
require __DIR__.'/../vendor/autoload.php';
use App\Support\Analytics\VisitClassifier as C;
use App\Support\Analytics\VisitSort as S;

$assert = static function (bool $ok, string $name): void { if (! $ok) throw new RuntimeException($name); };
$chrome = 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0 Safari/537.36';
$iphone = 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_1 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.1 Mobile/15E148 Safari/604.1';
$assert(! C::isBot($chrome), 'real Chrome accepted');
$assert(! C::isBot($iphone), 'real iPhone accepted');
foreach (['', 'curl/8.4.0', 'Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)',
    'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) HeadlessChrome/131.0 Safari/537.36',
    'Mozilla/5.0 AppleWebKit/537.36 (KHTML, like Gecko; compatible; GPTBot/1.2; +https://openai.com/gptbot)'] as $bot) {
    $assert(C::isBot($bot), 'bot rejected: '.$bot);
}
$allowed = ['receiptboss.ca'];
$assert(C::siteFor('https://receiptboss.ca', $allowed) === 'receiptboss.ca', 'apex origin');
$assert(C::siteFor('https://www.receiptboss.ca/x', $allowed) === 'receiptboss.ca', 'www origin');
$assert(C::siteFor('https://evilreceiptboss.ca', $allowed) === null, 'lookalike origin rejected');
$assert(C::siteFor('https://receiptboss.ca.evil.com', $allowed) === null, 'suffix origin rejected');
$assert(C::cleanPath('/pricing?email=a@b.com#x') === '/pricing', 'query and fragment dropped');
$assert(C::cleanPath('/invoices/12345/view') === '/invoices/:id/view', 'numeric id masked');
$assert(C::cleanPath('/r/0b6f7a52-7c49-4f8e-9a51-1f4f55d1e2aa') === '/r/:id', 'uuid masked');
$assert(C::cleanPath('/reset/abcDEF1234567890ghijKL') === '/reset/:id', 'token masked');
$assert(C::cleanPath('') === '/', 'empty path is home');
$assert(C::referrerHost('https://www.google.com/search?q=x', 'receiptboss.ca') === 'google.com', 'referrer host only');
$assert(C::referrerHost('https://receiptboss.ca/pricing', 'receiptboss.ca') === null, 'same-site referrer ignored');
$assert(C::device($iphone, 390) === 'mobile' && C::browser($iphone) === 'Safari' && C::os($iphone) === 'iOS', 'iphone parsed');
$a = C::visitorHash('k', '2026-12-07', 'receiptboss.ca', '1.2.3.4', $chrome);
$assert($a !== C::visitorHash('k', '2026-12-08', 'receiptboss.ca', '1.2.3.4', $chrome), 'hash rotates daily');
$assert(! str_contains($a, '1.2.3.4') && strlen($a) === 64, 'hash hides IP');
$id = C::visitorId('k', 'receiptboss.ca', '1.2.3.4', $chrome);
$assert($id === C::visitorId('k', 'receiptboss.ca', '1.2.3.4', $chrome) && strlen($id) === 64, 'visitor id is stable');
$assert($id !== C::visitorId('k', 'receiptboss.ca', '1.2.3.5', $chrome), 'visitor id differs per network');
$assert(! str_contains($id, '1.2.3.4'), 'visitor id hides IP');
$token = C::ownerToken('k', 'receiptboss.ca');
$assert(C::isOwnerToken($token, 'k', 'receiptboss.ca'), 'owner token accepted');
$assert(! C::isOwnerToken($token, 'k', 'ticketneon.com') && ! C::isOwnerToken('x', 'k', 'receiptboss.ca') && ! C::isOwnerToken(null, 'k', 'receiptboss.ca'), 'wrong owner token rejected');
$assert(S::key('pages') === 'pages' && S::key('drop table') === 'arrived' && S::key(null) === 'arrived', 'sort key whitelisted');
$assert(S::direction('ASC') === 'asc' && S::direction('x') === 'desc', 'sort direction normalised');
$assert(S::expressions('journey') === ['entry_path', 'exit_path'] && S::expressions('nope') === ['started_at'], 'sort expressions fixed');
$assert(C::botReason($chrome) === null && C::botReason($iphone) === null, 'browsers are humans');
$assert(C::botReason($chrome, true) === 'automation', 'webdriver flagged');
$assert(C::botReason('Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)') === 'crawler', 'crawler flagged');
$assert(C::botReason('Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) HeadlessChrome/131.0 Safari/537.36') === 'headless', 'headless flagged');
$assert(C::botReason('curl/8.4.0') === 'script' && C::botReason('') === 'script', 'scripts flagged');
$h = static fn (array $headers) => static fn (string $name): ?string => $headers[$name] ?? null;
$key = str_repeat('k', 32);
$assert(C::clientNetwork($h(['CF-Connecting-IP' => '1.2.3.4', 'CF-IPCountry' => 'ca']), $key, '10.0.0.1') === ['1.2.3.4', 'CA'], 'cloudflare headers used');
$assert(C::clientNetwork($h([]), $key, '10.0.0.1') === ['10.0.0.1', null], 'falls back to REMOTE_ADDR');
$relay = ['CF-Connecting-IP' => '3.3.3.3', 'CF-IPCountry' => 'US', 'X-MN-Visitor-IP' => '5.6.7.8', 'X-MN-Visitor-Country' => 'CA'];
$assert(C::clientNetwork($h($relay + ['X-MN-Relay-Key' => $key]), $key, '10.0.0.1') === ['5.6.7.8', 'CA'], 'keyed relay trusted');
$assert(C::clientNetwork($h($relay + ['X-MN-Relay-Key' => 'wrong']), $key, '10.0.0.1') === ['3.3.3.3', 'US'], 'wrong relay key ignored');
$assert(C::clientNetwork($h($relay + ['X-MN-Relay-Key' => '']), '', '10.0.0.1') === ['3.3.3.3', 'US'], 'relay disabled without key');
$assert(C::clientNetwork($h($relay + ['X-MN-Relay-Key' => 'short']), 'short', '10.0.0.1') === ['3.3.3.3', 'US'], 'short relay key refused');
$assert(C::clientNetwork($h(['X-MN-Visitor-IP' => 'not-an-ip', 'X-MN-Relay-Key' => $key, 'CF-Connecting-IP' => '3.3.3.3']), $key, '10.0.0.1')[0] === '3.3.3.3', 'invalid relayed ip ignored');
echo "Visit analytics classifier smoke checks passed.\n";
