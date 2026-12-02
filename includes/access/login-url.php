<?php

// SPDX-FileCopyrightText: 2026 GoBuildWP <dev@gobuildwp.com>
// SPDX-License-Identifier: GPL-2.0-or-later

/**
 * The real sign-in page, on sites that hide or rename wp-login.php.
 *
 * OAuth consent, device sign-in, the confirm page and the Cloud pairing return
 * are wp-admin URLs a person often opens while signed out. Core answers that with
 * auth_redirect() inside admin.php, but login-hiding plugins stop the request
 * before admin.php gets there:
 *
 * - WPS Hide Login blocks signed-out wp-admin on wp_loaded (404 or its redirect slug).
 * - Solid Security (iThemes) "Hide Backend" blocks it on setup_theme (403 or its
 *   redirect slug).
 * - All In One WP Security "Rename login page" blocks it on wp_loaded (403/404).
 *
 * So the person lands on a 404 or 403 instead of a sign-in form, and the
 * connection never finishes. wppilot_login_gate() runs first (setup_theme,
 * priority 0) and sends the person to the real sign-in page with a return link.
 *
 * Read-only use of each plugin's public behaviour, nothing copied from them:
 * - WPS Hide Login and Solid filter login_url/site_url from plugins_loaded, so
 *   wp_login_url() already returns their URL here (checked against their
 *   wordpress.org source, 2026-11-27).
 * - AIOS only adds its URL filters on wp_loaded, after this runs, so its slug is
 *   read from its public config object ($aio_wp_security->configs->get_value(),
 *   keys aiowps_enable_rename_login_page and aiowps_login_page_slug, checked
 *   against its wordpress.org source, 2026-11-27).
 * - Perfmatters (premium, not inspected) and any other plugin: unverified. They
 *   are covered only if they filter login_url/site_url before setup_theme; the
 *   wppilot_login_url filter is the escape hatch.
 *
 * @package WPPilot
 */

declare(strict_types=1);

defined('ABSPATH') || exit;

/**
 * The sign-in URL a signed-out person should be sent to, with a return link.
 */
function wppilot_login_url(string $redirect_to = ''): string
{
    $url = wp_login_url($redirect_to);
    $aios = wppilot_login_url_aios($redirect_to);
    if ($aios !== null && str_contains($url, 'wp-login.php')) {
        $url = $aios;
    }

    /**
     * Filter the sign-in URL GoBuildWP sends signed-out people to (OAuth,
     * device sign-in, confirm page, Cloud pairing). Use it for a login plugin
     * GoBuildWP does not detect.
     *
     * @param string $url         Sign-in URL, already carrying redirect_to.
     * @param string $redirect_to Where to come back to after signing in.
     */
    $filtered = apply_filters('wppilot_login_url', $url, $redirect_to);

    return is_string($filtered) && $filtered !== '' ? $filtered : $url;
}

/**
 * All In One WP Security's renamed login URL, or null when the feature is off
 * or AIOS is not loaded.
 */
function wppilot_login_url_aios(string $redirect_to): ?string
{
    global $aio_wp_security;
    $configs = is_object($aio_wp_security) ? ($aio_wp_security->configs ?? null) : null;
    if (!is_object($configs) || !method_exists($configs, 'get_value')) {
        return null;
    }
    if ((string) $configs->get_value('aiowps_enable_rename_login_page') !== '1') {
        return null;
    }
    $slug = trim((string) $configs->get_value('aiowps_login_page_slug'), '/');
    if ($slug === '') {
        return null;
    }

    $base = get_option('permalink_structure')
        ? trailingslashit(home_url('/' . $slug))
        : trailingslashit(site_url()) . '?' . rawurlencode($slug);

    return $redirect_to === '' ? $base : add_query_arg('redirect_to', rawurlencode($redirect_to), $base);
}

/**
 * The wp-admin pages GoBuildWP sends people to from outside, signed in or not.
 *
 * @return list<string>
 */
function wppilot_login_gate_pages(): array
{
    $pages = ['wppilot-oauth-authorize', 'wppilot-oauth-consent', 'wppilot-device', 'wppilot-confirm'];
    /** @var mixed $filtered */
    $filtered = apply_filters('wppilot_login_gate_pages', $pages);

    return is_array($filtered) ? array_values(array_filter($filtered, 'is_string')) : $pages;
}

/**
 * Whether this request is a signed-out visit to one of those pages (or the
 * Cloud pairing return).
 */
function wppilot_login_gate_applies(): bool
{
    if (!is_admin() || wp_doing_ajax() || wp_doing_cron() || (defined('WP_CLI') && WP_CLI)) {
        return false;
    }
    $method = isset($_SERVER['REQUEST_METHOD']) ? strtoupper(sanitize_key(wp_unslash((string) $_SERVER['REQUEST_METHOD']))) : 'GET';
    if ($method !== 'GET' && $method !== 'HEAD') {
        return false;
    }

    global $pagenow;
    // phpcs:disable WordPress.Security.NonceVerification.Recommended -- Routing only: decides whether to send a signed-out visitor to the sign-in page.
    $page = isset($_GET['page']) && is_string($_GET['page']) ? sanitize_key(wp_unslash($_GET['page'])) : '';
    $action = isset($_GET['action']) && is_string($_GET['action']) ? sanitize_key(wp_unslash($_GET['action'])) : '';
    // phpcs:enable WordPress.Security.NonceVerification.Recommended
    $matches = ($pagenow === 'admin.php' && in_array($page, wppilot_login_gate_pages(), true))
        || ($pagenow === 'admin-post.php' && $action === 'wppilot_cloud_return');

    return $matches
        && !is_user_logged_in()
        && wppilot_login_gate_has_pending_flow((string) $pagenow, $page, $action);
}

/**
 * Verify that an unauthenticated request to a gate entrypoint carries a live,
 * verifiable handshake or pending record so random visitors cannot force a
 * redirect to a hidden login slug.
 */
function wppilot_login_gate_has_pending_flow(string $pagenow, string $page, string $action): bool
{
    // phpcs:disable WordPress.Security.NonceVerification.Recommended -- Pre-auth routing check only; validates pending state/token presence before deciding whether to redirect to wp_login_url().
    if ($pagenow === 'admin-post.php' && $action === 'wppilot_cloud_return') {
        $state = isset($_GET['state']) && is_string($_GET['state']) ? trim((string) wp_unslash($_GET['state'])) : '';
        return preg_match('/^[a-f0-9]{64}$/', $state) === 1
            && is_array(get_transient('wppilot_cloud_pair_' . $state));
    }

    if ($pagenow === 'admin.php' && $page === 'wppilot-oauth-consent') {
        $token = isset($_GET['token']) && is_string($_GET['token']) ? trim((string) wp_unslash($_GET['token'])) : '';
        return preg_match('/^[a-f0-9]{32}$/', $token) === 1
            && is_array(get_transient('wppilot_oauth_pending_' . $token));
    }

    if ($pagenow === 'admin.php' && $page === 'wppilot-confirm') {
        $request_id = isset($_GET['request']) && is_string($_GET['request']) ? trim((string) wp_unslash($_GET['request'])) : '';
        if (preg_match('/^[a-f0-9]{32}$/', $request_id) === 1) {
            return function_exists('wppilot_confirmation_requests') && isset(wppilot_confirmation_requests()[$request_id]);
        }
        $job = isset($_GET['job']) && is_string($_GET['job']) ? trim((string) wp_unslash($_GET['job'])) : '';
        if (preg_match('/^[A-Za-z0-9_-]{1,64}$/', $job) === 1) {
            return function_exists('wppilot_cloud_approval_job_requests') && wppilot_cloud_approval_job_requests($job) !== [];
        }
        return false;
    }

    if ($pagenow === 'admin.php' && $page === 'wppilot-device') {
        $user_code = isset($_GET['user_code']) && is_string($_GET['user_code']) ? trim((string) wp_unslash($_GET['user_code'])) : '';
        return $user_code !== ''
            && function_exists('wppilot_device_find_by_user_code')
            && wppilot_device_find_by_user_code($user_code) !== null;
    }

    if ($pagenow === 'admin.php' && $page === 'wppilot-oauth-authorize') {
        $response_type = isset($_GET['response_type']) && is_string($_GET['response_type']) ? (string) wp_unslash($_GET['response_type']) : '';
        $method = isset($_GET['code_challenge_method']) && is_string($_GET['code_challenge_method']) ? (string) wp_unslash($_GET['code_challenge_method']) : '';
        $challenge = isset($_GET['code_challenge']) && is_string($_GET['code_challenge']) ? (string) wp_unslash($_GET['code_challenge']) : '';
        $client_id = isset($_GET['client_id']) && is_string($_GET['client_id']) ? (string) wp_unslash($_GET['client_id']) : '';
        $redirect_uri = isset($_GET['redirect_uri']) && is_string($_GET['redirect_uri']) ? (string) wp_unslash($_GET['redirect_uri']) : '';

        if (
            $response_type !== 'code'
            || $method !== 'S256'
            || preg_match('/^[A-Za-z0-9_-]{43,128}$/', $challenge) !== 1
            || $client_id === ''
            || $redirect_uri === ''
        ) {
            return false;
        }

        $repo_file = dirname(__DIR__) . '/oauth/repositories/client-repository.php';
        $cimd_file = dirname(__DIR__) . '/oauth/client-id-metadata.php';
        if (!class_exists('WPPilot\\OAuth\\Repositories\\ClientRepository') && file_exists($repo_file)) {
            require_once $repo_file;
        }
        if (!function_exists('WPPilot\\OAuth\\ClientIdMetadata\\normalize_loopback_uri') && file_exists($cimd_file)) {
            require_once $cimd_file;
        }
        if (!class_exists('WPPilot\\OAuth\\Repositories\\ClientRepository') || !class_exists('League\\OAuth2\\Server\\RedirectUriValidators\\RedirectUriValidator')) {
            return false;
        }
        $client = (new \WPPilot\OAuth\Repositories\ClientRepository())->getLocalClientEntity($client_id);
        if ($client === null) {
            return false;
        }
        $normalized_uri = \WPPilot\OAuth\ClientIdMetadata\normalize_loopback_uri($redirect_uri);
        return (new \League\OAuth2\Server\RedirectUriValidators\RedirectUriValidator($client->getRedirectUri()))
            ->validateRedirectUri($normalized_uri);
    }
    // phpcs:enable WordPress.Security.NonceVerification.Recommended

    return (bool) apply_filters('wppilot_login_gate_has_pending_flow', false, $pagenow, $page, $action);
}

/**
 * Send a signed-out visitor to the real sign-in page, before a login-hiding
 * plugin answers 403/404. Same return URL auth_redirect() builds.
 */
function wppilot_login_gate(): void
{
    if (!wppilot_login_gate_applies()) {
        return;
    }

    $host = isset($_SERVER['HTTP_HOST']) ? sanitize_text_field(wp_unslash((string) $_SERVER['HTTP_HOST'])) : '';
    // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Kept byte for byte, as auth_redirect() does: the OAuth query (redirect_uri, state, PKCE) must survive the round trip, and wp-login.php validates redirect_to itself.
    $uri = isset($_SERVER['REQUEST_URI']) ? wp_unslash((string) $_SERVER['REQUEST_URI']) : '';
    if ($host === '' || $uri === '') {
        return;
    }
    $return = set_url_scheme('http://' . $host . $uri);

    nocache_headers();
    wp_safe_redirect(wppilot_login_url($return));
    exit;
}

add_action('setup_theme', 'wppilot_login_gate', 0);
