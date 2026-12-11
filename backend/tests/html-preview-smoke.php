<?php

require dirname(__DIR__).'/vendor/autoload.php';

use App\Support\ArchivedHtmlPreview;

function verifyHtml(bool $ok, string $label): void
{
    if (! $ok) throw new RuntimeException('HTML preview smoke failed: '.$label);
}

$html = '<!doctype html><html><head><style>'.
    '@import url(https://tracker.example/evil.css);'.
    '.headline {font:20px Arial;color:#345678}'.
    '</style><script>window.parent.hacked=true</script></head>'.
    '<body><table bgcolor="#eeeeee"><tr><td style="color:#345678" onclick="alert(1)">'.
    '<p class="headline">Welcome <a href="https://example.com/start" onclick="alert(2)">to AdSense</a></p>'.
    '<a href="javascript:alert(1)">unsafe</a>'.
    '<img alt="Remote logo" src="https://images.example/logo.png">'.
    '<img alt="Inline image" src="cid:logo@example.test">'.
    '<iframe src="https://evil.example/"></iframe>'.
    '</td></tr></table></body></html>';

$inline = ['logo@example.test' => 'data:image/png;base64,AAAA'];
$blocked = ArchivedHtmlPreview::render($html, $inline);
verifyHtml(str_contains($blocked, '.headline'), 'head styles preserved');
verifyHtml(str_contains($blocked, 'style="color:#345678"'), 'inline styles preserved');
verifyHtml(str_contains($blocked, 'bgcolor="#eeeeee"'), 'email table colors preserved');
verifyHtml(str_contains($blocked, 'href="https://example.com/start"'), 'safe links preserved');
verifyHtml(str_contains($blocked, 'target="_blank"'), 'links open outside the sandbox');
verifyHtml(! str_contains($blocked, 'window.parent.hacked'), 'sender script removed');
verifyHtml(str_contains($blocked, "data-mail-resize=\"1\""), 'only trusted resize script inserted');
verifyHtml(str_contains($blocked, ArchivedHtmlPreview::resizeScript()), 'trusted measurement script retained');
verifyHtml(! str_contains($blocked, 'onclick='), 'event handlers removed');
verifyHtml(! str_contains($blocked, 'javascript:'), 'unsafe URI removed');
verifyHtml(! str_contains($blocked, '<iframe'), 'nested iframe removed');
verifyHtml(! str_contains($blocked, '@import'), 'remote CSS imports removed');
verifyHtml(! str_contains($blocked, 'https://images.example/logo.png'), 'external image URL removed when blocked');
verifyHtml(str_contains($blocked, 'data:image/png;base64,AAAA'), 'CID image rewritten locally');
verifyHtml(str_contains($blocked, 'img:not([src]){display:none!important}'), 'invalid image sources do not show broken boxes');
verifyHtml(str_contains($blocked, "i.tagName==='IMG'"), 'failed image loads are hidden');

$allowed = ArchivedHtmlPreview::render($html, $inline, true);
verifyHtml(str_contains($allowed, 'src="https://images.example/logo.png"'), 'remote image loads only on request');


// HTML email logo compatibility: older templates use HTTP/protocol-relative
// images; modern templates may specify only srcset.
$logoSamples = '<html><body>'.
    '<img alt="Google AdSense" src="http://www.gstatic.com/example/adsense-logo.png">'.
    '<img alt="Google" src="//www.gstatic.com/example/google-logo.png">'.
    '<img alt="Responsive logo" srcset="https://www.gstatic.com/example/logo@2x.png 2x">'.
    '<img alt="Blocked script image" src="javascript:alert(1)">'.
    '</body></html>';
$allowedLogos = ArchivedHtmlPreview::render($logoSamples, [], true);
verifyHtml(str_contains($allowedLogos, 'src="https://www.gstatic.com/example/adsense-logo.png"'), 'HTTP logo upgraded to HTTPS');
verifyHtml(str_contains($allowedLogos, 'src="https://www.gstatic.com/example/google-logo.png"'), 'protocol-relative Google logo upgraded');
verifyHtml(str_contains($allowedLogos, 'src="https://www.gstatic.com/example/logo@2x.png"'), 'srcset-only logo resolved');
verifyHtml(! str_contains($allowedLogos, 'javascript:'), 'unsafe logo source denied');
$privateLogos = ArchivedHtmlPreview::render($logoSamples, [], false);
verifyHtml(! str_contains($privateLogos, 'https://www.gstatic.com/example/adsense-logo.png'), 'external logos blocked when disabled');
verifyHtml(! str_contains($privateLogos, 'https://www.gstatic.com/example/google-logo.png'), 'protocol-relative logos blocked when disabled');

$located = ArchivedHtmlPreview::render(
    '<html><body><img alt="Embedded logo" src="images%2Fbrand-logo.png"></body></html>',
    ['images/brand-logo.png' => 'data:image/png;base64,BBBB']
);
verifyHtml(str_contains($located, 'src="data:image/png;base64,BBBB"'), 'Content-Location image rewritten locally');

echo "Isolated HTML email preview smoke tests passed.\n";
