<?php

// SPDX-FileCopyrightText: 2026 GoBuildWP <dev@gobuildwp.com>
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace WPPilot\Kits\BackupStatus;

if (!defined('ABSPATH')) {
    exit();
}

/**
 * backup-status: read the site's backups from UpdraftPlus, Duplicator 5, BackWPup and
 * All-in-One WP Migration, and from the host plugin's own backups when the host declares them
 * (`backup-host-provider`, src/host-backups.php).
 *
 * Returned to the kit loader, which registers the ability files inside wp_abilities_api_init.
 * Always loaded: the host's own backups need no other plugin, and which providers answer is
 * decided per call (active_providers()), so one ability file serves any mix, including none.
 * The host's records are only read when a status or list is asked for, never on page loads.
 */
require_once __DIR__ . '/src/providers.php';
require_once __DIR__ . '/src/status.php';

return [
    'ability_files' => [
        __DIR__ . '/src/abilities/backup-status.php',
        __DIR__ . '/src/abilities/backup-list.php',
    ],
];
