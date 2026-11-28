<?php

// SPDX-FileCopyrightText: 2026 GoBuildWP <dev@gobuildwp.com>
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace WPPilot\Tests\Unit;

use PHPUnit\Framework\TestCase;
use WPPilot_Test_State;

require_once dirname(__DIR__) . '/doubles/cloud.php';
require_once dirname(__DIR__, 2) . '/includes/capabilities.php';
require_once dirname(__DIR__, 2) . '/includes/access/managers.php';

/**
 * Management access: an empty list changes nothing; a list narrows wp-admin management to it.
 */
final class ManagersTest extends TestCase
{
    /** @var array<string, mixed> */
    private array $savedOptions = [];

    /** @var list<string> */
    private array $savedCapabilities = [];

    protected function setUp(): void
    {
        $this->savedOptions = WPPilot_Test_State::$options;
        $this->savedCapabilities = WPPilot_Test_State::$capabilities;
        unset(WPPilot_Test_State::$options[WPPILOT_MANAGERS_OPTION]);
    }

    protected function tearDown(): void
    {
        WPPilot_Test_State::$options = $this->savedOptions;
        WPPilot_Test_State::$capabilities = $this->savedCapabilities;
        WPPilot_Test_State::$current_user_id = 0;
    }

    public function testParseTakesIdsAndLoginsInAnySeparator(): void
    {
        self::assertSame(['1', 'jane', 'bob'], wppilot_managers_parse(" 1, jane;bob\njane "));
        self::assertSame(['3', '4'], wppilot_managers_parse([3, '4', null, ['x']]));
        self::assertSame(['7'], wppilot_managers_parse(7));
        self::assertSame([], wppilot_managers_parse(''));
        self::assertSame([], wppilot_managers_parse(false));
    }

    public function testEmptyListAllowsEveryone(): void
    {
        self::assertTrue(wppilot_managers_allows([], 5, 'anyone'));
    }

    public function testListMatchesByIdOrLogin(): void
    {
        $list = ['1', 'Jane'];
        self::assertTrue(wppilot_managers_allows($list, 1, 'admin'));
        self::assertTrue(wppilot_managers_allows($list, 9, 'jane'), 'logins are not case sensitive');
        self::assertFalse(wppilot_managers_allows($list, 2, 'bob'));
        self::assertFalse(wppilot_managers_allows(['12'], 1, '12x'));
        self::assertFalse(wppilot_managers_allows(['0'], 0, ''), 'logged out never matches');
    }

    public function testCurrentUserNeedsAdminAndTheList(): void
    {
        WPPilot_Test_State::$current_user_id = 2;
        WPPilot_Test_State::$capabilities = ['manage_options'];
        self::assertTrue(wppilot_current_user_is_manager(), 'no list: every administrator');

        WPPilot_Test_State::$options[WPPILOT_MANAGERS_OPTION] = [1];
        self::assertFalse(wppilot_current_user_is_manager());

        WPPilot_Test_State::$options[WPPILOT_MANAGERS_OPTION] = [1, 2];
        self::assertTrue(wppilot_current_user_is_manager());

        WPPilot_Test_State::$capabilities = [];
        self::assertFalse(wppilot_current_user_is_manager(), 'being listed does not make anyone an administrator');
    }

    public function testOnlyGoBuildWpRequestsAreGuarded(): void
    {
        self::assertTrue(wppilot_managers_request_is_ours('admin.php', ['page' => 'wppilot-settings'], []));
        self::assertTrue(wppilot_managers_request_is_ours('admin.php', ['page' => 'gobuildwp-cloud'], []));
        self::assertTrue(wppilot_managers_request_is_ours('admin-post.php', [], ['action' => 'wppilot_held_mail_release']));
        self::assertTrue(wppilot_managers_request_is_ours('admin-ajax.php', [], ['action' => 'gobuildwp_kit_x']));
        self::assertFalse(wppilot_managers_request_is_ours('admin.php', ['page' => 'woocommerce'], []));
        self::assertFalse(wppilot_managers_request_is_ours('plugins.php', [], ['action' => 'deactivate']));
        self::assertFalse(wppilot_managers_request_is_ours('admin-post.php', [], ['action' => 'other_plugin']));
        self::assertFalse(wppilot_managers_request_is_ours('admin.php', ['page' => 'wppilotish'], []));
    }

    public function testOnlyPausingAgentsIsOpenToEveryAdministrator(): void
    {
        self::assertTrue(wppilot_managers_request_is_pause('admin-post.php', ['action' => 'wppilot_agents_pause', 'wppilot_target' => 'on']));
        self::assertFalse(wppilot_managers_request_is_pause('admin-post.php', ['action' => 'wppilot_agents_pause', 'wppilot_target' => 'off']), 'resuming is a management decision');
        self::assertFalse(wppilot_managers_request_is_pause('admin-post.php', ['action' => 'wppilot_agents_pause']));
        self::assertFalse(wppilot_managers_request_is_pause('admin-ajax.php', ['action' => 'wppilot_agents_pause', 'wppilot_target' => 'on']));
        self::assertFalse(wppilot_managers_request_is_pause('admin-post.php', ['action' => 'wppilot_held_mail_release', 'wppilot_target' => 'on']));
    }
}
