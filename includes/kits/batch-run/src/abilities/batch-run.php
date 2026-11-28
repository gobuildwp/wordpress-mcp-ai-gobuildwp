<?php

// SPDX-FileCopyrightText: 2026 GoBuildWP <dev@gobuildwp.com>
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace GoBuildWP\Kits\BatchRun;

use WP_Error;
use WPPilot\Kits\Runtime;

if (!defined('ABSPATH')) {
    exit();
}

if (Runtime\unclaimed('gobuildwp/batch-run')) {
    wp_register_ability('gobuildwp/batch-run', [
        'label' => __('Run Abilities in a Batch', domain: 'wppilot'),
        'description' => __(
            'Runs up to 20 abilities in one call, in order, and returns each one\'s result: steps is a list of {ability, input}, where input is that ability\'s own arguments. Every step runs exactly as a direct call would: its own permission check, the site\'s safety profile, approval rules and preview gates, and its own change-log entry (undo each step through its change_ids). A destructive step still needs confirm: true inside its own input; confirming the batch does not confirm its steps. Refused before anything runs: abilities that run code or touch files, the database, users or plugin installs (call those on their own), batch abilities, and abilities not available over MCP. The first failing step stops the rest unless continue_on_error is true. Steps cannot pass values to each other. For reads only, use gobuildwp/batch-read, which needs no confirmation. Destructive: requires explicit confirmation.',
            domain: 'wppilot',
        ),
        'category' => 'wordpress',
        'input_schema' => input_schema(false),
        'output_schema' => output_schema(),
        'execute_callback' => static fn(array $input = []): array|WP_Error => run($input, false),
        'permission_callback' => static fn(): bool => Runtime\can_run(),
        'meta' => [
            'show_in_rest' => true,
            'mcp' => ['public' => true],
            // Declared at the highest class a batch can carry, since a class is fixed at
            // registration and critical steps are refused: confirmation, approval holds, the
            // Read-only profile and Read Mode all treat the batch as they would its worst step.
            'annotations' => ['readonly' => false, 'destructive' => true, 'idempotent' => false],
        ],
    ]);
}
