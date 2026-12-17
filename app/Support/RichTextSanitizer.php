<?php

declare(strict_types=1);

namespace App\Support;

use DOMDocument;
use DOMElement;

final class RichTextSanitizer
{
    /**
     * @var list<string>
     */
    private const ALLOWED_TAGS = [
        'p',
        'br',
        'strong',
        'b',
        'em',
        'i',
        'u',
        'ul',
        'ol',
        'li',
        'h3',
        'h4',
        'blockquote',
        'hr',
    ];

    /**
     * Elements whose entire subtree must be discarded for XSS defense-in-depth.
     *
     * @var list<string>
     */
    private const DROP_TAGS_WITH_CONTENT = [
        'script',
        'style',
        'iframe',
        'object',
        'embed',
        'svg',
        'math',
        'form',
        'input',
        'button',
        'textarea',
        'select',
        'template',
        'noscript',
        'head',
        'title',
        'meta',
        'link',
    ];

    /**
     * Heading tags downgraded to safe section levels inside rich-text surfaces.
     *
     * @var array<string, string>
     */
    private const REMAP_TAGS = [
        'h1' => 'h3',
        'h2' => 'h3',
    ];

    /**
     * Sanitize user-authored rich HTML using a strict allowlist of clinical formatting tags
     * and zero attributes. Plain legacy strings without HTML markup are returned trimmed.
     */
    public static function sanitize(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $trimmed = trim($value);

        if ($trimmed === '') {
            return null;
        }

        if (preg_match('/<[a-zA-Z\/!]/', $trimmed) !== 1) {
            return $trimmed;
        }

        $previousErrors = libxml_use_internal_errors(true);

        try {
            $dom = new DOMDocument('1.0', 'UTF-8');
            $wrapped = '<?xml encoding="utf-8" ?><div id="__rt_root__">'.$trimmed.'</div>';
            $loaded = $dom->loadHTML($wrapped, LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD | LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);

            if (! $loaded) {
                $plain = self::toPlainText($trimmed);

                return $plain !== '' ? $plain : null;
            }

            $root = self::findRootElement($dom);

            if ($root === null) {
                $plain = self::toPlainText($trimmed);

                return $plain !== '' ? $plain : null;
            }

            self::sanitizeChildren($dom, $root);

            $html = '';

            foreach ($root->childNodes as $child) {
                $saved = $dom->saveHTML($child);

                if (is_string($saved)) {
                    $html .= $saved;
                }
            }

            $html = trim($html);

            if ($html === '') {
                return null;
            }

            if (self::toPlainText($html) === '' && stripos($html, '<hr') === false) {
                return null;
            }

            return $html;
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previousErrors);
        }
    }

    /**
     * Convert HTML rich text or legacy plain text into clean single-line plain text.
     */
    public static function toPlainText(?string $value): string
    {
        if ($value === null) {
            return '';
        }

        $trimmed = trim($value);

        if ($trimmed === '') {
            return '';
        }

        $withBreaks = preg_replace(
            '/<\/?(?:p|div|li|h[1-6]|blockquote|br|hr)\b[^>]*>/i',
            ' ',
            $trimmed,
        ) ?? $trimmed;

        $stripped = strip_tags($withBreaks);
        $decoded = html_entity_decode($stripped, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $normalized = str_replace("\u{00A0}", ' ', $decoded);

        return trim(preg_replace('/\s+/u', ' ', $normalized) ?? $normalized);
    }

    private static function findRootElement(DOMDocument $dom): ?DOMElement
    {
        foreach ($dom->getElementsByTagName('div') as $div) {
            if ($div->getAttribute('id') === '__rt_root__') {
                return $div;
            }
        }

        return $dom->documentElement;
    }

    private static function sanitizeChildren(DOMDocument $dom, DOMElement $parent): void
    {
        $children = [];

        foreach ($parent->childNodes as $child) {
            $children[] = $child;
        }

        foreach ($children as $child) {
            if ($child->nodeType === XML_TEXT_NODE) {
                continue;
            }

            if (! $child instanceof DOMElement) {
                $parent->removeChild($child);

                continue;
            }

            $tag = strtolower($child->tagName);

            if (in_array($tag, self::DROP_TAGS_WITH_CONTENT, true)) {
                $parent->removeChild($child);

                continue;
            }

            if (isset(self::REMAP_TAGS[$tag])) {
                $replacement = $dom->createElement(self::REMAP_TAGS[$tag]);

                while ($child->firstChild !== null) {
                    $replacement->appendChild($child->firstChild);
                }

                $parent->replaceChild($replacement, $child);
                self::sanitizeChildren($dom, $replacement);

                continue;
            }

            if (in_array($tag, self::ALLOWED_TAGS, true)) {
                self::stripAllAttributes($child);
                self::sanitizeChildren($dom, $child);

                continue;
            }

            // Unwrap non-allowed container tags (e.g. span, div, font, a) while keeping sanitized content.
            self::sanitizeChildren($dom, $child);

            while ($child->firstChild !== null) {
                $parent->insertBefore($child->firstChild, $child);
            }

            $parent->removeChild($child);
        }
    }

    private static function stripAllAttributes(DOMElement $element): void
    {
        $names = [];

        foreach ($element->attributes as $attribute) {
            $names[] = $attribute->nodeName;
        }

        foreach ($names as $name) {
            $element->removeAttribute($name);
        }
    }
}
