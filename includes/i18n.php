<?php

// SPDX-FileCopyrightText: 2026 GoBuildWP <dev@gobuildwp.com>
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

/**
 * Load the plugin's translations for the people who use wp-admin.
 *
 * Translations ship in languages/ (Domain Path). They cover only text a person
 * reads: screens, notices, settings, emails. What AI agents read must stay
 * English whatever the site language is, because agents, the website's tools
 * reference and its checks all work from the English text. Two things keep it
 * that way:
 *
 *  1. The .pot is built from person-facing files only (scripts/i18n-scope.php),
 *     so ability labels, descriptions and schemas are in no translation file.
 *  2. This loader does not load the translations at all on requests that serve
 *     agents or machines: the MCP endpoint, the Abilities API, Cloud, OAuth
 *     machinery and WP-CLI. A string from a mixed file that happens to be in the
 *     .pot still reaches an agent in English.
 *
 * Without the load call WordPress would only look in wp-content/languages/plugins,
 * and since GoBuildWP is not on translate.wordpress.org nothing would be found
 * there.
 */

add_action('init', 'wppilot_load_textdomain', 1);

// WordPress core's own messages reach agents too: the Abilities API's input validation
// errors ("Ability … has invalid input") came back in Spanish over the Cloud gateway.
// Core loads its translations after plugins load, from determine_locale(), so asking for
// English here, at plugin load, keeps them English on agent requests. get_locale() is
// left alone, and so is any switch_to_locale() in progress: code that writes for people
// (WooCommerce and core emails, Pro's approval email) switches locale itself, and the
// just-in-time loader reads determine_locale() while switched, so forcing English then
// would send a Spanish shop's order email in English.
add_filter('determine_locale', 'wppilot_i18n_agent_locale', 1000);

/**
 * English on requests that serve agents or machines, unless a locale is switched.
 */
function wppilot_i18n_agent_locale(mixed $locale): mixed
{
    static $agent = null;
    $agent ??= wppilot_i18n_is_agent_request();
    if (!$agent) {
        return $locale;
    }
    // Not is_locale_switched(): it calls a method on $wp_locale_switcher, which WordPress
    // creates only after plugins_loaded, while plugins load their textdomains (and so ask
    // determine_locale()) on plugins_loaded. Calling it then was a fatal on every agent
    // request and WP-CLI command. No switcher yet means nothing is switched.
    $switcher = $GLOBALS['wp_locale_switcher'] ?? null;
    if ($switcher instanceof \WP_Locale_Switcher && $switcher->is_switched()) {
        return $locale;
    }
    return 'en_US';
}

function wppilot_load_textdomain(): void
{
    if (wppilot_i18n_is_agent_request()) {
        // Not loading is not enough. Since 6.7 WordPress registers every active plugin's
        // Domain Path itself and loads languages/ just in time on the first __() call, so
        // an ability label that is also in the .pot reached agents translated (seen over
        // MCP: wppilot/connection-doctor came back in Spanish). Taking the path away stops
        // the just-in-time loader; the unload covers a string translated before init.
        add_filter('lang_dir_for_domain', 'wppilot_i18n_no_lang_dir', 10, 2);
        unload_textdomain('wppilot');
        return;
    }
    load_plugin_textdomain('wppilot', false, dirname(plugin_basename(WPPILOT_PLUGIN_FILE)) . '/languages');
}

/**
 * On agent requests: no translation folder for the wppilot domain.
 *
 * @param string|false $path
 * @return string|false
 */
function wppilot_i18n_no_lang_dir(mixed $path, mixed $domain): mixed
{
    return $domain === 'wppilot' ? false : $path;
}

/**
 * Whether the current request serves an agent or a machine rather than a person.
 *
 * Decided from the request itself, because `init` runs before WordPress has
 * parsed the REST route and before REST_REQUEST is defined.
 */
function wppilot_i18n_is_agent_request(): bool
{
    if (defined('WP_CLI') && WP_CLI) {
        return true;
    }

    $route = '';
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only routing check, nothing is changed.
    if (isset($_GET['rest_route']) && is_string($_GET['rest_route'])) {
        $route = (string) wp_unslash($_GET['rest_route']);
    } else {
        $uri = isset($_SERVER['REQUEST_URI']) && is_string($_SERVER['REQUEST_URI']) ? (string) wp_unslash($_SERVER['REQUEST_URI']) : '';
        $path = (string) wp_parse_url($uri, PHP_URL_PATH);
        $prefix = '/' . trim(rest_get_url_prefix(), '/') . '/';
        $at = strpos($path, $prefix);
        if ($at !== false) {
            $route = '/' . substr($path, $at + strlen($prefix));
        }
    }
    if ($route === '') {
        return false;
    }
    $route = '/' . ltrim(strtolower($route), '/');

    /**
     * REST route prefixes whose responses are read by agents or machines.
     *
     * @param list<string> $prefixes
     */
    $prefixes = (array) apply_filters('wppilot_i18n_agent_routes', [
        '/mcp',
        '/wp-abilities/',
        '/wppilot/v1/cloud/',
        '/gobuildwp/v1/cloud/',
        '/wppilot/v1/oauth/',
        '/gobuildwp/v1/device/',
        '/wppilot/v1/visual/',
    ]);
    foreach ($prefixes as $prefix) {
        if (is_string($prefix) && $prefix !== '' && str_starts_with($route, $prefix)) {
            return true;
        }
    }
    return false;
}

/**
 * Register an admin script's translations from languages/.
 *
 * The JSON files are made by `wp i18n make-json` and named after the md5 of
 * the script's path relative to the plugin root, which is how WordPress finds
 * them for the handle.
 */
function wppilot_script_translations(string $handle): void
{
    wp_set_script_translations($handle, 'wppilot', plugin_dir_path(WPPILOT_PLUGIN_FILE) . 'languages');
}
