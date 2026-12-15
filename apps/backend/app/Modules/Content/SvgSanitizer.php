<?php

namespace App\Modules\Content;

use DOMAttr;
use DOMDocument;
use DOMElement;
use DOMNode;
use Illuminate\Validation\ValidationException;

/**
 * Allowlist sanitiser for architecture diagrams uploaded as SVG (Sprint 3 §14).
 *
 * SVG is XML that browsers can execute, so it is rebuilt from an allowlist rather than
 * filtered with a blocklist:
 * - parsed with network access and entity expansion disabled (no XXE, no billion laughs);
 * - only drawing and text elements survive; script, style, foreignObject, image, a, use with
 *   external targets, animation and anything unknown are dropped with their content;
 * - only presentation attributes survive; every on* handler and any attribute whose value
 *   contains javascript:, data:, url( to another document, or @import is dropped;
 * - href / xlink:href are kept only for in-document fragments (#id).
 *
 * Defence in depth: diagrams are also served with a sandboxing CSP and rendered through <img>,
 * where browsers never run SVG scripts.
 */
class SvgSanitizer
{
    public const MAX_BYTES = 2 * 1024 * 1024;

    private const ELEMENTS = [
        'svg', 'g', 'defs', 'title', 'desc', 'symbol', 'use', 'marker', 'clippath', 'mask', 'pattern',
        'path', 'rect', 'circle', 'ellipse', 'line', 'polyline', 'polygon',
        'text', 'tspan', 'textpath', 'lineargradient', 'radialgradient', 'stop',
    ];

    private const ATTRIBUTES = [
        'id', 'class', 'viewbox', 'width', 'height', 'x', 'y', 'x1', 'y1', 'x2', 'y2', 'cx', 'cy', 'r', 'rx', 'ry',
        'd', 'points', 'transform', 'fill', 'fill-opacity', 'fill-rule', 'stroke', 'stroke-width', 'stroke-opacity',
        'stroke-dasharray', 'stroke-dashoffset', 'stroke-linecap', 'stroke-linejoin', 'stroke-miterlimit', 'opacity',
        'font-family', 'font-size', 'font-weight', 'font-style', 'text-anchor', 'dominant-baseline', 'alignment-baseline',
        'letter-spacing', 'dx', 'dy', 'rotate', 'textlength', 'lengthadjust', 'preserveaspectratio', 'xmlns', 'xmlns:xlink',
        'version', 'role', 'aria-label', 'aria-labelledby', 'aria-describedby', 'marker-start', 'marker-mid', 'marker-end',
        'markerwidth', 'markerheight', 'refx', 'refy', 'orient', 'markerunits', 'clip-path', 'clip-rule', 'mask',
        'offset', 'stop-color', 'stop-opacity', 'gradientunits', 'gradienttransform', 'patternunits', 'visibility',
        'display', 'href', 'xlink:href', 'style',
    ];

    public function sanitise(string $svg): string
    {
        if (strlen($svg) > self::MAX_BYTES) {
            throw ValidationException::withMessages(['file' => 'SVG diagrams must be 2 MB or smaller.']);
        }
        if (preg_match('/<!DOCTYPE|<!ENTITY/i', $svg)) {
            throw ValidationException::withMessages(['file' => 'SVG files with a DOCTYPE or entities are not accepted.']);
        }

        $doc = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        $loaded = $doc->loadXML($svg, LIBXML_NONET | LIBXML_NOBLANKS | LIBXML_COMPACT);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $root = $doc->documentElement;
        if (! $loaded || $root === null || strtolower($root->localName) !== 'svg') {
            throw ValidationException::withMessages(['file' => 'The file is not a valid SVG image.']);
        }

        $this->clean($root);
        $root->setAttribute('xmlns', 'http://www.w3.org/2000/svg');

        $out = $doc->saveXML($root);
        if ($out === false || $out === '') {
            throw ValidationException::withMessages(['file' => 'The SVG could not be processed.']);
        }

        return $out;
    }

    /** @return array{0:?int,1:?int} width and height from the attributes or viewBox */
    public function dimensions(string $svg): array
    {
        $doc = new DOMDocument;
        @$doc->loadXML($svg, LIBXML_NONET);
        $root = $doc->documentElement;
        if ($root === null) {
            return [null, null];
        }
        $w = (int) round((float) $root->getAttribute('width'));
        $h = (int) round((float) $root->getAttribute('height'));
        if (($w < 1 || $h < 1) && preg_match('/^\s*[-\d.]+[\s,]+[-\d.]+[\s,]+([\d.]+)[\s,]+([\d.]+)\s*$/', $root->getAttribute('viewBox'), $m)) {
            [$w, $h] = [(int) round((float) $m[1]), (int) round((float) $m[2])];
        }

        return [$w > 0 ? $w : null, $h > 0 ? $h : null];
    }

    private function clean(DOMElement $element): void
    {
        foreach (iterator_to_array($element->attributes ?? []) as $attr) {
            /** @var DOMAttr $attr */
            if (! $this->attributeAllowed($attr)) {
                $element->removeAttributeNode($attr);
            }
        }

        foreach (iterator_to_array($element->childNodes) as $child) {
            /** @var DOMNode $child */
            if ($child instanceof DOMElement) {
                if (! in_array(strtolower($child->localName), self::ELEMENTS, true)) {
                    $element->removeChild($child);

                    continue;
                }
                $this->clean($child);
            } elseif ($child->nodeType !== XML_TEXT_NODE) {
                // Comments, processing instructions, CDATA (could hide markup): removed.
                $element->removeChild($child);
            }
        }
    }

    private function attributeAllowed(DOMAttr $attr): bool
    {
        $name = strtolower($attr->nodeName);
        $value = trim($attr->value);

        if (str_starts_with($name, 'on') || ! in_array($name, self::ATTRIBUTES, true)) {
            return false;
        }
        if (in_array($name, ['href', 'xlink:href'], true)) {
            return (bool) preg_match('/^#[A-Za-z][\w.-]*$/', $value);
        }
        $lower = strtolower(preg_replace('/\s+/', '', $value) ?? '');
        foreach (['javascript:', 'vbscript:', 'data:', '@import', 'expression(', '<'] as $bad) {
            if (str_contains($lower, $bad)) {
                return false;
            }
        }
        // url() is allowed only for in-document references, e.g. fill="url(#gradient)".
        if (str_contains($lower, 'url(') && preg_match_all('/url\(#[\w.-]+\)/', $lower) !== substr_count($lower, 'url(')) {
            return false;
        }

        return true;
    }
}
