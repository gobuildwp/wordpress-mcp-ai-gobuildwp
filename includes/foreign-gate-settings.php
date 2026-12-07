<?php

// SPDX-FileCopyrightText: 2026 GoBuildWP <dev@gobuildwp.com>
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit();
}

// The Other MCP servers switch on the Settings screen. Kept apart from foreign-gate.php,
// whose refusals reach agents on other plugins' MCP servers and so stay out of translation.

/**
 * The switch, on the Settings screen next to the confirmation mode.
 */
function wppilot_foreign_gate_register_setting(mixed $sections): mixed
{
    if (!is_array($sections)) {
        return $sections;
    }
    $sections[] = [
        'id' => 'wppilot-foreign-gate',
        'title' => __('Other MCP servers', domain: 'wppilot'),
        'description' => __(
            'Elementor and WooCommerce have MCP servers of their own. Their writes are always recorded in the change log; this decides whether they also need GoBuildWP\'s approvals.',
            domain: 'wppilot',
        ),
        'fields' => [
            [
                'type' => 'select',
                'name' => WPPILOT_FOREIGN_GATE_OPTION,
                'label' => __('Approvals for their writes', domain: 'wppilot'),
                'help' => __(
                    'On: a write an agent makes through another plugin\'s MCP server follows this site\'s safety profile, a destructive one waits for a person to approve it on a wp-admin link, and GoBuildWP Pro\'s approval queue and backup gate apply. Reads are never held. Needs WordPress 7.1.',
                    domain: 'wppilot',
                ),
                'value' => wppilot_foreign_gate_enabled() ? 'on' : 'off',
                'options' => [
                    'off' => __('Off: record their writes only', domain: 'wppilot'),
                    'on' => __('On: apply GoBuildWP\'s approvals', domain: 'wppilot'),
                ],
            ],
        ],
        'save' => 'wppilot_foreign_gate_save_setting',
    ];

    return $sections;
}

/**
 * @param array<string, mixed> $post
 */
function wppilot_foreign_gate_save_setting(array $post): void
{
    $value = ($post[WPPILOT_FOREIGN_GATE_OPTION] ?? '') === 'on' ? 'on' : 'off';
    update_option(WPPILOT_FOREIGN_GATE_OPTION, $value, autoload: true);
}

add_filter('wppilot_settings_sections', 'wppilot_foreign_gate_register_setting');
