<?php

// SPDX-FileCopyrightText: 2026 GoBuildWP <dev@gobuildwp.com>
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace WPPilot\Kits\SiteIssues;

if (!defined('ABSPATH')) {
    exit();
}

/**
 * Failures that are not PHP errors, so no error handler ever sees them: an email WordPress could
 * not send, a scheduled task it could not queue, a database query that failed, a REST request
 * answered with a server error. Kept in the warning log under their own type.
 *
 * What is never stored: who an email was for, the values in a query, a request's parameters.
 */
const FAILURE_TYPES = ['MAIL_FAILED', 'CRON_FAILED', 'DB_ERROR', 'REST_ERROR'];

function register_failure_recorder(): void
{
    add_action('wp_mail_failed', __NAMESPACE__ . '\\on_mail_failed', 10, 1);
    add_action('cron_reschedule_event_error', __NAMESPACE__ . '\\on_cron_error', 10, 2);
    add_action('cron_unschedule_event_error', __NAMESPACE__ . '\\on_cron_error', 10, 2);
    add_filter('rest_post_dispatch', __NAMESPACE__ . '\\on_rest_response', PHP_INT_MAX, 3);
}

function on_mail_failed(mixed $error): void
{
    if ($error instanceof \WP_Error) {
        note_failure('MAIL_FAILED', 'WordPress could not send an email: ' . $error->get_error_message());
    }
}

function on_cron_error(mixed $error, mixed $hook = ''): void
{
    if ($error instanceof \WP_Error) {
        note_failure('CRON_FAILED', sprintf('The scheduled task %s could not be queued: %s', is_string($hook) ? $hook : '', $error->get_error_message()));
    }
}

/** @return mixed The response, unchanged. */
function on_rest_response(mixed $response, mixed $server = null, mixed $request = null): mixed
{
    if ($response instanceof \WP_REST_Response && $response->get_status() >= 500) {
        $data = $response->get_data();
        $said = is_array($data) && is_string($data['message'] ?? null) ? $data['message'] : '';
        // The registered pattern, not the requested path: a path can hold an id or a key.
        $route = (string) $response->get_matched_route();
        $method = $request instanceof \WP_REST_Request ? $request->get_method() : '';
        note_failure('REST_ERROR', trim(sprintf('%s %s answered HTTP %d. %s', $method, $route, $response->get_status(), $said)));
    }
    return $response;
}

/** Database errors WordPress collected during the request. */
function collect_db_errors(): void
{
    $errors = $GLOBALS['EZSQL_ERROR'] ?? null;
    if (!is_array($errors)) {
        return;
    }
    foreach (array_slice($errors, 0, REQUEST_WARNINGS) as $error) {
        $query = is_array($error) ? ltrim((string) ($error['query'] ?? '')) : '';
        // Plugins probe for their own tables this way; the failure is the answer, not a fault.
        if ($query === '' || preg_match('/^(?:DESCRIBE|DESC|SHOW)\b/i', $query) === 1) {
            continue;
        }
        note_failure('DB_ERROR', describe_db_error($query, (string) ($error['error_str'] ?? '')));
    }
}

/** The database's own message with quoted values removed, and which statement and table it was. */
function describe_db_error(string $query, string $message): string
{
    $verb = preg_match('/^\W*([A-Za-z]+)/', $query, $m) === 1 ? strtoupper($m[1]) : 'Query';
    $table = preg_match('/\b(?:FROM|INTO|UPDATE|TABLE(?:\s+IF\s+(?:NOT\s+)?EXISTS)?)\s+`?([A-Za-z0-9_$.]+)`?/i', $query, $m) === 1 ? $m[1] : '';
    $message = (string) preg_replace("/\\b(entry|near|value:?)\\s+'.*?'(?=\\s+(?:for|at)\\b|\\s*$)/is", '$1 […]', $message);
    return sprintf('Database error: %s (%s%s)', $message, $verb, $table !== '' ? ' on ' . $table : '');
}

function note_failure(string $type, string $message): void
{
    try {
        note_warning($type, $message, '', 0);
    } catch (\Throwable $ignored) {
        unset($ignored);
    }
}
