<?php

// SPDX-FileCopyrightText: 2026 GoBuildWP <dev@gobuildwp.com>
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

/**
 * Register the adapter's category when the adapter's own hook missed the registry's init.
 *
 * See wppilot_ensure_mcp_adapter_abilities().
 */
function wppilot_ensure_mcp_adapter_category(): void
{
    if (wp_has_ability_category('mcp-adapter')) {
        return;
    }

    wp_register_ability_category('mcp-adapter', [
        'label' => 'MCP Adapter',
        'description' => 'Abilities for the MCP Adapter',
    ]);
}

/**
 * Register the adapter's get-ability-info and execute-ability meta-tools when the adapter's own
 * hook missed the registry's init.
 *
 * The adapter (up to 0.6) only hooks its default abilities onto `wp_abilities_api_init` from its
 * own init(), which runs at `init` priority 20 or `rest_api_init`. The registry initializes on the
 * first wp_get_abilities()/wp_get_ability() call after `init`, so any plugin that reads it earlier
 * fires the action before the adapter is listening. Those two abilities then never exist, every
 * mirror server drops them, and a client sees only discover-abilities (GoBuildWP registers its own)
 * - it can list abilities but never run one. These hooks are added at plugin load, before `init`,
 * so they are always in time; on a site where the adapter's hook did run (priority 10) they find
 * both abilities registered and do nothing.
 */
function wppilot_ensure_mcp_adapter_abilities(): void
{
    if (!wp_has_ability('mcp-adapter/get-ability-info') && class_exists(\WP\MCP\Abilities\GetAbilityInfoAbility::class)) {
        \WP\MCP\Abilities\GetAbilityInfoAbility::register();
    }
    if (!wp_has_ability('mcp-adapter/execute-ability') && class_exists(\WP\MCP\Abilities\ExecuteAbilityAbility::class)) {
        \WP\MCP\Abilities\ExecuteAbilityAbility::register();
    }
}

/**
 * Refuse out-of-preset ability execution on the legacy MCP adapter before safety/dispatch.
 *
 * Hooked to `mcp_adapter_pre_tool_call` at priority 4 so both `mcp-adapter-execute-ability`
 * and direct tool invocations are checked against the active preset when it is not `full`.
 *
 * A WP_Error from an earlier listener is passed on as is.
 *
 * @param array<string, mixed>|WP_Error|mixed $args
 * @return array<string, mixed>|WP_Error|mixed
 */
function wppilot_mcp_pre_tool_call_preset_gate(mixed $args, string $tool_name): mixed
{
    if (!is_array($args) || !function_exists('wppilot_mcp_get_preset') || !function_exists('wppilot_mcp_ability_allowed_by_preset')) {
        return $args;
    }

    $preset = wppilot_mcp_get_preset();
    if ($preset === 'full') {
        return $args;
    }

    if ($tool_name === 'mcp-adapter-execute-ability') {
        $ability_name = is_string($args['ability_name'] ?? null) ? $args['ability_name'] : '';
        if ($ability_name === '') {
            return $args;
        }

        $ability = function_exists('wp_get_ability') ? wp_get_ability($ability_name) : null;
        if ($ability instanceof WP_Ability && function_exists('wppilot_mcp_check_ability_preset')) {
            $check = wppilot_mcp_check_ability_preset($ability);
            return $check instanceof WP_Error ? $check : $args;
        }

        if (!wppilot_mcp_ability_allowed_by_preset($ability_name, $preset, false)) {
            return new WP_Error(
                'wppilot_preset_denied',
                sprintf(
                    /* translators: 1: ability name, 2: active preset name */
                    __('Ability "%1$s" is not allowed by the active MCP tool preset (%2$s).', domain: 'wppilot'),
                    $ability_name,
                    $preset,
                ),
                ['status' => 403, 'ability' => $ability_name, 'preset' => $preset],
            );
        }

        return $args;
    }

    if (str_starts_with($tool_name, 'mcp-adapter-') || str_starts_with($tool_name, 'mcp-adapter/')) {
        return $args;
    }

    $ability = function_exists('WPPilot\\Mcp\\ability_for_tool') ? \WPPilot\Mcp\ability_for_tool($tool_name) : null;
    if ($ability instanceof WP_Ability && function_exists('wppilot_mcp_check_ability_preset')) {
        $check = wppilot_mcp_check_ability_preset($ability);
        return $check instanceof WP_Error ? $check : $args;
    }

    return $args;
}
