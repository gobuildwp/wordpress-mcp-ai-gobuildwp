<?php

// SPDX-FileCopyrightText: 2026 GoBuildWP <dev@gobuildwp.com>
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

/**
 * WP Admin Bar MCP Status Node.
 *
 * Adds a top-level status node (`Agents on` / `Agents blocked` / `Agents off`)
 * with a colored lamp and a one-click nonce-protected toggle for MCP exposure,
 * strictly for users passing wppilot_current_user_can_manage().
 */

if (!defined('ABSPATH')) {
    exit();
}

const WPPILOT_ADMIN_BAR_TOGGLE_ACTION = 'wppilot_admin_bar_toggle_mcp';

function wppilot_admin_bar_register_hooks(): void
{
    add_action('admin_bar_menu', 'wppilot_admin_bar_add_mcp_node', 999);
    add_action('admin_post_' . WPPILOT_ADMIN_BAR_TOGGLE_ACTION, 'wppilot_admin_bar_handle_toggle');
    add_action('admin_enqueue_scripts', 'wppilot_admin_bar_enqueue_assets');
    add_action('wp_enqueue_scripts', 'wppilot_admin_bar_enqueue_assets');
}

/**
 * Resolve the current MCP exposure state for the admin bar node.
 *
 * @return array{status: string, label: string, description: string, can_toggle: bool, next_target: string}
 */
function wppilot_admin_bar_mcp_state(): array
{
    $enabled = function_exists('wppilot_is_enabled')
        ? wppilot_is_enabled()
        : get_option('wppilot_ai_abilities_enabled', '0') === '1';
    $dep_error = function_exists('wppilot_get_mcp_dependency_error') ? wppilot_get_mcp_dependency_error() : null;
    $kill_switch = function_exists('wppilot_mcp_disabled') && wppilot_mcp_disabled();
    $paused = function_exists('wppilot_agents_paused') && wppilot_agents_paused();

    if (!$enabled) {
        return [
            'status' => 'off',
            'label' => __('Agents off', domain: 'wppilot'),
            'description' => __('MCP exposure is switched off.', domain: 'wppilot'),
            'can_toggle' => $dep_error === null && !$kill_switch,
            'next_target' => 'on',
        ];
    }

    if ($dep_error !== null || $kill_switch || $paused) {
        $reason = match (true) {
            $kill_switch => __('Agents blocked by WPPILOT_DISABLE_MCP in wp-config.php.', domain: 'wppilot'),
            $paused => __('Agents are paused.', domain: 'wppilot'),
            default => __('Agents blocked: check Diagnostics.', domain: 'wppilot'),
        };

        return [
            'status' => 'blocked',
            'label' => __('Agents blocked', domain: 'wppilot'),
            'description' => $reason,
            'can_toggle' => true,
            'next_target' => 'off',
        ];
    }

    return [
        'status' => 'on',
        'label' => __('Agents on', domain: 'wppilot'),
        'description' => __('MCP exposure is active.', domain: 'wppilot'),
        'can_toggle' => true,
        'next_target' => 'off',
    ];
}

function wppilot_admin_bar_toggle_url(string $target): string
{
    return wp_nonce_url(
        add_query_arg(
            [
                'action' => WPPILOT_ADMIN_BAR_TOGGLE_ACTION,
                'wppilot_target' => $target === 'on' ? 'on' : 'off',
            ],
            admin_url('admin-post.php'),
        ),
        action: WPPILOT_ADMIN_BAR_TOGGLE_ACTION,
    );
}

function wppilot_admin_bar_add_mcp_node(WP_Admin_Bar $wp_admin_bar): void
{
    if (!function_exists('wppilot_current_user_can_manage') || !wppilot_current_user_can_manage()) {
        return;
    }

    if (function_exists('wppilot_current_user_is_manager') && !wppilot_current_user_is_manager()) {
        return;
    }

    $state = wppilot_admin_bar_mcp_state();

    $wp_admin_bar->add_node([
        'id' => 'wppilot-mcp-status',
        'title' => '<span class="wppilot-ab-lamp" aria-hidden="true"></span><span class="wppilot-ab-label">'
            . esc_html($state['label'])
            . '</span>',
        'href' => admin_url('admin.php?page=wppilot-connect'),
        'meta' => [
            'class' => 'wppilot-mcp-status wppilot-mcp-status--' . $state['status'],
            'title' => $state['description'],
        ],
    ]);

    $wp_admin_bar->add_node([
        'id' => 'wppilot-mcp-status-detail',
        'parent' => 'wppilot-mcp-status',
        'title' => esc_html($state['description']),
    ]);

    if ($state['can_toggle']) {
        $toggle_label = $state['next_target'] === 'on'
            ? __('Enable MCP exposure', domain: 'wppilot')
            : __('Disable MCP exposure', domain: 'wppilot');
        $wp_admin_bar->add_node([
            'id' => 'wppilot-mcp-status-toggle',
            'parent' => 'wppilot-mcp-status',
            'title' => esc_html($toggle_label),
            'href' => wppilot_admin_bar_toggle_url($state['next_target']),
            'meta' => [
                'class' => 'wppilot-mcp-toggle-' . $state['next_target'],
            ],
        ]);
    }

    $brand_name = function_exists('wppilot_brand_name') ? wppilot_brand_name() : 'GoBuildWP';
    $wp_admin_bar->add_node([
        'id' => 'wppilot-mcp-status-dashboard',
        'parent' => 'wppilot-mcp-status',
        'title' => esc_html(sprintf(/* translators: %s: brand name */ __('%s Dashboard', domain: 'wppilot'), $brand_name)),
        'href' => admin_url('admin.php?page=wppilot-connect'),
    ]);

    $wp_admin_bar->add_node([
        'id' => 'wppilot-mcp-status-settings',
        'parent' => 'wppilot-mcp-status',
        'title' => esc_html__('Settings', domain: 'wppilot'),
        'href' => admin_url('admin.php?page=wppilot-settings'),
    ]);
}

function wppilot_admin_bar_handle_toggle(): void
{
    if (!function_exists('wppilot_current_user_can_manage') || !wppilot_current_user_can_manage()) {
        wp_die(esc_html__('You are not allowed to manage GoBuildWP settings.', domain: 'wppilot'), '', ['response' => 403]);
    }

    check_admin_referer(WPPILOT_ADMIN_BAR_TOGGLE_ACTION);

    $target = isset($_GET['wppilot_target']) && is_string($_GET['wppilot_target'])
        ? sanitize_key(wp_unslash($_GET['wppilot_target']))
        : '';

    $result = false;
    if ($target === 'on') {
        if (function_exists('wppilot_enable_ai_abilities')) {
            $result = wppilot_enable_ai_abilities();
        } else {
            update_option('wppilot_ai_abilities_enabled', '1');
            $result = true;
        }
    } elseif ($target === 'off') {
        if (function_exists('wppilot_disable_ai_abilities')) {
            $result = wppilot_disable_ai_abilities();
        } else {
            update_option('wppilot_ai_abilities_enabled', '0');
            $result = true;
        }
    }

    $redirect = wp_get_referer();
    if (!is_string($redirect) || $redirect === '') {
        $redirect = admin_url('admin.php?page=wppilot-connect');
    }

    wp_safe_redirect(add_query_arg([
        'wppilot_toggle_result' => $result ? $target : 'failed',
    ], $redirect));
    exit();
}

function wppilot_admin_bar_enqueue_assets(): void
{
    if (
        !function_exists('wppilot_current_user_can_manage')
        || !wppilot_current_user_can_manage()
        || !function_exists('is_admin_bar_showing')
        || !is_admin_bar_showing()
    ) {
        return;
    }

    $css = '
#wp-admin-bar-wppilot-mcp-status > .ab-item .wppilot-ab-lamp {
    display: inline-block;
    width: 8px;
    height: 8px;
    margin: 0 7px 1px 0;
    border-radius: 50%;
    background: #8c8f94;
    vertical-align: middle;
}
#wp-admin-bar-wppilot-mcp-status.wppilot-mcp-status--on > .ab-item .wppilot-ab-lamp {
    background: #17b26a;
    box-shadow: 0 0 0 3px rgba(23, 178, 106, 0.22);
}
#wp-admin-bar-wppilot-mcp-status.wppilot-mcp-status--blocked > .ab-item .wppilot-ab-lamp {
    background: #f79009;
    box-shadow: 0 0 0 3px rgba(247, 144, 9, 0.24);
}
#wp-admin-bar-wppilot-mcp-status.wppilot-mcp-status--off > .ab-item .wppilot-ab-lamp {
    background: #8c8f94;
}
#wp-admin-bar-wppilot-mcp-status-detail > .ab-item {
    cursor: default;
    opacity: 0.85;
}';

    wp_add_inline_style('admin-bar', $css);
}
