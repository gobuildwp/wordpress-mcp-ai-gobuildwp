<?php

// SPDX-FileCopyrightText: 2026 GoBuildWP <dev@gobuildwp.com>
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

/**
 * GoBuildWP Chat: "Report a bug".
 *
 * Builds a Markdown report the person reads, edits, then copies or downloads
 * themselves. Nothing is sent anywhere: there is no outbound request in this
 * file, and the REST route only returns the text to the browser that asked.
 *
 * The report carries the versions a maintainer needs (WordPress, PHP,
 * GoBuildWP, active plugins, theme), the chat turns the person ticked, and the
 * recent ability failures from the chat session and the MCP request log.
 * Everything passes through the output guard's redaction patterns plus the
 * report-specific ones below (emails, application passwords, password-like
 * values, auth cookies, the server path), because people paste reports into
 * public issue trackers.
 */

if (!defined('ABSPATH')) {
    exit();
}

const WPPILOT_CHAT_BUG_REPORT_MAX_TURNS = 20;

const WPPILOT_CHAT_BUG_REPORT_MAX_ERRORS = 10;

const WPPILOT_CHAT_BUG_REPORT_TURN_MAX = 4000;

/**
 * Redact a string for a report that may be pasted in public.
 *
 * @param string $abspath The WordPress root on this server, replaced by `[wp-root]/`.
 */
function wppilot_chat_bug_report_redact(string $text, string $abspath = ''): string
{
    $count = 0;
    $text = wppilot_redact_string($text, $count);

    if ($abspath !== '') {
        $root = rtrim($abspath, '/\\');
        if ($root !== '') {
            $text = str_replace(
                [$root . '/', $root . '\\', str_replace('\\', '/', $root) . '/'],
                '[wp-root]/',
                $text,
            );
        }
    }

    $marker = WPPILOT_REDACTION_MARKER;
    $patterns = [
        // WordPress auth and session cookies: name=value pairs.
        '/\b(wordpress_(?:logged_in_|sec_|test_cookie)?[a-f0-9]*|wp-settings(?:-time)?-\d+)=[^;\s"\']+/i' => '$1=' . $marker,
        // Application passwords: six groups of four letters/digits. The digit lookahead
        // keeps six ordinary four-letter words ("make this page look more like") intact.
        '/\b(?=[A-Za-z0-9 ]{0,28}\d)[A-Za-z0-9]{4}(?: [A-Za-z0-9]{4}){5}\b/' => $marker,
        // password / passwd / pwd / secret / token / api key followed by a value.
        '/\b((?:pass(?:word|wd)?|pwd|secret|token|api[_-]?key|auth[_-]?key|private[_-]?key|client[_-]?secret)["\']?\s*[:=]\s*)(["\']?)[^\s"\',;&]+\2/i' => '$1$2' . $marker . '$2',
        // Email addresses.
        '/[A-Za-z0-9._%+-]+@[A-Za-z0-9.-]+\.[A-Za-z]{2,}/' => '[email redacted]',
    ];
    foreach ($patterns as $pattern => $replacement) {
        $next = preg_replace($pattern, $replacement, $text);
        if (is_string($next)) {
            $text = $next;
        }
    }

    return $text;
}

/**
 * What the report says about this install. No site URL, no user names.
 *
 * @return array<string, string>
 */
function wppilot_chat_bug_report_environment(): array
{
    // @mago-expect lint:no-global -- WordPress' version global.
    global $wp_version;

    $theme = function_exists('wp_get_theme') ? wp_get_theme() : null;
    $status = wppilot_chat_status();
    $environment = [
        'WordPress' => is_string($wp_version ?? null) ? $wp_version : (string) get_bloginfo('version'),
        'PHP' => PHP_VERSION,
        'GoBuildWP' => defined('WPPILOT_VERSION') ? (string) WPPILOT_VERSION : 'unknown',
        'GoBuildWP Pro' => defined('WPPILOT_PRO_VERSION') ? (string) WPPILOT_PRO_VERSION : 'not active',
        'Multisite' => is_multisite() ? 'yes' : 'no',
        'Locale' => get_locale(),
        'Theme' => $theme instanceof WP_Theme
            ? $theme->get('Name') . ' ' . $theme->get('Version')
            : 'unknown',
        'Safety profile' => function_exists('wppilot_effective_safety_profile')
            ? wppilot_effective_safety_profile()
            : 'unknown',
        'Chat status' => (string) ($status['reason'] ?? 'unknown'),
        'Request log' => function_exists('wppilot_mcp_request_log_installed') && wppilot_mcp_request_log_installed()
            ? 'installed'
            : 'not installed',
    ];

    return $environment;
}

/**
 * Active plugins as "Name version", sorted.
 *
 * @return list<string>
 */
function wppilot_chat_bug_report_plugins(): array
{
    if (!function_exists('get_plugins')) {
        require_once ABSPATH . 'wp-admin/includes/plugin.php';
    }
    $active = get_option('active_plugins', []);
    $active = is_array($active) ? $active : [];
    if (is_multisite()) {
        $network = get_site_option('active_sitewide_plugins', []);
        $active = array_merge($active, is_array($network) ? array_keys($network) : []);
    }
    $plugins = get_plugins();
    $out = [];
    // @mago-expect analysis:mixed-assignment
    foreach (array_unique($active) as $file) {
        if (!is_string($file) || !is_array($plugins[$file] ?? null)) {
            continue;
        }
        $name = is_string($plugins[$file]['Name'] ?? null) ? $plugins[$file]['Name'] : $file;
        $version = is_string($plugins[$file]['Version'] ?? null) ? $plugins[$file]['Version'] : '';
        $out[] = trim($name . ' ' . $version);
    }
    sort($out);

    return $out;
}

/**
 * Recent failed MCP requests. Credential, credential label and user id are
 * left out: they identify people and keys, and a maintainer does not need them.
 *
 * @return list<array{when: string, tool: string, rpc_method: string, outcome: string, http_status: string, error: string}>
 */
function wppilot_chat_bug_report_log_errors(int $limit = WPPILOT_CHAT_BUG_REPORT_MAX_ERRORS): array
{
    if (!function_exists('wppilot_mcp_request_log_query') || !wppilot_mcp_request_log_installed()) {
        return [];
    }

    $errors = [];
    // Failures are rare next to successes, so read a wider window and keep the failures.
    foreach (wppilot_mcp_request_log_query([], limit: 200) as $row) {
        if (($row['outcome'] ?? 'ok') === 'ok') {
            continue;
        }
        $errors[] = [
            'when' => (string) ($row['created_at'] ?? ''),
            'tool' => (string) ($row['tool'] ?? ''),
            'rpc_method' => (string) ($row['rpc_method'] ?? ''),
            'outcome' => (string) ($row['outcome'] ?? ''),
            'http_status' => (string) ($row['http_status'] ?? ''),
            'error' => (string) ($row['error'] ?? ''),
        ];
        if (count($errors) >= $limit) {
            break;
        }
    }

    return $errors;
}

/**
 * Failed or denied ability calls in a chat session, newest first.
 *
 * @param array<string, mixed> $session
 * @return list<array{ability: string, status: string, error: string}>
 */
function wppilot_chat_bug_report_session_errors(array $session, int $limit = WPPILOT_CHAT_BUG_REPORT_MAX_ERRORS): array
{
    $errors = [];
    foreach (array_reverse(wppilot_chat_session_list($session, key: 'tool_calls')) as $call) {
        $status = is_string($call['status'] ?? null) ? $call['status'] : '';
        $error = is_string($call['error'] ?? null) ? $call['error'] : '';
        if ($status !== 'failed' && $status !== 'denied' && $error === '') {
            continue;
        }
        $errors[] = [
            'ability' => is_string($call['ability'] ?? null) ? $call['ability'] : '',
            'status' => $status,
            'error' => $error,
        ];
        if (count($errors) >= $limit) {
            break;
        }
    }

    return $errors;
}

/**
 * The chat turns the person ticked, in conversation order.
 *
 * @param array<string, mixed> $session
 * @param list<string> $message_ids
 * @return list<array{role: string, content: string, created_at: int, attachments: int, elements: int}>
 */
function wppilot_chat_bug_report_turns(array $session, array $message_ids): array
{
    if ($message_ids === []) {
        return [];
    }
    $wanted = array_flip($message_ids);
    $turns = [];
    foreach (wppilot_chat_session_list($session, key: 'messages') as $message) {
        $id = is_string($message['id'] ?? null) ? $message['id'] : '';
        if (!isset($wanted[$id])) {
            continue;
        }
        $role = is_string($message['role'] ?? null) ? $message['role'] : '';
        if ($role !== 'user' && $role !== 'assistant') {
            continue;
        }
        $turns[] = [
            'role' => $role,
            'content' => is_string($message['content'] ?? null) ? $message['content'] : '',
            'created_at' => (int) ($message['created_at'] ?? 0),
            'attachments' => count(wppilot_chat_message_attachments($message)),
            'elements' => count(wppilot_chat_message_element_refs($message)),
        ];
    }

    return array_slice($turns, -WPPILOT_CHAT_BUG_REPORT_MAX_TURNS);
}

/**
 * Assemble the report. Pure: everything it prints comes in through $data.
 *
 * @param array{
 *     environment: array<string, string>,
 *     plugins: list<string>,
 *     turns: list<array{role: string, content: string, created_at: int, attachments: int, elements: int}>,
 *     session_errors: list<array{ability: string, status: string, error: string}>,
 *     log_errors: list<array{when: string, tool: string, rpc_method: string, outcome: string, http_status: string, error: string}>,
 *     generated_at: int,
 *     abspath?: string,
 * } $data
 */
function wppilot_chat_bug_report_markdown(array $data): string
{
    $abspath = $data['abspath'] ?? '';
    $clean = static fn(string $text): string => wppilot_chat_bug_report_redact($text, $abspath);
    // Inline values sit in table cells or list items; keep each on one line.
    $inline = static fn(string $text): string => str_replace(
        ['|', "\r", "\n"],
        ['\\|', ' ', ' '],
        $clean($text),
    );

    $lines = [
        '# GoBuildWP bug report',
        '',
        '_Generated ' . gmdate('Y-m-d H:i', $data['generated_at']) . ' UTC. Review it before sharing: secrets, emails and server paths were redacted automatically, but only you know what else is private._',
        '',
        '## What happened',
        '',
        '<!-- Describe what you asked for, what you expected and what happened instead. -->',
        '',
        '## Environment',
        '',
        '| | |',
        '| --- | --- |',
    ];
    foreach ($data['environment'] as $label => $value) {
        $lines[] = '| ' . $inline($label) . ' | ' . $inline($value) . ' |';
    }

    $lines[] = '';
    $lines[] = '## Active plugins';
    $lines[] = '';
    if ($data['plugins'] === []) {
        $lines[] = '_None found._';
    }
    foreach ($data['plugins'] as $plugin) {
        $lines[] = '- ' . $inline($plugin);
    }

    $lines[] = '';
    $lines[] = '## Chat turns';
    $lines[] = '';
    if ($data['turns'] === []) {
        $lines[] = '_No turns included._';
        $lines[] = '';
    }
    foreach ($data['turns'] as $turn) {
        $extras = [];
        if ($turn['attachments'] > 0) {
            $extras[] = sprintf('%d image(s), not included', $turn['attachments']);
        }
        if ($turn['elements'] > 0) {
            $extras[] = sprintf('%d picked element(s)', $turn['elements']);
        }
        $heading = '### ' . ($turn['role'] === 'user' ? 'You' : 'Assistant');
        if ($turn['created_at'] > 0) {
            $heading .= ' (' . gmdate('Y-m-d H:i', $turn['created_at']) . ' UTC)';
        }
        $lines[] = $heading;
        if ($extras !== []) {
            $lines[] = '_' . implode('; ', $extras) . '_';
        }
        $lines[] = '';
        $content = $clean(wppilot_chat_element_ref_clip($turn['content'], WPPILOT_CHAT_BUG_REPORT_TURN_MAX));
        // Quote the turn so headings or fences inside it cannot break the report.
        foreach (explode("\n", str_replace("\r\n", "\n", $content === '' ? '(empty)' : $content)) as $line) {
            $lines[] = '> ' . $line;
        }
        $lines[] = '';
    }

    $lines[] = '## Ability errors in this chat';
    $lines[] = '';
    if ($data['session_errors'] === []) {
        $lines[] = '_None._';
    }
    foreach ($data['session_errors'] as $error) {
        $lines[] = '- `' . $inline($error['ability']) . '` ' . $inline($error['status'])
            . ($error['error'] !== '' ? ': ' . $inline(wppilot_chat_element_ref_clip($error['error'], 500)) : '');
    }

    $lines[] = '';
    $lines[] = '## Recent MCP request errors';
    $lines[] = '';
    if ($data['log_errors'] === []) {
        $lines[] = '_None in the request log._';
    } else {
        $lines[] = '| When (UTC) | Tool | Method | Outcome | HTTP | Error |';
        $lines[] = '| --- | --- | --- | --- | --- | --- |';
        foreach ($data['log_errors'] as $error) {
            $lines[] = '| ' . implode(' | ', [
                $inline($error['when']),
                $inline($error['tool']),
                $inline($error['rpc_method']),
                $inline($error['outcome']),
                $inline($error['http_status']),
                $inline(wppilot_chat_element_ref_clip($error['error'], 300)),
            ]) . ' |';
        }
    }
    $lines[] = '';

    return implode("\n", $lines);
}

/**
 * POST /chat/bug-report: build the report text and hand it back. Read-only.
 */
function wppilot_chat_rest_bug_report(WP_REST_Request $request): array|WP_Error
{
    $params = $request->get_json_params() ?? [];
    $session_id = is_string($params['session_id'] ?? null) ? sanitize_key($params['session_id']) : '';
    $message_ids = [];
    // @mago-expect analysis:mixed-assignment
    foreach (is_array($params['message_ids'] ?? null) ? $params['message_ids'] : [] as $id) {
        if (is_string($id) && preg_match('/^[a-zA-Z0-9_-]{1,64}$/', $id) === 1) {
            $message_ids[] = $id;
        }
    }
    $message_ids = array_slice(array_values(array_unique($message_ids)), 0, WPPILOT_CHAT_BUG_REPORT_MAX_TURNS);

    $session = null;
    if ($session_id !== '') {
        $session = wppilot_chat_get_session($session_id);
        if ($session === null) {
            return wppilot_chat_not_found();
        }
    }

    $include_log = ($params['include_ability_errors'] ?? true) !== false;
    $markdown = wppilot_chat_bug_report_markdown([
        'environment' => wppilot_chat_bug_report_environment(),
        'plugins' => wppilot_chat_bug_report_plugins(),
        'turns' => $session !== null ? wppilot_chat_bug_report_turns($session, $message_ids) : [],
        'session_errors' => $session !== null && $include_log ? wppilot_chat_bug_report_session_errors($session) : [],
        'log_errors' => $include_log ? wppilot_chat_bug_report_log_errors() : [],
        'generated_at' => time(),
        'abspath' => ABSPATH,
    ]);

    return [
        'report' => $markdown,
        'filename' => 'gobuildwp-bug-report-' . gmdate('Ymd-His') . '.md',
    ];
}
