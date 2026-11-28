<?php

// SPDX-FileCopyrightText: 2026 GoBuildWP <dev@gobuildwp.com>
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace GoBuildWP\Kits\SecurityIntegrity;

if (!defined('ABSPATH')) {
    exit();
}

/**
 * The quick checksum check: core files and WordPress.org plugins compared with their published
 * checksums, in this request, with nothing stored.
 *
 * It reuses the scan engine's checksum downloads (checksums.php), so both share the same cache
 * and the same rules about which plugins count as WordPress.org ones. It only answers "is a file
 * WordPress.org published changed or missing". Added PHP files, uploads, themes and the
 * suspicious-code rules stay with the background scan (integrity-scan-start).
 */

/** Files listed per component; the counts are always complete. */
const QUICK_LIST_MAX = 50;

/**
 * @param array<string, mixed> $input
 * @return array<string, mixed>
 */
function quick_check(array $input): array
{
    $scope = in_array($input['scope'] ?? 'all', ['all', 'core', 'plugins'], strict: true) ? (string) ($input['scope'] ?? 'all') : 'all';
    $only = sanitize_key((string) ($input['plugin'] ?? ''));
    $cursor = max(0, (int) ($input['cursor'] ?? 0));
    $limits = budgets();
    $limits['files'] = 100000;
    $limits['entries'] = 100000;
    $limits['bytes'] = 1024 * 1024 * 1024;
    $limits['fetches'] = 20;
    $budget = new Budget($limits, 20);
    $root = abspath();
    $result = ['core' => null, 'plugins' => [], 'complete' => true, 'next_cursor' => null];

    if (($scope === 'all' || $scope === 'core') && $cursor === 0 && $only === '') {
        $result['core'] = quick_core($root, $budget);
    }
    if ($scope === 'all' || $scope === 'plugins') {
        $plugins = plugin_list();
        for ($i = $cursor; $i < count($plugins); $i++) {
            [$file, $folder, $version, $wporg] = $plugins[$i];
            if ($only !== '' && $folder !== $only) {
                continue;
            }
            if ($budget->spent() || !$budget->can_fetch()) {
                $result['complete'] = false;
                $result['next_cursor'] = $i;
                break;
            }
            $result['plugins'][] = quick_plugin((string) $file, (string) $folder, (string) $version, (bool) $wporg, $root, $budget);
        }
    }

    return $result;
}

/** @return array<string, mixed> */
function quick_core(string $root, Budget $budget): array
{
    $version = wp_version();
    $sums = core_checksums($version, (string) get_locale(), $budget);
    if (!is_array($sums)) {
        return ['version' => $version, 'status' => 'no_checksums', 'checked' => 0, 'modified' => [], 'missing' => []];
    }
    $paths = [];
    foreach ($sums as $path => $md5) {
        // Bundled themes and plugins are updated on their own; wp-config is never read.
        if (str_starts_with((string) $path, 'wp-content/') || has_parent_segment((string) $path) || denied_file(basename((string) $path))) {
            continue;
        }
        $paths[(string) $path] = [$md5];
    }
    return ['version' => $version] + quick_compare($root, $paths, 'md5', $budget);
}

/** @return array<string, mixed> */
function quick_plugin(string $file, string $folder, string $version, bool $wporg, string $root, Budget $budget): array
{
    $row = ['plugin' => $file, 'slug' => $folder, 'version' => $version];
    if (!$wporg || $version === '') {
        return $row + ['status' => 'not_wporg', 'checked' => 0, 'modified' => [], 'missing' => []];
    }
    $sums = plugin_checksums($folder, $version, $budget);
    if (!is_array($sums) || $sums === []) {
        return $row + ['status' => 'no_checksums', 'checked' => 0, 'modified' => [], 'missing' => []];
    }
    $plugins_dir = rtrim(normalize(roots()['plugins']), '/');
    $base = ($plugins_dir !== '' ? $plugins_dir : $root . '/wp-content/plugins') . '/' . $folder;
    $paths = [];
    foreach ($sums as $path => $hashes) {
        if (!has_parent_segment((string) $path)) {
            $paths[(string) $path] = $hashes;
        }
    }
    return $row + quick_compare($base, $paths, 'sha256', $budget);
}

/**
 * @param array<string, list<string>> $expected path => accepted hashes
 * @return array{status: string, checked: int, modified_count: int, missing_count: int, modified: list<string>, missing: list<string>}
 */
function quick_compare(string $base, array $expected, string $algo, Budget $budget): array
{
    $modified = [];
    $missing = [];
    $checked = 0;
    $unfinished = false;
    foreach ($expected as $path => $hashes) {
        if ($budget->spent()) {
            $unfinished = true;
            break;
        }
        $abs = $base . '/' . $path;
        if (is_link($abs)) {
            continue;
        }
        if (!is_file($abs)) {
            $missing[] = $path;
            continue;
        }
        $hash = @hash_file($algo, $abs);
        $checked++;
        $budget->files++;
        if (!is_string($hash) || !in_array(strtolower($hash), array_map('strtolower', $hashes), strict: true)) {
            $modified[] = $path;
        }
    }
    $status = $unfinished ? 'unfinished' : (($modified === [] && $missing === []) ? 'ok' : 'changed');
    return [
        'status' => $status,
        'checked' => $checked,
        'modified_count' => count($modified),
        'missing_count' => count($missing),
        'modified' => array_slice($modified, 0, QUICK_LIST_MAX),
        'missing' => array_slice($missing, 0, QUICK_LIST_MAX),
    ];
}
