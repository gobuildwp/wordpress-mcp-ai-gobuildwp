<?php

// SPDX-FileCopyrightText: 2026 GoBuildWP <dev@gobuildwp.com>
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

/**
 * The routes the Cloud calls on this site, §4.
 *
 * All accept exactly one credential: the access token this site gave the
 * Cloud in §3. Not another GoBuildWP token, not an administrator's cookie or
 * application password - a token for some other client must not be able to
 * read the Cloud's status or, worse, unlink it. The OAuth middleware lets a
 * token identity reach /wppilot/v1/cloud/* and /gobuildwp/v1/cloud/* at all;
 * the permission callback here is what narrows that to the linked token.
 */

if (!defined('ABSPATH')) {
    exit();
}

function wppilot_cloud_register_routes(): void
{
    register_rest_route('wppilot/v1', '/cloud/status', [
        'methods' => 'GET',
        'callback' => 'wppilot_cloud_rest_status',
        'permission_callback' => 'wppilot_cloud_rest_permission',
    ]);

    register_rest_route('wppilot/v1', '/cloud/policy', [
        'methods' => 'POST',
        'callback' => 'wppilot_cloud_rest_policy',
        'permission_callback' => 'wppilot_cloud_rest_permission',
    ]);

    register_rest_route('wppilot/v1', '/cloud/retention', [
        'methods' => 'POST',
        'callback' => 'gobuildwp_cloud_rest_retention',
        'permission_callback' => 'wppilot_cloud_rest_permission',
    ]);

    register_rest_route('wppilot/v1', '/cloud/unlink', [
        'methods' => 'POST',
        'callback' => 'wppilot_cloud_rest_unlink',
        'permission_callback' => 'wppilot_cloud_rest_permission',
    ]);

    register_rest_route('wppilot/v1', '/cloud/whitelabel', [
        [
            'methods' => 'GET',
            'callback' => 'wppilot_cloud_rest_get_whitelabel',
            'permission_callback' => 'wppilot_cloud_rest_permission',
        ],
        [
            'methods' => 'POST',
            'callback' => 'wppilot_cloud_rest_post_whitelabel',
            'permission_callback' => 'wppilot_cloud_rest_permission',
        ],
    ]);

    register_rest_route('wppilot/v1', '/cloud/presets', [
        [
            'methods' => 'GET',
            'callback' => 'wppilot_cloud_rest_get_presets',
            'permission_callback' => 'wppilot_cloud_rest_permission',
        ],
        [
            'methods' => 'POST',
            'callback' => 'wppilot_cloud_rest_post_presets',
            'permission_callback' => 'wppilot_cloud_rest_permission',
        ],
    ]);

    register_rest_route('gobuildwp/v1', '/cloud/inventory', [
        'methods' => 'GET',
        'callback' => 'gobuildwp_cloud_rest_inventory',
        'permission_callback' => 'wppilot_cloud_rest_permission',
    ]);

    register_rest_route('gobuildwp/v1', '/cloud/errors', [
        'methods' => 'GET',
        'callback' => 'gobuildwp_cloud_rest_errors',
        'permission_callback' => 'wppilot_cloud_rest_permission',
    ]);

    register_rest_route('gobuildwp/v1', '/cloud/activity', [
        'methods' => 'GET',
        'callback' => 'gobuildwp_cloud_rest_get_activity',
        'permission_callback' => 'wppilot_cloud_rest_permission',
    ]);

    register_rest_route('gobuildwp/v1', '/cloud/activity/config', [
        'methods' => 'POST',
        'callback' => 'gobuildwp_cloud_rest_post_activity_config',
        'permission_callback' => 'wppilot_cloud_rest_write_permission',
    ]);

    register_rest_route('gobuildwp/v1', '/cloud/profile', [
        'methods' => 'POST',
        'callback' => 'gobuildwp_cloud_rest_profile',
        'permission_callback' => 'wppilot_cloud_rest_permission',
    ]);

    register_rest_route('gobuildwp/v1', '/cloud/profile-fix', [
        'methods' => 'POST',
        'callback' => 'gobuildwp_cloud_rest_profile_fix',
        'permission_callback' => 'wppilot_cloud_rest_write_permission',
    ]);

    register_rest_route('gobuildwp/v1', '/cloud/concierge/config', [
        'methods' => 'POST',
        'callback' => 'gobuildwp_cloud_rest_post_concierge_config',
        'permission_callback' => 'wppilot_cloud_rest_write_permission',
    ]);

    register_rest_route('gobuildwp/v1', '/cloud/concierge-sync', [
        'methods' => 'GET',
        'callback' => 'gobuildwp_cloud_rest_concierge_sync',
        'permission_callback' => 'wppilot_cloud_rest_permission',
    ]);

    register_rest_route('gobuildwp/v1', '/cloud/concierge-order-status', [
        'methods' => 'POST',
        'callback' => 'gobuildwp_cloud_rest_concierge_order_status',
        'permission_callback' => 'wppilot_cloud_rest_permission',
    ]);

    register_rest_route('gobuildwp/v1', '/cloud/agentic-commerce/config', [
        'methods' => 'POST',
        'callback' => 'gobuildwp_cloud_rest_post_agentic_config',
        'permission_callback' => 'wppilot_cloud_rest_write_permission',
    ]);

    register_rest_route('gobuildwp/v1', '/cloud/ucp-catalog', [
        'methods' => 'GET',
        'callback' => 'gobuildwp_cloud_rest_get_ucp_catalog',
        'permission_callback' => 'wppilot_cloud_rest_permission',
    ]);
}

/**
 * Only the linked token may call these routes.
 *
 * 401 when nothing authenticated the request, 403 for any credential that is
 * not the linked token - including the right token after the link is gone.
 */
function wppilot_cloud_rest_permission(): bool|WP_Error
{
    $presented = function_exists('wppilot_current_token_id') ? wppilot_current_token_id() : 0;

    if (wppilot_cloud_token_is_linked($presented, wppilot_cloud_link())) {
        return true;
    }

    if (get_current_user_id() <= 0) {
        return new WP_Error('rest_not_logged_in', __('GoBuildWP Cloud authentication required.', domain: 'wppilot'), [
            'status' => 401,
        ]);
    }

    return new WP_Error('wppilot_cloud_forbidden', __('Only the access token paired with GoBuildWP Cloud may use this route.', domain: 'wppilot'), [
        'status' => 403,
    ]);
}

/**
 * Mutating Cloud Pro routes require the linked token, a non-readonly safety profile, and a verified Cloud signature.
 */
function wppilot_cloud_rest_write_permission(): bool|WP_Error
{
    $base = wppilot_cloud_rest_permission();
    if ($base !== true) {
        return $base;
    }

    if (function_exists('wppilot_cloud_safety_profile') && wppilot_cloud_safety_profile() === 'readonly') {
        return new WP_Error('wppilot_cloud_readonly', __('The GoBuildWP Cloud token is limited to Read Only on this site.', domain: 'wppilot'), [
            'status' => 403,
        ]);
    }

    if (function_exists('gobuildwp_cloud_request_verified') && !gobuildwp_cloud_request_verified()) {
        return new WP_Error('wppilot_cloud_signature_required', __('Mutating GoBuildWP Cloud requests require a verified Cloud signature.', domain: 'wppilot'), [
            'status' => 403,
        ]);
    }

    return true;
}

/**
 * The safety profile the Cloud's calls run under: the site's, lowered by the
 * ceiling the Cloud's token was minted with.
 *
 * Asked outside a token request too (the heartbeat runs on cron), which is why
 * this reads the linked token's ceiling rather than the request's.
 */
function wppilot_cloud_safety_profile(): string
{
    // Read Mode holds the Cloud to reads like every other connection.
    if (function_exists('wppilot_read_mode_enabled') && wppilot_read_mode_enabled()) {
        return 'readonly';
    }

    $site = wppilot_get_safety_profile();
    $link = wppilot_cloud_link();
    $policy = $link !== null && function_exists('wppilot_token_policy') ? wppilot_token_policy($link['token_id']) : null;
    $ceiling = $policy['ceiling'] ?? '';

    return $ceiling !== '' && wppilot_safety_profile_rank($ceiling) < wppilot_safety_profile_rank($site)
        ? $ceiling
        : $site;
}

/**
 * GET /wppilot/v1/cloud/status.
 */
function wppilot_cloud_rest_status(): WP_REST_Response|WP_Error
{
    $link = wppilot_cloud_link();
    if ($link === null) {
        return new WP_Error('wppilot_cloud_forbidden', __('This site is not connected to GoBuildWP Cloud.', domain: 'wppilot'), [
            'status' => 403,
        ]);
    }

    $versions = wppilot_cloud_versions();

    $status = [
        'site_id' => $link['site_id'],
        'plugin_version' => $versions['plugin'],
        'wp_version' => $versions['wp'],
        'php_version' => $versions['php'],
        'pro_version' => $versions['pro'],
        'safety_profile' => wppilot_cloud_safety_profile(),
        // {paused, pinned, by, at}: a person paused every agent here; resume needs a person on the site.
        'agents_paused' => function_exists('wppilot_agents_pause_status') ? wppilot_agents_pause_status() : null,
        // Requests Cloud jobs queued here for a person to approve, and where each stands.
        'cloud_approvals' => function_exists('wppilot_cloud_approvals_status') ? wppilot_cloud_approvals_status() : [],
        'abilities_enabled' => (bool) wppilot_is_enabled(),
        'home_url' => home_url(),
        'updates' => wppilot_cloud_pending_updates(),
        'backup' => wppilot_cloud_backup_summary(),
        'policy' => wppilot_cloud_policy_status(),
        // Moves whenever what is installed or active changes; the Cloud then fetches
        // GET /gobuildwp/v1/cloud/inventory. See inventory.php.
        'inventory_hash' => gobuildwp_cloud_inventory_hash(),
        // enforced once the Cloud's key is stored; unavailable where PHP cannot verify Ed25519.
        'cloud_signing' => gobuildwp_cloud_signing_status(),
        // Hours a new restore point is kept; the Cloud sends cloud/retention when its plan differs.
        'snapshot_hours' => function_exists('wppilot_restore_point_hours') ? wppilot_restore_point_hours() : 0,
        'mcp_preset' => function_exists('wppilot_mcp_get_preset') ? wppilot_mcp_get_preset(0) : 'full',
        'whitelabel' => function_exists('wppilot_whitelabel_settings') ? wppilot_whitelabel_settings() : null,
    ];
    // Still no key: the heartbeat queued here brings it within one more status check, not the hour.
    gobuildwp_cloud_heartbeat_for_key();
    // The site-issues kit's summary: counts, newest fatal, newest few issues. Left out (not null)
    // when the kit is not loaded, which is what older plugins send too.
    if (function_exists('WPPilot\Kits\SiteIssues\cloud_summary')) {
        $status['issues'] = \WPPilot\Kits\SiteIssues\cloud_summary();
    }

    return new WP_REST_Response($status, 200);
}

/**
 * GET /gobuildwp/v1/cloud/errors?after=<cursor>: every PHP error, warning and failed email, task,
 * query or API call the site recorded, in full, oldest change first and at most 50 at a time.
 */
function gobuildwp_cloud_rest_errors(WP_REST_Request $request): WP_REST_Response|WP_Error
{
    if (!function_exists('WPPilot\Kits\SiteIssues\export_after')) {
        return new WP_Error('gobuildwp_cloud_errors_unavailable', 'This site does not keep an error log.', ['status' => 404]);
    }
    $after = $request->get_param('after');
    return new WP_REST_Response(\WPPilot\Kits\SiteIssues\export_after(is_string($after) ? $after : ''), 200);
}

/**
 * POST /wppilot/v1/cloud/retention. Body: {"hours": 1-168}, the undo window the site's Cloud plan
 * pays for. Signed like every Cloud write. Restore points already taken keep their expiry.
 */
function gobuildwp_cloud_rest_retention(WP_REST_Request $request): WP_REST_Response|WP_Error
{
    if (wppilot_cloud_link() === null) {
        return new WP_Error('wppilot_cloud_forbidden', __('This site is not connected to GoBuildWP Cloud.', domain: 'wppilot'), ['status' => 403]);
    }
    $body = $request->get_json_params();
    $hours = is_array($body) ? ($body['hours'] ?? null) : null;
    if (!is_int($hours) || !function_exists('wppilot_restore_point_set_hours')) {
        return new WP_Error('wppilot_cloud_retention_invalid', 'Send {"hours": <whole number of hours>}.', ['status' => 400]);
    }

    return new WP_REST_Response(['snapshot_hours' => wppilot_restore_point_set_hours($hours)], 200);
}

/**
 * GET /gobuildwp/v1/cloud/inventory: installed plugins, themes, core, mu-plugins
 * and drop-ins, with the hash the status answer carries.
 */
function gobuildwp_cloud_rest_inventory(): WP_REST_Response|WP_Error
{
    if (wppilot_cloud_link() === null) {
        return new WP_Error('wppilot_cloud_forbidden', __('This site is not connected to GoBuildWP Cloud.', domain: 'wppilot'), [
            'status' => 403,
        ]);
    }

    $inventory = gobuildwp_cloud_inventory();
    // From these items, and cached, so the next status answer carries the same hash.
    $inventory['inventory_hash'] = gobuildwp_cloud_inventory_remember(gobuildwp_cloud_inventory_hash_of($inventory['items'], $inventory));

    return new WP_REST_Response($inventory, 200);
}

/**
 * POST /wppilot/v1/cloud/unlink: the Cloud disconnected the site from its side.
 *
 * No call back to the Cloud - it started this.
 */
function wppilot_cloud_rest_unlink(): WP_REST_Response
{
    $link = wppilot_cloud_link();
    if ($link !== null) {
        wppilot_cloud_revoke_token($link['token_id']);
        wppilot_cloud_clear_link();
    }

    return new WP_REST_Response(['ok' => true], 200);
}

/**
 * GET /wppilot/v1/cloud/whitelabel: read the site's current white-label settings.
 */
function wppilot_cloud_rest_get_whitelabel(): WP_REST_Response|WP_Error
{
    if (wppilot_cloud_link() === null) {
        return new WP_Error('wppilot_cloud_forbidden', __('This site is not connected to GoBuildWP Cloud.', domain: 'wppilot'), [
            'status' => 403,
        ]);
    }

    $settings = function_exists('wppilot_whitelabel_settings') ? wppilot_whitelabel_settings() : [];

    return new WP_REST_Response(['whitelabel' => $settings], 200);
}

/**
 * POST /wppilot/v1/cloud/whitelabel: apply fleet-wide white-label settings pushed from Cloud.
 */
function wppilot_cloud_rest_post_whitelabel(WP_REST_Request $request): WP_REST_Response|WP_Error
{
    if (wppilot_cloud_link() === null) {
        return new WP_Error('wppilot_cloud_forbidden', __('This site is not connected to GoBuildWP Cloud.', domain: 'wppilot'), [
            'status' => 403,
        ]);
    }

    $body = $request->get_json_params();
    if (!is_array($body)) {
        return new WP_Error('wppilot_whitelabel_invalid', __('Send white-label settings as a JSON object.', domain: 'wppilot'), [
            'status' => 400,
        ]);
    }

    if (!function_exists('wppilot_whitelabel_save')) {
        return new WP_Error('wppilot_whitelabel_unavailable', __('White-labeling is unavailable on this site.', domain: 'wppilot'), [
            'status' => 501,
        ]);
    }

    $saved = wppilot_whitelabel_save($body);

    return new WP_REST_Response(['ok' => true, 'whitelabel' => $saved], 200);
}

/**
 * GET /wppilot/v1/cloud/presets: list available MCP tool presets and the site's active preset.
 */
function wppilot_cloud_rest_get_presets(WP_REST_Request $request): WP_REST_Response|WP_Error
{
    if (wppilot_cloud_link() === null) {
        return new WP_Error('wppilot_cloud_forbidden', __('This site is not connected to GoBuildWP Cloud.', domain: 'wppilot'), [
            'status' => 403,
        ]);
    }

    $token_id_param = $request->get_param('token_id');
    $token_id = is_numeric($token_id_param) ? (int) $token_id_param : 0;

    return new WP_REST_Response([
        'default_preset' => function_exists('wppilot_mcp_get_preset') ? wppilot_mcp_get_preset(0) : 'full',
        'active_preset' => function_exists('wppilot_mcp_get_preset') ? wppilot_mcp_get_preset($token_id > 0 ? $token_id : 0) : 'full',
        'presets' => function_exists('wppilot_mcp_presets') ? wppilot_mcp_presets() : [],
        'token_presets' => function_exists('wppilot_mcp_token_presets') ? wppilot_mcp_token_presets() : [],
    ], 200);
}

/**
 * POST /wppilot/v1/cloud/presets: update the site-wide or per-token MCP tool preset.
 */
function wppilot_cloud_rest_post_presets(WP_REST_Request $request): WP_REST_Response|WP_Error
{
    if (wppilot_cloud_link() === null) {
        return new WP_Error('wppilot_cloud_forbidden', __('This site is not connected to GoBuildWP Cloud.', domain: 'wppilot'), [
            'status' => 403,
        ]);
    }

    $body = $request->get_json_params();
    if (!is_array($body) || !is_string($body['preset'] ?? null)) {
        return new WP_Error('wppilot_invalid_preset', __('Send {"preset": "<preset_id>"} as JSON.', domain: 'wppilot'), [
            'status' => 400,
        ]);
    }

    if (!function_exists('wppilot_mcp_save_preset')) {
        return new WP_Error('wppilot_presets_unavailable', __('MCP presets are unavailable on this site.', domain: 'wppilot'), [
            'status' => 501,
        ]);
    }

    $token_id = isset($body['token_id']) && is_numeric($body['token_id']) ? (int) $body['token_id'] : null;
    $result = wppilot_mcp_save_preset((string) $body['preset'], $token_id);
    if ($result instanceof WP_Error) {
        return $result;
    }

    return new WP_REST_Response(['ok' => true] + $result, 200);
}
