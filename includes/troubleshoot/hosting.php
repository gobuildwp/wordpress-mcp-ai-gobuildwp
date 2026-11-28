<?php

// SPDX-FileCopyrightText: 2026 GoBuildWP <dev@gobuildwp.com>
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace WPPilot\Troubleshoot\Doctor;

if (!defined('ABSPATH')) {
    exit();
}

/**
 * Which managed host the site runs on, and the notes that matter there. Read-only.
 *
 * Only signals a host sets itself are used: constants from the host's must-use plugin, environment
 * variables, response headers and the hosting account's path. Paths are the weakest signal and are
 * marked "unverified" below: they come from the hosts' public help pages, not from a test account.
 * Rocket.net has no documented constant, variable or header, so it is not detected.
 */

/** Constants the detection reads, by host. */
const HOST_CONSTANTS = [
    'kinsta' => ['KINSTAMU_VERSION', 'KINSTA_CACHE_ZONE'],
    'wpengine' => ['WPE_APIKEY', 'PWP_NAME'],
    'pantheon' => ['PANTHEON_ENVIRONMENT'],
    'pressable' => ['IS_PRESSABLE'],
    'godaddy' => ['GD_SYSTEM_PLUGIN_DIR'],
];

/**
 * Collect the signals from this request and detect the host.
 *
 * @param list<array<string, string>> $header_sets response headers seen on the doctor's probes
 * @return array{host: string, label: string, signals: list<string>, notes: list<string>}
 */
function hosting(array $header_sets = []): array
{
    $constants = [];
    foreach (HOST_CONSTANTS as $names) {
        foreach ($names as $name) {
            if (defined($name)) {
                $constants[$name] = true;
            }
        }
    }
    if (function_exists('is_wpe') && \is_wpe()) {
        $constants['is_wpe()'] = true;
    }
    if (class_exists('WPaaS\\Plugin', autoload: false)) {
        $constants['WPaaS\\Plugin'] = true;
    }
    $env = [];
    foreach (['PANTHEON_ENVIRONMENT', 'LSWS_EDITION'] as $name) {
        $value = getenv($name);
        if (!is_string($value) || $value === '') {
            $value = isset($_SERVER[$name]) && is_string($_SERVER[$name]) ? $_SERVER[$name] : '';
        }
        if ($value !== '') {
            $env[$name] = sanitize_text_field($value);
        }
    }
    $headers = [];
    foreach ($header_sets as $set) {
        foreach ($set as $name => $value) {
            $headers[strtolower((string) $name)] = (string) $value;
        }
    }
    $software = isset($_SERVER['SERVER_SOFTWARE']) ? sanitize_text_field(wp_unslash((string) $_SERVER['SERVER_SOFTWARE'])) : '';

    $host = detect_host($constants, $env, $headers, defined('ABSPATH') ? (string) ABSPATH : '', $software);
    $host['notes'] = host_notes(
        $host['host'],
        $host['server'],
        defined('DISABLE_WP_CRON') && (bool) constant('DISABLE_WP_CRON'),
        defined('ALTERNATE_WP_CRON') && (bool) constant('ALTERNATE_WP_CRON'),
        function_exists('wp_using_ext_object_cache') && (bool) wp_using_ext_object_cache(),
    );
    unset($host['server']);
    return $host;
}

/**
 * Pure detection from collected signals.
 *
 * @param array<string, true> $constants defined constants (and is_wpe(), WPaaS\Plugin) by name
 * @param array<string, string> $env environment variables
 * @param array<string, string> $headers lower-cased response headers
 * @return array{host: string, label: string, server: string, signals: list<string>}
 */
function detect_host(array $constants, array $env, array $headers, string $abspath, string $server_software): array
{
    $path = str_replace('\\', '/', $abspath);
    $software = strtolower($server_software . ' ' . ($headers['server'] ?? ''));
    $server = '';
    if (str_contains($software, 'litespeed')) {
        $edition = strtolower($env['LSWS_EDITION'] ?? '');
        $server = str_contains($edition, 'openlitespeed') ? 'openlitespeed' : (str_contains($edition, 'enterprise') ? 'litespeed_enterprise' : 'litespeed');
    }

    $found = static function (string $host, string $label, array $signals) use ($server): array {
        return ['host' => $host, 'label' => $label, 'server' => $server, 'signals' => array_values($signals)];
    };
    $has = static fn(string $name): bool => isset($constants[$name]);

    if ($has('KINSTAMU_VERSION') || $has('KINSTA_CACHE_ZONE') || isset($headers['x-kinsta-cache'])) {
        return $found('kinsta', 'Kinsta', array_filter([
            $has('KINSTAMU_VERSION') ? 'constant KINSTAMU_VERSION' : '',
            $has('KINSTA_CACHE_ZONE') ? 'constant KINSTA_CACHE_ZONE' : '',
            isset($headers['x-kinsta-cache']) ? 'header x-kinsta-cache' : '',
        ]));
    }
    if ($has('is_wpe()') || $has('WPE_APIKEY') || $has('PWP_NAME') || isset($headers['wpe-backend']) || str_contains(strtolower($headers['x-powered-by'] ?? ''), 'wp engine')) {
        return $found('wpengine', 'WP Engine', array_filter([
            $has('is_wpe()') ? 'is_wpe()' : '',
            $has('WPE_APIKEY') ? 'constant WPE_APIKEY' : '',
            $has('PWP_NAME') ? 'constant PWP_NAME' : '',
            isset($headers['wpe-backend']) ? 'header wpe-backend' : '',
            isset($headers['x-powered-by']) && str_contains(strtolower($headers['x-powered-by']), 'wp engine') ? 'header x-powered-by: WP Engine' : '',
        ]));
    }
    if ($has('PANTHEON_ENVIRONMENT') || isset($env['PANTHEON_ENVIRONMENT'])) {
        $environment = $env['PANTHEON_ENVIRONMENT'] ?? '';
        return $found('pantheon', 'Pantheon', ['PANTHEON_ENVIRONMENT' . ($environment !== '' ? ' = ' . $environment : '')]);
    }
    if ($has('IS_PRESSABLE')) {
        return $found('pressable', 'Pressable', ['constant IS_PRESSABLE']);
    }
    if ($has('GD_SYSTEM_PLUGIN_DIR') || $has('WPaaS\\Plugin')) {
        return $found('godaddy', 'GoDaddy Managed WordPress', array_filter([
            $has('GD_SYSTEM_PLUGIN_DIR') ? 'constant GD_SYSTEM_PLUGIN_DIR' : '',
            $has('WPaaS\\Plugin') ? 'class WPaaS\\Plugin' : '',
        ]));
    }
    // Unverified: account paths from the hosts' help pages.
    if (str_starts_with($path, '/home/customer/www/')) {
        return $found('siteground', 'SiteGround', ['path /home/customer/www/ (unverified signal)']);
    }
    if (str_starts_with($path, '/home/master/applications/')) {
        return $found('cloudways', 'Cloudways', ['path /home/master/applications/ (unverified signal)']);
    }
    if (preg_match('#^/home/u\d+/domains/#', $path) === 1 || strtolower($headers['platform'] ?? '') === 'hostinger') {
        return $found('hostinger', 'Hostinger', array_filter([
            preg_match('#^/home/u\d+/domains/#', $path) === 1 ? 'path /home/u<id>/domains/ (unverified signal)' : '',
            strtolower($headers['platform'] ?? '') === 'hostinger' ? 'header platform: hostinger (unverified signal)' : '',
        ]));
    }
    if ($server !== '') {
        return $found('', 'LiteSpeed server', ['SERVER_SOFTWARE or Server header: LiteSpeed' . (isset($env['LSWS_EDITION']) ? '; LSWS_EDITION = ' . $env['LSWS_EDITION'] : '')]);
    }
    return $found('', '', []);
}

/** @return list<string> */
function host_notes(string $host, string $server, bool $cron_disabled, bool $cron_alternate, bool $object_cache): array
{
    $notes = [];
    $notes[] = match ($host) {
        'kinsta' => __('Kinsta caches pages on the server. After a change, clear the cache from MyKinsta or the Kinsta cache menu in the admin bar.', domain: 'wppilot'),
        'wpengine' => __('WP Engine caches pages on the server. After a change, clear it from the WP Engine menu in wp-admin or the User Portal.', domain: 'wppilot'),
        'pantheon' => __('On Pantheon, code is read-only on the Test and Live environments: install or edit plugins and themes on Dev in SFTP mode, then deploy. Only wp-content/uploads is writable there.', domain: 'wppilot'),
        'pressable' => __('Pressable caches pages and objects on its servers. After a change, clear the cache from the Pressable dashboard.', domain: 'wppilot'),
        'godaddy' => __('GoDaddy Managed WordPress caches pages through its system plugin. After a change, flush the cache from the admin bar.', domain: 'wppilot'),
        'siteground' => __('SiteGround caches pages on the server. After a change, purge the cache with the Speed Optimizer plugin or in Site Tools.', domain: 'wppilot'),
        'cloudways' => __('Cloudways servers can cache pages with Varnish. After a change, purge it from the Cloudways panel or the Breeze plugin.', domain: 'wppilot'),
        'hostinger' => __('Hostinger runs LiteSpeed. Page cache is usually the LiteSpeed Cache plugin: purge it there after a change.', domain: 'wppilot'),
        default => '',
    };
    if ($server === 'openlitespeed') {
        $notes[] = __('OpenLiteSpeed ignores .htaccess until it is restarted, and some rules not at all. Settings that write .htaccess (cache, WebP, redirects) can report success and do nothing.', domain: 'wppilot');
    } elseif ($server === 'litespeed') {
        $notes[] = __('LiteSpeed server. If it is OpenLiteSpeed, .htaccess changes need a restart and some rules are ignored, so settings that write .htaccess can report success and do nothing.', domain: 'wppilot');
    }
    if ($cron_disabled) {
        $notes[] = __('WP-Cron is off (DISABLE_WP_CRON). Scheduled posts, updates and backups only run if the host runs wp-cron.php on a real schedule.', domain: 'wppilot');
    } elseif ($cron_alternate) {
        $notes[] = __('ALTERNATE_WP_CRON is on: scheduled tasks run through a redirect on page views.', domain: 'wppilot');
    }
    if ($object_cache) {
        $notes[] = __('A persistent object cache is in use. After changing data directly in the database, flush the object cache too.', domain: 'wppilot');
    }
    return array_values(array_filter($notes, static fn(string $note): bool => $note !== ''));
}

/**
 * The doctor row: always info, so it never changes the verdict.
 *
 * @param array{host: string, label: string, signals: list<string>, notes: list<string>} $hosting
 * @return array{id: string, status: string, label: string, finding: string, evidence: list<string>, fix: string}
 */
function check_hosting(array $hosting): array
{
    $finding = $hosting['host'] !== ''
        ? sprintf(
            /* translators: %s: hosting company */
            __('Host: %s.', domain: 'wppilot'),
            $hosting['label'],
        )
        : ($hosting['label'] !== ''
            ? sprintf(
                /* translators: %s: server type */
                __('No managed host recognised. %s.', domain: 'wppilot'),
                $hosting['label'],
            )
            : __('No managed host recognised.', domain: 'wppilot'));
    if ($hosting['notes'] !== []) {
        $finding .= ' ' . implode(' ', $hosting['notes']);
    }
    return check('hosting', 'info', __('Hosting', domain: 'wppilot'), $finding, $hosting['signals']);
}
