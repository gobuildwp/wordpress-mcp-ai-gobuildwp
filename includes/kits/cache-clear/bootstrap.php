<?php

// SPDX-FileCopyrightText: 2026 GoBuildWP <dev@gobuildwp.com>
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace WPPilot\Kits\CacheClear;

if (!defined('ABSPATH')) {
    exit();
}

/**
 * cache-clear: one tool that clears every cache on the site — Elementor's CSS files, each
 * detected page-cache plugin, asset optimisers and the object cache.
 *
 * A host plugin that keeps its own cache settings, drivers and detection can hand its richer
 * layer list to this kit through the
 * `wppilot_kit_cache_purge_layers` filter.
 */
require_once __DIR__ . '/src/purge.php';

return [
    'ability_files' => [
        __DIR__ . '/src/abilities/purge.php',
    ],
];
