<?php

// SPDX-FileCopyrightText: 2026 GoBuildWP <dev@gobuildwp.com>
// SPDX-License-Identifier: GPL-2.0-or-later

/**
 * Safe SVG uploads, site-wide. Off by default.
 *
 * When an administrator turns it on, users who can manage options may upload
 * SVG files to the media library, and every SVG uploaded or sideloaded is
 * cleaned first. Other users still cannot upload SVG.
 *
 * The cleaner is an allowlist over PHP's DOM: only known drawing elements are
 * kept, and it removes scripts, event handlers, foreignObject, animation that
 * can rewrite links, links and references outside the file, and CSS that loads
 * anything. A file with a DOCTYPE or entity declaration is refused outright. A
 * file that cannot be cleaned is refused, never stored as uploaded.
 *
 * Written for GoBuildWP; no third-party sanitiser is bundled.
 *
 * @package WPPilot
 */

declare(strict_types=1);

defined('ABSPATH') || exit;

const WPPILOT_SVG_UPLOADS_OPTION = 'wppilot_svg_uploads';

/** Refuse anything larger: a drawing this size is almost certainly not an icon or logo. */
const WPPILOT_SVG_MAX_BYTES = 2097152;

/** Elements kept. Everything else is removed with its children. */
const WPPILOT_SVG_ELEMENTS = [
    'svg', 'g', 'defs', 'symbol', 'use', 'title', 'desc',
    'path', 'rect', 'circle', 'ellipse', 'line', 'polyline', 'polygon',
    'text', 'tspan', 'textpath',
    'lineargradient', 'radialgradient', 'stop', 'pattern', 'clippath', 'mask', 'marker',
    'filter', 'feblend', 'fecolormatrix', 'fecomponenttransfer', 'fecomposite', 'feconvolvematrix',
    'fediffuselighting', 'fedisplacementmap', 'fedistantlight', 'fedropshadow', 'feflood', 'fefunca',
    'fefuncb', 'fefuncg', 'fefuncr', 'fegaussianblur', 'femerge', 'femergenode', 'femorphology',
    'feoffset', 'fepointlight', 'fespecularlighting', 'fespotlight', 'fetile', 'feturbulence',
    'image', 'style', 'switch', 'animatetransform',
];

/** Namespaced attributes kept; any other prefixed attribute is removed. */
const WPPILOT_SVG_PREFIXED_ATTRIBUTES = ['xlink:href', 'xml:space', 'xml:lang', 'xmlns:xlink'];

function wppilot_svg_uploads_enabled(): bool
{
    return get_option(WPPILOT_SVG_UPLOADS_OPTION, '0') === '1';
}

/**
 * Whether the current user may upload an SVG right now.
 */
function wppilot_svg_uploads_allowed(): bool
{
    return wppilot_svg_uploads_enabled() && current_user_can('manage_options');
}

/**
 * Clean an SVG document. Returns the cleaned markup, or null when it cannot be made safe.
 */
function wppilot_svg_sanitize(string $markup): ?string
{
    if ($markup === '' || strlen($markup) > WPPILOT_SVG_MAX_BYTES || !class_exists('DOMDocument')) {
        return null;
    }
    // A gzip-compressed SVGZ cannot be inspected here.
    if (str_starts_with($markup, "\x1f\x8b")) {
        return null;
    }
    // Entities are how XML reaches files and other hosts, and how it is made to blow up in memory.
    if (preg_match('/<!(DOCTYPE|ENTITY)/i', $markup) === 1) {
        return null;
    }

    $previous = libxml_use_internal_errors(true);
    $dom = new DOMDocument();
    $loaded = $dom->loadXML($markup, LIBXML_NONET | LIBXML_COMPACT);
    libxml_clear_errors();
    libxml_use_internal_errors($previous);
    if (!$loaded || !$dom->documentElement instanceof DOMElement) {
        return null;
    }
    if (strtolower($dom->documentElement->localName ?? '') !== 'svg') {
        return null;
    }

    wppilot_svg_clean_node($dom->documentElement);

    $out = $dom->saveXML($dom->documentElement);
    if (!is_string($out) || $out === '') {
        return null;
    }
    return '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . $out . "\n";
}

/**
 * Remove what is not allowed from $element and its descendants, depth first.
 */
function wppilot_svg_clean_node(DOMElement $element): void
{
    wppilot_svg_clean_attributes($element);

    $children = [];
    foreach ($element->childNodes as $child) {
        $children[] = $child;
    }
    foreach ($children as $child) {
        if ($child instanceof DOMElement) {
            $name = strtolower($child->localName ?? '');
            // Only SVG's own namespace (or none) counts as a drawing element: a namespaced
            // XHTML <script> or <iframe> is removed even when its local name looks harmless.
            $ns = $child->namespaceURI;
            $own = $ns === null || $ns === '' || $ns === 'http://www.w3.org/2000/svg';
            if (!$own || !in_array($name, WPPILOT_SVG_ELEMENTS, true)) {
                $element->removeChild($child);
                continue;
            }
            if ($name === 'style') {
                $css = wppilot_svg_clean_css((string) $child->textContent);
                while ($child->firstChild !== null) {
                    $child->removeChild($child->firstChild);
                }
                if ($css === null) {
                    $element->removeChild($child);
                    continue;
                }
                $child->appendChild($child->ownerDocument->createCDATASection($css));
                wppilot_svg_clean_attributes($child);
                continue;
            }
            wppilot_svg_clean_node($child);
            continue;
        }
        if ($child instanceof DOMText) {
            continue;
        }
        // Comments, processing instructions and anything else a drawing does not need.
        $element->removeChild($child);
    }
}

function wppilot_svg_clean_attributes(DOMElement $element): void
{
    $element_name = strtolower($element->localName ?? '');
    $names = [];
    foreach ($element->attributes ?? [] as $attribute) {
        $names[] = $attribute->nodeName;
    }

    foreach ($names as $name) {
        $value = (string) $element->getAttribute($name);
        $lower = strtolower($name);

        if (str_starts_with($lower, 'on')) {
            $element->removeAttribute($name);
            continue;
        }
        if (str_contains($lower, ':') && !in_array($lower, WPPILOT_SVG_PREFIXED_ATTRIBUTES, true)) {
            $element->removeAttribute($name);
            continue;
        }
        if ($lower === 'href' || $lower === 'xlink:href') {
            if (!wppilot_svg_reference_allowed($element_name, $value)) {
                $element->removeAttribute($name);
            }
            continue;
        }
        if ($lower === 'style') {
            $css = wppilot_svg_clean_css($value);
            if ($css === null) {
                $element->removeAttribute($name);
            }
            continue;
        }
        if (!wppilot_svg_value_allowed($value)) {
            $element->removeAttribute($name);
        }
    }
}

/**
 * A link or reference stays only when it points inside the file, or, on <image>, is an
 * embedded raster image.
 */
function wppilot_svg_reference_allowed(string $element_name, string $value): bool
{
    $value = trim($value);
    if (str_starts_with($value, '#')) {
        return true;
    }
    return $element_name === 'image'
        && preg_match('#^data:image/(png|jpe?g|gif|webp);base64,[a-z0-9+/=\s]+$#i', $value) === 1;
}

/**
 * Any other attribute value: no script schemes and no url() that leaves the file.
 */
function wppilot_svg_value_allowed(string $value): bool
{
    $flat = strtolower((string) preg_replace('/[\s\x00-\x1f]+/', '', $value));
    if (str_contains($flat, 'javascript:') || str_contains($flat, 'vbscript:') || str_contains($flat, 'data:')) {
        return false;
    }
    return !wppilot_svg_has_external_url($flat);
}

/**
 * CSS from a <style> element or a style attribute, or null when it loads anything or runs script.
 */
function wppilot_svg_clean_css(string $css): ?string
{
    // Decode CSS escapes before checking, so "\6a avascript" or "@\69mport" is caught.
    $decoded = (string) preg_replace_callback(
        '/\\\\([0-9a-f]{1,6})\s?/i',
        static fn(array $m): string => mb_chr((int) hexdec($m[1]), 'UTF-8') ?: '',
        $css,
    );
    $flat = strtolower((string) preg_replace('/[\s\x00-\x1f]+|\/\*.*?\*\/|\\\\/s', '', $decoded));
    foreach (['@import', 'expression(', 'javascript:', 'vbscript:', 'behavior:', '-moz-binding', 'data:'] as $bad) {
        if (str_contains($flat, $bad)) {
            return null;
        }
    }
    if (wppilot_svg_has_external_url($flat) || str_contains($css, ']]>')) {
        return null;
    }
    return $css;
}

/**
 * Whether lower-cased, whitespace-free text has a url(...) that does not start with "#".
 */
function wppilot_svg_has_external_url(string $flat): bool
{
    if (preg_match_all('/url\(([^)]*)\)?/', $flat, $matches) === false) {
        return true;
    }
    foreach ($matches[1] as $inner) {
        $inner = trim($inner, "'\"");
        if (!str_starts_with($inner, '#')) {
            return true;
        }
    }
    return false;
}

/**
 * upload_mimes: add SVG for users who may upload it.
 *
 * @param array<string, string> $mimes
 * @return array<string, string>
 */
function wppilot_svg_upload_mimes(mixed $mimes): mixed
{
    if (!is_array($mimes) || !wppilot_svg_uploads_allowed()) {
        return $mimes;
    }
    $mimes['svg'] = 'image/svg+xml';
    return $mimes;
}

/**
 * wp_check_filetype_and_ext: PHP's file-type sniffing reports an SVG without an XML
 * declaration as text, which WordPress then refuses. The file has been cleaned by this
 * point, so it is named for what it is.
 *
 * @param array<string, mixed> $data
 */
function wppilot_svg_check_filetype(mixed $data, mixed $file, mixed $filename): mixed
{
    if (!is_array($data) || !is_string($filename) || !wppilot_svg_uploads_allowed()) {
        return $data;
    }
    if (strtolower((string) pathinfo($filename, PATHINFO_EXTENSION)) !== 'svg') {
        return $data;
    }
    $head = is_string($file) && is_readable($file) ? file_get_contents($file, false, null, 0, 4096) : false;
    if (!is_string($head) || stripos($head, '<svg') === false) {
        return $data;
    }
    $data['ext'] = 'svg';
    $data['type'] = 'image/svg+xml';
    return $data;
}

/**
 * wp_handle_upload_prefilter and wp_handle_sideload_prefilter: clean every SVG before
 * WordPress stores it, and refuse one that cannot be cleaned. This runs for any user, so an
 * SVG another plugin lets through is cleaned too; only administrators get SVG added to the
 * allowed types.
 *
 * @param array<string, mixed> $file
 * @return array<string, mixed>
 */
function wppilot_svg_prefilter(mixed $file): mixed
{
    if (!is_array($file) || !wppilot_svg_uploads_enabled()) {
        return $file;
    }
    $name = is_string($file['name'] ?? null) ? $file['name'] : '';
    $type = is_string($file['type'] ?? null) ? $file['type'] : '';
    if (strtolower((string) pathinfo($name, PATHINFO_EXTENSION)) !== 'svg' && $type !== 'image/svg+xml') {
        return $file;
    }
    $path = is_string($file['tmp_name'] ?? null) ? $file['tmp_name'] : '';
    $markup = $path !== '' && is_readable($path) ? file_get_contents($path) : false;
    $clean = is_string($markup) ? wppilot_svg_sanitize($markup) : null;
    if ($clean === null || file_put_contents($path, $clean) === false) {
        $file['error'] = __('This SVG could not be made safe, so it was not uploaded.', domain: 'wppilot');
        return $file;
    }
    $file['size'] = strlen($clean);
    return $file;
}

/**
 * Settings screen section.
 *
 * @param list<array<string, mixed>> $sections
 * @return list<array<string, mixed>>
 */
function wppilot_svg_uploads_settings_section(array $sections): array
{
    $sections[] = [
        'id' => 'svg-uploads',
        'title' => __('SVG uploads', domain: 'wppilot'),
        'description' => __(
            'Lets administrators upload SVG files to the media library. Each file is cleaned first: scripts, event handlers, embedded HTML and links to other sites are removed.',
            domain: 'wppilot',
        ),
        'fields' => [
            [
                'type' => 'toggle',
                'name' => WPPILOT_SVG_UPLOADS_OPTION,
                'label' => __('Allow safe SVG uploads', domain: 'wppilot'),
                'help' => __('Off by default. Other users still cannot upload SVG.', domain: 'wppilot'),
                'value' => wppilot_svg_uploads_enabled(),
            ],
        ],
        'save' => 'wppilot_svg_uploads_settings_save',
    ];

    return $sections;
}

/**
 * @param array<string, mixed> $post
 */
function wppilot_svg_uploads_settings_save(array $post): void
{
    update_option(
        WPPILOT_SVG_UPLOADS_OPTION,
        ($post[WPPILOT_SVG_UPLOADS_OPTION] ?? null) !== null ? '1' : '0',
        autoload: true,
    );
}

add_filter('wppilot_settings_sections', 'wppilot_svg_uploads_settings_section');
add_filter('upload_mimes', 'wppilot_svg_upload_mimes');
add_filter('wp_check_filetype_and_ext', 'wppilot_svg_check_filetype', 10, 3);
add_filter('wp_handle_upload_prefilter', 'wppilot_svg_prefilter');
add_filter('wp_handle_sideload_prefilter', 'wppilot_svg_prefilter');
