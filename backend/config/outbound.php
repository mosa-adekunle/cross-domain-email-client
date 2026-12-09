<?php

return [
    // Sending is deliberately disabled until a verified domain and SMTP
    // credentials are explicitly configured on the application EC2 host.
    'allowed_domains' => array_values(array_filter(array_map(
        static fn ($domain) => strtolower(trim($domain)),
        explode(',', (string) env('OUTBOUND_ALLOWED_DOMAINS', ''))
    ))),
    // Optional per-sender-domain SMTP passwords (e.g. a Resend API key that
    // lives in a different Resend account). Format:
    //   OUTBOUND_DOMAIN_PASSWORDS="madenorth.dev=re_xxx;deadmonville.com=re_yyy"
    // A sender uses its own domain's entry, else its parent domain's, else
    // MAIL_PASSWORD. Host, port and username stay the shared SMTP settings.
    'domain_passwords' => (static function (): array {
        $map = [];
        foreach (preg_split('/[;,\s]+/', (string) env('OUTBOUND_DOMAIN_PASSWORDS', '')) ?: [] as $pair) {
            if (! str_contains($pair, '=')) continue;
            [$domain, $secret] = explode('=', $pair, 2);
            $domain = strtolower(trim($domain));
            if ($domain !== '' && trim($secret) !== '') $map[$domain] = trim($secret);
        }
        return $map;
    })(),
    'max_recipients' => 30,
    'max_body_bytes' => 262144,
    'provider_label' => env('OUTBOUND_PROVIDER_LABEL', 'smtp'),
];
