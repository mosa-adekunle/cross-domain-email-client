<?php

namespace App\Support;

use DOMDocument;
use DOMElement;

final class EmailTextPreview
{
    /**
     * Prefer the sender's text part, but safely derive readable text when an
     * HTML-only message is received. CSS, scripts and document metadata must
     * never become inbox preview text.
     */
    public static function fromMessage(string $plain, string $html, int $limit = 500): string
    {
        $text = trim($plain) !== '' && self::safeStored($plain) !== ''
            ? $plain
            : self::fromHtml($html);
        return self::normalize($text, $limit);
    }

    public static function fromHtml(string $html): string
    {
        if (trim($html) === '') return '';

        $previous = libxml_use_internal_errors(true);
        $document = new DOMDocument('1.0', 'UTF-8');
        try {
            $loaded = $document->loadHTML(
                '<?xml encoding="UTF-8"?>'.$html,
                LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING
            );
            if (! $loaded) return '';

            foreach (['head', 'style', 'script', 'noscript', 'template', 'svg', 'math', 'iframe', 'object'] as $tag) {
                while (($node = $document->getElementsByTagName($tag)->item(0)) !== null) {
                    $node->parentNode?->removeChild($node);
                }
            }

            foreach (iterator_to_array($document->getElementsByTagName('br')) as $break) {
                $break->parentNode?->insertBefore($document->createTextNode("\n"), $break);
            }
            foreach (['p', 'div', 'li', 'tr', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6'] as $tag) {
                foreach (iterator_to_array($document->getElementsByTagName($tag)) as $element) {
                    if ($element instanceof DOMElement) {
                        $element->appendChild($document->createTextNode("\n"));
                    }
                }
            }

            $body = $document->getElementsByTagName('body')->item(0);
            return html_entity_decode((string) ($body?->textContent ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
    }

    public static function normalize(string $text, int $limit = 500): string
    {
        $text = str_replace(["\r\n", "\r", "\u{00A0}"], ["\n", "\n", ' '], $text);
        $text = preg_replace('/[\p{Z}\t\f\v]+/u', ' ', $text) ?? $text;
        $text = preg_replace('/\s*\n\s*/u', ' ', $text) ?? $text;
        $text = trim(preg_replace('/ {2,}/u', ' ', $text) ?? $text);
        return mb_substr($text, 0, max(0, $limit), 'UTF-8');
    }

    /**
     * Older imported HTML-only messages may already have CSS saved in
     * preview_text. Do not expose that historical corruption while the raw
     * archive remains available for a future backfill.
     */
    public static function safeStored(string $preview): string
    {
        $clean = self::normalize($preview);
        if ($clean === '') return '';

        $opening = mb_substr($clean, 0, 260, 'UTF-8');
        $cssSignals = preg_match_all(
            '/(?:^|\s)(?:@(?:media|font-face|supports|keyframes)\b|(?:html|body|img|table|div|span|a|p|\*|[#.][\w-]+)[^{]{0,80}\{|(?:margin|padding|font-family|box-sizing|background-color|text-decoration)\s*:)/iu',
            $opening
        );
        if (($cssSignals ?: 0) >= 2 ||
            (str_contains($opening, '{') && str_contains($opening, '}') && str_contains($opening, ':'))) {
            return '';
        }

        return $clean;
    }
}
