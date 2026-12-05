<?php

// SPDX-FileCopyrightText: 2026 GoBuildWP <dev@gobuildwp.com>
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace WPPilot\Tests\Unit;

use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;
use WP_Ability;
use WP_Error;
use WPPilot_Test_Sqlite_Wpdb;
use WPPilot_Test_State;

/**
 * Refused agent calls in the ledger (includes/refused-calls.php): what is recorded and what is
 * not, how repeats collapse, the daily cap, the kind filter, and that undo refuses such a row.
 *
 * Separate processes: the agent identity lives in includes/connections.php, which the bootstrap
 * does not load and which changes what other suites see once it is.
 */
#[RunTestsInSeparateProcesses]
final class RefusedCallsTest extends TestCase
{
    private const MCP_AGENT = [
        'method' => 'oauth',
        'credential' => 'cred-1',
        'label' => 'Test client',
        'client' => 'test-client',
        'client_version' => '1.0',
    ];

    private const DIRECT_AGENT = [
        'method' => 'direct',
        'credential' => '',
        'label' => '',
        'client' => '',
        'client_version' => '',
    ];

    /** @var array<string, mixed> */
    private array $savedOptions = [];

    private mixed $savedFilters = null;

    private mixed $savedWpdb = null;

    private int $savedUser = 0;

    protected function setUp(): void
    {
        require_once dirname(__DIR__) . '/doubles/sqlite-wpdb.php';
        require_once dirname(__DIR__, 2) . '/includes/connections.php';
        require_once dirname(__DIR__, 2) . '/includes/abilities/change-log.php';
        $this->savedOptions = WPPilot_Test_State::$options;
        $this->savedFilters = $GLOBALS['wp_filter'] ?? null;
        $this->savedWpdb = $GLOBALS['wpdb'] ?? null;
        $this->savedUser = WPPilot_Test_State::$current_user_id;
        unset($GLOBALS['wp_filter']['wppilot_pre_ability_execute']);
        foreach ([
            WPPILOT_CHANGE_LOG_OPTION,
            WPPILOT_REFUSED_STATE_OPTION,
            WPPILOT_CHANGES_SCHEMA_OPTION,
            WPPILOT_CHANGES_STORAGE_OPTION,
            WPPILOT_CHANGES_MIGRATION_OPTION,
            WPPILOT_CHANGES_ERROR_OPTION,
            WPPILOT_LEDGER_CHAIN_HEAD_OPTION,
        ] as $option) {
            unset(WPPilot_Test_State::$options[$option]);
        }
        WPPilot_Test_State::$options[WPPILOT_SAFETY_PROFILE_OPTION] = 'production';
        WPPilot_Test_State::$current_user_id = 7;
        wppilot_current_agent(self::MCP_AGENT);
        wppilot_refused_first_in_request(reset: true);
    }

    protected function tearDown(): void
    {
        WPPilot_Test_State::$options = $this->savedOptions;
        WPPilot_Test_State::$current_user_id = $this->savedUser;
        $GLOBALS['wpdb'] = $this->savedWpdb;
        if ($this->savedFilters === null) {
            unset($GLOBALS['wp_filter']);
        } else {
            $GLOBALS['wp_filter'] = $this->savedFilters;
        }
        wppilot_current_agent(self::DIRECT_AGENT);
        wppilot_refused_first_in_request(reset: true);
    }

    // Recording.

    public function testAGateRefusalIsRecordedWithoutTheInput(): void
    {
        $refused = wppilot_gate_ability_call($this->destructive(), ['post_id' => 3], 'mcp');
        self::assertInstanceOf(WP_Error::class, $refused);
        self::assertSame('wppilot_confirmation_required', $refused->get_error_code());

        $rows = wppilot_query_change_log(['kind' => 'refused']);
        self::assertCount(1, $rows);
        $row = $rows[0];
        self::assertSame('refused', $row['kind']);
        self::assertSame('wppilot/delete-post', $row['ability']);
        self::assertSame('wppilot_confirmation_required', $row['refusal']['code']);
        self::assertNotSame('', $row['refusal']['message']);
        self::assertLessThanOrEqual(WPPILOT_REFUSED_MESSAGE_MAX, strlen($row['refusal']['message']));
        self::assertNotSame('', $row['risk']);
        self::assertSame(7, $row['user']['id']);
        self::assertSame('oauth', $row['agent']['method']);
        self::assertSame('mcp', $row['transport']);
        self::assertArrayNotHasKey('input', $row);
        self::assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $row['input_sha256']);
        self::assertFalse($row['rollback']['reversible']);
        self::assertSame(1, $row['refused_repeats']);
    }

    public function testAPassedCallIsNotARefusal(): void
    {
        $passed = wppilot_gate_ability_call($this->destructive(), ['post_id' => 3, 'confirm' => true], 'mcp');

        self::assertSame(['post_id' => 3], $passed);
        self::assertSame([], wppilot_query_change_log(['kind' => 'refused']));
    }

    public function testAnonymousCallsAreSkipped(): void
    {
        WPPilot_Test_State::$current_user_id = 0;
        wppilot_refused_record('wppilot/delete-post', $this->destructive(), $this->confirmError(), 'mcp', []);

        self::assertSame([], wppilot_query_change_log(['kind' => 'refused']));
    }

    public function testCallsWithNoAgentIdentityAreSkippedExceptChat(): void
    {
        wppilot_current_agent(self::DIRECT_AGENT);
        wppilot_refused_record('wppilot/delete-post', $this->destructive(), $this->confirmError(), 'rest', []);
        self::assertSame([], wppilot_query_change_log(['kind' => 'refused']), 'a direct REST call is a person, not an agent');

        wppilot_refused_record('wppilot/delete-post', $this->destructive(), $this->confirmError(), 'chat', []);
        $rows = wppilot_query_change_log(['kind' => 'refused']);
        self::assertCount(1, $rows, 'GoBuildWP Chat is an agent even on a cookie session');
        self::assertSame('chat', $rows[0]['transport']);
    }

    public function testReadsAndDryRunsAreSkipped(): void
    {
        $read = new WP_Ability('wppilot/list-posts', ['annotations' => ['readonly' => true]]);
        wppilot_refused_record('wppilot/list-posts', $read, $this->confirmError(), 'mcp', []);

        $dry = new WP_Ability('wppilot/delete-post', [], [
            'type' => 'object',
            'properties' => ['post_id' => ['type' => 'integer'], 'dry_run' => ['type' => 'boolean']],
        ]);
        wppilot_refused_record('wppilot/delete-post', $dry, $this->confirmError(), 'mcp', ['post_id' => 3, 'dry_run' => true]);

        self::assertSame([], wppilot_query_change_log(['kind' => 'refused']));
    }

    public function testHeldAndInputRequiredOutcomesAreNotRefusals(): void
    {
        foreach (WPPILOT_REFUSED_IGNORED_CODES as $code) {
            wppilot_refused_record('wppilot/delete-post', $this->destructive(), new WP_Error($code, 'Held.'), 'mcp', []);
        }

        self::assertContains('wppilot_pro_awaiting_approval', WPPILOT_REFUSED_IGNORED_CODES);
        self::assertSame([], wppilot_query_change_log(['kind' => 'refused']));
    }

    public function testAFalsePermissionResultIsRecordedAndReturnedUntouched(): void
    {
        $ability = $this->destructive();

        self::assertFalse(wppilot_refused_observe_permission(false, 'wppilot/delete-post', ['post_id' => 3], $ability));
        self::assertTrue(wppilot_refused_observe_permission(true, 'wppilot/delete-post', ['post_id' => 3], $ability));

        $rows = wppilot_query_change_log(['kind' => 'refused']);
        self::assertCount(1, $rows);
        self::assertSame('wppilot_permission_denied', $rows[0]['refusal']['code']);
    }

    public function testOneCallRefusedTwiceInARequestIsOneRefusal(): void
    {
        wppilot_refused_record('wppilot/delete-post', $this->destructive(), $this->confirmError(), 'mcp', []);
        wppilot_refused_record('wppilot/delete-post', $this->destructive(), $this->confirmError(), 'mcp', []);

        $rows = wppilot_query_change_log(['kind' => 'refused']);
        self::assertCount(1, $rows);
        self::assertSame(1, $rows[0]['refused_repeats']);
    }

    public function testTheMessageIsPlainMaskedAndTrimmed(): void
    {
        $message = wppilot_refused_message(new WP_Error('x', '<b>Ask</b> owner@example.com ' . str_repeat('word ', 200)));

        self::assertStringNotContainsString('<b>', $message);
        self::assertStringNotContainsString('owner@example.com', $message);
        self::assertSame(WPPILOT_REFUSED_MESSAGE_MAX, strlen($message));
        self::assertStringEndsWith('...', $message);
    }

    // Collapsing.

    public function testRepeatsCollapseInsideTheWindow(): void
    {
        $now = 1_800_000_000;
        $first = wppilot_refused_store($this->row(), $now);
        self::assertSame($first, wppilot_refused_store($this->row(), $now + 60));
        self::assertSame($first, wppilot_refused_store($this->row(), $now + 120));

        $row = wppilot_get_change($first);
        self::assertSame(3, $row['refused_repeats']);
        self::assertSame(gmdate('c', $now + 120), $row['refused_last_at']);
        self::assertCount(1, wppilot_query_change_log(['kind' => 'refused']));
    }

    public function testADifferentReasonOrAgentOpensANewRow(): void
    {
        $now = 1_800_000_000;
        $first = wppilot_refused_store($this->row(), $now);
        self::assertNotSame($first, wppilot_refused_store($this->row('wppilot_safety_profile_blocked'), $now + 1));
        self::assertNotSame($first, wppilot_refused_store($this->row(client: 'other-client'), $now + 2));

        self::assertCount(3, wppilot_query_change_log(['kind' => 'refused']));
    }

    public function testTheWindowClosesAfterAnHour(): void
    {
        $now = 1_800_000_000;
        $first = wppilot_refused_store($this->row(), $now);
        $second = wppilot_refused_store($this->row(), $now + WPPILOT_REFUSED_COLLAPSE_SECONDS);

        self::assertNotSame($first, $second);
        self::assertSame(1, wppilot_get_change($first)['refused_repeats']);
    }

    public function testARowThatWasClearedIsReopened(): void
    {
        $now = 1_800_000_000;
        $first = wppilot_refused_store($this->row(), $now);
        unset(WPPilot_Test_State::$options[WPPILOT_CHANGE_LOG_OPTION]);

        $second = wppilot_refused_store($this->row(), $now + 5);
        self::assertNotSame($first, $second);
        self::assertNotNull(wppilot_get_change($second));
    }

    public function testPastTheDailyCapRefusalsCountOnOneSummaryRow(): void
    {
        $now = 1_800_000_000;
        WPPilot_Test_State::$options[WPPILOT_REFUSED_STATE_OPTION] = [
            'day' => gmdate('Y-m-d', $now),
            'rows' => WPPILOT_REFUSED_DAILY_ROWS,
            'open' => [],
        ];

        $overflow = wppilot_refused_store($this->row(), $now);
        self::assertSame($overflow, wppilot_refused_store($this->row('another_code', 'another-client'), $now + 7200));

        $row = wppilot_get_change($overflow);
        self::assertSame(WPPILOT_REFUSED_OVERFLOW_ABILITY, $row['ability']);
        self::assertSame('wppilot_refusals_over_daily_limit', $row['refusal']['code']);
        self::assertSame(2, $row['refused_repeats']);
        self::assertSame([], $row['agent']);
        self::assertCount(1, wppilot_query_change_log(['kind' => 'refused']));

        // A new UTC day starts the quota again.
        $tomorrow = $now + DAY_IN_SECONDS;
        self::assertNotSame($overflow, wppilot_refused_store($this->row(), $tomorrow));
        self::assertSame(1, WPPilot_Test_State::$options[WPPILOT_REFUSED_STATE_OPTION]['rows']);
    }

    public function testRefusedRowsNeverPushChangesOutOfTheOptionLedger(): void
    {
        $log = [];
        for ($i = 0; $i < WPPILOT_CHANGE_LOG_MAX; $i++) {
            $log[] = ['id' => 'c' . $i, 'kind' => 'change'];
        }
        for ($i = 0; $i < 50; $i++) {
            $log[] = ['id' => 'r' . $i, 'kind' => 'refused'];
        }

        $trimmed = wppilot_change_option_trim($log);
        self::assertCount(WPPILOT_CHANGE_LOG_MAX + 50, $trimmed, 'refusals do not count against the change limit');

        // Past the refused allowance, the oldest rows go first, whatever their kind.
        for ($i = 50; $i < WPPILOT_REFUSED_DAILY_ROWS + 10; $i++) {
            $log[] = ['id' => 'r' . $i, 'kind' => 'refused'];
        }
        $trimmed = wppilot_change_option_trim($log);
        self::assertCount(WPPILOT_CHANGE_LOG_MAX + WPPILOT_REFUSED_DAILY_ROWS + 1, $trimmed);
    }

    // Kind filtering and visibility.

    public function testTheKindFilterSeparatesRefusalsFromChanges(): void
    {
        wppilot_store_change(['id' => 'a-change', 'kind' => 'change', 'ability' => 'wppilot/update-post', 'recorded_at' => gmdate('c')]);
        $refused = wppilot_refused_store($this->row(), time());

        self::assertSame([$refused], array_column(wppilot_query_change_log(['kind' => 'refused']), 'id'));
        self::assertSame(['a-change'], array_column(wppilot_query_change_log(['kind' => 'change']), 'id'));
        self::assertSame(1, wppilot_count_change_log(['kind' => 'change']), 'the "AI made N changes" count reads kind change');
        self::assertCount(2, wppilot_query_change_log());

        $summary = wppilot_change_public_summary((array) wppilot_get_change($refused));
        self::assertSame('refused', $summary['kind']);
        self::assertFalse($summary['reversible']);
        self::assertSame('wppilot_confirmation_required', $summary['refusal']['code']);
        self::assertSame(1, $summary['refusal']['repeats']);
        self::assertArrayNotHasKey('refusal', wppilot_change_public_summary((array) wppilot_get_change('a-change')));

        $export = wppilot_change_export_row((array) wppilot_get_change($refused));
        self::assertSame('refused', $export['kind']);
        self::assertSame('wppilot_confirmation_required', $export['refusal_code']);
        self::assertSame(1, $export['repeats']);
        self::assertSame([], $export['input']);
        self::assertSame(0, wppilot_change_export_row((array) wppilot_get_change('a-change'))['repeats']);
    }

    // Rollback.

    public function testUndoRefusesARefusedRow(): void
    {
        $id = wppilot_refused_store($this->row(), time());

        $result = wppilot_rollback_change($id);
        self::assertInstanceOf(WP_Error::class, $result);
        self::assertSame('wppilot_change_not_reversible', $result->get_error_code());
        self::assertSame(409, $result->get_error_data()['status']);
        self::assertFalse(wppilot_get_change($id)['rolled_back']);

        $forced = wppilot_rollback_change($id, force: true);
        self::assertInstanceOf(WP_Error::class, $forced, 'force does not undo a call that never ran');
    }

    // Table storage.

    public function testInTableStorageRepeatsKeepTheChainAndThePruneSparesChanges(): void
    {
        $GLOBALS['wpdb'] = new WPPilot_Test_Sqlite_Wpdb();
        $result = wppilot_changes_install_and_migrate();
        self::assertSame('table', $result['storage'], $result['error']);

        $now = time();
        wppilot_store_change(['id' => 'old-change', 'kind' => 'change', 'ability' => 'wppilot/update-post', 'recorded_at' => gmdate('c', $now)]);
        $refused = wppilot_refused_store($this->row(), $now);
        wppilot_refused_store($this->row(), $now + 1);
        wppilot_refused_store($this->row('wppilot_safety_profile_blocked'), $now + 2);
        wppilot_store_change(['id' => 'new-change', 'kind' => 'change', 'ability' => 'wppilot/update-post', 'recorded_at' => gmdate('c', $now)]);

        self::assertSame(2, wppilot_get_change($refused)['refused_repeats']);
        $report = wppilot_ledger_chain_verify();
        self::assertTrue($report['intact'], wppilot_ledger_chain_summary($report));

        add_filter('wppilot_change_retention', static fn(array $policy): array => ['max_rows' => 1] + $policy);
        self::assertSame(1, wppilot_changes_prune($now)['deleted'], 'only the older change goes: refusals do not count toward max_rows');
        self::assertSame(['new-change'], array_column(wppilot_query_change_log(['kind' => 'change']), 'id'));
        self::assertCount(2, wppilot_query_change_log(['kind' => 'refused']));
        $report = wppilot_ledger_chain_verify();
        self::assertTrue($report['intact'], wppilot_ledger_chain_summary($report));
    }

    private function destructive(): WP_Ability
    {
        return new WP_Ability('wppilot/delete-post', [], [
            'type' => 'object',
            'properties' => ['post_id' => ['type' => 'integer']],
        ]);
    }

    private function confirmError(): WP_Error
    {
        return new WP_Error('wppilot_confirmation_required', 'Pass confirm=true.');
    }

    /** @return array<string, mixed> */
    private function row(string $code = 'wppilot_confirmation_required', string $client = 'test-client'): array
    {
        wppilot_current_agent(['client' => $client] + self::MCP_AGENT);
        $row = wppilot_refused_row('wppilot/delete-post', $this->destructive(), new WP_Error($code, 'Refused.'), 'mcp', ['post_id' => 3]);
        wppilot_current_agent(self::MCP_AGENT);

        return $row;
    }
}
