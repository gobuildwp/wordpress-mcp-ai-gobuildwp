<?php

// SPDX-FileCopyrightText: 2026 GoBuildWP <dev@gobuildwp.com>
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

/**
 * Approval levels: Ask more, Balanced, Ask less.
 *
 * A preset over two settings that already exist, not a new approval engine:
 *
 * - Confirmation mode (includes/confirmation.php): `human`, a person approves a risky call in the
 *   MCP client, on the in-chat card or from a wp-admin link; or `argument`, the agent confirms it
 *   with confirm: true.
 * - Preview before write (includes/preview/gate.php): agents must preview a change before they
 *   apply it.
 *
 * | Level    | Confirmation mode | Preview before write |
 * |----------|-------------------|----------------------|
 * | Ask more | human             | on                   |
 * | Balanced | human             | off                  |
 * | Ask less | argument          | off                  |
 *
 * The safety profile is not part of a level: what an agent may do at all (Read Only, Production
 * Safe, Developer Full Access) stays its own choice in Settings. Critical and destructive calls
 * are confirmed at every level, the always-ask list still applies, and a setting locked in
 * wp-config.php is left as it is. When the stored settings match no level, the level reads
 * `custom`.
 */

if (!defined('ABSPATH')) {
    exit();
}

const WPPILOT_PREVIEW_REQUIRED_OPTION_NAME = 'wppilot_require_preview_before_write';

/**
 * @return array<string, array{mode: string, preview: bool}>
 */
function wppilot_approval_level_map(): array
{
    return [
        'ask-more' => ['mode' => 'human', 'preview' => true],
        'balanced' => ['mode' => 'human', 'preview' => false],
        'ask-less' => ['mode' => 'argument', 'preview' => false],
    ];
}

/**
 * Labels and one-line descriptions for the screen.
 *
 * @return array<string, array{label: string, description: string}>
 */
function wppilot_approval_levels(): array
{
    return [
        'ask-more' => [
            'label' => __('Ask more', domain: 'wppilot'),
            'description' => __('A person approves every risky call, and agents must preview a change before they apply it.', domain: 'wppilot'),
        ],
        'balanced' => [
            'label' => __('Balanced', domain: 'wppilot'),
            'description' => __('A person approves every risky call. Agents can apply changes without a preview first.', domain: 'wppilot'),
        ],
        'ask-less' => [
            'label' => __('Ask less', domain: 'wppilot'),
            'description' => __('The agent confirms risky calls itself with confirm: true, so it should ask you in chat first. No preview needed.', domain: 'wppilot'),
        ],
    ];
}

/**
 * Which level two setting values amount to, or `custom`.
 */
function wppilot_approval_level_for(string $mode, bool $preview): string
{
    foreach (wppilot_approval_level_map() as $level => $settings) {
        if ($settings['mode'] === $mode && $settings['preview'] === $preview) {
            return $level;
        }
    }

    return 'custom';
}

/**
 * Whether agents must preview before writing, read the way the preview gate reads it.
 */
function wppilot_approval_level_preview_required(): bool
{
    if (function_exists('WPPilot\\Preview\\Gate\\required')) {
        return \WPPilot\Preview\Gate\required();
    }
    /** @var mixed $value */
    $value = get_option(WPPILOT_PREVIEW_REQUIRED_OPTION_NAME, false);

    return $value === true || $value === '1' || $value === 1;
}

function wppilot_approval_level_current(): string
{
    $mode = function_exists('wppilot_confirmation_mode') ? wppilot_confirmation_mode() : 'argument';

    return wppilot_approval_level_for($mode, wppilot_approval_level_preview_required());
}

/**
 * The wp-config constant pinning one of the two settings, or '' when none is defined.
 */
function wppilot_approval_level_lock(string $option): string
{
    if (!function_exists('wppilot_setting_lock_constant')) {
        return '';
    }
    $constant = wppilot_setting_lock_constant($option);

    return defined($constant) ? $constant : '';
}

/**
 * Apply a level. Locked settings are skipped and named in the result.
 *
 * @return array{level: string, changed: list<string>, locked: list<string>}|WP_Error
 */
function wppilot_approval_level_apply(string $level, int $actor_id): array|WP_Error
{
    $map = wppilot_approval_level_map();
    if (!isset($map[$level])) {
        return new WP_Error('wppilot_approval_level_unknown', 'Unknown approval level.');
    }
    $before = wppilot_approval_level_current();
    $changed = [];
    $locked = [];

    $mode_option = defined('WPPILOT_CONFIRMATION_MODE_OPTION') ? WPPILOT_CONFIRMATION_MODE_OPTION : 'wppilot_confirmation_mode';
    $mode_lock = wppilot_approval_level_lock($mode_option);
    if ($mode_lock !== '') {
        $locked[] = $mode_lock;
    } elseif ((function_exists('wppilot_confirmation_mode') ? wppilot_confirmation_mode() : '') !== $map[$level]['mode']) {
        update_option($mode_option, $map[$level]['mode'], autoload: true);
        $changed[] = $mode_option;
    }

    $preview_lock = wppilot_approval_level_lock(WPPILOT_PREVIEW_REQUIRED_OPTION_NAME);
    if ($preview_lock !== '') {
        $locked[] = $preview_lock;
    } elseif (wppilot_approval_level_preview_required() !== $map[$level]['preview']) {
        // Same shape the Settings screen saves (includes/preview/gate.php).
        update_option(WPPILOT_PREVIEW_REQUIRED_OPTION_NAME, $map[$level]['preview'], autoload: true);
        $changed[] = WPPILOT_PREVIEW_REQUIRED_OPTION_NAME;
    }

    $after = wppilot_approval_level_current();
    if ($changed !== [] && function_exists('wppilot_approval_log_record')) {
        wppilot_approval_log_record('approval-level-changed', [
            'actor_id' => $actor_id,
            'detail' => $before . ' -> ' . $after . ($locked !== [] ? ' (locked: ' . implode(', ', $locked) . ')' : ''),
        ]);
    }

    return ['level' => $after, 'changed' => $changed, 'locked' => $locked];
}
