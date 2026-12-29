<?php

// SPDX-FileCopyrightText: 2026 GoBuildWP <dev@gobuildwp.com>
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace WPPilot\Kits\SiteIssues;

if (!defined('ABSPATH')) {
    exit();
}

/**
 * The full text of an error, next to the one-line message: every line PHP gave, stack trace
 * included, so whoever reads the log can see how the request got there.
 *
 * Kept: messages, relative file paths, line numbers, function names. Removed before anything is
 * stored: the values passed to functions in a trace (they are whatever the visitor or the
 * database supplied), credentials, email addresses, long tokens and card-like numbers.
 */

/** Characters kept of one error. A text cut here ends with a line saying so. */
const MAX_DETAIL = 8000;

/** Characters of detail kept across one log. Past it the oldest entries keep their message only. */
const DETAIL_BUDGET = 500_000;

function clean_detail(string $raw): string
{
    $text = str_replace(["\r\n", "\r"], "\n", $raw);
    // Bounded before the patterns run: a runaway message must not cost the dying request seconds.
    $cut = strlen($text) > MAX_DETAIL * 2;
    $text = substr($text, 0, MAX_DETAIL * 2);
    $text = function_exists('mb_scrub') ? mb_scrub($text, 'UTF-8') : (string) preg_replace('/[^\x00-\x7F]+/', '?', $text);
    // "#3 /path/file.php(12): Foo->bar('secret', Array)" keeps everything but the values.
    $text = (string) preg_replace('~^(#\d+ (?:\[internal function\]|.*?\(\d+\)): [^(\n]+)\(.*$~m', '$1(…)', $text);
    $text = mask_private(relative_paths($text));
    $text = trim((string) preg_replace('/[^\P{C}\n\t]+/u', '', $text));
    if (!$cut && mb_strlen($text) <= MAX_DETAIL) {
        return $text;
    }
    return mb_substr($text, 0, MAX_DETAIL) . "\n[cut: longer than " . MAX_DETAIL . ' characters]';
}

/** Absolute paths, POSIX or Windows, ending in a PHP-ish file name, made relative. */
function relative_paths(string $text): string
{
    return (string) preg_replace_callback(
        // One run of path characters, tried once: a repeated folder group here took two seconds a megabyte.
        '~(?:[A-Za-z]:)?[\\\\/][^\s\'"():,]*[^\s\'"():,\\\\/]\.(?:php|phtml|inc)\b~',
        static fn(array $m): string => relative_path($m[0]),
        $text,
    );
}

/** Credentials and personal data replaced by a word saying what was there. */
function mask_private(string $text): string
{
    $rules = [
        '/\b(password|passwd|pwd|secret|token|api[_-]?key|auth|key)\s*([=:])\s*(?:"[^"\r\n]*"|\'[^\'\r\n]*\'|[^\s,;&\'")]+)/i' => '$1$2[redacted]',
        '~\b(Bearer|Basic)\s+[A-Za-z0-9._\~+/=-]{8,}~i' => '$1 [redacted]',
        '~\b([a-z][a-z0-9+.-]*://)[^\s/@:]+:[^\s/@]+@~i' => '$1[redacted]@',
        '/\b(?:sk|pk|rk|ghp|gho|xox[abp]|AKIA)[-_A-Za-z0-9]{12,}/' => '[token]',
        '/[A-Za-z0-9._%+-]+@[A-Za-z0-9-]+(?:\.[A-Za-z0-9-]+)+/' => '[email]',
        '/\b(?:\d[ -]?){12,18}\d\b/' => '[number]',
    ];
    return (string) preg_replace(array_keys($rules), array_values($rules), $text);
}

/**
 * Keep the newest $max entries, and their details while the budget lasts.
 *
 * @param array<string, array<string, mixed>> $all
 * @return array<string, array<string, mixed>> Newest first.
 */
function trim_log(array $all, int $max): array
{
    uasort($all, static fn(array $a, array $b): int => (int) $b['last_at'] <=> (int) $a['last_at']);
    $all = array_slice($all, 0, $max, true);
    $left = DETAIL_BUDGET;
    foreach ($all as $key => $entry) {
        $left -= strlen((string) ($entry['detail'] ?? ''));
        if ($left < 0) {
            unset($all[$key]['detail']);
        }
    }
    return $all;
}
