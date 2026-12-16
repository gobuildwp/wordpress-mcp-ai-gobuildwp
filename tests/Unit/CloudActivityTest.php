<?php

// SPDX-FileCopyrightText: 2026 GoBuildWP <dev@gobuildwp.com>
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace WPPilot\Tests\Unit;

use PHPUnit\Framework\TestCase;
use WPPilot_Test_Sqlite_Wpdb;
use WPPilot_Test_State;

require_once dirname(__DIR__) . '/doubles/admin.php';
require_once dirname(__DIR__) . '/doubles/mcp-surface.php';
require_once dirname(__DIR__) . '/doubles/sqlite-wpdb.php';
require_once dirname(__DIR__) . '/doubles/cloud.php';
require_once dirname(__DIR__, 2) . '/includes/capabilities.php';
require_once dirname(__DIR__, 2) . '/includes/clients.php';
require_once dirname(__DIR__, 2) . '/includes/rate-limit.php';
require_once dirname(__DIR__, 2) . '/includes/cloud/bootstrap.php';

/**
 * Cloud Pro Site Activity connector (includes/cloud/activity.php):
 * dormant by default, enabled only via Cloud Pro directive, scrubs PII,
 * tags human vs AI actors, and flushes via signed POST in cron.
 */
final class CloudActivityTest extends TestCase
{
    /** @var array<string, mixed> */
    private array $savedOptions = [];

    /** @var array<string, int> */
    private array $savedCron = [];

    private mixed $savedWpdb = null;

    protected function setUp(): void
    {
        $this->savedOptions = WPPilot_Test_State::$options;
        $this->savedCron = WPPilot_Test_State::$cron;
        $this->savedWpdb = $GLOBALS['wpdb'] ?? null;

        foreach ([
            WPPILOT_CLOUD_LINK_OPTION,
            WPPILOT_CLOUD_KEYS_OPTION,
            GOBUILDWP_CLOUD_PRO_FLAGS_OPTION,
            GOBUILDWP_CLOUD_ACTIVITY_ENABLED_OPTION,
            GOBUILDWP_CLOUD_ACTIVITY_QUEUE_OPTION,
            WPPILOT_TOKENS_SCHEMA_OPTION,
            WPPILOT_SAFETY_PROFILE_OPTION,
        ] as $option) {
            unset(WPPilot_Test_State::$options[$option]);
        }
        unset(WPPilot_Test_State::$cron[GOBUILDWP_CLOUD_ACTIVITY_FLUSH_HOOK]);

        $GLOBALS['wpdb'] = new WPPilot_Test_Sqlite_Wpdb();
        $GLOBALS['wppilot_test_transients'] = [];
        $GLOBALS['wppilot_test_http_responses'] = [];
        $GLOBALS['wppilot_test_option_autoload'] = [];
        $GLOBALS['wppilot_test_single_events'] = [];
        WPPilot_Test_State::$http_posts = [];
        WPPilot_Test_State::$current_user_id = 1;
        unset($_SERVER['REMOTE_ADDR']);
    }

    protected function tearDown(): void
    {
        WPPilot_Test_State::$options = $this->savedOptions;
        WPPilot_Test_State::$cron = $this->savedCron;
        $GLOBALS['wpdb'] = $this->savedWpdb;
        unset($_SERVER['REMOTE_ADDR']);
    }

    private function linkSite(string $site_id = 'site-act-1'): void
    {
        WPPilot_Test_State::$options[WPPILOT_CLOUD_LINK_OPTION] = [
            'site_id' => $site_id,
            'cloud_url' => 'https://app.gobuildwp.com',
            'token_id' => 11,
            'paired_at' => gmdate('c'),
        ];
    }

    public function testDormantByDefaultAndIgnoresEventsUntilCloudProEnables(): void
    {
        $this->linkSite();
        $this->assertFalse(gobuildwp_cloud_activity_is_enabled());

        gobuildwp_cloud_activity_on_plugin_activated('akismet/akismet.php', false);
        $this->assertArrayNotHasKey(GOBUILDWP_CLOUD_ACTIVITY_QUEUE_OPTION, WPPilot_Test_State::$options);
        $this->assertSame([], $GLOBALS['wppilot_test_single_events']);
    }

    public function testHeartbeatConfigTogglesEnabledAndClearsQueueOnDisable(): void
    {
        $this->linkSite('site-toggle');

        wppilot_cloud_handle_signed_response(
            ['status' => 200, 'body' => ['ok' => true, 'site_activity' => ['enabled' => true]]],
            'site-toggle',
        );
        $this->assertTrue(gobuildwp_cloud_activity_is_enabled());

        gobuildwp_cloud_activity_on_plugin_activated('hello.php', false);
        $queue = WPPilot_Test_State::$options[GOBUILDWP_CLOUD_ACTIVITY_QUEUE_OPTION] ?? [];
        $this->assertCount(1, $queue);

        wppilot_cloud_handle_signed_response(
            ['status' => 200, 'body' => ['ok' => true, 'site_activity' => ['enabled' => false]]],
            'site-toggle',
        );
        $this->assertFalse(gobuildwp_cloud_activity_is_enabled());
        $this->assertArrayNotHasKey(GOBUILDWP_CLOUD_ACTIVITY_QUEUE_OPTION, WPPilot_Test_State::$options);
    }

    public function testRecordsSanitizedHumanEventsAndHashesIp(): void
    {
        $this->linkSite('site-events');
        gobuildwp_cloud_activity_accept_config(['enabled' => true], 'site-events');
        $_SERVER['REMOTE_ADDR'] = '203.0.113.42';

        gobuildwp_cloud_activity_on_option_updated('admin_email');
        gobuildwp_cloud_activity_on_option_updated('not_watched_secret_option');
        gobuildwp_cloud_activity_on_role_changed(7, 'administrator', ['editor']);
        gobuildwp_cloud_activity_on_woo_order_status(555, 'pending', 'processing');

        $queue = WPPilot_Test_State::$options[GOBUILDWP_CLOUD_ACTIVITY_QUEUE_OPTION] ?? [];
        $this->assertCount(3, $queue);

        $this->assertSame('option.critical_changed', $queue[0]['event_type']);
        $this->assertSame('admin_email', $queue[0]['object_label']);
        $this->assertSame('high', $queue[0]['severity']);
        $this->assertArrayHasKey('ip_hash', $queue[0]['detail']);
        $this->assertNotSame('203.0.113.42', $queue[0]['detail']['ip_hash']);
        $this->assertSame(24, strlen($queue[0]['detail']['ip_hash']));

        $this->assertSame('user.role_escalated', $queue[1]['event_type']);
        $this->assertSame('high', $queue[1]['severity']);

        $this->assertSame('woo.order_status_changed', $queue[2]['event_type']);
        $this->assertSame('#555', $queue[2]['object_label']);
        $this->assertSame('pending', $queue[2]['detail']['old_status']);
        $this->assertSame('processing', $queue[2]['detail']['new_status']);
        $this->assertArrayNotHasKey('billing_email', $queue[2]['detail']);
    }

    public function testQueueCapsAtMaximumAndIsNonAutoloaded(): void
    {
        $this->linkSite('site-cap');
        gobuildwp_cloud_activity_accept_config(['enabled' => true], 'site-cap');

        for ($i = 0; $i < GOBUILDWP_CLOUD_ACTIVITY_QUEUE_MAX + 15; $i++) {
            gobuildwp_cloud_activity_record('post.updated', 'post', 'Post #' . $i, 'info', ['i' => $i]);
        }

        $queue = WPPilot_Test_State::$options[GOBUILDWP_CLOUD_ACTIVITY_QUEUE_OPTION] ?? [];
        $this->assertCount(GOBUILDWP_CLOUD_ACTIVITY_QUEUE_MAX, $queue);
        $this->assertSame('Post #15', $queue[0]['object_label']);
        $this->assertFalse($GLOBALS['wppilot_test_option_autoload'][GOBUILDWP_CLOUD_ACTIVITY_QUEUE_OPTION] ?? true);
    }

    public function testClearLinkRemovesActivityState(): void
    {
        $this->linkSite('site-unlink');
        gobuildwp_cloud_activity_accept_config(['enabled' => true], 'site-unlink');
        gobuildwp_cloud_activity_on_plugin_activated('foo/foo.php', false);
        $this->assertTrue(gobuildwp_cloud_activity_is_enabled());

        wppilot_cloud_clear_link();

        $this->assertFalse(gobuildwp_cloud_activity_is_enabled());
        $this->assertArrayNotHasKey(GOBUILDWP_CLOUD_ACTIVITY_ENABLED_OPTION, WPPilot_Test_State::$options);
        $this->assertArrayNotHasKey(GOBUILDWP_CLOUD_ACTIVITY_QUEUE_OPTION, WPPilot_Test_State::$options);
    }

    public function testLoginFailureThrottlesPerIpAndPreservesUtf8(): void
    {
        $this->linkSite('site-throttle');
        gobuildwp_cloud_activity_accept_config(['enabled' => true], 'site-throttle');
        $_SERVER['REMOTE_ADDR'] = '198.51.100.77';

        gobuildwp_cloud_activity_on_login_failed('admin');
        gobuildwp_cloud_activity_on_login_failed('admin');
        gobuildwp_cloud_activity_on_login_failed('admin');

        $queue = WPPilot_Test_State::$options[GOBUILDWP_CLOUD_ACTIVITY_QUEUE_OPTION] ?? [];
        $this->assertCount(1, $queue);
        $this->assertSame('auth.login_failed', $queue[0]['event_type']);

        $utf8 = str_repeat('日本語', 100);
        $clean = gobuildwp_cloud_activity_clean_text($utf8, 40);
        $this->assertTrue(mb_check_encoding($clean, 'UTF-8'));
        $this->assertLessThanOrEqual(40, mb_strlen($clean, 'UTF-8'));
    }
}
