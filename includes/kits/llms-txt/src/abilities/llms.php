<?php

// SPDX-FileCopyrightText: 2026 GoBuildWP <dev@gobuildwp.com>
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace GoBuildWP\Kits\LlmsTxt;

use WP_Error;
use WPPilot\Kits\Runtime;

if (!defined('ABSPATH')) {
    exit();
}

$content_properties = [
    'summary' => ['type' => 'string', 'maxLength' => MAX_SUMMARY, 'description' => 'One or two plain sentences under the site name. Leave out to use the tagline.'],
    'details' => ['type' => 'string', 'maxLength' => MAX_DETAILS, 'description' => 'Optional plain-text paragraphs after the summary: what the site is and who it is for.'],
    'sections' => [
        'type' => 'array',
        'items' => ['type' => 'string', 'enum' => SECTIONS],
        'uniqueItems' => true,
        'description' => 'Which lists to include, in this order. products appears only when a product post type exists (WooCommerce).',
    ],
    'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => MAX_LIMIT, 'description' => 'How many links per list. Default 10.'],
];

if (Runtime\unclaimed('gobuildwp/llms-txt-status')) {
    wp_register_ability('gobuildwp/llms-txt-status', [
        'label' => __('Get llms.txt Status', domain: 'wppilot'),
        'description' => __(
            'Says what answers /llms.txt on this site: served_by is file (a physical llms.txt in the site root), other (another plugin, usually an SEO plugin, already serves one), this-kit, none, or unknown (the site could not fetch its own /llms.txt). Also returns the active SEO plugins, the stored settings and advice on what to do next. Changes nothing.',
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

if (Runtime\unclaimed('gobuildwp/llms-txt-preview')) {
    wp_register_ability('gobuildwp/llms-txt-preview', [
        'label' => __('Preview llms.txt', domain: 'wppilot'),
        'description' => __(
            'Builds the llms.txt this site would serve, in the llmstxt.org format (site name as the title, a one-line summary, optional details, then lists of key pages, recent posts and products as markdown links with a short note), and returns it as content without saving or serving anything. Pass summary, details, sections or limit to try settings before saving them with gobuildwp/set-llms-txt.',
            domain: 'wppilot',
        ),
        'category' => 'seo',
        'input_schema' => ['type' => 'object', 'default' => [], 'properties' => $content_properties, 'additionalProperties' => false],
        'output_schema' => ['type' => 'object'],
        'execute_callback' => static fn(array $input = []): array => preview($input),
        'permission_callback' => static fn(): bool => Runtime\can_run(),
        'meta' => [
            'show_in_rest' => true,
            'mcp' => ['public' => true],
            'annotations' => ['readonly' => true, 'destructive' => false, 'idempotent' => true],
        ],
    ]);
}

if (Runtime\unclaimed('gobuildwp/set-llms-txt')) {
    wp_register_ability('gobuildwp/set-llms-txt', [
        'label' => __('Set llms.txt', domain: 'wppilot'),
        'description' => __(
            'Switches the generated /llms.txt on or off and saves what it lists (summary, details, sections, limit). WordPress serves it from a setting; no file is written. Switching on is refused when a physical llms.txt exists (it is never overwritten) or when another plugin already serves /llms.txt: then use that plugin\'s llms.txt setting instead. Switching off always works. Preview first with gobuildwp/llms-txt-preview. The change can be undone from the change log.',
            domain: 'wppilot',
        ),
        'category' => 'seo',
        'input_schema' => [
            'type' => 'object',
            'required' => ['enabled'],
            'properties' => ['enabled' => ['type' => 'boolean', 'description' => 'true to serve /llms.txt, false to stop.']] + $content_properties,
            'additionalProperties' => false,
        ],
        'output_schema' => ['type' => 'object'],
        'execute_callback' => static fn(array $input): array|WP_Error => set($input),
        'permission_callback' => static fn(): bool => Runtime\can_run(),
        'meta' => [
            'show_in_rest' => true,
            'mcp' => ['public' => true],
            'annotations' => ['readonly' => false, 'destructive' => false, 'idempotent' => true],
        ],
    ]);
}
