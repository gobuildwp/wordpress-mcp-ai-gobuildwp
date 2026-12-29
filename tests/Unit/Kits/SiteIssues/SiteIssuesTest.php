<?php

// SPDX-FileCopyrightText: 2026 GoBuildWP <dev@gobuildwp.com>
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace WPPilot\Tests\Unit\Kits\SiteIssues;

use PHPUnit\Framework\TestCase;
use WPPilot\Kits\Runtime;
use WPPilot\Kits\SiteIssues as S;

/**
 * The site-issues kit: what a recorded fatal keeps and drops (paths, query strings, secrets,
 * stack traces), dedupe and the ring buffer, memory/time fatals not blamed on a plugin, the
 * filters other kits use, the report, and the Cloud summary's shape.
 */
final class SiteIssuesTest extends TestCase
{
    /** @var array<string, mixed> */
    private static array $kit = [];

    public static function setUpBeforeClass(): void
    {
        require_once dirname(__DIR__, 4) . '/includes/kits/_runtime/runtime.php';
        require_once __DIR__ . '/doubles.php';
        Runtime\host(new IssuesHost());
        self::$kit = require dirname(__DIR__, 4) . '/includes/kits/site-issues/bootstrap.php';
    }

    protected function setUp(): void
    {
        delete_option(S\ERRORS_OPTION);
        delete_option(S\WARNINGS_OPTION);
        S\note_warning(0, '', '', 0, true);
        remove_all_filters(S\COLLECT_FILTER);
        \SiteIssuesPaused::$plugins = null;
    }

    public function testTheKitDeclaresOneReadOnlyAbilityAndHooksTheRecorder(): void
    {
        $manifest = json_decode((string) file_get_contents(dirname(__DIR__, 4) . '/includes/kits/site-issues/kit.json'), true);
        self::assertSame(['wppilot/site-issues'], array_column($manifest['abilities'], 'name'));
        self::assertTrue($manifest['abilities'][0]['readonly']);
        self::assertCount(1, self::$kit['ability_files']);
        self::assertNotSame([], $GLOBALS['wp_filter']['wp_php_error_message'] ?? [], 'the fatal handler filter is hooked');
        self::assertNotSame([], $GLOBALS['wp_filter'][S\ERRORS_FILTER] ?? [], 'the errors filter is offered to other kits');
    }

    public function testAnUncaughtErrorIsStoredRelativeWithItsPluginAndNoTrace(): void
    {
        $file = ABSPATH . 'wp-content/plugins/foo/bar.php';
        $entry = S\record([
            'type' => E_ERROR,
            'message' => "Uncaught Error: Call to undefined function x() in {$file}:12\nStack trace:\n#0 " . ABSPATH . "wp-includes/class-wp-hook.php(324): foo()\n#1 {main}\n  thrown",
            'file' => $file,
            'line' => 12,
        ], '/contact-us/', 1_000);

        self::assertIsArray($entry);
        self::assertSame('Uncaught Error: Call to undefined function x() in wp-content/plugins/foo/bar.php:12', $entry['message']);
        self::assertSame('wp-content/plugins/foo/bar.php', $entry['file']);
        self::assertSame(12, $entry['line']);
        self::assertSame('foo', $entry['source']);
        self::assertSame('error', $entry['cause']);
        self::assertSame('E_ERROR', $entry['type']);
        self::assertSame('/contact-us/', $entry['url_path']);
        self::assertStringNotContainsString('Stack trace', $entry['message']);
        self::assertStringNotContainsString(ABSPATH, serialize(get_option(S\ERRORS_OPTION)));
        self::assertSame(
            'Uncaught Error: Call to undefined function x() in wp-content/plugins/foo/bar.php:12, plugin foo',
            S\describe($entry),
        );
    }

    public function testPathsOutsideTheRootKeepOnlyTheirNameAndSecretsAreMasked(): void
    {
        $entry = S\normalize_error([
            'type' => E_USER_ERROR,
            'message' => 'Failed with token=abc123SECRET and password: hunter2 in /home/acct/private/lib/thing.php:3',
            'file' => '/home/acct/private/lib/thing.php',
            'line' => 3,
        ]);
        self::assertSame('…/thing.php', $entry['file']);
        self::assertStringNotContainsString('/home/acct', $entry['message']);
        self::assertStringNotContainsString('abc123SECRET', $entry['message']);
        self::assertStringNotContainsString('hunter2', $entry['message']);
        self::assertSame('', $entry['source']);
    }

    public function testThemesMuPluginsAndCoreAreNamed(): void
    {
        self::assertSame('theme:twentytwentyfive', S\source_of('wp-content/themes/twentytwentyfive/functions.php'));
        self::assertSame('mu-plugin:zz-test', S\source_of('wp-content/mu-plugins/zz-test.php'));
        self::assertSame('core', S\source_of('wp-includes/plugin.php'));
        self::assertSame('core', S\source_of('wp-settings.php'));
        self::assertSame('', S\source_of('…/x.php'));
    }

    public function testQuotedCredentialValuesAreMaskedBeforeStorage(): void
    {
        $message = S\clean_message('token="private value" password=\'another secret\' api_key=unquotedSECRET');
        foreach (['private value', 'another secret', 'unquotedSECRET'] as $secret) {
            self::assertStringNotContainsString($secret, $message);
        }
        self::assertSame(3, substr_count($message, '[redacted]'));
    }

    public function testRunningOutOfMemoryBlamesNoPlugin(): void
    {
        $entry = S\normalize_error([
            'type' => E_ERROR,
            'message' => 'Allowed memory size of 134217728 bytes exhausted (tried to allocate 20480 bytes)',
            'file' => ABSPATH . 'wp-content/plugins/elementor/includes/autoloader.php',
            'line' => 300,
        ]);
        self::assertSame('memory', $entry['cause']);
        self::assertSame('', $entry['source'], 'the file is only where PHP stopped');
        self::assertStringContainsString('ran out of memory', S\describe($entry));
        self::assertStringNotContainsString('plugin elementor', S\describe($entry));
        self::assertSame('timeout', S\cause('Maximum execution time of 30 seconds exceeded'));
    }

    public function testRepeatsAreCountedAndAStormIsNotRewritten(): void
    {
        $error = ['type' => E_ERROR, 'message' => 'boom', 'file' => ABSPATH . 'wp-content/plugins/a/a.php', 'line' => 1];
        S\record($error, '/', 1_000);
        self::assertNull(S\record($error, '/', 1_002), 'a repeat within WRITE_EVERY seconds is not written');
        $second = S\record($error, '/shop/', 1_010);
        self::assertIsArray($second);
        self::assertSame(2, $second['count']);
        self::assertSame(1_000, $second['first_at']);
        self::assertSame(1_010, $second['last_at']);
        self::assertCount(1, get_option(S\ERRORS_OPTION));
    }

    public function testTheLogKeepsTheNewestUpToItsLimit(): void
    {
        for ($i = 0; $i < S\MAX_ERRORS + 5; $i++) {
            S\record(['type' => E_ERROR, 'message' => 'error ' . $i, 'file' => '', 'line' => $i], '/', 1_000 + $i);
        }
        $stored = get_option(S\ERRORS_OPTION);
        self::assertCount(S\MAX_ERRORS, $stored);
        $newest = S\errors_since(0, 1);
        self::assertSame('error ' . (S\MAX_ERRORS + 4), $newest[0]['message']);
        self::assertSame([], array_filter($stored, static fn(array $e): bool => $e['message'] === 'error 0'));
    }

    public function testOtherKitsReadErrorsSinceATimeThroughTheFilter(): void
    {
        S\record(['type' => E_ERROR, 'message' => 'old', 'file' => '', 'line' => 1], '/', 1_000);
        S\record(['type' => E_ERROR, 'message' => 'new', 'file' => ABSPATH . 'wp-content/plugins/b/b.php', 'line' => 2], '/', 2_000);
        $errors = apply_filters(S\ERRORS_FILTER, [], 1_500);
        self::assertCount(1, $errors);
        self::assertSame('new', $errors[0]['message']);
        self::assertSame('new in wp-content/plugins/b/b.php:2, plugin b', $errors[0]['summary']);
    }

    public function testTheShutdownPathRecordsOnlyFatals(): void
    {
        // error_get_last() is whatever the last error was; a warning is not a fatal.
        @trigger_error('just a warning', E_USER_WARNING);
        S\on_shutdown();
        self::assertSame([], get_option(S\ERRORS_OPTION, []));
    }

    public function testTheReportCombinesErrorsPausedExtensionsAndContributedFailures(): void
    {
        $now = time();
        S\record(['type' => E_ERROR, 'message' => 'Uncaught TypeError: nope', 'file' => ABSPATH . 'wp-content/plugins/c/c.php', 'line' => 9], '/blog/', $now - 60);
        wp_paused_plugins()->paused['broken'] = ['type' => E_ERROR, 'message' => 'Paused because', 'file' => ABSPATH . 'wp-content/plugins/broken/broken.php', 'line' => 4];
        add_filter(S\COLLECT_FILTER, static function (array $items): array {
            $items[] = ['kind' => 'update_rolled_back', 'id' => 'abc123', 'at' => time() - 30, 'summary' => 'CMB2 2.13.4 rolled back: / went from 200 to 500', 'source' => 'cmb2'];
            $items[] = ['kind' => 'update_rolled_back', 'id' => 'old', 'at' => 5, 'summary' => 'too old'];
            $items[] = ['kind' => 'update_held_for_review', 'id' => 'held1', 'at' => time() - 20, 'summary' => 'The update of Foo to 2.0 was held for review and not installed: new owner', 'source' => 'foo'];
            $items[] = 'not an item';
            return $items;
        });

        $report = S\report([]);
        self::assertSame(['php_fatal' => 1, 'update_rolled_back' => 1, 'backup_failed' => 0, 'paused_extensions' => 1, 'php_warning' => 0], $report['counts']);
        self::assertSame('/blog/', $report['php_errors'][0]['url_path']);
        self::assertSame('c', $report['php_errors'][0]['source']);
        self::assertSame('broken', $report['paused_extensions'][0]['slug']);
        self::assertSame('wp-content/plugins/broken/broken.php', $report['paused_extensions'][0]['file']);
        self::assertSame('abc123', $report['update_failures'][0]['id']);
        self::assertCount(1, $report['update_failures']);
        self::assertSame('held1', $report['update_holds'][0]['id']);

        $summary = S\cloud_summary();
        self::assertSame(array_diff_key($report['counts'], ['php_warning' => 0]), $summary['counts'], 'the Cloud summary keeps its fatal-only counts');
        self::assertSame(gmdate('c', $now - 60), $summary['newest_fatal_at']);
        $kinds = array_column($summary['recent'], 'kind');
        sort($kinds);
        self::assertSame(['paused_extension', 'php_fatal', 'update_held_for_review', 'update_rolled_back'], $kinds);
        foreach ($summary['recent'] as $item) {
            self::assertSame(['id', 'kind', 'first_at', 'last_at', 'count', 'summary', 'source', 'file', 'line', 'url_path'], array_keys($item));
            self::assertMatchesRegularExpression('/^\d{4}-\d\d-\d\dT/', $item['last_at']);
            self::assertLessThanOrEqual(300 + 120, mb_strlen($item['summary']));
            self::assertStringNotContainsString(ABSPATH, json_encode($item, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        }
    }

    public function testTheSummaryOfAQuietSiteHasNoNewestFatal(): void
    {
        $summary = S\cloud_summary();
        self::assertNull($summary['newest_fatal_at']);
        self::assertSame([], $summary['recent']);
    }

    public function testWarningsAreCountedInMemoryAndWrittenOnceAtShutdown(): void
    {
        $level = error_reporting(E_ALL);
        $file = ABSPATH . 'wp-content/plugins/noisy/noisy.php';
        for ($i = 0; $i < 30; $i++) {
            S\note_warning(E_WARNING, 'Undefined array key "x" in ' . $file, $file, 12);
        }
        S\note_warning(E_USER_DEPRECATED, 'old_api() is deprecated', $file, 40);
        self::assertSame([], get_option(S\WARNINGS_OPTION, []), 'nothing is written while the request runs');

        S\flush_warnings();
        $rows = S\warnings_since();
        self::assertCount(2, $rows);
        self::assertSame(30, $rows[0]['count'], 'most frequent first');
        self::assertSame('E_WARNING', $rows[0]['type']);
        self::assertSame('Undefined array key "x" in wp-content/plugins/noisy/noisy.php', $rows[0]['message']);
        self::assertSame('noisy', $rows[0]['source']);
        self::assertSame('E_USER_DEPRECATED', $rows[1]['type']);
        self::assertSame([], get_option(S\ERRORS_OPTION, []), 'warnings never enter the fatal log');
        self::assertSame([], S\note_warning(0, '', '', 0), 'the request buffer is emptied after the flush');
    }

    public function testAWarningSeenAgainWithinAMinuteIsNotRewritten(): void
    {
        $group = [['error' => ['type' => E_WARNING, 'message' => 'w', 'file' => '', 'line' => 1], 'count' => 3]];
        self::assertTrue(S\record_warnings($group, '/', 1_000));
        self::assertFalse(S\record_warnings($group, '/', 1_000 + S\WARNING_WRITE_EVERY - 1), 'a fresh group costs no write');
        self::assertTrue(S\record_warnings($group, '/shop/', 1_000 + S\WARNING_WRITE_EVERY));
        $row = S\stored_warnings()[array_key_first(S\stored_warnings())];
        self::assertSame(6, $row['count'], 'the skipped request is not counted: a lower bound');
        self::assertSame(1_000, $row['first_at']);
        self::assertSame('/shop/', $row['url_path']);

        $mixed = array_merge($group, [['error' => ['type' => E_NOTICE, 'message' => 'new', 'file' => '', 'line' => 2], 'count' => 1]]);
        self::assertTrue(S\record_warnings($mixed, '/', 1_000 + S\WARNING_WRITE_EVERY + 1), 'a new group forces the write');
    }

    public function testOnlyReportedUnsilencedWarningTypesAreCountedAndTheRequestIsCapped(): void
    {
        $level = error_reporting(E_ALL & ~E_DEPRECATED & ~E_NOTICE);
        try {
            self::assertSame([], S\note_warning(E_DEPRECATED, 'hidden', 'a.php', 1), 'a type the site does not report');
            self::assertSame([], S\note_warning(E_NOTICE, 'hidden', 'a.php', 1));
            self::assertSame([], S\note_warning(E_USER_ERROR, 'fatal', 'a.php', 1), 'fatals are the other log');
            for ($i = 0; $i < S\REQUEST_WARNINGS + 5; $i++) {
                $seen = S\note_warning(E_WARNING, 'w' . $i, 'a.php', $i);
            }
            self::assertCount(S\REQUEST_WARNINGS, $seen);
        } finally {
            error_reporting($level);
        }
    }

    public function testTheHandlerChainsToTheEarlierOneAndSkipsSilencedWarnings(): void
    {
        $calls = [];
        $level = error_reporting(E_ALL);
        set_error_handler(static function (int $type, string $message) use (&$calls): bool {
            $calls[] = $message;
            return true;
        });
        try {
            // A fresh recorder instance is not possible (it installs once), so install the same
            // closure shape here: chained in front of the handler above.
            $previous = null;
            $previous = set_error_handler(static function (int $type, string $message, string $file = '', int $line = 0) use (&$previous): mixed {
                S\note_warning($type, $message, $file, $line);
                return is_callable($previous) ? call_user_func($previous, $type, $message, $file, $line) : false;
            });
            trigger_error('seen', E_USER_WARNING);
            @trigger_error('silenced', E_USER_WARNING);
            restore_error_handler();
        } finally {
            restore_error_handler();
            error_reporting($level);
        }
        self::assertSame(['seen', 'silenced'], $calls, 'the earlier handler still gets every error');
        self::assertSame(['seen'], array_column(array_column(S\note_warning(0, '', '', 0), 'error'), 'message'));
    }

    public function testTheReportListsWarningsApartFromFatals(): void
    {
        S\record_warnings([['error' => ['type' => E_WARNING, 'message' => 'Undefined variable $a', 'file' => ABSPATH . 'wp-content/themes/t/functions.php', 'line' => 3], 'count' => 2]], '/', time());
        $report = S\report([]);
        self::assertSame(0, $report['counts']['php_fatal']);
        self::assertSame(1, $report['counts']['php_warning']);
        self::assertSame('theme:t', $report['php_warnings'][0]['source']);
        self::assertSame(2, $report['php_warnings'][0]['count']);
        self::assertSame([], S\cloud_summary()['recent'], 'the Cloud summary stays fatals and failures only');
        self::assertSame([], apply_filters(S\ERRORS_FILTER, [], 0));
    }
}
