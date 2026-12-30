<?php

// SPDX-FileCopyrightText: 2026 GoBuildWP <dev@gobuildwp.com>
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace WPPilot\Telemetry;

if (!defined('ABSPATH')) {
    exit();
}

/**
 * How often each GoBuildWP tool was used and how it ended, counted per day.
 *
 * A second switch, separate from the daily report: somebody who agreed to the versions-only report
 * never agreed to this. While it is off nothing is counted, not even on this site.
 *
 * A count is a day, a GoBuildWP tool name, the kind of AI app, a fixed word for how it ended, and a
 * number. The error message itself is never kept or sent, because messages quote titles, addresses
 * and settings; result_kind() turns it into one word from a closed list. Tools of other plugins are
 * counted together as "other_plugin".
 */

const OPTION_TOOLS = 'wppilot_telemetry_tools';
const OPTION_TOOLS_SCHEMA = 'wppilot_telemetry_tools_schema';

/** Days of counts kept here and sent with each report, so a missed report loses nothing. */
const TOOL_DAYS = 7;
/** Rows one report may carry. A site has far fewer; this bounds the request. */
const TOOL_ROWS = 600;

function tools_enabled(): bool
{
    /** @var mixed $value */
    $value = get_option(OPTION_TOOLS, default_value: null);

    return enabled() && ($value === '1' || $value === true);
}

/**
 * Whether to ask: only somebody who never answered. "No" to the daily report counts as an answer to
 * both, so a site that switched reporting off is not asked again.
 */
function should_ask(): bool
{
    if (get_option(OPTION_TOOLS, default_value: null) !== null) {
        return false;
    }

    return !decided() || enabled();
}

/**
 * Record the choice about tool counts. Off deletes the counts here and asks the receiving end to
 * delete what it holds.
 */
function set_tools_enabled(bool $on): void
{
    $was = tools_enabled();
    update_option(OPTION_TOOLS, $on ? '1' : '0', autoload: true);

    if ($on) {
        return;
    }
    clear_tool_counts();
    if ($was) {
        send('tools-off');
    }
}

function tools_table(): string
{
    // @mago-expect lint:no-global -- $wpdb is WordPress' database handle.
    global $wpdb;
    /** @var \wpdb $wpdb */
    return $wpdb->prefix . 'wppilot_tool_counts';
}

function tools_table_ready(): bool
{
    return (int) get_option(OPTION_TOOLS_SCHEMA, 0) >= 1;
}

function install_tools_table(): bool
{
    // @mago-expect lint:no-global -- $wpdb is WordPress' database handle.
    global $wpdb;
    /** @var \wpdb $wpdb */
    if (!function_exists('dbDelta')) {
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    }
    $table = tools_table();
    $charset_collate = $wpdb->get_charset_collate();
    dbDelta("CREATE TABLE {$table} (
            day DATE NOT NULL,
            tool VARCHAR(100) NOT NULL,
            app VARCHAR(20) NOT NULL,
            kind VARCHAR(80) NOT NULL,
            calls INT UNSIGNED NOT NULL DEFAULT 0,
            PRIMARY KEY  (day, tool, app, kind)
        ) {$charset_collate};");

    // dbDelta() says nothing useful when CREATE is denied, so the table is read back.
    $suppress = $wpdb->suppress_errors(true);
    $exists = (string) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM %i', $table)) !== '';
    $wpdb->suppress_errors($suppress);
    if ($exists) {
        update_option(OPTION_TOOLS_SCHEMA, 1, autoload: true);
    }

    return $exists;
}

/**
 * The GoBuildWP tool a request-log entry names, as "wppilot_get_content". Another plugin's tool is
 * "other_plugin"; anything that is not a tool name at all is ''.
 */
function tool_name(string $logged): string
{
    $name = str_contains($logged, ' > ') ? substr($logged, (int) strpos($logged, ' > ') + 3) : $logged;
    $name = trim((string) preg_replace('/[^a-z0-9]+/', '_', strtolower($name)), '_');
    if ($name === '') {
        return '';
    }
    // The adapter's own tools: listing, describing and running abilities.
    if (preg_match('/^(?:mcp_adapter_)?(?:discover_abilities|get_ability_info|execute_ability)$/', $name) === 1) {
        return substr($name, 0, 100);
    }
    if (preg_match('/^(?:wppilot|gobuildwp)_/', $name) !== 1) {
        return 'other_plugin';
    }

    return substr($name, 0, 100);
}

/** The kind of AI app, from a closed list; its own name for itself is never passed on. */
function app_kind(string $client): string
{
    $client = strtolower($client);
    foreach (['cloud' => 'gobuildwp cloud', 'claude' => 'claude', 'chatgpt' => 'chatgpt', 'openai' => 'openai', 'cursor' => 'cursor', 'gemini' => 'gemini', 'copilot' => 'copilot', 'vscode' => 'visual studio', 'codex' => 'codex', 'grok' => 'grok', 'windsurf' => 'windsurf', 'antigravity' => 'antigravity'] as $kind => $needle) {
        if (str_contains($client, $needle)) {
            return $kind === 'openai' ? 'chatgpt' : $kind;
        }
    }

    return $client === '' ? 'unknown' : 'other';
}

/**
 * One word for how a call ended. The message is read here and thrown away.
 *
 * A crash may add the name of the missing PHP class or function, which is software, not content:
 * "crash:DOMDocument".
 */
function result_kind(string $outcome, string $error): string
{
    if ($outcome === 'ok') {
        return 'ok';
    }
    if (preg_match('/(?:Class|function) (?:&quot;|["\'])?([A-Za-z_][A-Za-z0-9_\\\\]{1,58})(?:\(\)|&quot;|["\'])* not found|undefined (?:function|method) ([A-Za-z_][A-Za-z0-9_\\\\:]{1,58})\(/', $error, $m) === 1) {
        return 'crash:' . ($m[1] !== '' ? $m[1] : $m[2]);
    }
    $rules = [
        'crash' => '/threw an exception|fatal error|critical error|invalid output/i',
        'approval' => '/approv|confirm\s*[=:]\s*true|confirmation/i',
        'needs_pro' => '/GoBuildWP Pro/i',
        'unknown_tool' => '/unknown tool|tool not found|ability .*(?:not found|does not exist|not registered)/i',
        'bad_input' => '/invalid input|validation failed|invalid settings|required property|not a valid property|is required|missing required|unknown key/i',
        'safety' => '/safety profile|not allowed|permission|not turned on|switched off|read.only|protected|capability|private/i',
        'not_found' => '/not found|does not exist|no longer exists/i',
        'timeout' => '/timed? ?out|cURL error/i',
        'limit' => '/rate limit|too many|quota/i',
    ];
    foreach ($rules as $kind => $pattern) {
        if (preg_match($pattern, $error) === 1) {
            return $kind;
        }
    }

    return $outcome === 'denied' ? 'denied' : 'other';
}

/**
 * Count one finished MCP request. Hooked to wppilot_mcp_request_finished; never fails the request.
 *
 * @param mixed $row The request-log row, see wppilot_mcp_request_log_row().
 */
function count_tool(mixed $row): void
{
    if (!is_array($row) || ($row['rpc_method'] ?? '') !== 'tools/call' || !tools_enabled()) {
        return;
    }
    $tool = tool_name((string) ($row['tool'] ?? ''));
    if ($tool === '') {
        return;
    }
    if (!tools_table_ready()) {
        // A host that denies CREATE would otherwise run dbDelta() on every request.
        if (get_transient('wppilot_tool_counts_failed') !== false) {
            return;
        }
        if (!install_tools_table()) {
            set_transient('wppilot_tool_counts_failed', 1, DAY_IN_SECONDS);
            return;
        }
    }

    // @mago-expect lint:no-global -- $wpdb is WordPress' database handle.
    global $wpdb;
    /** @var \wpdb $wpdb */
    $suppress = $wpdb->suppress_errors(true);
    // One statement, so two calls ending together are both counted.
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- A plugin table with no WordPress API.
    $wpdb->query($wpdb->prepare(
        'INSERT INTO %i (day, tool, app, kind, calls) VALUES (%s, %s, %s, %s, 1) ON DUPLICATE KEY UPDATE calls = calls + 1',
        tools_table(),
        gmdate('Y-m-d'),
        $tool,
        app_kind((string) ($row['credential_label'] ?? '') === 'GoBuildWP Cloud' ? 'GoBuildWP Cloud' : (string) ($row['client'] ?? '')),
        result_kind((string) ($row['outcome'] ?? ''), (string) ($row['error'] ?? '')),
    ));
    $wpdb->suppress_errors($suppress);
}

/**
 * The counts a report carries: the last TOOL_DAYS days, as [day, tool, app, kind, calls]. The same day
 * is sent again with its newest total, so the receiving end replaces rather than adds.
 *
 * @return list<array{0: string, 1: string, 2: string, 3: string, 4: int}>
 */
function tool_counts(): array
{
    if (!tools_enabled() || !tools_table_ready()) {
        return [];
    }
    // @mago-expect lint:no-global -- $wpdb is WordPress' database handle.
    global $wpdb;
    /** @var \wpdb $wpdb */
    $since = gmdate('Y-m-d', time() - TOOL_DAYS * DAY_IN_SECONDS);
    $suppress = $wpdb->suppress_errors(true);
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Bounding a plugin table.
    $wpdb->query($wpdb->prepare('DELETE FROM %i WHERE day < %s', tools_table(), $since));
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Read once a day by the report.
    $rows = $wpdb->get_results($wpdb->prepare('SELECT day, tool, app, kind, calls FROM %i ORDER BY calls DESC LIMIT %d', tools_table(), TOOL_ROWS), ARRAY_A);
    $wpdb->suppress_errors($suppress);

    $out = [];
    foreach (is_array($rows) ? $rows : [] as $row) {
        $out[] = [(string) $row['day'], (string) $row['tool'], (string) $row['app'], (string) $row['kind'], (int) $row['calls']];
    }

    return $out;
}

function clear_tool_counts(): void
{
    if (!tools_table_ready()) {
        return;
    }
    // @mago-expect lint:no-global -- $wpdb is WordPress' database handle.
    global $wpdb;
    /** @var \wpdb $wpdb */
    $suppress = $wpdb->suppress_errors(true);
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- A plugin table with no WordPress API.
    $wpdb->query($wpdb->prepare('DELETE FROM %i', tools_table()));
    $wpdb->suppress_errors($suppress);
}
