<?php

// SPDX-FileCopyrightText: 2026 GoBuildWP <dev@gobuildwp.com>
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace WPPilot\Kits\ServerOps;

use WP_Error;

if (!defined('ABSPATH')) {
    exit();
}

const MAX_LOG_FILES = 50;
const MAX_LOG_LINES_PER_FILE = 50000;
const MAX_LOG_TOTAL_LINES = 100000;
const MAX_LOG_RESULTS = 500;
const MAX_LOG_LINE_LENGTH = 500;

/**
 * Explicit safe candidate directories for access logs.
 *
 * @return list<string>
 */
function candidate_log_directories(): array
{
    $content_dir = defined('WP_CONTENT_DIR') ? (string) WP_CONTENT_DIR : rtrim((string) ABSPATH, '/\\') . '/wp-content';
    $candidates = [
        rtrim($content_dir, '/\\') . '/logs',
        '/var/log/nginx',
        '/var/log/apache2',
        '/var/log/httpd',
        '/usr/local/lsws/logs',
    ];

    /**
     * Filter the explicit list of safe candidate directories searched for access logs.
     *
     * @param list<string> $candidates
     */
    $filtered = apply_filters('wppilot_kit_server_ops_log_paths', $candidates);
    if (!is_array($filtered)) {
        return $candidates;
    }

    $clean = [];
    foreach ($filtered as $dir) {
        if (is_string($dir) && trim($dir) !== '') {
            $clean[] = rtrim(trim($dir), '/\\');
        }
    }

    return array_values(array_unique($clean));
}

/**
 * Resolve realpaths of existing, readable candidate log directories.
 *
 * @return list<string>
 */
function resolved_candidate_directories(): array
{
    $dirs = [];
    foreach (candidate_log_directories() as $dir) {
        // open_basedir may reject probes outside the site's tree; treat as absent.
        $real = @realpath($dir);
        if ($real !== false && @is_dir($real) && @is_readable($real)) {
            $dirs[] = rtrim(str_replace('\\', '/', $real), '/');
        }
    }

    return array_values(array_unique($dirs));
}

function path_within_any_directory(string $path, array $directories): bool
{
    $norm = str_replace('\\', '/', $path);
    foreach ($directories as $dir) {
        $prefix = rtrim($dir, '/') . '/';
        if (str_starts_with($norm, $prefix)) {
            return true;
        }
    }

    return false;
}

function is_supported_log_filename(string $name): bool
{
    $lower = strtolower($name);
    if ($lower === '' || str_starts_with($lower, '.')) {
        return false;
    }
    // Reject error/php logs? Allow access logs and .log / .log.N / .gz files inside log dirs.
    return str_ends_with($lower, '.log')
        || str_ends_with($lower, '.gz')
        || preg_match('/\.log\.\d+$/', $lower) === 1
        || str_contains($lower, 'access');
}

/**
 * Discover readable plain and .gz log files inside allowed candidate directories.
 *
 * @return list<string>|WP_Error
 */
function discover_log_files(?string $requested_file = null): array|WP_Error
{
    $allowed_dirs = resolved_candidate_directories();

    if ($requested_file !== null && $requested_file !== '') {
        if (str_contains($requested_file, "\0") || str_contains($requested_file, '..')) {
            return new WP_Error('kit_server_ops_invalid_log_path', __('Invalid log file path.', domain: 'wppilot'), ['status' => 400]);
        }
        $real = @realpath($requested_file);
        if ($real === false || !@is_file($real) || !@is_readable($real)) {
            return new WP_Error('kit_server_ops_log_not_found', __('Requested log file does not exist or is not readable.', domain: 'wppilot'), ['status' => 404]);
        }
        if (!path_within_any_directory($real, $allowed_dirs)) {
            return new WP_Error('kit_server_ops_log_outside_candidates', __('Requested log file is outside allowed log directories.', domain: 'wppilot'), ['status' => 403]);
        }
        if (str_ends_with(strtolower($real), '.gz') && !function_exists('gzopen')) {
            return new WP_Error('kit_server_ops_zlib_missing', __('zlib extension is required to read .gz log files.', domain: 'wppilot'), ['status' => 400]);
        }

        return [str_replace('\\', '/', $real)];
    }

    $found = [];
    foreach ($allowed_dirs as $dir) {
        $entries = @scandir($dir);
        if (!is_array($entries)) {
            continue;
        }
        foreach ($entries as $entry) {
            if ($entry === '.' || $entry === '..' || !is_supported_log_filename($entry)) {
                continue;
            }
            $candidate = $dir . '/' . $entry;
            if (@is_link($candidate)) {
                $real = @realpath($candidate);
                if ($real === false || !path_within_any_directory($real, $allowed_dirs)) {
                    continue;
                }
                $candidate = str_replace('\\', '/', $real);
            }
            if (!@is_file($candidate) || !@is_readable($candidate)) {
                continue;
            }
            if (str_ends_with(strtolower($candidate), '.gz') && !function_exists('gzopen')) {
                continue;
            }
            $found[] = $candidate;
            if (count($found) >= MAX_LOG_FILES) {
                return $found;
            }
        }
    }

    return $found;
}

/**
 * Strip query string from request URIs inside a raw access log line unless allowed.
 */
function strip_query_strings_from_line(string $line): string
{
    $replaced = preg_replace(
        '/("(?:GET|POST|HEAD|PUT|DELETE|PATCH|OPTIONS|TRACE|CONNECT)\s+[^?\s"]+)(?:\?[^"\s]*)(\s+HTTP\/[0-9.]+")/i',
        '$1$2',
        $line,
    );

    return is_string($replaced) ? $replaced : $line;
}

/**
 * Parse common/combined access log line (plus ISO-prefixed variants).
 *
 * @return array{ip: string, timestamp: ?int, method: string, path: string, query: string, status: ?int, bytes: ?int}
 */
function parse_access_log_line(string $line): array
{
    $parsed = [
        'ip' => '',
        'timestamp' => null,
        'method' => '',
        'path' => '',
        'query' => '',
        'status' => null,
        'bytes' => null,
    ];

    if (preg_match('/^(\S+)\s+\S+\s+\S+\s+\[([^\]]+)\]\s+"([A-Z]+)\s+([^\s"]+)\s+HTTP\/[0-9.]+"\s+(\d{3})\s+(\d+|-)/i', $line, $m) === 1) {
        $parsed['ip'] = $m[1];
        $ts = strtotime($m[2]);
        $parsed['timestamp'] = $ts !== false ? $ts : null;
        $parsed['method'] = strtoupper($m[3]);
        $raw_target = $m[4];
        $qpos = strpos($raw_target, '?');
        if ($qpos !== false) {
            $parsed['path'] = substr($raw_target, 0, $qpos);
            $parsed['query'] = substr($raw_target, $qpos + 1);
        } else {
            $parsed['path'] = $raw_target;
        }
        $parsed['status'] = (int) $m[5];
        $parsed['bytes'] = $m[6] === '-' ? 0 : (int) $m[6];

        return $parsed;
    }

    // Fallback: extract IP / ISO timestamp / HTTP method & path / status if formatted differently.
    if (preg_match('/^(\d{4}-\d{2}-\d{2}[T ]\d{2}:\d{2}:\d{2}(?:\.\d+)?(?:Z|[+-]\d{2}:?\d{2})?)/', $line, $tm) === 1) {
        $ts = strtotime($tm[1]);
        $parsed['timestamp'] = $ts !== false ? $ts : null;
    } elseif (preg_match('/\[([^\]]+)\]/', $line, $tm) === 1) {
        $ts = strtotime($tm[1]);
        $parsed['timestamp'] = $ts !== false ? $ts : null;
    }
    if (preg_match('/\b(\d{1,3}(?:\.\d{1,3}){3}|[0-9a-fA-F:]{3,39})\b/', $line, $im) === 1) {
        $parsed['ip'] = $im[1];
    }
    if (preg_match('/"(GET|POST|HEAD|PUT|DELETE|PATCH|OPTIONS)\s+([^\s"]+)/i', $line, $rm) === 1) {
        $parsed['method'] = strtoupper($rm[1]);
        $raw_target = $rm[2];
        $qpos = strpos($raw_target, '?');
        $parsed['path'] = $qpos !== false ? substr($raw_target, 0, $qpos) : $raw_target;
        $parsed['query'] = $qpos !== false ? substr($raw_target, $qpos + 1) : '';
    }
    if (preg_match('/"\s+(\d{3})\b/', $line, $sm) === 1) {
        $parsed['status'] = (int) $sm[1];
    }

    return $parsed;
}

function status_matches_filter(?int $actual, mixed $expected): bool
{
    if ($expected === null || $expected === '') {
        return true;
    }
    if ($actual === null) {
        return false;
    }
    if (is_int($expected) || ctype_digit((string) $expected)) {
        return $actual === (int) $expected;
    }
    $str = strtolower(trim((string) $expected));
    if (preg_match('/^([1-5])xx$/', $str, $m) === 1) {
        return intdiv($actual, 100) === (int) $m[1];
    }

    return false;
}

/**
 * Search readable plain & .gz access logs inside safe candidate directories.
 *
 * @param array<string, mixed> $input
 * @return array<string, mixed>|WP_Error
 */
function search_access_log(array $input): array|WP_Error
{
    $requested_file = isset($input['file']) && is_string($input['file']) ? trim($input['file']) : null;
    $files = discover_log_files($requested_file);
    if ($files instanceof WP_Error) {
        return $files;
    }

    $query = isset($input['query']) && is_string($input['query']) ? $input['query'] : '';
    $ip_filter = isset($input['ip']) && is_string($input['ip']) ? trim($input['ip']) : '';
    $method_filter = isset($input['method']) && is_string($input['method']) ? strtoupper(trim($input['method'])) : '';
    $status_filter = $input['status'] ?? null;
    $path_filter = isset($input['path']) && is_string($input['path']) ? $input['path'] : '';
    $include_query = ($input['include_query_string'] ?? false) === true;
    $limit = max(1, min(MAX_LOG_RESULTS, (int) ($input['limit'] ?? 100)));

    $since = null;
    if (isset($input['since']) && is_string($input['since']) && trim($input['since']) !== '') {
        $ts = strtotime(trim($input['since']));
        if ($ts === false) {
            return new WP_Error('kit_server_ops_invalid_since', __('Invalid "since" timestamp.', domain: 'wppilot'), ['status' => 400]);
        }
        $since = $ts;
    }

    $until = null;
    if (isset($input['until']) && is_string($input['until']) && trim($input['until']) !== '') {
        $ts = strtotime(trim($input['until']));
        if ($ts === false) {
            return new WP_Error('kit_server_ops_invalid_until', __('Invalid "until" timestamp.', domain: 'wppilot'), ['status' => 400]);
        }
        $until = $ts;
    }

    $matches = [];
    $lines_scanned = 0;
    $truncated = false;

    foreach ($files as $file) {
        $is_gz = str_ends_with(strtolower($file), '.gz');
        $handle = $is_gz ? @gzopen($file, 'rb') : @fopen($file, 'rb');
        if ($handle === false) {
            continue;
        }

        $line_no = 0;
        try {
            while (true) {
                if ($lines_scanned >= MAX_LOG_TOTAL_LINES || $line_no >= MAX_LOG_LINES_PER_FILE) {
                    $truncated = true;
                    break;
                }
                $raw = $is_gz ? gzgets($handle) : fgets($handle);
                if ($raw === false) {
                    break;
                }
                $line_no++;
                $lines_scanned++;

                $raw = rtrim($raw, "\r\n");
                if ($raw === '') {
                    continue;
                }

                $parsed = parse_access_log_line($raw);
                $safe_line = $include_query ? $raw : strip_query_strings_from_line($raw);

                if ($query !== '' && stripos($safe_line, $query) === false) {
                    continue;
                }
                if ($ip_filter !== '' && $parsed['ip'] !== $ip_filter && !str_contains($parsed['ip'], $ip_filter)) {
                    continue;
                }
                if ($method_filter !== '' && $parsed['method'] !== $method_filter) {
                    continue;
                }
                if (!status_matches_filter($parsed['status'], $status_filter)) {
                    continue;
                }
                if ($path_filter !== '' && !str_contains($parsed['path'], $path_filter)) {
                    continue;
                }
                if ($since !== null && ($parsed['timestamp'] === null || $parsed['timestamp'] < $since)) {
                    continue;
                }
                if ($until !== null && ($parsed['timestamp'] === null || $parsed['timestamp'] > $until)) {
                    continue;
                }

                $entry = [
                    'file' => $file,
                    'line_number' => $line_no,
                    'ip' => $parsed['ip'],
                    'timestamp' => $parsed['timestamp'] !== null ? gmdate('c', $parsed['timestamp']) : null,
                    'method' => $parsed['method'],
                    'path' => $include_query && $parsed['query'] !== '' ? $parsed['path'] . '?' . $parsed['query'] : $parsed['path'],
                    'status' => $parsed['status'],
                    'bytes' => $parsed['bytes'],
                    'line' => strlen($safe_line) > MAX_LOG_LINE_LENGTH
                        ? substr($safe_line, 0, MAX_LOG_LINE_LENGTH) . '...'
                        : $safe_line,
                ];
                $matches[] = $entry;
                if (count($matches) >= $limit) {
                    $truncated = true;
                    break 2;
                }
            }
        } finally {
            if ($is_gz) {
                gzclose($handle);
            } else {
                fclose($handle);
            }
        }
    }

    return [
        'files_searched' => $files,
        'candidate_directories' => resolved_candidate_directories(),
        'lines_scanned' => $lines_scanned,
        'match_count' => count($matches),
        'truncated' => $truncated,
        'query_strings_stripped' => !$include_query,
        'matches' => $matches,
    ];
}
