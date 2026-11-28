<?php

// SPDX-FileCopyrightText: 2026 GoBuildWP <dev@gobuildwp.com>
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit();
}

/**
 * Registry reads and exposure rules shared by policy, discovery, and the admin screens.
 *
 * WordPress 7.1 gave `wp_get_abilities()` a filter pipeline. `wp_get_abilities_item_include`
 * and `wp_get_abilities_result` now run on every call, the bare no-argument one included, so
 * that function answers "what this site publishes" rather than "what is registered". That is
 * the right source for anything that advertises abilities. It is the wrong source for anything
 * that enforces a rule across the registry: the ability policy unregisters what an
 * administrator switched off in the Abilities Hub and what the safety profile refuses, and
 * running that over a filtered list leaves an ability another plugin hid from discovery
 * registered and executable — the opposite of what hiding it was meant to achieve.
 *
 * Enforcement therefore reads the registry itself, and discovery keeps calling
 * `wp_get_abilities()` so a site's own filters still decide what it advertises.
 */

/**
 * Every registered ability, before any discovery filter has had a say.
 *
 * @return array<string, WP_Ability>
 */
function wppilot_registered_abilities(): array
{
    if (class_exists('WP_Abilities_Registry')) {
        /** @var mixed $registry */
        $registry = \WP_Abilities_Registry::get_instance();
        if (is_object($registry) && method_exists($registry, 'get_all_registered')) {
            /** @var mixed $all */
            $all = $registry->get_all_registered();
            if (is_array($all)) {
                /** @var array<string, WP_Ability> $all */
                return $all;
            }
        }
    }

    return function_exists('wp_get_abilities') ? wp_get_abilities() : [];
}

/**
 * The metadata of an ability, normalized to a string-keyed array.
 *
 * @return array<string, mixed>
 */
function wppilot_ability_meta(mixed $ability): array
{
    if (!is_object($ability) || !method_exists($ability, 'get_meta')) {
        return [];
    }

    /** @var mixed $meta */
    $meta = $ability->get_meta();

    return is_array($meta) ? $meta : [];
}

/**
 * The input to hand check_permissions() when calling it outside execute().
 *
 * From WordPress 7.2, execute() runs prepare_input() - defaults, validation, then
 * sanitization and type coercion - before the permission callback sees the input, and core
 * documents that a direct check_permissions() call must pass that prepared input. Passing the
 * raw input instead lets the callback judge a "5" where execute() would show it 5, or miss a
 * schema default, so a direct check and the real call could disagree. A WP_Error here means
 * execute() would refuse the input too; callers treat it as the refusal. Before 7.2 there is
 * no prepare_input(), and normalize_input() (defaults only) is what execute() itself ran.
 *
 * @return mixed|WP_Error
 */
function wppilot_ability_permission_input(WP_Ability $ability, mixed $input): mixed
{
    if (method_exists($ability, 'prepare_input')) {
        return $ability->prepare_input($input);
    }
    if (method_exists($ability, 'normalize_input')) {
        return $ability->normalize_input($input);
    }

    return $input;
}

/**
 * Whether an ability is published to GoBuildWP's MCP surface.
 *
 * `mcp.public` is GoBuildWP's own flag and stays authoritative. WordPress 7.1 added a
 * channel-independent `public` flag that is resolved to a boolean for every ability whether or
 * not one was supplied at registration, and core's documented precedence for a single channel
 * is "the channel's own flag, then `public`, then false". Following that same order here means
 * an ability registered by someone who never heard of GoBuildWP, with nothing but
 * `'public' => true`, is reachable over MCP — while an ability that sets
 * `mcp.public => false` stays hidden even when it is public everywhere else.
 *
 * @param array<string, mixed> $meta
 */
function wppilot_ability_is_exposed(array $meta): bool
{
    /** @var mixed $mcp */
    $mcp = $meta['mcp'] ?? null;
    $mcp = is_array($mcp) ? $mcp : [];

    return ($mcp['public'] ?? $meta['public'] ?? false) === true;
}

/**
 * Which MCP primitive an ability is served as: `tool`, `resource` or `prompt`.
 *
 * Anything else is a tool, which is what the adapter, the transport and the Abilities screen
 * each already assumed separately. A malformed `type` is a registration mistake, and answering
 * it with a fourth primitive nothing serves would drop the ability out of every list rather
 * than show it in the wrong one.
 *
 * @param array<string, mixed> $meta
 */
function wppilot_ability_mcp_type(array $meta): string
{
    /** @var mixed $mcp */
    $mcp = $meta['mcp'] ?? null;
    if (!is_array($mcp)) {
        return 'tool';
    }

    /** @var mixed $type */
    $type = $mcp['type'] ?? '';

    return $type === 'resource' || $type === 'prompt' ? $type : 'tool';
}
