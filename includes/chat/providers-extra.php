<?php

// SPDX-FileCopyrightText: 2026 GoBuildWP <dev@gobuildwp.com>
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

/**
 * GoBuildWP Chat: local LLM runtimes (Ollama, LM Studio) and OpenAI-compatible
 * extra providers (DeepSeek, Moonshot, Z.ai), plus per-user last-model memory.
 */

if (!defined('ABSPATH')) {
    exit();
}

const WPPILOT_CHAT_LAST_MODEL_META = 'wppilot_chat_last_model';

const WPPILOT_CHAT_EXTRA_PROVIDER_KEYS_OPTION = 'wppilot_chat_extra_provider_keys';

const WPPILOT_CHAT_EXTRA_CACHE_TRANSIENT = 'wppilot_chat_extra_models_cache';

const WPPILOT_CHAT_LOCAL_PROBE_TIMEOUT = 2;

const WPPILOT_CHAT_EXTRA_CACHE_TTL = 60;

/**
 * Static registry of extra providers supported outside WordPress AI Client.
 *
 * @return array<string, array{
 *   id: string,
 *   name: string,
 *   local: bool,
 *   requires_key: bool,
 *   base_url: string,
 *   probe_path: string,
 *   chat_path: string,
 *   default_models: list<array{id: string, name: string, supports_image_input: bool}>
 * }>
 */
function wppilot_chat_extra_provider_definitions(): array
{
    return [
        'ollama' => [
            'id' => 'ollama',
            'name' => 'Ollama (Local)',
            'local' => true,
            'requires_key' => false,
            'base_url' => 'http://127.0.0.1:11434',
            'probe_path' => '/api/tags',
            'chat_path' => '/v1/chat/completions',
            'default_models' => [],
        ],
        'lmstudio' => [
            'id' => 'lmstudio',
            'name' => 'LM Studio (Local)',
            'local' => true,
            'requires_key' => false,
            'base_url' => 'http://127.0.0.1:1234',
            'probe_path' => '/v1/models',
            'chat_path' => '/v1/chat/completions',
            'default_models' => [],
        ],
        'deepseek' => [
            'id' => 'deepseek',
            'name' => 'DeepSeek',
            'local' => false,
            'requires_key' => true,
            'base_url' => 'https://api.deepseek.com/v1',
            'probe_path' => '/models',
            'chat_path' => '/chat/completions',
            'default_models' => [
                ['id' => 'deepseek-chat', 'name' => 'DeepSeek Chat', 'supports_image_input' => false],
                ['id' => 'deepseek-reasoner', 'name' => 'DeepSeek Reasoner', 'supports_image_input' => false],
            ],
        ],
        'moonshot' => [
            'id' => 'moonshot',
            'name' => 'Moonshot AI',
            'local' => false,
            'requires_key' => true,
            'base_url' => 'https://api.moonshot.ai/v1',
            'probe_path' => '/models',
            'chat_path' => '/chat/completions',
            'default_models' => [
                ['id' => 'kimi-latest', 'name' => 'Kimi Latest', 'supports_image_input' => true],
                ['id' => 'moonshot-v1-8k', 'name' => 'Moonshot v1 8K', 'supports_image_input' => false],
                ['id' => 'moonshot-v1-32k', 'name' => 'Moonshot v1 32K', 'supports_image_input' => false],
                ['id' => 'moonshot-v1-128k', 'name' => 'Moonshot v1 128K', 'supports_image_input' => false],
            ],
        ],
        'zai' => [
            'id' => 'zai',
            'name' => 'Z.ai',
            'local' => false,
            'requires_key' => true,
            'base_url' => 'https://api.z.ai/api/paas/v4',
            'probe_path' => '/models',
            'chat_path' => '/chat/completions',
            'default_models' => [
                ['id' => 'glm-4.5', 'name' => 'GLM-4.5', 'supports_image_input' => false],
                ['id' => 'glm-4.5-air', 'name' => 'GLM-4.5 Air', 'supports_image_input' => false],
                ['id' => 'glm-4-plus', 'name' => 'GLM-4 Plus', 'supports_image_input' => false],
            ],
        ],
    ];
}

function wppilot_chat_is_extra_provider(string $provider_id): bool
{
    $defs = wppilot_chat_extra_provider_definitions();

    return isset($defs[$provider_id]);
}

/**
 * Retrieve the stored API key for a remote extra provider (server-side only).
 */
function wppilot_chat_get_provider_api_key(string $provider_id): string
{
    $defs = wppilot_chat_extra_provider_definitions();
    if (!isset($defs[$provider_id]) || !$defs[$provider_id]['requires_key']) {
        return '';
    }

    $const_name = 'WPPILOT_' . strtoupper($provider_id) . '_API_KEY';
    if (defined($const_name) && is_string(constant($const_name)) && trim((string) constant($const_name)) !== '') {
        return trim((string) constant($const_name));
    }

    /** @var mixed $stored */
    $stored = get_option(WPPILOT_CHAT_EXTRA_PROVIDER_KEYS_OPTION, []);
    if (!is_array($stored)) {
        return '';
    }

    $raw = $stored[$provider_id] ?? '';

    return is_string($raw) ? trim($raw) : '';
}

/**
 * Save or clear an API key for a remote extra provider.
 */
function wppilot_chat_save_provider_api_key(string $provider_id, string $api_key): bool|WP_Error
{
    $defs = wppilot_chat_extra_provider_definitions();
    if (!isset($defs[$provider_id]) || !$defs[$provider_id]['requires_key']) {
        return new WP_Error(
            'wppilot_chat_unknown_provider',
            __('This provider does not accept an API key.', domain: 'wppilot'),
            ['status' => 400],
        );
    }

    $clean = trim(sanitize_text_field($api_key));

    /** @var mixed $stored */
    $stored = get_option(WPPILOT_CHAT_EXTRA_PROVIDER_KEYS_OPTION, []);
    $keys = is_array($stored) ? $stored : [];

    if ($clean === '') {
        unset($keys[$provider_id]);
    } else {
        $keys[$provider_id] = $clean;
    }

    update_option(WPPILOT_CHAT_EXTRA_PROVIDER_KEYS_OPTION, $keys, autoload: false);
    wppilot_chat_clear_extra_provider_cache();

    return true;
}

/**
 * Mask an API key for display in UI/REST payloads so the secret never leaks.
 */
function wppilot_chat_mask_api_key(string $api_key): string
{
    $trimmed = trim($api_key);
    if ($trimmed === '') {
        return '';
    }

    $len = strlen($trimmed);
    if ($len <= 8) {
        return str_repeat('•', max(4, $len));
    }

    return substr($trimmed, 0, 3) . '••••' . substr($trimmed, -4);
}

/**
 * Resolve the base URL for an extra provider. Local endpoints are restricted to
 * loopback hosts so a filter cannot redirect local probes to arbitrary URLs.
 */
function wppilot_chat_extra_provider_base_url(string $provider_id): string
{
    $defs = wppilot_chat_extra_provider_definitions();
    if (!isset($defs[$provider_id])) {
        return '';
    }

    $default = $defs[$provider_id]['base_url'];
    if (!$defs[$provider_id]['local']) {
        return $default;
    }

    $filter_name = $provider_id === 'ollama' ? 'wppilot_chat_ollama_endpoint' : 'wppilot_chat_lmstudio_endpoint';
    /** @var mixed $filtered */
    $filtered = apply_filters($filter_name, $default);
    if (!is_string($filtered)) {
        return $default;
    }

    $candidate = rtrim(trim($filtered), '/');
    $parts = wp_parse_url($candidate);
    if (!is_array($parts)) {
        return $default;
    }

    $scheme = strtolower((string) ($parts['scheme'] ?? ''));
    $host = strtolower(trim((string) ($parts['host'] ?? ''), '[]'));
    if (!in_array($scheme, ['http', 'https'], true)) {
        return $default;
    }
    if (!in_array($host, ['127.0.0.1', 'localhost', '::1'], true)) {
        return $default;
    }

    return $candidate;
}

/**
 * Guess whether a local model identifier supports vision input.
 */
function wppilot_chat_model_supports_vision_by_name(string $model_id): bool
{
    $lower = strtolower($model_id);
    foreach (['vision', 'llava', 'bakllava', 'moondream', 'minicpm-v', 'pixtral', 'qwen2-vl', 'qwen2.5vl', 'qwen2.5-vl', 'gemma3', 'kimi-latest'] as $needle) {
        if (str_contains($lower, $needle)) {
            return true;
        }
    }

    return false;
}

/**
 * Parse Ollama's GET /api/tags JSON body into Chat model rows.
 *
 * @param array<string, mixed> $data
 * @return list<array{id: string, name: string, supports_image_input: bool}>
 */
function wppilot_chat_parse_ollama_tags(array $data): array
{
    $items = is_array($data['models'] ?? null) ? $data['models'] : [];
    $models = [];
    $seen = [];

    foreach ($items as $item) {
        if (!is_array($item)) {
            continue;
        }
        $id = is_string($item['name'] ?? null)
            ? trim($item['name'])
            : (is_string($item['model'] ?? null) ? trim($item['model']) : '');
        if ($id === '' || isset($seen[$id])) {
            continue;
        }
        $seen[$id] = true;
        $models[] = [
            'id' => $id,
            'name' => $id,
            'supports_image_input' => wppilot_chat_model_supports_vision_by_name($id),
        ];
    }

    return $models;
}

/**
 * Parse OpenAI-compatible GET /v1/models JSON body into Chat model rows.
 *
 * @param array<string, mixed> $data
 * @return list<array{id: string, name: string, supports_image_input: bool}>
 */
function wppilot_chat_parse_openai_models(array $data): array
{
    $items = is_array($data['data'] ?? null) ? $data['data'] : [];
    $models = [];
    $seen = [];

    foreach ($items as $item) {
        if (!is_array($item)) {
            continue;
        }
        $id = is_string($item['id'] ?? null) ? trim($item['id']) : '';
        if ($id === '' || isset($seen[$id])) {
            continue;
        }
        $seen[$id] = true;
        $models[] = [
            'id' => $id,
            'name' => $id,
            'supports_image_input' => wppilot_chat_model_supports_vision_by_name($id),
        ];
    }

    return $models;
}

/**
 * Probe a local LLM runtime (Ollama or LM Studio) on demand with a short timeout.
 *
 * @param callable|null $http_get Optional HTTP GET double `fn(string $url, array $args): array|WP_Error` for tests.
 * @return array{online: bool, models: list<array{id: string, name: string, supports_image_input: bool}>, error: string}
 */
function wppilot_chat_probe_local_runtime(string $provider_id, ?callable $http_get = null): array
{
    $defs = wppilot_chat_extra_provider_definitions();
    if (!isset($defs[$provider_id]) || !$defs[$provider_id]['local']) {
        return ['online' => false, 'models' => [], 'error' => 'Unknown local runtime.'];
    }

    $base_url = wppilot_chat_extra_provider_base_url($provider_id);
    $url = $base_url . $defs[$provider_id]['probe_path'];
    $args = [
        'timeout' => WPPILOT_CHAT_LOCAL_PROBE_TIMEOUT,
        'redirection' => 0,
        'headers' => ['Accept' => 'application/json'],
    ];

    if ($http_get !== null) {
        $response = $http_get($url, $args);
    } elseif (function_exists('wp_remote_get')) {
        // Hardcoded loopback runtime probe (127.0.0.1); wp_safe_remote_get rejects loopback by design.
        $response = wp_remote_get($url, $args);
    } else {
        return ['online' => false, 'models' => [], 'error' => 'HTTP client unavailable.'];
    }

    if (is_wp_error($response)) {
        return ['online' => false, 'models' => [], 'error' => $response->get_error_message()];
    }

    $code = function_exists('wp_remote_retrieve_response_code')
        ? (int) wp_remote_retrieve_response_code($response)
        : (int) ($response['response']['code'] ?? 0);
    $body = function_exists('wp_remote_retrieve_body')
        ? (string) wp_remote_retrieve_body($response)
        : (string) ($response['body'] ?? '');

    if ($code < 200 || $code >= 300 || trim($body) === '') {
        return ['online' => false, 'models' => [], 'error' => sprintf('HTTP %d', $code)];
    }

    /** @var mixed $decoded */
    $decoded = json_decode($body, true);
    if (!is_array($decoded)) {
        return ['online' => false, 'models' => [], 'error' => 'Invalid JSON response.'];
    }

    $models = $provider_id === 'ollama'
        ? wppilot_chat_parse_ollama_tags($decoded)
        : wppilot_chat_parse_openai_models($decoded);

    return [
        'online' => true,
        'models' => $models,
        'error' => '',
    ];
}

function wppilot_chat_clear_extra_provider_cache(): void
{
    if (function_exists('delete_transient')) {
        delete_transient(WPPILOT_CHAT_EXTRA_CACHE_TRANSIENT);
    }
}

/**
 * Discover all extra providers (local Ollama & LM Studio on-demand + DeepSeek, Moonshot, Z.ai).
 *
 * API keys are NEVER included in the returned array (only `configured` and `masked_key`).
 *
 * @param callable|null $http_get Optional HTTP GET double for unit testing local probes.
 * @return list<array{
 *   id: string,
 *   name: string,
 *   configured: bool,
 *   local: bool,
 *   requires_key: bool,
 *   masked_key: string,
 *   models: list<array{id: string, name: string, supports_image_input: bool}>
 * }>
 */
function wppilot_chat_list_extra_providers(bool $force_refresh = false, ?callable $http_get = null): array
{
    if ($force_refresh) {
        wppilot_chat_clear_extra_provider_cache();
    }

    $cached_local = null;
    if (!$force_refresh && $http_get === null && function_exists('get_transient')) {
        /** @var mixed $stored_cache */
        $stored_cache = get_transient(WPPILOT_CHAT_EXTRA_CACHE_TRANSIENT);
        if (is_array($stored_cache)) {
            $cached_local = $stored_cache;
        }
    }

    $local_results = [];
    $providers = [];

    foreach (wppilot_chat_extra_provider_definitions() as $provider_id => $def) {
        if ($def['local']) {
            if (is_array($cached_local[$provider_id] ?? null)) {
                $probe = $cached_local[$provider_id];
            } else {
                $probe = wppilot_chat_probe_local_runtime($provider_id, $http_get);
            }
            $local_results[$provider_id] = $probe;
            $models = is_array($probe['models'] ?? null) ? $probe['models'] : [];
            $online = ($probe['online'] ?? false) === true;

            $providers[] = [
                'id' => $provider_id,
                'name' => $def['name'],
                'configured' => $online && $models !== [],
                'local' => true,
                'requires_key' => false,
                'masked_key' => '',
                'models' => $models,
            ];
            continue;
        }

        $api_key = wppilot_chat_get_provider_api_key($provider_id);
        $configured = $api_key !== '';
        $providers[] = [
            'id' => $provider_id,
            'name' => $def['name'],
            'configured' => $configured,
            'local' => false,
            'requires_key' => true,
            'masked_key' => $configured ? wppilot_chat_mask_api_key($api_key) : '',
            'models' => $configured ? $def['default_models'] : [],
        ];
    }

    if ($cached_local === null && $http_get === null && function_exists('set_transient')) {
        set_transient(WPPILOT_CHAT_EXTRA_CACHE_TRANSIENT, $local_results, WPPILOT_CHAT_EXTRA_CACHE_TTL);
    }

    return $providers;
}

/**
 * Read the user's last selected provider & model from user meta.
 *
 * @return array{provider: string, model: string}
 */
function wppilot_chat_get_user_last_model(int $user_id = 0): array
{
    if ($user_id <= 0 && function_exists('get_current_user_id')) {
        $user_id = get_current_user_id();
    }
    if ($user_id <= 0 || !function_exists('get_user_meta')) {
        return ['provider' => '', 'model' => ''];
    }

    /** @var mixed $stored */
    $stored = get_user_meta($user_id, WPPILOT_CHAT_LAST_MODEL_META, true);
    if (!is_array($stored)) {
        return ['provider' => '', 'model' => ''];
    }

    return [
        'provider' => is_string($stored['provider'] ?? null) ? sanitize_key($stored['provider']) : '',
        'model' => is_string($stored['model'] ?? null) ? sanitize_text_field($stored['model']) : '',
    ];
}

/**
 * Persist the user's last selected provider & model in user meta (`wppilot_chat_last_model`).
 */
function wppilot_chat_save_user_last_model(int $user_id, string $provider, string $model): bool
{
    if ($user_id <= 0 || !function_exists('update_user_meta')) {
        return false;
    }

    $clean_provider = sanitize_key($provider);
    $clean_model = sanitize_text_field($model);
    if ($clean_provider === '' || $clean_model === '') {
        return false;
    }

    return (bool) update_user_meta($user_id, WPPILOT_CHAT_LAST_MODEL_META, [
        'provider' => $clean_provider,
        'model' => $clean_model,
    ]);
}

/**
 * Resolve the effective default provider/model, preferring the user's saved last selection
 * when it is still present and configured in the catalog.
 *
 * @param list<array{id: string, configured: bool, models: list<array{id: string}>}> $providers
 * @return array{provider: string, model: string}
 */
function wppilot_chat_resolve_default_model(array $providers, int $user_id = 0): array
{
    $last = wppilot_chat_get_user_last_model($user_id);
    if ($last['provider'] !== '' && $last['model'] !== '') {
        foreach ($providers as $provider_entry) {
            if (($provider_entry['id'] ?? '') !== $last['provider'] || empty($provider_entry['configured'])) {
                continue;
            }
            foreach ($provider_entry['models'] ?? [] as $model_entry) {
                if (($model_entry['id'] ?? '') === $last['model']) {
                    return $last;
                }
            }
        }
    }

    foreach ($providers as $provider_entry) {
        if (empty($provider_entry['configured']) || empty($provider_entry['models'])) {
            continue;
        }
        $first = $provider_entry['models'][0]['id'] ?? '';
        if ($first !== '') {
            return [
                'provider' => (string) $provider_entry['id'],
                'model' => (string) $first,
            ];
        }
    }

    return ['provider' => '', 'model' => ''];
}

/**
 * Run one model step against an OpenAI-compatible extra provider
 * (Ollama, LM Studio, DeepSeek, Moonshot, Z.ai).
 *
 * @param array<string, mixed> $session
 * @param list<array<string, mixed>> $tools
 * @param callable|null $http_post Optional HTTP POST double for tests.
 * @return array{content: string, complete: bool, tool_calls: list<array<string, mixed>>}|WP_Error
 */
function wppilot_chat_generate_extra_provider_step(
    array $session,
    array $tools,
    ?callable $http_post = null,
): array|WP_Error {
    if (function_exists('wppilot_chat_usage_allows') && function_exists('get_current_user_id')) {
        $allowed = wppilot_chat_usage_allows(get_current_user_id());
        if ($allowed instanceof WP_Error) {
            return $allowed;
        }
    }

    $provider_id = is_string($session['provider'] ?? null) ? sanitize_key($session['provider']) : '';
    $model_id = is_string($session['model'] ?? null) ? sanitize_text_field($session['model']) : '';
    $defs = wppilot_chat_extra_provider_definitions();

    if (!isset($defs[$provider_id]) || $model_id === '') {
        return new WP_Error(
            'wppilot_chat_invalid_model',
            __('Select a valid provider and model.', domain: 'wppilot'),
            ['status' => 400],
        );
    }

    $def = $defs[$provider_id];
    $api_key = '';
    if ($def['requires_key']) {
        $api_key = wppilot_chat_get_provider_api_key($provider_id);
        if ($api_key === '') {
            return new WP_Error(
                'wppilot_chat_provider_unconfigured',
                sprintf(
                    /* translators: %s: provider display name */
                    __('%s API key is not configured.', domain: 'wppilot'),
                    $def['name'],
                ),
                ['status' => 400],
            );
        }
    }

    $endpoint = wppilot_chat_extra_provider_base_url($provider_id) . $def['chat_path'];
    $payload = wppilot_chat_build_openai_payload($session, $model_id, $tools);

    $headers = [
        'Content-Type' => 'application/json',
        'Accept' => 'application/json',
    ];
    if ($api_key !== '') {
        $headers['Authorization'] = 'Bearer ' . $api_key;
    }

    $body_json = wp_json_encode($payload);
    if (!is_string($body_json)) {
        return new WP_Error('wppilot_chat_encode_failed', __('Failed to encode chat payload.', domain: 'wppilot'), ['status' => 500]);
    }

    $request_args = [
        'timeout' => $def['local'] ? 60 : 45,
        'headers' => $headers,
        'body' => $body_json,
    ];

    if ($http_post !== null) {
        $response = $http_post($endpoint, $request_args);
    } elseif ($def['local'] && function_exists('wp_remote_post')) {
        $response = wp_remote_post($endpoint, $request_args);
    } elseif (function_exists('wp_safe_remote_post')) {
        $response = wp_safe_remote_post($endpoint, $request_args);
    } else {
        return new WP_Error('wppilot_chat_http_unavailable', __('HTTP client unavailable.', domain: 'wppilot'), ['status' => 500]);
    }

    if (is_wp_error($response)) {
        return $response;
    }

    $code = function_exists('wp_remote_retrieve_response_code')
        ? (int) wp_remote_retrieve_response_code($response)
        : (int) ($response['response']['code'] ?? 0);
    $raw_body = function_exists('wp_remote_retrieve_body')
        ? (string) wp_remote_retrieve_body($response)
        : (string) ($response['body'] ?? '');

    /** @var mixed $decoded */
    $decoded = json_decode($raw_body, true);
    if ($code < 200 || $code >= 300 || !is_array($decoded)) {
        $err_msg = is_array($decoded) && is_string($decoded['error']['message'] ?? null)
            ? $decoded['error']['message']
            : sprintf(__('Provider returned HTTP %d.', domain: 'wppilot'), $code);

        return new WP_Error('wppilot_chat_provider_error', $err_msg, ['status' => $code >= 400 ? $code : 502]);
    }

    if (
        function_exists('wppilot_chat_record_usage')
        && function_exists('get_current_user_id')
        && is_array($decoded['usage'] ?? null)
    ) {
        $prompt_tokens = max(0, (int) ($decoded['usage']['prompt_tokens'] ?? 0));
        $completion_tokens = max(0, (int) ($decoded['usage']['completion_tokens'] ?? 0));
        if ($prompt_tokens + $completion_tokens > 0) {
            wppilot_chat_record_usage(get_current_user_id(), $prompt_tokens, $completion_tokens);
        }
    }

    return wppilot_chat_parse_openai_response($decoded);
}

/**
 * Build OpenAI-compatible request body from a Chat session.
 *
 * @param array<string, mixed> $session
 * @param list<array<string, mixed>> $tools
 * @return array<string, mixed>
 */
function wppilot_chat_build_openai_payload(array $session, string $model_id, array $tools): array
{
    unset($tools);
    $system_text = function_exists('wppilot_chat_system_instruction')
        ? wppilot_chat_system_instruction()
        : 'You are GoBuildWP Chat inside WordPress admin.';

    if (is_array($session['editor_context'] ?? null)) {
        $ctx = $session['editor_context'];
        $post_id = (int) ($ctx['post_id'] ?? 0);
        $builder = is_string($ctx['builder'] ?? null) ? $ctx['builder'] : '';
        if ($post_id > 0 || $builder !== '') {
            $system_text .= sprintf(
                "\nActive editor context: builder=%s, post_id=%d.",
                $builder !== '' ? $builder : 'unknown',
                $post_id,
            );
        }
    }

    $messages = [['role' => 'system', 'content' => $system_text]];
    $supports_vision = wppilot_chat_model_supports_vision_by_name($model_id);

    $events = [];
    foreach (is_array($session['messages'] ?? null) ? $session['messages'] : [] as $msg) {
        if (!is_array($msg)) {
            continue;
        }
        $role = is_string($msg['role'] ?? null) ? $msg['role'] : '';
        if ($role !== 'user' && $role !== 'assistant') {
            continue;
        }
        $text = function_exists('wppilot_chat_message_model_content')
            ? wppilot_chat_message_model_content($msg)
            : (string) ($msg['content'] ?? '');
        $attachments = function_exists('wppilot_chat_message_attachments')
            ? wppilot_chat_message_attachments($msg)
            : [];

        if ($text === '' && $attachments === []) {
            continue;
        }

        if ($role === 'user' && $attachments !== [] && $supports_vision) {
            $parts = [];
            if ($text !== '') {
                $parts[] = ['type' => 'text', 'text' => $text];
            }
            foreach ($attachments as $att) {
                $parts[] = ['type' => 'image_url', 'image_url' => ['url' => $att['data']]];
            }
            $content_value = $parts;
        } elseif ($role === 'user' && $attachments !== [] && function_exists('wppilot_chat_describe_attachments_for_text_model')) {
            $fallback_desc = wppilot_chat_describe_attachments_for_text_model($attachments);
            $content_value = trim($text . "\n\n" . $fallback_desc);
        } else {
            $content_value = $text;
        }

        $events[] = [
            'created_at' => (int) ($msg['created_at'] ?? 0),
            'order' => $role === 'assistant' ? 1 : 0,
            'message' => ['role' => $role, 'content' => $content_value],
        ];
    }

    foreach (is_array($session['tool_calls'] ?? null) ? $session['tool_calls'] : [] as $tc) {
        if (!is_array($tc)) {
            continue;
        }
        $call_id = is_string($tc['id'] ?? null) ? $tc['id'] : '';
        $ability = is_string($tc['ability'] ?? null) ? $tc['ability'] : '';
        if ($call_id === '' || $ability === '') {
            continue;
        }
        $fn_name = is_string($tc['function_name'] ?? null) ? $tc['function_name'] : $ability;
        $fn_args = is_array($tc['model_arguments'] ?? null) ? $tc['model_arguments'] : [];
        $args_json = wp_json_encode($fn_args !== [] ? $fn_args : new stdClass());
        $events[] = [
            'created_at' => (int) ($tc['created_at'] ?? 0),
            'order' => 2,
            'message' => [
                'role' => 'assistant',
                'content' => null,
                'tool_calls' => [
                    [
                        'id' => $call_id,
                        'type' => 'function',
                        'function' => [
                            'name' => $fn_name,
                            'arguments' => is_string($args_json) ? $args_json : '{}',
                        ],
                    ],
                ],
            ],
        ];

        $status = is_string($tc['status'] ?? null) ? $tc['status'] : '';
        if (in_array($status, ['succeeded', 'failed', 'denied'], true)) {
            $result_payload = $status === 'succeeded'
                ? ($tc['result'] ?? null)
                : ['error' => is_string($tc['error'] ?? null) && $tc['error'] !== '' ? $tc['error'] : 'Tool failed.'];
            $result_json = wp_json_encode($result_payload);
            $events[] = [
                'created_at' => (int) ($tc['updated_at'] ?? $tc['created_at'] ?? 0),
                'order' => 3,
                'message' => [
                    'role' => 'tool',
                    'tool_call_id' => $call_id,
                    'content' => is_string($result_json) ? $result_json : '{}',
                ],
            ];
        }
    }

    usort($events, static function (array $a, array $b): int {
        $cmp = (int) $a['created_at'] <=> (int) $b['created_at'];

        return $cmp !== 0 ? $cmp : ((int) $a['order'] <=> (int) $b['order']);
    });

    foreach ($events as $event) {
        $messages[] = $event['message'];
    }

    $openai_tools = [];
    if (function_exists('wppilot_chat_meta_tool_specs')) {
        foreach (wppilot_chat_meta_tool_specs() as $spec) {
            $openai_tools[] = [
                'type' => 'function',
                'function' => [
                    'name' => $spec['name'],
                    'description' => $spec['description'],
                    'parameters' => $spec['schema'],
                ],
            ];
        }
    }
    if (function_exists('wppilot_chat_builtin_tool_specs')) {
        foreach (wppilot_chat_builtin_tool_specs() as $spec) {
            $openai_tools[] = [
                'type' => 'function',
                'function' => [
                    'name' => $spec['name'],
                    'description' => $spec['description'],
                    'parameters' => $spec['schema'],
                ],
            ];
        }
    }

    $payload = [
        'model' => $model_id,
        'messages' => $messages,
    ];
    if ($openai_tools !== []) {
        $payload['tools'] = $openai_tools;
    }

    return $payload;
}

/**
 * Parse an OpenAI-compatible chat completion JSON response into Chat's step shape.
 *
 * @param array<string, mixed> $decoded
 * @return array{content: string, complete: bool, tool_calls: list<array<string, mixed>>}|WP_Error
 */
function wppilot_chat_parse_openai_response(array $decoded): array|WP_Error
{
    $choices = is_array($decoded['choices'] ?? null) ? $decoded['choices'] : [];
    $first = is_array($choices[0] ?? null) ? $choices[0] : null;
    $message = is_array($first['message'] ?? null) ? $first['message'] : null;
    if ($message === null) {
        return new WP_Error(
            'wppilot_chat_bad_model_response',
            __('The provider response did not include a message.', domain: 'wppilot'),
            ['status' => 502],
        );
    }

    $content = is_string($message['content'] ?? null) ? trim($message['content']) : '';
    $raw_calls = is_array($message['tool_calls'] ?? null) ? $message['tool_calls'] : [];
    $tool_calls = [];

    foreach ($raw_calls as $raw_call) {
        if (!is_array($raw_call)) {
            continue;
        }
        $fn = is_array($raw_call['function'] ?? null) ? $raw_call['function'] : [];
        $fn_name = is_string($fn['name'] ?? null) ? $fn['name'] : '';
        if ($fn_name === '') {
            continue;
        }
        $raw_args = $fn['arguments'] ?? [];
        if (is_string($raw_args)) {
            /** @var mixed $parsed_args */
            $parsed_args = json_decode($raw_args, true);
            $args = is_array($parsed_args) ? $parsed_args : [];
        } elseif (is_array($raw_args)) {
            $args = $raw_args;
        } else {
            $args = [];
        }

        $call_id = is_string($raw_call['id'] ?? null) && $raw_call['id'] !== ''
            ? $raw_call['id']
            : wp_generate_uuid4();

        $tool_calls[] = [
            'id' => $call_id,
            'name' => function_exists('wppilot_chat_function_name_to_ability')
                ? wppilot_chat_function_name_to_ability($fn_name)
                : $fn_name,
            'function_name' => $fn_name,
            'arguments' => $args,
        ];
    }

    if ($content === '' && $tool_calls === []) {
        return new WP_Error(
            'wppilot_chat_empty_model_response',
            __('The model returned no text or tool calls.', domain: 'wppilot'),
            ['status' => 500],
        );
    }

    return [
        'content' => $content,
        'complete' => $tool_calls === [],
        'tool_calls' => $tool_calls,
    ];
}
