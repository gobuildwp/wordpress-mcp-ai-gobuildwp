<?php

// SPDX-FileCopyrightText: 2026 GoBuildWP <dev@gobuildwp.com>
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace WPPilot\Kits\BackupStatus;

use WPPilot\Kits\Runtime;

if (!defined('ABSPATH')) {
    exit();
}

/**
 * The host plugin's own backups, when the host makes them: a provider the host declares through
 * its `backup-host-provider` extension point, read from one option of backup records.
 *
 * The host returns null (no backups of its own) or:
 *
 *   id                    provider id, e.g. 'mysite'; must not be a vendor's id
 *   label                 provider label, e.g. 'My Plugin'
 *   option                the option holding the records, keyed by backup id
 *   trigger_reason        why the backup-trigger ability cannot start one, and what does
 *   status_description   (optional) the ability description's phrase naming this provider,
 *                         ending in ' and ' (it is followed by "each active backup plugin")
 *   list_description     (optional) the list description's sentence for it, ending in ', '
 *   provider_description (optional) a parenthesis after "Only this provider" in the input schema
 *
 * Each record: backup_id, created_at, updated_at, completed_at (Unix times), status (queued,
 * running, completed, failed), mode (full, incremental, database, files, selective), label,
 * bytes, phase and error. Only finished full and incremental backups count as backups here: a
 * database-only, files-only or selective archive cannot put the whole site back, so it is listed
 * but never reported as the last successful backup. Anything else a record carries (archive file
 * names, sealed passwords, staging paths) is never passed on.
 */

/** Backup modes that hold the whole site. */
const HOST_WHOLE_SITE = ['full', 'incremental'];

/** A running backup whose record has not moved for this long is reported as stalled. */
const HOST_STALL_SECONDS = 600;

/**
 * The host's provider definition, or null when the host declares none (or a malformed one).
 *
 * @return array{id: string, label: string, option: string, trigger_reason: string, status_description: string, list_description: string, provider_description: string}|null
 */
function host_provider(): ?array
{
    $declared = Runtime\host()->extension('backup-host-provider');
    if (!is_array($declared)) {
        return null;
    }
    foreach (['id', 'label', 'option', 'trigger_reason'] as $key) {
        if (!is_string($declared[$key] ?? null) || $declared[$key] === '') {
            return null;
        }
    }
    if (in_array($declared['id'], VENDORS, strict: true) || preg_match('/^[a-z0-9_]+$/', $declared['id']) !== 1) {
        return null;
    }

    return [
        'id' => $declared['id'],
        'label' => $declared['label'],
        'option' => $declared['option'],
        'trigger_reason' => $declared['trigger_reason'],
        'status_description' => is_string($declared['status_description'] ?? null) ? $declared['status_description'] : '',
        'list_description' => is_string($declared['list_description'] ?? null) ? $declared['list_description'] : '',
        'provider_description' => is_string($declared['provider_description'] ?? null) ? $declared['provider_description'] : '',
    ];
}

/**
 * The host's backup records, newest first. Read straight from the option, so this works whether or
 * not the code that makes them has loaded on this request.
 *
 * @return list<array<string, mixed>>
 */
function host_raw(): array
{
    $provider = host_provider();
    if ($provider === null) {
        return [];
    }
    $index = get_option($provider['option'], []);
    $records = [];
    foreach (is_array($index) ? $index : [] as $record) {
        if (is_array($record) && is_string($record['backup_id'] ?? null) && $record['backup_id'] !== '' && (int) ($record['created_at'] ?? 0) > 0) {
            $records[] = $record;
        }
    }
    usort($records, static fn(array $a, array $b): int => (int) $b['created_at'] <=> (int) $a['created_at']);

    return $records;
}

function host_active(): bool
{
    return host_raw() !== [];
}

function host_result(string $status): string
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
function host_record(array $raw): array
{
    $mode = is_string($raw['mode'] ?? null) ? $raw['mode'] : 'full';
    $finished = (int) ($raw['completed_at'] ?? 0);
    $record = record((string) (host_provider()['id'] ?? ''), [
        'id' => (string) $raw['backup_id'],
        'timestamp' => (int) $raw['created_at'],
        'result' => host_result((string) ($raw['status'] ?? '')),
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
function host_list(int $limit): array
{
    return array_slice(array_map(__NAMESPACE__ . '\\host_record', host_raw()), 0, max(0, $limit));
}

/**
 * The newest backup as an export shape a dashboard can read: running, stalled, failed or finished.
 *
 * @param array<string, mixed> $raw
 * @return array<string, mixed>|null
 */
function host_export(array $raw): ?array
{
    $status = (string) ($raw['status'] ?? '');
    $updated = (int) ($raw['updated_at'] ?? 0);
    $state = match ($status) {
        'queued', 'running' => $updated > 0 && time() - $updated > HOST_STALL_SECONDS ? 'stalled' : 'running',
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
function host_status(): array
{
    $raw = host_raw();
    $success = null;
    $jobs = [];
    foreach ($raw as $record) {
        $status = (string) ($record['status'] ?? '');
        if ($success === null && $status === 'completed' && (int) ($record['completed_at'] ?? 0) > 0 && in_array($record['mode'] ?? 'full', HOST_WHOLE_SITE, strict: true)) {
            $success = $record;
        }
        if ($status === 'queued' || $status === 'running') {
            $jobs[] = ['state' => 'running', 'started' => times((int) $record['created_at'])];
        }
    }

    return [
        'version' => null,
        'last_backup' => $raw !== [] ? host_record($raw[0]) : null,
        'last_successful_backup' => $success !== null ? host_record($success) : null,
        'running' => ['running' => $jobs !== [], 'jobs' => $jobs],
        'next_scheduled' => [],
        'schedule' => null,
        'storage' => ['Local (web server)'],
        'export' => $raw !== [] ? host_export($raw[0]) : null,
        'trigger' => [
            'supported' => false,
            'reason' => (string) (host_provider()['trigger_reason'] ?? ''),
        ],
        'notes' => [
            'Only a finished full or incremental backup counts as the last successful backup; database-only, files-only and selective archives are listed but cannot restore the whole site.',
        ],
    ];
}
