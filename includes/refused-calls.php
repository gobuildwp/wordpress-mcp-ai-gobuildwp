<?php

// SPDX-FileCopyrightText: 2026 GoBuildWP <dev@gobuildwp.com>
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

/**
 * Refused calls: a ledger row for every agent call GoBuildWP stopped before it ran.
 *
 * The change ledger records what ran and the approval log records what a person decided, so a call
 * refused for a missing confirm, a safety profile, Read Mode, a token's scope, Drafts only, the
 * content guard or the ability's own permission check left nothing a site owner could see. Each
 * one is now a ledger row of kind `refused` with the ability, the reason code and message, risk,
 * user, agent and session, as change rows have them.
 *
 * Where refusals are caught (see wppilot_refused_register_hooks()):
 * - wppilot_gate_ability_call(): every control GoBuildWP's own transports run (modern MCP, REST
 *   shim, core's run route, Chat, nested kit calls, preview apply): pause, safety profile and
 *   token scope, confirmation, the redacted-secret check and every `wppilot_pre_ability_execute`
 *   filter (rate limit, design and preview gates, Pro's lapsed-licence refusal, post lock, draft
 *   first, backup gate).
 * - wppilot_safety_pre_mcp_tool_call(): the same controls on the legacy MCP adapter.
 * - wppilot_foreign_gate(): writes through other plugins' MCP servers, when that gate is on.
 * - `wp_ability_permission_result` (WordPress 7.1+), last: Read Mode, Drafts only, a switched-off
 *   ability and the ability's own permission callback, wherever execute() or the legacy adapter
 *   checks them.
 * - wppilot_content_write_guard(): the content-loss and changed-since-read refusals.
 *
 * What is not a refusal here:
 * - A call held for a person (Pro's approval queue, a Cloud job approval, an approval link or an
 *   elicitation prompt): it is waiting, not refused, and the approval log records its outcome.
 * - Input that fails the schema: a malformed call, not a policy.
 * - Reads and dry runs: they change nothing, so stopping one protects nothing worth listing.
 * - A request with no signed-in user, or a signed-in user with no agent behind the request: a
 *   stranger's probe must not be able to fill the ledger, and wp-admin is not an agent.
 *
 * A row never holds the input, only its SHA-256 fingerprint (the one the approval log uses), and is
 * never reversible.
 *
 * Flood control. An agent retrying in a loop would otherwise write a row per attempt and, with the
 * ledger's count limit, push real changes out. So:
 * - Repeats of the same ability, reason, user and agent within WPPILOT_REFUSED_COLLAPSE_SECONDS of
 *   the first are counted on that row (`refused_repeats`, `refused_last_at`) instead of adding one.
 * - At most WPPILOT_REFUSED_DAILY_ROWS rows a day (UTC). Past that, the rest of the day's refusals
 *   are counted on one summary row.
 * - The ledger's row limit counts changes only (includes/change-log-table.php,
 *   includes/change-log.php), so refused rows never take a change's place; they age out with the
 *   ledger's day limit, under a ceiling of their own.
 */

if (!defined('ABSPATH')) {
    exit();
}

const WPPILOT_REFUSED_KIND = 'refused';

/** How long after a refused row's first refusal its repeats are counted on it rather than listed. */
const WPPILOT_REFUSED_COLLAPSE_SECONDS = 3600;

/** New refused rows a day (UTC); past it, refusals are counted on one summary row. */
const WPPILOT_REFUSED_DAILY_ROWS = 200;

/**
 * Most refused rows table storage keeps beyond its change limit. At the daily cap this is 100 days,
 * longer than the ledger's 90-day default, so in practice only the day limit removes them.
 */
const WPPILOT_REFUSED_MAX_ROWS = 20_000;

/** Characters of the refusal message kept. */
const WPPILOT_REFUSED_MESSAGE_MAX = 300;

/** The day's row count and the rows still collecting repeats. Not autoloaded. */
const WPPILOT_REFUSED_STATE_OPTION = 'wppilot_refused_state';

/** The ability name on the row that counts a day's refusals past WPPILOT_REFUSED_DAILY_ROWS. */
const WPPILOT_REFUSED_OVERFLOW_ABILITY = '*';

/**
 * Error codes that do not mean "refused".
 *
 * Held or waiting for a person: Pro's approval queue, a Cloud job approval, the wp-admin approval
 * link and the elicitation prompt. Malformed input: the schema, not a policy, stopped it.
 */
const WPPILOT_REFUSED_IGNORED_CODES = [
    'wppilot_pro_awaiting_approval',
    'wppilot_cloud_approval_required',
    'wppilot_human_confirmation_required',
    'wppilot_confirmation_input_required',
    'ability_invalid_input',
    'rest_invalid_param',
];

/** Transports whose calls are an agent's even with no MCP credential behind the request. */
const WPPILOT_REFUSED_AGENT_TRANSPORTS = ['chat', 'foreign'];

/**
 * After the gate pipeline decided a call: record a refusal, or remember the transport a passed
 * call came through, for a refusal inside execute() that follows.
 */
function wppilot_refused_after_gate(WP_Ability $ability, mixed $input, mixed $gated, string $transport): void
{
    if ($gated instanceof WP_Error) {
        wppilot_refused_record($ability->get_name(), $ability, $gated, $transport, $input);
        return;
    }
    wppilot_refused_transport($ability->get_name(), $transport);
}

/**
 * The transport GoBuildWP's gate passed this ability through in this request, if it did.
 */
function wppilot_refused_transport(string $ability_name, ?string $set = null): string
{
    /** @var array<string, string> $transports */
    static $transports = [];
    if ($set !== null) {
        $transports[$ability_name] = $set;
    }

    return $transports[$ability_name] ?? '';
}

/**
 * `wp_ability_permission_result`, last: record a call the permission check refused.
 *
 * Only observes; the result is returned untouched. Takes whatever the filter passes.
 */
function wppilot_refused_observe_permission(mixed $permission, mixed $ability_name = null, mixed $input = null, mixed $ability = null): mixed
{
    if ($permission === true || !is_string($ability_name) || $ability_name === '') {
        return $permission;
    }
    if (!$permission instanceof WP_Error && $permission !== false) {
        return $permission;
    }
    $error = $permission instanceof WP_Error
        ? $permission
        : new WP_Error('wppilot_permission_denied', __('The ability\'s own permission check refused this call.', domain: 'wppilot'));
    wppilot_refused_record($ability_name, $ability instanceof WP_Ability ? $ability : null, $error, wppilot_refused_transport($ability_name), $input);

    return $permission;
}

/**
 * `wp_before_execute_ability` (first) and `wp_after_execute_ability` (last): which ability is
 * running, for a refusal raised from inside its own callback (the content guard).
 *
 * @return array{name: string, input: mixed}|null
 */
function wppilot_refused_running(?array $set = null, bool $clear = false): ?array
{
    /** @var array{name: string, input: mixed}|null $running */
    static $running = null;
    if ($clear) {
        $running = null;
    } elseif ($set !== null) {
        $running = ['name' => (string) ($set['name'] ?? ''), 'input' => $set['input'] ?? null];
    }

    return $running;
}

function wppilot_refused_track_start(mixed $ability_name = null, mixed $input = null): void
{
    if (is_string($ability_name) && $ability_name !== '') {
        wppilot_refused_running(['name' => $ability_name, 'input' => $input]);
    }
}

function wppilot_refused_track_end(): void
{
    wppilot_refused_running(clear: true);
}

/**
 * Record a refusal raised inside the running ability's callback.
 */
function wppilot_refused_record_running(WP_Error $error): void
{
    $running = wppilot_refused_running();
    if ($running === null || $running['name'] === '') {
        return;
    }
    wppilot_refused_record($running['name'], null, $error, wppilot_refused_transport($running['name']), $running['input']);
}

/**
 * Whether this refusal belongs in the ledger. See the file header for each rule.
 */
function wppilot_refused_should_record(string $ability_name, ?WP_Ability $ability, WP_Error $error, string $transport, mixed $input): bool
{
    if (in_array((string) $error->get_error_code(), WPPILOT_REFUSED_IGNORED_CODES, strict: true)) {
        return false;
    }
    if (wppilot_change_is_suppressed() || wppilot_change_ability_is_meta($ability_name)) {
        return false;
    }
    if ($ability instanceof WP_Ability && (wppilot_ability_is_readonly($ability) || wppilot_ability_call_is_dry_run($ability, $input))) {
        return false;
    }
    if (get_current_user_id() <= 0) {
        return false;
    }
    $agent = function_exists('wppilot_current_agent') ? wppilot_current_agent() : ['method' => 'direct'];

    return ($agent['method'] ?? 'direct') !== 'direct' || in_array($transport, WPPILOT_REFUSED_AGENT_TRANSPORTS, strict: true);
}

/**
 * Record one refused call, once per ability and reason in a request.
 */
function wppilot_refused_record(string $ability_name, ?WP_Ability $ability, WP_Error $error, string $transport, mixed $input): void
{
    if ($ability === null && function_exists('wp_get_ability')) {
        $found = wp_get_ability($ability_name);
        $ability = $found instanceof WP_Ability ? $found : null;
    }
    if (!wppilot_refused_should_record($ability_name, $ability, $error, $transport, $input)) {
        return;
    }
    // The legacy adapter checks permission before it runs a call and execute() checks it again,
    // and one call can reach two of the observers above; it is still one refusal.
    if (!wppilot_refused_first_in_request($ability_name . '|' . (string) $error->get_error_code())) {
        return;
    }

    wppilot_refused_store(wppilot_refused_row($ability_name, $ability, $error, $transport, $input), time());
}

function wppilot_refused_first_in_request(?string $key = null, bool $reset = false): bool
{
    /** @var array<string, true> $seen */
    static $seen = [];
    if ($reset) {
        $seen = [];
        return true;
    }
    if ($key === null || isset($seen[$key])) {
        return false;
    }
    $seen[$key] = true;

    return true;
}

/**
 * A refused row as it is first recorded. The input itself is never kept.
 *
 * @return array<string, mixed>
 */
function wppilot_refused_row(string $ability_name, ?WP_Ability $ability, WP_Error $error, string $transport, mixed $input): array
{
    $user = wp_get_current_user();
    $now = gmdate('c');

    return [
        'kind' => WPPILOT_REFUSED_KIND,
        'id' => wp_generate_uuid4(),
        'ability' => $ability_name,
        'risk' => $ability instanceof WP_Ability ? wppilot_ability_risk($ability) : '',
        'recorded_at' => $now,
        'user' => ['id' => (int) $user->ID, 'login' => (string) $user->user_login],
        'agent' => function_exists('wppilot_current_agent') ? wppilot_current_agent() : [],
        'transport' => $transport,
        'refusal' => [
            'code' => substr((string) $error->get_error_code(), 0, 100),
            'message' => wppilot_refused_message($error),
        ],
        'input_sha256' => function_exists('wppilot_confirmation_input_hash')
            ? wppilot_confirmation_input_hash($input)
            : hash('sha256', (string) wp_json_encode($input)),
        'rollback' => [
            'reversible' => false,
            'reason' => 'A refused call: it did not run, so there is nothing to undo.',
        ],
        'rolled_back' => false,
        'refused_repeats' => 1,
        'refused_last_at' => $now,
    ];
}

/**
 * The refusal's message as the ledger keeps it: plain text, email addresses masked, trimmed.
 */
function wppilot_refused_message(WP_Error $error): string
{
    $message = trim((string) preg_replace('/\s+/', ' ', wp_strip_all_tags((string) $error->get_error_message())));
    if (function_exists('wppilot_mask_emails')) {
        $message = wppilot_mask_emails($message);
    }
    if (strlen($message) <= WPPILOT_REFUSED_MESSAGE_MAX) {
        return $message;
    }
    $cut = function_exists('mb_substr') ? mb_substr($message, 0, WPPILOT_REFUSED_MESSAGE_MAX - 3) : substr($message, 0, WPPILOT_REFUSED_MESSAGE_MAX - 3);

    return rtrim($cut) . '...';
}

/**
 * Record a refused row, or count it on a row already collecting its repeats.
 *
 * Runs under the ledger lock, so two requests refusing at once neither both open a row nor lose a
 * repeat. Returns the id of the row that holds this refusal.
 *
 * @param array<string, mixed> $row From wppilot_refused_row().
 */
function wppilot_refused_store(array $row, int $now): string
{
    return (string) wppilot_with_change_log_lock(static function () use ($row, $now): string {
        if (function_exists('wp_cache_delete')) {
            wp_cache_delete(WPPILOT_REFUSED_STATE_OPTION, 'options');
        }
        $state = wppilot_refused_state($now);
        $day = gmdate('Y-m-d', $now);
        $agent = is_array($row['agent'] ?? null) ? $row['agent'] : [];
        $refusal = is_array($row['refusal'] ?? null) ? $row['refusal'] : [];
        $user = is_array($row['user'] ?? null) ? $row['user'] : [];
        $key = hash('sha256', implode("\n", [
            (string) ($row['ability'] ?? ''),
            (string) ($refusal['code'] ?? ''),
            (string) (int) ($user['id'] ?? 0),
            (string) ($agent['credential'] ?? ''),
            (string) ($agent['client'] ?? ''),
        ]));
        $overflow_key = 'overflow|' . $day;

        foreach ([$key, $overflow_key] as $open_key) {
            $open = $state['open'][$open_key] ?? null;
            if ($open === null) {
                continue;
            }
            $counted = wppilot_refused_count_repeat((string) $open['id'], $now);
            if ($counted) {
                update_option(WPPILOT_REFUSED_STATE_OPTION, $state, autoload: false);
                return (string) $open['id'];
            }
            // The row is gone (pruned, or the ledger was cleared); a new one is opened below.
            unset($state['open'][$open_key]);
        }

        if ($state['rows'] >= WPPILOT_REFUSED_DAILY_ROWS) {
            $row = wppilot_refused_overflow_row($row);
            $key = $overflow_key;
        } else {
            $state['rows']++;
        }
        $state['day'] = $day;
        $state['open'][$key] = ['id' => (string) $row['id'], 'first' => $now];
        update_option(WPPILOT_REFUSED_STATE_OPTION, $state, autoload: false);
        wppilot_store_change($row);

        return (string) $row['id'];
    });
}

/**
 * The stored state for $now: today's row count, and only the rows still inside their window.
 *
 * @return array{day: string, rows: int, open: array<string, array{id: string, first: int}>}
 */
function wppilot_refused_state(int $now): array
{
    /** @var mixed $stored */
    $stored = get_option(WPPILOT_REFUSED_STATE_OPTION, default_value: []);
    $stored = is_array($stored) ? $stored : [];
    $day = gmdate('Y-m-d', $now);
    $open = [];
    $stored_open = is_array($stored['open'] ?? null) ? $stored['open'] : [];
    foreach ($stored_open as $key => $entry) {
        if (!is_string($key) || !is_array($entry) || !is_string($entry['id'] ?? null)) {
            continue;
        }
        $first = (int) ($entry['first'] ?? 0);
        // A summary row counts the rest of its own day, however long that is, and no other.
        $overflow = str_starts_with($key, 'overflow|');
        if ($overflow ? $key === 'overflow|' . $day : ($now - $first < WPPILOT_REFUSED_COLLAPSE_SECONDS && $first <= $now)) {
            $open[$key] = ['id' => $entry['id'], 'first' => $first];
        }
    }

    return [
        'day' => $day,
        'rows' => ($stored['day'] ?? '') === $day ? max(0, (int) ($stored['rows'] ?? 0)) : 0,
        'open' => $open,
    ];
}

/**
 * Count one more refusal on an existing refused row. False when the row is not there any more.
 */
function wppilot_refused_count_repeat(string $id, int $now): bool
{
    $entry = $id !== '' ? wppilot_get_change($id) : null;
    if ($entry === null || ($entry['kind'] ?? '') !== WPPILOT_REFUSED_KIND) {
        return false;
    }
    // Both keys are left out of the row's hash (WPPILOT_LEDGER_CHAIN_UNSEALED_KEYS), so counting
    // a repeat does not break the chain; what was refused, when first and why stays sealed.
    $entry['refused_repeats'] = max(1, (int) ($entry['refused_repeats'] ?? 1)) + 1;
    $entry['refused_last_at'] = gmdate('c', $now);

    return wppilot_replace_change($id, $entry);
}

/**
 * The day's summary row, opened by the first refusal past WPPILOT_REFUSED_DAILY_ROWS.
 *
 * @param array<string, mixed> $row
 * @return array<string, mixed>
 */
function wppilot_refused_overflow_row(array $row): array
{
    $row['ability'] = WPPILOT_REFUSED_OVERFLOW_ABILITY;
    $row['risk'] = '';
    $row['user'] = ['id' => 0, 'login' => ''];
    $row['agent'] = [];
    $row['transport'] = '';
    $row['input_sha256'] = '';
    $row['refusal'] = [
        'code' => 'wppilot_refusals_over_daily_limit',
        'message' => sprintf(
            'More than %d calls were refused today (UTC). The rest of the day\'s refusals, from any agent and ability, are counted on this row instead of listed one by one.',
            WPPILOT_REFUSED_DAILY_ROWS,
        ),
    ];

    return $row;
}

/** @param array<string, mixed> $entry */
function wppilot_change_is_refused(array $entry): bool
{
    return ($entry['kind'] ?? 'change') === WPPILOT_REFUSED_KIND;
}

function wppilot_refused_register_hooks(): void
{
    // Last, so the result seen is the one execute() and the adapters act on.
    add_filter('wp_ability_permission_result', callback: 'wppilot_refused_observe_permission', priority: PHP_INT_MAX, accepted_args: 4);
    add_action('wp_before_execute_ability', callback: 'wppilot_refused_track_start', priority: 0, accepted_args: 2);
    add_action('wp_after_execute_ability', callback: 'wppilot_refused_track_end', priority: PHP_INT_MAX, accepted_args: 0);
}
