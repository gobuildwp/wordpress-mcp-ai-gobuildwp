<?php

// SPDX-FileCopyrightText: 2026 GoBuildWP <dev@gobuildwp.com>
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

/**
 * Standalone unit tests for Feature 4 (Fleet-Wide White-Labeling) and
 * Feature 6 (Scoped MCP Tool Presets).
 *
 * Run with:
 *     php tests/whitelabel-and-presets.php
 */

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/doubles/mcp-surface.php';
require_once dirname(__DIR__) . '/includes/admin/whitelabel.php';
require_once dirname(__DIR__) . '/includes/admin/pro-upsell.php';
require_once dirname(__DIR__) . '/includes/mcp/presets.php';
require_once dirname(__DIR__) . '/includes/mcp/tool-modes.php';
if (!defined('WPPILOT_CLOUD_LINK_OPTION')) {
    define('WPPILOT_CLOUD_LINK_OPTION', 'wppilot_cloud_link');
}
require_once dirname(__DIR__) . '/includes/cloud/pairing.php';
require_once dirname(__DIR__) . '/includes/cloud/rest.php';

$passed = 0;
$failed = 0;

function wl_assert(bool $condition, string $message): void
{
    global $passed, $failed;
    if ($condition) {
        $passed++;
        return;
    }
    $failed++;
    fwrite(STDERR, "FAIL: {$message}\n");
}

// -----------------------------------------------------------------------------
// 1. White-Labeling defaults, sanitization, and URL validation.
// -----------------------------------------------------------------------------
WPPilot_Test_State::reset();
WPPilot_Test_State::$options = [];

wl_assert(wppilot_whitelabel_is_active() === false, 'White-labeling should default to inactive');
wl_assert(wppilot_brand_name() === 'GoBuildWP', 'Default brand name should be GoBuildWP');
wl_assert(wppilot_menu_label() === 'GoBuildWP', 'Default menu label should be GoBuildWP');
wl_assert(wppilot_brand_logo_url() === '', 'Default brand logo URL should be empty');
wl_assert(wppilot_support_url() === '', 'Default support URL should be empty');
wl_assert(wppilot_hide_brand_links() === false, 'Default hide_brand_links should be false');

// Reject dangerous URLs and non-local HTTP URLs, accept HTTPS and local HTTP URLs.
$saved = wppilot_whitelabel_save([
    'enabled' => true,
    'brand_name' => '  <b>Acme Digital Studio</b> ' . str_repeat('X', 80),
    'menu_label' => '<i>Acme Menu</i> ' . str_repeat('Y', 60),
    'logo_url' => 'javascript:alert(1)',
    'support_url' => 'data:text/html,<script>alert(1)</script>',
    'hide_plugin_row' => false,
    'hide_gobuildwp_links' => true,
]);

wl_assert($saved['enabled'] === true, 'enabled should persist as true');
wl_assert(strlen($saved['brand_name']) === 60, 'brand_name should be capped at 60 characters');
wl_assert(!str_contains($saved['brand_name'], '<b>'), 'brand_name should strip HTML tags');
wl_assert(strlen($saved['menu_label']) === 40, 'menu_label should be capped at 40 characters');
wl_assert(!str_contains($saved['menu_label'], '<i>'), 'menu_label should strip HTML tags');
wl_assert($saved['logo_url'] === '', 'javascript: logo_url must be rejected');
wl_assert($saved['support_url'] === '', 'data: support_url must be rejected');
wl_assert($saved['hide_gobuildwp_links'] === true, 'hide_gobuildwp_links should persist as true');
wl_assert(wppilot_hide_brand_links() === true, 'wppilot_hide_brand_links() should be true when active and enabled');

// Non-local http:// must be rejected; https:// and localhost http:// must be accepted.
wl_assert(wppilot_whitelabel_sanitize_url('http://remote-insecure.example.com/logo.png') === '', 'remote http:// URL must be rejected');
wl_assert(wppilot_whitelabel_sanitize_url('vbscript:msgbox(1)') === '', 'vbscript: URL must be rejected');
wl_assert(wppilot_whitelabel_sanitize_url('https://cdn.agency.com/brand/logo.svg') === 'https://cdn.agency.com/brand/logo.svg', 'valid https:// URL must be accepted');
wl_assert(wppilot_whitelabel_sanitize_url('http://localhost:8080/logo.png') === 'http://localhost:8080/logo.png', 'localhost http:// URL must be accepted');
wl_assert(wppilot_whitelabel_sanitize_url('http://client.local/support') === 'http://client.local/support', '*.local http:// URL must be accepted');

// -----------------------------------------------------------------------------
// 2. White-Labeling all_plugins rebranding, row hiding, escape hatch, and upsells.
// -----------------------------------------------------------------------------
wppilot_whitelabel_save([
    'enabled' => true,
    'brand_name' => 'AcmeWP',
    'menu_label' => 'Acme AI',
    'logo_url' => 'https://acmewp.example/logo.svg',
    'support_url' => 'https://acmewp.example/help',
    'hide_plugin_row' => false,
    'hide_gobuildwp_links' => true,
]);

wl_assert(wppilot_brand_name() === 'AcmeWP', 'wppilot_brand_name() should return configured brand');
wl_assert(wppilot_menu_label() === 'Acme AI', 'wppilot_menu_label() should return configured menu label');
wl_assert(wppilot_brand_logo_url() === 'https://acmewp.example/logo.svg', 'wppilot_brand_logo_url() should return logo URL');
wl_assert(wppilot_support_url() === 'https://acmewp.example/help', 'wppilot_support_url() should return support URL');

$plugins_fixture = [
    'wppilot/wppilot.php' => [
        'Name' => 'GoBuildWP',
        'Title' => 'GoBuildWP',
        'Author' => 'GoBuildWP',
        'AuthorName' => 'GoBuildWP',
        'PluginURI' => 'https://gobuildwp.com',
        'AuthorURI' => 'https://gobuildwp.com',
    ],
    'wppilot-pro/wppilot-pro.php' => [
        'Name' => 'GoBuildWP Pro',
        'Title' => 'GoBuildWP Pro',
        'Author' => 'GoBuildWP',
        'AuthorName' => 'GoBuildWP',
        'PluginURI' => 'https://gobuildwp.com/pro',
        'AuthorURI' => 'https://gobuildwp.com',
    ],
    'akismet/akismet.php' => [
        'Name' => 'Akismet',
        'Title' => 'Akismet',
        'Author' => 'Automattic',
    ],
];

unset($_GET['wppilot_show_all']);
$rebranded = wppilot_whitelabel_filter_all_plugins($plugins_fixture);
wl_assert($rebranded['wppilot/wppilot.php']['Name'] === 'AcmeWP', 'Free plugin Name should be rebranded');
wl_assert($rebranded['wppilot/wppilot.php']['Title'] === 'AcmeWP', 'Free plugin Title should be rebranded');
wl_assert($rebranded['wppilot/wppilot.php']['Author'] === 'AcmeWP', 'Free plugin Author should be rebranded');
wl_assert($rebranded['wppilot/wppilot.php']['PluginURI'] === 'https://acmewp.example/help', 'Free plugin URI should use support_url');
wl_assert($rebranded['wppilot-pro/wppilot-pro.php']['Name'] === 'AcmeWP Pro', 'Pro plugin Name should be rebranded with Pro suffix');
wl_assert($rebranded['wppilot-pro/wppilot-pro.php']['Title'] === 'AcmeWP Pro', 'Pro plugin Title should be rebranded with Pro suffix');
wl_assert($rebranded['wppilot-pro/wppilot-pro.php']['Author'] === 'AcmeWP', 'Pro plugin Author should be rebranded');
wl_assert($rebranded['akismet/akismet.php']['Name'] === 'Akismet', 'Unrelated plugin must stay untouched');

// Hide plugin rows unless ?wppilot_show_all=1 is passed.
wppilot_whitelabel_save([
    'enabled' => true,
    'brand_name' => 'AcmeWP',
    'menu_label' => 'Acme AI',
    'logo_url' => '',
    'support_url' => '',
    'hide_plugin_row' => true,
    'hide_gobuildwp_links' => true,
]);

unset($_GET['wppilot_show_all']);
$hidden = wppilot_whitelabel_filter_all_plugins($plugins_fixture);
wl_assert(!isset($hidden['wppilot/wppilot.php']), 'Free row must be hidden when hide_plugin_row=true');
wl_assert(!isset($hidden['wppilot-pro/wppilot-pro.php']), 'Pro row must be hidden when hide_plugin_row=true');
wl_assert(isset($hidden['akismet/akismet.php']), 'Unrelated plugin must remain visible when hiding rows');

$_GET['wppilot_show_all'] = '1';
$escaped = wppilot_whitelabel_filter_all_plugins($plugins_fixture);
unset($_GET['wppilot_show_all']);
wl_assert(isset($escaped['wppilot/wppilot.php']), 'Free row must reappear with ?wppilot_show_all=1');
wl_assert(isset($escaped['wppilot-pro/wppilot-pro.php']), 'Pro row must reappear with ?wppilot_show_all=1');
wl_assert($escaped['wppilot/wppilot.php']['Name'] === 'AcmeWP', 'Revealed Free row should still be rebranded');

// Upsell cards stay silent when hide_gobuildwp_links is active.
ob_start();
wppilot_render_pro_upsell_card();
wppilot_render_cloud_pro_card();
$upsell_output = (string) ob_get_clean();
wl_assert($upsell_output === '', 'Upsell cards must not render when wppilot_hide_brand_links() is true');

// Disabling white-label restores GoBuildWP defaults cleanly.
wppilot_whitelabel_save([
    'enabled' => false,
    'brand_name' => 'AcmeWP',
    'hide_plugin_row' => true,
    'hide_gobuildwp_links' => true,
]);
wl_assert(wppilot_whitelabel_is_active() === false, 'Disabling white-label deactivates it');
wl_assert(wppilot_brand_name() === 'GoBuildWP', 'Disabled white-label falls back to GoBuildWP brand');
wl_assert(wppilot_menu_label() === 'GoBuildWP', 'Disabled white-label falls back to GoBuildWP menu label');
wl_assert(wppilot_hide_brand_links() === false, 'Disabled white-label does not hide brand links');
$untouched = wppilot_whitelabel_filter_all_plugins($plugins_fixture);
wl_assert($untouched['wppilot/wppilot.php']['Name'] === 'GoBuildWP', 'Disabled white-label leaves all_plugins untouched');

// -----------------------------------------------------------------------------
// 3. Scoped MCP Tool Presets (all 7 presets + validation + per-token override).
// -----------------------------------------------------------------------------
WPPilot_Test_State::$options = [];

$presets = wppilot_mcp_presets();
wl_assert(
    array_keys($presets) === ['full', 'readonly', 'seo', 'woocommerce', 'design', 'security', 'backup_ops'],
    'All 7 MCP presets must be registered in order',
);
wl_assert(wppilot_mcp_get_preset() === 'full', 'Default MCP preset must be full');

// Invalid preset rejected cleanly with WP_Error.
$invalid = wppilot_mcp_save_preset('nonexistent_preset');
wl_assert($invalid instanceof WP_Error, 'Invalid preset name must return WP_Error');
wl_assert($invalid instanceof WP_Error && $invalid->get_error_code() === 'wppilot_invalid_preset', 'Error code must be wppilot_invalid_preset');
wl_assert($invalid instanceof WP_Error && (($invalid->get_error_data()['status'] ?? null) === 400), 'Invalid preset status must be 400');

$invalid_empty = wppilot_mcp_save_preset('');
wl_assert($invalid_empty instanceof WP_Error, 'Empty preset name must return WP_Error');

// Site default + per-token preset override.
$site_saved = wppilot_mcp_save_preset('seo');
wl_assert(is_array($site_saved) && $site_saved['preset'] === 'seo' && $site_saved['scope'] === 'site', 'Site preset should save cleanly');
wl_assert(wppilot_mcp_get_preset(0) === 'seo', 'Site preset getter should return seo');

$tok_saved = wppilot_mcp_save_preset('woocommerce', 42);
wl_assert(is_array($tok_saved) && $tok_saved['preset'] === 'woocommerce' && $tok_saved['token_id'] === 42, 'Token preset should save cleanly');
wl_assert(wppilot_mcp_get_preset(42) === 'woocommerce', 'Per-token preset should override site default');
wl_assert(wppilot_mcp_get_preset(99) === 'seo', 'Token without override should fall back to site default');

// Reset to full for unit matrix checks.
wppilot_mcp_save_preset('full');

// Meta-tools & core/* always allowed across every valid preset.
foreach (wppilot_mcp_preset_ids() as $preset_id) {
    wl_assert(wppilot_mcp_ability_allowed_by_preset('mcp-adapter/discover-abilities', $preset_id, false), "mcp-adapter/discover-abilities must be allowed in {$preset_id}");
    wl_assert(wppilot_mcp_ability_allowed_by_preset('mcp-adapter-execute-ability', $preset_id, false), "mcp-adapter-execute-ability must be allowed in {$preset_id}");
    wl_assert(wppilot_mcp_ability_allowed_by_preset('core/get-site-info', $preset_id, false), "core/get-site-info must be allowed in {$preset_id}");
}

// 3.1 full
wl_assert(wppilot_mcp_ability_allowed_by_preset('wppilot/delete-post', 'full', false), 'full allows writes/destructive');
wl_assert(wppilot_mcp_ability_allowed_by_preset('wppilot/site-backup-delete', 'full', false), 'full allows backup delete');
wl_assert(wppilot_mcp_ability_allowed_by_preset('wppilot/harden-site', 'full', false), 'full allows harden-site');

// 3.2 readonly
wl_assert(wppilot_mcp_ability_allowed_by_preset('wppilot/get-content', 'readonly', true), 'readonly allows readonly abilities');
wl_assert(!wppilot_mcp_ability_allowed_by_preset('wppilot/update-post', 'readonly', false), 'readonly blocks write abilities');
wl_assert(!wppilot_mcp_ability_allowed_by_preset('wppilot/seo-update-meta', 'readonly', false), 'readonly blocks SEO writes');

// Contradictory destructive+readonly annotation must be blocked in readonly.
$contradictory = new WP_Ability('wppilot/fake-destructive-read', [
    'annotations' => ['readonly' => true, 'destructive' => true],
    'mcp' => ['public' => true, 'type' => 'tool'],
]);
wl_assert(!wppilot_mcp_ability_object_allowed_by_preset($contradictory, 'readonly'), 'readonly must block destructive abilities even if readonly=true');

// 3.3 seo
wl_assert(wppilot_mcp_ability_allowed_by_preset('wppilot/seo-audit', 'seo', false), 'seo allows wppilot/seo-audit');
wl_assert(wppilot_mcp_ability_allowed_by_preset('wppilot/seo-update-meta', 'seo', false), 'seo allows wppilot/seo-update-meta');
wl_assert(wppilot_mcp_ability_allowed_by_preset('wppilot/redirects-create', 'seo', false), 'seo allows redirects');
wl_assert(wppilot_mcp_ability_allowed_by_preset('wppilot/llms-txt-update', 'seo', false), 'seo allows llms-txt');
wl_assert(wppilot_mcp_ability_allowed_by_preset('wppilot/indexnow-submit', 'seo', false), 'seo allows indexnow');
wl_assert(wppilot_mcp_ability_allowed_by_preset('wppilot/visibility-seo-audit', 'seo', false), 'seo allows visibility-seo');
wl_assert(wppilot_mcp_ability_allowed_by_preset('wppilot/brand-guard-check', 'seo', false), 'seo allows brand-guard');
wl_assert(wppilot_mcp_ability_allowed_by_preset('wppilot/pagespeed-run', 'seo', false), 'seo allows pagespeed');
wl_assert(wppilot_mcp_ability_allowed_by_preset('wppilot/get-content', 'seo', true), 'seo allows core read abilities');
wl_assert(!wppilot_mcp_ability_allowed_by_preset('wppilot/site-backup-delete', 'seo', false), 'seo blocks wppilot/site-backup-delete');
wl_assert(!wppilot_mcp_ability_allowed_by_preset('wppilot/harden-site', 'seo', false), 'seo blocks wppilot/harden-site');

// 3.4 woocommerce
wl_assert(wppilot_mcp_ability_allowed_by_preset('wppilot/woocommerce-list-orders', 'woocommerce', true), 'woocommerce allows wppilot/woocommerce-list-orders');
wl_assert(wppilot_mcp_ability_allowed_by_preset('wppilot/woocommerce-create-product', 'woocommerce', false), 'woocommerce allows wppilot/woocommerce-create-product');
wl_assert(wppilot_mcp_ability_allowed_by_preset('wppilot/cartflows-list-funnels', 'woocommerce', true), 'woocommerce allows cartflows');
wl_assert(wppilot_mcp_ability_allowed_by_preset('wppilot/funnelkit-get-stats', 'woocommerce', true), 'woocommerce allows funnelkit');
wl_assert(wppilot_mcp_ability_allowed_by_preset('wppilot/fluentcart-list-orders', 'woocommerce', true), 'woocommerce allows fluentcart');
wl_assert(wppilot_mcp_ability_allowed_by_preset('wppilot/surecart-list-products', 'woocommerce', true), 'woocommerce allows surecart');
wl_assert(wppilot_mcp_ability_allowed_by_preset('wppilot/affiliatewp-list-referrals', 'woocommerce', true), 'woocommerce allows affiliatewp');
wl_assert(!wppilot_mcp_ability_allowed_by_preset('wppilot/harden-site', 'woocommerce', false), 'woocommerce blocks wppilot/harden-site');
wl_assert(!wppilot_mcp_ability_allowed_by_preset('wppilot/site-backup-delete', 'woocommerce', false), 'woocommerce blocks wppilot/site-backup-delete');

// 3.5 design
wl_assert(wppilot_mcp_ability_allowed_by_preset('wppilot/elementor-build-page', 'design', false), 'design allows wppilot/elementor-*');
wl_assert(wppilot_mcp_ability_allowed_by_preset('wppilot/crocoblock-jetengine-list', 'design', true), 'design allows wppilot/crocoblock-*');
wl_assert(wppilot_mcp_ability_allowed_by_preset('wppilot/bricks-set-content', 'design', false), 'design allows bricks');
wl_assert(wppilot_mcp_ability_allowed_by_preset('wppilot/divi-set-content', 'design', false), 'design allows divi');
wl_assert(wppilot_mcp_ability_allowed_by_preset('wppilot/breakdance-set-content', 'design', false), 'design allows breakdance');
wl_assert(wppilot_mcp_ability_allowed_by_preset('wppilot/oxygen-update-template', 'design', false), 'design allows oxygen');
wl_assert(wppilot_mcp_ability_allowed_by_preset('wppilot/gutenberg-edit-block', 'design', false), 'design allows gutenberg');
wl_assert(wppilot_mcp_ability_allowed_by_preset('wppilot/kadence-get-settings', 'design', true), 'design allows kadence');
wl_assert(wppilot_mcp_ability_allowed_by_preset('wppilot/generateblocks-list', 'design', true), 'design allows generateblocks');
wl_assert(wppilot_mcp_ability_allowed_by_preset('wppilot/spectra-get-blocks', 'design', true), 'design allows spectra');
wl_assert(!wppilot_mcp_ability_allowed_by_preset('wppilot/harden-site', 'design', false), 'design blocks wppilot/harden-site');
wl_assert(!wppilot_mcp_ability_allowed_by_preset('wppilot/woocommerce-create-product', 'design', false), 'design blocks woocommerce');

// 3.6 security
wl_assert(wppilot_mcp_ability_allowed_by_preset('wppilot/harden-site', 'security', false), 'security allows wppilot/harden-site');
wl_assert(wppilot_mcp_ability_allowed_by_preset('wppilot/security-integrity-scan', 'security', false), 'security allows integrity');
wl_assert(wppilot_mcp_ability_allowed_by_preset('wppilot/2fa-status', 'security', true), 'security allows 2fa');
wl_assert(wppilot_mcp_ability_allowed_by_preset('wppilot/wordfence-scan', 'security', false), 'security allows wordfence');
wl_assert(wppilot_mcp_ability_allowed_by_preset('wppilot/patchstack-status', 'security', true), 'security allows patchstack');
wl_assert(wppilot_mcp_ability_allowed_by_preset('wppilot/bot-access-get', 'security', true), 'security allows bot-access');
wl_assert(wppilot_mcp_ability_allowed_by_preset('wppilot/site-issues-list', 'security', true), 'security allows site-issues');
wl_assert(!wppilot_mcp_ability_allowed_by_preset('wppilot/woocommerce-list-orders', 'security', true), 'security blocks wppilot/woocommerce-*');
wl_assert(!wppilot_mcp_ability_allowed_by_preset('wppilot/woocommerce-create-product', 'security', false), 'security blocks wppilot/woocommerce writes');

// 3.7 backup_ops
wl_assert(wppilot_mcp_ability_allowed_by_preset('wppilot/site-backup-create', 'backup_ops', false), 'backup_ops allows wppilot/site-backup-*');
wl_assert(wppilot_mcp_ability_allowed_by_preset('wppilot/site-backup-delete', 'backup_ops', false), 'backup_ops allows wppilot/site-backup-delete');
wl_assert(wppilot_mcp_ability_allowed_by_preset('wppilot/staging-create', 'backup_ops', false), 'backup_ops allows wppilot/staging-*');
wl_assert(wppilot_mcp_ability_allowed_by_preset('wppilot/cron-list', 'backup_ops', true), 'backup_ops allows cron');
wl_assert(wppilot_mcp_ability_allowed_by_preset('wppilot/cache-clear', 'backup_ops', false), 'backup_ops allows cache');
wl_assert(wppilot_mcp_ability_allowed_by_preset('wppilot/db-cleanup-run', 'backup_ops', false), 'backup_ops allows db-cleanup');
wl_assert(wppilot_mcp_ability_allowed_by_preset('wppilot/maintenance-mode-set', 'backup_ops', false), 'backup_ops allows maintenance-mode');
wl_assert(wppilot_mcp_ability_allowed_by_preset('wppilot/server-ops-status', 'backup_ops', true), 'backup_ops allows server-ops');
wl_assert(!wppilot_mcp_ability_allowed_by_preset('wppilot/woocommerce-create-product', 'backup_ops', false), 'backup_ops blocks woocommerce');
wl_assert(!wppilot_mcp_ability_allowed_by_preset('wppilot/harden-site', 'backup_ops', false), 'backup_ops blocks harden-site');

// -----------------------------------------------------------------------------
// 4. Discovery filtering & execution refusal (403 wppilot_preset_denied).
// -----------------------------------------------------------------------------
WPPilot_Test_State::reset();
WPPilot_Test_State::$options = ['wppilot_safety_profile' => 'developer'];

$seo_ability = new WP_Ability(
    'wppilot/seo-audit',
    [
        'annotations' => ['readonly' => true, 'destructive' => false],
        'mcp' => ['public' => true, 'type' => 'tool'],
    ],
    ['type' => 'object', 'properties' => []],
    'seo',
    'SEO Audit',
    'Run an SEO audit.',
);
$backup_ability = new WP_Ability(
    'wppilot/site-backup-delete',
    [
        'annotations' => ['readonly' => false, 'destructive' => true],
        'mcp' => ['public' => true, 'type' => 'tool'],
    ],
    ['type' => 'object', 'properties' => []],
    'backups',
    'Delete Backup',
    'Delete a site backup.',
);

// Provide wp_get_abilities / wp_get_ability test doubles so list_tools() & runtime_capabilities() run end-to-end.
$GLOBALS['wppilot_test_abilities'] = [
    'wppilot/seo-audit' => $seo_ability,
    'wppilot/site-backup-delete' => $backup_ability,
];
if (!function_exists('wp_get_abilities')) {
    /** @return array<string, WP_Ability> */
    function wp_get_abilities(): array
    {
        return is_array($GLOBALS['wppilot_test_abilities'] ?? null) ? $GLOBALS['wppilot_test_abilities'] : [];
    }
}
if (!function_exists('wp_get_ability')) {
    function wp_get_ability(string $name): ?WP_Ability
    {
        $all = wp_get_abilities();
        return $all[$name] ?? null;
    }
}

// Save preset = seo and verify gate + adapter + list_tools behavior.
wppilot_mcp_save_preset('seo');

$listed_tools = \WPPilot\Mcp\list_tools();
$listed_names = array_column($listed_tools, 'name');
wl_assert(in_array('wppilot_seo_audit', $listed_names, true), 'list_tools() under seo preset must include wppilot_seo_audit');
wl_assert(!in_array('wppilot_site_backup_delete', $listed_names, true), 'list_tools() under seo preset must exclude wppilot_site_backup_delete');

$caps = \WPPilot\Mcp\runtime_capabilities();
wl_assert(isset($caps['tools']), 'runtime_capabilities() should advertise tools when seo ability is allowed');

// Under woocommerce preset, neither seo-audit nor site-backup-delete is allowed -> tools capability omitted.
wppilot_mcp_save_preset('woocommerce');
$woo_caps = \WPPilot\Mcp\runtime_capabilities();
wl_assert(!isset($woo_caps['tools']), 'runtime_capabilities() should omit tools when no registered tool passes preset');
wppilot_mcp_save_preset('seo');

$seo_check = wppilot_mcp_check_ability_preset($seo_ability);
wl_assert($seo_check === true, 'In-preset ability should pass wppilot_mcp_check_ability_preset');

$backup_check = wppilot_mcp_check_ability_preset($backup_ability);
wl_assert($backup_check instanceof WP_Error, 'Out-of-preset ability must return WP_Error');
wl_assert($backup_check instanceof WP_Error && $backup_check->get_error_code() === 'wppilot_preset_denied', 'Refusal code must be wppilot_preset_denied');
wl_assert($backup_check instanceof WP_Error && (($backup_check->get_error_data()['status'] ?? null) === 403), 'Refusal status must be 403');

// Gate pipeline refuses out-of-preset ability with wppilot_preset_denied.
$gated = wppilot_gate_ability_call($backup_ability, ['confirm' => true], 'mcp');
wl_assert($gated instanceof WP_Error && $gated->get_error_code() === 'wppilot_preset_denied', 'Gate pipeline must refuse out-of-preset calls with wppilot_preset_denied');

// Legacy adapter pre-tool-call gate refuses out-of-preset execute-ability calls.
$legacy_refused = wppilot_mcp_pre_tool_call_preset_gate(
    ['ability_name' => 'wppilot/site-backup-delete', 'parameters' => []],
    'mcp-adapter-execute-ability',
);
wl_assert($legacy_refused instanceof WP_Error && $legacy_refused->get_error_code() === 'wppilot_preset_denied', 'Legacy adapter gate must refuse out-of-preset execute-ability with wppilot_preset_denied');
wl_assert($legacy_refused instanceof WP_Error && (($legacy_refused->get_error_data()['status'] ?? null) === 403), 'Legacy adapter gate refusal must carry HTTP 403');

$legacy_allowed = wppilot_mcp_pre_tool_call_preset_gate(
    ['ability_name' => 'wppilot/seo-audit', 'parameters' => []],
    'mcp-adapter-execute-ability',
);
wl_assert(is_array($legacy_allowed), 'Legacy adapter gate must allow in-preset ability');

// -----------------------------------------------------------------------------
// 5. Cloud REST endpoints for white-labeling and presets.
// -----------------------------------------------------------------------------
WPPilot_Test_State::$options['wppilot_cloud_link'] = [
    'site_id' => 'site_123',
    'token_id' => 7,
    'cloud_url' => 'https://app.gobuildwp.com',
    'linked_at' => '2026-01-01T00:00:00Z',
];

$wl_post = wppilot_cloud_rest_post_whitelabel(new WPPilot_Test_Rest_Request('/wppilot/v1/cloud/whitelabel', 'POST', [
    'enabled' => true,
    'brand_name' => 'CloudAgency',
    'menu_label' => 'CloudAgency',
    'logo_url' => 'https://cloudagency.example/logo.png',
    'support_url' => 'javascript:evil()',
    'hide_plugin_row' => true,
    'hide_gobuildwp_links' => true,
]));
wl_assert($wl_post instanceof WP_REST_Response && $wl_post->status === 200, 'POST /cloud/whitelabel should return 200');
$wl_post_data = $wl_post instanceof WP_REST_Response && is_array($wl_post->data) ? $wl_post->data : [];
wl_assert(($wl_post_data['whitelabel']['brand_name'] ?? '') === 'CloudAgency', 'POST /cloud/whitelabel should save brand_name');
wl_assert(($wl_post_data['whitelabel']['support_url'] ?? null) === '', 'POST /cloud/whitelabel must strip javascript: support_url');

$wl_get = wppilot_cloud_rest_get_whitelabel();
wl_assert($wl_get instanceof WP_REST_Response && is_array($wl_get->data) && ($wl_get->data['whitelabel']['brand_name'] ?? '') === 'CloudAgency', 'GET /cloud/whitelabel should return saved settings');

$preset_post = wppilot_cloud_rest_post_presets(new WPPilot_Test_Rest_Request('/wppilot/v1/cloud/presets', 'POST', [
    'preset' => 'backup_ops',
]));
wl_assert($preset_post instanceof WP_REST_Response && $preset_post->status === 200, 'POST /cloud/presets should return 200');
wl_assert(wppilot_mcp_get_preset(0) === 'backup_ops', 'POST /cloud/presets should update site default preset');

$preset_bad = wppilot_cloud_rest_post_presets(new WPPilot_Test_Rest_Request('/wppilot/v1/cloud/presets', 'POST', [
    'preset' => 'root_shell',
]));
wl_assert($preset_bad instanceof WP_Error && $preset_bad->get_error_code() === 'wppilot_invalid_preset', 'POST /cloud/presets must reject invalid preset');

$preset_get = wppilot_cloud_rest_get_presets(new WPPilot_Test_Rest_Request('/wppilot/v1/cloud/presets', 'GET'));
wl_assert($preset_get instanceof WP_REST_Response && is_array($preset_get->data) && ($preset_get->data['default_preset'] ?? '') === 'backup_ops', 'GET /cloud/presets should return active preset');

if ($failed > 0) {
    fwrite(STDERR, "FAILED: {$failed} assertion(s) failed ({$passed} passed).\n");
    exit(1);
}

echo "OK: {$passed} assertions passed for White-Labeling & Scoped MCP Presets.\n";
