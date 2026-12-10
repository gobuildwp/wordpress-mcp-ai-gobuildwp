<?php

// SPDX-FileCopyrightText: 2026 GoBuildWP <dev@gobuildwp.com>
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace WPPilot\Elementor;

use WP_Error;

if (!defined('ABSPATH')) {
    exit();
}

require_once __DIR__ . '/helpers/wppilot-element-manager.php';

/**
 * Return a clear WP_Error pointing to Elementor → Element Manager when a widget is disabled.
 */
function el_element_manager_guard_widget(string $widget_type): ?WP_Error
{
    if (!el_widget_is_disabled($widget_type)) {
        return null;
    }

    return new WP_Error(
        'elementor_widget_disabled',
        sprintf(
            /* translators: %s: Elementor widget slug */
            __('The "%s" widget is disabled in Elementor → Element Manager, so it cannot be inserted. Re-enable it in Elementor → Element Manager or choose a different widget.', domain: 'wppilot'),
            $widget_type,
        ),
        [
            'status' => 400,
            'widget_type' => $widget_type,
            'disabled_in_element_manager' => true,
            'settings_path' => 'Elementor → Element Manager',
        ],
    );
}

/**
 * Flag disabled widgets in a list of widget names or schema records.
 *
 * @param list<string|array<string, mixed>> $widgets
 * @return list<array<string, mixed>>
 */
function el_element_manager_flag_widgets(array $widgets): array
{
    $flagged = [];
    foreach ($widgets as $item) {
        if (is_string($item)) {
            $disabled = el_widget_is_disabled($item);
            $row = [
                'widget_type' => $item,
                'disabled_in_element_manager' => $disabled,
            ];
            if ($disabled) {
                $row['element_manager_message'] = el_disabled_widget_message($item);
            }
            $flagged[] = $row;
            continue;
        }

        if (is_array($item)) {
            $type = (string) ($item['widget_type'] ?? $item['widgetType'] ?? $item['name'] ?? '');
            $disabled = $type !== '' && el_widget_is_disabled($type);
            $item['disabled_in_element_manager'] = $disabled;
            if ($disabled) {
                $item['element_manager_message'] = el_disabled_widget_message($type);
            }
            $flagged[] = $item;
        }
    }

    return $flagged;
}

/**
 * Recursively verify that an Elementor element tree contains no widget disabled in Element Manager.
 *
 * @param list<array<string, mixed>>|array<string, mixed> $elements
 */
function el_element_manager_assert_tree_enabled(array $elements): ?WP_Error
{
    // Support either a single element node or a list of element nodes.
    $nodes = isset($elements['elType']) || isset($elements['widgetType']) ? [$elements] : $elements;

    foreach ($nodes as $node) {
        if (!is_array($node)) {
            continue;
        }
        $el_type = (string) ($node['elType'] ?? '');
        $widget_type = (string) ($node['widgetType'] ?? '');
        if (($el_type === 'widget' || $widget_type !== '') && $widget_type !== '') {
            $guard = el_element_manager_guard_widget($widget_type);
            if ($guard instanceof WP_Error) {
                return $guard;
            }
        }
        if (is_array($node['elements'] ?? null) && $node['elements'] !== []) {
            $child_guard = el_element_manager_assert_tree_enabled($node['elements']);
            if ($child_guard instanceof WP_Error) {
                return $child_guard;
            }
        }
    }

    return null;
}

/**
 * Summary of disabled Elementor widgets from `elementor_disabled_elements`.
 *
 * @return array{option: string, disabled_elements: list<string>, count: int, settings_url: string}
 */
function el_element_manager_status(): array
{
    $disabled = el_disabled_widget_types();

    return [
        'option' => ELEMENT_MANAGER_OPTION,
        'disabled_elements' => $disabled,
        'count' => count($disabled),
        'settings_url' => function_exists('admin_url') ? admin_url('admin.php?page=elementor-element-manager') : '',
    ];
}
