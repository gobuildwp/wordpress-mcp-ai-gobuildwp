<?php

// SPDX-FileCopyrightText: 2026 GoBuildWP <dev@gobuildwp.com>
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace WPPilot\Kits\Redirects;

use WP_Error;

if (!defined('ABSPATH')) {
    exit();
}

/**
 * Redirects as CSV: import (with a dry run naming every loop, chain and clash with an existing
 * rule) and export in the same columns, so an export imports back unchanged.
 *
 * Columns: source, target, type, match. A header row naming them may come first, in any order
 * (from/old and to/new/destination are read as source and target, status or code as type);
 * without one they are read in that order. Comma, semicolon or tab separated, as spreadsheets
 * save it, with an optional UTF-8 byte order mark.
 */

/** Largest CSV one import reads. */
const MAX_IMPORT_BYTES = 524288;

/** Row statuses that stop an import unless skip_invalid is set. */
const IMPORT_PROBLEMS = ['invalid', 'conflict', 'duplicate_in_file', 'loop', 'chain', 'full'];

/** Export columns; the first four are the import columns. */
const EXPORT_COLUMNS = ['source', 'target', 'type', 'match', 'origin', 'hits', 'last_hit'];

/**
 * The rows of a redirect CSV, as strings, each with its 1-based record number.
 *
 * @return list<array{row: int, source: string, target: string, type: string, match: string}>|WP_Error
 */
function parse_csv(string $csv): array|WP_Error
{
    $csv = (string) preg_replace('/^\xEF\xBB\xBF/', '', $csv);
    if (trim($csv) === '') {
        return new WP_Error('kit_redirect_csv_empty', 'The CSV is empty.', ['status' => 400]);
    }
    $first = (string) strtok($csv, "\r\n");
    $delimiter = ',';
    foreach ([';', "\t"] as $candidate) {
        if (substr_count($first, $candidate) > substr_count($first, $delimiter)) {
            $delimiter = $candidate;
        }
    }
    $stream = fopen('php://temp', 'r+');
    if ($stream === false) {
        return new WP_Error('kit_redirect_csv_unreadable', 'The CSV could not be read.', ['status' => 500]);
    }
    fwrite($stream, $csv);
    rewind($stream);
    $records = [];
    // RFC 4180 quoting only: an empty escape character keeps backslashes in URLs literal.
    while (($cells = fgetcsv($stream, 0, $delimiter, '"', '')) !== false) {
        $records[] = is_array($cells) ? $cells : [];
    }
    fclose($stream);

    $columns = ['source' => 0, 'target' => 1, 'type' => 2, 'match' => 3];
    $start = 0;
    $head = array_map(static fn($cell): string => strtolower(trim((string) $cell)), $records[0] ?? []);
    $aliases = [
        'source' => ['source', 'from', 'old', 'old url', 'source url'],
        'target' => ['target', 'to', 'new', 'new url', 'destination', 'target url'],
        'type' => ['type', 'status', 'code', 'http code'],
        'match' => ['match'],
    ];
    $named = [];
    foreach ($aliases as $field => $names) {
        foreach ($head as $index => $cell) {
            if (in_array($cell, $names, true)) {
                $named[$field] = $index;
                break;
            }
        }
    }
    if (isset($named['source'])) {
        $columns = $named;
        $start = 1;
    }

    $rows = [];
    foreach (array_slice($records, $start, null, true) as $index => $cells) {
        $cell = static fn(string $field): string => isset($columns[$field]) ? trim((string) ($cells[$columns[$field]] ?? '')) : '';
        if ($cells === [] || $cells === [null] || ($cell('source') === '' && $cell('target') === '')) {
            continue;
        }
        $rows[] = ['row' => $index + 1, 'source' => $cell('source'), 'target' => $cell('target'), 'type' => $cell('type'), 'match' => $cell('match')];
    }
    if ($rows === []) {
        return new WP_Error('kit_redirect_csv_empty', 'The CSV has no redirect rows.', ['status' => 400]);
    }
    return $rows;
}

/**
 * wppilot/redirect-import.
 *
 * @param array<string, mixed> $input
 * @return array<string, mixed>|WP_Error
 */
function import_rules(array $input): array|WP_Error
{
    return locked(static fn(): array|WP_Error => import_rules_unlocked($input));
}

/** @param array<string, mixed> $input */
function import_rules_unlocked(array $input): array|WP_Error
{
    $csv = is_string($input['csv'] ?? null) ? $input['csv'] : '';
    if (strlen($csv) > MAX_IMPORT_BYTES) {
        return new WP_Error('kit_redirect_csv_too_large', sprintf('The CSV is larger than %d KB. Split it.', MAX_IMPORT_BYTES / 1024), ['status' => 400]);
    }
    $parsed = parse_csv($csv);
    if ($parsed instanceof WP_Error) {
        return $parsed;
    }
    if (count($parsed) > MAX_RULES) {
        return new WP_Error('kit_redirect_csv_too_many', sprintf('The CSV has %d rows; at most %d redirects are kept in all.', count($parsed), MAX_RULES), ['status' => 400]);
    }
    $dry_run = ($input['dry_run'] ?? false) === true;
    $skip_invalid = ($input['skip_invalid'] ?? false) === true;

    $stored = read();
    $rules = $stored;
    $created = [];
    $report = [];
    $now = time();
    foreach ($parsed as $row) {
        $entry = ['row' => $row['row'], 'source' => $row['source'], 'target' => $row['target']];
        $type = $row['type'] === '' ? 301 : (ctype_digit($row['type']) ? (int) $row['type'] : 0);
        $match = $row['match'] === '' ? 'exact' : strtolower($row['match']);
        $problem = null;
        if (!in_array($type, TYPES, true)) {
            $problem = ['invalid', TYPE_MESSAGE];
        } elseif (!in_array($match, match_types(), true)) {
            $problem = ['invalid', sprintf('match must be one of: %s.', implode(', ', match_types()))];
        }
        $source = $problem === null ? clean_source($row['source'], $match) : '';
        if ($source instanceof WP_Error) {
            $problem = ['invalid', $source->get_error_message()];
        }
        $target = $problem === null && is_string($source) ? clean_target($row['target'], $type, $match, $source) : '';
        if ($target instanceof WP_Error) {
            $problem = ['invalid', $target->get_error_message()];
        }
        if ($problem !== null) {
            $report[] = $entry + ['status' => $problem[0], 'message' => $problem[1]];
            continue;
        }
        /** @var string $source */
        /** @var string $target */
        $entry = ['row' => $row['row'], 'source' => $source, 'target' => $target, 'type' => $type, 'match' => $match];
        $same = find_same_source($rules, $source, $match);
        if ($same !== null && isset($created[$same['id']])) {
            $report[] = $entry + ['status' => 'duplicate_in_file', 'message' => sprintf('Row %d already redirects %s.', $created[$same['id']], $source)];
            continue;
        }
        if ($same !== null) {
            $identical = $same['target'] === $target && $same['type'] === $type;
            $report[] = $entry + [
                'status' => $identical ? 'unchanged' : 'conflict',
                'message' => $identical
                    ? 'This redirect already exists.'
                    : sprintf('%s already redirects to %s (%s, %d). Delete that redirect first to replace it; it is never overwritten.', $source, $same['target'] === '' ? 'gone' : $same['target'], $same['id'], $same['type']),
                'existing' => $same['id'],
            ];
            continue;
        }
        if (count($rules) >= MAX_RULES) {
            $report[] = $entry + ['status' => 'full', 'message' => sprintf('The site would pass %d redirects, the most it keeps.', MAX_RULES)];
            continue;
        }
        if ($match === 'regex' && count_regex($rules) >= MAX_REGEX_RULES) {
            $report[] = $entry + ['status' => 'full', 'message' => sprintf('The site would pass %d regex redirects, the most it keeps.', MAX_REGEX_RULES)];
            continue;
        }
        $id = new_id();
        $rules[$id] = ['id' => $id, 'source' => $source, 'match' => $match, 'target' => $target, 'type' => $type, 'origin' => 'manual', 'post_id' => 0, 'created' => $now];
        $refusal = graph_refusal($rules, $id);
        if ($refusal !== null) {
            unset($rules[$id]);
            $report[] = $entry + [
                'status' => $refusal->get_error_code() === 'kit_redirect_loop' ? 'loop' : 'chain',
                'message' => $refusal->get_error_message(),
            ];
            continue;
        }
        $created[$id] = $row['row'];
        $report[] = $entry + ['status' => 'create', 'id' => $id];
    }

    // Chains short enough to be allowed still cost visitors a hop each; name every one an
    // imported rule takes part in, including an existing redirect that now leads into one.
    $chains = [];
    foreach ($created === [] ? [] : array_keys($rules) as $id) {
        $trace = rule_trace($rules[$id], $rules);
        if (count($trace['hops']) > 1 && array_intersect(array_column($trace['hops'], 'id'), array_keys($created)) !== []) {
            $chains[] = [
                'source' => $rules[$id]['source'],
                'hops' => count($trace['hops']),
                'route' => implode(' -> ', array_merge([$trace['hops'][0]['from']], array_map(static fn(array $hop): string => (string) $hop['to'], $trace['hops']))),
            ];
        }
    }
    $counts = array_count_values(array_column($report, 'status'));
    $problems = array_sum(array_intersect_key($counts, array_flip(IMPORT_PROBLEMS)));
    $summary = [
        'rows' => count($parsed),
        'counts' => $counts,
        'problems' => $problems,
        'chains' => $chains,
        'total_after' => count($rules),
        'max_redirects' => MAX_RULES,
        'report' => $report,
    ];
    if ($dry_run) {
        return ['dry_run' => true, 'would_create' => count($created)] + $summary;
    }
    if ($problems > 0 && !$skip_invalid) {
        return new WP_Error(
            'kit_redirect_csv_problems',
            sprintf('%d of %d rows cannot be imported (see report). Nothing was written. Fix the CSV, or pass skip_invalid true to import only the rows marked create.', $problems, count($parsed)),
            ['status' => 409] + $summary,
        );
    }
    if ($created === []) {
        return ['dry_run' => false, 'created' => 0, 'change_ids' => []] + $summary;
    }
    if (!write($rules)) {
        return new WP_Error('kit_redirect_write_failed', 'The redirects could not be saved. Nothing was imported.', ['status' => 500]);
    }
    $change_ids = record('wppilot/redirect-import', array_map(static fn(string $id): array => [
        'id' => $id,
        'before' => null,
        'after' => $rules[$id],
        'input' => ['source' => $rules[$id]['source'], 'target' => $rules[$id]['target'], 'type' => $rules[$id]['type'], 'match' => $rules[$id]['match']],
        'result' => ['created' => true],
    ], array_keys($created)));
    return ['dry_run' => false, 'created' => count($created), 'change_ids' => $change_ids] + $summary;
}

/**
 * wppilot/redirect-export: every stored redirect as CSV, oldest first.
 *
 * Sources and targets always start with / or http(s), and regex sources with ^/, so no cell can
 * begin with =, +, - or @ and be read as a spreadsheet formula.
 *
 * @param array<string, mixed> $input
 * @return array<string, mixed>
 */
function export_rules(array $input): array
{
    $origin = in_array($input['origin'] ?? 'any', ['manual', 'auto'], true) ? $input['origin'] : 'any';
    $hits = hits();
    $rules = array_values(array_filter(read(), static fn(array $rule): bool => $origin === 'any' || $rule['origin'] === $origin));
    // usort is stable (PHP 8), so rules made in the same second keep the order they were stored in.
    usort($rules, static fn(array $a, array $b): int => $a['created'] <=> $b['created']);
    $stream = fopen('php://temp', 'r+');
    if ($stream === false) {
        return ['csv' => '', 'count' => 0, 'columns' => EXPORT_COLUMNS];
    }
    fputcsv($stream, EXPORT_COLUMNS, ',', '"', '');
    foreach ($rules as $rule) {
        $last = $hits[$rule['id']]['last_hit'] ?? 0;
        fputcsv($stream, [
            $rule['source'],
            $rule['target'],
            (string) $rule['type'],
            $rule['match'],
            $rule['origin'],
            (string) ($hits[$rule['id']]['hits'] ?? 0),
            $last > 0 ? gmdate('Y-m-d\TH:i:s\Z', $last) : '',
        ], ',', '"', '');
    }
    rewind($stream);
    $csv = (string) stream_get_contents($stream);
    fclose($stream);
    return ['csv' => $csv, 'count' => count($rules), 'columns' => EXPORT_COLUMNS];
}
