<?php

// SPDX-FileCopyrightText: 2026 GoBuildWP <dev@gobuildwp.com>
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace WPPilot\Kits\CacheClear;

use WP_Error;
use WPPilot\Kits\Runtime;

if (!defined('ABSPATH')) {
    exit();
}

wp_register_ability('wppilot/cache-purge', [
    'label' => __('Clear All Caches', domain: 'wppilot'),
    'description' => __(
        'Clears every cache on this site in one call: Elementor\'s generated CSS, each page-cache plugin found (LiteSpeed Cache, WP Rocket, WP Super Cache, W3 Total Cache, WP Fastest Cache, FlyingPress and others), asset optimisers such as Autoptimize, and the persistent object cache. scope is "all" (default), "url" or "post". A plugin that can only clear everything is cleared fully for a url or post, and the result says so. The url must be on this site. On LiteSpeed Cache only the page cache is cleared, never its purge-all, which also resets PHP\'s OPcache. Each result says what was called, so a layer that could not be cleared is visible. A CDN or firewall in front of the site (Cloudflare, Sucuri, a host edge) is not cleared.',
        domain: 'wppilot',
    ),
    'category' => 'cache',
    'input_schema' => [
        'type' => 'object',
        'default' => [],
        'properties' => [
            'scope' => [
                'type' => 'string',
                'enum' => ['all', 'url', 'post'],
                'default' => 'all',
                'description' => 'What to clear. "url" needs url; "post" needs post_id.',
            ],
            'url' => [
                'type' => 'string',
                'description' => 'The URL to clear when scope is "url". Must be on this site.',
            ],
            'post_id' => [
                'type' => 'integer',
                'minimum' => 1,
                'description' => 'The post whose page to clear when scope is "post".',
            ],
        ],
        'additionalProperties' => false,
    ],
    'output_schema' => [
        'type' => 'object',
        'properties' => [
            'scope' => ['type' => 'string'],
            'target' => ['type' => ['string', 'null']],
            'layers_total' => ['type' => 'integer'],
            'layers_purged' => ['type' => 'integer'],
            'results' => ['type' => 'array', 'items' => ['type' => 'object']],
        ],
        'required' => ['scope', 'target', 'layers_total', 'layers_purged', 'results'],
    ],
    'execute_callback' => static fn(array $input = []): array|WP_Error => purge($input),
    'permission_callback' => static fn(): bool => Runtime\can_run(),
    'meta' => [
        'show_in_rest' => true,
        'mcp' => ['public' => true],
        'annotations' => [
            'instructions' => 'Clear after a content, design or settings change that does not show on the live page, and before measuring speed (then load the page once, or the first measurement is an uncached load). Check results[].purged: false means that layer still serves the old page. Clearing is not destructive; the next visitor gets one slower, uncached page.',
            'readonly' => false,
            'destructive' => false,
            'idempotent' => true,
        ],
    ],
]);
