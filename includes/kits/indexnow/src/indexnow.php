<?php

// SPDX-FileCopyrightText: 2026 GoBuildWP <dev@gobuildwp.com>
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace GoBuildWP\Kits\IndexNow;

use WP_Error;
use WPPilot\Kits\Runtime;
use WPPilot\Kits\Runtime\Ledger;

if (!defined('ABSPATH')) {
    exit();
}

/**
 * IndexNow: tell Bing, Yandex, Naver, Seznam and the other IndexNow engines the moment a public
 * URL is published, changed, moved or removed (https://www.indexnow.org/documentation).
 *
 * Off by default. Enabling makes a key, served at /<key>.txt from parse_request, so no rewrite
 * rule or file is needed (OpenLiteSpeed hosts read no .htaccess). Saves only collect URLs; at the
 * end of the request they are handed to a WP-Cron event, which makes the one POST to
 * api.indexnow.org, so a slow or failing engine never holds up or breaks a save. A URL is sent at
 * most once per THROTTLE seconds. Non-production environments, sites discouraging search
 * engines, non-public post types, password-protected and noindex posts are never sent.
 */

/** Settings: enabled, key, post_types. Autoloaded: every front-end request checks the key path. */
const OPTION = 'gobuildwp_kit_indexnow';

/** The last pings and the per-URL throttle. Not autoloaded. */
const LOG_OPTION = 'gobuildwp_kit_indexnow_log';

const STRATEGY = 'kits/indexnow';

const CONFIGURE_ABILITY = 'gobuildwp/indexnow-configure';

/** The WP-Cron event that sends one batch. */
const SEND_HOOK = 'gobuildwp_kit_indexnow_send';

/** The shared endpoint; it forwards to every IndexNow engine. */
const ENDPOINT = 'https://api.indexnow.org/indexnow';

/** Seconds before the same URL is sent again. */
const THROTTLE = 600;

/** URLs per POST; the protocol allows 10,000. */
const BATCH = 500;

const LOG_ENTRIES = 20;

/** Most URLs remembered for the throttle. */
const RECENT_LIMIT = 1000;

/** Filter: (bool|null $noindex, int $post_id) — true or false overrides the SEO plugin check. */
const NOINDEX_FILTER = 'gobuildwp_kit_indexnow_is_noindex';

const PROBE_TIMEOUT = 5;

function register_hooks(): void
{
    add_action('parse_request', __NAMESPACE__ . '\\on_parse_request', 0);
    // After meta and terms are saved, so an SEO plugin's noindex set in the same save is seen.
    add_action('wp_after_insert_post', __NAMESPACE__ . '\\on_after_insert_post', 99, 4);
    add_action('before_delete_post', __NAMESPACE__ . '\\on_before_delete_post', 10, 2);
    add_action('shutdown', __NAMESPACE__ . '\\on_shutdown');
    add_action(SEND_HOOK, __NAMESPACE__ . '\\send', 10, 1);
}

function register(Ledger $ledger): void
{
    $ledger->register_strategy(STRATEGY, static fn(array $payload): array|WP_Error => restore($payload));
}

/**
 * @return array{enabled: bool, key: string, post_types: list<string>}
 */
function settings(): array
{
    /** @var mixed $raw */
    $raw = get_option(OPTION, null);
    return normalise(is_array($raw) ? $raw : []);
}

/**
 * @param array<string, mixed> $raw
 * @return array{enabled: bool, key: string, post_types: list<string>}
 */
function normalise(array $raw): array
{
    $key = is_string($raw['key'] ?? null) && valid_key($raw['key']) ? $raw['key'] : '';
    $types = [];
    foreach (is_array($raw['post_types'] ?? null) ? $raw['post_types'] : [] as $type) {
        if (is_string($type) && preg_match('/^[a-z0-9_-]{1,20}$/', $type) === 1 && !in_array($type, $types, true)) {
            $types[] = $type;
        }
    }
    return ['enabled' => ($raw['enabled'] ?? false) === true && $key !== '', 'key' => $key, 'post_types' => $types];
}

/** The protocol's key rule: 8 to 128 of a-z, A-Z, 0-9 and dashes. */
function valid_key(string $key): bool
{
    return preg_match('/^[a-zA-Z0-9-]{8,128}$/', $key) === 1;
}

function new_key(): string
{
    return bin2hex(random_bytes(16));
}

function key_url(string $key): string
{
    return home_url('/' . $key . '.txt');
}

/**
 * The post types whose URLs are sent: the stored list, or every public, viewable type except
 * attachments. Only types that exist and are viewable are ever returned.
 *
 * @param list<string> $stored
 * @return list<string>
 */
function effective_types(array $stored): array
{
    $candidates = $stored !== [] ? $stored : array_values(array_map('strval', get_post_types(['public' => true])));
    return array_values(array_filter(
        $candidates,
        static fn(string $type): bool => $type !== 'attachment' && post_type_exists($type) && is_post_type_viewable($type),
    ));
}

/**
 * Why nothing on this site is sent right now; empty when pings go out.
 *
 * @param array{enabled: bool, key: string, post_types: list<string>} $settings
 * @return list<array{code: string, message: string}>
 */
function site_reasons(array $settings): array
{
    $reasons = [];
    if (!$settings['enabled']) {
        $reasons[] = ['code' => 'disabled', 'message' => 'IndexNow is off.'];
    }
    $environment = wp_get_environment_type();
    if ($environment !== 'production') {
        $reasons[] = ['code' => 'not_production', 'message' => sprintf('WP_ENVIRONMENT_TYPE is "%s"; only a production site sends URLs, so staging and local copies never announce theirs.', $environment)];
    }
    if ((string) get_option('blog_public', '1') === '0') {
        $reasons[] = ['code' => 'search_discouraged', 'message' => 'Settings > Reading discourages search engines, so no URLs are sent.'];
    }
    return $reasons;
}

/**
 * Whether an SEO plugin marks this post noindex, read from where each one stores it.
 *
 * Per-post settings only; a post type or site-wide noindex inside the SEO plugin is not read.
 */
function is_noindex(int $post_id): bool
{
    /** @var mixed $forced */
    $forced = apply_filters(NOINDEX_FILTER, null, $post_id);
    if (is_bool($forced)) {
        return $forced;
    }
    $meta = static fn(string $key): mixed => get_post_meta($post_id, $key, true);
    if ((string) $meta('_yoast_wpseo_meta-robots-noindex') === '1') {
        return true;
    }
    $rank_math = $meta('rank_math_robots');
    if (is_array($rank_math) && in_array('noindex', $rank_math, true)) {
        return true;
    }
    if ((string) $meta('_seopress_robots_index') === 'yes') {
        return true;
    }
    if ((string) $meta('_genesis_noindex') === '1') {
        return true;
    }
    $slim = $meta('slim_seo');
    if (is_array($slim) && !empty($slim['noindex'])) {
        return true;
    }
    if ((string) $meta('_wds_meta-robots-noindex') === '1') {
        return true;
    }
    if (defined('AIOSEO_VERSION')) {
        global $wpdb;
        if (is_object($wpdb) && method_exists($wpdb, 'get_row')) {
            $table = $wpdb->prefix . 'aioseo_posts';
            // AIOSEO keeps robots in its own table; robots_default=1 means the per-post flags are ignored.
            $row = $wpdb->get_row($wpdb->prepare("SELECT robots_default, robots_noindex FROM {$table} WHERE post_id = %d", $post_id), ARRAY_A);
            if (is_array($row) && (string) ($row['robots_default'] ?? '1') === '0' && (string) ($row['robots_noindex'] ?? '0') === '1') {
                return true;
            }
        }
    }
    return false;
}

/**
 * Why this post's URL is not sent, or null when it may be.
 *
 * @param array{enabled: bool, key: string, post_types: list<string>} $settings
 */
function post_refusal(\WP_Post $post, array $settings): ?string
{
    if (!in_array($post->post_type, effective_types($settings['post_types']), true)) {
        return 'post_type';
    }
    if ((string) ($post->post_password ?? '') !== '') {
        return 'password';
    }
    if (is_noindex((int) $post->ID)) {
        return 'noindex';
    }
    return null;
}

/**
 * URLs collected during this request, sent at its end.
 *
 * @param list<string>|null $add
 * @return list<string>
 */
function queue(?array $add = null, bool $clear = false): array
{
    /** @var list<string> $urls */
    static $urls = [];
    if ($clear) {
        $urls = [];
    }
    foreach ($add ?? [] as $url) {
        if (!in_array($url, $urls, true)) {
            $urls[] = $url;
        }
    }
    return $urls;
}

/**
 * Which URLs one save changes: the post's URL when it is (still) published, and its old URL when
 * it was published and is no longer, or moved (a slug or parent change), so engines recrawl it
 * and find the 404, 410 or redirect there.
 *
 * @return list<string>
 */
function changed_urls(\WP_Post $post, ?\WP_Post $before, array $settings): array
{
    if ($post->post_type === 'revision' || (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE)) {
        return [];
    }
    $urls = [];
    $now_public = $post->post_status === 'publish';
    $new_url = '';
    if ($now_public && post_refusal($post, $settings) === null) {
        $link = get_permalink($post);
        $new_url = is_string($link) ? $link : '';
        if ($new_url !== '') {
            $urls[] = $new_url;
        }
    }
    if ($before instanceof \WP_Post && $before->post_status === 'publish' && post_refusal($before, $settings) !== 'post_type') {
        $old = get_permalink($before);
        if (is_string($old) && $old !== '' && (!$now_public || $old !== (string) get_permalink($post))) {
            $urls[] = $old;
        }
    }
    return array_values(array_unique($urls));
}

function on_after_insert_post(int $post_id, mixed $post, bool $update = false, mixed $before = null): void
{
    $settings = settings();
    if (!$post instanceof \WP_Post || site_reasons($settings) !== []) {
        return;
    }
    queue(changed_urls($post, $before instanceof \WP_Post ? $before : null, $settings));
}

function on_before_delete_post(int $post_id, mixed $post = null): void
{
    $settings = settings();
    if (!$post instanceof \WP_Post || $post->post_status !== 'publish' || site_reasons($settings) !== []) {
        return;
    }
    if (post_refusal($post, $settings) === 'post_type') {
        return;
    }
    $link = get_permalink($post);
    if (is_string($link) && $link !== '') {
        queue([$link]);
    }
}

/**
 * WordPress fires `shutdown` with an empty string as its argument, which flush_queue()'s
 * ?int $now refuses: hooking flush_queue() directly ended every request in a fatal error.
 */
function on_shutdown(): void
{
    flush_queue();
}

/**
 * End of request: drop URLs on another host or sent in the last THROTTLE seconds, and hand the
 * rest to WP-Cron in batches. Nothing here makes a network request.
 */
function flush_queue(?int $now = null): void
{
    $urls = queue();
    queue(null, true);
    if ($urls === []) {
        return;
    }
    $settings = settings();
    if (site_reasons($settings) !== []) {
        return;
    }
    $now ??= time();
    $host = strtolower((string) wp_parse_url(home_url('/'), PHP_URL_HOST));
    $log = read_log();
    $recent = array_filter($log['recent'], static fn(int $at): bool => $now - $at < THROTTLE);
    $send = [];
    foreach ($urls as $url) {
        if (strtolower((string) wp_parse_url($url, PHP_URL_HOST)) !== $host || isset($recent[$url])) {
            continue;
        }
        $send[] = $url;
        $recent[$url] = $now;
    }
    if ($send === []) {
        return;
    }
    if (count($recent) > RECENT_LIMIT) {
        arsort($recent);
        $recent = array_slice($recent, 0, RECENT_LIMIT, true);
    }
    $log['recent'] = $recent;
    foreach (array_chunk($send, BATCH) as $batch) {
        $scheduled = wp_schedule_single_event($now, SEND_HOOK, [$batch]);
        if ($scheduled === false || $scheduled instanceof WP_Error) {
            $log['entries'][] = entry($now, $batch, 'not_scheduled', 0, 'WP-Cron refused the event, so these URLs were not sent.');
        }
    }
    write_log($log);
}

/**
 * The WP-Cron event: one POST with the batch. The response is logged; nothing is retried, since
 * engines also find changes by crawling.
 *
 * @param mixed $urls
 */
function send(mixed $urls): void
{
    $settings = settings();
    $urls = is_array($urls) ? array_values(array_filter($urls, 'is_string')) : [];
    $log = read_log();
    $now = time();
    if ($urls === []) {
        return;
    }
    if (site_reasons($settings) !== []) {
        $log['entries'][] = entry($now, $urls, 'skipped', 0, 'IndexNow was switched off, or the site stopped being a public production site, before the batch was sent.');
        write_log($log);
        return;
    }
    $response = wp_safe_remote_post(ENDPOINT, [
        'timeout' => 15,
        'redirection' => 0,
        'headers' => ['Content-Type' => 'application/json; charset=utf-8'],
        'body' => (string) wp_json_encode(payload($settings['key'], $urls)),
    ]);
    if ($response instanceof WP_Error) {
        $log['entries'][] = entry($now, $urls, 'error', 0, $response->get_error_message());
    } else {
        $code = (int) wp_remote_retrieve_response_code($response);
        $log['entries'][] = entry($now, $urls, in_array($code, [200, 202], true) ? 'sent' : 'rejected', $code, response_meaning($code));
    }
    write_log($log);
}

/**
 * @param list<string> $urls
 * @return array{host: string, key: string, keyLocation: string, urlList: list<string>}
 */
function payload(string $key, array $urls): array
{
    return [
        'host' => strtolower((string) wp_parse_url(home_url('/'), PHP_URL_HOST)),
        'key' => $key,
        'keyLocation' => key_url($key),
        'urlList' => array_values($urls),
    ];
}

/** What an IndexNow response code means, from the protocol documentation. */
function response_meaning(int $code): string
{
    return match ($code) {
        200 => 'OK: the URLs were received.',
        202 => 'Accepted: the URLs were received; the key is still being validated.',
        400 => 'Bad request: the format was invalid.',
        403 => 'Forbidden: the key was not valid (the key file was not found or did not match).',
        422 => 'Unprocessable: the URLs do not belong to the host, or the key does not match the protocol.',
        429 => 'Too many requests: the engine sees this as possible spam.',
        default => sprintf('Unexpected HTTP %d.', $code),
    };
}

/**
 * @param list<string> $urls
 * @return array{time: int, time_iso: string, status: string, http_status: int, message: string, count: int, urls: list<string>}
 */
function entry(int $time, array $urls, string $status, int $code, string $message): array
{
    return [
        'time' => $time,
        'time_iso' => gmdate('Y-m-d\TH:i:s\Z', $time),
        'status' => $status,
        'http_status' => $code,
        'message' => $message,
        'count' => count($urls),
        'urls' => array_slice(array_values($urls), 0, 5),
    ];
}

/**
 * @return array{entries: list<array<string, mixed>>, recent: array<string, int>}
 */
function read_log(): array
{
    /** @var mixed $raw */
    $raw = get_option(LOG_OPTION, []);
    $raw = is_array($raw) ? $raw : [];
    $entries = array_values(array_filter(is_array($raw['entries'] ?? null) ? $raw['entries'] : [], 'is_array'));
    $recent = [];
    foreach (is_array($raw['recent'] ?? null) ? $raw['recent'] : [] as $url => $at) {
        if (is_string($url) && is_int($at)) {
            $recent[$url] = $at;
        }
    }
    return ['entries' => $entries, 'recent' => $recent];
}

/** @param array{entries: list<array<string, mixed>>, recent: array<string, int>} $log */
function write_log(array $log): void
{
    $log['entries'] = array_slice($log['entries'], -LOG_ENTRIES);
    update_option(LOG_OPTION, $log, false);
}

/**
 * Whether this request is for the key file at the site's root (home_url, so a site in a
 * sub-folder answers at /sub/<key>.txt).
 */
function key_response(string $request_uri): ?string
{
    $settings = settings();
    if (!$settings['enabled']) {
        return null;
    }
    $path = (string) parse_url($request_uri, PHP_URL_PATH);
    $home = (string) parse_url((string) home_url('/'), PHP_URL_PATH);
    return $path === rtrim($home, '/') . '/' . $settings['key'] . '.txt' ? $settings['key'] : null;
}

function on_parse_request(): void
{
    $uri = isset($_SERVER['REQUEST_URI']) && is_string($_SERVER['REQUEST_URI']) ? $_SERVER['REQUEST_URI'] : '';
    $body = key_response($uri);
    if ($body === null) {
        return;
    }
    if (!headers_sent()) {
        status_header(200);
        header('Content-Type: text/plain; charset=utf-8');
        header('Cache-Control: public, max-age=86400');
        header('X-Robots-Tag: noindex');
    }
    echo $body; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a key of [a-zA-Z0-9-] only.
    exit();
}

/**
 * gobuildwp/indexnow-status.
 *
 * @return array<string, mixed>
 */
function status(): array
{
    $settings = settings();
    $log = read_log();
    $reasons = site_reasons($settings);
    $notes = [];
    if (defined('DISABLE_WP_CRON') && DISABLE_WP_CRON) {
        $notes[] = 'DISABLE_WP_CRON is set: batches go out when the server\'s own cron runs wp-cron.php. If nothing runs it, nothing is sent.';
    }
    $notes[] = 'Google does not use IndexNow; it finds changes through its own crawling and the XML sitemap.';
    return [
        'enabled' => $settings['enabled'],
        'pinging' => $reasons === [],
        'reasons' => $reasons,
        'key' => $settings['key'] !== '' ? $settings['key'] : null,
        'key_url' => $settings['key'] !== '' ? key_url($settings['key']) : null,
        'post_types' => effective_types($settings['post_types']),
        'post_types_setting' => $settings['post_types'] === [] ? 'all public types' : $settings['post_types'],
        'environment' => wp_get_environment_type(),
        'throttle_seconds' => THROTTLE,
        'urls_in_throttle' => count(array_filter($log['recent'], static fn(int $at): bool => time() - $at < THROTTLE)),
        'last_pings' => array_reverse($log['entries']),
        'notes' => $notes,
    ];
}

/**
 * Fetch the key file the way the engines will.
 *
 * @return array{checked: bool, served: bool|null, status?: int, error?: string}
 */
function probe_key(string $key): array
{
    $response = wp_remote_get(key_url($key), ['timeout' => PROBE_TIMEOUT, 'redirection' => 0]);
    if ($response instanceof WP_Error) {
        return ['checked' => false, 'served' => null, 'error' => $response->get_error_message()];
    }
    $code = (int) wp_remote_retrieve_response_code($response);
    return ['checked' => true, 'served' => $code === 200 && trim((string) wp_remote_retrieve_body($response)) === $key, 'status' => $code];
}

/**
 * gobuildwp/indexnow-configure: switch on or off, choose post types, or make a new key.
 *
 * @param array<string, mixed> $input
 * @return array<string, mixed>|WP_Error
 */
function configure(array $input): array|WP_Error
{
    if (!is_bool($input['enabled'] ?? null)) {
        return new WP_Error('kit_indexnow_bad_input', 'enabled is required: true to send URLs to IndexNow, false to stop.', ['status' => 400]);
    }
    /** @var mixed $before_raw */
    $before_raw = get_option(OPTION, null);
    $before = settings();
    $stored = is_array($before_raw) ? $before_raw : [];
    $types = $before['post_types'];
    if (array_key_exists('post_types', $input)) {
        if (!is_array($input['post_types'])) {
            return new WP_Error('kit_indexnow_bad_input', 'post_types must be a list of post type names; [] means every public type.', ['status' => 400]);
        }
        $types = array_values(array_unique(array_map('strval', $input['post_types'])));
        $unknown = array_values(array_filter($types, static fn(string $type): bool => !post_type_exists($type) || !is_post_type_viewable($type) || $type === 'attachment'));
        if ($unknown !== []) {
            return new WP_Error('kit_indexnow_bad_post_type', sprintf('Not a public post type here: %s.', implode(', ', $unknown)), ['status' => 400]);
        }
    }
    $key = is_string($stored['key'] ?? null) && valid_key($stored['key']) ? $stored['key'] : '';
    if ($input['enabled'] && ($key === '' || ($input['regenerate_key'] ?? false) === true)) {
        $key = new_key();
    }
    $after = normalise(['enabled' => $input['enabled'], 'key' => $key, 'post_types' => $types]);
    if ($after === $before) {
        return ['changed' => false, 'change_id' => null] + status();
    }

    update_option(OPTION, $after, true);
    if (settings() !== $after) {
        return new WP_Error('kit_indexnow_not_saved', 'The setting did not save; nothing changed.', ['status' => 500]);
    }
    $warnings = [];
    if ($after['enabled']) {
        $probe = probe_key($after['key']);
        if ($probe['served'] === false) {
            restore(['type' => STRATEGY, 'existed' => $before_raw !== null, 'value' => $before_raw]);
            return new WP_Error(
                'kit_indexnow_key_not_served',
                sprintf('The key file %s answered HTTP %d instead of the key, so every engine would refuse the pings (403). Nothing was changed. A page cache, CDN or server rule is probably answering that path; exclude *.txt at the site root from it and try again.', key_url($after['key']), (int) ($probe['status'] ?? 0)),
                ['status' => 409, 'probe' => $probe],
            );
        }
        if ($probe['served'] === null) {
            $warnings[] = sprintf('Could not fetch %s from the server itself (%s), so the key file is unverified. Open it in a browser: it must show the key and nothing else.', key_url($after['key']), (string) ($probe['error'] ?? 'no response'));
        }
    }

    $recorded = Runtime\host()->ledger()->record_items(CONFIGURE_ABILITY, [[
        'input' => array_intersect_key($input, array_flip(['enabled', 'post_types', 'regenerate_key'])),
        'before' => ['type' => STRATEGY, 'existed' => $before_raw !== null, 'value' => $before_raw],
        'result' => ['enabled' => $after['enabled'], 'post_types' => $after['post_types']],
        'item' => ['option' => OPTION],
    ]]);
    $status = status();
    foreach ($status['reasons'] as $reason) {
        if ($reason['code'] !== 'disabled') {
            $warnings[] = 'Saved, but nothing is sent yet: ' . $reason['message'];
        }
    }
    return ['changed' => true, 'change_id' => $recorded['change_ids'][0] ?? null, 'warnings' => $warnings] + $status;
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
    if (($snapshot['type'] ?? '') !== STRATEGY || !array_key_exists('existed', $snapshot)) {
        return new WP_Error('kit_rollback_bad_snapshot', 'The change record does not hold the IndexNow setting.');
    }
    if ($snapshot['existed'] === true) {
        update_option(OPTION, $snapshot['value'] ?? null, true);
        $verified = get_option(OPTION, null) == ($snapshot['value'] ?? null);
    } else {
        delete_option(OPTION);
        $verified = get_option(OPTION, null) === null;
    }
    return ['option' => OPTION, 'enabled' => settings()['enabled'], 'verified' => $verified];
}
