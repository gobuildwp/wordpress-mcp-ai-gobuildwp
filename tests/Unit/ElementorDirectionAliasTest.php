<?php

// SPDX-FileCopyrightText: 2026 GoBuildWP <dev@gobuildwp.com>
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace WPPilot\Tests\Unit;

use PHPUnit\Framework\TestCase;

use function WPPilot\Elementor\el_direction_alias;
use function WPPilot\Elementor\el_validate_settings;

foreach (['wppilot-schema.php', 'wppilot-v3-v4-keys.php', 'wppilot-settings-validation.php'] as $file) {
    require_once dirname(__DIR__, 2) . '/includes/elementor/helpers/' . $file;
}

/**
 * Elementor renamed direction options between releases (left/right → start/end, button icon
 * left/right → row/row-reverse); agents sent the other spelling and the whole tree was refused.
 */
final class ElementorDirectionAliasTest extends TestCase
{
    public function testOldAndNewAlignmentSpellingsMapToTheControlsOwnOption(): void
    {
        $new = ['t' => 'choose', 'opts' => ['start', 'center', 'end', 'justify']];
        $old = ['t' => 'choose', 'opts' => ['left', 'center', 'right', 'justify']];
        self::assertSame('start', el_direction_alias('left', $new));
        self::assertSame('end', el_direction_alias('right', $new));
        self::assertSame('left', el_direction_alias('start', $old));
        self::assertSame('right', el_direction_alias('end', $old));
        self::assertSame('center', el_direction_alias('center', $new));
    }

    public function testButtonIconPositionMapsToRowOptions(): void
    {
        $icon = ['t' => 'choose', 'opts' => ['row', 'row-reverse']];
        self::assertSame('row', el_direction_alias('left', $icon));
        self::assertSame('row-reverse', el_direction_alias('right', $icon));
    }

    public function testUnrelatedValuesAndControlsAreLeftForValidationToReport(): void
    {
        $new = ['t' => 'choose', 'opts' => ['start', 'center', 'end']];
        self::assertSame('diagonal', el_direction_alias('diagonal', $new));
        self::assertSame('left', el_direction_alias('left', ['t' => 'text']));
        self::assertSame('left', el_direction_alias('left', ['t' => 'choose', 'opts' => ['center']]));
    }

    public function testValidationAcceptsTheAliasInsteadOfRefusingTheTree(): void
    {
        $schema = ['controls' => ['align' => ['t' => 'choose', 'opts' => ['start', 'center', 'end']]]];
        $result = el_validate_settings(['align' => 'left'], $schema);
        self::assertTrue($result['ok'], json_encode($result) ?: '');
        self::assertSame('start', $result['settings']['align']);
    }
}
