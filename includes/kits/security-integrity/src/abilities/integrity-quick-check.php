<?php

// SPDX-FileCopyrightText: 2026 GoBuildWP <dev@gobuildwp.com>
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace GoBuildWP\Kits\SecurityIntegrity;

use WPPilot\Kits\Runtime;

if (!defined('ABSPATH')) {
    exit();
}

wp_register_ability('gobuildwp/integrity-quick-check', [
    'label' => __('Quick File Checksum Check', domain: 'wppilot'),
    'description' => __(
        'Compares WordPress core files (with the checksums api.wordpress.org publishes for this version) and WordPress.org plugins (with the checksums downloads.wordpress.org publishes for the installed version) with the files on disk, in this request. Per component: status (ok, changed, no_checksums, not_wporg or unfinished), files checked, and the files modified or missing (first 50 of each; the counts are complete). scope is all, core or plugins; plugin limits it to one plugin folder. When complete is false, call again with cursor set to next_cursor. It does not look for added files, uploads, themes or suspicious code: integrity-scan-start does that. Read-only; nothing is stored or changed.',
        domain: 'wppilot',
    ),
    'category' => 'security-integrity',
    'input_schema' => [
        'type' => 'object',
        'default' => [],
        'properties' => [
            'scope' => ['type' => 'string', 'enum' => ['all', 'core', 'plugins'], 'default' => 'all'],
            'plugin' => ['type' => 'string', 'description' => 'One plugin folder, for example akismet.'],
            'cursor' => ['type' => 'integer', 'minimum' => 0, 'default' => 0],
        ],
        'additionalProperties' => false,
    ],
    'output_schema' => [
        'type' => 'object',
        'properties' => [
            'core' => ['type' => ['object', 'null']],
            'plugins' => ['type' => 'array', 'items' => ['type' => 'object']],
            'complete' => ['type' => 'boolean'],
            'next_cursor' => ['type' => ['integer', 'null']],
        ],
    ],
    'execute_callback' => static function (array $input = []): array {
        require_once __DIR__ . '/../load.php';
        require_once __DIR__ . '/../quick-check.php';
        return quick_check($input);
    },
    // Read-only and local, like wporg-status-check: comparing files with WordPress.org's own
    // checksums is a basic safety check, so it needs no Cloud request.
    'permission_callback' => static fn(): bool => Runtime\can_run() && current_user_can('manage_options'),
    'meta' => [
        'show_in_rest' => true,
        'mcp' => ['public' => true],
        'annotations' => [
            'readonly' => true,
            'destructive' => false,
            'idempotent' => true,
        ],
    ],
]);
