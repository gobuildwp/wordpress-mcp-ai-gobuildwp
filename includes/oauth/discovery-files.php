<?php

// SPDX-FileCopyrightText: 2026 GoBuildWP <dev@gobuildwp.com>
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace WPPilot\OAuth\DiscoveryFiles;

use WP_Error;

if (!defined('ABSPATH')) {
    exit();
}

require_once __DIR__ . '/endpoints/discovery.php';

const MANAGED_FLAG_KEY = '_gobuildwp_managed';
const MANAGED_OPTION = 'wppilot_oauth_discovery_files_managed';
const MANAGED_HOME_OPTION = 'wppilot_oauth_discovery_files_home';

/**
 * Relative paths of the physical discovery files under the domain root.
 *
 * @return array{authorization_server: string, protected_resource: string}
 */
function file_relative_paths(): array
{
    return [
        'authorization_server' => '.well-known/oauth-authorization-server',
        'protected_resource' => '.well-known/oauth-protected-resource',
    ];
}

function root_directory(?string $root_dir = null): string
{
    $base = $root_dir !== null && $root_dir !== '' ? $root_dir : (string) ABSPATH;

    return rtrim(str_replace('\\', '/', $base), '/') . '/';
}

function is_subfolder_install(?string $home = null): bool
{
    $url = $home ?? home_url('/');
    $path = trim((string) wp_parse_url($url, PHP_URL_PATH), '/');

    return $path !== '';
}

function is_plain_permalinks(): bool
{
    return trim((string) get_option('permalink_structure', '')) === '';
}

/**
 * Whether a file on disk is a GoBuildWP-managed discovery JSON file.
 */
function is_managed_file(string $path): bool
{
    if (!is_file($path) || is_link($path) || !is_readable($path)) {
        return false;
    }
    $raw = file_get_contents($path);
    if (!is_string($raw) || $raw === '') {
        return false;
    }
    $decoded = json_decode($raw, associative: true);

    return is_array($decoded) && ($decoded[MANAGED_FLAG_KEY] ?? false) === true;
}

/**
 * Build the physical discovery JSON payloads with the GoBuildWP-managed marker.
 *
 * @return array{authorization_server: array<string, mixed>, protected_resource: array<string, mixed>}
 */
function build_documents(): array
{
    $public_url = static function (string $url): string {
        return function_exists('wppilot_public_url') ? \wppilot_public_url($url) : $url;
    };

    if (
        function_exists('WPPilot\\OAuth\\Endpoints\\Discovery\\authorization_server_document')
        && function_exists('WPPilot\\OAuth\\resource_identifier')
        && function_exists('wppilot_server_compatibility')
        && function_exists('wppilot_public_url')
    ) {
        $as = \WPPilot\OAuth\Endpoints\Discovery\authorization_server_document();
        $pr = \WPPilot\OAuth\Endpoints\Discovery\protected_resource_document();
    } else {
        $home = $public_url(home_url());
        $rest_oauth = $public_url(rest_url('wppilot/v1/oauth'));
        $resource = function_exists('WPPilot\\OAuth\\resource_identifier') && function_exists('wppilot_public_url')
            ? \WPPilot\OAuth\resource_identifier()
            : $public_url(rest_url('mcp/wppilot-oauth'));

        $as = [
            'issuer' => $home,
            'authorization_endpoint' => $public_url(admin_url('admin.php?page=wppilot-oauth-authorize')),
            'token_endpoint' => $rest_oauth . '/token',
            'registration_endpoint' => $rest_oauth . '/register',
            'revocation_endpoint' => $rest_oauth . '/revoke',
            'introspection_endpoint' => $rest_oauth . '/introspect',
            'response_types_supported' => ['code'],
            'grant_types_supported' => ['authorization_code', 'refresh_token'],
            'code_challenge_methods_supported' => ['S256'],
            'token_endpoint_auth_methods_supported' => ['none'],
            'scopes_supported' => ['mcp', 'mcp:read'],
            'client_id_metadata_document_supported' => true,
            'authorization_response_iss_parameter_supported' => true,
        ];
        $pr = [
            'resource' => $resource,
            'authorization_servers' => [$home],
            'bearer_methods_supported' => ['header'],
            'scopes_supported' => ['mcp', 'mcp:read'],
        ];
    }

    $as[MANAGED_FLAG_KEY] = true;
    $pr[MANAGED_FLAG_KEY] = true;

    return [
        'authorization_server' => $as,
        'protected_resource' => $pr,
    ];
}

/**
 * Write physical /.well-known/oauth-authorization-server and /.well-known/oauth-protected-resource files.
 *
 * Refuses subfolder WordPress installs, Plain permalinks, and existing non-GoBuildWP files.
 *
 * @return array{created: list<string>, dir: string, home_url: string}|WP_Error
 */
function create_discovery_files(?string $root_dir = null): array|WP_Error
{
    if (is_subfolder_install()) {
        return new WP_Error(
            'wppilot_discovery_subfolder',
            __('Cannot create physical /.well-known/ discovery files on a subfolder WordPress install because the domain root belongs outside this WordPress directory.', domain: 'wppilot'),
            ['status' => 400],
        );
    }

    if (is_plain_permalinks()) {
        return new WP_Error(
            'wppilot_discovery_plain_permalinks',
            __('Cannot create discovery files while Plain permalinks are active. Switch permalinks to Post name (or any pretty structure) first.', domain: 'wppilot'),
            ['status' => 400],
        );
    }

    $root = root_directory($root_dir);
    $rel_paths = file_relative_paths();

    // Pre-flight check: never overwrite an existing non-GoBuildWP file (check both before writing either).
    foreach ($rel_paths as $rel) {
        $target = $root . $rel;
        if ((file_exists($target) || is_link($target)) && !is_managed_file($target)) {
            return new WP_Error(
                'wppilot_discovery_foreign_file',
                sprintf(
                    /* translators: %s: relative file path */
                    __('Refused: %s already exists and is not managed by GoBuildWP, so it was not overwritten.', domain: 'wppilot'),
                    '/' . $rel,
                ),
                ['status' => 409, 'path' => '/' . $rel],
            );
        }
    }

    $well_known_dir = $root . '.well-known';
    if (!is_dir($well_known_dir) && !wp_mkdir_p($well_known_dir)) {
        return new WP_Error(
            'wppilot_discovery_mkdir_failed',
            __('Could not create the /.well-known/ directory under the site root.', domain: 'wppilot'),
            ['status' => 500],
        );
    }

    $docs = build_documents();
    $written = [];

    foreach ($rel_paths as $key => $rel) {
        $target = $root . $rel;
        $json = wp_json_encode($docs[$key], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        if (!is_string($json) || $json === '') {
            return new WP_Error(
                'wppilot_discovery_encode_failed',
                __('Could not encode OAuth discovery metadata JSON.', domain: 'wppilot'),
                ['status' => 500],
            );
        }

        $tmp = $target . '.tmp-' . bin2hex(random_bytes(6));
        if (@file_put_contents($tmp, $json . "\n") === false || !@rename($tmp, $target)) {
            @unlink($tmp);
            return new WP_Error(
                'wppilot_discovery_write_failed',
                sprintf(
                    /* translators: %s: relative file path */
                    __('Could not write %s. Check filesystem permissions for the site root.', domain: 'wppilot'),
                    '/' . $rel,
                ),
                ['status' => 500],
            );
        }
        $written[] = '/' . $rel;
    }

    update_option(MANAGED_OPTION, '1', autoload: false);
    update_option(MANAGED_HOME_OPTION, home_url(), autoload: false);

    return [
        'created' => $written,
        'dir' => $well_known_dir,
        'home_url' => home_url(),
    ];
}

/**
 * Remove GoBuildWP-managed physical discovery files, leaving any foreign files untouched.
 *
 * @return array{removed: list<string>, skipped: list<string>}
 */
function cleanup_discovery_files(?string $root_dir = null): array
{
    $root = root_directory($root_dir);
    $removed = [];
    $skipped = [];

    foreach (file_relative_paths() as $rel) {
        $target = $root . $rel;
        if (!file_exists($target) && !is_link($target)) {
            continue;
        }
        if (!is_managed_file($target)) {
            $skipped[] = '/' . $rel;
            continue;
        }
        if (@unlink($target)) {
            $removed[] = '/' . $rel;
        }
    }

    delete_option(MANAGED_OPTION);
    delete_option(MANAGED_HOME_OPTION);

    return [
        'removed' => $removed,
        'skipped' => $skipped,
    ];
}

/**
 * Automatically keep managed discovery files in sync when home_url changes, or clean up on Plain permalinks.
 */
function sync_discovery_files(?string $root_dir = null): void
{
    if (get_option(MANAGED_OPTION, '0') !== '1') {
        return;
    }

    if (is_plain_permalinks() || is_subfolder_install()) {
        cleanup_discovery_files($root_dir);
        return;
    }

    create_discovery_files($root_dir);
}

/**
 * Inspect physical discovery files status.
 *
 * @return array{
 *     managed_option: bool,
 *     subfolder_install: bool,
 *     plain_permalinks: bool,
 *     files: array<string, array{exists: bool, managed: bool, path: string}>,
 *     synced_home_url: string,
 *     needs_sync: bool,
 * }
 */
function status(?string $root_dir = null): array
{
    $root = root_directory($root_dir);
    $files = [];
    foreach (file_relative_paths() as $key => $rel) {
        $target = $root . $rel;
        $exists = file_exists($target) || is_link($target);
        $files[$key] = [
            'exists' => $exists,
            'managed' => $exists && is_managed_file($target),
            'path' => '/' . $rel,
        ];
    }
    $synced_home = (string) get_option(MANAGED_HOME_OPTION, '');
    $managed_opt = get_option(MANAGED_OPTION, '0') === '1';

    return [
        'managed_option' => $managed_opt,
        'subfolder_install' => is_subfolder_install(),
        'plain_permalinks' => is_plain_permalinks(),
        'files' => $files,
        'synced_home_url' => $synced_home,
        'needs_sync' => $managed_opt && $synced_home !== '' && $synced_home !== home_url(),
    ];
}

/**
 * Uninstall helper: remove managed discovery files on plugin uninstall.
 */
function uninstall(?string $root_dir = null): void
{
    cleanup_discovery_files($root_dir);
}

/**
 * Wire automatic sync/cleanup hooks for home URL and permalink changes.
 */
function register(): void
{
    foreach (['home', 'siteurl'] as $option) {
        add_action('update_option_' . $option, static function (): void {
            sync_discovery_files();
        }, priority: 20, accepted_args: 0);
    }

    add_action('update_option_permalink_structure', static function (): void {
        if (is_plain_permalinks()) {
            cleanup_discovery_files();
        } else {
            sync_discovery_files();
        }
    }, priority: 20, accepted_args: 0);
}
