<?php

// SPDX-FileCopyrightText: 2026 GoBuildWP <dev@gobuildwp.com>
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace WPPilot\Tests\Unit;

use GoBuildWP\Kits\BatchRun;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;
use WP_Ability;
use WP_Error;
use WPPilot_Test_State;

require_once dirname(__DIR__, 2) . '/includes/rate-limit.php';
require_once dirname(__DIR__, 2) . '/includes/kits/batch-run/src/batch.php';

/**
 * Write rate limiting inside gobuildwp/batch-run: the outer batch wrapper is not
 * charged itself, and each inner write step running at BatchRun\depth() > 0 on
 * 'nested' consumes one write token so a 20-write batch cannot spend 1 token.
 */
final class BatchRunRateLimitTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        require_once dirname(__DIR__) . '/doubles/mcp-surface.php';
        WPPilot_Test_State::reset();
        $GLOBALS['wppilot_test_transients'] = [];
        WPPilot_Test_State::$current_user_id = 42;
        add_filter('wppilot_tool_call_rate_limit', static fn(int $limit, string $credential): int => 2, 10, 2);
    }

    protected function tearDown(): void
    {
        $GLOBALS['wppilot_test_transients'] = [];
        WPPilot_Test_State::reset();
        parent::tearDown();
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testBatchRunConsumesOneWriteTokenPerInnerWriteStep(): void
    {
        $batch = new WP_Ability(BatchRun\RUN_ABILITY, ['annotations' => ['readonly' => false, 'destructive' => true]]);
        $read = new WP_Ability('wppilot/get-post', ['annotations' => ['readonly' => true]]);
        $write = new WP_Ability('wppilot/update-post', ['annotations' => ['readonly' => false]]);

        // Outer batch envelope does not consume a token on 'mcp'.
        self::assertSame(['steps' => []], wppilot_rate_pre_ability_execute(['steps' => []], $batch, 'mcp'));

        BatchRun\depth(1);
        try {
            // Read steps remain free inside a batch.
            self::assertSame(['id' => 1], wppilot_rate_pre_ability_execute(['id' => 1], $read, 'nested'));
            // Budget is 2 writes: two inner write steps pass, third is rate-limited.
            self::assertSame(['id' => 1], wppilot_rate_pre_ability_execute(['id' => 1], $write, 'nested'));
            self::assertSame(['id' => 2], wppilot_rate_pre_ability_execute(['id' => 2], $write, 'nested'));

            $blocked = wppilot_rate_pre_ability_execute(['id' => 3], $write, 'nested');
            self::assertInstanceOf(WP_Error::class, $blocked);
            self::assertSame('wppilot_rate_limited', $blocked->get_error_code());
        } finally {
            BatchRun\depth(-1);
        }
    }
}
