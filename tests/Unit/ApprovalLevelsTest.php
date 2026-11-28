<?php

// SPDX-FileCopyrightText: 2026 GoBuildWP <dev@gobuildwp.com>
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace WPPilot\Tests\Unit;

use PHPUnit\Framework\TestCase;
use WP_Error;
use WPPilot_Test_State;

require_once dirname(__DIR__, 2) . '/includes/approvals/levels.php';

/**
 * Approval levels are a preset over confirmation mode and preview-before-write, nothing more.
 */
final class ApprovalLevelsTest extends TestCase
{
    /** @var array<string, mixed> */
    private array $savedOptions = [];

    protected function setUp(): void
    {
        $this->savedOptions = WPPilot_Test_State::$options;
        unset(
            WPPilot_Test_State::$options[WPPILOT_CONFIRMATION_MODE_OPTION],
            WPPilot_Test_State::$options[WPPILOT_PREVIEW_REQUIRED_OPTION_NAME],
        );
        WPPilot_Test_State::$options[WPPILOT_SAFETY_PROFILE_OPTION] = 'production';
    }

    protected function tearDown(): void
    {
        WPPilot_Test_State::$options = $this->savedOptions;
    }

    public function testEachLevelMapsToExistingSettings(): void
    {
        self::assertSame('ask-more', wppilot_approval_level_for('human', true));
        self::assertSame('balanced', wppilot_approval_level_for('human', false));
        self::assertSame('ask-less', wppilot_approval_level_for('argument', false));
        self::assertSame('custom', wppilot_approval_level_for('argument', true));
        self::assertSame(array_keys(wppilot_approval_level_map()), array_keys(wppilot_approval_levels()));
    }

    public function testAFreshInstallReadsAsAskLess(): void
    {
        self::assertSame('ask-less', wppilot_approval_level_current());
    }

    public function testApplyWritesBothSettingsAndLeavesTheProfileAlone(): void
    {
        $result = wppilot_approval_level_apply('ask-more', 1);
        self::assertIsArray($result);
        self::assertSame('ask-more', $result['level']);
        self::assertSame('human', WPPilot_Test_State::$options[WPPILOT_CONFIRMATION_MODE_OPTION]);
        self::assertTrue(WPPilot_Test_State::$options[WPPILOT_PREVIEW_REQUIRED_OPTION_NAME]);
        self::assertSame('production', WPPilot_Test_State::$options[WPPILOT_SAFETY_PROFILE_OPTION]);

        $result = wppilot_approval_level_apply('balanced', 1);
        self::assertIsArray($result);
        self::assertSame([WPPILOT_PREVIEW_REQUIRED_OPTION_NAME], $result['changed'], 'only what differs is written');
        self::assertSame('balanced', wppilot_approval_level_current());

        $result = wppilot_approval_level_apply('ask-less', 1);
        self::assertIsArray($result);
        self::assertSame('argument', WPPilot_Test_State::$options[WPPILOT_CONFIRMATION_MODE_OPTION]);
        self::assertSame('ask-less', wppilot_approval_level_current());
    }

    public function testSameLevelChangesNothing(): void
    {
        $result = wppilot_approval_level_apply('ask-less', 1);
        self::assertIsArray($result);
        self::assertSame([], $result['changed']);
    }

    public function testUnknownLevelIsRefused(): void
    {
        self::assertInstanceOf(WP_Error::class, wppilot_approval_level_apply('never-ask', 1));
        self::assertArrayNotHasKey(WPPILOT_CONFIRMATION_MODE_OPTION, WPPilot_Test_State::$options);
    }
}
