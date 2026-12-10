<?php

// SPDX-FileCopyrightText: 2026 GoBuildWP <dev@gobuildwp.com>
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace WPPilot\OAuth\RestExemption;

use WP_Error;
use WPPilot\OAuth\Middleware;

if (!defined('ABSPATH')) {
    exit();
}

/**
 * Public GoBuildWP OAuth REST routes that must remain reachable even when a
 * third-party plugin restricts the WordPress REST API to logged-in users only.
 *
 * @return list<string>
 */
function public_oauth_routes(): array
{
    return [
        '/wppilot/v1/oauth/discovery',
        '/wppilot/v1/oauth/authorize',
        '/wppilot/v1/oauth/token',
        '/wppilot/v1/oauth/register',
    ];
}

/**
 * Resolve the current REST route from WordPress's parsed query vars or request globals.
 */
function current_rest_route(): string
{
    if (function_exists('WPPilot\\OAuth\\Middleware\\http_rest_route')) {
        $route = Middleware\http_rest_route();
        if ($route !== '') {
            return $route;
        }
    }

    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Route inspection only.
    if (isset($_GET['rest_route']) && is_string($_GET['rest_route'])) {
        $raw = trim((string) wp_unslash($_GET['rest_route']));
        if ($raw !== '') {
            $trimmed = rtrim($raw, '/\\');
            return $trimmed === '' ? '/' : (str_starts_with($trimmed, '/') ? $trimmed : '/' . $trimmed);
        }
    }

    // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- URI path compared against REST prefix only.
    $uri = isset($_SERVER['REQUEST_URI']) ? (string) wp_unslash($_SERVER['REQUEST_URI']) : '';
    $path = (string) wp_parse_url($uri, PHP_URL_PATH);
    if ($path === '') {
        return '';
    }

    $prefix = '/' . trim((string) (function_exists('rest_get_url_prefix') ? rest_get_url_prefix() : 'wp-json'), '/') . '/';
    $home_path = rtrim((string) wp_parse_url(home_url('/'), PHP_URL_PATH), '/');
    $full_prefix = $home_path . $prefix;
    if (!str_starts_with($path, $full_prefix)) {
        return '';
    }

    $rest_part = '/' . ltrim(substr($path, strlen($full_prefix)), '/');
    $trimmed = rtrim($rest_part, '/');

    return $trimmed === '' ? '/' : $trimmed;
}

function is_public_oauth_route(string $route): bool
{
    if ($route === '') {
        return false;
    }

    return in_array($route, public_oauth_routes(), strict: true);
}

/**
 * High-priority `rest_authentication_errors` filter allowing ONLY:
 *  1) GoBuildWP public OAuth discovery/authorize/token/register routes, and
 *  2) Requests bearing a valid GoBuildWP Bearer MCP token (on allowed MCP/abilities routes)
 * past third-party "REST API for logged-in users only" locks.
 */
function exempt(mixed $result): mixed
{
    if (!$result instanceof WP_Error) {
        return $result;
    }

    if (apply_filters('wppilot_oauth_rest_exemption', true) !== true) {
        return $result;
    }

    // Never clear GoBuildWP's own authentication or route errors.
    if (function_exists('WPPilot\\OAuth\\Middleware\\request_authentication_error') && Middleware\request_authentication_error() !== null) {
        return $result;
    }
    if (in_array($result->get_error_code(), ['rest_oauth_error', 'rest_oauth_required', 'rest_oauth_route_forbidden'], strict: true)) {
        return $result;
    }

    $route = current_rest_route();
    if (is_public_oauth_route($route)) {
        return true;
    }

    // Valid GoBuildWP Bearer MCP token (OAuth JWT or static access token).
    if (function_exists('WPPilot\\OAuth\\Middleware\\request_oauth_identity')) {
        $identity = Middleware\request_oauth_identity();
        if (is_array($identity) && ($identity['user_id'] ?? 0) > 0 && get_current_user_id() > 0) {
            // Ensure the token is only exempted on routes a GoBuildWP Bearer token may use.
            $method = isset($_SERVER['REQUEST_METHOD']) && is_string($_SERVER['REQUEST_METHOD'])
                ? strtoupper($_SERVER['REQUEST_METHOD'])
                : 'GET';
            if ($route === '' || !function_exists('WPPilot\\OAuth\\Middleware\\oauth_identity_may_use_route') || Middleware\oauth_identity_may_use_route($route, $method)) {
                return true;
            }
        }
    }

    return $result;
}

function register(): void
{
    add_filter('rest_authentication_errors', __NAMESPACE__ . '\\exempt', priority: PHP_INT_MAX);
}
