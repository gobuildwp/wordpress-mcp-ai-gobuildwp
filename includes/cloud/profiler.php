<?php

// SPDX-FileCopyrightText: 2026 GoBuildWP <dev@gobuildwp.com>
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

/**
 * Cloud Pro Feature #2: On-Demand Plugin Impact & Autoload wp_options Profiler.
 *
 * Strictly zero overhead on normal visitor traffic: runs ONLY when GoBuildWP Cloud
 * calls `/gobuildwp/v1/cloud/profile` or `/gobuildwp/v1/cloud/profile-fix` using
 * the linked Cloud credential (`wppilot_cloud_rest_permission`).
 */

if (!defined('ABSPATH')) {
    exit();
}

/** WordPress core options that MUST NEVER have autoload flipped off automatically. */
const GOBUILDWP_PROFILER_PROTECTED_OPTIONS = [
    'siteurl',
    'home',
    'blogname',
    'blogdescription',
    'users_can_register',
    'admin_email',
    'start_of_week',
    'use_balanceTags',
    'use_smilies',
    'require_name_email',
    'comments_notify',
    'posts_per_rss',
    'rss_use_excerpt',
    'mailserver_url',
    'mailserver_login',
    'mailserver_pass',
    'mailserver_port',
    'default_category',
    'default_comment_status',
    'default_ping_status',
    'default_pingback_flag',
    'posts_per_page',
    'date_format',
    'time_format',
    'links_updated_date_format',
    'comment_moderation',
    'moderation_notify',
    'permalink_structure',
    'rewrite_rules',
    'hack_file',
    'blog_charset',
    'active_plugins',
    'category_base',
    'ping_sites',
    'comment_max_links',
    'gmt_offset',
    'default_email_category',
    'template',
    'stylesheet',
    'comment_registration',
    'html_type',
    'default_role',
    'db_version',
    'uploads_use_yearmonth_folders',
    'upload_path',
    'blog_public',
    'default_link_category',
    'show_on_front',
    'tag_base',
    'show_avatars',
    'avatar_rating',
    'upload_url_path',
    'thumbnail_size_w',
    'thumbnail_size_h',
    'thumbnail_crop',
    'medium_size_w',
    'medium_size_h',
    'avatar_default',
    'large_size_w',
    'large_size_h',
    'image_default_link_type',
    'image_default_size',
    'image_default_align',
    'close_comments_for_old_posts',
    'close_comments_days_old',
    'thread_comments',
    'thread_comments_depth',
    'page_comments',
    'comments_per_page',
    'default_comments_page',
    'comment_order',
    'sticky_posts',
    'widget_categories',
    'widget_text',
    'widget_rss',
    'uninstall_plugins',
    'timezone_string',
    'page_for_posts',
    'page_on_front',
    'default_post_format',
    'link_manager_enabled',
    'finished_splitting_shared_terms',
    'site_icon',
    'medium_large_size_w',
    'medium_large_size_h',
    'wp_page_for_privacy_policy',
    'show_comments_cookies_opt_in',
    'admin_email_lifespan',
    'fresh_site',
    'cron',
    'WPLANG',
    'user_roles',
];

/**
 * Determine whether an option name is protected (core WP or user_roles or GoBuildWP internal).
 */
function gobuildwp_profiler_is_protected_option(string $option_name): bool
{
    if ($option_name === '') {
        return true;
    }
    if (in_array($option_name, GOBUILDWP_PROFILER_PROTECTED_OPTIONS, strict: true)) {
        return true;
    }
    if (str_ends_with($option_name, '_user_roles')) {
        return true;
    }
    if (str_starts_with($option_name, 'wppilot_') || str_starts_with($option_name, 'gobuildwp_')) {
        return true;
    }

    return false;
}

/**
 * Inspect autoloaded wp_options size and top 25 largest rows (names + byte sizes only; never option values).
 *
 * @return array{total_bytes: int, total_count: int, top_autoloads: array<int, array{name: string, bytes: int, protected: bool}>}
 */
function gobuildwp_profiler_inspect_autoloads(): array
{
    global $wpdb;
    if (!isset($wpdb) || !is_object($wpdb) || !isset($wpdb->options)) {
        return ['total_bytes' => 0, 'total_count' => 0, 'top_autoloads' => []];
    }

    $table = $wpdb->options;
    $summary = $wpdb->get_row(
        "SELECT COUNT(*) AS cnt, COALESCE(SUM(LENGTH(option_value)), 0) AS total_bytes FROM {$table} WHERE autoload IN ('yes', 'on', 'auto-on', 'auto')",
        ARRAY_A,
    );
    $rows = $wpdb->get_results(
        "SELECT option_name, LENGTH(option_value) AS bytes FROM {$table} WHERE autoload IN ('yes', 'on', 'auto-on', 'auto') ORDER BY bytes DESC LIMIT 25",
        ARRAY_A,
    );

    $top = [];
    if (is_array($rows)) {
        foreach ($rows as $row) {
            if (!is_array($row) || !isset($row['option_name'])) {
                continue;
            }
            $name = (string) $row['option_name'];
            $top[] = [
                'name' => substr($name, 0, 191),
                'bytes' => (int) ($row['bytes'] ?? 0),
                'protected' => gobuildwp_profiler_is_protected_option($name),
            ];
        }
    }

    return [
        'total_bytes' => (int) ($summary['total_bytes'] ?? 0),
        'total_count' => (int) ($summary['cnt'] ?? 0),
        'top_autoloads' => $top,
    ];
}

/**
 * Inspect WP-Cron health (overdue events + duplicate recurring hooks) and WooCommerce Action Scheduler counts.
 *
 * @return array{total_events: int, overdue_count: int, duplicate_hooks: array<int, array{hook: string, count: int}>, action_scheduler_pending: int, action_scheduler_failed: int}
 */
function gobuildwp_profiler_inspect_cron(): array
{
    $crons = function_exists('_get_cron_array') ? _get_cron_array() : get_option('cron', []);
    $now = time();
    $total = 0;
    $overdue = 0;
    $hook_counts = [];

    if (is_array($crons)) {
        foreach ($crons as $ts => $hooks) {
            if (!is_numeric($ts) || !is_array($hooks)) {
                continue;
            }
            $ts_int = (int) $ts;
            foreach ($hooks as $hook => $instances) {
                if (!is_string($hook) || !is_array($instances)) {
                    continue;
                }
                $c = count($instances);
                $total += $c;
                if ($ts_int < $now - 300) {
                    $overdue += $c;
                }
                $hook_counts[$hook] = ($hook_counts[$hook] ?? 0) + $c;
            }
        }
    }

    arsort($hook_counts);
    $dups = [];
    foreach ($hook_counts as $hook => $cnt) {
        if ($cnt >= 5 && count($dups) < 15) {
            $dups[] = ['hook' => substr($hook, 0, 120), 'count' => $cnt];
        }
    }

    $as_pending = 0;
    $as_failed = 0;
    global $wpdb;
    if (isset($wpdb) && is_object($wpdb) && isset($wpdb->prefix)) {
        $as_table = $wpdb->prefix . 'actionscheduler_actions';
        $like = method_exists($wpdb, 'esc_like') ? $wpdb->esc_like($as_table) : $as_table;
        $exists = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $like));
        if (is_string($exists) && strcasecmp($exists, $as_table) === 0) {
            $as_pending = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$as_table} WHERE status = 'pending'");
            $as_failed = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$as_table} WHERE status = 'failed'");
        }
    }

    return [
        'total_events' => $total,
        'overdue_count' => $overdue,
        'duplicate_hooks' => $dups,
        'action_scheduler_pending' => $as_pending,
        'action_scheduler_failed' => $as_failed,
    ];
}

/**
 * Attribute registered WordPress hook listeners and memory footprint by plugin slug.
 * Uses ReflectionFunction / ReflectionMethod on active $wp_filter callbacks safely without executing them.
 *
 * @return array<int, array{slug: string, hooks: int}>
 */
function gobuildwp_profiler_plugin_hook_breakdown(): array
{
    global $wp_filter;
    if (!is_array($wp_filter)) {
        return [];
    }

    $plugin_root = defined('WP_PLUGIN_DIR') ? str_replace('\\', '/', (string) WP_PLUGIN_DIR) : '';
    $counts = [];

    foreach ($wp_filter as $hook_obj) {
        $callbacks_by_prio = is_object($hook_obj) && isset($hook_obj->callbacks) && is_array($hook_obj->callbacks)
            ? $hook_obj->callbacks
            : (is_array($hook_obj) ? $hook_obj : []);
        foreach ($callbacks_by_prio as $callbacks) {
            if (!is_array($callbacks)) {
                continue;
            }
            foreach ($callbacks as $entry) {
                if (!is_array($entry) || !isset($entry['function'])) {
                    continue;
                }
                $file = gobuildwp_profiler_callback_file($entry['function']);
                if ($file === null || $plugin_root === '') {
                    continue;
                }
                $norm = str_replace('\\', '/', $file);
                if (!str_starts_with($norm, $plugin_root . '/')) {
                    continue;
                }
                $rel = substr($norm, strlen($plugin_root) + 1);
                $parts = explode('/', $rel);
                $slug = isset($parts[0]) && $parts[0] !== '' ? substr($parts[0], 0, 80) : '';
                if ($slug === '') {
                    continue;
                }
                $counts[$slug] = ($counts[$slug] ?? 0) + 1;
            }
        }
    }

    arsort($counts);
    $out = [];
    foreach (array_slice($counts, 0, 30, true) as $slug => $hooks) {
        $out[] = ['slug' => $slug, 'hooks' => $hooks];
    }

    return $out;
}

/**
 * @param mixed $callable
 */
function gobuildwp_profiler_callback_file($callable): ?string
{
    try {
        if ($callable instanceof Closure || (is_string($callable) && function_exists($callable))) {
            $ref = new ReflectionFunction($callable);
            $f = $ref->getFileName();
            return is_string($f) ? $f : null;
        }
        if (is_string($callable) && str_contains($callable, '::')) {
            [$cls, $mth] = explode('::', $callable, 2);
            if ($cls !== '' && $mth !== '' && method_exists($cls, $mth)) {
                $ref = new ReflectionMethod($cls, $mth);
                $f = $ref->getFileName();
                return is_string($f) ? $f : null;
            }
        }
        if (is_array($callable) && count($callable) === 2 && isset($callable[0], $callable[1]) && (is_object($callable[0]) || is_string($callable[0])) && is_string($callable[1])) {
            $ref = new ReflectionMethod($callable[0], $callable[1]);
            $f = $ref->getFileName();
            return is_string($f) ? $f : null;
        }
        if (is_object($callable) && method_exists($callable, '__invoke')) {
            $ref = new ReflectionMethod($callable, '__invoke');
            $f = $ref->getFileName();
            return is_string($f) ? $f : null;
        }
    } catch (Throwable $e) {
        return null;
    }

    return null;
}

/**
 * Measure server TTFB on one same-origin public URL (optional, bounded 8s timeout).
 *
 * @return array{url: string, status: int, ttfb_ms: int}
 */
function gobuildwp_profiler_measure_url(string $url): array
{
    $home = home_url('/');
    $target = $url !== '' ? $url : $home;
    $home_parts = wp_parse_url($home);
    $target_parts = wp_parse_url($target);
    $scheme = is_array($target_parts) ? strtolower((string) ($target_parts['scheme'] ?? '')) : '';
    $home_host = is_array($home_parts) ? strtolower((string) ($home_parts['host'] ?? '')) : '';
    $target_host = is_array($target_parts) ? strtolower((string) ($target_parts['host'] ?? '')) : '';
    $home_port = is_array($home_parts) && isset($home_parts['port']) ? (int) $home_parts['port'] : null;
    $target_port = is_array($target_parts) && isset($target_parts['port']) ? (int) $target_parts['port'] : null;
    $has_creds = is_array($target_parts) && (isset($target_parts['user']) || isset($target_parts['pass']));
    $home_path = is_array($home_parts) ? rtrim((string) ($home_parts['path'] ?? ''), '/') : '';
    $target_path = is_array($target_parts) ? (string) ($target_parts['path'] ?? '/') : '/';
    $outside_home = $home_path !== '' && !str_starts_with($target_path, $home_path . '/') && $target_path !== $home_path;
    if ($has_creds || $outside_home || !in_array($scheme, ['http', 'https'], strict: true) || $target_host === '' || $target_host !== $home_host || $target_port !== $home_port) {
        $target = $home;
    }

    $t0 = microtime(true);
    $res = wp_remote_get($target, [
        'timeout' => 8,
        'redirection' => 0,
        'sslverify' => true,
        'headers' => ['Cache-Control' => 'no-cache'],
    ]);
    $elapsed_ms = (int) round((microtime(true) - $t0) * 1000);
    $status = is_wp_error($res) ? 0 : (int) wp_remote_retrieve_response_code($res);

    return ['url' => $target, 'status' => $status, 'ttfb_ms' => $elapsed_ms];
}

/**
 * Cloud REST route: POST /gobuildwp/v1/cloud/profile (linked Cloud token only).
 */
function gobuildwp_cloud_rest_profile(WP_REST_Request $request): WP_REST_Response
{
    $params = $request->get_json_params();
    $include_impact = is_array($params) && !empty($params['include_impact']);
    $probe_url = is_array($params) && isset($params['url']) && is_string($params['url']) ? trim($params['url']) : '';

    $autoloads = gobuildwp_profiler_inspect_autoloads();
    $cron = gobuildwp_profiler_inspect_cron();
    $plugins = $include_impact ? gobuildwp_profiler_plugin_hook_breakdown() : [];
    $timing = $include_impact ? gobuildwp_profiler_measure_url($probe_url) : ['url' => home_url('/'), 'status' => 0, 'ttfb_ms' => 0];

    global $wpdb;
    $db_queries = isset($wpdb) && is_object($wpdb) && isset($wpdb->num_queries) ? (int) $wpdb->num_queries : 0;

    return new WP_REST_Response([
        'ok' => true,
        'url' => $timing['url'],
        'http_status' => $timing['status'],
        'total_ms' => $timing['ttfb_ms'],
        'db_queries' => $db_queries,
        'peak_memory_mb' => round(memory_get_peak_usage(true) / (1024 * 1024), 2),
        'autoload_bytes' => $autoloads['total_bytes'],
        'autoload_count' => $autoloads['total_count'],
        'top_autoloads' => $autoloads['top_autoloads'],
        'cron_total' => $cron['total_events'],
        'overdue_crons' => $cron['overdue_count'],
        'duplicate_crons' => $cron['duplicate_hooks'],
        'action_scheduler_pending' => $cron['action_scheduler_pending'],
        'action_scheduler_failed' => $cron['action_scheduler_failed'],
        'plugin_breakdown' => $plugins,
    ], 200);
}

/**
 * Cloud REST route: POST /gobuildwp/v1/cloud/profile-fix (linked Cloud token only, Cloud Agency+).
 * Safely toggles autoload='no' on non-protected options (never deletes rows) or clears specified orphaned cron hooks.
 */
function gobuildwp_cloud_rest_profile_fix(WP_REST_Request $request): WP_REST_Response
{
    $params = $request->get_json_params();
    if (!is_array($params)) {
        return new WP_REST_Response(['error' => 'invalid_json'], 400);
    }

    $action = isset($params['action']) && is_string($params['action']) ? $params['action'] : '';
    if ($action === 'disable_autoload') {
        $option = isset($params['option_name']) && is_string($params['option_name']) ? trim($params['option_name']) : '';
        if ($option === '' || strlen($option) > 191 || gobuildwp_profiler_is_protected_option($option)) {
            return new WP_REST_Response(['error' => 'protected_or_invalid_option'], 400);
        }

        global $wpdb;
        if (!isset($wpdb) || !is_object($wpdb) || !isset($wpdb->options)) {
            return new WP_REST_Response(['error' => 'wpdb_unavailable'], 500);
        }
        $prev = $wpdb->get_var($wpdb->prepare("SELECT autoload FROM {$wpdb->options} WHERE option_name = %s", $option));
        if (!is_string($prev)) {
            return new WP_REST_Response(['error' => 'option_not_found'], 404);
        }
        if (function_exists('wp_set_option_autoload')) {
            $ok = wp_set_option_autoload($option, false);
        } else {
            $updated = $wpdb->update($wpdb->options, ['autoload' => 'no'], ['option_name' => $option], ['%s'], ['%s']);
            $ok = $updated !== false;
            if ($ok && function_exists('wp_cache_delete')) {
                wp_cache_delete('alloptions', 'options');
            }
        }
        $after = $wpdb->get_var($wpdb->prepare("SELECT autoload FROM {$wpdb->options} WHERE option_name = %s", $option));
        if (!$ok && $after === $prev && in_array($prev, ['yes', 'on', 'auto', 'auto-on'], strict: true)) {
            return new WP_REST_Response(['error' => 'autoload_update_failed'], 500);
        }

        return new WP_REST_Response([
            'ok' => true,
            'action' => 'disable_autoload',
            'option_name' => $option,
            'previous_autoload' => $prev,
            'new_autoload' => is_string($after) ? $after : 'no',
        ], 200);
    }

    if ($action === 'restore_autoload') {
        $option = isset($params['option_name']) && is_string($params['option_name']) ? trim($params['option_name']) : '';
        $restore_to = isset($params['autoload']) && in_array($params['autoload'], ['yes', 'on', 'auto', 'auto-on'], strict: true) ? $params['autoload'] : 'yes';
        if ($option === '' || strlen($option) > 191 || gobuildwp_profiler_is_protected_option($option)) {
            return new WP_REST_Response(['error' => 'protected_or_invalid_option'], 400);
        }
        global $wpdb;
        if (!isset($wpdb) || !is_object($wpdb) || !isset($wpdb->options)) {
            return new WP_REST_Response(['error' => 'wpdb_unavailable'], 500);
        }
        $exists = $wpdb->get_var($wpdb->prepare("SELECT autoload FROM {$wpdb->options} WHERE option_name = %s", $option));
        if (!is_string($exists)) {
            return new WP_REST_Response(['error' => 'option_not_found'], 404);
        }
        if (function_exists('wp_set_option_autoload')) {
            $ok = wp_set_option_autoload($option, true);
        } else {
            $updated = $wpdb->update($wpdb->options, ['autoload' => $restore_to], ['option_name' => $option], ['%s'], ['%s']);
            $ok = $updated !== false;
            if ($ok && function_exists('wp_cache_delete')) {
                wp_cache_delete('alloptions', 'options');
            }
        }
        $after = $wpdb->get_var($wpdb->prepare("SELECT autoload FROM {$wpdb->options} WHERE option_name = %s", $option));
        if (!$ok && $after === $exists && in_array($exists, ['no', 'off', 'auto-off'], strict: true)) {
            return new WP_REST_Response(['error' => 'autoload_update_failed'], 500);
        }
        return new WP_REST_Response(['ok' => true, 'action' => 'restore_autoload', 'option_name' => $option, 'autoload' => is_string($after) ? $after : $restore_to], 200);
    }

    if ($action === 'clear_cron_hook') {
        $hook = isset($params['hook']) && is_string($params['hook']) ? trim($params['hook']) : '';
        $protected_exact = [
            'publish_future_post',
            'do_pings',
            'delete_expired_transients',
            'recovery_mode_clean_expired_keys',
            'action_scheduler_run_queue',
            'woocommerce_cleanup_sessions',
            'woocommerce_cleanup_personal_data',
            'woocommerce_scheduled_sales',
        ];
        if (
            $hook === ''
            || strlen($hook) > 191
            || str_starts_with($hook, 'wp_')
            || str_starts_with($hook, 'wppilot_')
            || str_starts_with($hook, 'gobuildwp_')
            || in_array($hook, $protected_exact, strict: true)
        ) {
            return new WP_REST_Response(['error' => 'protected_or_invalid_hook'], 400);
        }
        $removed = function_exists('wp_unschedule_hook') ? wp_unschedule_hook($hook) : wp_clear_scheduled_hook($hook);
        if ($removed === false || is_wp_error($removed)) {
            return new WP_REST_Response(['error' => 'cron_unschedule_failed'], 500);
        }
        return new WP_REST_Response(['ok' => true, 'action' => 'clear_cron_hook', 'hook' => $hook, 'removed' => is_int($removed) ? $removed : 0], 200);
    }

    return new WP_REST_Response(['error' => 'unknown_action'], 400);
}
