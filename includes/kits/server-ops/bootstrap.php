<?php

// SPDX-FileCopyrightText: 2026 GoBuildWP <dev@gobuildwp.com>
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace WPPilot\Kits\ServerOps;

use WPPilot\Kits\Runtime\Host;

if (!defined('ABSPATH')) {
    exit();
}

/**
 * server-ops: incident-response log search, Linux-only process inspection/termination, and
 * toggleable site hardening with ledger undo.
 */
require_once __DIR__ . '/src/logs.php';
require_once __DIR__ . '/src/processes.php';
require_once __DIR__ . '/src/harden.php';

install_hardening_hooks();

return [
    'ability_files' => [
        __DIR__ . '/src/abilities/server-ops.php',
    ],
    'boot' => static function (Host $host): void {
        register_hardening_ledger($host->ledger());
    },
];
