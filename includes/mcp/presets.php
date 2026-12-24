<?php

// SPDX-FileCopyrightText: 2026 GoBuildWP <dev@gobuildwp.com>
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

/**
 * Scoped MCP Tool Presets (role and workflow scopes).
 *
 * Lets site owners and GoBuildWP Cloud restrict both discovery (tools/list,
 * discover-abilities, server/discover) and execution to a focused workflow
 * preset — site-wide or per access token — while defaulting to `full` for
 * 100% backwards compatibility.
 */

if (!defined('ABSPATH')) {
    exit();
}

const WPPILOT_MCP_PRESET_OPTION = 'wppilot_mcp_default_preset';

const WPPILOT_MCP_TOKEN_PRESETS_OPTION = 'wppilot_mcp_token_presets';

/**
 * Valid preset identifiers, translation-free so validation can run before `init`.
 *
 * @return list<string>
 */
function wppilot_mcp_preset_ids(): array
{
    return ['full', 'readonly', 'seo', 'woocommerce', 'design', 'security', 'backup_ops'];
}

/**
 * Whether a value names a valid MCP tool preset.
 */
function wppilot_mcp_is_valid_preset(mixed $preset): bool
{
    return is_string($preset) && in_array($preset, wppilot_mcp_preset_ids(), strict: true);
}

/**
 * All 7 MCP tool presets with human-readable labels and descriptions.
 *
 * @return array<string, array{label: string, description: string}>
 */
function wppilot_mcp_presets(): array
{
    return [
        'full' => [
            'label' => __('Full (All Enabled Abilities)', domain: 'wppilot'),
            'description' => __(
                'Exposes every enabled ability allowed by the active safety profile (default).',
                domain: 'wppilot',
            ),
        ],
        'readonly' => [
            'label' => __('Read-Only', domain: 'wppilot'),
            'description' => __(
                'Only read-only, non-destructive abilities are discoverable and executable.',
                domain: 'wppilot',
            ),
        ],
        'seo' => [
            'label' => __('SEO & Visibility', domain: 'wppilot'),
            'description' => __(
                'SEO plugins, redirects, structured data, sitemaps, content audit, llms.txt, IndexNow, visibility SEO, brand guard, PageSpeed, and core read abilities.',
                domain: 'wppilot',
            ),
        ],
        'woocommerce' => [
            'label' => __('WooCommerce & Commerce', domain: 'wppilot'),
            'description' => __(
                'WooCommerce, Woo reports, CartFlows, FunnelKit, FluentCart, EDD, SureCart, AffiliateWP, coupons/products/orders, and core read abilities.',
                domain: 'wppilot',
            ),
        ],
        'design' => [
            'label' => __('Design & Page Builders', domain: 'wppilot'),
            'description' => __(
                'Elementor, Bricks, Divi, Breakdance, Oxygen, Gutenberg/blocks, Kadence, GenerateBlocks, Spectra, Crocoblock JetEngine/Jet*, media, menus, themes, visual/preview, and core read abilities.',
                domain: 'wppilot',
            ),
        ],
        'security' => [
            'label' => __('Security & Governance', domain: 'wppilot'),
            'description' => __(
                'Security Guardian, hardening, integrity, 2FA, Wordfence/Patchstack connectors, bot access, site issues, audit/logs, safe updates, and core read abilities.',
                domain: 'wppilot',
            ),
        ],
        'backup_ops' => [
            'label' => __('Backup & Site Operations', domain: 'wppilot'),
            'description' => __(
                'Site Migrate/Backups, staging, cron, cache, DB cleanup/read, maintenance mode, server ops, site health, safe updates, and core read abilities.',
                domain: 'wppilot',
            ),
        ],
    ];
}

/**
 * Persisted per-token preset map (`[token_id => preset]`).
 *
 * @return array<int, string>
 */
function wppilot_mcp_token_presets(): array
{
    /** @var mixed $stored */
    $stored = get_option(WPPILOT_MCP_TOKEN_PRESETS_OPTION, []);
    if (!is_array($stored)) {
        return [];
    }

    $clean = [];
    foreach ($stored as $id => $preset) {
        $int_id = (int) $id;
        if ($int_id > 0 && wppilot_mcp_is_valid_preset($preset)) {
            $clean[$int_id] = (string) $preset;
        }
    }

    return $clean;
}

/**
 * Resolve the active MCP preset for the given token (or current request token),
 * falling back to the site-wide default (`full`).
 *
 * Pass `$token_id = 0` to explicitly read the site-wide default preset without
 * consulting the active request's token.
 */
function wppilot_mcp_get_preset(?int $token_id = null): string
{
    $effective_token_id = $token_id;
    if ($effective_token_id === null && function_exists('wppilot_current_token_id')) {
        $effective_token_id = wppilot_current_token_id();
    }

    if (is_int($effective_token_id) && $effective_token_id > 0) {
        $token_presets = wppilot_mcp_token_presets();
        if (isset($token_presets[$effective_token_id]) && wppilot_mcp_is_valid_preset($token_presets[$effective_token_id])) {
            return $token_presets[$effective_token_id];
        }

        if (
            function_exists('wppilot_token_policy')
            && isset($GLOBALS['wpdb'])
            && is_object($GLOBALS['wpdb'])
            && method_exists($GLOBALS['wpdb'], 'get_row')
        ) {
            $policy = wppilot_token_policy($effective_token_id);
            if (is_array($policy) && wppilot_mcp_is_valid_preset($policy['preset'] ?? null)) {
                return (string) $policy['preset'];
            }
        }
    }

    /** @var mixed $stored */
    $stored = get_option(WPPILOT_MCP_PRESET_OPTION, default_value: 'full');

    return wppilot_mcp_is_valid_preset($stored) ? (string) $stored : 'full';
}

/**
 * Persist a site-wide or per-token MCP tool preset.
 *
 * @return array{preset: string, token_id: int|null, scope: 'site'|'token'}|WP_Error
 */
function wppilot_mcp_save_preset(string $preset, ?int $token_id = null): array|WP_Error
{
    $normalized = strtolower(trim($preset));
    if (!wppilot_mcp_is_valid_preset($normalized)) {
        return new WP_Error(
            'wppilot_invalid_preset',
            sprintf(
                /* translators: 1: invalid preset name, 2: comma-separated valid preset names */
                __('Invalid MCP tool preset "%1$s". Allowed presets: %2$s.', domain: 'wppilot'),
                $preset,
                implode(', ', wppilot_mcp_preset_ids()),
            ),
            ['status' => 400, 'allowed_presets' => wppilot_mcp_preset_ids()],
        );
    }

    if ($token_id !== null && $token_id > 0) {
        $token_presets = wppilot_mcp_token_presets();
        $token_presets[$token_id] = $normalized;
        update_option(WPPILOT_MCP_TOKEN_PRESETS_OPTION, $token_presets, autoload: false);

        return [
            'preset' => $normalized,
            'token_id' => $token_id,
            'scope' => 'token',
        ];
    }

    update_option(WPPILOT_MCP_PRESET_OPTION, $normalized, autoload: true);

    return [
        'preset' => $normalized,
        'token_id' => null,
        'scope' => 'site',
    ];
}

/**
 * Core read abilities permitted across workflow presets so agents can inspect
 * WordPress content, settings, and site context without unlocking writes.
 *
 * @return list<string>
 */
function wppilot_mcp_preset_core_read_abilities(): array
{
    return [
        'wppilot/skill-get',
        'wppilot/agent-context',
        'wppilot/system-status',
        'wppilot/site-info',
        'wppilot/get-site-info',
        'wppilot/get-site-settings',
        'wppilot/get-content',
        'wppilot/list-content',
        'wppilot/search-content',
        'wppilot/get-post',
        'wppilot/list-posts',
        'wppilot/get-page',
        'wppilot/list-pages',
        'wppilot/get-media',
        'wppilot/list-media',
        'wppilot/get-term',
        'wppilot/list-terms',
        'wppilot/list-taxonomies',
        'wppilot/get-comment',
        'wppilot/list-comments',
        'wppilot/get-user',
        'wppilot/list-users',
        'wppilot/get-extension',
        'wppilot/list-extensions',
        'wppilot/search-extensions',
        'wppilot/get-revision',
        'wppilot/list-revisions',
        'wppilot/list-menus',
        'wppilot/list-menu-items',
        'wppilot/list-menu-locations',
        'wppilot/list-widgets',
        'wppilot/get-rendered-html',
        'wppilot/get-page-snapshot',
    ];
}

/**
 * Keyword/prefix tokens per workflow preset, matched against ability namespace
 * or hyphen-delimited segments of the ability slug.
 *
 * @return array<string, list<string>>
 */
function wppilot_mcp_preset_tokens(): array
{
    return [
        'seo' => [
            'seo',
            'yoast',
            'rank-math',
            'rankmath',
            'aioseo',
            'seopress',
            'slim-seo',
            'smartcrawl',
            'the-seo-framework',
            'tsf',
            'redirect',
            'redirects',
            'schema',
            'structured-data',
            'sitemap',
            'sitemaps',
            'content-audit',
            'llms-txt',
            'llms',
            'indexnow',
            'visibility-seo',
            'visibility',
            'brand-guard',
            'pagespeed',
            'not-found',
            '404',
            'a11y',
            'launch-check',
            'canonical',
            'robots',
            'opengraph',
            'insights',
            'popular-content',
            'headline',
            'campaign',
            'ad-conversions',
        ],
        'woocommerce' => [
            'woocommerce',
            'woo',
            'wc',
            'cartflows',
            'funnelkit',
            'fluentcart',
            'fluent-cart',
            'edd',
            'easy-digital-downloads',
            'surecart',
            'affiliatewp',
            'affiliate-wp',
            'coupon',
            'coupons',
            'product',
            'products',
            'order',
            'orders',
            'subscription',
            'subscriptions',
            'checkout',
            'cart',
            'shipping',
            'refund',
            'refunds',
            'customer',
            'customers',
            'store',
            'sales-report',
            'ad-conversions',
        ],
        'design' => [
            'elementor',
            'bricks',
            'bricksforge',
            'divi',
            'breakdance',
            'oxygen',
            'gutenberg',
            'block',
            'blocks',
            'markdown-to-blocks',
            'kadence',
            'generateblocks',
            'generatepress',
            'spectra',
            'beaver-builder',
            'wpbakery',
            'etch',
            'mosaic',
            'crocoblock',
            'jetengine',
            'jet-engine',
            'jet',
            'jetelements',
            'jetwoo',
            'jetfilters',
            'jetpopup',
            'jetmenu',
            'jettabs',
            'jettricks',
            'jetblog',
            'jetreviews',
            'jetbooking',
            'jetappointment',
            'jetformbuilder',
            'media',
            'image',
            'images',
            'featured-image',
            'menu',
            'menus',
            'theme',
            'themes',
            'child-theme',
            'block-theme',
            'widget',
            'widgets',
            'site-header',
            'visual',
            'preview',
            'design',
            'pattern',
            'patterns',
            'template',
            'templates',
            'builder-quality',
            'rendered-html',
            'page-snapshot',
            'svg',
        ],
        'security' => [
            'security',
            'harden',
            'hardening',
            'integrity',
            '2fa',
            'two-factor',
            'wordfence',
            'patchstack',
            'solid-security',
            'ithemes',
            'sucuri',
            'bot-access',
            'admin-lock',
            'site-issues',
            'security-audit',
            'audit-log',
            'audit-logs',
            'activity-log',
            'log',
            'logs',
            'change-log',
            'changes-export',
            'firewall',
            'malware',
            'vuln',
            'vulnerability',
            'cve',
            'login',
            'safe-update',
            'safe-updates',
            'update-plugin',
            'update-theme',
            'update-core',
            'php-compat',
        ],
        'backup_ops' => [
            'site-backup',
            'backup',
            'backups',
            'migrate',
            'migration',
            'restore',
            'snapshot',
            'snapshots',
            'staging',
            'clone',
            'cron',
            'schedule',
            'scheduled',
            'cache',
            'caches',
            'db-cleanup',
            'db-read',
            'database',
            'maintenance',
            'server-ops',
            'server',
            'site-health',
            'health',
            'system-status',
            'safe-update',
            'safe-updates',
            'update-plugin',
            'update-theme',
            'update-core',
            'search-replace',
            'site-tools',
            'updraft',
            'updraftplus',
            'backwpup',
            'duplicator',
            'ai1wm',
            'multisite',
        ],
    ];
}

/**
 * Whether an ability's namespace or slug matches a hyphen-bounded token.
 */
function wppilot_mcp_preset_matches_token(string $namespace, string $slug, string $token): bool
{
    if ($namespace === $token || str_starts_with($namespace, $token . '-')) {
        return true;
    }

    if (
        $slug === $token
        || str_starts_with($slug, $token . '-')
        || str_ends_with($slug, '-' . $token)
        || str_contains($slug, '-' . $token . '-')
    ) {
        return true;
    }

    return false;
}

/**
 * Decide whether an ability name is permitted under a given MCP tool preset.
 *
 * Always permits `mcp-adapter/*` / `mcp-adapter-*` meta-tools and `core/*`
 * discovery abilities so MCP clients can negotiate and inspect tools cleanly.
 */
function wppilot_mcp_ability_allowed_by_preset(string $ability_name, string $preset, bool $is_readonly = false): bool
{
    $preset = strtolower(trim($preset));
    if ($preset === 'full') {
        return true;
    }
    if (!wppilot_mcp_is_valid_preset($preset)) {
        return false;
    }

    $name = strtolower(trim($ability_name));
    if ($name === '') {
        return false;
    }

    // Always allow MCP adapter meta-tools and WordPress core discovery abilities.
    if (
        str_starts_with($name, 'mcp-adapter/')
        || str_starts_with($name, 'mcp-adapter-')
        || str_starts_with($name, 'core/')
    ) {
        return true;
    }

    if ($preset === 'readonly') {
        return $is_readonly;
    }

    // Core WordPress read abilities are allowed in every workflow preset.
    if (in_array($name, wppilot_mcp_preset_core_read_abilities(), strict: true)) {
        return true;
    }

    $parts = explode('/', $name, 2);
    $namespace = $parts[0];
    $slug = $parts[1] ?? $parts[0];

    $tokens = wppilot_mcp_preset_tokens()[$preset] ?? [];
    foreach ($tokens as $token) {
        if (wppilot_mcp_preset_matches_token($namespace, $slug, $token)) {
            return true;
        }
    }

    return false;
}

/**
 * True only when a WP_Ability is read-only and NOT annotated as destructive.
 */
function wppilot_mcp_ability_is_strictly_readonly(WP_Ability $ability): bool
{
    $meta = $ability->get_meta();
    $annotations = is_array($meta['annotations'] ?? null) ? $meta['annotations'] : [];

    if (($annotations['destructive'] ?? false) === true || ($annotations['destructiveHint'] ?? false) === true) {
        return false;
    }

    if (function_exists('wppilot_ability_is_readonly')) {
        return wppilot_ability_is_readonly($ability);
    }

    return ($annotations['readonly'] ?? false) === true || ($annotations['readOnlyHint'] ?? false) === true;
}

/**
 * Decide whether a WP_Ability instance is permitted under the active (or given) preset.
 */
function wppilot_mcp_ability_object_allowed_by_preset(WP_Ability $ability, ?string $preset = null): bool
{
    $active = $preset ?? wppilot_mcp_get_preset();
    if ($active === 'full') {
        return true;
    }

    return wppilot_mcp_ability_allowed_by_preset(
        $ability->get_name(),
        $active,
        wppilot_mcp_ability_is_strictly_readonly($ability),
    );
}

/**
 * Execution gate helper: returns true when permitted, or WP_Error('wppilot_preset_denied', ..., ['status' => 403]).
 */
function wppilot_mcp_check_ability_preset(WP_Ability $ability, ?int $token_id = null): bool|WP_Error
{
    $preset = wppilot_mcp_get_preset($token_id);
    if ($preset === 'full') {
        return true;
    }

    if (wppilot_mcp_ability_object_allowed_by_preset($ability, $preset)) {
        return true;
    }

    return new WP_Error(
        'wppilot_preset_denied',
        sprintf(
            /* translators: 1: ability name, 2: active preset name */
            __('Ability "%1$s" is not allowed by the active MCP tool preset (%2$s).', domain: 'wppilot'),
            $ability->get_name(),
            $preset,
        ),
        ['status' => 403, 'ability' => $ability->get_name(), 'preset' => $preset],
    );
}
