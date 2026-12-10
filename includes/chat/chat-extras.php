<?php

// SPDX-FileCopyrightText: 2026 GoBuildWP <dev@gobuildwp.com>
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

/**
 * GoBuildWP Chat: built-in safe web_fetch helper, dependency-free image reader /
 * vision fallback, and per-user per-minute / per-day Chat tool-call cost guard.
 */

if (!defined('ABSPATH')) {
    exit();
}

const WPPILOT_CHAT_WEB_FETCH_DEFAULT_BYTES = 65_536;

const WPPILOT_CHAT_WEB_FETCH_MAX_BYTES = 262_144;

const WPPILOT_CHAT_WEB_FETCH_TIMEOUT = 15;

const WPPILOT_CHAT_DEFAULT_RATE_PER_MINUTE = 30;

const WPPILOT_CHAT_DEFAULT_RATE_PER_DAY = 500;

const WPPILOT_CHAT_RATE_LIMIT_META = 'wppilot_chat_tool_rate_state';

/**
 * Built-in tool declarations exposed directly to Chat models alongside meta-tools.
 *
 * @return list<array{name: string, description: string, schema: array<string, mixed>}>
 */
function wppilot_chat_builtin_tool_specs(): array
{
    return [
        [
            'name' => 'web_fetch',
            'description' => 'Safely fetch a public HTTP(S) URL and return readable stripped text (default) or sanitized HTML with <head>. Private/loopback targets are blocked.',
            'schema' => [
                'type' => 'object',
                'properties' => [
                    'url' => [
                        'type' => 'string',
                        'description' => 'Public HTTP or HTTPS URL to fetch.',
                    ],
                    'format' => [
                        'type' => 'string',
                        'enum' => ['text', 'html'],
                        'description' => 'Output format: "text" (default readable text) or "html" (sanitized HTML with <head>).',
                    ],
                    'max_bytes' => [
                        'type' => 'integer',
                        'description' => 'Maximum response size in bytes (1024 to 262144).',
                    ],
                ],
                'required' => ['url'],
            ],
        ],
        [
            'name' => 'inspect_image',
            'description' => 'Inspect an image (WordPress attachment ID, allowed upload path, or data URI) to read dimensions, format, MIME type, aspect ratio, transparency, palette summary, and optional local vision description.',
            'schema' => [
                'type' => 'object',
                'properties' => [
                    'attachment_id' => [
                        'type' => 'integer',
                        'description' => 'WordPress media attachment ID to inspect.',
                    ],
                    'source' => [
                        'type' => 'string',
                        'description' => 'Data URI (data:image/...;base64,...) or upload-relative file path.',
                    ],
                    'prompt' => [
                        'type' => 'string',
                        'description' => 'Optional question for local Ollama vision hand-off when available.',
                    ],
                    'use_vision' => [
                        'type' => 'boolean',
                        'description' => 'Set true to also request a local Ollama vision description if a vision model is running.',
                    ],
                ],
            ],
        ],
    ];
}

/**
 * Tool catalog entries for built-in Chat tools.
 *
 * @return list<array<string, mixed>>
 */
function wppilot_chat_builtin_tools(): array
{
    $risk = function_exists('wppilot_chat_readonly_risk')
        ? wppilot_chat_readonly_risk()
        : [
            'readonly' => true,
            'destructive' => false,
            'code_execution' => false,
            'filesystem_write' => false,
            'unknown' => false,
            'requires_approval' => false,
            'reason' => '',
        ];

    $tools = [];
    foreach (wppilot_chat_builtin_tool_specs() as $spec) {
        $tools[] = [
            'name' => $spec['name'],
            'label' => $spec['name'],
            'description' => $spec['description'],
            'category' => __('Chat helpers', domain: 'wppilot'),
            'input_schema' => $spec['schema'],
            'output_schema' => ['type' => 'object'],
            'risk' => $risk,
        ];
    }

    return $tools;
}

function wppilot_chat_is_builtin_tool(string $name): bool
{
    return in_array($name, ['web_fetch', 'inspect_image'], true);
}

/**
 * Execute one built-in Chat helper tool.
 *
 * @param array<string, mixed> $args
 * @return array<string, mixed>|WP_Error
 */
function wppilot_chat_execute_builtin_tool(string $name, array $args): array|WP_Error
{
    if ($name === 'web_fetch') {
        $url = is_string($args['url'] ?? null) ? trim($args['url']) : '';
        $format = is_string($args['format'] ?? null) ? strtolower(trim($args['format'])) : 'text';
        $max_bytes = is_numeric($args['max_bytes'] ?? null)
            ? (int) $args['max_bytes']
            : WPPILOT_CHAT_WEB_FETCH_DEFAULT_BYTES;

        return wppilot_chat_web_fetch($url, $format, $max_bytes);
    }

    if ($name === 'inspect_image') {
        $attachment_id = is_numeric($args['attachment_id'] ?? null) ? (int) $args['attachment_id'] : 0;
        $source = is_string($args['source'] ?? null) ? trim($args['source']) : '';
        if ($attachment_id > 0) {
            $source = (string) $attachment_id;
        }
        $prompt = is_string($args['prompt'] ?? null) ? sanitize_text_field($args['prompt']) : null;
        $use_vision = ($args['use_vision'] ?? false) === true;

        return wppilot_chat_inspect_image($source, $prompt, $use_vision);
    }

    return new WP_Error(
        'wppilot_chat_unknown_builtin_tool',
        __('Unknown built-in chat tool.', domain: 'wppilot'),
        ['status' => 404],
    );
}

/**
 * Safely fetch a public web page for Chat, blocking private/loopback SSRF targets,
 * pinning DNS per hop, and returning bounded stripped text or sanitized HTML with <head>.
 *
 * @param callable|null $http_get Optional HTTP GET double `fn(string $url, array $args, array $target): array|WP_Error` for tests.
 * @return array{url: string, status: int, content_type: string, format: string, title: string, content: string, truncated: bool, bytes: int}|WP_Error
 */
function wppilot_chat_web_fetch(
    string $url,
    string $format = 'text',
    int $max_bytes = WPPILOT_CHAT_WEB_FETCH_DEFAULT_BYTES,
    ?callable $http_get = null,
): array|WP_Error {
    $url = trim($url);
    if ($url === '') {
        return new WP_Error('wppilot_chat_web_fetch_url', __('A public HTTP(S) URL is required.', domain: 'wppilot'), ['status' => 400]);
    }

    if (!function_exists('wppilot_safe_fetch_target')) {
        return new WP_Error('wppilot_chat_safe_fetch_missing', __('Safe fetch protection is unavailable.', domain: 'wppilot'), ['status' => 500]);
    }

    $format = in_array($format, ['text', 'html'], true) ? $format : 'text';
    $max_bytes = max(1024, min(WPPILOT_CHAT_WEB_FETCH_MAX_BYTES, $max_bytes));
    $max_redirects = defined('WPPILOT_SAFE_FETCH_MAX_REDIRECTS') ? (int) WPPILOT_SAFE_FETCH_MAX_REDIRECTS : 5;

    if ($http_get === null && !function_exists('curl_init')) {
        return new WP_Error(
            'wppilot_media_url_unpinned',
            __('This server has no PHP cURL extension, so the fetch could not be pinned to a checked address and was refused.', domain: 'wppilot'),
            ['status' => 500],
        );
    }

    $current_url = $url;
    for ($hop = 0; $hop <= $max_redirects; $hop++) {
        $target = wppilot_safe_fetch_target($current_url);
        if ($target instanceof WP_Error) {
            return $target;
        }

        $request_args = [
            'timeout' => WPPILOT_CHAT_WEB_FETCH_TIMEOUT,
            'redirection' => 0,
            'limit_response_size' => $max_bytes,
            'headers' => [
                'Accept' => 'text/html,application/xhtml+xml,text/plain,application/json;q=0.9,*/*;q=0.5',
            ],
        ];

        if ($http_get !== null) {
            $response = $http_get($current_url, $request_args, $target);
        } else {
            $pinned = false;
            $pin = static function ($handle, array $args, string $request_url) use ($target, &$pinned): void {
                unset($args);
                if (strtolower(trim((string) wp_parse_url($request_url, PHP_URL_HOST), '[]')) !== $target['host']) {
                    return;
                }
                curl_setopt($handle, CURLOPT_RESOLVE, [wppilot_safe_fetch_resolve_entry($target)]);
                $pinned = true;
            };
            add_action('http_api_curl', $pin, PHP_INT_MAX, 3);
            try {
                $response = wp_safe_remote_get($current_url, $request_args);
            } finally {
                remove_action('http_api_curl', $pin, PHP_INT_MAX);
            }

            if (is_wp_error($response)) {
                return $response;
            }
            if (!$pinned) {
                return new WP_Error(
                    'wppilot_media_url_unpinned',
                    __('The request did not go through cURL, so it could not be pinned to a checked address and was discarded.', domain: 'wppilot'),
                    ['status' => 500],
                );
            }
        }

        if (is_wp_error($response)) {
            return $response;
        }

        $status = function_exists('wp_remote_retrieve_response_code')
            ? (int) wp_remote_retrieve_response_code($response)
            : (int) ($response['response']['code'] ?? 0);

        if (in_array($status, [301, 302, 303, 307, 308], true)) {
            $location = function_exists('wp_remote_retrieve_header')
                ? wp_remote_retrieve_header($response, 'location')
                : ($response['headers']['location'] ?? '');
            if (is_array($location)) {
                $location = (string) end($location);
            }
            if (!is_string($location) || trim($location) === '') {
                return new WP_Error('wppilot_chat_web_fetch_redirect', __('Redirect response had no Location header.', domain: 'wppilot'), ['status' => 502]);
            }
            $current_url = class_exists('WP_Http')
                ? WP_Http::make_absolute_url($location, $current_url)
                : wppilot_chat_resolve_redirect_url($location, $current_url);
            continue;
        }

        if ($status < 200 || $status >= 300) {
            return new WP_Error(
                'wppilot_chat_web_fetch_http_error',
                sprintf(
                    /* translators: %d: HTTP status code */
                    __('Remote URL returned HTTP %d.', domain: 'wppilot'),
                    $status,
                ),
                ['status' => 502, 'http_status' => $status],
            );
        }

        $content_type_raw = function_exists('wp_remote_retrieve_header')
            ? wp_remote_retrieve_header($response, 'content-type')
            : ($response['headers']['content-type'] ?? '');
        $content_type = is_string($content_type_raw) ? strtolower(trim(explode(';', $content_type_raw)[0])) : '';
        $raw_body = function_exists('wp_remote_retrieve_body')
            ? (string) wp_remote_retrieve_body($response)
            : (string) ($response['body'] ?? '');

        $truncated = strlen($raw_body) > $max_bytes;
        if ($truncated) {
            $raw_body = substr($raw_body, 0, $max_bytes);
        }

        $title = wppilot_chat_extract_html_title($raw_body);
        $formatted = $format === 'html'
            ? wppilot_chat_sanitize_html_with_head($raw_body)
            : wppilot_chat_html_to_readable_text($raw_body);

        if (strlen($formatted) > $max_bytes) {
            $formatted = substr($formatted, 0, $max_bytes);
            $truncated = true;
        }

        return [
            'url' => $current_url,
            'status' => $status,
            'content_type' => $content_type,
            'format' => $format,
            'title' => $title,
            'content' => $formatted,
            'truncated' => $truncated,
            'bytes' => strlen($formatted),
        ];
    }

    return new WP_Error(
        'wppilot_chat_web_fetch_redirects',
        sprintf(
            /* translators: %d: redirect limit */
            __('Stopped after more than %d redirects.', domain: 'wppilot'),
            $max_redirects,
        ),
        ['status' => 502],
    );
}

/**
 * Fallback relative-URL resolver when WP_Http is absent in unit tests.
 */
function wppilot_chat_resolve_redirect_url(string $location, string $base): string
{
    if (preg_match('#^https?://#i', $location) === 1) {
        return $location;
    }
    $parts = wp_parse_url($base);
    if (!is_array($parts) || empty($parts['scheme']) || empty($parts['host'])) {
        return $location;
    }
    $origin = $parts['scheme'] . '://' . $parts['host'] . (isset($parts['port']) ? ':' . $parts['port'] : '');
    if (str_starts_with($location, '//')) {
        return $parts['scheme'] . ':' . $location;
    }
    if (str_starts_with($location, '/')) {
        return $origin . $location;
    }

    return $origin . '/' . ltrim($location, '/');
}

function wppilot_chat_extract_html_title(string $html): string
{
    if (preg_match('/<title\b[^>]*>(.*?)<\/title>/is', $html, $m) !== 1) {
        return '';
    }

    return trim(html_entity_decode(wp_strip_all_tags($m[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
}

/**
 * Convert HTML into readable stripped plain text.
 */
function wppilot_chat_html_to_readable_text(string $html): string
{
    $cleaned = preg_replace(
        '#<(script|style|noscript|svg|template)\b[^>]*>.*?</\1>#is',
        ' ',
        $html,
    );
    $cleaned = is_string($cleaned) ? $cleaned : $html;
    $cleaned = preg_replace('#</(p|div|li|h[1-6]|tr|section|article|header|footer|br)\b[^>]*>#i', "\n", $cleaned);
    $cleaned = is_string($cleaned) ? $cleaned : $html;

    $text = function_exists('wp_strip_all_tags')
        ? wp_strip_all_tags($cleaned)
        : strip_tags($cleaned);
    $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $lines = preg_split('/\R+/', $text);
    if (!is_array($lines)) {
        return trim($text);
    }

    $normalized = [];
    foreach ($lines as $line) {
        $line = preg_replace('/[ \t]+/', ' ', trim($line));
        if (is_string($line) && $line !== '') {
            $normalized[] = $line;
        }
    }

    return implode("\n", $normalized);
}

/**
 * Sanitize HTML while preserving safe <head> metadata tags (<title>, <meta>, <link>).
 */
function wppilot_chat_sanitize_html_with_head(string $html): string
{
    $head_out = '';
    $body_source = $html;

    if (preg_match('/<head\b[^>]*>(.*?)<\/head>/is', $html, $head_match) === 1) {
        $head_out = wppilot_chat_sanitize_head_inner($head_match[1]);
        $body_source = (string) preg_replace('/<head\b[^>]*>.*?<\/head>/is', '', $html, 1);
    }

    if (preg_match('/<body\b[^>]*>(.*?)<\/body>/is', $body_source, $body_match) === 1) {
        $body_source = $body_match[1];
    }

    // Strip dangerous containers completely (including their text content) before wp_kses.
    $body_source = (string) preg_replace('#<(script|style|noscript|iframe|object|embed|svg)\b[^>]*>.*?</\1>#is', '', $body_source);

    if (function_exists('wp_kses')) {
        $allowed_body = [
            'a' => ['href' => true, 'title' => true, 'rel' => true],
            'article' => [],
            'aside' => [],
            'b' => [],
            'blockquote' => ['cite' => true],
            'br' => [],
            'code' => [],
            'dd' => [],
            'div' => ['class' => true, 'id' => true],
            'dl' => [],
            'dt' => [],
            'em' => [],
            'figcaption' => [],
            'figure' => [],
            'footer' => [],
            'h1' => [],
            'h2' => [],
            'h3' => [],
            'h4' => [],
            'h5' => [],
            'h6' => [],
            'header' => [],
            'hr' => [],
            'img' => ['src' => true, 'alt' => true, 'width' => true, 'height' => true],
            'li' => [],
            'main' => [],
            'nav' => [],
            'ol' => [],
            'p' => [],
            'pre' => [],
            'section' => [],
            'span' => ['class' => true],
            'strong' => [],
            'table' => [],
            'tbody' => [],
            'td' => [],
            'th' => [],
            'thead' => [],
            'tr' => [],
            'ul' => [],
        ];
        $body_out = trim(wp_kses($body_source, $allowed_body, ['http', 'https']));
    } else {
        $body_out = trim(strip_tags($body_source, '<p><a><h1><h2><h3><h4><h5><h6><ul><ol><li><strong><em><code><pre><br><img>'));
    }

    if ($head_out !== '') {
        return "<!DOCTYPE html>\n<html>\n<head>\n" . $head_out . "\n</head>\n<body>\n" . $body_out . "\n</body>\n</html>";
    }

    return $body_out;
}

/**
 * Sanitize `<head>` contents so `<title>`, `<meta>`, and safe `<link>` tags remain
 * while `<script>`, event handlers, and dangerous schemes are stripped.
 */
function wppilot_chat_sanitize_head_inner(string $head_inner): string
{
    $cleaned = (string) preg_replace('#<(script|style|noscript)\b[^>]*>.*?</\1>#is', '', $head_inner);
    $kept = [];

    if (preg_match('/<title\b[^>]*>(.*?)<\/title>/is', $cleaned, $m) === 1) {
        $title = trim(html_entity_decode(wp_strip_all_tags($m[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        if ($title !== '') {
            $kept[] = '<title>' . esc_html($title) . '</title>';
        }
    }

    if (preg_match_all('/<meta\b([^>]*)>/is', $cleaned, $meta_matches)) {
        foreach ($meta_matches[1] as $attrs_raw) {
            $attrs = wppilot_chat_parse_tag_attributes($attrs_raw);
            $parts = [];
            foreach (['name', 'property', 'content', 'charset'] as $allowed_attr) {
                if (isset($attrs[$allowed_attr]) && $attrs[$allowed_attr] !== '') {
                    $parts[] = $allowed_attr . '="' . esc_attr($attrs[$allowed_attr]) . '"';
                }
            }
            if ($parts !== []) {
                $kept[] = '<meta ' . implode(' ', $parts) . '>';
            }
        }
    }

    if (preg_match_all('/<link\b([^>]*)>/is', $cleaned, $link_matches)) {
        foreach ($link_matches[1] as $attrs_raw) {
            $attrs = wppilot_chat_parse_tag_attributes($attrs_raw);
            $rel = strtolower($attrs['rel'] ?? '');
            $href = $attrs['href'] ?? '';
            if (!in_array($rel, ['canonical', 'alternate', 'icon', 'manifest'], true) || $href === '') {
                continue;
            }
            $scheme = strtolower((string) wp_parse_url($href, PHP_URL_SCHEME));
            if ($scheme !== '' && !in_array($scheme, ['http', 'https'], true)) {
                continue;
            }
            $kept[] = '<link rel="' . esc_attr($rel) . '" href="' . esc_attr($href) . '">';
        }
    }

    return implode("\n", $kept);
}

/**
 * Parse simple HTML tag attributes without evaluating scripts or event handlers.
 *
 * @return array<string, string>
 */
function wppilot_chat_parse_tag_attributes(string $raw): array
{
    $attrs = [];
    if (preg_match_all('/([a-zA-Z0-9_-]+)\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s"\'>]+))/', $raw, $matches, PREG_SET_ORDER)) {
        foreach ($matches as $m) {
            $key = strtolower($m[1]);
            $val = $m[2] !== '' ? $m[2] : ($m[3] !== '' ? $m[3] : ($m[4] ?? ''));
            $attrs[$key] = trim(html_entity_decode($val, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        }
    }

    return $attrs;
}

/**
 * Dependency-free Image Reader + optional Ollama Vision fallback.
 *
 * Accepts:
 * - numeric attachment ID (resolved via `get_attached_file`)
 * - `data:image/...;base64,...` data URI
 * - file path inside allowed upload/content directories
 *
 * @param callable|null $http_post Optional Ollama POST double for tests.
 * @return array<string, mixed>|WP_Error
 */
function wppilot_chat_inspect_image(
    string $source,
    ?string $prompt = null,
    bool $use_ollama_vision = false,
    ?callable $http_post = null,
): array|WP_Error {
    $source = trim($source);
    if ($source === '') {
        return new WP_Error('wppilot_chat_image_missing', __('Provide an attachment ID, image data URI, or upload file path.', domain: 'wppilot'), ['status' => 400]);
    }

    $name = 'image';
    $bytes = '';

    if (str_starts_with($source, 'data:image/')) {
        if (preg_match('#^data:(image/[a-zA-Z0-9.+-]+);base64,([A-Za-z0-9+/=\s]+)$#', $source, $m) !== 1) {
            return new WP_Error('wppilot_chat_image_invalid_data', __('Invalid base64 image data URI.', domain: 'wppilot'), ['status' => 400]);
        }
        $decoded = base64_decode(preg_replace('/\s+/', '', $m[2]) ?? '', true);
        if (!is_string($decoded) || $decoded === '') {
            return new WP_Error('wppilot_chat_image_invalid_data', __('Could not decode base64 image data.', domain: 'wppilot'), ['status' => 400]);
        }
        $bytes = $decoded;
    } elseif (ctype_digit($source) && function_exists('get_attached_file')) {
        $attachment_id = (int) $source;
        $file = get_attached_file($attachment_id);
        if (!is_string($file) || $file === '' || !is_file($file) || !is_readable($file)) {
            return new WP_Error('wppilot_chat_image_not_found', __('Attachment image file not found.', domain: 'wppilot'), ['status' => 404]);
        }
        $name = basename($file);
        $raw = file_get_contents($file);
        if (!is_string($raw) || $raw === '') {
            return new WP_Error('wppilot_chat_image_unreadable', __('Could not read attachment image file.', domain: 'wppilot'), ['status' => 500]);
        }
        $bytes = $raw;
    } else {
        $resolved = wppilot_chat_resolve_allowed_image_path($source);
        if ($resolved instanceof WP_Error) {
            return $resolved;
        }
        $name = basename($resolved);
        $raw = file_get_contents($resolved);
        if (!is_string($raw) || $raw === '') {
            return new WP_Error('wppilot_chat_image_unreadable', __('Could not read image file.', domain: 'wppilot'), ['status' => 500]);
        }
        $bytes = $raw;
    }

    $info = wppilot_chat_inspect_image_bytes($bytes, $name);
    if ($info instanceof WP_Error) {
        return $info;
    }

    $vision_description = null;
    if ($use_ollama_vision) {
        $vision_description = wppilot_chat_ollama_vision_describe(
            base64_encode($bytes),
            $prompt ?? 'Describe this image concisely, including layout, visible text, and colors.',
            '',
            $http_post,
        );
    }
    $info['vision_description'] = $vision_description;

    return $info;
}

/**
 * Resolve a local image path safely inside WordPress uploads/content directories.
 */
function wppilot_chat_resolve_allowed_image_path(string $source): string|WP_Error
{
    if (str_contains($source, "\0") || str_contains($source, '..')) {
        return new WP_Error('wppilot_chat_image_forbidden', __('Invalid image path.', domain: 'wppilot'), ['status' => 400]);
    }

    $roots = [];
    if (function_exists('wp_upload_dir')) {
        $upload = wp_upload_dir();
        if (is_array($upload) && is_string($upload['basedir'] ?? null) && $upload['basedir'] !== '') {
            $real_upload = realpath($upload['basedir']);
            if (is_string($real_upload)) {
                $roots[] = rtrim(str_replace('\\', '/', $real_upload), '/');
            }
        }
    }
    if (defined('WP_CONTENT_DIR')) {
        $real_content = realpath((string) WP_CONTENT_DIR);
        if (is_string($real_content)) {
            $roots[] = rtrim(str_replace('\\', '/', $real_content), '/');
        }
    }

    $candidates = [$source];
    foreach ($roots as $root) {
        $candidates[] = $root . '/' . ltrim(str_replace('\\', '/', $source), '/');
    }

    foreach ($candidates as $candidate) {
        $real = realpath($candidate);
        if (!is_string($real) || !is_file($real) || !is_readable($real)) {
            continue;
        }
        $normalized = str_replace('\\', '/', $real);
        foreach ($roots as $root) {
            if (str_starts_with($normalized, $root . '/')) {
                return $real;
            }
        }
    }

    return new WP_Error(
        'wppilot_chat_image_forbidden',
        __('Image file must be a readable file inside WordPress uploads or wp-content.', domain: 'wppilot'),
        ['status' => 403],
    );
}

/**
 * Inspect raw image bytes without external dependencies (uses getimagesizefromstring + optional GD).
 *
 * @return array{
 *   name: string,
 *   width: int,
 *   height: int,
 *   format: string,
 *   mime_type: string,
 *   aspect_ratio: string,
 *   aspect_ratio_float: float,
 *   bytes: int,
 *   has_alpha: bool,
 *   dominant_colors: list<string>,
 *   summary: string
 * }|WP_Error
 */
function wppilot_chat_inspect_image_bytes(string $bytes, string $name = 'image'): array|WP_Error
{
    if ($bytes === '' || !function_exists('getimagesizefromstring')) {
        return new WP_Error('wppilot_chat_image_invalid', __('Unable to inspect image bytes.', domain: 'wppilot'), ['status' => 400]);
    }

    $size = @getimagesizefromstring($bytes);
    if (!is_array($size) || !isset($size[0], $size[1], $size[2])) {
        return new WP_Error('wppilot_chat_image_invalid', __('Unrecognized or corrupted image data.', domain: 'wppilot'), ['status' => 400]);
    }

    $width = max(1, (int) $size[0]);
    $height = max(1, (int) $size[1]);
    $image_type = (int) $size[2];
    $mime_type = is_string($size['mime'] ?? null) && $size['mime'] !== ''
        ? $size['mime']
        : image_type_to_mime_type($image_type);
    $format = wppilot_chat_image_type_label($image_type, $mime_type);
    $aspect = wppilot_chat_format_aspect_ratio($width, $height);
    $aspect_float = round($width / $height, 4);
    $has_alpha = wppilot_chat_detect_image_alpha($bytes, $image_type);
    $palette = wppilot_chat_extract_image_palette($bytes, $width, $height, $has_alpha);

    $summary_parts = [
        sprintf('%s (%s, %s)', $name !== '' ? $name : 'image', strtoupper($format), $mime_type),
        sprintf('%dx%d px (aspect ratio %s)', $width, $height, $aspect),
        $has_alpha ? 'has transparency/alpha channel' : 'opaque (no alpha channel)',
    ];
    if ($palette !== []) {
        $summary_parts[] = 'dominant palette: ' . implode(', ', $palette);
    }

    return [
        'name' => $name,
        'width' => $width,
        'height' => $height,
        'format' => $format,
        'mime_type' => $mime_type,
        'aspect_ratio' => $aspect,
        'aspect_ratio_float' => $aspect_float,
        'bytes' => strlen($bytes),
        'has_alpha' => $has_alpha,
        'dominant_colors' => $palette,
        'summary' => implode('; ', $summary_parts) . '.',
    ];
}

function wppilot_chat_image_type_label(int $image_type, string $mime_type): string
{
    $map = [
        IMAGETYPE_GIF => 'gif',
        IMAGETYPE_JPEG => 'jpeg',
        IMAGETYPE_PNG => 'png',
        IMAGETYPE_WEBP => 'webp',
        IMAGETYPE_BMP => 'bmp',
        IMAGETYPE_AVIF => 'avif',
    ];
    if (isset($map[$image_type])) {
        return $map[$image_type];
    }

    $parts = explode('/', $mime_type);

    return isset($parts[1]) && $parts[1] !== '' ? strtolower($parts[1]) : 'unknown';
}

function wppilot_chat_format_aspect_ratio(int $width, int $height): string
{
    $a = max(1, $width);
    $b = max(1, $height);
    while ($b !== 0) {
        $t = $b;
        $b = $a % $b;
        $a = $t;
    }

    return ($width / $a) . ':' . ($height / $a);
}

/**
 * Detect transparency from PNG/GIF headers or GD pixel alpha without throwing.
 */
function wppilot_chat_detect_image_alpha(string $bytes, int $image_type): bool
{
    // PNG IHDR color type at offset 25: 4 = grayscale+alpha, 6 = RGBA; or tRNS chunk.
    if ($image_type === IMAGETYPE_PNG && strlen($bytes) >= 26 && str_starts_with($bytes, "\x89PNG\r\n\x1a\n")) {
        $color_type = ord($bytes[25]);
        if (in_array($color_type, [4, 6], true) || str_contains($bytes, 'tRNS')) {
            return true;
        }
    }

    if (function_exists('imagecreatefromstring')) {
        $img = @imagecreatefromstring($bytes);
        if ($img !== false) {
            if (function_exists('imagecolortransparent') && imagecolortransparent($img) >= 0) {
                imagedestroy($img);

                return true;
            }
            $w = imagesx($img);
            $h = imagesy($img);
            $step_x = max(1, (int) floor($w / 8));
            $step_y = max(1, (int) floor($h / 8));
            for ($y = 0; $y < $h; $y += $step_y) {
                for ($x = 0; $x < $w; $x += $step_x) {
                    $rgba = imagecolorat($img, $x, $y);
                    $alpha = ($rgba >> 24) & 0x7F;
                    if ($alpha > 0) {
                        imagedestroy($img);

                        return true;
                    }
                }
            }
            imagedestroy($img);
        }
    }

    return false;
}

/**
 * Sample up to 5 dominant hex colors via GD when available.
 *
 * @return list<string>
 */
function wppilot_chat_extract_image_palette(string $bytes, int $width, int $height, bool &$has_alpha): array
{
    if (!function_exists('imagecreatefromstring') || !function_exists('imagecolorat')) {
        return [];
    }

    $img = @imagecreatefromstring($bytes);
    if ($img === false) {
        return [];
    }

    $counts = [];
    $cols = min(12, max(1, $width));
    $rows = min(12, max(1, $height));
    $step_x = max(1, (int) floor($width / $cols));
    $step_y = max(1, (int) floor($height / $rows));

    for ($y = 0; $y < $height; $y += $step_y) {
        for ($x = 0; $x < $width; $x += $step_x) {
            $color_index = imagecolorat($img, $x, $y);
            $rgba = imagecolorsforindex($img, $color_index);
            if (($rgba['alpha'] ?? 0) > 0) {
                $has_alpha = true;
            }
            // Bucket RGB into 32-step bins so near-identical shades collapse cleanly.
            $r = min(255, (int) (round($rgba['red'] / 32) * 32));
            $g = min(255, (int) (round($rgba['green'] / 32) * 32));
            $b = min(255, (int) (round($rgba['blue'] / 32) * 32));
            $hex = sprintf('#%02x%02x%02x', $r, $g, $b);
            $counts[$hex] = ($counts[$hex] ?? 0) + 1;
        }
    }

    imagedestroy($img);
    arsort($counts);

    return array_slice(array_keys($counts), 0, 5);
}

/**
 * Optional hand-off to a local Ollama vision model for text-only models.
 *
 * @param callable|null $http_post Optional HTTP POST double for tests.
 */
function wppilot_chat_ollama_vision_describe(
    string $base64_image,
    string $prompt = 'Describe this image concisely.',
    string $model = '',
    ?callable $http_post = null,
): ?string {
    if ($base64_image === '') {
        return null;
    }

    if ($model === '' && function_exists('wppilot_chat_probe_local_runtime')) {
        $probe = wppilot_chat_probe_local_runtime('ollama');
        if (!$probe['online']) {
            return null;
        }
        foreach ($probe['models'] as $candidate) {
            if (!empty($candidate['supports_image_input'])) {
                $model = (string) $candidate['id'];
                break;
            }
        }
    }

    if ($model === '') {
        return null;
    }

    $base_url = function_exists('wppilot_chat_extra_provider_base_url')
        ? wppilot_chat_extra_provider_base_url('ollama')
        : 'http://127.0.0.1:11434';
    $endpoint = rtrim($base_url, '/') . '/api/chat';

    $body = wp_json_encode([
        'model' => $model,
        'stream' => false,
        'messages' => [
            [
                'role' => 'user',
                'content' => $prompt,
                'images' => [$base64_image],
            ],
        ],
    ]);
    if (!is_string($body)) {
        return null;
    }

    $args = [
        'timeout' => 10,
        'headers' => ['Content-Type' => 'application/json'],
        'body' => $body,
    ];

    if ($http_post !== null) {
        $response = $http_post($endpoint, $args);
    } elseif (function_exists('wp_remote_post')) {
        $response = wp_remote_post($endpoint, $args);
    } else {
        return null;
    }

    if (is_wp_error($response)) {
        return null;
    }

    $raw = function_exists('wp_remote_retrieve_body')
        ? (string) wp_remote_retrieve_body($response)
        : (string) ($response['body'] ?? '');
    /** @var mixed $decoded */
    $decoded = json_decode($raw, true);
    if (!is_array($decoded)) {
        return null;
    }

    $text = $decoded['message']['content'] ?? ($decoded['response'] ?? '');

    return is_string($text) && trim($text) !== '' ? trim($text) : null;
}

/**
 * Produce a text-only fallback summary for attached images on a message.
 *
 * @param list<array{id?: string, name?: string, mime_type?: string, data?: string, size?: int}> $attachments
 */
function wppilot_chat_describe_attachments_for_text_model(array $attachments, bool $try_ollama_vision = false): string
{
    if ($attachments === []) {
        return '';
    }

    $lines = ['Attached image metadata (vision fallback for text-only model):'];
    foreach ($attachments as $index => $att) {
        $name = is_string($att['name'] ?? null) ? $att['name'] : 'image-' . ($index + 1);
        $data = is_string($att['data'] ?? null) ? $att['data'] : '';
        if ($data === '') {
            continue;
        }
        $inspected = wppilot_chat_inspect_image($data, null, $try_ollama_vision);
        if ($inspected instanceof WP_Error) {
            $lines[] = sprintf('- %s: %s', $name, $inspected->get_error_message());
            continue;
        }
        $line = sprintf('- %s: %s', $name, (string) $inspected['summary']);
        if (is_string($inspected['vision_description'] ?? null) && $inspected['vision_description'] !== '') {
            $line .= ' Vision notes: ' . $inspected['vision_description'];
        }
        $lines[] = $line;
    }

    return count($lines) > 1 ? implode("\n", $lines) : '';
}

/**
 * Enrich a session's user messages with vision-fallback metadata when the chosen model
 * does not support direct image input.
 *
 * @param array<string, mixed> $session
 * @return array<string, mixed>
 */
function wppilot_chat_enrich_session_images_for_text_model(array $session): array
{
    $provider = is_string($session['provider'] ?? null) ? (string) $session['provider'] : '';
    $model = is_string($session['model'] ?? null) ? (string) $session['model'] : '';

    if ($model !== '' && function_exists('wppilot_chat_list_text_models')) {
        $catalog = wppilot_chat_list_text_models();
        if (!is_wp_error($catalog)) {
            foreach ($catalog['providers'] as $p) {
                if (($p['id'] ?? '') !== $provider) {
                    continue;
                }
                foreach ($p['models'] as $m) {
                    if (($m['id'] ?? '') === $model && !empty($m['supports_image_input'])) {
                        return $session;
                    }
                }
            }
        }
    }

    $messages = is_array($session['messages'] ?? null) ? $session['messages'] : [];
    foreach ($messages as $i => $msg) {
        if (!is_array($msg) || ($msg['role'] ?? '') !== 'user') {
            continue;
        }
        $attachments = is_array($msg['attachments'] ?? null) ? $msg['attachments'] : [];
        if ($attachments === []) {
            continue;
        }
        $desc = wppilot_chat_describe_attachments_for_text_model($attachments);
        if ($desc === '') {
            continue;
        }
        $content = is_string($msg['content'] ?? null) ? $msg['content'] : '';
        $messages[$i]['content'] = $content === '' ? $desc : $content . "\n\n" . $desc;
        $messages[$i]['attachments'] = [];
    }
    $session['messages'] = $messages;

    return $session;
}

/**
 * Effective per-minute and per-day Chat tool-call limits for a user.
 * Overridable via WPPILOT_CHAT_RATE_LIMIT_PER_MINUTE / WPPILOT_CHAT_RATE_LIMIT_PER_DAY
 * constants and the `wppilot_chat_rate_limits` filter.
 *
 * @return array{per_minute: int, per_day: int}
 */
function wppilot_chat_rate_limits(int $user_id = 0): array
{
    if ($user_id <= 0 && function_exists('get_current_user_id')) {
        $user_id = get_current_user_id();
    }

    $per_minute = defined('WPPILOT_CHAT_RATE_LIMIT_PER_MINUTE')
        ? (int) constant('WPPILOT_CHAT_RATE_LIMIT_PER_MINUTE')
        : WPPILOT_CHAT_DEFAULT_RATE_PER_MINUTE;

    $per_day = defined('WPPILOT_CHAT_RATE_LIMIT_PER_DAY')
        ? (int) constant('WPPILOT_CHAT_RATE_LIMIT_PER_DAY')
        : WPPILOT_CHAT_DEFAULT_RATE_PER_DAY;

    $per_minute = (int) apply_filters('wppilot_chat_rate_limit_per_minute', $per_minute, $user_id);
    $per_day = (int) apply_filters('wppilot_chat_rate_limit_per_day', $per_day, $user_id);

    /** @var mixed $filtered */
    $filtered = apply_filters(
        'wppilot_chat_rate_limits',
        ['per_minute' => $per_minute, 'per_day' => $per_day],
        $user_id,
    );

    if (is_array($filtered)) {
        $per_minute = (int) ($filtered['per_minute'] ?? $per_minute);
        $per_day = (int) ($filtered['per_day'] ?? $per_day);
    }

    return [
        'per_minute' => max(0, $per_minute),
        'per_day' => max(0, $per_day),
    ];
}

/**
 * Per-user per-minute & per-day AI Chat Tool-Call / Cost Guard.
 * Returns true when allowed, or WP_Error (429) when either window is exhausted.
 */
function wppilot_chat_rate_limit_check(int $user_id = 0, bool $consume = true, ?int $now = null): bool|WP_Error
{
    if ($user_id <= 0 && function_exists('get_current_user_id')) {
        $user_id = get_current_user_id();
    }
    if ($user_id <= 0) {
        return new WP_Error('wppilot_chat_forbidden', __('Authentication required.', domain: 'wppilot'), ['status' => 403]);
    }

    $limits = wppilot_chat_rate_limits($user_id);
    if ($limits['per_minute'] <= 0 && $limits['per_day'] <= 0) {
        return true;
    }

    $now ??= time();
    $minute_bucket = (int) floor($now / 60);
    $day_bucket = gmdate('Y-m-d', $now);

    /** @var mixed $stored */
    $stored = function_exists('get_user_meta') ? get_user_meta($user_id, WPPILOT_CHAT_RATE_LIMIT_META, true) : [];
    $state = is_array($stored) ? $stored : [];

    $minute_count = ((int) ($state['minute_bucket'] ?? -1)) === $minute_bucket
        ? max(0, (int) ($state['minute_count'] ?? 0))
        : 0;
    $day_count = ((string) ($state['day_bucket'] ?? '')) === $day_bucket
        ? max(0, (int) ($state['day_count'] ?? 0))
        : 0;

    if ($limits['per_minute'] > 0 && $minute_count >= $limits['per_minute']) {
        $retry_after = 60 - ($now % 60);

        return new WP_Error(
            'wppilot_chat_rate_limited',
            sprintf(
                /* translators: 1: calls per minute limit, 2: seconds until reset */
                __('AI Chat tool-call rate limit reached (%1$d calls/minute). Wait %2$d seconds and retry.', domain: 'wppilot'),
                $limits['per_minute'],
                $retry_after,
            ),
            [
                'status' => 429,
                'window' => 'minute',
                'limit' => $limits['per_minute'],
                'used' => $minute_count,
                'retry_after' => $retry_after,
            ],
        );
    }

    if ($limits['per_day'] > 0 && $day_count >= $limits['per_day']) {
        $tomorrow = gmmktime(0, 0, 0, (int) gmdate('n', $now), (int) gmdate('j', $now) + 1, (int) gmdate('Y', $now));
        $retry_after = is_int($tomorrow) ? max(1, $tomorrow - $now) : 3600;

        return new WP_Error(
            'wppilot_chat_rate_limited',
            sprintf(
                /* translators: %d: daily tool-call limit */
                __('AI Chat daily tool-call limit reached (%d calls/day). It resets at midnight UTC.', domain: 'wppilot'),
                $limits['per_day'],
            ),
            [
                'status' => 429,
                'window' => 'day',
                'limit' => $limits['per_day'],
                'used' => $day_count,
                'retry_after' => $retry_after,
            ],
        );
    }

    if ($consume && function_exists('update_user_meta')) {
        update_user_meta($user_id, WPPILOT_CHAT_RATE_LIMIT_META, [
            'minute_bucket' => $minute_bucket,
            'minute_count' => $minute_count + 1,
            'day_bucket' => $day_bucket,
            'day_count' => $day_count + 1,
        ]);
    }

    return true;
}
