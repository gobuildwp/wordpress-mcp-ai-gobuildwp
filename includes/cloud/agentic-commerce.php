<?php

// SPDX-FileCopyrightText: 2026 GoBuildWP <dev@gobuildwp.com>
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

/**
 * Cloud Pro Feature #4: Agentic Commerce (UCP /.well-known/ucp + ACP) & WebMCP Connector.
 *
 * Strictly dormant until linked to GoBuildWP Cloud AND enabled by a paid Cloud Pro
 * workspace (`agentic_commerce.enabled = true`). Serves rewrite-free `/.well-known/ucp`
 * JSON via `template_redirect` (works on OpenLiteSpeed, Nginx, and Apache without .htaccess)
 * and registers progressive `navigator.modelContext` WebMCP browser tools when enabled.
 */

if (!defined('ABSPATH')) {
    exit();
}

const GOBUILDWP_CLOUD_AGENTIC_OPTION = 'gobuildwp_cloud_agentic_config';

function gobuildwp_cloud_agentic_trim(string $text, int $max): string
{
    $clean = trim(wp_strip_all_tags($text));
    if (function_exists('mb_strlen') && function_exists('mb_substr')) {
        return mb_strlen($clean, 'UTF-8') > $max ? mb_substr($clean, 0, $max, 'UTF-8') : $clean;
    }
    return strlen($clean) > $max ? substr($clean, 0, $max) : $clean;
}

/**
 * @return array{enabled: bool, ucp_enabled: bool, webmcp_enabled: bool, edge_catalog_url: string}
 */
function gobuildwp_cloud_agentic_config(): array
{
    $defaults = [
        'enabled' => false,
        'ucp_enabled' => false,
        'webmcp_enabled' => false,
        'edge_catalog_url' => '',
    ];
    if (function_exists('wppilot_mcp_disabled') && wppilot_mcp_disabled()) {
        return $defaults;
    }
    if (function_exists('gobuildwp_cloud_pro_flag') && !gobuildwp_cloud_pro_flag('agentic')) {
        return $defaults;
    }
    if (!function_exists('wppilot_cloud_link') || wppilot_cloud_link() === null) {
        return $defaults;
    }
    $raw = get_option(GOBUILDWP_CLOUD_AGENTIC_OPTION, null);
    if (!is_array($raw) || empty($raw['enabled'])) {
        return $defaults;
    }

    $edge_raw = isset($raw['edge_catalog_url']) && is_string($raw['edge_catalog_url']) ? trim($raw['edge_catalog_url']) : '';
    $edge = $edge_raw !== '' && str_starts_with(strtolower($edge_raw), 'https://')
        ? substr(esc_url_raw($edge_raw, ['https']), 0, 400)
        : '';

    return [
        'enabled' => true,
        'ucp_enabled' => !empty($raw['ucp_enabled']),
        'webmcp_enabled' => !empty($raw['webmcp_enabled']),
        'edge_catalog_url' => $edge,
    ];
}

function gobuildwp_cloud_agentic_clear(): void
{
    if (function_exists('gobuildwp_cloud_pro_set_flag')) {
        gobuildwp_cloud_pro_set_flag('agentic', false);
    }
    delete_option(GOBUILDWP_CLOUD_AGENTIC_OPTION);
}

/**
 * @param mixed $config
 */
function gobuildwp_cloud_agentic_accept_config($config, string|int $site_id): void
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
        gobuildwp_cloud_pro_set_flag('agentic', $enabled);
    }
    if (!$enabled) {
        delete_option(GOBUILDWP_CLOUD_AGENTIC_OPTION);
        return;
    }
    $existing = get_option(GOBUILDWP_CLOUD_AGENTIC_OPTION, []);
    $existing = is_array($existing) ? $existing : [];
    if (array_key_exists('edge_catalog_url', $config)) {
        $edge_raw = is_string($config['edge_catalog_url']) ? trim($config['edge_catalog_url']) : '';
        $edge = $edge_raw !== '' && str_starts_with(strtolower($edge_raw), 'https://')
            ? substr(esc_url_raw($edge_raw, ['https']), 0, 400)
            : '';
    } else {
        $edge = is_string($existing['edge_catalog_url'] ?? null) ? $existing['edge_catalog_url'] : '';
    }

    update_option(GOBUILDWP_CLOUD_AGENTIC_OPTION, [
        'enabled' => true,
        'ucp_enabled' => array_key_exists('ucp_enabled', $config) ? (bool) $config['ucp_enabled'] : (bool) ($existing['ucp_enabled'] ?? true),
        'webmcp_enabled' => array_key_exists('webmcp_enabled', $config) ? (bool) $config['webmcp_enabled'] : (bool) ($existing['webmcp_enabled'] ?? true),
        'edge_catalog_url' => $edge,
    ], false);
}

function gobuildwp_cloud_agentic_register_hooks(): void
{
    if (function_exists('gobuildwp_cloud_pro_flag') && !gobuildwp_cloud_pro_flag('agentic')) {
        return;
    }
    add_action('parse_request', callback: 'gobuildwp_cloud_agentic_serve_ucp', priority: 1, accepted_args: 0);
    add_action('wp_footer', callback: 'gobuildwp_cloud_agentic_render_webmcp', priority: 98, accepted_args: 0);
}

/**
 * Build the UCP 2026-01-11 JSON discovery manifest for this WordPress/WooCommerce site.
 *
 * @return array<string, mixed>
 */
function gobuildwp_cloud_agentic_build_ucp_manifest(string $edge_catalog_url = ''): array
{
    $home = rtrim((string) home_url('/'), '/');
    $catalog_endpoint = $edge_catalog_url !== '' ? $edge_catalog_url : ($home . '/?rest_route=/wc/store/v1/products');
    $checkout_url = function_exists('wc_get_checkout_url') ? (string) wc_get_checkout_url() : ($home . '/checkout/');
    $privacy_url = function_exists('get_privacy_policy_url') ? (string) get_privacy_policy_url() : '';

    $handlers = [];
    if (function_exists('WC') && is_object(WC()) && method_exists(WC(), 'payment_gateways')) {
        $pg = WC()->payment_gateways();
        if (is_object($pg) && method_exists($pg, 'payment_gateways')) {
            foreach ((array) $pg->payment_gateways() as $id => $gw) {
                if (!is_object($gw) || (($gw->enabled ?? '') !== 'yes')) {
                    continue;
                }
                $handlers[] = [
                    'name' => 'wp.woocommerce.' . preg_replace('/[^a-z0-9_.-]/i', '_', (string) $id),
                    'title' => method_exists($gw, 'get_title') ? wp_strip_all_tags((string) $gw->get_title()) : (string) $id,
                ];
            }
        }
    }

    return [
        'ucp' => [
            'version' => '2026-01-11',
            'merchant' => [
                'name' => (string) get_bloginfo('name'),
                'url' => $home,
                'privacy_policy_url' => $privacy_url !== '' ? $privacy_url : null,
            ],
            'services' => [
                'dev.ucp.shopping' => [
                    'version' => '2026-01-11',
                    'spec' => 'https://ucp.dev/specification/overview',
                    'rest' => [
                        'schema' => 'https://ucp.dev/services/shopping/rest.openapi.json',
                        'endpoint' => $catalog_endpoint,
                    ],
                ],
            ],
            'capabilities' => [
                [
                    'name' => 'dev.ucp.shopping.catalog',
                    'version' => '2026-01-11',
                    'spec' => 'https://ucp.dev/specification/catalog',
                ],
                [
                    'name' => 'dev.ucp.shopping.checkout_handoff',
                    'version' => '2026-01-11',
                    'spec' => 'https://ucp.dev/specification/checkout',
                    'checkout_url' => $checkout_url,
                ],
            ],
            'payment_handlers' => array_slice($handlers, 0, 12),
        ],
    ];
}

/**
 * Rewrite-free `/.well-known/ucp` responder (active ONLY when Cloud Pro enables it).
 */
function gobuildwp_cloud_agentic_serve_ucp(): void
{
    $raw_uri = isset($_SERVER['REQUEST_URI']) && is_string($_SERVER['REQUEST_URI']) ? wp_unslash($_SERVER['REQUEST_URI']) : '';
    $path = rtrim((string) wp_parse_url($raw_uri, PHP_URL_PATH), '/');
    $home_path = rtrim((string) wp_parse_url((string) home_url('/'), PHP_URL_PATH), '/');
    if ($home_path !== '' && strncasecmp($path, $home_path . '/', strlen($home_path) + 1) === 0) {
        $path = substr($path, strlen($home_path));
    }
    if (str_starts_with(strtolower($path), '/index.php/')) {
        $path = substr($path, strlen('/index.php'));
    }
    $path_lower = strtolower($path);
    if ($path_lower !== '/.well-known/ucp' && $path_lower !== '/.well-known/ucp.json') {
        return;
    }
    $cfg = gobuildwp_cloud_agentic_config();
    if (!$cfg['enabled'] || !$cfg['ucp_enabled']) {
        return;
    }

    $method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
    if ($method === 'OPTIONS') {
        status_header(204);
        header('Access-Control-Allow-Origin: *');
        header('Access-Control-Allow-Methods: GET, HEAD, OPTIONS');
        exit();
    }
    if ($method !== 'GET' && $method !== 'HEAD') {
        status_header(405);
        header('Allow: GET, HEAD, OPTIONS');
        exit();
    }

    $manifest = gobuildwp_cloud_agentic_build_ucp_manifest($cfg['edge_catalog_url']);
    status_header(200);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: public, max-age=300');
    header('Access-Control-Allow-Origin: *');
    if ($method !== 'HEAD') {
        echo wp_json_encode($manifest, JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
    }
    exit();
}

/**
 * Progressive WebMCP (`navigator.modelContext`) client-side tool registration (Cloud Pro enabled only).
 */
function gobuildwp_cloud_agentic_render_webmcp(): void
{
    if (is_admin()) {
        return;
    }
    $cfg = gobuildwp_cloud_agentic_config();
    if (!$cfg['enabled'] || !$cfg['webmcp_enabled']) {
        return;
    }
    $home = rtrim((string) home_url('/'), '/');
    $has_woo = function_exists('wc_get_product');
    $payload = wp_json_encode(['home' => $home, 'woo' => $has_woo], JSON_UNESCAPED_SLASHES | JSON_HEX_TAG);
    if (!is_string($payload)) {
        return;
    }
    $js = "(function(){if(!navigator.modelContext||typeof navigator.modelContext.registerTool!=='function')return;var C=" . $payload . ";navigator.modelContext.registerTool({name:'site_search',description:'Search public posts and pages on this WordPress site.',inputSchema:{type:'object',properties:{query:{type:'string'}},required:['query']},execute:async function(a){var r=await fetch(C.home+'/?rest_route=/wp/v2/search&per_page=8&search='+encodeURIComponent(a.query||''));return{content:[{type:'text',text:await r.text()}]};}});if(C.woo){navigator.modelContext.registerTool({name:'woo_search_products',description:'Search public products, prices and stock in this WooCommerce store.',inputSchema:{type:'object',properties:{query:{type:'string'}},required:['query']},execute:async function(a){var r=await fetch(C.home+'/?rest_route=/wc/store/v1/products&per_page=8&search='+encodeURIComponent(a.query||''));return{content:[{type:'text',text:await r.text()}]};}});navigator.modelContext.registerTool({name:'woo_add_to_cart',description:'Get a safe add-to-cart handoff URL for a WooCommerce product id.',inputSchema:{type:'object',properties:{product_id:{type:'integer'}},required:['product_id']},execute:async function(a){var id=parseInt(a.product_id,10)||0;return{content:[{type:'text',text:JSON.stringify({add_to_cart_url:C.home+'/?add-to-cart='+id})}]};}});}})();";
    if (function_exists('wp_print_inline_script_tag')) {
        wp_print_inline_script_tag($js, ['data-gobuildwp-webmcp' => '1']);
        return;
    }
    echo '<script data-gobuildwp-webmcp="1">' . $js . "</script>\n";
}

/**
 * Cloud REST route: POST /gobuildwp/v1/cloud/agentic-commerce/config (linked Cloud token only).
 */
function gobuildwp_cloud_rest_post_agentic_config(WP_REST_Request $request): WP_REST_Response
{
    $link = wppilot_cloud_link();
    if ($link === null) {
        return new WP_REST_Response(['error' => 'not_linked'], 409);
    }
    $params = $request->get_json_params();
    if (!is_array($params) || !array_key_exists('enabled', $params)) {
        return new WP_REST_Response(['error' => 'missing_enabled'], 400);
    }
    gobuildwp_cloud_agentic_accept_config($params, $link['site_id']);
    return new WP_REST_Response(['ok' => true, 'config' => gobuildwp_cloud_agentic_config()], 200);
}

/**
 * Cloud REST route: GET /gobuildwp/v1/cloud/ucp-catalog (linked Cloud token only).
 * Exports strictly public WooCommerce catalog items for Cloud's edge-cached UCP/ACP feed.
 */
function gobuildwp_cloud_rest_get_ucp_catalog(WP_REST_Request $request): WP_REST_Response
{
    if (!function_exists('wc_get_products')) {
        return new WP_REST_Response(['ok' => true, 'woocommerce' => false, 'products' => []], 200);
    }

    $limit = max(1, min(200, (int) ($request->get_param('limit') ?: 100)));
    $currency = function_exists('get_woocommerce_currency') ? (string) get_woocommerce_currency() : 'USD';
    $products = wc_get_products(['status' => 'publish', 'visibility' => 'visible', 'limit' => $limit, 'orderby' => 'modified', 'order' => 'DESC']);
    $out = [];
    if (is_array($products)) {
        foreach ($products as $p) {
            if (!is_object($p) || !method_exists($p, 'get_id')) {
                continue;
            }
            if (method_exists($p, 'get_catalog_visibility') && (string) $p->get_catalog_visibility() === 'hidden') {
                continue;
            }
            $id = (int) $p->get_id();
            if (function_exists('get_post_field') && (string) get_post_field('post_password', $id) !== '') {
                continue;
            }
            $out[] = [
                'id' => (string) $id,
                'sku' => method_exists($p, 'get_sku') ? (string) $p->get_sku() : '',
                'gtin' => method_exists($p, 'get_global_unique_id') ? (string) $p->get_global_unique_id() : '',
                'title' => method_exists($p, 'get_name') ? gobuildwp_cloud_agentic_trim((string) $p->get_name(), 240) : '',
                'description' => method_exists($p, 'get_short_description') ? gobuildwp_cloud_agentic_trim((string) $p->get_short_description(), 600) : '',
                'price' => method_exists($p, 'get_price') ? (string) $p->get_price() : '',
                'currency' => $currency,
                'stock_status' => method_exists($p, 'get_stock_status') ? (string) $p->get_stock_status() : 'instock',
                'url' => (string) get_permalink($id),
                'add_to_cart_url' => add_query_arg('add-to-cart', $id, home_url('/')),
            ];
        }
    }

    return new WP_REST_Response([
        'ok' => true,
        'woocommerce' => true,
        'currency' => $currency,
        'count' => count($out),
        'products' => $out,
    ], 200);
}
