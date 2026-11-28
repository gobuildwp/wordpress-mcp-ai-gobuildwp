<?php

// SPDX-FileCopyrightText: 2026 GoBuildWP <dev@gobuildwp.com>
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace WPPilot\Elementor;

/**
 * Elementor's Element Manager (Elementor > Element Manager): widgets a site
 * owner switched off.
 *
 * Elementor keeps the switched-off widget names in the `elementor_disabled_elements`
 * option and refuses to register them through the `elementor/widgets/is_widget_enabled`
 * filter (modules/element-manager/options.php and module.php, checked against
 * Elementor's GitHub source 2026-11-27). A widget placed anyway is not rendered,
 * so the tools that place widgets refuse it and say why, instead of reporting
 * an unregistered widget.
 *
 * Pro's elementor-addons kit reads the same option itself: a kit may not call GoBuildWP code.
 */

if (!defined('ABSPATH')) {
    exit();
}

const ELEMENT_MANAGER_OPTION = 'elementor_disabled_elements';

/**
 * Widget names switched off in Elementor's Element Manager.
 *
 * @return list<string>
 */
function el_disabled_widget_types(): array
{
    $stored = get_option(ELEMENT_MANAGER_OPTION, []);
    if (!is_array($stored)) {
        return [];
    }

    return array_values(array_filter($stored, static fn($name): bool => is_string($name) && $name !== ''));
}

function el_widget_is_disabled(string $widget_type): bool
{
    return $widget_type !== '' && in_array($widget_type, el_disabled_widget_types(), true);
}

function el_disabled_widget_message(string $widget_type): string
{
    return sprintf(
        'The "%s" widget is switched off in Elementor > Element Manager, so it would not show on the page. Use another widget, or ask the site owner to switch it back on.',
        $widget_type,
    );
}
