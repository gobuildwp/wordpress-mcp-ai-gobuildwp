<?php

// SPDX-FileCopyrightText: 2026 GoBuildWP <dev@gobuildwp.com>
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace WPPilot\Tests\Unit;

use PHPUnit\Framework\TestCase;
use WPPilot_Test_State;

use function WPPilot\Elementor\el_disabled_widget_types;
use function WPPilot\Elementor\el_validate_element_settings;
use function WPPilot\Elementor\el_widget_is_disabled;

foreach ([
    'includes/elementor/wppilot-schema-extractor.php',
    'includes/elementor/helpers/wppilot-tree.php',
    'includes/elementor/helpers/wppilot-settings-validation.php',
    'includes/elementor/helpers/wppilot-element-manager.php',
] as $wppilot_element_manager_file) {
    require_once dirname(__DIR__, 2) . '/' . $wppilot_element_manager_file;
}

/**
 * Widgets switched off in Elementor's Element Manager are refused, with the reason.
 */
final class ElementManagerTest extends TestCase
{
    /** @var array<string, mixed> */
    private array $savedOptions = [];

    protected function setUp(): void
    {
        $this->savedOptions = WPPilot_Test_State::$options;
        WPPilot_Test_State::$options['elementor_disabled_elements'] = ['image-carousel', '', 7, 'eael-post-grid'];
    }

    protected function tearDown(): void
    {
        WPPilot_Test_State::$options = $this->savedOptions;
    }

    public function test_the_list_keeps_only_widget_names(): void
    {
        self::assertSame(['image-carousel', 'eael-post-grid'], el_disabled_widget_types());
        self::assertTrue(el_widget_is_disabled('image-carousel'));
        self::assertFalse(el_widget_is_disabled('heading'));
        self::assertFalse(el_widget_is_disabled(''));
    }

    public function test_a_non_array_option_means_nothing_is_switched_off(): void
    {
        WPPilot_Test_State::$options['elementor_disabled_elements'] = 'image-carousel';
        self::assertSame([], el_disabled_widget_types());
    }

    public function test_the_tree_validator_records_a_switched_off_widget(): void
    {
        $errors = [];
        el_validate_element_settings(
            ['id' => 'abc1234', 'elType' => 'widget', 'widgetType' => 'image-carousel', 'settings' => []],
            $errors,
        );

        self::assertCount(1, $errors);
        self::assertTrue($errors[0]['disabled_widget_type']);
        self::assertSame('image-carousel', $errors[0]['widget_type']);
        self::assertStringContainsString('Element Manager', (string) $errors[0]['error']);
    }
}
