<?php

// SPDX-FileCopyrightText: 2026 GoBuildWP <dev@gobuildwp.com>
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace WPPilot\Kits\BackupStatus;

if (!defined('ABSPATH')) {
    exit();
}

/**
 * GoBuildWP's own backups: the .gbw.zip archives GoBuildWP Pro's Backup & Migrate makes
 * (wppilot/site-backup-create, Pro 1.19.0+).
 *
 * Pro keeps one record per backup in a single option, keyed by backup id. Only finished full and
 * incremental backups count as backups here: a database-only, files-only or selective archive
 * cannot put the whole site back, so it is listed but never reported as the last successful backup.
 * A record carries the archive's file name and an encrypted password; neither is passed on.
 */

const GOBUILDWP_OPTION = 'wppilot_kit_migrate_backups';

/** Backup modes that hold the whole site. */
const GOBUILDWP_WHOLE_SITE = ['full', 'incremental'];

/** A running backup whose record has not moved for this long is reported as stalled. */
const GOBUILDWP_STALL_SECONDS = 600;

/**
 * Pro's backup records, newest first. Read straight from the option, so this works whether or not
 * Pro's own code has loaded on this request.
 *
 * @return list<array<string, mixed>>
 */
function gobuildwp_raw(): array
{
    $index = get_option(GOBUILDWP_OPTION, []);
    $records = [];
    foreach (is_array($index) ? $index : [] as $record) {
        if (is_array($record) && is_string($record['backup_id'] ?? null) && $record['backup_id'] !== '' && (int) ($record['created_at'] ?? 0) > 0) {
            $records[] = $record;
        }
    }
    usort($records, static fn(array $a, array $b): int => (int) $b['created_at'] <=> (int) $a['created_at']);

    return $records;
}

function gobuildwp_active(): bool
{
    return gobuildwp_raw() !== [];
}

function gobuildwp_result(string $status): string
{
    return match ($status) {
        'completed' => 'success',
        'failed' => 'failed',
        'queued', 'running' => 'running',
        default => 'unknown',
    };
}

/**
 * @param array<string, mixed> $raw
 * @return array<string, mixed>
 */
function gobuildwp_record(array $raw): array
{
    $mode = is_string($raw['mode'] ?? null) ? $raw['mode'] : 'full';
    $finished = (int) ($raw['completed_at'] ?? 0);
    $record = record('gobuildwp', [
        'id' => (string) $raw['backup_id'],
        'timestamp' => (int) $raw['created_at'],
        'result' => gobuildwp_result((string) ($raw['status'] ?? '')),
        'contents' => match ($mode) {
            'full', 'incremental' => ['db', 'files'],
            'database' => ['db'],
            'files' => ['files'],
            default => null,
        },
        'size_bytes' => bytes($raw['bytes'] ?? null),
        'storage' => ['Local (web server)'],
        'label' => is_string($raw['label'] ?? null) ? $raw['label'] : null,
        'kind' => $mode,
    ]);
    if ($finished > 0) {
        $record['finished_timestamp'] = $finished;
        $record['finished'] = times($finished);
    }

    return $record;
}

/**
 * @return list<array<string, mixed>>
 */
function gobuildwp_list(int $limit): array
{
    return array_slice(array_map(__NAMESPACE__ . '\\gobuildwp_record', gobuildwp_raw()), 0, max(0, $limit));
}

/**
 * The newest backup as the export shape Cloud reads: running, stalled, failed or finished.
 *
 * @param array<string, mixed> $raw
 * @return array<string, mixed>|null
 */
function gobuildwp_export(array $raw): ?array
{
    $status = (string) ($raw['status'] ?? '');
    $updated = (int) ($raw['updated_at'] ?? 0);
    $state = match ($status) {
        'queued', 'running' => $updated > 0 && time() - $updated > GOBUILDWP_STALL_SECONDS ? 'stalled' : 'running',
        'failed' => 'failed',
        'completed' => 'finished',
        default => null,
    };
    if ($state === null) {
        return null;
    }
    $error = is_string($raw['error'] ?? null) && $raw['error'] !== '' ? $raw['error'] : null;
    $finished = (int) ($raw['completed_at'] ?? 0);

    return [
        'state' => $state,
        'reason' => match ($state) {
            'failed' => $error ?? 'The backup stopped with an error.',
            'stalled' => 'The backup has not moved for over 10 minutes. It continues on the site\'s WP-Cron and on each status check.',
            default => null,
        },
        'step' => in_array($state, ['running', 'stalled'], true) && is_string($raw['phase'] ?? null) ? $raw['phase'] : null,
        'started' => times((int) $raw['created_at']),
        'last_progress' => $updated > 0 ? times($updated) : null,
        'finished' => $finished > 0 ? times($finished) : ($state === 'failed' && $updated > 0 ? times($updated) : null),
    ];
}

/**
 * @return array<string, mixed>
 */
function gobuildwp_status(): array
{
    $raw = gobuildwp_raw();
    $success = null;
    $jobs = [];
    foreach ($raw as $record) {
        $status = (string) ($record['status'] ?? '');
        if ($success === null && $status === 'completed' && (int) ($record['completed_at'] ?? 0) > 0 && in_array($record['mode'] ?? 'full', GOBUILDWP_WHOLE_SITE, strict: true)) {
            $success = $record;
        }
        if ($status === 'queued' || $status === 'running') {
            $jobs[] = ['state' => 'running', 'started' => times((int) $record['created_at'])];
        }
    }

    return [
        'version' => null,
        'last_backup' => $raw !== [] ? gobuildwp_record($raw[0]) : null,
        'last_successful_backup' => $success !== null ? gobuildwp_record($success) : null,
        'running' => ['running' => $jobs !== [], 'jobs' => $jobs],
        'next_scheduled' => [],
        'schedule' => null,
        'storage' => ['Local (web server)'],
        'export' => $raw !== [] ? gobuildwp_export($raw[0]) : null,
        'trigger' => [
            'supported' => false,
            'reason' => 'Start a GoBuildWP backup with wppilot/site-backup-create (GoBuildWP Pro), not wppilot/backup-trigger.',
        ],
        'notes' => [
            'Only a finished full or incremental backup counts as the last successful backup; database-only, files-only and selective archives are listed but cannot restore the whole site.',
        ],
    ];
}
