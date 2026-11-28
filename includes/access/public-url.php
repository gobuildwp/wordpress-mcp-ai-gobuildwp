<?php

// SPDX-FileCopyrightText: 2026 GoBuildWP <dev@gobuildwp.com>
// SPDX-License-Identifier: GPL-2.0-or-later

/**
 * Server address override: the address AI clients are told to use.
 *
 * Behind a reverse proxy or a tunnel (ngrok, Cloudflare Tunnel, a load balancer
 * that rewrites Host), WordPress builds its URLs from its own home/site address,
 * which the client cannot reach. The MCP endpoint, the OAuth issuer and the
 * OAuth endpoints then advertise an address that fails, or the token audience
 * does not match the URL the client used.
 *
 * Set WPPILOT_PUBLIC_URL in wp-config.php (wins) or the Settings screen field to
 * an origin only (scheme, host, optional port). Every advertised URL keeps its
 * path; only the origin is swapped. The proxy must forward the same paths.
 *
 * Changing it changes the OAuth token audience, so clients signed in through
 * the old address must sign in again.
 *
 * @package WPPilot
 */

declare(strict_types=1);

defined('ABSPATH') || exit;

const WPPILOT_PUBLIC_URL_OPTION = 'wppilot_public_url';

/**
 * Reduce an address to "scheme://host[:port]", or '' when it is not one.
 */
function wppilot_public_url_normalize(string $raw): string
{
    $raw = trim($raw);
    if ($raw === '') {
        return '';
    }
    $parts = wp_parse_url($raw);
    if (!is_array($parts)) {
        return '';
    }
    $scheme = strtolower((string) ($parts['scheme'] ?? ''));
    $host = strtolower((string) ($parts['host'] ?? ''));
    if (!in_array($scheme, ['http', 'https'], true) || $host === '' || isset($parts['user']) || isset($parts['pass'])) {
        return '';
    }
    if (preg_match('/^(\[[0-9a-f:.]+\]|[a-z0-9.-]+)$/', $host) !== 1) {
        return '';
    }
    $port = isset($parts['port']) ? ':' . (int) $parts['port'] : '';

    return $scheme . '://' . $host . $port;
}

/**
 * Whether the override is pinned in wp-config.php.
 */
function wppilot_public_url_pinned(): bool
{
    return defined('WPPILOT_PUBLIC_URL') && is_string(constant('WPPILOT_PUBLIC_URL')) && constant('WPPILOT_PUBLIC_URL') !== '';
}

/**
 * The configured public origin, or '' when none is set (the normal case).
 */
function wppilot_public_origin(): string
{
    if (wppilot_public_url_pinned()) {
        $origin = wppilot_public_url_normalize((string) constant('WPPILOT_PUBLIC_URL'));
    } else {
        /** @var mixed $stored */
        $stored = get_option(WPPILOT_PUBLIC_URL_OPTION, '');
        $origin = is_string($stored) ? wppilot_public_url_normalize($stored) : '';
    }

    /**
     * Filter the public origin GoBuildWP advertises to AI clients.
     *
     * @param string $origin "scheme://host[:port]", or '' for WordPress's own address.
     */
    $filtered = apply_filters('wppilot_public_origin', $origin);

    return is_string($filtered) ? wppilot_public_url_normalize($filtered) : $origin;
}

/**
 * The origin of a URL ("scheme://host[:port]"), or ''.
 */
function wppilot_url_origin(string $url): string
{
    return wppilot_public_url_normalize($url);
}

/**
 * Rewrite a URL WordPress built for this site so it uses the public origin.
 *
 * Only URLs on this site's own home or site origin are rewritten; anything
 * else, and every URL when no override is set, passes through unchanged.
 */
function wppilot_public_url(string $url): string
{
    $public = wppilot_public_origin();
    $result = $url;
    if ($public !== '') {
        $origin = wppilot_url_origin($url);
        $own = array_unique([
            wppilot_url_origin((string) get_option('home')),
            wppilot_url_origin((string) get_option('siteurl')),
        ]);
        if ($origin !== '' && in_array($origin, $own, true) && $origin !== $public) {
            // Lower-casing in normalize() keeps the length, so the path starts at the same offset.
            $result = $public . substr($url, strlen($origin));
        }
    }

    /**
     * Filter a URL GoBuildWP advertises to AI clients (MCP endpoint, OAuth
     * issuer and endpoints, device sign-in page, server card).
     *
     * @param string $result The URL to advertise.
     * @param string $url    The URL WordPress built.
     */
    $filtered = apply_filters('wppilot_public_url', $result, $url);

    return is_string($filtered) && $filtered !== '' ? $filtered : $result;
}

/**
 * Settings screen section, owned here.
 *
 * @param list<array<string, mixed>> $sections
 * @return list<array<string, mixed>>
 */
function wppilot_public_url_settings_section(array $sections): array
{
    $pinned = wppilot_public_url_pinned();
    $sections[] = [
        'id' => 'server-address',
        'title' => __('Server address', domain: 'wppilot'),
        'description' => __(
            'Only for sites behind a proxy or tunnel. Leave it blank to use this site\'s own address.',
            domain: 'wppilot',
        ),
        'fields' => [
            [
                'type' => 'text',
                'name' => WPPILOT_PUBLIC_URL_OPTION,
                'label' => __('Public address for AI clients', domain: 'wppilot'),
                'help' => $pinned
                    ? __('Set by WPPILOT_PUBLIC_URL in wp-config.php.', domain: 'wppilot')
                    : __(
                        'Scheme and host only, like https://example.com. Used in the MCP address, OAuth and device sign-in links. Changing it signs OAuth clients out.',
                        domain: 'wppilot',
                    ),
                'value' => $pinned ? wppilot_public_origin() : (string) get_option(WPPILOT_PUBLIC_URL_OPTION, ''),
                'placeholder' => (string) wppilot_url_origin((string) get_option('home')),
                'disabled' => $pinned,
            ],
        ],
        'save' => 'wppilot_public_url_settings_save',
    ];

    return $sections;
}

/**
 * @param array<string, mixed> $post
 */
function wppilot_public_url_settings_save(array $post): void
{
    if (wppilot_public_url_pinned() || !array_key_exists(WPPILOT_PUBLIC_URL_OPTION, $post)) {
        return;
    }
    $raw = $post[WPPILOT_PUBLIC_URL_OPTION];
    $origin = is_string($raw) ? wppilot_public_url_normalize($raw) : '';
    if ($origin === '') {
        delete_option(WPPILOT_PUBLIC_URL_OPTION);
        return;
    }
    update_option(WPPILOT_PUBLIC_URL_OPTION, $origin, autoload: true);
}

add_filter('wppilot_settings_sections', 'wppilot_public_url_settings_section');
