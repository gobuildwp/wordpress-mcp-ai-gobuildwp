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

const READ_ABILITY = 'gobuildwp/batch-read';
const RUN_ABILITY = 'gobuildwp/batch-run';

/** Steps one call may carry. */
const MAX_STEPS = 20;

/**
 * Categories whose abilities run code, touch files or the database, or hand out access.
 *
 * The same list the host's risk classifier uses. A batch refuses them: each needs its own call,
 * so its own approval names exactly what it does, and batch-run's declared class (destructive)
 * stays at least as high as anything it can carry.
 */
const CRITICAL_CATEGORIES = [
    'code-execution',
    'code-snippets',
    'dynamic-shortcodes',
    'filesystem',
    'admin-access',
    'database',
    'wp-cli',
];

/** Name fragments of critical abilities, matched anywhere in the lower-cased name. */
const CRITICAL_NAME_FRAGMENTS = [
    'execute-php',
    'run-wp-cli',
    'write-file',
    'edit-file',
    'delete-file',
    'read-file',
    'list-directory',
    'create-upload-link',
    'create-admin-access-link',
    'enable-file',
    'disable-file',
    'install-plugin',
    'delete-plugin',
    'install-theme',
    'delete-theme',
    'database-query',
    'db-insert-row',
    'db-update-rows',
    'db-delete-rows',
    'php-snippet',
    'code-snippets',
    'dynamic-shortcodes',
    'create-user',
    'update-user',
    'delete-user',
];

/** Name fragments of abilities that read as ordinary writes but are destructive. */
const DESTRUCTIVE_NAME_FRAGMENTS = [
    'delete-',
    'remove-',
    'refund',
    'cancel-subscription',
    'reset-',
    'restore-',
    'apply-site',
    'uninstall',
    'activate-plugin',
    'update-plugin',
    'update-theme',
    'switch-theme',
];

/**
 * Abilities that run other abilities. A batch never carries one: this kit's own two (another
 * copy of the kit included), an MCP adapter's execute meta-tool, a network runner.
 */
const RUNNER_NAME_FRAGMENTS = ['batch-run', 'batch-read', 'run-ability', 'execute-ability'];
const RUNNER_NAMESPACES = ['mcp-adapter/'];

/**
 * Run a batch.
 *
 * Every step is checked before any runs, so a batch naming one ability it may not carry changes
 * nothing. Then the steps run in order, each through Runtime\run_ability(); the first refusal or
 * error stops the rest unless `continue_on_error` is set.
 *
 * @param array<string, mixed> $input
 * @return array<string, mixed>|WP_Error
 */
function run(array $input, bool $read_only): array|WP_Error
{
    $self = $read_only ? READ_ABILITY : RUN_ABILITY;
    if (!$read_only) {
        $confirmed = Runtime\confirm_guard(RUN_ABILITY, $input);
        if ($confirmed instanceof WP_Error) {
            return $confirmed;
        }
    }

    if (depth() > 0) {
        return new WP_Error(
            'kit_batch_nested',
            __('A batch cannot run inside another batch. Send the steps as one batch.', domain: 'wppilot'),
            ['status' => 400],
        );
    }

    /** @var mixed $steps */
    $steps = $input['steps'] ?? null;
    if (!is_array($steps) || $steps === [] || array_values($steps) !== $steps) {
        return new WP_Error(
            'kit_batch_invalid',
            __('steps must be a non-empty list of {ability, input} objects.', domain: 'wppilot'),
            ['status' => 400],
        );
    }
    if (count($steps) > MAX_STEPS) {
        return new WP_Error(
            'kit_batch_too_many',
            /* translators: %d: the most steps one batch may carry. */
            sprintf(__('A batch carries at most %d steps. Split it into several calls.', domain: 'wppilot'), MAX_STEPS),
            ['status' => 400, 'max_steps' => MAX_STEPS],
        );
    }

    $plan = [];
    $problems = [];
    foreach ($steps as $index => $step) {
        $name = is_array($step) && is_string($step['ability'] ?? null) ? $step['ability'] : '';
        /** @var mixed $step_input */
        $step_input = is_array($step) ? ($step['input'] ?? null) : null;
        if ($name === '') {
            $problems[] = ['index' => $index, 'ability' => '', 'reason' => 'Each step needs an ability name.'];
            continue;
        }
        if ($step_input !== null && !is_array($step_input)) {
            $problems[] = ['index' => $index, 'ability' => $name, 'reason' => 'input must be an object of that ability\'s arguments.'];
            continue;
        }
        [$ability, $reason] = resolve($name, $read_only, $self);
        if (!$ability instanceof \WP_Ability) {
            $problems[] = ['index' => $index, 'ability' => $name, 'reason' => $reason];
            continue;
        }
        $plan[] = ['index' => $index, 'ability' => $ability, 'input' => $step_input ?? []];
    }
    if ($problems !== []) {
        return new WP_Error(
            'kit_batch_refused',
            /* translators: %s: one line per refused step. */
            sprintf(__('Nothing ran. %s', domain: 'wppilot'), implode(' ', array_map(
                static fn(array $problem): string => sprintf('Step %d (%s): %s', $problem['index'], $problem['ability'], $problem['reason']),
                $problems,
            ))),
            ['status' => 400, 'problems' => $problems],
        );
    }

    $continue = ($input['continue_on_error'] ?? false) === true;
    $results = [];
    $completed = 0;
    $failed = 0;
    $skipped = 0;
    $stopped_at = null;

    depth(1);
    try {
        foreach ($plan as $step) {
            $name = $step['ability']->get_name();
            if ($stopped_at !== null) {
                $results[] = ['index' => $step['index'], 'ability' => $name, 'status' => 'skipped'];
                ++$skipped;
                continue;
            }
            try {
                /** @var mixed $output */
                $output = Runtime\run_ability($step['ability'], $step['input']);
            } catch (\Throwable $error) {
                $output = new WP_Error('kit_batch_step_failed', $error->getMessage());
            }
            if ($output instanceof WP_Error) {
                $results[] = ['index' => $step['index'], 'ability' => $name, 'status' => 'error', 'error' => error_array($output)];
                ++$failed;
                if (!$continue) {
                    $stopped_at = $step['index'];
                }
                continue;
            }
            $results[] = ['index' => $step['index'], 'ability' => $name, 'status' => 'ok', 'result' => $output];
            ++$completed;
        }
    } finally {
        depth(-1);
    }

    return [
        'completed' => $completed,
        'failed' => $failed,
        'skipped' => $skipped,
        'stopped_at' => $stopped_at,
        'steps' => $results,
    ];
}

/**
 * The input schema both abilities share; batch-run also takes the batch's own `confirm`.
 *
 * @return array<string, mixed>
 */
function input_schema(bool $read_only): array
{
    $properties = [
        'steps' => [
            'type' => 'array',
            'minItems' => 1,
            'maxItems' => MAX_STEPS,
            'description' => 'The abilities to run, in order.',
            'items' => [
                'type' => 'object',
                'properties' => [
                    'ability' => [
                        'type' => 'string',
                        'pattern' => '^[a-z0-9-]+/[a-z0-9-]+$',
                        'description' => 'Ability name, namespace/name: the MCP tool name with its first underscore as / and the rest as -.',
                    ],
                    'input' => [
                        'type' => 'object',
                        'description' => 'That ability\'s own arguments, exactly as a direct call would take them, including its own confirm when it needs one.',
                    ],
                ],
                'required' => ['ability'],
                'additionalProperties' => false,
            ],
        ],
        'continue_on_error' => [
            'type' => 'boolean',
            'default' => false,
            'description' => 'Run the remaining steps after one fails. By default the first failure stops the batch.',
        ],
    ];
    if (!$read_only) {
        $properties['confirm'] = [
            'type' => 'boolean',
            'description' => 'true once the user has approved this batch. Each destructive step still needs confirm: true in its own input.',
        ];
    }
    return ['type' => 'object', 'properties' => $properties, 'required' => ['steps'], 'additionalProperties' => false];
}

/** @return array<string, mixed> */
function output_schema(): array
{
    return [
        'type' => 'object',
        'properties' => [
            'completed' => ['type' => 'integer'],
            'failed' => ['type' => 'integer'],
            'skipped' => ['type' => 'integer'],
            'stopped_at' => ['type' => ['integer', 'null']],
            'steps' => ['type' => 'array', 'items' => ['type' => 'object']],
        ],
    ];
}

/**
 * The ability a step names, or why a batch may not carry it.
 *
 * @return array{0: \WP_Ability|null, 1: string}
 */
function resolve(string $name, bool $read_only, string $self): array
{
    if (is_runner($name)) {
        return [null, 'it runs other abilities, so a batch cannot carry it.'];
    }
    // WordPress 6.9, which this kit requires, always has the Abilities API.
    $ability = wp_get_ability($name);
    if (!$ability instanceof \WP_Ability) {
        return [null, 'no ability of that name is registered.'];
    }
    $meta = $ability->get_meta();
    if (!is_exposed($meta)) {
        return [null, 'it is not available to MCP clients.'];
    }
    if (mcp_type($meta) !== 'tool') {
        return [null, 'it is an MCP resource or prompt, not a tool; read it directly.'];
    }
    $risk = risk($ability);
    if ($risk === 'critical') {
        return [null, 'it runs code or touches files, the database, users or plugin installs; call it on its own so its approval names exactly what it does.'];
    }
    if ($read_only && $risk !== 'read') {
        return [null, sprintf('it changes the site, and %s only carries read-only steps; use %s.', $self, RUN_ABILITY)];
    }
    return [$ability, ''];
}

/** Whether a name is an ability that runs other abilities. */
function is_runner(string $name): bool
{
    $name = strtolower($name);
    foreach (RUNNER_NAMESPACES as $prefix) {
        if (str_starts_with($name, $prefix)) {
            return true;
        }
    }
    foreach (RUNNER_NAME_FRAGMENTS as $fragment) {
        if (str_contains($name, $fragment)) {
            return true;
        }
    }
    return false;
}

/**
 * Whether MCP clients may call the ability: `meta.mcp.public`, else WordPress's `meta.public`.
 *
 * @param array<string, mixed> $meta
 */
function is_exposed(array $meta): bool
{
    $mcp = is_array($meta['mcp'] ?? null) ? $meta['mcp'] : [];
    return ($mcp['public'] ?? $meta['public'] ?? false) === true;
}

/**
 * The MCP primitive an ability is served as.
 *
 * @param array<string, mixed> $meta
 */
function mcp_type(array $meta): string
{
    $mcp = is_array($meta['mcp'] ?? null) ? $meta['mcp'] : [];
    $type = $mcp['type'] ?? '';
    return $type === 'resource' || $type === 'prompt' ? $type : 'tool';
}

/**
 * The risk class of an ability: read, write, destructive or critical.
 *
 * The host's classification, restated here because a kit cannot call the host's functions; a
 * test holds the two together.
 */
function risk(\WP_Ability $ability): string
{
    $meta = $ability->get_meta();
    if (mcp_type($meta) !== 'tool') {
        return 'read';
    }
    $annotations = is_array($meta['annotations'] ?? null) ? $meta['annotations'] : [];
    $readonly = is_bool($annotations['readonly'] ?? null)
        ? $annotations['readonly']
        : ($annotations['readOnlyHint'] ?? null) === true && ($annotations['destructiveHint'] ?? null) !== true;
    if ($readonly) {
        return 'read';
    }

    $name = strtolower($ability->get_name());
    if (in_array(strtolower($ability->get_category()), CRITICAL_CATEGORIES, true) || contains_any($name, CRITICAL_NAME_FRAGMENTS)) {
        return 'critical';
    }
    if (
        ($annotations['destructive'] ?? null) === true
        || ($annotations['destructiveHint'] ?? null) === true
        || contains_any($name, DESTRUCTIVE_NAME_FRAGMENTS)
    ) {
        return 'destructive';
    }
    return 'write';
}

/** @param list<string> $fragments */
function contains_any(string $name, array $fragments): bool
{
    foreach ($fragments as $fragment) {
        if (str_contains($name, $fragment)) {
            return true;
        }
    }
    return false;
}

/**
 * A step's refusal or error as plain data. `data` is kept: in the human confirmation mode it
 * carries the approval link the person needs.
 *
 * @return array{code: string, message: string, data?: mixed}
 */
function error_array(WP_Error $error): array
{
    $out = ['code' => (string) $error->get_error_code(), 'message' => $error->get_error_message()];
    /** @var mixed $data */
    $data = $error->get_error_data();
    if ($data !== null && $data !== '') {
        $out['data'] = $data;
    }
    return $out;
}

/**
 * How many batches are running in this request, after adding $delta. A step that reached a batch
 * by another path (an ability that runs abilities and is not named like one) is refused by it.
 */
function depth(int $delta = 0): int
{
    static $depth = 0;
    $depth += $delta;
    return $depth;
}
