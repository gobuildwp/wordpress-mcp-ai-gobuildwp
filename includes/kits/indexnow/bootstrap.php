<?php

// SPDX-FileCopyrightText: 2026 GoBuildWP <dev@gobuildwp.com>
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace GoBuildWP\Kits\IndexNow;

use WPPilot\Kits\Runtime\Host;

if (!defined('ABSPATH')) {
    exit();
}

/**
 * indexnow: tells the IndexNow search engines (Bing, Yandex, Naver, Seznam and others) when a
 * public URL is published, changed, moved or removed. Off until switched on.
 *
 * The key-file handler and the save hooks are added here, on every request the kits boot in,
 * because they act outside an ability call. Saves only collect URLs; WP-Cron sends them. Boot
 * registers the undo for a settings change, so it can be undone on a later request.
 */
require_once __DIR__ . '/src/indexnow.php';

register_hooks();

return [
    'ability_files' => [
        __DIR__ . '/src/abilities/indexnow.php',
    ],
    'boot' => static function (Host $host): void {
        register($host->ledger());
    },
];
