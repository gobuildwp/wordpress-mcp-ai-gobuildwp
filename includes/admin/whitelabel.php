<?php

// SPDX-FileCopyrightText: 2026 GoBuildWP <dev@gobuildwp.com>
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

/**
 * Fleet-wide white-labeling for GoBuildWP.
 *
 * Lets agencies rebrand the admin menu label, masthead logo/name, plugin rows on
 * the Plugins screen, and support link, and optionally hide GoBuildWP links and
 * upgrade banners — locally in Settings or across an entire fleet from GoBuildWP Cloud.
 */

if (!defined('ABSPATH')) {
    exit();
}

const WPPILOT_WHITELABEL_OPTION = 'wppilot_whitelabel';

const WPPILOT_WHITELABEL_BRAND_MAX = 60;

const WPPILOT_WHITELABEL_MENU_MAX = 40;

/**
 * Default white-label settings.
 *
 * @return array{
 *     enabled: bool,
 *     brand_name: string,
 *     menu_label: string,
 *     logo_url: string,
 *     support_url: string,
 *     hide_plugin_row: bool,
 *     hide_gobuildwp_links: bool
 * }
 */
function wppilot_whitelabel_defaults(): array
{
    return [
        'enabled' => false,
        'brand_name' => '',
        'menu_label' => '',
        'logo_url' => '',
        'support_url' => '',
        'hide_plugin_row' => false,
        'hide_gobuildwp_links' => false,
    ];
}

/**
 * Coerce a boolean value safely from form, option, or JSON input.
 */
function wppilot_whitelabel_bool(mixed $value): bool
{
    if (is_bool($value)) {
        return $value;
    }
    if (is_int($value)) {
        return $value === 1;
    }
    if (is_string($value)) {
        return in_array(strtolower(trim($value)), ['1', 'true', 'on', 'yes'], true);
    }

    return false;
}

/**
 * Sanitize a short single-line text value with a strict character limit.
 */
function wppilot_whitelabel_sanitize_text(mixed $value, int $max_length): string
{
    if (!is_string($value)) {
        return '';
    }
    $clean = function_exists('sanitize_text_field')
        ? sanitize_text_field($value)
        : trim(strip_tags($value));

    if ($clean === '') {
        return '';
    }

    return function_exists('mb_substr')
        ? mb_substr($clean, 0, $max_length)
        : substr($clean, 0, $max_length);
}

/**
 * Validate and sanitize a white-label URL.
 *
 * Only accepts https:// URLs or local development http:// URLs (localhost,
 * 127.0.0.1, ::1, *.local, *.test, *.localhost, or the site's own host).
 * Rejects javascript:, data:, vbscript:, file:, and non-local http:// URLs.
 */
function wppilot_whitelabel_sanitize_url(mixed $raw): string
{
    if (!is_string($raw)) {
        return '';
    }
    $url = trim($raw);
    if ($url === '' || strlen($url) > 2048) {
        return '';
    }
    // Reject whitespace, control characters, quotes, or angle brackets.
    if (preg_match('/[\x00-\x20\x7f<>"\'`\\\\]/', $url) === 1) {
        return '';
    }

    $parts = function_exists('wp_parse_url') ? wp_parse_url($url) : parse_url($url);
    if (!is_array($parts)) {
        return '';
    }

    $scheme = isset($parts['scheme']) && is_string($parts['scheme']) ? strtolower($parts['scheme']) : '';
    $host = isset($parts['host']) && is_string($parts['host']) ? strtolower(trim($parts['host'], '[]')) : '';
    if ($scheme === '' || $host === '') {
        return '';
    }

    if ($scheme === 'https') {
        // Allowed for any valid remote or local HTTPS host.
    } elseif ($scheme === 'http') {
        $home_host = '';
        if (function_exists('home_url')) {
            $parsed_home = function_exists('wp_parse_url') ? wp_parse_url(home_url(), PHP_URL_HOST) : parse_url(home_url(), PHP_URL_HOST);
            if (is_string($parsed_home)) {
                $home_host = strtolower(trim($parsed_home, '[]'));
            }
        }
        $is_local = in_array($host, ['localhost', '127.0.0.1', '::1'], true)
            || str_ends_with($host, '.local')
            || str_ends_with($host, '.test')
            || str_ends_with($host, '.localhost')
            || ($home_host !== '' && $host === $home_host);
        if (!$is_local) {
            return '';
        }
    } else {
        return '';
    }

    if (filter_var($url, FILTER_VALIDATE_URL) === false) {
        return '';
    }

    if (function_exists('esc_url_raw')) {
        $escaped = esc_url_raw($url, ['https', 'http']);
        if (!is_string($escaped) || $escaped === '') {
            return '';
        }
        return $escaped;
    }

    return $url;
}

/**
 * Sanitize and normalize a white-label settings payload into its canonical schema.
 *
 * @param array<string, mixed> $input
 * @return array{
 *     enabled: bool,
 *     brand_name: string,
 *     menu_label: string,
 *     logo_url: string,
 *     support_url: string,
 *     hide_plugin_row: bool,
 *     hide_gobuildwp_links: bool
 * }
 */
function wppilot_whitelabel_sanitize(array $input): array
{
    return [
        'enabled' => wppilot_whitelabel_bool($input['enabled'] ?? false),
        'brand_name' => wppilot_whitelabel_sanitize_text($input['brand_name'] ?? '', WPPILOT_WHITELABEL_BRAND_MAX),
        'menu_label' => wppilot_whitelabel_sanitize_text($input['menu_label'] ?? '', WPPILOT_WHITELABEL_MENU_MAX),
        'logo_url' => wppilot_whitelabel_sanitize_url($input['logo_url'] ?? ''),
        'support_url' => wppilot_whitelabel_sanitize_url($input['support_url'] ?? ''),
        'hide_plugin_row' => wppilot_whitelabel_bool($input['hide_plugin_row'] ?? false),
        'hide_gobuildwp_links' => wppilot_whitelabel_bool($input['hide_gobuildwp_links'] ?? false),
    ];
}

/**
 * Read the persisted white-label configuration, normalized to the canonical schema.
 *
 * @return array{
 *     enabled: bool,
 *     brand_name: string,
 *     menu_label: string,
 *     logo_url: string,
 *     support_url: string,
 *     hide_plugin_row: bool,
 *     hide_gobuildwp_links: bool
 * }
 */
function wppilot_whitelabel_settings(): array
{
    /** @var mixed $stored */
    $stored = get_option(WPPILOT_WHITELABEL_OPTION, []);
    if (!is_array($stored)) {
        return wppilot_whitelabel_defaults();
    }

    return wppilot_whitelabel_sanitize($stored);
}

/**
 * Validate, persist, and return white-label settings.
 *
 * @param array<string, mixed> $input
 * @return array{
 *     enabled: bool,
 *     brand_name: string,
 *     menu_label: string,
 *     logo_url: string,
 *     support_url: string,
 *     hide_plugin_row: bool,
 *     hide_gobuildwp_links: bool
 * }
 */
function wppilot_whitelabel_save(array $input): array
{
    $clean = wppilot_whitelabel_sanitize($input);
    update_option(WPPILOT_WHITELABEL_OPTION, $clean, autoload: true);

    return $clean;
}

/**
 * Whether white-labeling is currently enabled on this site.
 */
function wppilot_whitelabel_is_active(): bool
{
    return wppilot_whitelabel_settings()['enabled'] === true;
}

/**
 * Active brand name (defaults to 'GoBuildWP').
 */
function wppilot_brand_name(): string
{
    $settings = wppilot_whitelabel_settings();
    if (!$settings['enabled'] || $settings['brand_name'] === '') {
        return 'GoBuildWP';
    }

    return $settings['brand_name'];
}

/**
 * Active wp-admin top-level menu label (defaults to 'GoBuildWP').
 */
function wppilot_menu_label(): string
{
    $settings = wppilot_whitelabel_settings();
    if (!$settings['enabled']) {
        return 'GoBuildWP';
    }
    if ($settings['menu_label'] !== '') {
        return $settings['menu_label'];
    }
    if ($settings['brand_name'] !== '') {
        return function_exists('mb_substr')
            ? mb_substr($settings['brand_name'], 0, WPPILOT_WHITELABEL_MENU_MAX)
            : substr($settings['brand_name'], 0, WPPILOT_WHITELABEL_MENU_MAX);
    }

    return 'GoBuildWP';
}

/**
 * Active white-label logo URL, or empty string when using the default mark.
 */
function wppilot_brand_logo_url(): string
{
    $settings = wppilot_whitelabel_settings();

    return $settings['enabled'] ? $settings['logo_url'] : '';
}

/**
 * Active white-label support / docs URL, or empty string when not set.
 */
function wppilot_support_url(): string
{
    $settings = wppilot_whitelabel_settings();

    return $settings['enabled'] ? $settings['support_url'] : '';
}

/**
 * Whether GoBuildWP brand links and upgrade/upsell banners should be hidden.
 */
function wppilot_hide_brand_links(): bool
{
    $settings = wppilot_whitelabel_settings();

    return $settings['enabled'] && $settings['hide_gobuildwp_links'];
}

/**
 * Rebrand or hide GoBuildWP Free and Pro rows on the Plugins list screen.
 *
 * Passing `?wppilot_show_all=1` (or any `?wppilot_show_all` query parameter)
 * bypasses `hide_plugin_row` as an agency escape hatch while still applying the
 * configured brand name.
 *
 * @param array<string, array<string, mixed>> $plugins
 * @return array<string, array<string, mixed>>
 */
function wppilot_whitelabel_filter_all_plugins(array $plugins): array
{
    $settings = wppilot_whitelabel_settings();
    if (!$settings['enabled']) {
        return $plugins;
    }

    $free_files = ['wppilot/wppilot.php', 'gobuildwp/gobuildwp.php'];
    if (defined('WPPILOT_PLUGIN_FILE') && function_exists('plugin_basename')) {
        $free_files[] = plugin_basename((string) constant('WPPILOT_PLUGIN_FILE'));
    }
    $free_files = array_values(array_unique($free_files));

    $pro_files = ['wppilot-pro/wppilot-pro.php', 'gobuildwp-pro/gobuildwp-pro.php'];
    if (defined('WPPILOT_PRO_FILE') && function_exists('plugin_basename')) {
        $pro_files[] = plugin_basename((string) constant('WPPILOT_PRO_FILE'));
    }
    $pro_files = array_values(array_unique($pro_files));

    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only escape hatch on the Plugins table to reveal hidden rows.
    $show_all = isset($_GET['wppilot_show_all']);

    if ($settings['hide_plugin_row'] && !$show_all) {
        foreach (array_merge($free_files, $pro_files) as $file) {
            unset($plugins[$file]);
        }

        return $plugins;
    }

    $brand = wppilot_brand_name();
    $pro_brand = $brand . ' Pro';
    $support = $settings['support_url'];

    foreach ($free_files as $file) {
        if (!isset($plugins[$file]) || !is_array($plugins[$file])) {
            continue;
        }
        $plugins[$file]['Name'] = $brand;
        $plugins[$file]['Title'] = $brand;
        $plugins[$file]['Author'] = $brand;
        $plugins[$file]['AuthorName'] = $brand;
        if ($support !== '') {
            $plugins[$file]['PluginURI'] = $support;
            $plugins[$file]['AuthorURI'] = $support;
        } elseif ($settings['hide_gobuildwp_links']) {
            $plugins[$file]['PluginURI'] = '';
            $plugins[$file]['AuthorURI'] = '';
        }
    }

    foreach ($pro_files as $file) {
        if (!isset($plugins[$file]) || !is_array($plugins[$file])) {
            continue;
        }
        $plugins[$file]['Name'] = $pro_brand;
        $plugins[$file]['Title'] = $pro_brand;
        $plugins[$file]['Author'] = $brand;
        $plugins[$file]['AuthorName'] = $brand;
        if ($support !== '') {
            $plugins[$file]['PluginURI'] = $support;
            $plugins[$file]['AuthorURI'] = $support;
        } elseif ($settings['hide_gobuildwp_links']) {
            $plugins[$file]['PluginURI'] = '';
            $plugins[$file]['AuthorURI'] = '';
        }
    }

    return $plugins;
}

if (function_exists('add_filter')) {
    add_filter('all_plugins', 'wppilot_whitelabel_filter_all_plugins', 20);
}
