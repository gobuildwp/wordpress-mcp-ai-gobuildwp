<?php

// SPDX-FileCopyrightText: 2026 GoBuildWP <dev@gobuildwp.com>
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace GoBuildWP\Kits\IndexNow;

use WP_Error;
use WPPilot\Kits\Runtime;

if (!defined('ABSPATH')) {
    exit();
}

if (Runtime\unclaimed('gobuildwp/indexnow-status')) {
    wp_register_ability('gobuildwp/indexnow-status', [
        'label' => __('Get IndexNow Status', domain: 'wppilot'),
        'description' => __(
            'Says whether this site tells IndexNow search engines (Bing, Yandex, Naver, Seznam and others; not Google) about new, changed, moved and removed URLs: enabled, pinging, the reasons it is not (off, not a production environment, search engines discouraged), the key and the URL its key file is served at, the post types sent, and the last pings with the engine\'s HTTP answer. Changes nothing.',
            domain: 'wppilot',
        ),
        'category' => 'seo',
        'input_schema' => ['type' => 'object', 'default' => [], 'properties' => [], 'additionalProperties' => false],
        'output_schema' => ['type' => 'object'],
        'execute_callback' => static fn(array $input = []): array => status(),
        'permission_callback' => static fn(): bool => Runtime\can_run(),
        'meta' => [
            'show_in_rest' => true,
            'mcp' => ['public' => true],
            'annotations' => ['readonly' => true, 'destructive' => false, 'idempotent' => true],
        ],
    ]);
}

if (Runtime\unclaimed('gobuildwp/indexnow-configure')) {
    wp_register_ability('gobuildwp/indexnow-configure', [
        'label' => __('Configure IndexNow', domain: 'wppilot'),
        'description' => sprintf(
            /* translators: %d: seconds between two sends of the same URL. */
            __(
                'Switches IndexNow on or off. On: makes a key (or keeps the existing one), serves it at /<key>.txt and checks the site answers it; from then on publishing, updating a published post, changing its slug, unpublishing, trashing or deleting it sends the URL to api.indexnow.org at the end of the request through WP-Cron, so a save never waits on the engines. The same URL is sent at most once every %d seconds. Never sent: post types that are not public, password-protected posts, posts an SEO plugin marks noindex, and anything while WP_ENVIRONMENT_TYPE is not production or search engines are discouraged. post_types limits it to those types ([] means every public type). regenerate_key true makes a new key. Refused, with nothing changed, when the key file answers with something other than the key. The change can be undone from the change log.',
                domain: 'wppilot',
            ),
            THROTTLE,
        ),
        'category' => 'seo',
        'input_schema' => [
            'type' => 'object',
            'properties' => [
                'enabled' => ['type' => 'boolean', 'description' => 'true to send URLs to IndexNow, false to stop.'],
                'post_types' => [
                    'type' => 'array',
                    'items' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 20],
                    'uniqueItems' => true,
                    'maxItems' => 50,
                    'description' => 'Post types whose URLs are sent; [] means every public type. Leave out to keep the setting.',
                ],
                'regenerate_key' => ['type' => 'boolean', 'default' => false, 'description' => 'true to replace the key with a new one.'],
            ],
            'required' => ['enabled'],
            'additionalProperties' => false,
        ],
        'output_schema' => ['type' => 'object'],
        'execute_callback' => static fn(array $input = []): array|WP_Error => configure($input),
        'permission_callback' => static fn(): bool => Runtime\can_run() && current_user_can('manage_options'),
        'meta' => [
            'show_in_rest' => true,
            'mcp' => ['public' => true],
            'annotations' => [
                'instructions' => 'Check gobuildwp/indexnow-status first. Switch on only for a live production site the person wants in Bing and the other IndexNow engines; Google does not read IndexNow. Report the warnings returned.',
                'readonly' => false,
                'destructive' => false,
                'idempotent' => true,
            ],
        ],
    ]);
}
