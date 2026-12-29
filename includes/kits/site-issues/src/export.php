<?php

// SPDX-FileCopyrightText: 2026 GoBuildWP <dev@gobuildwp.com>
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace WPPilot\Kits\SiteIssues;

if (!defined('ABSPATH')) {
    exit();
}

/**
 * Both logs as one stream, oldest change first, for a dashboard that keeps its own copy: it asks
 * for everything after the cursor it last got and is handed the rest page by page, so a site with
 * more errors than fit in one answer loses none.
 *
 * The cursor is "<last_at>-<id>". An error that happens again moves to the end of the stream and
 * is sent again with its new count. The current second is held back, because another request may
 * still write into it behind the cursor.
 */
const EXPORT_LIMIT = 50;

/** @return array{errors: list<array<string, mixed>>, cursor: string, more: bool} */
function export_after(string $cursor = '', int $limit = EXPORT_LIMIT, ?int $now = null): array
{
    [$since, $after] = parse_cursor($cursor);
    $until = ($now ?? time()) - 1;
    wp_cache_delete(ERRORS_OPTION, 'options');
    wp_cache_delete(WARNINGS_OPTION, 'options');
    $rows = [];
    foreach (array_merge(array_values(stored_errors()), array_values(stored_warnings())) as $entry) {
        $at = (int) $entry['last_at'];
        if ($at <= $until && ($at > $since || ($at === $since && strcmp((string) $entry['id'], $after) > 0))) {
            $rows[] = $entry;
        }
    }
    usort($rows, static fn(array $a, array $b): int => [(int) $a['last_at'], (string) $a['id']] <=> [(int) $b['last_at'], (string) $b['id']]);
    $page = array_slice($rows, 0, max(1, min(EXPORT_LIMIT, $limit)));
    $last = end($page);
    return [
        'errors' => array_map(__NAMESPACE__ . '\\public_error', $page),
        'cursor' => is_array($last) ? (int) $last['last_at'] . '-' . $last['id'] : $cursor,
        'more' => count($rows) > count($page),
    ];
}

/** The newest cursor both logs hold, so a reader can tell cheaply whether there is anything new. */
function export_head(): string
{
    $newest = 0;
    $id = '';
    foreach (array_merge(array_values(stored_errors()), array_values(stored_warnings())) as $entry) {
        if ([(int) $entry['last_at'], (string) $entry['id']] > [$newest, $id]) {
            [$newest, $id] = [(int) $entry['last_at'], (string) $entry['id']];
        }
    }
    return $newest > 0 ? $newest . '-' . $id : '';
}

/** @return array{int, string} */
function parse_cursor(string $cursor): array
{
    return preg_match('/^(\d{1,12})-([a-f0-9]{32})$/', $cursor, $m) === 1 ? [(int) $m[1], $m[2]] : [0, ''];
}
