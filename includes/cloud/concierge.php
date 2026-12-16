<?php

// SPDX-FileCopyrightText: 2026 GoBuildWP <dev@gobuildwp.com>
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

/**
 * Cloud Pro Feature #3: Frontend Visitor AI & WooCommerce Shopping Concierge Connector.
 *
 * Strictly dormant until linked to GoBuildWP Cloud AND enabled by a paid Cloud Pro
 * workspace (`concierge.enabled = true`). Never runs RAG or LLM calls on the WordPress
 * server: the tiny frontend script streams directly from app.gobuildwp.com/api/concierge/v1/chat.
 */

if (!defined('ABSPATH')) {
    exit();
}

/** Stored Cloud Pro concierge config (non-autoloaded; read on frontend only when enabled). */
const GOBUILDWP_CLOUD_CONCIERGE_OPTION = 'gobuildwp_cloud_concierge_config';

function gobuildwp_cloud_concierge_trim(string $text, int $max): string
{
    $clean = trim(wp_strip_all_tags($text));
    if (function_exists('mb_strlen') && function_exists('mb_substr')) {
        return mb_strlen($clean, 'UTF-8') > $max ? mb_substr($clean, 0, $max, 'UTF-8') : $clean;
    }
    return strlen($clean) > $max ? substr($clean, 0, $max) : $clean;
}

/**
 * @return array{enabled: bool, brand_name: string, welcome_msg: string, primary_color: string, hide_badge: bool}
 */
function gobuildwp_cloud_concierge_config(): array
{
    $defaults = [
        'enabled' => false,
        'brand_name' => '',
        'welcome_msg' => 'Hi! Ask me anything about our site or products.',
        'primary_color' => '#4f46e5',
        'hide_badge' => false,
        'allow_order_lookup' => false,
        'lead_capture_enabled' => true,
    ];
    if (function_exists('wppilot_mcp_disabled') && wppilot_mcp_disabled()) {
        return $defaults;
    }
    if (function_exists('gobuildwp_cloud_pro_flag') && !gobuildwp_cloud_pro_flag('concierge')) {
        return $defaults;
    }
    if (!function_exists('wppilot_cloud_link') || wppilot_cloud_link() === null) {
        return $defaults;
    }
    $raw = get_option(GOBUILDWP_CLOUD_CONCIERGE_OPTION, null);
    if (!is_array($raw) || empty($raw['enabled'])) {
        return $defaults;
    }

    $color = isset($raw['primary_color']) && is_string($raw['primary_color']) && preg_match('/^#[0-9a-fA-F]{6}$/', $raw['primary_color'])
        ? $raw['primary_color']
        : '#4f46e5';

    return [
        'enabled' => true,
        'brand_name' => isset($raw['brand_name']) && is_string($raw['brand_name']) ? gobuildwp_cloud_concierge_trim($raw['brand_name'], 80) : '',
        'welcome_msg' => isset($raw['welcome_msg']) && is_string($raw['welcome_msg']) ? gobuildwp_cloud_concierge_trim($raw['welcome_msg'], 240) : $defaults['welcome_msg'],
        'primary_color' => $color,
        'hide_badge' => !empty($raw['hide_badge']),
        'allow_order_lookup' => !empty($raw['allow_order_lookup']),
        'lead_capture_enabled' => array_key_exists('lead_capture_enabled', $raw) ? !empty($raw['lead_capture_enabled']) : true,
    ];
}

function gobuildwp_cloud_concierge_clear(): void
{
    if (function_exists('gobuildwp_cloud_pro_set_flag')) {
        gobuildwp_cloud_pro_set_flag('concierge', false);
    }
    delete_option(GOBUILDWP_CLOUD_CONCIERGE_OPTION);
}

/**
 * Apply the `concierge` directive returned by Cloud heartbeat or `/cloud/concierge/config`.
 *
 * @param mixed $config
 */
function gobuildwp_cloud_concierge_accept_config($config, string|int $site_id): void
{
    $link = function_exists('wppilot_cloud_link') ? wppilot_cloud_link() : null;
    if ($link === null || (string) $link['site_id'] !== (string) $site_id) {
        return;
    }
    if (!is_array($config) || !array_key_exists('enabled', $config)) {
        return;
    }
    $enabled = $config['enabled'] === true || $config['enabled'] === 1 || $config['enabled'] === '1';
    if (function_exists('gobuildwp_cloud_pro_set_flag')) {
        gobuildwp_cloud_pro_set_flag('concierge', $enabled);
    }
    if (!$enabled) {
        delete_option(GOBUILDWP_CLOUD_CONCIERGE_OPTION);
        return;
    }

    $existing = get_option(GOBUILDWP_CLOUD_CONCIERGE_OPTION, []);
    $existing = is_array($existing) ? $existing : [];
    $color_in = array_key_exists('primary_color', $config) ? $config['primary_color'] : ($existing['primary_color'] ?? '#4f46e5');
    $color = is_string($color_in) && preg_match('/^#[0-9a-fA-F]{6}$/', $color_in)
        ? $color_in
        : '#4f46e5';

    update_option(GOBUILDWP_CLOUD_CONCIERGE_OPTION, [
        'enabled' => true,
        'brand_name' => array_key_exists('brand_name', $config)
            ? (is_string($config['brand_name']) ? gobuildwp_cloud_concierge_trim($config['brand_name'], 80) : '')
            : (is_string($existing['brand_name'] ?? null) ? $existing['brand_name'] : ''),
        'welcome_msg' => array_key_exists('welcome_msg', $config)
            ? (is_string($config['welcome_msg']) ? gobuildwp_cloud_concierge_trim($config['welcome_msg'], 240) : 'Hi! Ask me anything about our site or products.')
            : (is_string($existing['welcome_msg'] ?? null) ? $existing['welcome_msg'] : 'Hi! Ask me anything about our site or products.'),
        'primary_color' => $color,
        'hide_badge' => array_key_exists('hide_badge', $config) ? !empty($config['hide_badge']) : !empty($existing['hide_badge']),
        'allow_order_lookup' => array_key_exists('allow_order_lookup', $config) ? !empty($config['allow_order_lookup']) : !empty($existing['allow_order_lookup']),
        'lead_capture_enabled' => array_key_exists('lead_capture_enabled', $config) ? !empty($config['lead_capture_enabled']) : (array_key_exists('lead_capture_enabled', $existing) ? !empty($existing['lead_capture_enabled']) : true),
    ], false);
}

function gobuildwp_cloud_concierge_register_hooks(): void
{
    if (function_exists('gobuildwp_cloud_pro_flag') && !gobuildwp_cloud_pro_flag('concierge')) {
        return;
    }
    add_action('wp_footer', callback: 'gobuildwp_cloud_concierge_render_widget', priority: 99, accepted_args: 0);
}

/**
 * Inject the tiny async Cloud widget loader ONLY on public frontend pages when Cloud Pro enables it.
 */
function gobuildwp_cloud_concierge_render_widget(): void
{
    if (is_admin()) {
        return;
    }
    $cfg = gobuildwp_cloud_concierge_config();
    if (!$cfg['enabled']) {
        return;
    }
    $link = wppilot_cloud_link();
    if ($link === null) {
        return;
    }
    $base = wppilot_cloud_normalize_url($link['cloud_url']);
    if ($base === '') {
        return;
    }

    $attrs = [
        'async' => true,
        'defer' => true,
        'src' => $base . '/api/concierge/v1/widget.js',
        'data-gobuildwp-concierge' => '1',
        'data-site-id' => (string) $link['site_id'],
        'data-api' => $base . '/api/concierge/v1/chat',
        'data-brand' => $cfg['brand_name'] !== '' ? $cfg['brand_name'] : (string) get_bloginfo('name'),
        'data-welcome' => $cfg['welcome_msg'],
        'data-color' => $cfg['primary_color'],
        'data-hide-badge' => $cfg['hide_badge'] ? '1' : '0',
        'data-order-lookup' => $cfg['allow_order_lookup'] ? '1' : '0',
        'data-lead-capture' => $cfg['lead_capture_enabled'] ? '1' : '0',
    ];
    if (function_exists('wp_print_script_tag')) {
        wp_print_script_tag($attrs);
        return;
    }

    echo '<script async defer src="' . esc_url($attrs['src']) . '" data-gobuildwp-concierge="1" data-site-id="' . esc_attr($attrs['data-site-id']) . '" data-api="' . esc_attr($attrs['data-api']) . '" data-brand="' . esc_attr($attrs['data-brand']) . '" data-welcome="' . esc_attr($attrs['data-welcome']) . '" data-color="' . esc_attr($attrs['data-color']) . '" data-hide-badge="' . esc_attr($attrs['data-hide-badge']) . '" data-order-lookup="' . esc_attr($attrs['data-order-lookup']) . '" data-lead-capture="' . esc_attr($attrs['data-lead-capture']) . '"></script>' . "\n";
}

/**
 * Cloud REST route: POST /gobuildwp/v1/cloud/concierge/config (linked Cloud token only).
 */
function gobuildwp_cloud_rest_post_concierge_config(WP_REST_Request $request): WP_REST_Response
{
    $link = wppilot_cloud_link();
    if ($link === null) {
        return new WP_REST_Response(['error' => 'not_linked'], 409);
    }
    $params = $request->get_json_params();
    if (!is_array($params) || !array_key_exists('enabled', $params)) {
        return new WP_REST_Response(['error' => 'missing_enabled'], 400);
    }
    gobuildwp_cloud_concierge_accept_config($params, $link['site_id']);
    return new WP_REST_Response(['ok' => true, 'config' => gobuildwp_cloud_concierge_config()], 200);
}

/**
 * Cloud REST route: GET /gobuildwp/v1/cloud/concierge-sync (linked Cloud token only).
 * Exports strictly PUBLIC published posts/pages/products (never drafts, private, or password-protected posts).
 */
function gobuildwp_cloud_rest_concierge_sync(WP_REST_Request $request): WP_REST_Response
{
    $page = max(1, (int) $request->get_param('page'));
    $per_page = max(1, min(50, (int) ($request->get_param('per_page') ?: 25)));
    $post_types = ['post', 'page'];
    if (function_exists('wc_get_product')) {
        $post_types[] = 'product';
    }

    $query = new WP_Query([
        'post_type' => $post_types,
        'post_status' => 'publish',
        'has_password' => false,
        'ignore_sticky_posts' => true,
        'posts_per_page' => $per_page,
        'paged' => $page,
        'orderby' => 'modified',
        'order' => 'DESC',
        'no_found_rows' => false,
    ]);

    $items = [];
    foreach ($query->posts as $post) {
        if (!$post instanceof WP_Post) {
            continue;
        }
        if ($post->post_password !== '') {
            continue;
        }
        $body = trim(preg_replace('/\s+/', ' ', wp_strip_all_tags(strip_shortcodes((string) $post->post_content))) ?? '');
        $meta = ['post_type' => $post->post_type];

        if ($post->post_type === 'product' && function_exists('wc_get_product')) {
            $product = wc_get_product($post->ID);
            if ($product && is_object($product)) {
                if (method_exists($product, 'get_catalog_visibility') && (string) $product->get_catalog_visibility() === 'hidden') {
                    continue;
                }
                $meta['price'] = method_exists($product, 'get_price') ? (string) $product->get_price() : '';
                $meta['regular_price'] = method_exists($product, 'get_regular_price') ? (string) $product->get_regular_price() : '';
                $meta['stock_status'] = method_exists($product, 'get_stock_status') ? (string) $product->get_stock_status() : '';
                $meta['sku'] = method_exists($product, 'get_sku') ? (string) $product->get_sku() : '';
                $meta['currency'] = function_exists('get_woocommerce_currency') ? (string) get_woocommerce_currency() : 'USD';
                $meta['add_to_cart_url'] = add_query_arg('add-to-cart', $post->ID, home_url('/'));
                if (method_exists($product, 'get_short_description')) {
                    $short = trim(wp_strip_all_tags((string) $product->get_short_description()));
                    if ($short !== '') {
                        $body = $short . "\n" . $body;
                    }
                }
            }
        }

        $items[] = [
            'wp_object_type' => $post->post_type,
            'wp_object_id' => (string) $post->ID,
            'url' => (string) get_permalink($post->ID),
            'title' => gobuildwp_cloud_concierge_trim((string) $post->post_title, 240),
            'body' => gobuildwp_cloud_concierge_trim($body, 8000),
            'meta' => $meta,
            'modified_gmt' => (string) $post->post_modified_gmt,
        ];
    }

    return new WP_REST_Response([
        'ok' => true,
        'page' => $page,
        'total_pages' => (int) $query->max_num_pages,
        'items' => $items,
    ], 200);
}

/**
 * Cloud REST route: POST /gobuildwp/v1/cloud/concierge-order-status (linked Cloud token only).
 * Verifies exact order_id + billing_email match and returns strictly non-PII status summary.
 */
function gobuildwp_cloud_rest_concierge_order_status(WP_REST_Request $request): WP_REST_Response
{
    $cfg = gobuildwp_cloud_concierge_config();
    if (!$cfg['enabled']) {
        return new WP_REST_Response(['ok' => false, 'error' => 'concierge_disabled'], 403);
    }
    if (!function_exists('wc_get_order')) {
        return new WP_REST_Response(['ok' => false, 'error' => 'woocommerce_inactive'], 400);
    }
    $params = $request->get_json_params();
    $order_id = is_array($params) ? (int) ($params['order_id'] ?? 0) : 0;
    $email = is_array($params) && isset($params['email']) && is_string($params['email']) ? strtolower(trim($params['email'])) : '';
    if ($order_id <= 0 || $email === '' || !is_email($email)) {
        return new WP_REST_Response(['ok' => false, 'error' => 'invalid_input'], 400);
    }

    $order = wc_get_order($order_id);
    if (!$order || !is_object($order) || !method_exists($order, 'get_billing_email')) {
        return new WP_REST_Response(['ok' => false, 'error' => 'not_found'], 404);
    }

    $stored = strtolower(trim((string) $order->get_billing_email()));
    if ($stored === '' || !hash_equals($stored, $email)) {
        return new WP_REST_Response(['ok' => false, 'error' => 'not_found'], 404);
    }

    $items = [];
    if (method_exists($order, 'get_items')) {
        foreach ($order->get_items() as $item) {
            if (is_object($item) && method_exists($item, 'get_name') && method_exists($item, 'get_quantity')) {
                $items[] = [
                    'name' => gobuildwp_cloud_concierge_trim((string) $item->get_name(), 120),
                    'qty' => (int) $item->get_quantity(),
                ];
            }
        }
    }

    return new WP_REST_Response([
        'ok' => true,
        'order_id' => $order_id,
        'status' => method_exists($order, 'get_status') ? (string) $order->get_status() : 'unknown',
        'total' => method_exists($order, 'get_total') ? (string) $order->get_total() : '',
        'currency' => method_exists($order, 'get_currency') ? (string) $order->get_currency() : '',
        'date_created' => method_exists($order, 'get_date_created') && $order->get_date_created() ? $order->get_date_created()->date('Y-m-d') : null,
        'items' => array_slice($items, 0, 20),
    ], 200);
}
