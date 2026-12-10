<?php

// SPDX-FileCopyrightText: 2026 GoBuildWP <dev@gobuildwp.com>
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace WPPilot\Kits\ServerOps;

use WP_Error;
use WPPilot\Kits\Runtime;

if (!defined('ABSPATH')) {
    exit();
}

const PROCESSES_ENABLED_OPTION = 'wppilot_kit_server_ops_processes_enabled';

/**
 * Process names that kill-process strictly refuses to signal.
 */
const PROTECTED_PROCESS_NAMES = [
    'apache2',
    'httpd',
    'nginx',
    'litespeed',
    'lshttpd',
    'openlitespeed',
    'caddy',
    'php-fpm',
    'mysqld',
    'mariadbd',
    'postgres',
];

/**
 * Whether process inspection/termination abilities are explicitly enabled.
 * Disabled by default.
 */
function processes_enabled(): bool
{
    $stored = get_option(PROCESSES_ENABLED_OPTION, false);
    $default = in_array($stored, [true, '1', 1], strict: true) || Runtime\flag('WPPILOT_KIT_SERVER_OPS_PROCESSES');

    return (bool) apply_filters('wppilot_kit_server_ops_processes_enabled', $default);
}

/**
 * Verify Linux /proc + POSIX UID environment is available.
 *
 * @return array{uid: int, proc_dir: string}|WP_Error
 */
function linux_process_env(?int $uid = null, string $proc_dir = '/proc'): array|WP_Error
{
    if ($uid === null && PHP_OS_FAMILY !== 'Linux') {
        return new WP_Error(
            'kit_server_ops_linux_only',
            __('Process inspection and termination are only supported on Linux.', domain: 'wppilot'),
            ['status' => 400],
        );
    }

    if ($uid === null && !function_exists('posix_getuid')) {
        return new WP_Error(
            'kit_server_ops_posix_unavailable',
            __('The PHP posix extension (posix_getuid) is required.', domain: 'wppilot'),
            ['status' => 400],
        );
    }

    $proc_dir = rtrim($proc_dir, '/\\');
    if (!@is_dir($proc_dir) || !@is_readable($proc_dir)) {
        return new WP_Error(
            'kit_server_ops_proc_unavailable',
            __('Linux /proc filesystem is not readable.', domain: 'wppilot'),
            ['status' => 400],
        );
    }

    $resolved_uid = $uid ?? (int) posix_getuid();

    return ['uid' => $resolved_uid, 'proc_dir' => $proc_dir];
}

/**
 * Parse real/effective UID from /proc/<pid>/status.
 */
function read_proc_uid(string $pid_dir): ?int
{
    $status_file = $pid_dir . '/status';
    if (@is_file($status_file) && @is_readable($status_file)) {
        $contents = @file_get_contents($status_file);
        if (is_string($contents) && preg_match('/^Uid:\s+(\d+)/m', $contents, $m) === 1) {
            return (int) $m[1];
        }
    }

    $owner = @fileowner($pid_dir);
    return is_int($owner) ? $owner : null;
}

/**
 * Read a single process entry from /proc/<pid>, or null if unreadable.
 *
 * @return array{pid: int, ppid: int, uid: int, comm: string, cmdline: string, exe: string}|null
 */
function read_proc_entry(string $pid_dir, int $pid): ?array
{
    $uid = read_proc_uid($pid_dir);
    if ($uid === null) {
        return null;
    }

    $comm = '';
    if (@is_file($pid_dir . '/comm') && @is_readable($pid_dir . '/comm')) {
        $raw_comm = @file_get_contents($pid_dir . '/comm');
        if (is_string($raw_comm)) {
            $comm = trim($raw_comm);
        }
    }

    $cmdline = '';
    if (@is_file($pid_dir . '/cmdline') && @is_readable($pid_dir . '/cmdline')) {
        $raw_cmd = @file_get_contents($pid_dir . '/cmdline');
        if (is_string($raw_cmd) && $raw_cmd !== '') {
            $cmdline = trim(str_replace("\0", ' ', $raw_cmd));
        }
    }

    $ppid = 0;
    if (@is_file($pid_dir . '/stat') && @is_readable($pid_dir . '/stat')) {
        $stat = @file_get_contents($pid_dir . '/stat');
        if (is_string($stat) && preg_match('/^\d+\s+\(.*\)\s+\S+\s+(\d+)\b/', $stat, $m) === 1) {
            $ppid = (int) $m[1];
        }
    }

    $exe = '';
    if (@is_link($pid_dir . '/exe')) {
        $target = @readlink($pid_dir . '/exe');
        if (is_string($target)) {
            $exe = $target;
        }
    }

    if ($comm === '' && $cmdline !== '') {
        $first = strtok($cmdline, ' ');
        $comm = is_string($first) ? basename($first) : '';
    }

    return [
        'pid' => $pid,
        'ppid' => $ppid,
        'uid' => $uid,
        'comm' => $comm,
        'cmdline' => strlen($cmdline) > 500 ? substr($cmdline, 0, 500) . '...' : $cmdline,
        'exe' => $exe,
    ];
}

/**
 * Flag potential watchers, crypto miners, or suspicious background scripts.
 *
 * @param array{pid: int, ppid: int, uid: int, comm: string, cmdline: string, exe: string} $proc
 * @return list<string>
 */
function classify_suspicious_process(array $proc): array
{
    $flags = [];
    $haystack = strtolower($proc['comm'] . ' ' . $proc['cmdline'] . ' ' . $proc['exe']);

    $miner_tokens = ['xmrig', 'minerd', 'cpuminer', 'stratum+tcp', 'stratum+ssl', 'cryptonight', 'kworkerds', 'kinsing', 'watchbog', 'coinhive'];
    foreach ($miner_tokens as $token) {
        if (str_contains($haystack, $token)) {
            $flags[] = 'miner_signature:' . $token;
            break;
        }
    }

    $watcher_tokens = ['inotifywait', 'fswatch', 'chokidar', 'nodemon'];
    foreach ($watcher_tokens as $token) {
        if (str_contains($haystack, $token)) {
            $flags[] = 'watcher:' . $token;
            break;
        }
    }

    if (preg_match('#(?:/tmp/|/var/tmp/|/dev/shm/)#', $haystack) === 1) {
        $flags[] = 'temp_dir_execution';
    }

    if (preg_match('/\b(?:php\s+-r|python[23]?\s+-c|perl\s+-e|bash\s+-i|sh\s+-i|nc\s+-e|ncat\s+-e|socat)\b/i', $haystack) === 1) {
        $flags[] = 'inline_interpreter_or_shell';
    }

    if (str_contains($proc['exe'], '(deleted)')) {
        $flags[] = 'deleted_executable';
    }

    return $flags;
}

/**
 * Check whether a process name/command belongs to a protected server, PHP worker, or DB daemon.
 *
 * @param array{comm: string, cmdline: string, exe: string} $proc
 */
function protected_process_match(array $proc): ?string
{
    $candidates = [];
    if ($proc['comm'] !== '') {
        $candidates[] = strtolower($proc['comm']);
    }
    if ($proc['exe'] !== '') {
        $candidates[] = strtolower(basename(str_replace(' (deleted)', '', $proc['exe'])));
    }
    if ($proc['cmdline'] !== '') {
        $first = strtok(trim($proc['cmdline']), " \t:");
        if (is_string($first) && $first !== '') {
            $candidates[] = strtolower(basename($first));
        }
    }

    foreach (array_unique($candidates) as $name) {
        foreach (PROTECTED_PROCESS_NAMES as $protected) {
            if ($name === $protected) {
                return $protected;
            }
            // Match versioned/master variants such as php-fpm8.3, php-fpm: master, postgres: writer.
            if (
                str_starts_with($name, $protected . '-')
                || str_starts_with($name, $protected . ':')
                || str_starts_with($name, $protected . '.')
                || ($protected === 'php-fpm' && preg_match('/^php-fpm\d/', $name) === 1)
            ) {
                return $protected;
            }
        }
    }

    return null;
}

/**
 * List Linux processes owned by the current site's POSIX UID.
 *
 * @return array<string, mixed>|WP_Error
 */
function list_processes(array $input = [], ?int $uid = null, string $proc_dir = '/proc'): array|WP_Error
{
    $env = linux_process_env($uid, $proc_dir);
    if ($env instanceof WP_Error) {
        return $env;
    }

    $entries = @scandir($env['proc_dir']);
    if (!is_array($entries)) {
        return new WP_Error('kit_server_ops_proc_scan_failed', __('Could not scan /proc directory.', domain: 'wppilot'), ['status' => 500]);
    }

    $only_suspicious = ($input['only_suspicious'] ?? false) === true;
    $processes = [];
    $suspicious_count = 0;

    foreach ($entries as $entry) {
        if (preg_match('/^\d+$/', $entry) !== 1) {
            continue;
        }
        $pid = (int) $entry;
        $proc = read_proc_entry($env['proc_dir'] . '/' . $entry, $pid);
        if ($proc === null || $proc['uid'] !== $env['uid']) {
            continue;
        }
        $flags = classify_suspicious_process($proc);
        $is_suspicious = $flags !== [];
        if ($is_suspicious) {
            $suspicious_count++;
        }
        if ($only_suspicious && !$is_suspicious) {
            continue;
        }
        $processes[] = [
            'pid' => $proc['pid'],
            'ppid' => $proc['ppid'],
            'uid' => $proc['uid'],
            'comm' => $proc['comm'],
            'cmdline' => $proc['cmdline'],
            'suspicious' => $is_suspicious,
            'flags' => $flags,
            'protected' => protected_process_match($proc) !== null,
        ];
    }

    usort($processes, static fn(array $a, array $b): int => $a['pid'] <=> $b['pid']);

    return [
        'uid' => $env['uid'],
        'count' => count($processes),
        'suspicious_count' => $suspicious_count,
        'processes' => $processes,
    ];
}

/**
 * Terminate a non-protected process owned by the current site's POSIX UID.
 *
 * @param array<string, mixed> $input
 * @param callable(int, int): bool|null $killer Testable signal sender override.
 * @return array<string, mixed>|WP_Error
 */
function kill_process(array $input, ?int $uid = null, string $proc_dir = '/proc', ?callable $killer = null): array|WP_Error
{
    $confirmed = Runtime\confirm_guard('wppilot/kill-process', $input);
    if ($confirmed instanceof WP_Error) {
        return $confirmed;
    }

    $env = linux_process_env($uid, $proc_dir);
    if ($env instanceof WP_Error) {
        return $env;
    }

    if ($killer === null && !function_exists('posix_kill')) {
        return new WP_Error(
            'kit_server_ops_posix_unavailable',
            __('The PHP posix extension (posix_kill) is required.', domain: 'wppilot'),
            ['status' => 400],
        );
    }

    $pid = (int) ($input['pid'] ?? 0);
    if ($pid <= 1) {
        return new WP_Error('kit_server_ops_invalid_pid', __('PID must be greater than 1.', domain: 'wppilot'), ['status' => 400]);
    }
    if ($pid === (int) getmypid()) {
        return new WP_Error('kit_server_ops_self_pid', __('Refused: cannot terminate the current PHP process.', domain: 'wppilot'), ['status' => 403]);
    }

    $pid_dir = $env['proc_dir'] . '/' . $pid;
    if (!@is_dir($pid_dir)) {
        return new WP_Error('kit_server_ops_pid_not_found', sprintf(__('Process %d does not exist.', domain: 'wppilot'), $pid), ['status' => 404]);
    }

    $proc = read_proc_entry($pid_dir, $pid);
    if ($proc === null) {
        return new WP_Error('kit_server_ops_pid_unreadable', sprintf(__('Process %d could not be inspected.', domain: 'wppilot'), $pid), ['status' => 403]);
    }

    if ($proc['uid'] !== $env['uid']) {
        return new WP_Error(
            'kit_server_ops_uid_mismatch',
            sprintf(__('Refused: process %1$d is owned by UID %2$d, not site UID %3$d.', domain: 'wppilot'), $pid, $proc['uid'], $env['uid']),
            ['status' => 403],
        );
    }

    $protected = protected_process_match($proc);
    if ($protected !== null) {
        return new WP_Error(
            'kit_server_ops_protected_process',
            sprintf(__('Refused: "%s" is a protected server, worker, or database process.', domain: 'wppilot'), $protected),
            ['status' => 403, 'protected' => $protected],
        );
    }

    $signal_name = strtoupper((string) ($input['signal'] ?? 'TERM'));
    if (!in_array($signal_name, ['TERM', 'KILL'], strict: true)) {
        return new WP_Error('kit_server_ops_invalid_signal', __('Signal must be TERM or KILL.', domain: 'wppilot'), ['status' => 400]);
    }
    $sig = $signal_name === 'KILL' ? (defined('SIGKILL') ? (int) SIGKILL : 9) : (defined('SIGTERM') ? (int) SIGTERM : 15);

    $sent = $killer !== null ? (bool) $killer($pid, $sig) : @posix_kill($pid, $sig);
    if (!$sent) {
        return new WP_Error('kit_server_ops_kill_failed', sprintf(__('Failed to send SIG%1$s to process %2$d.', domain: 'wppilot'), $signal_name, $pid), ['status' => 500]);
    }

    return [
        'pid' => $pid,
        'comm' => $proc['comm'],
        'signal' => $signal_name,
        'signaled' => true,
    ];
}
