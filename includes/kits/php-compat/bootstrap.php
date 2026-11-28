<?php

// SPDX-FileCopyrightText: 2026 GoBuildWP <dev@gobuildwp.com>
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace WPPilot\Kits\PhpCompat;

if (!defined('ABSPATH')) {
    exit();
}

/**
 * php-compat: before a PHP upgrade, the Requires PHP headers of the active plugins and theme and
 * a light token scan for code the next PHP version removes or deprecates. Read-only; hints only.
 */
require_once __DIR__ . '/src/Scanner.php';
require_once __DIR__ . '/src/check.php';

return [
    'ability_files' => [
        __DIR__ . '/src/abilities/php-compat-check.php',
    ],
];
