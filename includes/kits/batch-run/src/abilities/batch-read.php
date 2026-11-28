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

if (Runtime\unclaimed('gobuildwp/batch-read')) {
    wp_register_ability('gobuildwp/batch-read', [
        'label' => __('Run Read-only Abilities in a Batch', domain: 'wppilot'),
        'description' => __(
            'Runs up to 20 read-only abilities in one call, in order, and returns each one\'s result: steps is a list of {ability, input}, where input is that ability\'s own arguments. Every step runs exactly as a direct call would, with its own permission check and the site\'s safety rules. Only read-only MCP tools are accepted; a step that changes the site, runs code or touches files, a batch ability and an ability that is not available over MCP are refused before anything runs. The first failing step stops the rest unless continue_on_error is true. To include writes use gobuildwp/batch-run.',
            domain: 'wppilot',
        ),
        'category' => 'wordpress',
        'input_schema' => input_schema(true),
        'output_schema' => output_schema(),
        'execute_callback' => static fn(array $input = []): array|WP_Error => run($input, true),
        'permission_callback' => static fn(): bool => Runtime\can_run(),
        'meta' => [
            'show_in_rest' => true,
            'mcp' => ['public' => true],
            'annotations' => ['readonly' => true, 'destructive' => false, 'idempotent' => true],
        ],
    ]);
}
