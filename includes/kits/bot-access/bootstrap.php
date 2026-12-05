<?php

// SPDX-FileCopyrightText: 2026 GoBuildWP <dev@gobuildwp.com>
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace WPPilot\Kits\BotAccess;

use WPPilot\Kits\Runtime\Host;

if (!defined('ABSPATH')) {
    exit();
}

/**
 * bot-access: which search and AI crawlers robots.txt lets in, what ai.txt says, and which of
 * them the server's access logs show visiting; and a crawler policy (allow or block each group of
 * crawlers, plus Disallow lines) appended to WordPress's virtual robots.txt.
 *
 * The robots_txt filter is hooked here, on every request the kits boot in, because it has to
 * answer the robots.txt request itself. Boot registers the undo for a policy change.
 */
require_once __DIR__ . '/src/robots.php';
require_once __DIR__ . '/src/report.php';
require_once __DIR__ . '/src/policy.php';

register_policy_hooks();

return [
    'ability_files' => [
        __DIR__ . '/src/abilities/bot-access-report.php',
        __DIR__ . '/src/abilities/bot-access-configure.php',
    ],
    'boot' => static function (Host $host): void {
        register_policy($host->ledger());
    },
];
