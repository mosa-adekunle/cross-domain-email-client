<?php

require dirname(__DIR__).'/vendor/autoload.php';

use App\Support\EmailTextPreview;

function verifyPreview(bool $ok, string $label): void
{
    if (! $ok) throw new RuntimeException('Email preview text smoke failed: '.$label);
}

$html = '<!doctype html><html><head><style>* { margin: 0; font-family: Helvetica; } '.
    '@media (max-width: 480px) { .row { display:block!important; } }</style>'.
    '<script>window.evil = true</script></head><body>'.
    '<h1>Account verification</h1><p>Your code is <strong>016506</strong>.</p>'.
    '<noscript>.fallback { color:red }</noscript></body></html>';

$preview = EmailTextPreview::fromMessage('', $html);
verifyPreview($preview === 'Account verification Your code is 016506.', 'HTML-only message becomes readable text');
verifyPreview(! str_contains($preview, 'font-family'), 'style contents removed');
verifyPreview(! str_contains($preview, 'window.evil'), 'script contents removed');
verifyPreview(EmailTextPreview::fromMessage(' Plain text wins ', $html) === 'Plain text wins', 'plain part preferred');
verifyPreview(EmailTextPreview::fromMessage('* { margin:0; } body { font-family: Helvetica; }', $html) === $preview, 'CSS-like text part falls back to HTML');
verifyPreview(EmailTextPreview::safeStored('* { margin: 0; font-family: Helvetica; } body { color: black; }') === '', 'legacy CSS preview hidden');
verifyPreview(EmailTextPreview::safeStored('Your verification code is 016506.') === 'Your verification code is 016506.', 'normal stored preview preserved');

echo "Email preview text smoke tests passed.\n";
