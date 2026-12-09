<?php

namespace App\Support;

use Illuminate\Validation\ValidationException;

final class OutboundMessageData
{
    public static function normalize(array $input): array
    {
        $to = self::addresses($input['to'] ?? []);
        $cc = self::addresses($input['cc'] ?? []);
        $bcc = self::addresses($input['bcc'] ?? []);
        $seen = [];
        foreach ([$to, $cc, $bcc] as $index => $list) {
            $deduped = [];
            foreach ($list as $address) {
                $key = strtolower($address);
                if (isset($seen[$key])) continue;
                $seen[$key] = true;
                $deduped[] = $address;
            }
            if ($index === 0) $to = $deduped;
            if ($index === 1) $cc = $deduped;
            if ($index === 2) $bcc = $deduped;
        }
        return [
            'mailbox_id' => (int) $input['mailbox_id'],
            'to' => $to,
            'cc' => $cc,
            'bcc' => $bcc,
            'subject' => trim((string) ($input['subject'] ?? '')),
            'body_text' => (string) ($input['body_text'] ?? ''),
            'body_html' => SafeMailHtml::sanitize((string) ($input['body_html'] ?? '')),
            'in_reply_to' => self::singleMessageId((string) ($input['in_reply_to'] ?? '')),
        ];
    }

    public static function addresses(array $list): array
    {
        $out = [];
        foreach ($list as $raw) {
            if (! is_string($raw)) continue;
            $address = trim($raw);
            if ($address !== '' && ! isset($out[strtolower($address)])) {
                $out[strtolower($address)] = $address;
            }
        }
        return array_values($out);
    }

    public static function validateReady(array $data): void
    {
        $to = self::addresses($data['to']);
        $cc = self::addresses($data['cc']);
        $bcc = self::addresses($data['bcc']);
        if (count($to) === 0) {
            throw ValidationException::withMessages(['to' => 'At least one To recipient is required.']);
        }
        if (count($to) + count($cc) + count($bcc) > (int) config('outbound.max_recipients', 30)) {
            throw ValidationException::withMessages(['to' => 'Too many recipients for one email.']);
        }
        if (trim((string) $data['body_text']) === '' && trim((string) ($data['body_html'] ?? '')) === '' && trim((string) $data['subject']) === '') {
            throw ValidationException::withMessages(['body_text' => 'Write a subject or message before sending.']);
        }
    }

    public static function singleMessageId(string $value): ?string
    {
        // MIME parsers may return a bare Message-ID (without angle brackets).
        // Canonicalize valid IDs while refusing raw control bytes, including
        // trailing CRLF, so untrusted headers cannot inject another field.
        if (preg_match('/[\x00-\x1f\x7f]/', $value)) return null;
        $id = trim($value);
        if ($id === '' || strlen($id) > 998) return null;
        if (preg_match('/^<[^<>\s@]+@[^<>\s@]+>$/D', $id)) return $id;
        if (strlen($id) <= 996 && preg_match('/^[^<>\s@]+@[^<>\s@]+$/D', $id)) return '<'.$id.'>';
        return null;
    }

    public static function configured(): bool
    {
        return config('mail.default') === 'smtp'
            && (string) config('mail.mailers.smtp.host') !== ''
            && (int) config('mail.mailers.smtp.port') > 0
            && (string) config('mail.mailers.smtp.username') !== ''
            && (string) config('mail.mailers.smtp.password') !== ''
            && count(config('outbound.allowed_domains', [])) > 0;
    }

    public static function domainAllowed(string $address): bool
    {
        $at = strrpos($address, '@');
        if ($at === false) return false;
        return in_array(strtolower(substr($address, $at + 1)), config('outbound.allowed_domains', []), true);
    }

    /**
     * Name of the Laravel mailer to send as $address. Uses a per-domain SMTP
     * password from outbound.domain_passwords when one matches the sender's
     * domain (or a parent domain); otherwise the shared 'smtp' mailer.
     */
    public static function mailerFor(string $address): string
    {
        $at = strrpos($address, '@');
        $domain = $at === false ? '' : strtolower(substr($address, $at + 1));
        $passwords = config('outbound.domain_passwords', []);
        for ($candidate = $domain; $candidate !== ''; ) {
            if (isset($passwords[$candidate])) {
                $name = 'smtp_'.str_replace(['.', '-'], '_', $candidate);
                config(['mail.mailers.'.$name => array_merge(
                    config('mail.mailers.smtp', []),
                    ['password' => $passwords[$candidate]]
                )]);
                return $name;
            }
            $dot = strpos($candidate, '.');
            $candidate = $dot === false ? '' : substr($candidate, $dot + 1);
        }
        return 'smtp';
    }
}
