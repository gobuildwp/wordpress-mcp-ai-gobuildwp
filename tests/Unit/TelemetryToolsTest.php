<?php

// SPDX-FileCopyrightText: 2026 GoBuildWP <dev@gobuildwp.com>
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace WPPilot\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use WPPilot_Test_State;

use function WPPilot\Telemetry\app_kind;
use function WPPilot\Telemetry\payload;
use function WPPilot\Telemetry\result_kind;
use function WPPilot\Telemetry\set_enabled;
use function WPPilot\Telemetry\set_tools_enabled;
use function WPPilot\Telemetry\should_ask;
use function WPPilot\Telemetry\tool_name;
use function WPPilot\Telemetry\tools_enabled;

/** The second switch (which tools are used) and what a count may say. */
final class TelemetryToolsTest extends TestCase
{
    protected function setUp(): void
    {
        WPPilot_Test_State::$options = [];
        WPPilot_Test_State::$cron = [];
        WPPilot_Test_State::$http_posts = [];
    }

    protected function tearDown(): void
    {
        $this->setUp();
    }

    public function test_nobody_is_counted_before_a_yes(): void
    {
        self::assertFalse(tools_enabled());
        self::assertTrue(should_ask());
        self::assertArrayNotHasKey('tools', payload('ping'));
    }

    /** Somebody who agreed to the versions-only report has not agreed to this. */
    public function test_the_older_yes_does_not_cover_tools(): void
    {
        set_enabled(true);
        WPPilot_Test_State::next_request();

        self::assertFalse(tools_enabled());
        self::assertTrue(should_ask(), 'They may be asked about the new part.');
    }

    public function test_a_no_is_never_asked_again(): void
    {
        set_enabled(false);
        WPPilot_Test_State::next_request();
        self::assertFalse(should_ask());

        $this->setUp();
        set_tools_enabled(false);
        WPPilot_Test_State::next_request();
        self::assertFalse(should_ask());
    }

    public function test_tools_need_the_report_itself(): void
    {
        set_enabled(true);
        set_tools_enabled(true);
        WPPilot_Test_State::next_request();
        self::assertTrue(tools_enabled());
        self::assertFalse(should_ask());

        WPPilot_Test_State::$http_posts = [];
        set_enabled(false);
        self::assertFalse(tools_enabled());
        self::assertCount(1, WPPilot_Test_State::$http_posts, 'One opt-out covers both.');
    }

    public function test_switching_only_tools_off_asks_for_their_deletion(): void
    {
        set_enabled(true);
        set_tools_enabled(true);
        WPPilot_Test_State::next_request();
        WPPilot_Test_State::$http_posts = [];

        set_tools_enabled(false);

        self::assertCount(1, WPPilot_Test_State::$http_posts);
        $sent = json_decode((string) WPPilot_Test_State::$http_posts[0]['body'], associative: true);
        self::assertSame('tools-off', $sent['event']);
        self::assertArrayNotHasKey('tools', $sent);
    }

    #[DataProvider('names')]
    public function test_only_our_own_tool_names_are_kept(string $logged, string $expected): void
    {
        self::assertSame($expected, tool_name($logged));
    }

    /** @return iterable<array{string, string}> */
    public static function names(): iterable
    {
        yield ['mcp-adapter-execute-ability > wppilot/get-content', 'wppilot_get_content'];
        yield ['wppilot-elementor-get-content', 'wppilot_elementor_get_content'];
        yield ['wppilot_get_content', 'wppilot_get_content'];
        yield ['mcp-adapter-discover-abilities', 'mcp_adapter_discover_abilities'];
        yield ['mcp-adapter-execute-ability > secretshop/list-customers', 'other_plugin'];
        yield ['jane@example.com', 'other_plugin'];
        yield ['', ''];
    }

    #[DataProvider('results')]
    public function test_an_error_becomes_one_fixed_word(string $outcome, string $error, string $kind): void
    {
        self::assertSame($kind, result_kind($outcome, $error));
    }

    /** @return iterable<array{string, string, string}> */
    public static function results(): iterable
    {
        yield ['ok', '', 'ok'];
        yield ['tool-error', 'Ability "wppilot/verify-rendered-page" callback threw an exception: Class &quot;DOMDocument&quot; not found', 'crash:DOMDocument'];
        yield ['tool-error', 'Uncaught Error: Call to undefined function mb_strlen()', 'crash:mb_strlen'];
        yield ['tool-error', 'Ability "x" callback threw an exception: Jane Doe, 5 Main St', 'crash'];
        yield ['tool-error', 'Ability "wppilot/get-content" has invalid input. Reason: post_id is a required property of input.', 'bad_input'];
        yield ['tool-error', 'This needs the Developer safety profile.', 'safety'];
        yield ['tool-error', 'Post "Our secret merger" not found.', 'not_found'];
        yield ['tool-error', 'Re-send with confirm=true to go ahead.', 'approval'];
        yield ['tool-error', 'This is part of GoBuildWP Pro.', 'needs_pro'];
        yield ['error', 'Unknown tool: wppilot-make-coffee', 'unknown_tool'];
        yield ['tool-error', 'cURL error 28: Operation timed out', 'timeout'];
        yield ['denied', '', 'denied'];
        yield ['tool-error', 'Jane Doe called about invoice 55', 'other'];
    }

    public function test_an_app_is_named_from_a_closed_list(): void
    {
        self::assertSame('claude', app_kind('Claude Desktop'));
        self::assertSame('chatgpt', app_kind('openai-mcp'));
        self::assertSame('cloud', app_kind('GoBuildWP Cloud'));
        self::assertSame('other', app_kind("Jane's own agent"));
        self::assertSame('unknown', app_kind(''));
    }
}
