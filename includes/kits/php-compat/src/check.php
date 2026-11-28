<?php

// SPDX-FileCopyrightText: 2026 GoBuildWP <dev@gobuildwp.com>
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace WPPilot\Kits\PhpCompat;

if (!defined('ABSPATH')) {
    exit();
}

/** Wording every result carries. */
const NOTE = 'Hints, not a full compatibility test. The scan reads tokens only: it cannot follow inheritance or dynamic calls, and code behind a PHP version check is still listed. Test on a staging copy running the target PHP before switching.';

const FILES_PER_COMPONENT = 400;
const BYTES_PER_FILE = 524288;
const BYTES_TOTAL = 16777216;
const SECONDS = 15;
const HINTS_PER_COMPONENT = 20;

/**
 * @param array<string, mixed> $input
 * @return array<string, mixed>|\WP_Error
 */
function check(array $input): array|\WP_Error
{
    $current = Scanner::minor(PHP_VERSION);
    $asked = Scanner::minor((string) ($input['target'] ?? ''));
    $target = $asked;
    if ($target === '' || version_compare($target, $current, '<')) {
        $target = Scanner::next_minor(PHP_VERSION);
    }
    $only = sanitize_key((string) ($input['component'] ?? ''));
    $scan = ($input['scan'] ?? true) !== false;
    $budget = ['bytes' => 0, 'deadline' => microtime(true) + SECONDS];

    $components = [];
    foreach (components() as $component) {
        if ($only !== '' && $component['slug'] !== $only) {
            continue;
        }
        $components[] = check_component($component, $current, $target, $scan, $budget);
    }
    if ($only !== '' && $components === []) {
        return new \WP_Error('php_compat_unknown_component', 'No active plugin or theme folder is named "' . $only . '". Give a folder name such as akismet, or leave component out to check everything active.');
    }

    $complete = true;
    $hints = 0;
    $requires_newer = 0;
    foreach ($components as $row) {
        $complete = $complete && !$row['truncated'];
        $hints += $row['hints_count'];
        $requires_newer += $row['requires_php_ok'] === false ? 1 : 0;
    }

    return [
        'php' => ['current' => PHP_VERSION, 'target' => $target],
        'summary' => [
            'components' => count($components),
            'with_hints' => count(array_filter($components, static fn(array $c): bool => $c['hints_count'] > 0)),
            'hints' => $hints,
            'requires_newer_php' => $requires_newer,
            'scan_complete' => $complete,
        ],
        'components' => $components,
        'note' => $asked !== '' && $asked !== $target
            ? 'PHP ' . $asked . ' is older than the PHP this site runs (' . $current . '), so this checks the next upgrade, ' . $target . ', instead. ' . NOTE
            : NOTE,
    ];
}

/**
 * Active plugins (network-active ones too) and the active theme with its parent.
 *
 * @return list<array{type: string, slug: string, name: string, version: string, requires_php: string, dir: string, main: string}>
 */
function components(): array
{
    if (!function_exists('get_plugins') && defined('ABSPATH') && is_file(ABSPATH . 'wp-admin/includes/plugin.php')) {
        require_once ABSPATH . 'wp-admin/includes/plugin.php';
    }
    $out = [];
    $active = (array) get_option('active_plugins', []);
    // Network-active plugins through WordPress's own reader, which returns full paths.
    if (function_exists('is_multisite') && is_multisite() && function_exists('wp_get_active_network_plugins') && function_exists('plugin_basename')) {
        foreach (wp_get_active_network_plugins() as $path) {
            $active[] = plugin_basename((string) $path);
        }
    }
    $installed = function_exists('get_plugins') ? get_plugins() : [];
    $plugins_dir = defined('WP_PLUGIN_DIR') ? WP_PLUGIN_DIR : '';
    foreach (array_unique(array_map('strval', $active)) as $file) {
        if (!isset($installed[$file]) || $plugins_dir === '') {
            continue;
        }
        $header = $installed[$file];
        $folder = dirname($file);
        $out[] = [
            'type' => 'plugin',
            'slug' => $folder === '.' ? basename($file, '.php') : $folder,
            'name' => (string) ($header['Name'] ?? $file),
            'version' => (string) ($header['Version'] ?? ''),
            'requires_php' => (string) ($header['RequiresPHP'] ?? ''),
            'dir' => $folder === '.' ? '' : $plugins_dir . '/' . $folder,
            'main' => $plugins_dir . '/' . $file,
        ];
    }
    if (function_exists('wp_get_theme')) {
        $theme = wp_get_theme();
        $seen = [];
        while ($theme && $theme->exists() && !isset($seen[$theme->get_stylesheet()])) {
            $seen[$theme->get_stylesheet()] = true;
            $out[] = [
                'type' => 'theme',
                'slug' => (string) $theme->get_stylesheet(),
                'name' => (string) $theme->get('Name'),
                'version' => (string) $theme->get('Version'),
                'requires_php' => (string) $theme->get('RequiresPHP'),
                'dir' => (string) $theme->get_stylesheet_directory(),
                'main' => '',
            ];
            $theme = $theme->parent();
        }
    }
    return $out;
}

/**
 * @param array{type: string, slug: string, name: string, version: string, requires_php: string, dir: string, main: string} $component
 * @param array{bytes: int, deadline: float} $budget
 * @return array<string, mixed>
 */
function check_component(array $component, string $current, string $target, bool $scan, array &$budget): array
{
    $readme = readme_headers($component['dir']);
    $requires = $component['requires_php'] !== '' ? $component['requires_php'] : $readme['requires_php'];
    $row = [
        'type' => $component['type'],
        'slug' => $component['slug'],
        'name' => $component['name'],
        'version' => $component['version'],
        'requires_php' => $requires,
        'requires_php_ok' => $requires === '' ? null : version_compare(PHP_VERSION, $requires, '>='),
        // readme.txt "Tested up to" is the WordPress version the author tested, not a PHP one.
        'tested_up_to_wp' => $readme['tested_up_to'],
        'files_scanned' => 0,
        'truncated' => false,
        'hints_count' => 0,
        'hints' => [],
    ];
    if (!$scan) {
        return $row;
    }
    $files = $component['dir'] !== '' ? php_files($component['dir']) : [$component['main']];
    if (count($files) > FILES_PER_COMPONENT) {
        $files = array_slice($files, 0, FILES_PER_COMPONENT);
        $row['truncated'] = true;
    }
    $base = $component['dir'] !== '' ? rtrim(str_replace('\\', '/', $component['dir']), '/') . '/' : '';
    foreach ($files as $file) {
        if (microtime(true) > $budget['deadline'] || $budget['bytes'] > BYTES_TOTAL) {
            $row['truncated'] = true;
            break;
        }
        $size = @filesize($file);
        if (!is_int($size) || $size > BYTES_PER_FILE) {
            continue;
        }
        $code = @file_get_contents($file);
        if (!is_string($code)) {
            continue;
        }
        $budget['bytes'] += $size;
        $row['files_scanned']++;
        $relative = $base !== '' && str_starts_with(str_replace('\\', '/', $file), $base) ? substr(str_replace('\\', '/', $file), strlen($base)) : basename($file);
        foreach (Scanner::scan($code) as $hit) {
            $applies = Scanner::applies($hit['php'], $current, $target);
            if ($applies === '') {
                continue;
            }
            $row['hints_count']++;
            if (count($row['hints']) < HINTS_PER_COMPONENT) {
                $row['hints'][] = ['file' => $relative, 'applies' => $applies] + $hit;
            }
        }
    }
    return $row;
}

/**
 * "Requires PHP" and "Tested up to" from the readme.txt header, read from the first 8 KB.
 *
 * @return array{requires_php: string, tested_up_to: string}
 */
function readme_headers(string $dir): array
{
    $out = ['requires_php' => '', 'tested_up_to' => ''];
    if ($dir === '') {
        return $out;
    }
    foreach (['readme.txt', 'README.txt'] as $name) {
        $path = rtrim($dir, '/\\') . '/' . $name;
        if (!is_file($path)) {
            continue;
        }
        $head = (string) @file_get_contents($path, false, null, 0, 8192);
        if (preg_match('/^[ \t\/*#@]*Requires PHP:\s*([0-9][0-9.]*)/mi', $head, $m) === 1) {
            $out['requires_php'] = $m[1];
        }
        if (preg_match('/^[ \t\/*#@]*Tested up to:\s*([0-9][0-9.]*)/mi', $head, $m) === 1) {
            $out['tested_up_to'] = $m[1];
        }
        break;
    }
    return $out;
}

/**
 * PHP files under a folder, sorted, without following links; node_modules and VCS folders skipped.
 *
 * @return list<string>
 */
function php_files(string $dir): array
{
    if (!is_dir($dir)) {
        return [];
    }
    $files = [];
    try {
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveCallbackFilterIterator(
                new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
                static function (\SplFileInfo $file): bool {
                    if ($file->isLink()) {
                        return false;
                    }
                    if ($file->isDir()) {
                        return !in_array($file->getFilename(), ['node_modules', '.git', '.svn'], strict: true);
                    }
                    return strtolower($file->getExtension()) === 'php';
                },
            ),
        );
        foreach ($iterator as $file) {
            $files[] = (string) $file->getPathname();
            if (count($files) > FILES_PER_COMPONENT * 4) {
                break;
            }
        }
    } catch (\Throwable) {
        return $files;
    }
    sort($files);
    return $files;
}
