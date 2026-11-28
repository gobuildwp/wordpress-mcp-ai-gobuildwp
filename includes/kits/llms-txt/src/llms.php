<?php

// SPDX-FileCopyrightText: 2026 GoBuildWP <dev@gobuildwp.com>
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace GoBuildWP\Kits\LlmsTxt;

use WP_Error;
use WPPilot\Kits\Runtime;
use WPPilot\Kits\Runtime\Ledger;

if (!defined('ABSPATH')) {
    exit();
}

/** The settings, and whether the site serves them. Never autoloaded: only /llms.txt reads it. */
const OPTION = 'gobuildwp_kit_llms_txt';
const STRATEGY = 'kits/llms-txt';

/**
 * A request carrying this query argument is not answered by this kit, so the status check can
 * see what else answers /llms.txt while the kit is on.
 */
const PROBE_PARAM = 'gobuildwp_kit_llms_probe';

const SECTIONS = ['pages', 'posts', 'products'];
const DEFAULT_LIMIT = 10;
const MAX_LIMIT = 50;
const MAX_SUMMARY = 500;
const MAX_DETAILS = 2000;
const PROBE_TIMEOUT = 3;

/**
 * SEO plugins, by the version constant each defines. Several can serve an llms.txt of their own;
 * which do, and where they keep that switch, is not read here — the status check fetches
 * /llms.txt to see whether anything answers. The names are what a refusal tells the person.
 */
const SEO_PLUGINS = [
    'WPSEO_VERSION' => 'Yoast SEO',
    'RANK_MATH_VERSION' => 'Rank Math',
    'AIOSEO_VERSION' => 'All in One SEO',
    'SEOPRESS_VERSION' => 'SEOPress',
    'THE_SEO_FRAMEWORK_VERSION' => 'The SEO Framework',
    'SLIM_SEO_VER' => 'Slim SEO',
    'SMARTCRAWL_VERSION' => 'SmartCrawl',
];

function register_hooks(): void
{
    // parse_request: after WordPress has read the URL, before it queries posts or picks a
    // template, so nothing about the theme runs for this plain-text response.
    add_action('parse_request', __NAMESPACE__ . '\\on_parse_request', 0);
}

function register(Ledger $ledger): void
{
    $ledger->register_strategy(STRATEGY, static fn(array $payload): array|WP_Error => restore($payload));
}

/**
 * The stored settings, with defaults.
 *
 * @return array{enabled: bool, summary: string, details: string, sections: list<string>, limit: int}
 */
function settings(): array
{
    /** @var mixed $raw */
    $raw = get_option(OPTION, null);
    $raw = is_array($raw) ? $raw : [];
    return normalise($raw);
}

/**
 * @param array<string, mixed> $raw
 * @return array{enabled: bool, summary: string, details: string, sections: list<string>, limit: int}
 */
function normalise(array $raw): array
{
    $sections = SECTIONS;
    if (is_array($raw['sections'] ?? null)) {
        // The caller's order, known names only, each once.
        $sections = array_values(array_unique(array_filter(
            $raw['sections'],
            static fn(mixed $section): bool => is_string($section) && in_array($section, SECTIONS, true),
        )));
    }
    $limit = is_int($raw['limit'] ?? null) ? $raw['limit'] : DEFAULT_LIMIT;
    return [
        'enabled' => ($raw['enabled'] ?? false) === true,
        'summary' => is_string($raw['summary'] ?? null) ? one_line($raw['summary'], MAX_SUMMARY) : '',
        'details' => is_string($raw['details'] ?? null) ? plain_text($raw['details'], MAX_DETAILS) : '',
        'sections' => $sections,
        'limit' => max(1, min(MAX_LIMIT, $limit)),
    ];
}

/**
 * The file, in the llmstxt.org format: an H1 with the site's name, a blockquote summary, optional
 * free text, then one H2 section per kind of content, each a list of `- [Title](url): note`.
 *
 * @param array{enabled: bool, summary: string, details: string, sections: list<string>, limit: int} $settings
 * @return array{content: string, counts: array<string, int>}
 */
function generate(array $settings): array
{
    $name = one_line((string) get_bloginfo('name'), 200);
    $summary = $settings['summary'] !== '' ? $settings['summary'] : one_line((string) get_bloginfo('description'), MAX_SUMMARY);

    $lines = ['# ' . ($name !== '' ? $name : one_line((string) home_url('/'), 200)), ''];
    if ($summary !== '') {
        $lines[] = '> ' . $summary;
        $lines[] = '';
    }
    if ($settings['details'] !== '') {
        $lines[] = $settings['details'];
        $lines[] = '';
    }

    $counts = [];
    foreach ($settings['sections'] as $section) {
        $links = section_links($section, $settings['limit']);
        $counts[$section] = count($links);
        if ($links === []) {
            continue;
        }
        $lines[] = '## ' . section_title($section);
        $lines[] = '';
        foreach ($links as $link) {
            $lines[] = '- [' . link_text($link['title']) . '](' . link_url($link['url']) . ')' . ($link['note'] !== '' ? ': ' . $link['note'] : '');
        }
        $lines[] = '';
    }

    return ['content' => rtrim(implode("\n", $lines)) . "\n", 'counts' => $counts];
}

function section_title(string $section): string
{
    return match ($section) {
        'pages' => 'Pages',
        'posts' => 'Posts',
        default => 'Products',
    };
}

/**
 * Published, public, password-free content of one kind.
 *
 * @return list<array{title: string, url: string, note: string}>
 */
function section_links(string $section, int $limit): array
{
    $type = match ($section) {
        'pages' => 'page',
        'posts' => 'post',
        default => 'product',
    };
    if ($type === 'product' && !post_type_exists('product')) {
        return [];
    }
    $args = [
        'post_type' => $type,
        'post_status' => 'publish',
        'posts_per_page' => $limit,
        'has_password' => false,
        'orderby' => $type === 'page' ? ['menu_order' => 'ASC', 'title' => 'ASC'] : 'date',
        'order' => $type === 'page' ? 'ASC' : 'DESC',
    ];
    $links = [];
    foreach (get_posts($args) as $post) {
        if (!$post instanceof \WP_Post || ($post->post_password ?? '') !== '') {
            continue;
        }
        $url = (string) get_permalink($post);
        $title = one_line((string) $post->post_title, 200);
        if ($url === '' || $title === '') {
            continue;
        }
        $links[] = ['title' => $title, 'url' => $url, 'note' => note($post)];
    }
    return $links;
}

/** The post's excerpt, or the start of its text: one line, at most about 25 words. */
function note(\WP_Post $post): string
{
    $text = (string) ($post->post_excerpt ?? '');
    if (trim($text) === '') {
        $text = (string) ($post->post_content ?? '');
        if (function_exists('strip_shortcodes')) {
            $text = strip_shortcodes($text);
        }
        // Block comments and markup go first, or their attributes would read as words.
        $text = (string) preg_replace('/<!--.*?-->/s', ' ', $text);
    }
    $text = one_line($text, 1000);
    $words = preg_split('/\s+/', $text, -1, PREG_SPLIT_NO_EMPTY) ?: [];
    if (count($words) > 25) {
        $text = implode(' ', array_slice($words, 0, 25)) . '…';
    }
    return $text;
}

/** Plain text on one line: no tags, entities decoded, whitespace collapsed, cut to $max. */
function one_line(string $text, int $max): string
{
    $text = html_entity_decode(wp_strip_all_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $text = trim((string) preg_replace('/\s+/u', ' ', $text));
    return mb_substr($text, 0, $max);
}

/** Plain text that may keep paragraph breaks, for the free-text block under the summary. */
function plain_text(string $text, int $max): string
{
    $text = html_entity_decode(wp_strip_all_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $paragraphs = preg_split('/\R\s*\R/u', $text) ?: [];
    $paragraphs = array_values(array_filter(array_map(
        static fn(string $paragraph): string => trim((string) preg_replace('/\s+/u', ' ', $paragraph)),
        $paragraphs,
    ), static fn(string $paragraph): bool => $paragraph !== ''));
    // A line starting with # or > would turn into a heading or quote of the file's structure.
    $paragraphs = array_map(static fn(string $paragraph): string => ltrim($paragraph, '#> '), $paragraphs);
    return mb_substr(implode("\n\n", $paragraphs), 0, $max);
}

function link_text(string $title): string
{
    return str_replace(['\\', '[', ']'], ['\\\\', '\\[', '\\]'], $title);
}

function link_url(string $url): string
{
    return str_replace([' ', '(', ')'], ['%20', '%28', '%29'], esc_url_raw($url));
}

/** Where a file named llms.txt would be served from before WordPress runs, if one exists. */
function physical_file(): string
{
    $candidates = [rtrim(ABSPATH, '/\\') . '/llms.txt'];
    if (function_exists('get_home_path')) {
        $candidates[] = rtrim((string) get_home_path(), '/\\') . '/llms.txt';
    }
    foreach (array_unique($candidates) as $path) {
        if (is_file($path)) {
            return $path;
        }
    }
    return '';
}

/** @return list<string> The SEO plugins running on this site, by name. */
function active_seo_plugins(): array
{
    $active = [];
    foreach (SEO_PLUGINS as $constant => $name) {
        if (defined($constant)) {
            $active[] = $name;
        }
    }
    return $active;
}

/**
 * Fetch this site's own /llms.txt the way a crawler would, with this kit stepping aside.
 *
 * @return array{checked: bool, serving: bool|null, status?: int, content_type?: string, first_line?: string, error?: string}
 */
function probe(): array
{
    $url = (string) home_url('/llms.txt');
    $url .= (str_contains($url, '?') ? '&' : '?') . PROBE_PARAM . '=1';
    $response = wp_remote_get($url, ['timeout' => PROBE_TIMEOUT, 'redirection' => 0, 'headers' => ['Accept' => 'text/plain, text/markdown, */*']]);
    if ($response instanceof WP_Error) {
        return ['checked' => false, 'serving' => null, 'error' => $response->get_error_message()];
    }
    $status = (int) wp_remote_retrieve_response_code($response);
    $type = strtolower((string) wp_remote_retrieve_header($response, 'content-type'));
    $body = (string) wp_remote_retrieve_body($response);
    $first = one_line((string) strtok($body, "\n"), 200);
    // Anything other than a successful text response — a 404, a redirect, a theme page — is not
    // an llms.txt someone else serves.
    $serving = $status === 200 && (str_starts_with($type, 'text/plain') || str_starts_with($type, 'text/markdown'));
    return ['checked' => true, 'serving' => $serving, 'status' => $status, 'content_type' => $type, 'first_line' => $first];
}

/**
 * What answers /llms.txt now, and why, without changing anything.
 *
 * @return array<string, mixed>
 */
function status(): array
{
    $settings = settings();
    $file = physical_file();
    $probe = $file === '' ? probe() : ['checked' => false, 'serving' => null, 'error' => 'Not fetched: a file is served first.'];
    $served_by = match (true) {
        $file !== '' => 'file',
        $probe['serving'] === true => 'other',
        $settings['enabled'] => 'this-kit',
        $probe['checked'] => 'none',
        default => 'unknown',
    };
    return [
        'url' => home_url('/llms.txt'),
        'enabled' => $settings['enabled'],
        'served_by' => $served_by,
        'physical_file' => $file !== '' ? $file : null,
        'seo_plugins' => active_seo_plugins(),
        'other_source' => $probe,
        'settings' => $settings,
        'advice' => advice($served_by, $settings['enabled']),
    ];
}

function advice(string $served_by, bool $enabled): string
{
    return match ($served_by) {
        'file' => 'A file named llms.txt is served before WordPress runs. Edit that file; this kit never overwrites it.',
        'other' => $enabled
            ? 'Another plugin also answers /llms.txt. Switch one of them off: call set-llms-txt with enabled false, or turn off the other plugin\'s llms.txt setting.'
            : 'Another plugin already serves /llms.txt. Use that plugin\'s llms.txt setting.',
        'this-kit' => 'This kit serves /llms.txt.',
        'none' => 'Nothing serves /llms.txt. Preview it, then enable it.',
        default => 'Could not fetch /llms.txt to see what serves it.',
    };
}

/**
 * Switch the file on or off, or change what it lists.
 *
 * @param array<string, mixed> $input
 * @return array<string, mixed>|WP_Error
 */
function set(array $input): array|WP_Error
{
    if (!is_bool($input['enabled'] ?? null)) {
        return new WP_Error('kit_llms_txt_bad_input', 'enabled is required: true to serve /llms.txt, false to stop.', ['status' => 400]);
    }
    $enable = $input['enabled'];

    /** @var mixed $before_raw */
    $before_raw = get_option(OPTION, null);
    $before = settings();
    $after = normalise(array_merge($before, array_intersect_key($input, array_flip(['summary', 'details', 'sections', 'limit'])), ['enabled' => $enable]));

    if ($enable) {
        $conflict = conflict();
        if ($conflict instanceof WP_Error) {
            return $conflict;
        }
    }
    if ($after === $before) {
        return ['changed' => false, 'change_id' => null] + view($after);
    }

    update_option(OPTION, $after, false);
    if (settings() !== $after) {
        return new WP_Error('kit_llms_txt_not_saved', 'The setting did not save; nothing changed.', ['status' => 500]);
    }

    $recorded = Runtime\host()->ledger()->record_items('gobuildwp/set-llms-txt', [[
        'input' => array_intersect_key($input, array_flip(['enabled', 'summary', 'details', 'sections', 'limit'])),
        'before' => ['type' => STRATEGY, 'existed' => $before_raw !== null, 'value' => $before_raw],
        'result' => ['enabled' => $after['enabled']],
        'item' => ['option' => OPTION],
    ]]);

    return ['changed' => true, 'change_id' => $recorded['change_ids'][0] ?? null] + view($after);
}

/**
 * Why this kit must not serve /llms.txt, if something else already does or might.
 */
function conflict(): ?WP_Error
{
    $file = physical_file();
    if ($file !== '') {
        return new WP_Error(
            'kit_llms_txt_file_exists',
            sprintf('A file already exists at %s and is served instead of anything WordPress generates. This kit never overwrites it: edit or remove that file instead.', $file),
            ['status' => 409, 'physical_file' => $file],
        );
    }
    $plugins = active_seo_plugins();
    $named = $plugins !== [] ? implode(', ', $plugins) : 'another plugin';
    $probe = probe();
    if ($probe['serving'] === true) {
        return new WP_Error(
            'kit_llms_txt_served_elsewhere',
            sprintf('/llms.txt is already served (probably by %s). A second llms.txt would compete with it: use that plugin\'s llms.txt setting instead.', $named),
            ['status' => 409, 'seo_plugins' => $plugins, 'other_source' => $probe],
        );
    }
    if ($probe['checked'] !== true && $plugins !== []) {
        return new WP_Error(
            'kit_llms_txt_unverified',
            sprintf('Could not fetch /llms.txt to check whether %1$s already serves one (%2$s). Check %1$s\'s llms.txt setting and use it if it has one; this kit does not add a second.', $named, (string) ($probe['error'] ?? 'no response')),
            ['status' => 409, 'seo_plugins' => $plugins, 'other_source' => $probe],
        );
    }
    return null;
}

/**
 * @param array{enabled: bool, summary: string, details: string, sections: list<string>, limit: int} $settings
 * @return array<string, mixed>
 */
function view(array $settings): array
{
    return ['enabled' => $settings['enabled'], 'url' => home_url('/llms.txt'), 'settings' => $settings];
}

/**
 * @param array<string, mixed> $input Settings to try instead of the stored ones.
 * @return array<string, mixed>
 */
function preview(array $input): array
{
    $settings = normalise(array_merge(settings(), array_intersect_key($input, array_flip(['summary', 'details', 'sections', 'limit']))));
    $generated = generate($settings);
    return [
        'url' => home_url('/llms.txt'),
        'enabled' => settings()['enabled'],
        'content' => $generated['content'],
        'counts' => $generated['counts'],
        'bytes' => strlen($generated['content']),
    ];
}

/**
 * Put the settings back as they were before a change, then re-read them.
 *
 * @param array<string, mixed> $payload A ledger rollback payload; the snapshot is under `snapshot`.
 * @return array<string, mixed>|WP_Error
 */
function restore(array $payload): array|WP_Error
{
    $snapshot = is_array($payload['snapshot'] ?? null) ? $payload['snapshot'] : $payload;
    if (!array_key_exists('existed', $snapshot)) {
        return new WP_Error('kit_rollback_bad_snapshot', 'The change record does not hold the llms.txt setting.');
    }
    if ($snapshot['existed'] === true) {
        update_option(OPTION, $snapshot['value'] ?? null, false);
        $verified = get_option(OPTION, null) == ($snapshot['value'] ?? null);
    } else {
        delete_option(OPTION);
        $verified = get_option(OPTION, null) === null;
    }
    return ['option' => OPTION, 'enabled' => settings()['enabled'], 'verified' => $verified];
}

/**
 * Whether this request is for /llms.txt at the site's root (home_url, so a site in a sub-folder
 * answers at /sub/llms.txt).
 */
function is_llms_request(string $request_uri): bool
{
    $path = (string) parse_url($request_uri, PHP_URL_PATH);
    $home = (string) parse_url((string) home_url('/'), PHP_URL_PATH);
    return $path === rtrim($home, '/') . '/llms.txt';
}

/**
 * The body to send for this request, or null to let WordPress carry on.
 *
 * @param array<string, mixed> $query The request's query arguments.
 */
function response_for(string $request_uri, array $query): ?string
{
    if (!is_llms_request($request_uri) || array_key_exists(PROBE_PARAM, $query)) {
        return null;
    }
    $settings = settings();
    if (!$settings['enabled']) {
        return null;
    }
    return generate($settings)['content'];
}

function on_parse_request(): void
{
    $uri = isset($_SERVER['REQUEST_URI']) && is_string($_SERVER['REQUEST_URI']) ? $_SERVER['REQUEST_URI'] : '';
    $body = response_for($uri, $_GET);
    if ($body === null) {
        return;
    }
    if (!headers_sent()) {
        status_header(200);
        header('Content-Type: text/plain; charset=utf-8');
        header('Cache-Control: public, max-age=3600');
    }
    $method = isset($_SERVER['REQUEST_METHOD']) && is_string($_SERVER['REQUEST_METHOD']) ? strtoupper($_SERVER['REQUEST_METHOD']) : 'GET';
    if ($method !== 'HEAD') {
        echo $body; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- text/plain built from escaped parts.
    }
    exit();
}
