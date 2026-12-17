<?php

declare(strict_types=1);

namespace App\Support;

use DOMDocument;
use DOMElement;

final class SvgSanitizer
{
    /**
     * @var list<string>
     */
    private const ALLOWED_TAGS = [
        'svg',
        'path',
        'circle',
        'rect',
        'line',
        'polyline',
        'polygon',
        'ellipse',
        'g',
    ];

    /**
     * @var list<string>
     */
    private const ALLOWED_ATTRIBUTES = [
        'xmlns',
        'viewbox',
        'width',
        'height',
        'fill',
        'stroke',
        'stroke-width',
        'stroke-linecap',
        'stroke-linejoin',
        'stroke-dasharray',
        'stroke-opacity',
        'fill-opacity',
        'fill-rule',
        'clip-rule',
        'opacity',
        'd',
        'cx',
        'cy',
        'r',
        'rx',
        'ry',
        'x',
        'y',
        'x1',
        'y1',
        'x2',
        'y2',
        'points',
        'transform',
        'class',
        'aria-hidden',
    ];

    public static function sanitize(?string $svg): ?string
    {
        if ($svg === null) {
            return null;
        }

        $trimmed = trim($svg);

        if ($trimmed === '') {
            return null;
        }

        $previousErrors = libxml_use_internal_errors(true);

        try {
            $dom = new DOMDocument('1.0', 'UTF-8');
            $loaded = $dom->loadXML($trimmed, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);

            if (! $loaded) {
                return null;
            }

            $root = $dom->documentElement;

            if (! $root instanceof DOMElement || strtolower($root->tagName) !== 'svg') {
                return null;
            }

            self::sanitizeElement($root);

            $output = $dom->saveXML($root);

            return is_string($output) && trim($output) !== '' ? trim($output) : null;
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previousErrors);
        }
    }

    public static function isSafeOrEmpty(?string $svg): bool
    {
        if ($svg === null || trim($svg) === '') {
            return true;
        }

        if (preg_match('/<\s*script|on[a-z]+\s*=|javascript:|<\s*foreignObject|<\s*iframe/i', $svg) === 1) {
            return false;
        }

        return self::sanitize($svg) !== null;
    }

    private static function sanitizeElement(DOMElement $element): void
    {
        $children = [];

        foreach ($element->childNodes as $child) {
            $children[] = $child;
        }

        foreach ($children as $child) {
            if ($child instanceof DOMElement) {
                $tag = strtolower($child->tagName);

                if (! in_array($tag, self::ALLOWED_TAGS, true)) {
                    $element->removeChild($child);

                    continue;
                }

                self::sanitizeElement($child);

                continue;
            }

            if ($child->nodeType !== XML_TEXT_NODE) {
                $element->removeChild($child);
            }
        }

        $attributeNames = [];

        foreach ($element->attributes as $attribute) {
            $attributeNames[] = $attribute->nodeName;
        }

        foreach ($attributeNames as $attrName) {
            $lower = strtolower($attrName);

            if (str_starts_with($lower, 'on') || ! in_array($lower, self::ALLOWED_ATTRIBUTES, true)) {
                $element->removeAttribute($attrName);

                continue;
            }

            $attrValue = $element->getAttribute($attrName);

            if (preg_match('/javascript:|data\s*:|expression\s*\(/i', $attrValue) === 1) {
                $element->removeAttribute($attrName);
            }
        }
    }
}
