<?php

// SPDX-FileCopyrightText: 2026 GoBuildWP <dev@gobuildwp.com>
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace WPPilot\Elementor;

use WP_Error;

if (!defined('ABSPATH')) {
    exit();
}

const EL_VARIABLES_SERVICE_CLASS = 'Elementor\\Modules\\Variables\\Services\\Variables_Service';
const EL_VARIABLES_REPO_CLASS = 'Elementor\\Modules\\Variables\\Storage\\Variables_Repository';
const EL_VARIABLE_ENTITY_CLASS = 'Elementor\\Modules\\Variables\\Storage\\Entities\\Variable';
const EL_VARIABLE_ADAPTER_CLASS = 'Elementor\\Modules\\Variables\\Adapters\\Prop_Type_Adapter';

if (function_exists('wp_register_ability')) {
    wp_register_ability('wppilot/elementor-list-global-variables', [
        'label' => __('List Elementor Global Variables', domain: 'wppilot'),
        'description' => __(
            'Lists Elementor 4 Global Variables (color, font, size tokens) from the active kit. Pass include_deleted=true to include soft-deleted variables that can be restored.',
            domain: 'wppilot',
        ),
        'category' => 'elementor',
        'input_schema' => [
            'type' => 'object',
            'default' => [],
            'properties' => [
                'include_deleted' => [
                    'type' => 'boolean',
                    'default' => false,
                    'description' => 'Whether to include soft-deleted global variables.',
                ],
            ],
            'additionalProperties' => false,
        ],
        'output_schema' => ['type' => 'object'],
        'execute_callback' => 'WPPilot\\Elementor\\elementor_list_global_variables',
        'permission_callback' => 'wppilot_permission_callback',
        'meta' => [
            'show_in_rest' => true,
            'mcp' => ['public' => true, 'type' => 'tool'],
            'annotations' => ['readonly' => true, 'destructive' => false, 'idempotent' => true],
        ],
    ]);

    wp_register_ability('wppilot/elementor-create-global-variable', [
        'label' => __('Create Elementor Global Variable', domain: 'wppilot'),
        'description' => __(
            'Creates a new Elementor 4 Global Variable (color hex, font family, or CSS size/expression).',
            domain: 'wppilot',
        ),
        'category' => 'elementor',
        'input_schema' => [
            'type' => 'object',
            'properties' => [
                'label' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 50],
                'type' => ['type' => 'string', 'enum' => ['color', 'font', 'size']],
                'value' => ['type' => 'string', 'minLength' => 1],
            ],
            'required' => ['label', 'type', 'value'],
            'additionalProperties' => false,
        ],
        'output_schema' => ['type' => 'object'],
        'execute_callback' => 'WPPilot\\Elementor\\elementor_create_global_variable',
        'permission_callback' => 'wppilot_permission_callback',
        'meta' => [
            'show_in_rest' => true,
            'mcp' => ['public' => true, 'type' => 'tool'],
            'annotations' => ['readonly' => false, 'destructive' => false, 'idempotent' => false],
        ],
    ]);

    wp_register_ability('wppilot/elementor-update-global-variable', [
        'label' => __('Update Elementor Global Variable', domain: 'wppilot'),
        'description' => __(
            'Updates an existing Elementor 4 Global Variable label and/or value in place by variable_id.',
            domain: 'wppilot',
        ),
        'category' => 'elementor',
        'input_schema' => [
            'type' => 'object',
            'properties' => [
                'variable_id' => ['type' => 'string', 'minLength' => 1],
                'label' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 50],
                'value' => ['type' => 'string', 'minLength' => 1],
            ],
            'required' => ['variable_id'],
            'additionalProperties' => false,
        ],
        'output_schema' => ['type' => 'object'],
        'execute_callback' => 'WPPilot\\Elementor\\elementor_update_global_variable',
        'permission_callback' => 'wppilot_permission_callback',
        'meta' => [
            'show_in_rest' => true,
            'mcp' => ['public' => true, 'type' => 'tool'],
            'annotations' => ['readonly' => false, 'destructive' => false, 'idempotent' => true],
        ],
    ]);

    wp_register_ability('wppilot/elementor-delete-global-variable', [
        'label' => __('Delete Elementor Global Variable', domain: 'wppilot'),
        'description' => __(
            'Soft-deletes an Elementor 4 Global Variable by variable_id. Can be restored with wppilot/elementor-restore-global-variable.',
            domain: 'wppilot',
        ),
        'category' => 'elementor',
        'input_schema' => [
            'type' => 'object',
            'properties' => [
                'variable_id' => ['type' => 'string', 'minLength' => 1],
            ],
            'required' => ['variable_id'],
            'additionalProperties' => false,
        ],
        'output_schema' => ['type' => 'object'],
        'execute_callback' => 'WPPilot\\Elementor\\elementor_delete_global_variable',
        'permission_callback' => 'wppilot_permission_callback',
        'meta' => [
            'show_in_rest' => true,
            'mcp' => ['public' => true, 'type' => 'tool'],
            'annotations' => ['readonly' => false, 'destructive' => true, 'idempotent' => true],
        ],
    ]);

    wp_register_ability('wppilot/elementor-restore-global-variable', [
        'label' => __('Restore Elementor Global Variable', domain: 'wppilot'),
        'description' => __(
            'Restores a soft-deleted Elementor 4 Global Variable by variable_id, optionally updating its label or value if needed.',
            domain: 'wppilot',
        ),
        'category' => 'elementor',
        'input_schema' => [
            'type' => 'object',
            'properties' => [
                'variable_id' => ['type' => 'string', 'minLength' => 1],
                'label' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 50],
                'value' => ['type' => 'string', 'minLength' => 1],
            ],
            'required' => ['variable_id'],
            'additionalProperties' => false,
        ],
        'output_schema' => ['type' => 'object'],
        'execute_callback' => 'WPPilot\\Elementor\\elementor_restore_global_variable',
        'permission_callback' => 'wppilot_permission_callback',
        'meta' => [
            'show_in_rest' => true,
            'mcp' => ['public' => true, 'type' => 'tool'],
            'annotations' => ['readonly' => false, 'destructive' => false, 'idempotent' => true],
        ],
    ]);

    wp_register_ability('wppilot/elementor-batch-global-variables', [
        'label' => __('Batch Elementor Global Variables', domain: 'wppilot'),
        'description' => __(
            'Applies a batch of create, update, delete, or restore operations on Elementor 4 Global Variables in a single save.',
            domain: 'wppilot',
        ),
        'category' => 'elementor',
        'input_schema' => [
            'type' => 'object',
            'properties' => [
                'operations' => [
                    'type' => 'array',
                    'minItems' => 1,
                    'maxItems' => 50,
                    'items' => [
                        'type' => 'object',
                        'properties' => [
                            'action' => ['type' => 'string', 'enum' => ['create', 'update', 'delete', 'restore']],
                            'variable_id' => ['type' => 'string'],
                            'label' => ['type' => 'string'],
                            'type' => ['type' => 'string', 'enum' => ['color', 'font', 'size']],
                            'value' => ['type' => 'string'],
                        ],
                        'required' => ['action'],
                        'additionalProperties' => false,
                    ],
                ],
            ],
            'required' => ['operations'],
            'additionalProperties' => false,
        ],
        'output_schema' => ['type' => 'object'],
        'execute_callback' => 'WPPilot\\Elementor\\elementor_batch_global_variables',
        'permission_callback' => 'wppilot_permission_callback',
        'meta' => [
            'show_in_rest' => true,
            'mcp' => ['public' => true, 'type' => 'tool'],
            'annotations' => ['readonly' => false, 'destructive' => true, 'idempotent' => false],
        ],
    ]);
}

/**
 * Guard verifying Elementor and the Elementor 4 Variables service/repository are available.
 */
function gv_runtime_guard(?object $repo_override = null): ?WP_Error
{
    if ($repo_override !== null) {
        return null;
    }

    if (!class_exists('Elementor\\Plugin')) {
        return new WP_Error(
            'elementor_not_active',
            __('Elementor is not active on this site.', domain: 'wppilot'),
            ['status' => 400],
        );
    }

    if (!class_exists(EL_VARIABLES_SERVICE_CLASS) && !class_exists(EL_VARIABLES_REPO_CLASS)) {
        return new WP_Error(
            'elementor_variables_unavailable',
            __('Elementor 4 Variables service is not available on this site. Requires Elementor 4 with the Variables module enabled.', domain: 'wppilot'),
            ['status' => 400],
        );
    }

    $plugin = \Elementor\Plugin::$instance ?? null;
    if (!is_object($plugin) || !isset($plugin->kits_manager) || !is_object($plugin->kits_manager)) {
        return new WP_Error(
            'elementor_variables_unavailable',
            __('Elementor Kits manager is not initialized.', domain: 'wppilot'),
            ['status' => 400],
        );
    }

    return null;
}

/**
 * Resolve the active Variables_Repository (or test double).
 *
 * @return object|WP_Error
 */
function gv_get_repository(?object $repo_override = null): object
{
    $guard = gv_runtime_guard($repo_override);
    if ($guard instanceof WP_Error) {
        return $guard;
    }

    if ($repo_override !== null) {
        return $repo_override;
    }

    $kit = \Elementor\Plugin::$instance->kits_manager->get_active_kit();
    if (!is_object($kit)) {
        return new WP_Error(
            'elementor_variables_unavailable',
            __('No active Elementor kit is available.', domain: 'wppilot'),
            ['status' => 400],
        );
    }

    if (class_exists(EL_VARIABLES_REPO_CLASS)) {
        $repo_class = EL_VARIABLES_REPO_CLASS;
        return new $repo_class($kit);
    }

    if (class_exists(EL_VARIABLES_SERVICE_CLASS)) {
        $service_class = EL_VARIABLES_SERVICE_CLASS;
        $service = new $service_class($kit);
        if (method_exists($service, 'get_repository')) {
            return $service->get_repository();
        }
        return $service;
    }

    return new WP_Error(
        'elementor_variables_unavailable',
        __('Elementor 4 Variables repository could not be constructed.', domain: 'wppilot'),
        ['status' => 400],
    );
}

/**
 * @return array<string, string>
 */
function gv_type_map(): array
{
    return [
        'color' => 'global-color-variable',
        'font' => 'global-font-variable',
        'size' => 'global-size-variable',
    ];
}

/**
 * @return array<string, string>
 */
function gv_reverse_type_map(): array
{
    $custom_size = 'global-custom-size-variable';
    if (class_exists(EL_VARIABLE_ADAPTER_CLASS) && defined(EL_VARIABLE_ADAPTER_CLASS . '::GLOBAL_CUSTOM_SIZE_VARIABLE_KEY')) {
        /** @var string $const_val */
        $const_val = constant(EL_VARIABLE_ADAPTER_CLASS . '::GLOBAL_CUSTOM_SIZE_VARIABLE_KEY');
        if (is_string($const_val) && $const_val !== '') {
            $custom_size = $const_val;
        }
    }

    return [
        'global-color-variable' => 'color',
        'global-font-variable' => 'font',
        'global-size-variable' => 'size',
        $custom_size => 'size',
    ];
}

function gv_validate_value(string $type, string $value): ?WP_Error
{
    if ($type === 'color') {
        if (preg_match('/^#([0-9a-fA-F]{3}|[0-9a-fA-F]{6}|[0-9a-fA-F]{8})$/', $value) !== 1) {
            return new WP_Error(
                'invalid_variable_value',
                sprintf(__('Color value must be a hex string (#RGB, #RRGGBB, or #RRGGBBAA). Got: %s', domain: 'wppilot'), $value),
                ['status' => 400],
            );
        }
        return null;
    }

    if ($type === 'size') {
        if (preg_match('/^(clamp|calc|min|max|var|env)\s*\(/i', $value) === 1) {
            $depth = 0;
            $len = strlen($value);
            for ($i = 0; $i < $len; $i++) {
                if ($value[$i] === '(') {
                    $depth++;
                } elseif ($value[$i] === ')') {
                    $depth--;
                    if ($depth < 0) {
                        return new WP_Error('invalid_variable_value', __('Unbalanced parentheses in size CSS expression.', domain: 'wppilot'), ['status' => 400]);
                    }
                }
            }
            if ($depth !== 0) {
                return new WP_Error('invalid_variable_value', __('Unbalanced parentheses in size CSS expression.', domain: 'wppilot'), ['status' => 400]);
            }
            return null;
        }

        if (preg_match('/^-?\d+(?:\.\d+)?(?:px|em|rem|vw|vh|vmin|vmax|ch|%|pt|pc|ex|fr)?$/i', $value) !== 1) {
            return new WP_Error(
                'invalid_variable_value',
                sprintf(__('Size value must be a CSS dimension (e.g. 24px, 1.5rem) or CSS expression. Got: %s', domain: 'wppilot'), $value),
                ['status' => 400],
            );
        }
    }

    return null;
}

function gv_internal_type(string $type, string $value): string
{
    if ($type === 'size' && preg_match('/^(clamp|calc|min|max|var|env)\s*\(/i', $value) === 1) {
        return array_search('size', array_reverse(gv_reverse_type_map(), true), true) ?: 'global-custom-size-variable';
    }

    return gv_type_map()[$type] ?? $type;
}

/**
 * @return array<string, mixed>
 */
function gv_serialize_entity(string $id, object $variable): array
{
    $reverse = gv_reverse_type_map();
    $internal_type = (string) $variable->type();
    $entry = [
        'id' => $id,
        'label' => $variable->label(),
        'type' => $reverse[$internal_type] ?? $internal_type,
        'value' => $variable->value(),
    ];
    if (method_exists($variable, 'is_deleted')) {
        $entry['deleted'] = (bool) $variable->is_deleted();
    }

    return $entry;
}

function gv_save_and_clear_cache(object $repo, object $collection): ?WP_Error
{
    $watermark = $repo->save($collection);
    if ($watermark === false) {
        return new WP_Error(
            'elementor_variables_save_failed',
            __('Failed to save Elementor global variables.', domain: 'wppilot'),
            ['status' => 500],
        );
    }

    if (class_exists('Elementor\\Plugin') && is_object(\Elementor\Plugin::$instance ?? null)) {
        $fm = \Elementor\Plugin::$instance->files_manager ?? null;
        if (is_object($fm) && method_exists($fm, 'clear_cache')) {
            $fm->clear_cache();
        }
    }

    return null;
}

/**
 * List Elementor 4 Global Variables.
 *
 * @param array<string, mixed> $input
 * @return array<string, mixed>|WP_Error
 */
function elementor_list_global_variables(array $input = [], ?object $repo_override = null): array|WP_Error
{
    $repo = gv_get_repository($repo_override);
    if ($repo instanceof WP_Error) {
        return $repo;
    }

    $include_deleted = ($input['include_deleted'] ?? false) === true;
    $collection = $repo->load();
    $serialized = $collection->serialize(true);
    $reverse = gv_reverse_type_map();
    $data = is_array($serialized['data'] ?? null) ? $serialized['data'] : [];

    $variables = [];
    foreach ($data as $id => $item) {
        if (!is_array($item)) {
            continue;
        }
        $is_deleted = ($item['deleted_at'] ?? null) !== null;
        if ($is_deleted && !$include_deleted) {
            continue;
        }
        $internal_type = (string) ($item['type'] ?? '');
        $row = [
            'id' => (string) $id,
            'label' => (string) ($item['label'] ?? ''),
            'type' => $reverse[$internal_type] ?? $internal_type,
            'value' => $item['value'] ?? '',
            'deleted' => $is_deleted,
        ];
        $variables[] = $row;
    }

    return [
        'count' => count($variables),
        'variables' => $variables,
    ];
}

/**
 * Create a new Elementor 4 Global Variable.
 *
 * @param array<string, mixed> $input
 * @return array<string, mixed>|WP_Error
 */
function elementor_create_global_variable(array $input, ?object $repo_override = null): array|WP_Error
{
    $repo = gv_get_repository($repo_override);
    if ($repo instanceof WP_Error) {
        return $repo;
    }

    $collection = $repo->load();
    $created = gv_apply_create($collection, $input);
    if ($created instanceof WP_Error) {
        return $created;
    }

    $save_err = gv_save_and_clear_cache($repo, $collection);
    if ($save_err instanceof WP_Error) {
        return $save_err;
    }

    return ['variable' => $created];
}

/**
 * Update an existing Elementor 4 Global Variable.
 *
 * @param array<string, mixed> $input
 * @return array<string, mixed>|WP_Error
 */
function elementor_update_global_variable(array $input, ?object $repo_override = null): array|WP_Error
{
    $repo = gv_get_repository($repo_override);
    if ($repo instanceof WP_Error) {
        return $repo;
    }

    $collection = $repo->load();
    $updated = gv_apply_update($collection, $input);
    if ($updated instanceof WP_Error) {
        return $updated;
    }

    $save_err = gv_save_and_clear_cache($repo, $collection);
    if ($save_err instanceof WP_Error) {
        return $save_err;
    }

    return ['variable' => $updated];
}

/**
 * Soft-delete an Elementor 4 Global Variable.
 *
 * @param array<string, mixed> $input
 * @return array<string, mixed>|WP_Error
 */
function elementor_delete_global_variable(array $input, ?object $repo_override = null): array|WP_Error
{
    $repo = gv_get_repository($repo_override);
    if ($repo instanceof WP_Error) {
        return $repo;
    }

    $collection = $repo->load();
    $deleted = gv_apply_delete($collection, $input);
    if ($deleted instanceof WP_Error) {
        return $deleted;
    }

    $save_err = gv_save_and_clear_cache($repo, $collection);
    if ($save_err instanceof WP_Error) {
        return $save_err;
    }

    return $deleted;
}

/**
 * Restore a soft-deleted Elementor 4 Global Variable.
 *
 * @param array<string, mixed> $input
 * @return array<string, mixed>|WP_Error
 */
function elementor_restore_global_variable(array $input, ?object $repo_override = null): array|WP_Error
{
    $repo = gv_get_repository($repo_override);
    if ($repo instanceof WP_Error) {
        return $repo;
    }

    $collection = $repo->load();
    $restored = gv_apply_restore($collection, $input);
    if ($restored instanceof WP_Error) {
        return $restored;
    }

    $save_err = gv_save_and_clear_cache($repo, $collection);
    if ($save_err instanceof WP_Error) {
        return $save_err;
    }

    return ['variable' => $restored];
}

/**
 * Batch create/update/delete/restore operations on Elementor 4 Global Variables.
 *
 * @param array<string, mixed> $input
 * @return array<string, mixed>|WP_Error
 */
function elementor_batch_global_variables(array $input, ?object $repo_override = null): array|WP_Error
{
    $repo = gv_get_repository($repo_override);
    if ($repo instanceof WP_Error) {
        return $repo;
    }

    $operations = is_array($input['operations'] ?? null) ? $input['operations'] : [];
    if ($operations === []) {
        return new WP_Error('invalid_batch', __('Parameter "operations" must be a non-empty array.', domain: 'wppilot'), ['status' => 400]);
    }

    $collection = $repo->load();
    $results = [];
    $succeeded = 0;
    $failed = 0;

    foreach ($operations as $index => $op) {
        if (!is_array($op)) {
            $failed++;
            $results[] = ['index' => $index, 'ok' => false, 'error' => 'Operation must be an object.'];
            continue;
        }
        $action = (string) ($op['action'] ?? '');
        $outcome = match ($action) {
            'create' => gv_apply_create($collection, $op),
            'update' => gv_apply_update($collection, $op),
            'delete' => gv_apply_delete($collection, $op),
            'restore' => gv_apply_restore($collection, $op),
            default => new WP_Error('invalid_batch_action', sprintf('Unsupported batch action "%s".', $action)),
        };

        if ($outcome instanceof WP_Error) {
            $failed++;
            $results[] = [
                'index' => $index,
                'action' => $action,
                'ok' => false,
                'error' => $outcome->get_error_message(),
            ];
        } else {
            $succeeded++;
            $results[] = [
                'index' => $index,
                'action' => $action,
                'ok' => true,
                'result' => $outcome,
            ];
        }
    }

    if ($succeeded > 0) {
        $save_err = gv_save_and_clear_cache($repo, $collection);
        if ($save_err instanceof WP_Error) {
            return $save_err;
        }
    }

    return [
        'succeeded' => $succeeded,
        'failed' => $failed,
        'results' => $results,
    ];
}

/**
 * @param array<string, mixed> $input
 * @return array<string, mixed>|WP_Error
 */
function gv_apply_create(object $collection, array $input): array|WP_Error
{
    $label = trim((string) ($input['label'] ?? ''));
    $type = trim((string) ($input['type'] ?? ''));
    $value = (string) ($input['value'] ?? '');

    if ($label === '' || $type === '' || $value === '') {
        return new WP_Error('missing_parameters', __('Parameters "label", "type", and "value" are required.', domain: 'wppilot'), ['status' => 400]);
    }
    if (!array_key_exists($type, gv_type_map())) {
        return new WP_Error('invalid_variable_type', sprintf(__('Invalid type "%s". Must be color, font, or size.', domain: 'wppilot'), $type), ['status' => 400]);
    }
    $val_err = gv_validate_value($type, $value);
    if ($val_err instanceof WP_Error) {
        return $val_err;
    }

    try {
        $collection->assert_limit_not_reached();
        $collection->assert_label_is_unique($label);
    } catch (\Throwable $e) {
        return new WP_Error('elementor_variable_conflict', $e->getMessage(), ['status' => 409]);
    }

    $id = $collection->next_id();
    $internal_type = gv_internal_type($type, $value);
    $payload = [
        'id' => $id,
        'type' => $internal_type,
        'label' => $label,
        'value' => $value,
        'order' => $collection->get_next_order(),
    ];

    $entity_class = EL_VARIABLE_ENTITY_CLASS;
    if (!class_exists($entity_class)) {
        return new WP_Error('elementor_variables_unavailable', __('Elementor Variable entity class is unavailable.', domain: 'wppilot'), ['status' => 400]);
    }

    $variable = $entity_class::create_new($payload);
    if (method_exists($variable, 'validate')) {
        try {
            $variable->validate();
        } catch (\Throwable $e) {
            return new WP_Error('invalid_variable_value', $e->getMessage(), ['status' => 400]);
        }
    }

    $collection->add_variable($variable);

    return gv_serialize_entity((string) $id, $variable);
}

/**
 * @param array<string, mixed> $input
 * @return array<string, mixed>|WP_Error
 */
function gv_apply_update(object $collection, array $input): array|WP_Error
{
    $variable_id = trim((string) ($input['variable_id'] ?? ''));
    if ($variable_id === '') {
        return new WP_Error('missing_variable_id', __('Parameter "variable_id" is required.', domain: 'wppilot'), ['status' => 400]);
    }

    $changes = [];
    if (array_key_exists('label', $input)) {
        $label = trim((string) $input['label']);
        if ($label === '') {
            return new WP_Error('invalid_variable_label', __('Parameter "label" cannot be empty.', domain: 'wppilot'), ['status' => 400]);
        }
        $changes['label'] = $label;
    }
    if (array_key_exists('value', $input)) {
        $value = (string) $input['value'];
        if ($value === '') {
            return new WP_Error('invalid_variable_value', __('Parameter "value" cannot be empty.', domain: 'wppilot'), ['status' => 400]);
        }
        $changes['value'] = $value;
    }
    if ($changes === []) {
        return new WP_Error('missing_changes', __('Pass at least one of "label" or "value" to update.', domain: 'wppilot'), ['status' => 400]);
    }

    try {
        $variable = $collection->find_or_fail($variable_id);
    } catch (\Throwable) {
        return new WP_Error('variable_not_found', sprintf(__('Variable "%s" not found.', domain: 'wppilot'), $variable_id), ['status' => 404]);
    }

    if (method_exists($variable, 'is_deleted') && $variable->is_deleted()) {
        return new WP_Error('variable_deleted', sprintf(__('Variable "%s" is deleted. Restore it first.', domain: 'wppilot'), $variable_id), ['status' => 409]);
    }

    if (array_key_exists('value', $changes)) {
        $public_type = gv_reverse_type_map()[(string) $variable->type()] ?? '';
        $val_err = gv_validate_value($public_type, (string) $changes['value']);
        if ($val_err instanceof WP_Error) {
            return $val_err;
        }
        if ($public_type === 'size') {
            $changes['type'] = gv_internal_type('size', (string) $changes['value']);
        }
    }

    try {
        $variable->apply_changes($changes);
    } catch (\Throwable $e) {
        return new WP_Error('invalid_variable_update', $e->getMessage(), ['status' => 400]);
    }

    return gv_serialize_entity($variable_id, $variable);
}

/**
 * @param array<string, mixed> $input
 * @return array<string, mixed>|WP_Error
 */
function gv_apply_delete(object $collection, array $input): array|WP_Error
{
    $variable_id = trim((string) ($input['variable_id'] ?? ''));
    if ($variable_id === '') {
        return new WP_Error('missing_variable_id', __('Parameter "variable_id" is required.', domain: 'wppilot'), ['status' => 400]);
    }

    try {
        $variable = $collection->find_or_fail($variable_id);
    } catch (\Throwable) {
        return new WP_Error('variable_not_found', sprintf(__('Variable "%s" not found.', domain: 'wppilot'), $variable_id), ['status' => 404]);
    }

    $variable->soft_delete();

    return ['variable_id' => $variable_id, 'deleted' => true];
}

/**
 * @param array<string, mixed> $input
 * @return array<string, mixed>|WP_Error
 */
function gv_apply_restore(object $collection, array $input): array|WP_Error
{
    $variable_id = trim((string) ($input['variable_id'] ?? ''));
    if ($variable_id === '') {
        return new WP_Error('missing_variable_id', __('Parameter "variable_id" is required.', domain: 'wppilot'), ['status' => 400]);
    }

    try {
        $variable = $collection->find_or_fail($variable_id);
    } catch (\Throwable) {
        return new WP_Error('variable_not_found', sprintf(__('Variable "%s" not found.', domain: 'wppilot'), $variable_id), ['status' => 404]);
    }

    $overrides = [];
    if (array_key_exists('label', $input) && trim((string) $input['label']) !== '') {
        $overrides['label'] = trim((string) $input['label']);
    }
    if (array_key_exists('value', $input) && (string) $input['value'] !== '') {
        $public_type = gv_reverse_type_map()[(string) $variable->type()] ?? '';
        $val_err = gv_validate_value($public_type, (string) $input['value']);
        if ($val_err instanceof WP_Error) {
            return $val_err;
        }
        $overrides['value'] = (string) $input['value'];
    }

    try {
        if (method_exists($variable, 'restore')) {
            $variable->restore($overrides);
        } else {
            $overrides['deleted_at'] = null;
            $variable->apply_changes($overrides);
        }
    } catch (\Throwable $e) {
        return new WP_Error('variable_restore_failed', $e->getMessage(), ['status' => 409]);
    }

    return gv_serialize_entity($variable_id, $variable);
}
