<?php

// SPDX-FileCopyrightText: 2026 GoBuildWP <dev@gobuildwp.com>
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace WPPilot\Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * "Report a bug" (includes/chat/bug-report.php): what is redacted and how the report reads.
 * The report is shown to the person to copy or download; nothing here sends it anywhere.
 */
final class ChatBugReportTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        require_once dirname(__DIR__, 2) . '/includes/chat/element-refs.php';
        require_once dirname(__DIR__, 2) . '/includes/chat/bug-report.php';
    }

    public function test_secrets_emails_and_paths_are_redacted(): void
    {
        $marker = WPPILOT_REDACTION_MARKER;
        $text = implode("\n", [
            'Mail owner@example.com about it',
            'password=hunter2 and "api_key": "abc123"',
            'token: s3cr3tvalue',
            'Cookie: wordpress_logged_in_0123abcd=admin%7C1700000000%7Cxyz; wp-settings-1=libraryContent',
            'app password abcd EFGH 1234 ijkl MNOP 5678',
            'Fatal error in /var/www/site/wp-content/plugins/x.php',
            'Please make this page look more like the old one',
        ]);

        $out = wppilot_chat_bug_report_redact($text, '/var/www/site');

        self::assertStringNotContainsString('owner@example.com', $out);
        self::assertStringContainsString('[email redacted]', $out);
        self::assertStringNotContainsString('hunter2', $out);
        self::assertStringNotContainsString('abc123', $out);
        self::assertStringNotContainsString('s3cr3tvalue', $out);
        self::assertStringNotContainsString('admin%7C', $out);
        self::assertStringContainsString('wordpress_logged_in_0123abcd=' . $marker, $out);
        self::assertStringNotContainsString('EFGH 1234', $out);
        self::assertStringContainsString('[wp-root]/wp-content/plugins/x.php', $out);
        self::assertStringContainsString('make this page look more like', $out, 'six ordinary words are not an application password');
    }

    public function test_windows_paths_are_redacted_too(): void
    {
        $out = wppilot_chat_bug_report_redact('in C:\\sites\\wp\\wp-includes\\load.php', 'C:\\sites\\wp');

        self::assertSame('in [wp-root]/wp-includes\\load.php', $out);
    }

    public function test_markdown_quotes_turns_and_keeps_table_cells_on_one_line(): void
    {
        $report = wppilot_chat_bug_report_markdown([
            'environment' => ['WordPress' => '7.0', 'Theme' => "Odd | Theme\nName"],
            'plugins' => ['GoBuildWP 1.20.0'],
            'turns' => [
                ['role' => 'user', 'content' => "## Not a heading\nsecond line", 'created_at' => 1_791_000_000, 'attachments' => 1, 'elements' => 2],
                ['role' => 'assistant', 'content' => '', 'created_at' => 0, 'attachments' => 0, 'elements' => 0],
            ],
            'session_errors' => [['ability' => 'wppilot/update-post', 'status' => 'failed', 'error' => 'Write to me@example.com failed']],
            'log_errors' => [[
                'when' => '2026-10-03 12:00', 'tool' => 'wppilot/x', 'rpc_method' => 'tools/call',
                'outcome' => 'error', 'http_status' => '500', 'error' => "line one\nline | two",
            ]],
            'generated_at' => 1_791_000_000,
        ]);

        self::assertStringStartsWith('# GoBuildWP bug report', $report);
        self::assertStringContainsString('| Theme | Odd \\| Theme Name |', $report);
        self::assertStringContainsString("> ## Not a heading\n> second line", $report);
        self::assertStringContainsString('_1 image(s), not included; 2 picked element(s)_', $report);
        self::assertStringContainsString("### Assistant\n\n> (empty)", $report);
        self::assertStringContainsString('- `wppilot/update-post` failed: Write to [email redacted] failed', $report);
        self::assertStringContainsString('| 2026-10-03 12:00 | wppilot/x | tools/call | error | 500 | line one line \\| two |', $report);
        self::assertStringNotContainsString('me@example.com', $report);
    }

    public function test_empty_sections_say_so(): void
    {
        $report = wppilot_chat_bug_report_markdown([
            'environment' => [],
            'plugins' => [],
            'turns' => [],
            'session_errors' => [],
            'log_errors' => [],
            'generated_at' => 1_791_000_000,
        ]);

        self::assertStringContainsString('_None found._', $report);
        self::assertStringContainsString("_No turns included._\n\n## Ability errors", $report);
        self::assertStringContainsString('_None in the request log._', $report);
    }
}
