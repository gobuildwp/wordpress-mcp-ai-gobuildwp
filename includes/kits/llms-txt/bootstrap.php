<?php

// SPDX-FileCopyrightText: 2026 GoBuildWP <dev@gobuildwp.com>
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace GoBuildWP\Kits\LlmsTxt;

use WPPilot\Kits\Runtime\Host;

if (!defined('ABSPATH')) {
    exit();
}

/**
 * llms-txt: an llms.txt at the site's root, generated from its pages, posts and products and
 * served by WordPress, never written as a file. It steps aside for a physical file and for any
 * plugin that already answers /llms.txt.
 *
 * The request handler is hooked here, on every request the kits boot in, because it answers the
 * request itself. Boot registers the undo for a switch, so a change recorded on an earlier
 * request can still be undone on this one.
 */
require_once __DIR__ . '/src/llms.php';

register_hooks();

return [
    'ability_files' => [
        __DIR__ . '/src/abilities/llms.php',
    ],
    'boot' => static function (Host $host): void {
        register($host->ledger());
    },
];
