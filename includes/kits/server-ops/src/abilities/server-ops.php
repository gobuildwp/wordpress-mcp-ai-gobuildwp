<?php

// SPDX-FileCopyrightText: 2026 GoBuildWP <dev@gobuildwp.com>
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace WPPilot\Kits\ServerOps;

use WP_Error;
use WPPilot\Kits\Runtime;

if (!defined('ABSPATH')) {
    exit();
}

wp_register_ability('wppilot/search-access-log', [
    'label' => __('Search Access Log', domain: 'wppilot'),
    'description' => __(
        'Read-only search over readable plain and .gz web server access logs inside explicit safe candidate directories (wp-content/logs, /var/log/nginx, /var/log/apache2, /var/log/httpd, /usr/local/lsws/logs, filterable via wppilot_kit_server_ops_log_paths). Filters by substring, client IP, HTTP method, status code (or 4xx/5xx), path, and time window. Strips query strings unless include_query_string=true. Developer profile only.',
        domain: 'wppilot',
    ),
    'category' => 'server-ops',
    'input_schema' => [
        'type' => 'object',
        'default' => [],
        'properties' => [
            'file' => ['type' => 'string', 'description' => 'Optional specific log file path inside one of the allowed candidate directories.'],
            'query' => ['type' => 'string', 'maxLength' => 200, 'description' => 'Case-insensitive substring to match in the log line.'],
            'ip' => ['type' => 'string', 'maxLength' => 64, 'description' => 'Client IP address or prefix to match.'],
            'method' => ['type' => 'string', 'enum' => ['GET', 'POST', 'HEAD', 'PUT', 'DELETE', 'PATCH', 'OPTIONS']],
            'status' => ['type' => ['integer', 'string'], 'description' => 'Exact HTTP status (e.g. 404, 500) or class (4xx, 5xx).'],
            'path' => ['type' => 'string', 'maxLength' => 300, 'description' => 'Substring to match in the request path.'],
            'since' => ['type' => 'string', 'description' => 'Earliest timestamp (e.g. 2026-12-08T00:00:00Z or -1 hour).'],
            'until' => ['type' => 'string', 'description' => 'Latest timestamp.'],
            'include_query_string' => ['type' => 'boolean', 'default' => false, 'description' => 'False by default so tokens/nonces in query strings are stripped.'],
            'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => MAX_LOG_RESULTS, 'default' => 100],
        ],
        'additionalProperties' => false,
    ],
    'output_schema' => ['type' => 'object'],
    'execute_callback' => static fn(array $input = []): array|WP_Error => search_access_log($input),
    'permission_callback' => static fn(): bool|WP_Error => Runtime\can_run() ? Runtime\require_profile('wppilot/search-access-log') : false,
    'meta' => [
        'show_in_rest' => true,
        'mcp' => ['public' => true],
        'annotations' => ['readonly' => true, 'destructive' => false, 'idempotent' => true],
        'safety' => ['min_profile' => 'developer', 'audit_reads' => true],
    ],
]);

wp_register_ability('wppilot/list-processes', [
    'label' => __('List Site Processes', domain: 'wppilot'),
    'description' => __(
        'Linux-only inspection of running /proc processes owned by the site\'s POSIX UID, flagging suspected crypto miners, file watchers, or scripts running from /tmp or inline shells. Disabled by default (opt-in via wppilot_kit_server_ops_processes_enabled) and Developer profile only.',
        domain: 'wppilot',
    ),
    'category' => 'server-ops',
    'input_schema' => [
        'type' => 'object',
        'default' => [],
        'properties' => [
            'only_suspicious' => ['type' => 'boolean', 'default' => false],
            'confirm' => ['type' => 'boolean', 'description' => 'Explicit confirmation when required.'],
        ],
        'additionalProperties' => false,
    ],
    'output_schema' => ['type' => 'object'],
    'execute_callback' => static fn(array $input = []): array|WP_Error => list_processes($input),
    'permission_callback' => static function (): bool|WP_Error {
        if (!Runtime\can_run()) {
            return false;
        }
        $profile = Runtime\require_profile('wppilot/list-processes');
        if ($profile instanceof WP_Error) {
            return $profile;
        }
        if (!processes_enabled()) {
            return new WP_Error(
                'kit_server_ops_processes_disabled',
                __('Process inspection is disabled by default. Enable wppilot_kit_server_ops_processes_enabled first.', domain: 'wppilot'),
                ['status' => 403],
            );
        }

        return true;
    },
    'meta' => [
        'show_in_rest' => true,
        'mcp' => ['public' => true],
        'annotations' => ['readonly' => true, 'destructive' => false, 'idempotent' => true],
        'safety' => ['min_profile' => 'developer', 'default_enabled' => false, 'audit_reads' => true],
    ],
]);

wp_register_ability('wppilot/kill-process', [
    'label' => __('Terminate Site Process', domain: 'wppilot'),
    'description' => __(
        'Linux-only: sends SIGTERM or SIGKILL to a process owned by the site\'s POSIX UID. Strictly refuses web servers (apache2, httpd, nginx, litespeed, lshttpd, openlitespeed, caddy), PHP workers (php-fpm), and databases (mysqld, mariadbd, postgres). Disabled by default, Developer profile only, and requires confirm=true.',
        domain: 'wppilot',
    ),
    'category' => 'server-ops',
    'input_schema' => [
        'type' => 'object',
        'properties' => [
            'pid' => ['type' => 'integer', 'minimum' => 2],
            'signal' => ['type' => 'string', 'enum' => ['TERM', 'KILL'], 'default' => 'TERM'],
            'confirm' => ['type' => 'boolean', 'description' => 'true once the user has approved terminating this process.'],
        ],
        'required' => ['pid'],
        'additionalProperties' => false,
    ],
    'output_schema' => ['type' => 'object'],
    'execute_callback' => static fn(array $input): array|WP_Error => kill_process($input),
    'permission_callback' => static function (): bool|WP_Error {
        if (!Runtime\can_run()) {
            return false;
        }
        $profile = Runtime\require_profile('wppilot/kill-process');
        if ($profile instanceof WP_Error) {
            return $profile;
        }
        if (!processes_enabled()) {
            return new WP_Error(
                'kit_server_ops_processes_disabled',
                __('Process termination is disabled by default. Enable wppilot_kit_server_ops_processes_enabled first.', domain: 'wppilot'),
                ['status' => 403],
            );
        }

        return true;
    },
    'meta' => [
        'show_in_rest' => true,
        'mcp' => ['public' => true],
        'annotations' => ['readonly' => false, 'destructive' => true, 'idempotent' => false],
        'safety' => ['min_profile' => 'developer', 'default_enabled' => false],
    ],
]);

wp_register_ability('wppilot/harden-site', [
    'label' => __('Harden Site Settings', domain: 'wppilot'),
    'description' => __(
        'Reads or toggles site hardening controls with ledger undo: disable XML-RPC, hide WordPress version/generator using a per-site cache-busting token, and block ?author=N and unauthenticated /wp/v2/users enumeration.',
        domain: 'wppilot',
    ),
    'category' => 'server-ops',
    'input_schema' => [
        'type' => 'object',
        'default' => [],
        'properties' => [
            'action' => ['type' => 'string', 'enum' => ['status', 'update']],
            'disable_xmlrpc' => ['type' => 'boolean'],
            'hide_wp_version' => ['type' => 'boolean'],
            'block_user_enumeration' => ['type' => 'boolean'],
            'dry_run' => ['type' => 'boolean', 'default' => false],
        ],
        'additionalProperties' => false,
    ],
    'output_schema' => ['type' => 'object'],
    'execute_callback' => static fn(array $input = []): array => harden_site($input),
    'permission_callback' => static fn(): bool => Runtime\can_run(),
    'meta' => [
        'show_in_rest' => true,
        'mcp' => ['public' => true],
        'annotations' => ['readonly' => false, 'destructive' => false, 'idempotent' => true],
    ],
]);
