<?php

// SPDX-FileCopyrightText: 2026 GoBuildWP <dev@gobuildwp.com>
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

/**
 * Cloud Pro Site Activity Connector (human + AI wp-admin audit events).
 *
 * Strictly dormant until this site is linked to GoBuildWP Cloud AND the Cloud
 * workspace's paid Cloud Pro plan enables it (`site_activity.enabled = true`).
 * When disabled or unlinked, zero WordPress hooks run and no events are stored.
 *
 * Events are buffered briefly in a bounded non-autoloaded option and flushed
 * out-of-band via WP-Cron using the existing Ed25519 signed POST transport
 * (`wppilot_cloud_signed_post`) to `/api/sites/activity/ingest`. Never blocks
 * a visitor or wp-admin request, and never records passwords, raw IP addresses,
 * POST payloads, option secrets, or customer/order PII.
 */

if (!defined('ABSPATH')) {
    exit();
}

/** Whether Cloud Pro has enabled off-site activity streaming on this site ('1' or '0'). Not autoloaded. */
const GOBUILDWP_CLOUD_ACTIVITY_ENABLED_OPTION = 'gobuildwp_cloud_activity_enabled';

/** Bounded FIFO queue of unsent events waiting for cron flush. Not autoloaded. */
const GOBUILDWP_CLOUD_ACTIVITY_QUEUE_OPTION = 'gobuildwp_cloud_activity_queue';

/** WP-Cron hook that flushes the pending activity queue to Cloud. */
const GOBUILDWP_CLOUD_ACTIVITY_FLUSH_HOOK = 'gobuildwp_cloud_activity_flush';

/** Debounce interval (seconds) between queue flushes. */
const GOBUILDWP_CLOUD_ACTIVITY_FLUSH_DEBOUNCE = 60;

/** Maximum queued events kept locally while waiting for Cloud flush. */
const GOBUILDWP_CLOUD_ACTIVITY_QUEUE_MAX = 100;

/** High-signal core options whose changes are audited (names only, never values). */
const GOBUILDWP_CLOUD_ACTIVITY_WATCHED_OPTIONS = [
    'siteurl',
    'home',
    'admin_email',
    'users_can_register',
    'default_role',
    'permalink_structure',
    'blog_public',
];

/** Post types excluded from content activity noise. */
const GOBUILDWP_CLOUD_ACTIVITY_IGNORED_POST_TYPES = [
    'revision',
    'nav_menu_item',
    'custom_css',
    'customize_changeset',
    'oembed_cache',
    'user_request',
    'wp_navigation',
    'wp_global_styles',
    'scheduled-action',
    'attachment',
    'product',
    'product_variation',
    'shop_order',
    'shop_order_placehold',
    'shop_order_refund',
    'shop_coupon',
    'wppilot_gb_change',
];

function gobuildwp_cloud_activity_is_enabled(): bool
{
    if (function_exists('gobuildwp_cloud_pro_flag') && !gobuildwp_cloud_pro_flag('activity')) {
        return false;
    }
    if (!function_exists('wppilot_cloud_link') || wppilot_cloud_link() === null) {
        return false;
    }

    return get_option(GOBUILDWP_CLOUD_ACTIVITY_ENABLED_OPTION, '0') === '1';
}

/**
 * Clear all local activity state (called on Cloud unlink or when Cloud Pro disables the feature).
 */
function gobuildwp_cloud_activity_clear(): void
{
    if (function_exists('gobuildwp_cloud_pro_set_flag')) {
        gobuildwp_cloud_pro_set_flag('activity', false);
    }
    delete_option(GOBUILDWP_CLOUD_ACTIVITY_ENABLED_OPTION);
    delete_option(GOBUILDWP_CLOUD_ACTIVITY_QUEUE_OPTION);
    wp_clear_scheduled_hook(GOBUILDWP_CLOUD_ACTIVITY_FLUSH_HOOK);
}

/**
 * Apply the `site_activity` directive returned by Cloud heartbeat or `/cloud/activity/config`.
 *
 * @param mixed $config
 */
function gobuildwp_cloud_activity_accept_config($config, string|int $site_id): void
{
    $link = function_exists('wppilot_cloud_link') ? wppilot_cloud_link() : null;
    if ($link === null || (string) $link['site_id'] !== (string) $site_id) {
        return;
    }
    if (!is_array($config) || !array_key_exists('enabled', $config)) {
        return;
    }

    $want = $config['enabled'] === true || $config['enabled'] === 1 || $config['enabled'] === '1';
    if (function_exists('gobuildwp_cloud_pro_set_flag')) {
        gobuildwp_cloud_pro_set_flag('activity', $want);
    }
    if ($want) {
        update_option(GOBUILDWP_CLOUD_ACTIVITY_ENABLED_OPTION, '1', false);
        return;
    }

    update_option(GOBUILDWP_CLOUD_ACTIVITY_ENABLED_OPTION, '0', false);
    delete_option(GOBUILDWP_CLOUD_ACTIVITY_QUEUE_OPTION);
    wp_clear_scheduled_hook(GOBUILDWP_CLOUD_ACTIVITY_FLUSH_HOOK);
}

/**
 * Register the cron flush hook always, and event-capture hooks only when Cloud Pro has enabled them.
 */
function gobuildwp_cloud_activity_register_hooks(): void
{
    add_action(GOBUILDWP_CLOUD_ACTIVITY_FLUSH_HOOK, callback: 'gobuildwp_cloud_activity_flush', priority: 10, accepted_args: 0);

    if (!gobuildwp_cloud_activity_is_enabled()) {
        return;
    }

    // Auth lifecycle
    add_action('wp_login', callback: 'gobuildwp_cloud_activity_on_login', priority: 10, accepted_args: 2);
    add_action('wp_login_failed', callback: 'gobuildwp_cloud_activity_on_login_failed', priority: 10, accepted_args: 1);
    add_action('wp_logout', callback: 'gobuildwp_cloud_activity_on_logout', priority: 10, accepted_args: 1);
    add_action('password_reset', callback: 'gobuildwp_cloud_activity_on_password_reset', priority: 10, accepted_args: 1);

    // User lifecycle
    add_action('user_register', callback: 'gobuildwp_cloud_activity_on_user_register', priority: 10, accepted_args: 1);
    add_action('deleted_user', callback: 'gobuildwp_cloud_activity_on_user_deleted', priority: 10, accepted_args: 1);
    add_action('set_user_role', callback: 'gobuildwp_cloud_activity_on_role_changed', priority: 10, accepted_args: 3);

    // Content lifecycle
    add_action('transition_post_status', callback: 'gobuildwp_cloud_activity_on_post_transition', priority: 10, accepted_args: 3);
    add_action('before_delete_post', callback: 'gobuildwp_cloud_activity_on_post_deleted', priority: 10, accepted_args: 1);

    // Extensions & core updates
    add_action('activated_plugin', callback: 'gobuildwp_cloud_activity_on_plugin_activated', priority: 10, accepted_args: 2);
    add_action('deactivated_plugin', callback: 'gobuildwp_cloud_activity_on_plugin_deactivated', priority: 10, accepted_args: 2);
    add_action('deleted_plugin', callback: 'gobuildwp_cloud_activity_on_plugin_deleted', priority: 10, accepted_args: 2);
    add_action('switch_theme', callback: 'gobuildwp_cloud_activity_on_theme_switched', priority: 10, accepted_args: 1);
    add_action('upgrader_process_complete', callback: 'gobuildwp_cloud_activity_on_upgrader', priority: 20, accepted_args: 2);

    // Allowlisted critical options (never logs values)
    add_action('updated_option', callback: 'gobuildwp_cloud_activity_on_option_updated', priority: 10, accepted_args: 1);

    // WooCommerce (only fires when WooCommerce is active; zero customer PII)
    add_action('woocommerce_order_status_changed', callback: 'gobuildwp_cloud_activity_on_woo_order_status', priority: 10, accepted_args: 3);
    add_action('woocommerce_update_product', callback: 'gobuildwp_cloud_activity_on_woo_product_updated', priority: 10, accepted_args: 1);
    add_action('woocommerce_new_coupon', callback: 'gobuildwp_cloud_activity_on_woo_coupon_changed', priority: 10, accepted_args: 1);
    add_action('woocommerce_update_coupon', callback: 'gobuildwp_cloud_activity_on_woo_coupon_changed', priority: 10, accepted_args: 1);
}

/**
 * Scrub plain text fields safely for wire transport.
 */
function gobuildwp_cloud_activity_clean_text(string $value, int $max): string
{
    $clean = trim(preg_replace('/[\x00-\x1F\x7F]+/', ' ', wp_strip_all_tags($value)) ?? '');
    if (function_exists('mb_strlen') && function_exists('mb_substr')) {
        return mb_strlen($clean, 'UTF-8') > $max ? mb_substr($clean, 0, $max, 'UTF-8') : $clean;
    }
    if (strlen($clean) > $max) {
        return substr($clean, 0, $max);
    }

    return $clean;
}

/**
 * Detect whether the current request is driven by an AI/MCP token or a human user.
 *
 * @return array{actor_kind: string, actor: string, actor_role: string|null}
 */
function gobuildwp_cloud_activity_current_actor(?WP_User $explicit_user = null): array
{
    $token_id = function_exists('wppilot_current_token_id') ? (int) wppilot_current_token_id() : 0;
    $is_mcp = $token_id > 0 || (defined('WPPILOT_MCP_REQUEST') && constant('WPPILOT_MCP_REQUEST'));

    $user = $explicit_user;
    if (!$user instanceof WP_User && function_exists('wp_get_current_user')) {
        $current = wp_get_current_user();
        if ($current instanceof WP_User && $current->ID > 0) {
            $user = $current;
        }
    }

    $role = null;
    $label = 'system';
    if ($user instanceof WP_User && $user->ID > 0) {
        $label = gobuildwp_cloud_activity_clean_text((string) $user->user_login, 120);
        if (is_array($user->roles) && count($user->roles) > 0) {
            $first = reset($user->roles);
            $role = is_string($first) ? gobuildwp_cloud_activity_clean_text($first, 60) : null;
        }
    }

    if ($is_mcp) {
        $actor = $label !== 'system' ? $label . ' (AI)' : 'AI agent';
        return ['actor_kind' => 'ai', 'actor' => gobuildwp_cloud_activity_clean_text($actor, 160), 'actor_role' => $role];
    }

    if ($label === 'system' && (defined('DOING_CRON') && DOING_CRON)) {
        return ['actor_kind' => 'system', 'actor' => 'wp-cron', 'actor_role' => null];
    }

    if ($label === 'system' && (defined('WP_CLI') && WP_CLI)) {
        return ['actor_kind' => 'human', 'actor' => 'wp-cli', 'actor_role' => null];
    }

    return [
        'actor_kind' => $label === 'system' ? 'system' : 'human',
        'actor' => $label,
        'actor_role' => $role,
    ];
}

/**
 * One-way salted hash of the remote IP address (never stores or transmits raw IPs).
 */
function gobuildwp_cloud_activity_ip_hash(): ?string
{
    $ip = isset($_SERVER['REMOTE_ADDR']) && is_string($_SERVER['REMOTE_ADDR']) ? trim($_SERVER['REMOTE_ADDR']) : '';
    if ($ip === '') {
        return null;
    }
    $salt = function_exists('wp_salt') ? (string) wp_salt('auth') : 'gobuildwp';
    return substr(hash('sha256', $ip . '|' . $salt), 0, 24);
}

/**
 * Append one sanitized event to the bounded local queue and schedule a debounced cron flush.
 *
 * @param array<string, mixed> $detail
 */
function gobuildwp_cloud_activity_record(
    string $event_type,
    ?string $object_type = null,
    ?string $object_label = null,
    string $severity = 'info',
    array $detail = [],
    ?WP_User $explicit_user = null,
    ?string $override_actor = null,
    ?string $override_kind = null,
): void {
    if (!gobuildwp_cloud_activity_is_enabled()) {
        return;
    }

    $event_type = gobuildwp_cloud_activity_clean_text($event_type, 80);
    if ($event_type === '') {
        return;
    }

    $sev = in_array($severity, ['info', 'warning', 'high'], strict: true) ? $severity : 'info';
    $actor_info = gobuildwp_cloud_activity_current_actor($explicit_user);
    if ($override_actor !== null && $override_actor !== '') {
        $actor_info['actor'] = gobuildwp_cloud_activity_clean_text($override_actor, 160);
    }
    if ($override_kind !== null && in_array($override_kind, ['human', 'ai', 'system'], strict: true)) {
        $actor_info['actor_kind'] = $override_kind;
    }

    $obj_type = $object_type !== null ? gobuildwp_cloud_activity_clean_text($object_type, 60) : null;
    $obj_label = $object_label !== null ? gobuildwp_cloud_activity_clean_text($object_label, 240) : null;
    $occurred_at = gmdate('Y-m-d\TH:i:s\Z');

    $ip_hash = gobuildwp_cloud_activity_ip_hash();
    if ($ip_hash !== null) {
        $detail['ip_hash'] = $ip_hash;
    }

    $link = wppilot_cloud_link();
    $site_id = $link !== null ? (string) $link['site_id'] : '';
    $uniq = bin2hex(random_bytes(4));
    $source_hash = substr(
        hash(
            'sha256',
            implode('|', [
                $site_id,
                $event_type,
                $actor_info['actor_kind'],
                $actor_info['actor'],
                (string) $obj_type,
                (string) $obj_label,
                $occurred_at,
                $uniq,
            ]),
        ),
        0,
        40,
    );

    $entry = [
        'event_type' => $event_type,
        'actor' => $actor_info['actor'],
        'actor_kind' => $actor_info['actor_kind'],
        'actor_role' => $actor_info['actor_role'],
        'object_type' => $obj_type !== '' ? $obj_type : null,
        'object_label' => $obj_label !== '' ? $obj_label : null,
        'severity' => $sev,
        'detail' => $detail,
        'occurred_at' => $occurred_at,
        'source_hash' => $source_hash,
    ];

    $queue = get_option(GOBUILDWP_CLOUD_ACTIVITY_QUEUE_OPTION, []);
    if (!is_array($queue)) {
        $queue = [];
    }
    $queue[] = $entry;
    if (count($queue) > GOBUILDWP_CLOUD_ACTIVITY_QUEUE_MAX) {
        $queue = array_slice($queue, -GOBUILDWP_CLOUD_ACTIVITY_QUEUE_MAX);
    }
    update_option(GOBUILDWP_CLOUD_ACTIVITY_QUEUE_OPTION, $queue, false);

    if (wp_next_scheduled(GOBUILDWP_CLOUD_ACTIVITY_FLUSH_HOOK) === false) {
        wp_schedule_single_event(time() + GOBUILDWP_CLOUD_ACTIVITY_FLUSH_DEBOUNCE, GOBUILDWP_CLOUD_ACTIVITY_FLUSH_HOOK);
    }
}

/**
 * Cron: flush queued activity events to Cloud via Ed25519 signed POST.
 */
function gobuildwp_cloud_activity_flush(): void
{
    $link = function_exists('wppilot_cloud_link') ? wppilot_cloud_link() : null;
    if ($link === null || !gobuildwp_cloud_activity_is_enabled()) {
        return;
    }

    $queue = get_option(GOBUILDWP_CLOUD_ACTIVITY_QUEUE_OPTION, []);
    if (!is_array($queue) || count($queue) === 0) {
        return;
    }

    $base = wppilot_cloud_normalize_url($link['cloud_url']);
    if ($base === '') {
        return;
    }

    $batch = array_values(array_slice($queue, 0, GOBUILDWP_CLOUD_ACTIVITY_QUEUE_MAX));
    $response = wppilot_cloud_signed_post(
        $base,
        '/api/sites/activity/ingest',
        $link['site_id'],
        ['events' => $batch],
    );

    if (is_wp_error($response)) {
        if (wp_next_scheduled(GOBUILDWP_CLOUD_ACTIVITY_FLUSH_HOOK) === false) {
            wp_schedule_single_event(time() + 300, GOBUILDWP_CLOUD_ACTIVITY_FLUSH_HOOK);
        }
        return;
    }

    if ($response['status'] === 404 && ($response['body']['error'] ?? null) === 'unknown_site') {
        wppilot_cloud_forget_link($link['site_id']);
        return;
    }

    if ($response['status'] === 429 || $response['status'] >= 500) {
        if (wp_next_scheduled(GOBUILDWP_CLOUD_ACTIVITY_FLUSH_HOOK) === false) {
            wp_schedule_single_event(time() + 300, GOBUILDWP_CLOUD_ACTIVITY_FLUSH_HOOK);
        }
        return;
    }

    if ($response['status'] === 200 && is_array($response['body'] ?? null)) {
        if (($response['body']['enabled'] ?? true) === false) {
            gobuildwp_cloud_activity_accept_config(['enabled' => false], $link['site_id']);
            return;
        }
        // Remove the exact flushed hashes while preserving any new events recorded mid-flight.
        $sent_hashes = [];
        foreach ($batch as $ev) {
            if (is_array($ev) && isset($ev['source_hash']) && is_string($ev['source_hash'])) {
                $sent_hashes[$ev['source_hash']] = true;
            }
        }
        if (function_exists('wp_cache_delete')) {
            wp_cache_delete(GOBUILDWP_CLOUD_ACTIVITY_QUEUE_OPTION, 'options');
        }
        $latest = get_option(GOBUILDWP_CLOUD_ACTIVITY_QUEUE_OPTION, []);
        $remaining = [];
        if (is_array($latest)) {
            foreach ($latest as $ev) {
                $h = is_array($ev) && isset($ev['source_hash']) && is_string($ev['source_hash']) ? $ev['source_hash'] : '';
                if ($h === '' || !isset($sent_hashes[$h])) {
                    $remaining[] = $ev;
                }
            }
        }
        update_option(GOBUILDWP_CLOUD_ACTIVITY_QUEUE_OPTION, $remaining, false);
    }
}

/**
 * Cloud pull route: GET /gobuildwp/v1/cloud/activity (linked Cloud token only).
 */
function gobuildwp_cloud_rest_get_activity(WP_REST_Request $request): WP_REST_Response
{
    $enabled = gobuildwp_cloud_activity_is_enabled();
    $queue = get_option(GOBUILDWP_CLOUD_ACTIVITY_QUEUE_OPTION, []);
    $events = is_array($queue) ? array_values($queue) : [];
    $ack = $request->get_param('ack') === '1' || $request->get_param('ack') === true;
    $readonly = function_exists('wppilot_cloud_safety_profile') && wppilot_cloud_safety_profile() === 'readonly';
    if ($ack && !$readonly && count($events) > 0) {
        $ack_hashes = [];
        foreach ($events as $ev) {
            if (is_array($ev) && isset($ev['source_hash']) && is_string($ev['source_hash'])) {
                $ack_hashes[$ev['source_hash']] = true;
            }
        }
        if (function_exists('wp_cache_delete')) {
            wp_cache_delete(GOBUILDWP_CLOUD_ACTIVITY_QUEUE_OPTION, 'options');
        }
        $latest = get_option(GOBUILDWP_CLOUD_ACTIVITY_QUEUE_OPTION, []);
        $remaining = [];
        if (is_array($latest)) {
            foreach ($latest as $ev) {
                $h = is_array($ev) && isset($ev['source_hash']) && is_string($ev['source_hash']) ? $ev['source_hash'] : '';
                if ($h === '' || !isset($ack_hashes[$h])) {
                    $remaining[] = $ev;
                }
            }
        }
        update_option(GOBUILDWP_CLOUD_ACTIVITY_QUEUE_OPTION, $remaining, false);
    }

    return new WP_REST_Response([
        'enabled' => $enabled,
        'events' => $events,
    ], 200);
}

/**
 * Cloud config route: POST /gobuildwp/v1/cloud/activity/config (linked Cloud token only).
 */
function gobuildwp_cloud_rest_post_activity_config(WP_REST_Request $request): WP_REST_Response
{
    $link = wppilot_cloud_link();
    if ($link === null) {
        return new WP_REST_Response(['error' => 'not_linked'], 409);
    }
    $params = $request->get_json_params();
    if (!is_array($params) || !array_key_exists('enabled', $params)) {
        return new WP_REST_Response(['error' => 'missing_enabled'], 400);
    }
    gobuildwp_cloud_activity_accept_config(['enabled' => (bool) $params['enabled']], $link['site_id']);

    return new WP_REST_Response([
        'ok' => true,
        'enabled' => gobuildwp_cloud_activity_is_enabled(),
    ], 200);
}

// ---------------------------------------------------------------- hook handlers

function gobuildwp_cloud_activity_on_login(string $user_login, WP_User $user): void
{
    gobuildwp_cloud_activity_record('auth.login', 'user', $user_login, 'info', ['user_id' => $user->ID], $user);
}

function gobuildwp_cloud_activity_on_login_failed(string $username): void
{
    // Throttle failed-login recording per IP hash (at most once per 60s) to prevent brute-force wp_options write storms.
    $ip_hash = gobuildwp_cloud_activity_ip_hash() ?? 'unknown';
    $rl_key = 'gobuildwp_cloud_lf_' . substr($ip_hash, 0, 16);
    if (get_transient($rl_key) !== false) {
        return;
    }
    set_transient($rl_key, '1', 60);

    $clean = gobuildwp_cloud_activity_clean_text($username, 80);
    gobuildwp_cloud_activity_record('auth.login_failed', 'user', $clean !== '' ? $clean : 'unknown', 'warning', [], null, $clean !== '' ? $clean : 'anonymous', 'human');
}

function gobuildwp_cloud_activity_on_logout(int $user_id = 0): void
{
    $user = $user_id > 0 && function_exists('get_userdata') ? get_userdata($user_id) : null;
    $wp_user = $user instanceof WP_User ? $user : null;
    gobuildwp_cloud_activity_record('auth.logout', 'user', $wp_user !== null ? $wp_user->user_login : (string) $user_id, 'info', ['user_id' => $user_id], $wp_user);
}

function gobuildwp_cloud_activity_on_password_reset(WP_User $user): void
{
    gobuildwp_cloud_activity_record('auth.password_reset', 'user', $user->user_login, 'warning', ['user_id' => $user->ID], $user);
}

function gobuildwp_cloud_activity_on_user_register(int $user_id): void
{
    $user = function_exists('get_userdata') ? get_userdata($user_id) : false;
    $roles = $user instanceof WP_User && is_array($user->roles) ? $user->roles : [];
    $is_admin = in_array('administrator', $roles, strict: true);
    $label = $user instanceof WP_User ? $user->user_login : 'user#' . $user_id;
    gobuildwp_cloud_activity_record(
        $is_admin ? 'user.created_admin' : 'user.created',
        'user',
        $label,
        $is_admin ? 'high' : 'info',
        ['user_id' => $user_id, 'roles' => array_values($roles)],
    );
}

function gobuildwp_cloud_activity_on_user_deleted(int $user_id): void
{
    gobuildwp_cloud_activity_record('user.deleted', 'user', 'user#' . $user_id, 'high', ['user_id' => $user_id]);
}

/**
 * @param array<int, string> $old_roles
 */
function gobuildwp_cloud_activity_on_role_changed(int $user_id, string $role, array $old_roles = []): void
{
    if (in_array($role, $old_roles, strict: true)) {
        return;
    }
    $user = function_exists('get_userdata') ? get_userdata($user_id) : false;
    $label = $user instanceof WP_User ? $user->user_login : 'user#' . $user_id;
    $escalated = $role === 'administrator';
    gobuildwp_cloud_activity_record(
        $escalated ? 'user.role_escalated' : 'user.role_changed',
        'user',
        $label,
        $escalated ? 'high' : 'warning',
        ['user_id' => $user_id, 'new_role' => $role, 'old_roles' => array_values($old_roles)],
    );
}

function gobuildwp_cloud_activity_on_post_transition(string $new_status, string $old_status, WP_Post $post): void
{
    if ($new_status === 'auto-draft' || $new_status === 'inherit') {
        return;
    }
    if (in_array($post->post_type, GOBUILDWP_CLOUD_ACTIVITY_IGNORED_POST_TYPES, strict: true)) {
        return;
    }

    $event = 'post.updated';
    $severity = 'info';
    if ($new_status === 'publish' && $old_status !== 'publish') {
        $event = 'post.published';
    } elseif ($new_status === 'trash' && $old_status !== 'trash') {
        $event = 'post.trashed';
        $severity = 'warning';
    }

    $label = $post->post_title !== '' ? $post->post_title : '#' . $post->ID;
    gobuildwp_cloud_activity_record($event, $post->post_type, $label, $severity, [
        'post_id' => (int) $post->ID,
        'old_status' => $old_status,
        'new_status' => $new_status,
    ]);
}

function gobuildwp_cloud_activity_on_post_deleted(int $post_id): void
{
    $post = function_exists('get_post') ? get_post($post_id) : null;
    if (!$post instanceof WP_Post || in_array($post->post_type, GOBUILDWP_CLOUD_ACTIVITY_IGNORED_POST_TYPES, strict: true)) {
        return;
    }
    $label = $post->post_title !== '' ? $post->post_title : '#' . $post_id;
    gobuildwp_cloud_activity_record('post.deleted', $post->post_type, $label, 'warning', ['post_id' => $post_id]);
}

function gobuildwp_cloud_activity_on_plugin_activated(string $plugin, mixed $network_wide = false): void
{
    gobuildwp_cloud_activity_record('plugin.activated', 'plugin', $plugin, 'warning', ['network_wide' => (bool) $network_wide]);
}

function gobuildwp_cloud_activity_on_plugin_deactivated(string $plugin, mixed $network_wide = false): void
{
    gobuildwp_cloud_activity_record('plugin.deactivated', 'plugin', $plugin, 'warning', ['network_wide' => (bool) $network_wide]);
}

function gobuildwp_cloud_activity_on_plugin_deleted(string $plugin, mixed $deleted = true): void
{
    if (!$deleted) {
        return;
    }
    gobuildwp_cloud_activity_record('plugin.deleted', 'plugin', $plugin, 'high', []);
}

function gobuildwp_cloud_activity_on_theme_switched(mixed $new_name): void
{
    $label = is_string($new_name) && $new_name !== '' ? $new_name : 'theme';
    gobuildwp_cloud_activity_record('theme.switched', 'theme', $label, 'warning', []);
}

/**
 * @param mixed $upgrader
 * @param mixed $options
 */
function gobuildwp_cloud_activity_on_upgrader($upgrader, mixed $options = []): void
{
    if (!is_array($options)) {
        return;
    }
    $type = isset($options['type']) && is_string($options['type']) ? $options['type'] : '';
    $action = isset($options['action']) && is_string($options['action']) ? $options['action'] : '';
    if (!in_array($type, ['core', 'plugin', 'theme'], strict: true) || !in_array($action, ['update', 'install'], strict: true)) {
        return;
    }
    $items = [];
    if (isset($options['plugins']) && is_array($options['plugins'])) {
        $items = array_slice(array_values(array_filter($options['plugins'], 'is_string')), 0, 20);
    } elseif (isset($options['plugin']) && is_string($options['plugin']) && $options['plugin'] !== '') {
        $items = [$options['plugin']];
    } elseif (isset($options['themes']) && is_array($options['themes'])) {
        $items = array_slice(array_values(array_filter($options['themes'], 'is_string')), 0, 20);
    } elseif (isset($options['theme']) && is_string($options['theme']) && $options['theme'] !== '') {
        $items = [$options['theme']];
    }
    $label = count($items) > 0 ? implode(', ', array_slice($items, 0, 3)) : $type;
    $verb = $action === 'install' ? 'installed' : 'updated';
    gobuildwp_cloud_activity_record($type . '.' . $verb, $type, $label, 'info', ['count' => count($items)]);
}

function gobuildwp_cloud_activity_on_option_updated(string $option): void
{
    if (!in_array($option, GOBUILDWP_CLOUD_ACTIVITY_WATCHED_OPTIONS, strict: true)) {
        return;
    }
    // Never capture the option value (e.g., admin_email); record only that the critical option changed.
    gobuildwp_cloud_activity_record('option.critical_changed', 'option', $option, 'high', []);
}

function gobuildwp_cloud_activity_on_woo_order_status(int $order_id, string $old_status, string $new_status): void
{
    gobuildwp_cloud_activity_record('woo.order_status_changed', 'shop_order', '#' . $order_id, 'info', [
        'order_id' => $order_id,
        'old_status' => $old_status,
        'new_status' => $new_status,
    ]);
}

function gobuildwp_cloud_activity_on_woo_product_updated(int $product_id): void
{
    $title = function_exists('get_the_title') ? (string) get_the_title($product_id) : '';
    gobuildwp_cloud_activity_record('woo.product_updated', 'product', $title !== '' ? $title : '#' . $product_id, 'info', ['product_id' => $product_id]);
}

function gobuildwp_cloud_activity_on_woo_coupon_changed(int $coupon_id): void
{
    // Never log coupon title (which is the secret discount code); log coupon ID only.
    gobuildwp_cloud_activity_record('woo.coupon_changed', 'shop_coupon', 'coupon#' . $coupon_id, 'warning', ['coupon_id' => $coupon_id]);
}
