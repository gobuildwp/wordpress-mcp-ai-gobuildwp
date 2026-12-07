<?php

// SPDX-FileCopyrightText: 2026 GoBuildWP <dev@gobuildwp.com>
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace WPPilot\Design\Gate;

if (!defined('ABSPATH')) {
    exit();
}

// The design gate's mode selector on the Settings screen. gate.php itself answers agents
// and stays out of translation.

/**
 * Contribute the mode selector to the Settings screen.
 *
 * @param  mixed $sections
 * @return mixed
 */
function register_setting(mixed $sections): mixed
{
    if (!is_array($sections)) {
        return $sections;
    }
    $current = mode();

    $sections[] = [
        'id' => 'wppilot-design-gate',
        'title' => __('Design direction on writes', domain: 'wppilot'),
        'description' => __(
            'Check agent writes against the active design before they land. Does nothing until a design is active.',
            domain: 'wppilot',
        ),
        'fields' => [
            [
                'type' => 'select',
                'name' => OPTION,
                'label' => __('When a write uses a colour or font the design does not list', domain: 'wppilot'),
                'help' => __(
                    'Warn records the drift in the change ledger and lets the write through. Enforce refuses it and tells the agent which token to use instead. Only the palette, the type stack and the design\'s own Don\'t rules are checked here; the copy and anti-slop rules stay in wppilot/check-design, where an agent asks for a judgement rather than being blocked by one.',
                    domain: 'wppilot',
                ),
                'value' => $current,
                'options' => [
                    MODE_OFF => __('Off', domain: 'wppilot'),
                    MODE_WARN => __('Warn and record', domain: 'wppilot'),
                    MODE_ENFORCE => __('Refuse the write', domain: 'wppilot'),
                ],
                'state' => $current === MODE_ENFORCE ? 'armed' : 'ready',
            ],
        ],
        'save' => static function (array $post): void {
            $value = is_string($post[OPTION] ?? null) ? $post[OPTION] : MODE_OFF;
            if (!in_array($value, [MODE_OFF, MODE_WARN, MODE_ENFORCE], strict: true)) {
                $value = MODE_OFF;
            }
            update_option(OPTION, $value, autoload: true);
        },
    ];

    return $sections;
}
