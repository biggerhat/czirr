<?php

namespace App\Support;

use DOMDocument;
use DOMElement;
use DOMNode;

/**
 * Rich text (the TipTap editor's HTML) kept safe and usable.
 *
 * `sanitize()` REBUILDS the markup from an allowlist — nothing from the input tree is copied through,
 * so event handlers, styles, scripts and odd attributes cannot survive. Only http(s)/mailto/tel links are kept.
 * `text()` flattens either rich or legacy plain text for places that cannot show markup
 * (calendar feed, push notifications, one-line previews).
 *
 * Values that don't start with a tag are treated as legacy plain text and left alone; the UI escapes them.
 */
class RichText
{
    /** input tag → output tag */
    private const MAP = [
        'p' => 'p', 'div' => 'p', 'br' => 'br', 'hr' => 'hr',
        'strong' => 'strong', 'b' => 'strong', 'em' => 'em', 'i' => 'em', 'u' => 'u', 's' => 's', 'strike' => 's', 'del' => 's',
        'code' => 'code', 'ul' => 'ul', 'ol' => 'ol', 'li' => 'li', 'blockquote' => 'blockquote',
        'h1' => 'h2', 'h2' => 'h2', 'h3' => 'h3', 'h4' => 'h3', 'h5' => 'h3', 'h6' => 'h3',
        'a' => 'a',
    ];

    /** Dropped together with everything inside them. */
    private const DROP = ['script', 'style', 'iframe', 'object', 'embed', 'noscript', 'template', 'svg', 'math', 'form', 'textarea', 'select', 'title', 'head'];

    private const VOID = ['br', 'hr'];

    public static function isHtml(?string $value): bool
    {
        return $value !== null && preg_match('/^\s*<[a-z!\/]/i', $value) === 1;
    }

    /** Clean a value for storage. Plain text passes through; HTML is rebuilt; empty becomes null. */
    public static function sanitize(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }
        $value = trim($value);
        if ($value === '') {
            return null;
        }
        if (! self::isHtml($value)) {
            return $value;
        }

        $doc = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="UTF-8"><body>'.$value.'</body>', LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $body = $doc->getElementsByTagName('body')->item(0);
        $html = $body ? self::children($body) : '';

        // An editor with nothing typed produces "<p></p>".
        if (trim(self::text($html)) === '' && ! str_contains($html, '<hr')) {
            return null;
        }

        return $html;
    }

    /** Plain text from rich or legacy text: paragraphs/list items on their own lines, bullets for lists. */
    public static function text(?string $value): string
    {
        if ($value === null || $value === '') {
            return '';
        }
        if (! self::isHtml($value)) {
            return trim($value);
        }

        $doc = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="UTF-8"><body>'.$value.'</body>', LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $body = $doc->getElementsByTagName('body')->item(0);
        $out = $body ? self::plain($body, null, 0) : '';

        return trim(preg_replace("/\n{3,}/", "\n\n", $out) ?? $out);
    }

    /** One line for previews and notifications. */
    public static function excerpt(?string $value, int $limit = 140): string
    {
        $line = trim(preg_replace('/\s+/', ' ', self::text($value)) ?? '');

        return mb_strlen($line) > $limit ? rtrim(mb_substr($line, 0, $limit - 1)).'…' : $line;
    }

    private static function children(DOMNode $node): string
    {
        $out = '';
        foreach ($node->childNodes as $child) {
            $out .= self::render($child);
        }

        return $out;
    }

    private static function render(DOMNode $node): string
    {
        if ($node->nodeType === XML_TEXT_NODE || $node->nodeType === XML_CDATA_SECTION_NODE) {
            return htmlspecialchars((string) $node->nodeValue, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        }
        if (! $node instanceof DOMElement) {
            return ''; // comments, processing instructions
        }

        $tag = strtolower($node->tagName);
        if (in_array($tag, self::DROP, true)) {
            return '';
        }
        $out = self::MAP[$tag] ?? null;
        if ($out === null) {
            return self::children($node); // unknown wrapper: keep the words, lose the tag
        }
        if (in_array($out, self::VOID, true)) {
            return "<{$out}>";
        }

        $inner = self::children($node);

        if ($out === 'a') {
            $href = self::safeHref($node->getAttribute('href'));

            return $href === null ? $inner : '<a href="'.htmlspecialchars($href, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'" target="_blank" rel="noopener noreferrer nofollow">'.$inner.'</a>';
        }

        return "<{$out}>{$inner}</{$out}>";
    }

    private static function safeHref(string $href): ?string
    {
        $href = trim(preg_replace('/[\x00-\x20\x7F]+/', '', $href) ?? '');
        if ($href === '' || ! preg_match('/^(https?:\/\/|mailto:|tel:)/i', $href)) {
            return null;
        }

        return $href;
    }

    private static function plain(DOMNode $node, ?string $list, int $index): string
    {
        $out = '';
        $n = 0;
        foreach ($node->childNodes as $child) {
            if ($child->nodeType === XML_TEXT_NODE || $child->nodeType === XML_CDATA_SECTION_NODE) {
                $out .= preg_replace('/\s+/', ' ', (string) $child->nodeValue);

                continue;
            }
            if (! $child instanceof DOMElement) {
                continue;
            }
            $tag = strtolower($child->tagName);
            if (in_array($tag, self::DROP, true)) {
                continue;
            }
            switch ($tag) {
                case 'br':
                    $out .= "\n";
                    break;
                case 'ul':
                case 'ol':
                    $out .= "\n".self::plain($child, $tag, 0)."\n";
                    break;
                case 'li':
                    $n++;
                    $out .= "\n".($list === 'ol' ? "{$n}. " : '• ').trim(self::plain($child, null, 0));
                    break;
                case 'p':
                case 'div':
                case 'blockquote':
                case 'h1': case 'h2': case 'h3': case 'h4': case 'h5': case 'h6':
                    $out .= "\n".trim(self::plain($child, null, 0))."\n";
                    break;
                default:
                    $out .= self::plain($child, null, 0);
            }
        }

        return $out;
    }
}
