<?php

// SPDX-FileCopyrightText: 2026 GoBuildWP <dev@gobuildwp.com>
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace WPPilot\Tests\Unit;

use PHPUnit\Framework\TestCase;
use WP_Error;
use WPPilot_Test_State;

require_once dirname(__DIR__) . '/doubles/mail.php';
require_once dirname(__DIR__, 2) . '/includes/mail-hold.php';

/**
 * Email sent during agent work is held, never sent by an agent and never sent on expiry.
 */
final class HeldMailTest extends TestCase
{
    /** @var array<string, mixed> */
    private array $savedOptions = [];

    /** @var array<string, mixed> */
    private array $savedFilters = [];

    /** @var array<string, mixed> */
    private array $savedCron = [];

    protected function setUp(): void
    {
        $this->savedOptions = WPPilot_Test_State::$options;
        $this->savedFilters = $GLOBALS['wp_filter'] ?? [];
        $this->savedCron = WPPilot_Test_State::$cron;
        foreach (array_keys(WPPilot_Test_State::$options) as $name) {
            if (str_starts_with((string) $name, WPPILOT_HELD_MAIL_PREFIX) || $name === WPPILOT_HOLD_AGENT_MAIL_OPTION) {
                unset(WPPilot_Test_State::$options[$name]);
            }
        }
        unset(WPPilot_Test_State::$cron[WPPILOT_HELD_MAIL_PRUNE_HOOK]);
        $GLOBALS['wppilot_test_sent_mail'] = [];
        $GLOBALS['wppilot_test_mail_works'] = true;
        while (wppilot_held_mail_depth() > 0) {
            wppilot_held_mail_leave_ability();
        }
        add_filter('pre_wp_mail', 'wppilot_held_mail_pre_wp_mail', 99, 2);
    }

    protected function tearDown(): void
    {
        while (wppilot_held_mail_depth() > 0) {
            wppilot_held_mail_leave_ability();
        }
        wppilot_held_mail_bypass(false);
        WPPilot_Test_State::$options = $this->savedOptions;
        WPPilot_Test_State::$cron = $this->savedCron;
        $GLOBALS['wp_filter'] = $this->savedFilters;
        unset($GLOBALS['wppilot_test_sent_mail'], $GLOBALS['wppilot_test_mail_works'], $GLOBALS['wppilot_held_mail_ability']);
    }

    public function testHoldsOnlyAgentWorkAndOnlyWhenOn(): void
    {
        self::assertFalse(wppilot_held_mail_should_hold(true, 'direct', 0, false), 'wp-admin and visitors');
        self::assertFalse(wppilot_held_mail_should_hold(true, '', 0, false));
        self::assertTrue(wppilot_held_mail_should_hold(true, 'oauth', 0, false), 'an MCP request');
        self::assertTrue(wppilot_held_mail_should_hold(true, 'direct', 1, false), 'inside an ability');
        self::assertFalse(wppilot_held_mail_should_hold(false, 'oauth', 1, false), 'switched off');
        self::assertFalse(wppilot_held_mail_should_hold(true, 'oauth', 1, true), 'a person sending it');
    }

    public function testOnByDefault(): void
    {
        self::assertTrue(wppilot_hold_agent_mail_enabled());
        wppilot_hold_agent_mail_set_enabled(false);
        self::assertFalse(wppilot_hold_agent_mail_enabled());
        wppilot_hold_agent_mail_set_enabled(true);
        self::assertTrue(wppilot_hold_agent_mail_enabled());
    }

    public function testMailFromAnAbilityIsHeldNotSent(): void
    {
        wppilot_held_mail_before_ability('wppilot/update-user');
        $result = wp_mail('a@example.com, b@example.com', 'Reset', "Click here\nnow", ['From: Site <s@example.com>'], ['/tmp/x.pdf']);
        wppilot_held_mail_after_ability();

        self::assertTrue($result, 'the caller is told it went');
        self::assertSame([], $GLOBALS['wppilot_test_sent_mail']);
        $index = wppilot_held_mail_index();
        self::assertCount(1, $index);
        $id = (string) array_key_first($index);
        self::assertMatchesRegularExpression('/^[a-f0-9]{20}$/', $id);
        self::assertSame('a@example.com, b@example.com', $index[$id]['to']);
        self::assertSame('wppilot/update-user', $index[$id]['ability']);
        self::assertSame(1, $index[$id]['attachments']);
        self::assertSame(7 * 86400, $index[$id]['expires_at'] - $index[$id]['created_at']);
        $mail = wppilot_held_mail_get($id);
        self::assertNotNull($mail);
        self::assertSame("Click here\nnow", $mail['message']);
        self::assertSame(['From: Site <s@example.com>'], $mail['headers']);
        self::assertSame(['/tmp/x.pdf'], $mail['attachments']);
        self::assertNotFalse(WPPilot_Test_State::$cron[WPPILOT_HELD_MAIL_PRUNE_HOOK] ?? false);
    }

    public function testHeldCountTellsACallerItsMailWasHeld(): void
    {
        // A send-test ability compares the count around its own wp_mail(), because a held mail
        // returns true without sending.
        $before = wppilot_held_mail_held_count();
        self::assertTrue(wp_mail('a@example.com', 'Sent', 'Body'));
        self::assertSame($before, wppilot_held_mail_held_count(), 'a sent mail does not count');

        wppilot_held_mail_before_ability('wppilot/wpmailsmtp-send-test');
        self::assertTrue(wp_mail('a@example.com', 'Held', 'Body'));
        wppilot_held_mail_after_ability();
        self::assertSame($before + 1, wppilot_held_mail_held_count());
    }

    public function testMailOutsideAgentWorkIsSent(): void
    {
        self::assertTrue(wp_mail('a@example.com', 'Hello', 'Body'));
        self::assertCount(1, $GLOBALS['wppilot_test_sent_mail']);
        self::assertSame([], wppilot_held_mail_index());
    }

    public function testMailIsSentWhenHoldingIsOff(): void
    {
        wppilot_hold_agent_mail_set_enabled(false);
        wppilot_held_mail_enter_ability();
        self::assertTrue(wp_mail('a@example.com', 'Hello', 'Body'));
        self::assertCount(1, $GLOBALS['wppilot_test_sent_mail']);
        self::assertSame([], wppilot_held_mail_index());
    }

    public function testReleaseSendsOnceAndEmptiesTheQueue(): void
    {
        $id = $this->hold('Hello');
        self::assertTrue(wppilot_held_mail_release($id, 1));
        self::assertCount(1, $GLOBALS['wppilot_test_sent_mail']);
        self::assertSame(['a@example.com'], $GLOBALS['wppilot_test_sent_mail'][0]['to']);
        self::assertSame([], wppilot_held_mail_index());
        self::assertNull(wppilot_held_mail_get($id));
        self::assertInstanceOf(WP_Error::class, wppilot_held_mail_release($id, 1), 'not twice');
    }

    public function testReleaseInsideAnAbilityStillSendsAndTheBypassEnds(): void
    {
        $id = $this->hold('Hello');
        wppilot_held_mail_enter_ability();
        self::assertTrue(wppilot_held_mail_release($id, 1));
        self::assertCount(1, $GLOBALS['wppilot_test_sent_mail']);
        self::assertFalse(wppilot_held_mail_bypass());
    }

    public function testFailedSendKeepsTheMailHeld(): void
    {
        $id = $this->hold('Hello');
        $GLOBALS['wppilot_test_mail_works'] = false;
        self::assertInstanceOf(WP_Error::class, wppilot_held_mail_release($id, 1));
        self::assertArrayHasKey($id, wppilot_held_mail_index());
    }

    public function testMissingAttachmentRefusesRelease(): void
    {
        $id = wppilot_held_mail_store(['to' => 'a@example.com', 'subject' => 'S', 'message' => 'M', 'attachments' => ['/no/such/file.pdf']]);
        self::assertIsString($id);
        $result = wppilot_held_mail_release($id, 1);
        self::assertInstanceOf(WP_Error::class, $result);
        self::assertSame('wppilot_held_mail_attachment_missing', $result->get_error_code());
        self::assertSame([], $GLOBALS['wppilot_test_sent_mail']);
        self::assertArrayHasKey($id, wppilot_held_mail_index());
    }

    public function testDiscardNeverSends(): void
    {
        $id = $this->hold('Hello');
        self::assertTrue(wppilot_held_mail_discard($id, 1));
        self::assertFalse(wppilot_held_mail_discard($id, 1));
        self::assertSame([], $GLOBALS['wppilot_test_sent_mail']);
        self::assertSame([], wppilot_held_mail_index());
    }

    public function testExpiredMailIsDiscardedNotSent(): void
    {
        $old = wppilot_held_mail_store(['to' => 'a@example.com', 'subject' => 'Old', 'message' => 'M'], [], time() - 8 * 86400);
        self::assertIsString($old);
        $new = $this->hold('New');

        self::assertSame(1, wppilot_held_mail_prune());
        self::assertSame([$new], array_keys(wppilot_held_mail_index()));
        self::assertNull(wppilot_held_mail_get($old));
        self::assertSame([], $GLOBALS['wppilot_test_sent_mail']);
        self::assertInstanceOf(WP_Error::class, wppilot_held_mail_release($old, 1));
    }

    public function testEmptyQueueDropsThePruneSchedule(): void
    {
        $id = $this->hold('Hello');
        self::assertNotFalse(WPPilot_Test_State::$cron[WPPILOT_HELD_MAIL_PRUNE_HOOK] ?? false);
        wppilot_held_mail_discard($id, 1);
        wppilot_held_mail_prune();
        self::assertArrayNotHasKey(WPPILOT_HELD_MAIL_PRUNE_HOOK, WPPilot_Test_State::$cron);
    }

    public function testTooLargeMailIsRefusedNotSent(): void
    {
        wppilot_held_mail_enter_ability();
        self::assertFalse(wp_mail('a@example.com', 'Big', str_repeat('x', WPPILOT_HELD_MAIL_MAX_BYTES + 1)));
        self::assertSame([], $GLOBALS['wppilot_test_sent_mail']);
        self::assertSame([], wppilot_held_mail_index());
    }

    public function testFullQueueRefuses(): void
    {
        $index = [];
        for ($i = 0; $i < WPPILOT_HELD_MAIL_MAX; $i++) {
            $index[sprintf('%020x', $i)] = [
                'created_at' => time(),
                'expires_at' => time() + 60,
                'to' => 'a@example.com',
                'subject' => 'S',
                'agent' => '',
                'ability' => '',
                'user_id' => 0,
                'attachments' => 0,
                'bytes' => 1,
            ];
        }
        update_option(WPPILOT_HELD_MAIL_INDEX_OPTION, $index, false);
        $result = wppilot_held_mail_store(['to' => 'a@example.com', 'subject' => 'S', 'message' => 'M']);
        self::assertInstanceOf(WP_Error::class, $result);
        self::assertSame('wppilot_held_mail_full', $result->get_error_code());
    }

    public function testNormaliseAcceptsWpMailShapes(): void
    {
        $mail = wppilot_held_mail_normalise([
            'to' => ['a@example.com', ' '],
            'subject' => 'S',
            'message' => 'M',
            'headers' => "From: x@example.com\r\nCc: y@example.com",
            'attachments' => '',
        ]);
        self::assertSame(['a@example.com'], $mail['to']);
        self::assertSame(['From: x@example.com', 'Cc: y@example.com'], $mail['headers']);
        self::assertSame([], $mail['attachments']);
        self::assertSame(['Reply-To: z@example.com'], wppilot_held_mail_normalise(['headers' => ['Reply-To' => 'z@example.com']])['headers']);
    }

    public function testLogDetailIsStoredAsDataNotAnEnglishSentence(): void
    {
        $detail = wppilot_held_mail_log_detail('a@example.com', 'Reset', 'expired');
        self::assertSame(['to' => 'a@example.com', 'subject' => 'Reset', 'reason' => 'expired'], json_decode($detail, true));
        self::assertStringNotContainsString('Not sent', $detail);
        self::assertStringNotContainsString('To ', $detail);
        self::assertSame(['to' => 'a@example.com', 'subject' => 'Hi'], json_decode(wppilot_held_mail_log_detail('a@example.com', 'Hi'), true));
    }

    public function testLogDetailFitsTheColumnAndStillDecodes(): void
    {
        $to = implode(', ', array_fill(0, 30, 'someone@example.com'));
        $subject = str_repeat('Ünïcödé "quoted" \\ ', 30);
        $detail = wppilot_held_mail_log_detail($to, $subject, 'too_large');
        self::assertLessThanOrEqual(WPPILOT_HELD_MAIL_LOG_DETAIL_MAX, mb_strlen($detail));
        $data = json_decode($detail, true);
        self::assertIsArray($data, 'a clipped detail must still be valid JSON');
        self::assertSame('too_large', $data['reason']);
        self::assertStringStartsWith('someone@example.com', $data['to']);
    }

    public function testLogDetailRendersAsASentence(): void
    {
        self::assertSame('To a@example.com: Reset', wppilot_held_mail_log_detail_text(wppilot_held_mail_log_detail('a@example.com', 'Reset')));
        self::assertSame(
            'Not sent: held for 7 days with no decision. To a@example.com: Reset',
            wppilot_held_mail_log_detail_text(wppilot_held_mail_log_detail('a@example.com', 'Reset', 'expired')),
        );
        self::assertSame(
            'The held email queue is full, so it was not sent. To a@example.com: S',
            wppilot_held_mail_log_detail_text(wppilot_held_mail_log_detail('a@example.com', 'S', 'full')),
        );
        self::assertSame('To a@example.com:', wppilot_held_mail_log_detail_text(wppilot_held_mail_log_detail('a@example.com', '')));
    }

    public function testOldEnglishRowsAreRecognised(): void
    {
        // The shape wppilot_held_mail_log() wrote before the detail became data. Rendering goes
        // back through __(), so each part is looked up in the admin's language.
        self::assertSame('To a@example.com: Reset: now', wppilot_held_mail_log_detail_text('To a@example.com: Reset: now'));
        self::assertSame(
            'Not sent: held for 7 days with no decision. To a@example.com: Old',
            wppilot_held_mail_log_detail_text('Not sent: held for 7 days with no decision. To a@example.com: Old'),
        );
        self::assertSame(
            'Too large to hold, so it was not sent. To a@example.com: Big',
            wppilot_held_mail_log_detail_text('Too large to hold, so it was not sent. To a@example.com: Big'),
        );
        self::assertSame('To a@example.com:', wppilot_held_mail_log_detail_text('To a@example.com:'));
        self::assertSame('something else', wppilot_held_mail_log_detail_text('something else'));
        self::assertSame('{"broken', wppilot_held_mail_log_detail_text('{"broken'));
    }

    private function hold(string $subject): string
    {
        wppilot_held_mail_enter_ability();
        wp_mail('a@example.com', $subject, 'Body');
        wppilot_held_mail_leave_ability();
        foreach (wppilot_held_mail_index() as $id => $entry) {
            if ($entry['subject'] === $subject) {
                return (string) $id;
            }
        }
        self::fail('not held');
    }
}
