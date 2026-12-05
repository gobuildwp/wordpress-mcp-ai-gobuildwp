<?php

// SPDX-FileCopyrightText: 2026 GoBuildWP <dev@gobuildwp.com>
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace WPPilot\Tests\Unit;

use PHPUnit\Framework\TestCase;
use WP_Error;
use WPPilot_Test_Comments;
use WPPilot_Test_State;

use function WPPilot\Abilities\WordPress\wordpress_moderate_comment;

/**
 * wppilot/moderate-comment is declared idempotent: asking for the status a comment already has
 * succeeds and says nothing changed, instead of the "did not succeed" WordPress's no-op update gave.
 */
final class ModerateCommentTest extends TestCase
{
    /** @var list<string> */
    private array $savedCaps = [];

    protected function setUp(): void
    {
        require_once dirname(__DIR__) . '/doubles/comments.php';
        $this->savedCaps = WPPilot_Test_State::$capabilities;
        WPPilot_Test_State::$capabilities = ['moderate_comments'];
        WPPilot_Test_Comments::reset();
        WPPilot_Test_Comments::add(1, '1');
        WPPilot_Test_Comments::add(2, '0');
    }

    protected function tearDown(): void
    {
        WPPilot_Test_State::$capabilities = $this->savedCaps;
        WPPilot_Test_Comments::reset();
    }

    public function test_approving_an_approved_comment_succeeds_unchanged(): void
    {
        $result = wordpress_moderate_comment(['comment_id' => 1, 'action' => 'approve']);

        self::assertIsArray($result);
        self::assertFalse($result['changed']);
        self::assertSame('approved', $result['status']);
    }

    public function test_holding_a_held_comment_succeeds_unchanged(): void
    {
        $result = wordpress_moderate_comment(['comment_id' => 2, 'action' => 'hold']);

        self::assertIsArray($result);
        self::assertFalse($result['changed']);
    }

    public function test_a_real_change_still_happens(): void
    {
        $result = wordpress_moderate_comment(['comment_id' => 2, 'action' => 'approve']);

        self::assertIsArray($result);
        self::assertArrayNotHasKey('changed', $result);
        self::assertSame('unapproved', $result['previous_status']);
        self::assertSame('1', WPPilot_Test_Comments::$comments[2]->comment_approved);
    }

    public function test_a_failed_write_is_still_an_error(): void
    {
        WPPilot_Test_Comments::$failing = [2];

        self::assertInstanceOf(WP_Error::class, wordpress_moderate_comment(['comment_id' => 2, 'action' => 'approve']));
    }
}
