<?php

// SPDX-FileCopyrightText: 2026 GoBuildWP <dev@gobuildwp.com>
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace WPPilot\Mcp;

if (!defined('ABSPATH')) {
    exit();
}

// The MCP tool list section on the Settings screen: person-facing, so translated,
// unlike the rest of includes/mcp/, which agents read.

/**
 * The MCP tools section on the Settings screen.
 */
function register_tool_mode_settings(mixed $sections): mixed
{
    if (!is_array($sections)) {
        return $sections;
    }

    $sections[] = [
        'id' => 'wppilot-mcp-tools',
        'title' => __('MCP tool list', domain: 'wppilot'),
        'description' => __(
            'How the tool list is shaped for MCP clients. Neither switch changes what a call is allowed to do.',
            domain: 'wppilot',
        ),
        'fields' => [
            [
                'type' => 'toggle',
                'name' => COMPACT_TOOLS_OPTION,
                'label' => __('Compact tool list', domain: 'wppilot'),
                'help' => __(
                    'List only discover-abilities, get-ability-info and execute-ability, instead of one tool per ability. For clients that limit how many tools a connection may have, or that spend too much context on them. Every ability stays reachable through execute-ability.',
                    domain: 'wppilot',
                ),
                'value' => compact_tools_enabled(),
            ],
            [
                'type' => 'toggle',
                'name' => STRICT_SCHEMAS_OPTION,
                'label' => __('Strict schemas (OpenAI)', domain: 'wppilot'),
                'help' => __(
                    'Advertise input schemas that OpenAI strict mode accepts: every object closed with additionalProperties false, every property required, optional ones nullable. Nulls sent for optional fields are dropped before the ability runs. Objects with no declared properties stay open.',
                    domain: 'wppilot',
                ),
                'value' => strict_schemas_enabled(),
            ],
        ],
        'save' => __NAMESPACE__ . '\\save_tool_mode_settings',
    ];

    return $sections;
}

/**
 * @param array<string, mixed> $post
 */
function save_tool_mode_settings(array $post): void
{
    update_option(COMPACT_TOOLS_OPTION, ($post[COMPACT_TOOLS_OPTION] ?? null) !== null ? '1' : '0', autoload: true);
    update_option(STRICT_SCHEMAS_OPTION, ($post[STRICT_SCHEMAS_OPTION] ?? null) !== null ? '1' : '0', autoload: true);
}

add_filter('wppilot_settings_sections', __NAMESPACE__ . '\\register_tool_mode_settings');
