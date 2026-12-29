<?php

// SPDX-FileCopyrightText: 2026 GoBuildWP <dev@gobuildwp.com>
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace WPPilot\Tests\Unit\Kits\SiteIssues;

use PHPUnit\Framework\TestCase;
use WPPilot\Kits\Runtime;
use WPPilot\Kits\SiteIssues as S;

/**
 * The full text of an error (what is kept and what is masked), failures no error handler sees,
 * and the page-by-page export that must never skip an error.
 */
final class FullErrorsTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        require_once dirname(__DIR__, 4) . '/includes/kits/_runtime/runtime.php';
        require_once __DIR__ . '/doubles.php';
        Runtime\host(new IssuesHost());
        require_once dirname(__DIR__, 4) . '/includes/kits/site-issues/bootstrap.php';
    }

    protected function setUp(): void
    {
        delete_option(S\ERRORS_OPTION);
        delete_option(S\WARNINGS_OPTION);
        S\note_warning(0, '', '', 0, true);
        unset($GLOBALS['EZSQL_ERROR']);
    }

    public function testTheTraceIsKeptAndTheValuesPassedToFunctionsAreNot(): void
    {
        $detail = S\clean_detail(
            "Uncaught TypeError: bad in " . ABSPATH . "wp-content/plugins/a/a.php:12\nStack trace:\n"
            . '#0 ' . ABSPATH . "wp-content/plugins/a/a.php(12): Shop->pay('hunter2', Array)\n"
            . "#1 [internal function]: login('bob', 'pa(ss)')\n#2 {main}\n  thrown",
        );
        self::assertStringContainsString("\n#0 wp-content/plugins/a/a.php(12): Shop->pay(…)\n#1 [internal function]: login(…)\n#2 {main}", $detail);
        foreach (['hunter2', 'bob', 'pa(ss)', ABSPATH] as $secret) {
            self::assertStringNotContainsString($secret, $detail);
        }
    }

    public function testCredentialsAndPersonalDataAreMasked(): void
    {
        $text = S\clean_detail("password=hunter2 Bearer abcdef123456789 mysql://root:toor@db sk_live_abcdefghijklmnop bob@example.com 4111 1111 1111 1111");
        foreach (['hunter2', 'abcdef123456789', 'toor', 'sk_live_abc', 'bob@', '4111'] as $secret) {
            self::assertStringNotContainsString($secret, $text);
        }
    }

    public function testACutTextSaysSo(): void
    {
        self::assertStringEndsWith(' characters]', S\clean_detail(str_repeat('x ', S\MAX_DETAIL)));
        self::assertSame('short', S\clean_detail('short'));
    }

    public function testMaskingDoesNotChangeTheIdOlderVersionsGaveAnError(): void
    {
        $e = S\normalize_error(['type' => E_ERROR, 'message' => 'No user bob@example.com', 'file' => '', 'line' => 0]);
        self::assertSame(substr(hash('sha256', 'No user bob@example.com||0'), 0, 32), $e['id']);
        self::assertSame('No user [email]', $e['message']);
    }

    public function testMemoryRunningOutAtTheSameLineIsOneProblem(): void
    {
        $id = static fn(int $asked, int $line): string => S\normalize_error(['type' => E_ERROR, 'message' => "Allowed memory size of 268435456 bytes exhausted (tried to allocate $asked bytes)", 'file' => '/x/a.php', 'line' => $line])['id'];
        self::assertSame($id(524_288, 7), $id(557_056, 7));
        self::assertNotSame($id(524_288, 7), $id(524_288, 8));
    }

    public function testDetailsStopAtTheBudgetButEveryErrorStays(): void
    {
        $all = [];
        for ($i = 0; $i < 100; $i++) {
            $all['k' . $i] = ['id' => (string) $i, 'last_at' => $i, 'detail' => str_repeat('x', S\MAX_DETAIL)];
        }
        $kept = S\trim_log($all, S\MAX_ERRORS);
        self::assertCount(100, $kept);
        self::assertSame('k99', array_key_first($kept));
        self::assertCount(intdiv(S\DETAIL_BUDGET, S\MAX_DETAIL), array_filter($kept, static fn(array $e): bool => isset($e['detail'])));
    }

    public function testFailuresNoErrorHandlerSeesAreRecorded(): void
    {
        S\on_mail_failed(new \WP_Error('wp_mail_failed', 'SMTP refused bob@example.com'));
        S\on_cron_error(new \WP_Error('could_not_set', 'The cron event list could not be saved.'), 'my_hook');
        $GLOBALS['EZSQL_ERROR'] = [
            ['query' => "INSERT INTO wp_orders (email) VALUES ('bob@example.com')", 'error_str' => "Duplicate entry 'o'brien-7' for key 'email'"],
            ['query' => 'DESCRIBE wp_missing', 'error_str' => "Table 'x.wp_missing' doesn't exist"],
        ];
        S\collect_db_errors();
        S\flush_warnings();
        $rows = array_column(S\stored_warnings(), 'detail', 'type');
        ksort($rows);
        self::assertSame(['CRON_FAILED', 'DB_ERROR', 'MAIL_FAILED'], array_keys($rows));
        self::assertSame("Database error: Duplicate entry […] for key 'email' (INSERT on wp_orders)", $rows['DB_ERROR']);
        self::assertStringContainsString('my_hook', $rows['CRON_FAILED']);
        self::assertStringNotContainsString('bob@', implode($rows));
    }

    public function testTheExportHandsOverEveryErrorOnceAcrossPages(): void
    {
        for ($i = 0; $i < 120; $i++) {
            // Several in the same second, so the page breaks fall inside one.
            S\record(['type' => E_ERROR, 'message' => "boom $i", 'file' => '', 'line' => 0], '/', 1000 + intdiv($i, 30));
        }
        S\record_warnings([['error' => ['type' => E_WARNING, 'message' => 'warn', 'file' => '', 'line' => 0], 'count' => 3]], '/', 1002);
        $cursor = '';
        $seen = [];
        $pages = 0;
        do {
            $out = S\export_after($cursor, 50, 5000);
            $cursor = $out['cursor'];
            $seen = [...$seen, ...array_column($out['errors'], 'id')];
        } while ($out['more'] && ++$pages < 10);
        self::assertCount(121, $seen);
        self::assertCount(121, array_unique($seen));
        self::assertSame(S\export_head(), $cursor);
        self::assertSame([], S\export_after($cursor, 50, 5000)['errors']);

        S\record(['type' => E_ERROR, 'message' => 'boom 0', 'file' => '', 'line' => 0], '/', 2000);
        self::assertSame([], S\export_after($cursor, 50, 2000)['errors'], 'the running second is held back');
        $again = S\export_after($cursor, 50, 2001)['errors'];
        self::assertCount(1, $again);
        self::assertSame(2, $again[0]['count']);
    }

    public function testABrokenCursorStartsOver(): void
    {
        S\record(['type' => E_ERROR, 'message' => 'x', 'file' => '', 'line' => 0], '/', 1000);
        self::assertCount(1, S\export_after("1' OR 1=1", 50, 5000)['errors']);
    }
}
