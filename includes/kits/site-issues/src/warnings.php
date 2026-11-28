<?php

// SPDX-FileCopyrightText: 2026 GoBuildWP <dev@gobuildwp.com>
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace WPPilot\Kits\SiteIssues;

if (!defined('ABSPATH')) {
    exit();
}

/**
 * Repeated PHP warnings, notices and deprecations, grouped by message, file and line like the
 * fatal log (errors.php) and reduced the same way on the way in, but kept in their own option so
 * a noisy deprecation can never push a fatal out of the log.
 *
 * Only what the site already reports is recorded: an error type outside error_reporting(), or
 * one silenced with @, is skipped. With WP_DEBUG off WordPress reports warnings but not notices
 * or deprecations, so a production site records warnings only; a debug site records all three.
 *
 * Cheap by construction: the handler only counts in memory, keyed by type, file and line, with
 * at most REQUEST_WARNINGS distinct groups per request. At shutdown the request's groups are
 * merged into the option with one read and at most one write, and the write is skipped when
 * every group was already written in the last WARNING_WRITE_EVERY seconds, so a warning that
 * fires on every request costs one options write a minute, not one per request. Counts are
 * therefore a lower bound.
 */

const WARNINGS_OPTION = 'wppilot_kit_site_issues_php_warnings';

const MAX_WARNINGS = 50;

/** Distinct warnings one request keeps in memory; the rest of that request's warnings are dropped. */
const REQUEST_WARNINGS = 20;

const WARNING_WRITE_EVERY = 60;

/** Whether the handler is installed at all: apply_filters(RECORD_WARNINGS_FILTER, true). */
const RECORD_WARNINGS_FILTER = 'wppilot_kit_site_issues_record_warnings';

/**
 * E_CORE_WARNING and E_COMPILE_WARNING are raised before any handler can exist, so they are not
 * listed; E_STRICT is folded into E_NOTICE since PHP 7 and deprecated as a constant in 8.4.
 */
const WARNING_TYPES = [E_WARNING, E_NOTICE, E_DEPRECATED, E_USER_WARNING, E_USER_NOTICE, E_USER_DEPRECATED];

/**
 * Install the warning handler, chained in front of whichever handler was already set: that
 * handler still gets every error, and its answer is returned, so a debugging plugin's handling
 * is unchanged. With no earlier handler, false is returned and PHP handles the error as it would
 * have (logging, display), so recording never hides anything.
 */
function register_warning_recorder(): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;
    if (!(bool) apply_filters(RECORD_WARNINGS_FILTER, true)) {
        return;
    }
    $previous = null;
    $previous = set_error_handler(
        static function (int $type, string $message, string $file = '', int $line = 0) use (&$previous): mixed {
            note_warning($type, $message, $file, $line);
            // The earlier handler's own answer, untouched: PHP runs its standard handling only
            // after a strict false, so casting a null to false would start logging twice.
            return is_callable($previous) ? call_user_func($previous, $type, $message, $file, $line) : false;
        },
    );
}

/**
 * Count one warning in memory. Returns what the request holds so far (tests read it).
 *
 * @return array<string, array{error: array{type: int, message: string, file: string, line: int}, count: int}>
 */
function note_warning(int $type, string $message, string $file, int $line, bool $reset = false): array
{
    static $seen = [];
    static $busy = false;
    if ($reset) {
        $seen = [];
        return [];
    }
    if ($type === 0 || $busy || !in_array($type, WARNING_TYPES, true) || (error_reporting() & $type) === 0) {
        return $seen;
    }
    $busy = true;
    // The raw message is part of the key so one line raising different warnings stays apart; it
    // is hashed cheaply here and normalized only once, at shutdown.
    $key = $type . '|' . $file . '|' . $line . '|' . crc32($message);
    if (isset($seen[$key])) {
        $seen[$key]['count']++;
    } elseif (count($seen) < REQUEST_WARNINGS) {
        $seen[$key] = ['error' => ['type' => $type, 'message' => substr($message, 0, 2000), 'file' => $file, 'line' => $line], 'count' => 1];
    }
    $busy = false;
    return $seen;
}

/** Shutdown: write what this request saw, once. */
function flush_warnings(): void
{
    $seen = note_warning(0, '', '', 0);
    if ($seen === []) {
        return;
    }
    note_warning(0, '', '', 0, true);
    try {
        record_warnings(array_values($seen), current_path(), time());
    } catch (\Throwable $ignored) {
        // Best effort, as for fatals: recording must never become the request's error.
        unset($ignored);
    }
}

/**
 * Merge one request's warnings into the log.
 *
 * @param list<array{error: array<string, mixed>, count: int}> $groups
 * @return bool Whether the option was written.
 */
function record_warnings(array $groups, string $path, int $now): bool
{
    wp_cache_delete(WARNINGS_OPTION, 'options');
    $all = stored_warnings();
    $stale = false;
    foreach ($groups as $group) {
        $entry = normalize_error($group['error']);
        $key = $entry['id'];
        $existing = $all[$key] ?? null;
        $count = max(1, (int) $group['count']);
        if (is_array($existing)) {
            if ((int) ($existing['last_at'] ?? 0) <= $now - WARNING_WRITE_EVERY) {
                $stale = true;
            }
            $entry['count'] = (int) ($existing['count'] ?? 0) + $count;
            $entry['first_at'] = (int) ($existing['first_at'] ?? $now);
        } else {
            $stale = true;
            $entry['count'] = $count;
            $entry['first_at'] = $now;
        }
        $entry['url_path'] = $path;
        $entry['last_at'] = $now;
        $all[$key] = $entry;
    }
    if (!$stale) {
        return false;
    }
    uasort($all, static fn(array $a, array $b): int => (int) $b['last_at'] <=> (int) $a['last_at']);
    update_option(WARNINGS_OPTION, array_slice($all, 0, MAX_WARNINGS, true), false);
    return true;
}

/**
 * @return array<string, array<string, mixed>> Id => entry.
 */
function stored_warnings(): array
{
    /** @var mixed $stored */
    $stored = get_option(WARNINGS_OPTION, []);
    if (!is_array($stored)) {
        return [];
    }
    return array_filter($stored, static fn($e): bool => is_array($e) && isset($e['id'], $e['last_at']));
}

/**
 * Warnings seen at or after $since, the most frequent first (a warning on every request matters
 * more than one seen once a minute ago).
 *
 * @return list<array<string, mixed>>
 */
function warnings_since(int $since = 0, int $limit = MAX_WARNINGS): array
{
    wp_cache_delete(WARNINGS_OPTION, 'options');
    $rows = array_values(array_filter(stored_warnings(), static fn(array $e): bool => (int) $e['last_at'] >= $since));
    usort($rows, static fn(array $a, array $b): int => [(int) $b['count'], (int) $b['last_at']] <=> [(int) $a['count'], (int) $a['last_at']]);
    return array_slice($rows, 0, max(1, $limit));
}
