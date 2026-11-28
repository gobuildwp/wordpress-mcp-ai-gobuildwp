<?php

// SPDX-FileCopyrightText: 2026 GoBuildWP <dev@gobuildwp.com>
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

/**
 * Ability: Create a temporary header-authenticated upload endpoint.
 */

if (!defined('ABSPATH')) {
    exit();
}

wp_register_ability('wppilot/create-upload-link', [
    'label' => __('Create Upload Link', domain: 'wppilot'),
    'description' => __(
        'Creates a temporary upload endpoint and header-only bearer token that external tools can use to upload one file into the WordPress filesystem. Use this instead of wppilot/write-file for ZIPs, plugins, themes, media, binary files, base64-encoded payloads, or any large upload. The endpoint accepts raw PUT/POST bodies and multipart/form-data with a field named "file".',
        domain: 'wppilot',
    ),
    'category' => 'filesystem',
    'input_schema' => [
        'type' => 'object',
        'properties' => [
            'path' => [
                'type' => 'string',
                'description' => 'Destination file path. Relative paths are resolved from the WordPress root (ABSPATH).',
                'minLength' => 1,
            ],
            'expires_in' => [
                'type' => 'integer',
                'description' => 'Seconds before the upload token expires. Minimum 30, maximum 3600.',
                'default' => 900,
                'minimum' => 30,
                'maximum' => 3600,
            ],
            'max_bytes' => [
                'type' => 'integer',
                'description' => 'Maximum number of bytes accepted by this upload endpoint. Default is 536870912 (512 MiB).',
                'default' => 536_870_912,
                'minimum' => 1,
            ],
            'overwrite' => [
                'type' => 'boolean',
                'description' => 'Whether the upload may replace an existing destination file.',
                'default' => false,
            ],
            'create_directories' => [
                'type' => 'boolean',
                'description' => 'Whether to create parent directories if they do not exist.',
                'default' => true,
            ],
        ],
        'required' => ['path'],
        'additionalProperties' => false,
    ],
    'output_schema' => [
        'type' => 'object',
        'properties' => [
            'upload_url' => [
                'type' => 'string',
                'description' => 'Temporary upload endpoint URL. Send upload_token in token_header; the token is not included in the URL.',
            ],
            'upload_token' => [
                'type' => 'string',
                'description' => 'Temporary bearer token. Send as the token_header value.',
            ],
            'token_header' => ['type' => 'string', 'description' => 'HTTP header that must carry upload_token.'],
            'method' => ['type' => 'string', 'description' => 'Recommended HTTP method.'],
            'path' => ['type' => 'string', 'description' => 'Absolute destination path.'],
            'expires_at' => ['type' => 'integer', 'description' => 'Unix timestamp when the upload token expires.'],
            'max_bytes' => ['type' => 'integer', 'description' => 'Maximum upload size accepted by the endpoint.'],
            'overwrite' => ['type' => 'boolean', 'description' => 'Whether existing files may be replaced.'],
            'curl_examples' => [
                'type' => 'array',
                'description' => 'Example curl commands. Replace /path/to/local-file with the local file to upload.',
                'items' => ['type' => 'string'],
            ],
        ],
    ],
    'execute_callback' => 'wppilot_create_upload_link',
    'permission_callback' => 'wppilot_permission_callback',
    'meta' => [
        'show_in_rest' => true,
        'mcp' => ['public' => true],
        'annotations' => [
            'instructions' => implode("\n", [
                'Use this instead of wppilot/write-file for ZIPs, plugins, themes, media, binary files, base64-encoded payloads, or any large upload.',
                'Recommended curl form: curl -X PUT -H "$token_header: $upload_token" --data-binary @/path/to/local-file "$upload_url"',
                'Multipart form is also accepted: curl -H "$token_header: $upload_token" -F file=@/path/to/local-file "$upload_url"',
                'PHP files (*.php, and *.phtml, *.phar, *.php7 or any other extension a server may run as PHP) and PHP execution control files can ONLY be uploaded to wp-content/wppilot-sandbox/.',
                'Other non-PHP uploads outside the sandbox are intentional; the sandbox is not security isolation for all filesystem writes.',
            ]),
            'readonly' => false,
            'destructive' => false,
            'idempotent' => false,
        ],
    ],
]);

/**
 * Create a temporary upload endpoint.
 *
 * @param array $input Input with destination path and optional limits.
 * @return array|WP_Error
 */
function wppilot_create_upload_link($input)
{
    $resolved = wppilot_resolve_path(path: (string) $input['path'], must_exist: false);
    if (is_wp_error($resolved)) {
        return $resolved;
    }

    $sandbox_error = wppilot_check_php_execution_sandbox($resolved);
    if (is_wp_error($sandbox_error)) {
        return $sandbox_error;
    }

    $expires_in = max(30, min(3_600, (int) ($input['expires_in'] ?? 900)));
    $max_bytes = max(1, (int) ($input['max_bytes'] ?? 536_870_912));
    $expires_at = time() + $expires_in;
    $overwrite = ($input['overwrite'] ?? false) === true;
    $create_directories = ($input['create_directories'] ?? true) !== false;

    $payload = [
        'path' => $resolved,
        'expires_at' => $expires_at,
        'max_bytes' => $max_bytes,
        'overwrite' => $overwrite,
        'create_directories' => $create_directories,
        // Who made the link, on which site, and which link it is: the upload re-checks that this
        // person may still manage GoBuildWP here, and a used link cannot be replayed.
        'user_id' => get_current_user_id(),
        'blog_id' => get_current_blog_id(),
        'link_id' => wp_generate_uuid4(),
    ];
    $token = wppilot_sign_upload_payload($payload);
    if (is_wp_error($token)) {
        return $token;
    }

    $upload_url = rest_url('wppilot/v1/upload');
    $token_header = 'X-WPPilot-Upload-Token';

    return [
        'upload_url' => $upload_url,
        'upload_token' => $token,
        'token_header' => $token_header,
        'method' => 'PUT',
        'path' => $resolved,
        'expires_at' => $expires_at,
        'max_bytes' => $max_bytes,
        'overwrite' => $overwrite,
        'curl_examples' => [
            sprintf(
                'curl -X PUT -H "%s: $upload_token" --data-binary @/path/to/local-file %s',
                $token_header,
                escapeshellarg($upload_url),
            ),
            sprintf(
                'curl -H "%s: $upload_token" -F file=@/path/to/local-file %s',
                $token_header,
                escapeshellarg($upload_url),
            ),
        ],
    ];
}
