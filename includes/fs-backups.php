<?php

// SPDX-FileCopyrightText: 2026 GoBuildWP <dev@gobuildwp.com>
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit();
}

const WPPILOT_FS_BACKUPS_CRON_HOOK = 'wppilot_fs_backups_prune';
const WPPILOT_FS_BACKUPS_INDEX_OPTION = 'wppilot_fs_backups_index';
const WPPILOT_FS_BACKUPS_KEY_OPTION = 'wppilot_fs_backups_folder_key';
const WPPILOT_FS_BACKUPS_ENABLED_OPTION = 'wppilot_fs_backups_abilities_enabled';
const WPPILOT_FS_BACKUPS_MAX_DAYS_OPTION = 'wppilot_fs_backups_max_days';
const WPPILOT_FS_BACKUPS_MAX_MB_OPTION = 'wppilot_fs_backups_max_mb';
const WPPILOT_FS_BACKUPS_DEFAULT_MAX_DAYS = 30;
const WPPILOT_FS_BACKUPS_DEFAULT_MAX_MB = 250;
const WPPILOT_FS_BACKUPS_MAX_SINGLE_FILE_BYTES = 10 * 1024 * 1024;

/**
 * Derive the deterministic, unguessable key-derived backup directory under wp-content/.
 */
function wppilot_fs_backups_dir(): string
{
    $secret = '';
    if (function_exists('wp_salt')) {
        $secret = (string) wp_salt('auth');
    } elseif (defined('AUTH_SALT') && is_string(AUTH_SALT) && AUTH_SALT !== '') {
        $secret = AUTH_SALT;
    }

    if ($secret === '') {
        $stored = get_option(WPPILOT_FS_BACKUPS_KEY_OPTION, '');
        if (!is_string($stored) || $stored === '') {
            try {
                $stored = bin2hex(random_bytes(16));
            } catch (Throwable) {
                $stored = hash('sha256', (string) ABSPATH . (string) WP_CONTENT_DIR);
            }
            update_option(WPPILOT_FS_BACKUPS_KEY_OPTION, $stored, autoload: false);
        }
        $secret = $stored;
    }

    $hash = substr(hash_hmac('sha256', 'wppilot-fs-backups', $secret), 0, 16);
    $content_dir = defined('WP_CONTENT_DIR') ? (string) WP_CONTENT_DIR : rtrim((string) ABSPATH, '/\\') . '/wp-content';
    $default_dir = rtrim(str_replace('\\', '/', $content_dir), '/') . '/wppilot-fs-backups-' . $hash . '/';

    $filtered = apply_filters('wppilot_fs_backups_dir', $default_dir);

    return is_string($filtered) && $filtered !== ''
        ? rtrim(str_replace('\\', '/', $filtered), '/') . '/'
        : $default_dir;
}

/**
 * Write HTTP-deny guard files (.htaccess, web.config, index.php) inside the backup directory.
 */
function wppilot_fs_backups_protect_dir(string $dir): void
{
    $dir = rtrim($dir, '/\\');
    if (!is_dir($dir)) {
        return;
    }

    $guards = [
        'index.php' => "<?php\n// Silence is golden.\n",
        '.htaccess' => "Require all denied\n<IfModule !mod_authz_core.c>\nDeny from all\n</IfModule>\n",
        'web.config' => "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<configuration><system.webServer><authorization><deny users=\"*\" /></authorization></system.webServer></configuration>\n",
    ];

    foreach ($guards as $filename => $content) {
        $target = $dir . '/' . $filename;
        if (!is_file($target)) {
            @file_put_contents($target, $content);
        }
    }
}

/**
 * Ensure the protected backup directory exists and return its path, or WP_Error on failure.
 */
function wppilot_fs_backups_ensure_dir(): string|WP_Error
{
    $dir = wppilot_fs_backups_dir();
    if (!is_dir($dir)) {
        $created = function_exists('wp_mkdir_p') ? wp_mkdir_p($dir) : @mkdir($dir, 0755, true);
        if (!$created && !is_dir($dir)) {
            return new WP_Error('wppilot_fs_backup_mkdir_failed', __('Could not create filesystem backup directory.', domain: 'wppilot'));
        }
    }
    wppilot_fs_backups_protect_dir($dir);

    return $dir;
}

/**
 * @return array<string, array{original_path: string, operation: string, created_at: int, bytes: int, sha256: string}>
 */
function wppilot_fs_backups_index(): array
{
    $stored = get_option(WPPILOT_FS_BACKUPS_INDEX_OPTION, []);
    if (!is_array($stored)) {
        return [];
    }

    $clean = [];
    foreach ($stored as $name => $entry) {
        if (!is_string($name) || !is_array($entry)) {
            continue;
        }
        $clean[$name] = [
            'original_path' => is_string($entry['original_path'] ?? null) ? $entry['original_path'] : '',
            'operation' => is_string($entry['operation'] ?? null) ? $entry['operation'] : 'edit',
            'created_at' => (int) ($entry['created_at'] ?? 0),
            'bytes' => (int) ($entry['bytes'] ?? 0),
            'sha256' => is_string($entry['sha256'] ?? null) ? $entry['sha256'] : '',
        ];
    }

    return $clean;
}

/**
 * Save a pre-edit / pre-delete backup copy of an existing file with a .bak extension.
 *
 * @return array{backup_file: string, original_path: string, bytes: int, sha256: string}|WP_Error|null
 *         Null when the target does not exist yet or is inside the backup directory itself.
 */
function wppilot_fs_backup_file(string $path, string $operation = 'edit'): array|WP_Error|null
{
    if ($path === '' || is_link($path) || !is_file($path) || !is_readable($path)) {
        return null;
    }

    $dir = wppilot_fs_backups_ensure_dir();
    if ($dir instanceof WP_Error) {
        return $dir;
    }

    $real_target = realpath($path);
    $real_dir = realpath($dir);
    if ($real_target === false) {
        return null;
    }

    $norm_target = str_replace('\\', '/', $real_target);
    if ($real_dir !== false) {
        $norm_dir = rtrim(str_replace('\\', '/', $real_dir), '/') . '/';
        if (str_starts_with($norm_target, $norm_dir)) {
            return null;
        }
    }

    $size = @filesize($real_target);
    if (!is_int($size) || $size > WPPILOT_FS_BACKUPS_MAX_SINGLE_FILE_BYTES) {
        return null;
    }

    $contents = @file_get_contents($real_target);
    if (!is_string($contents)) {
        return new WP_Error('wppilot_fs_backup_read_failed', __('Could not read target file for backup.', domain: 'wppilot'));
    }

    $safe_base = preg_replace('/[^A-Za-z0-9._-]/', '_', basename($real_target));
    $safe_base = is_string($safe_base) && $safe_base !== '' ? substr($safe_base, 0, 80) : 'file';
    $op = preg_replace('/[^a-z]/', '', strtolower($operation)) ?: 'edit';
    try {
        $nonce = bin2hex(random_bytes(4));
    } catch (Throwable) {
        $nonce = substr(md5((string) microtime(true) . $real_target), 0, 8);
    }

    $backup_name = gmdate('Ymd\THis\Z') . '-' . $op . '-' . $nonce . '-' . $safe_base . '.bak';
    $backup_path = $dir . $backup_name;

    if (@file_put_contents($backup_path, $contents) === false) {
        return new WP_Error('wppilot_fs_backup_write_failed', __('Could not write filesystem backup file.', domain: 'wppilot'));
    }

    $sha256 = hash('sha256', $contents);
    $index = wppilot_fs_backups_index();
    $index[$backup_name] = [
        'original_path' => $norm_target,
        'operation' => $op,
        'created_at' => time(),
        'bytes' => strlen($contents),
        'sha256' => $sha256,
    ];
    update_option(WPPILOT_FS_BACKUPS_INDEX_OPTION, $index, autoload: false);

    wppilot_fs_backups_schedule_cron();

    return [
        'backup_file' => $backup_name,
        'original_path' => $norm_target,
        'bytes' => strlen($contents),
        'sha256' => $sha256,
    ];
}

function wppilot_fs_backups_max_days(): int
{
    $opt = (int) get_option(WPPILOT_FS_BACKUPS_MAX_DAYS_OPTION, WPPILOT_FS_BACKUPS_DEFAULT_MAX_DAYS);
    $filtered = (int) apply_filters('wppilot_fs_backups_max_days', $opt > 0 ? $opt : WPPILOT_FS_BACKUPS_DEFAULT_MAX_DAYS);

    return max(1, $filtered);
}

function wppilot_fs_backups_max_mb(): int
{
    $opt = (int) get_option(WPPILOT_FS_BACKUPS_MAX_MB_OPTION, WPPILOT_FS_BACKUPS_DEFAULT_MAX_MB);
    $filtered = (int) apply_filters('wppilot_fs_backups_max_mb', $opt > 0 ? $opt : WPPILOT_FS_BACKUPS_DEFAULT_MAX_MB);

    return max(1, $filtered);
}

/**
 * Scan .bak files in the backup directory, sorted oldest first by mtime.
 *
 * @return list<array{name: string, path: string, mtime: int, bytes: int, original_path: string, operation: string, sha256: string}>
 */
function wppilot_fs_backups_scan(): array
{
    $dir = wppilot_fs_backups_dir();
    if (!is_dir($dir)) {
        return [];
    }

    $entries = @scandir($dir);
    if (!is_array($entries)) {
        return [];
    }

    $index = wppilot_fs_backups_index();
    $items = [];

    foreach ($entries as $entry) {
        if (!str_ends_with($entry, '.bak')) {
            continue;
        }
        $path = $dir . $entry;
        if (is_link($path) || !is_file($path)) {
            continue;
        }
        $meta = $index[$entry] ?? [];
        $mtime = (int) ($meta['created_at'] ?? @filemtime($path) ?: 0);
        $bytes = (int) (@filesize($path) ?: ($meta['bytes'] ?? 0));

        $items[] = [
            'name' => $entry,
            'path' => $path,
            'mtime' => $mtime,
            'bytes' => $bytes,
            'original_path' => (string) ($meta['original_path'] ?? ''),
            'operation' => (string) ($meta['operation'] ?? 'edit'),
            'sha256' => (string) ($meta['sha256'] ?? ''),
        ];
    }

    usort($items, static fn(array $a, array $b): int => [$a['mtime'], $a['name']] <=> [$b['mtime'], $b['name']]);

    return $items;
}

/**
 * Prune backups exceeding max age (default 30 days) or total size cap (MB).
 *
 * @return array{deleted_count: int, freed_bytes: int, remaining_count: int, remaining_bytes: int}
 */
function wppilot_fs_backups_prune(?int $max_days = null, ?int $max_mb = null): array
{
    $max_days ??= wppilot_fs_backups_max_days();
    $max_mb ??= wppilot_fs_backups_max_mb();
    $max_age_seconds = max(1, $max_days) * DAY_IN_SECONDS;
    $max_bytes = max(1, $max_mb) * 1024 * 1024;
    $cutoff = time() - $max_age_seconds;

    $items = wppilot_fs_backups_scan();
    $index = wppilot_fs_backups_index();
    $deleted_count = 0;
    $freed_bytes = 0;
    $kept = [];

    foreach ($items as $item) {
        if ($item['mtime'] < $cutoff) {
            if (@unlink($item['path'])) {
                $deleted_count++;
                $freed_bytes += $item['bytes'];
                unset($index[$item['name']]);
                continue;
            }
        }
        $kept[] = $item;
    }

    $total_bytes = 0;
    foreach ($kept as $item) {
        $total_bytes += $item['bytes'];
    }

    // Oldest first when enforcing total MB budget.
    $remaining = [];
    foreach ($kept as $item) {
        if ($total_bytes > $max_bytes) {
            if (@unlink($item['path'])) {
                $deleted_count++;
                $freed_bytes += $item['bytes'];
                $total_bytes -= $item['bytes'];
                unset($index[$item['name']]);
                continue;
            }
        }
        $remaining[] = $item;
    }

    // Drop stale index rows whose .bak files no longer exist.
    $present = [];
    foreach ($remaining as $item) {
        $present[$item['name']] = true;
    }
    foreach (array_keys($index) as $name) {
        if (!isset($present[$name])) {
            unset($index[$name]);
        }
    }

    update_option(WPPILOT_FS_BACKUPS_INDEX_OPTION, $index, autoload: false);

    return [
        'deleted_count' => $deleted_count,
        'freed_bytes' => $freed_bytes,
        'remaining_count' => count($remaining),
        'remaining_bytes' => $total_bytes,
    ];
}

function wppilot_fs_backups_schedule_cron(): void
{
    if (function_exists('wp_next_scheduled') && function_exists('wp_schedule_event')) {
        if (!wp_next_scheduled(WPPILOT_FS_BACKUPS_CRON_HOOK)) {
            wp_schedule_event(time() + DAY_IN_SECONDS, 'daily', WPPILOT_FS_BACKUPS_CRON_HOOK);
        }
    }
}

function wppilot_fs_backups_abilities_enabled(): bool
{
    $stored = get_option(WPPILOT_FS_BACKUPS_ENABLED_OPTION, false);
    $default = in_array($stored, [true, '1', 1], strict: true);

    return (bool) apply_filters('wppilot_fs_backups_abilities_enabled', $default);
}

function wppilot_fs_backups_ability_permission(): bool|WP_Error
{
    $allowed = function_exists('wppilot_permission_callback')
        ? wppilot_permission_callback()
        : current_user_can('manage_options');
    if ($allowed !== true) {
        return $allowed;
    }

    if (!wppilot_fs_backups_abilities_enabled()) {
        return new WP_Error(
            'wppilot_fs_backups_disabled',
            __('Filesystem backup inspection and purge abilities are disabled by default.', domain: 'wppilot'),
            ['status' => 403],
        );
    }

    return true;
}

/**
 * List protected filesystem backups (read-only, disabled by default).
 *
 * @param array<string, mixed> $input
 * @return array<string, mixed>|WP_Error
 */
function wppilot_list_fs_backups(array $input = []): array|WP_Error
{
    $limit = max(1, min(500, (int) ($input['limit'] ?? 100)));
    $items = array_reverse(wppilot_fs_backups_scan());
    $total_bytes = 0;
    foreach ($items as $item) {
        $total_bytes += $item['bytes'];
    }

    $backups = [];
    foreach (array_slice($items, 0, $limit) as $item) {
        $backups[] = [
            'name' => $item['name'],
            'original_path' => $item['original_path'],
            'operation' => $item['operation'],
            'bytes' => $item['bytes'],
            'created_at' => gmdate('c', $item['mtime']),
            'sha256' => $item['sha256'],
        ];
    }

    return [
        'directory' => basename(rtrim(wppilot_fs_backups_dir(), '/')),
        'total_count' => count($items),
        'total_bytes' => $total_bytes,
        'max_days' => wppilot_fs_backups_max_days(),
        'max_mb' => wppilot_fs_backups_max_mb(),
        'backups' => $backups,
    ];
}

/**
 * Purge filesystem backups (disabled by default, confirm-gated).
 *
 * @param array<string, mixed> $input
 * @return array<string, mixed>|WP_Error
 */
function wppilot_purge_fs_backups(array $input = []): array|WP_Error
{
    if (($input['confirm'] ?? null) !== true) {
        return new WP_Error(
            'confirmation_required',
            __('Purging filesystem backups is destructive. Pass confirm=true after explicit user approval.', domain: 'wppilot'),
            ['status' => 409],
        );
    }

    $older_than_days = isset($input['older_than_days']) ? max(0, (int) $input['older_than_days']) : 0;
    $cutoff = $older_than_days > 0 ? time() - ($older_than_days * DAY_IN_SECONDS) : PHP_INT_MAX;

    $items = wppilot_fs_backups_scan();
    $index = wppilot_fs_backups_index();
    $deleted = 0;
    $freed_bytes = 0;
    $remaining = 0;

    foreach ($items as $item) {
        if ($item['mtime'] <= $cutoff) {
            if (@unlink($item['path'])) {
                $deleted++;
                $freed_bytes += $item['bytes'];
                unset($index[$item['name']]);
                continue;
            }
        }
        $remaining++;
    }

    update_option(WPPILOT_FS_BACKUPS_INDEX_OPTION, $index, autoload: false);

    return [
        'purged_count' => $deleted,
        'freed_bytes' => $freed_bytes,
        'remaining_count' => $remaining,
        'older_than_days' => $older_than_days,
    ];
}

function wppilot_fs_backups_register_abilities(): void
{
    if (!function_exists('wp_register_ability')) {
        return;
    }

    if (!function_exists('wp_has_ability') || !wp_has_ability('wppilot/list-fs-backups')) {
        wp_register_ability('wppilot/list-fs-backups', [
            'label' => __('List Filesystem Backups', domain: 'wppilot'),
            'description' => __(
                'Lists pre-edit and pre-delete .bak backup copies stored in the protected key-derived filesystem backup folder. Disabled by default and Developer profile only.',
                domain: 'wppilot',
            ),
            'category' => 'filesystem',
            'input_schema' => [
                'type' => 'object',
                'default' => [],
                'properties' => [
                    'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 500, 'default' => 100],
                    'confirm' => ['type' => 'boolean', 'description' => 'Optional confirmation flag.'],
                ],
                'additionalProperties' => false,
            ],
            'output_schema' => ['type' => 'object'],
            'execute_callback' => 'wppilot_list_fs_backups',
            'permission_callback' => 'wppilot_fs_backups_ability_permission',
            'meta' => [
                'show_in_rest' => true,
                'mcp' => ['public' => true],
                'annotations' => ['readonly' => true, 'destructive' => false, 'idempotent' => true],
                'safety' => ['min_profile' => 'developer', 'default_enabled' => false],
            ],
        ]);
    }

    if (!function_exists('wp_has_ability') || !wp_has_ability('wppilot/purge-fs-backups')) {
        wp_register_ability('wppilot/purge-fs-backups', [
            'label' => __('Purge Filesystem Backups', domain: 'wppilot'),
            'description' => __(
                'Deletes stored .bak copies from the protected filesystem backup folder (all, or those older than older_than_days). Disabled by default, Developer profile only, and confirm-gated.',
                domain: 'wppilot',
            ),
            'category' => 'filesystem',
            'input_schema' => [
                'type' => 'object',
                'default' => [],
                'properties' => [
                    'older_than_days' => ['type' => 'integer', 'minimum' => 0, 'default' => 0],
                    'confirm' => ['type' => 'boolean', 'description' => 'true once the user has approved purging filesystem backups.'],
                ],
                'additionalProperties' => false,
            ],
            'output_schema' => ['type' => 'object'],
            'execute_callback' => 'wppilot_purge_fs_backups',
            'permission_callback' => 'wppilot_fs_backups_ability_permission',
            'meta' => [
                'show_in_rest' => true,
                'mcp' => ['public' => true],
                'annotations' => ['readonly' => false, 'destructive' => true, 'idempotent' => false],
                'safety' => ['min_profile' => 'developer', 'default_enabled' => false],
            ],
        ]);
    }
}

function wppilot_fs_backups_register_hooks(): void
{
    add_action(WPPILOT_FS_BACKUPS_CRON_HOOK, 'wppilot_fs_backups_prune');
    add_action('wp_abilities_api_init', 'wppilot_fs_backups_register_abilities', priority: 20);
}
