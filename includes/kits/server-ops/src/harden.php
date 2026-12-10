<?php

// SPDX-FileCopyrightText: 2026 GoBuildWP <dev@gobuildwp.com>
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace WPPilot\Kits\ServerOps;

use WP_Error;
use WPPilot\Kits\Runtime;
use WPPilot\Kits\Runtime\Ledger;

if (!defined('ABSPATH')) {
    exit();
}

const HARDEN_OPTION = 'wppilot_kit_server_ops_harden';
const HARDEN_STRATEGY = 'kits/server-ops-harden';

/**
 * @return array{disable_xmlrpc: bool, hide_wp_version: bool, block_user_enumeration: bool, version_token: string}
 */
function hardening_settings(): array
{
    $stored = get_option(HARDEN_OPTION, []);
    $stored = is_array($stored) ? $stored : [];

    return [
        'disable_xmlrpc' => ($stored['disable_xmlrpc'] ?? false) === true,
        'hide_wp_version' => ($stored['hide_wp_version'] ?? false) === true,
        'block_user_enumeration' => ($stored['block_user_enumeration'] ?? false) === true,
        'version_token' => is_string($stored['version_token'] ?? null) ? $stored['version_token'] : '',
    ];
}

/**
 * Deterministic per-site cache-busting token for asset ?ver= replacement that hides the WP version.
 */
function ensure_version_token(array $settings): string
{
    if (is_string($settings['version_token'] ?? null) && $settings['version_token'] !== '') {
        return $settings['version_token'];
    }

    try {
        return bin2hex(random_bytes(8));
    } catch (\Throwable) {
        return substr(hash('sha256', (string) microtime(true) . home_url('/')), 0, 16);
    }
}

/**
 * Compute the masked asset version string for a site token and WP version.
 */
function masked_wp_version(string $wp_version, string $site_token): string
{
    if ($site_token === '') {
        $site_token = 'site';
    }
    return substr(hash_hmac('sha256', $wp_version, $site_token), 0, 8);
}

/**
 * Filter script/style src to replace ?ver=<wp_version> with the per-site cache-busting token.
 */
function filter_asset_version_src(string $src, ?string $wp_version = null): string
{
    $settings = hardening_settings();
    if (!$settings['hide_wp_version'] || $src === '') {
        return $src;
    }

    $version = $wp_version ?? (string) get_bloginfo('version');
    if ($version === '') {
        return $src;
    }

    $query = wp_parse_url($src, PHP_URL_QUERY);
    if (!is_string($query) || $query === '') {
        return $src;
    }

    $params = [];
    parse_str($query, $params);
    if (($params['ver'] ?? null) !== $version) {
        return $src;
    }

    $replacement = masked_wp_version($version, $settings['version_token']);
    if (function_exists('add_query_arg')) {
        return add_query_arg('ver', $replacement, $src);
    }

    $params['ver'] = $replacement;
    $q_start = strpos($src, '?');
    $base = $q_start !== false ? substr($src, 0, $q_start) : $src;
    $frag_pos = strpos($src, '#');
    $fragment = $frag_pos !== false ? substr($src, $frag_pos) : '';

    return $base . '?' . http_build_query($params, '', '&', PHP_QUERY_RFC3986) . $fragment;
}

/**
 * Whether the current request looks like ?author=N enumeration on the front end.
 */
function is_author_enum_request(bool $is_admin, array $get): bool
{
    if ($is_admin || !isset($get['author'])) {
        return false;
    }
    $val = is_string($get['author']) ? trim($get['author']) : '';
    return $val !== '' && preg_match('/^\d+$/', $val) === 1;
}

/**
 * Block ?author=N enumeration on front-end requests.
 */
function maybe_block_author_enumeration(): void
{
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Public query-var check to block user enumeration.
    if (is_author_enum_request(is_admin(), $_GET)) {
        wp_die(
            esc_html__('User enumeration is disabled on this site.', domain: 'wppilot'),
            esc_html__('Forbidden', domain: 'wppilot'),
            ['response' => 403],
        );
    }
}

/**
 * Block unauthenticated requests to /wp/v2/users REST endpoints.
 *
 * @param mixed $result
 * @param mixed $server
 * @param mixed $request
 * @return mixed
 */
function filter_rest_user_enumeration(mixed $result, mixed $server, mixed $request): mixed
{
    if ($result !== null) {
        return $result;
    }
    if (!is_object($request) || !method_exists($request, 'get_route')) {
        return $result;
    }
    $route = (string) $request->get_route();
    if (preg_match('#^/wp/v2/users(?:/|$)#', $route) !== 1) {
        return $result;
    }
    if (is_user_logged_in() && current_user_can('list_users')) {
        return $result;
    }

    return new WP_Error(
        'rest_user_enumeration_blocked',
        __('REST user listing is restricted to authenticated users.', domain: 'wppilot'),
        ['status' => 403],
    );
}

/**
 * Register live hardening hooks according to persisted settings.
 */
function install_hardening_hooks(): void
{
    static $installed = false;
    if ($installed) {
        return;
    }
    $installed = true;

    $settings = hardening_settings();
    if ($settings['disable_xmlrpc']) {
        add_filter('xmlrpc_enabled', '__return_false');
        add_filter('wp_headers', static function (array $headers): array {
            unset($headers['X-Pingback']);
            return $headers;
        });
        remove_action('wp_head', 'rsd_link');
    }

    if ($settings['hide_wp_version']) {
        remove_action('wp_head', 'wp_generator');
        add_filter('the_generator', '__return_empty_string');
        add_filter('style_loader_src', __NAMESPACE__ . '\\filter_asset_version_src', 999);
        add_filter('script_loader_src', __NAMESPACE__ . '\\filter_asset_version_src', 999);
    }

    if ($settings['block_user_enumeration']) {
        add_action('template_redirect', __NAMESPACE__ . '\\maybe_block_author_enumeration', 0);
        add_filter('rest_pre_dispatch', __NAMESPACE__ . '\\filter_rest_user_enumeration', 10, 3);
        add_filter('wp_sitemaps_add_provider', static fn($provider, $name) => $name === 'users' ? false : $provider, 10, 2);
    }
}

/**
 * Register ledger capture & verified undo strategy for wppilot/harden-site.
 */
function register_hardening_ledger(Ledger $ledger): void
{
    $ledger->register_strategy(
        HARDEN_STRATEGY,
        static fn(array $payload): array|WP_Error => restore_hardening($payload),
    );

    $ledger->capture_for('wppilot/harden-site', static function (array $input): ?array {
        $action = is_string($input['action'] ?? null) ? $input['action'] : '';
        $has_toggles = isset($input['disable_xmlrpc']) || isset($input['hide_wp_version']) || isset($input['block_user_enumeration']);
        if ($action === 'status' || ($action === '' && !$has_toggles) || ($input['dry_run'] ?? false) === true) {
            return null;
        }

        $raw = get_option(HARDEN_OPTION, null);
        return [
            'type' => HARDEN_STRATEGY,
            'existed' => is_array($raw),
            'settings' => hardening_settings(),
        ];
    });

    if ($ledger instanceof Runtime\SessionLedger) {
        $ledger->register_state(
            HARDEN_STRATEGY,
            static function (): array {
                $raw = get_option(HARDEN_OPTION, null);
                return [
                    'type' => HARDEN_STRATEGY,
                    'existed' => is_array($raw),
                    'settings' => hardening_settings(),
                ];
            },
            static fn(): string => HARDEN_OPTION,
        );
    }
}

/**
 * Restore hardening option from a ledger snapshot and verify state matches.
 *
 * @param array<string, mixed> $payload
 * @return array<string, mixed>|WP_Error
 */
function restore_hardening(array $payload): array|WP_Error
{
    $snapshot = is_array($payload['snapshot'] ?? null) ? $payload['snapshot'] : $payload;
    $existed = ($snapshot['existed'] ?? true) === true;
    $previous = is_array($snapshot['settings'] ?? null) ? $snapshot['settings'] : null;

    if (!$existed) {
        delete_option(HARDEN_OPTION);
        $observed = get_option(HARDEN_OPTION, null);
        return [
            'verified' => $observed === null || $observed === false,
            'restored' => 'deleted',
        ];
    }

    if ($previous === null) {
        return new WP_Error('kit_server_ops_invalid_snapshot', __('Hardening snapshot is missing settings.', domain: 'wppilot'));
    }

    // kit-lint: slashed - update_option stores the array as given.
    update_option(HARDEN_OPTION, $previous, true);
    $actual = hardening_settings();
    $verified = $actual['disable_xmlrpc'] === (bool) ($previous['disable_xmlrpc'] ?? false)
        && $actual['hide_wp_version'] === (bool) ($previous['hide_wp_version'] ?? false)
        && $actual['block_user_enumeration'] === (bool) ($previous['block_user_enumeration'] ?? false);

    return [
        'verified' => $verified,
        'settings' => $actual,
    ];
}

/**
 * Status check or toggleable update for site hardening.
 *
 * @param array<string, mixed> $input
 * @return array<string, mixed>
 */
function harden_site(array $input = []): array
{
    $current = hardening_settings();
    $has_toggles = array_key_exists('disable_xmlrpc', $input)
        || array_key_exists('hide_wp_version', $input)
        || array_key_exists('block_user_enumeration', $input);

    $action = is_string($input['action'] ?? null) ? $input['action'] : ($has_toggles ? 'update' : 'status');
    $dry_run = ($input['dry_run'] ?? false) === true;

    if ($action === 'status' || !$has_toggles) {
        return [
            'action' => 'status',
            'changed' => false,
            'settings' => [
                'disable_xmlrpc' => $current['disable_xmlrpc'],
                'hide_wp_version' => $current['hide_wp_version'],
                'block_user_enumeration' => $current['block_user_enumeration'],
                'version_token_set' => $current['version_token'] !== '',
            ],
        ];
    }

    $next = [
        'disable_xmlrpc' => array_key_exists('disable_xmlrpc', $input) ? (bool) $input['disable_xmlrpc'] : $current['disable_xmlrpc'],
        'hide_wp_version' => array_key_exists('hide_wp_version', $input) ? (bool) $input['hide_wp_version'] : $current['hide_wp_version'],
        'block_user_enumeration' => array_key_exists('block_user_enumeration', $input) ? (bool) $input['block_user_enumeration'] : $current['block_user_enumeration'],
        'version_token' => $current['version_token'],
    ];

    if ($next['hide_wp_version']) {
        $next['version_token'] = ensure_version_token($next);
    }

    $changed = $next['disable_xmlrpc'] !== $current['disable_xmlrpc']
        || $next['hide_wp_version'] !== $current['hide_wp_version']
        || $next['block_user_enumeration'] !== $current['block_user_enumeration'];

    if (!$dry_run) {
        // kit-lint: slashed - update_option stores the array as given.
        update_option(HARDEN_OPTION, $next, true);
    }

    return [
        'action' => 'update',
        'dry_run' => $dry_run,
        'changed' => $changed,
        'previous' => [
            'disable_xmlrpc' => $current['disable_xmlrpc'],
            'hide_wp_version' => $current['hide_wp_version'],
            'block_user_enumeration' => $current['block_user_enumeration'],
        ],
        'settings' => [
            'disable_xmlrpc' => $next['disable_xmlrpc'],
            'hide_wp_version' => $next['hide_wp_version'],
            'block_user_enumeration' => $next['block_user_enumeration'],
            'version_token_set' => $next['version_token'] !== '',
        ],
    ];
}
