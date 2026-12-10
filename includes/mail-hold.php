<?php

// SPDX-FileCopyrightText: 2026 GoBuildWP <dev@gobuildwp.com>
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

/**
 * Hold outgoing email while an agent is working.
 *
 * An agent call can make WordPress send mail: a password reset, a WooCommerce order note, a form
 * plugin's autoresponder, a newsletter plugin's "send now". With this switch on (the default), any
 * wp_mail() made during an agent request, or inside any ability execution, is not sent. It is
 * stored in a held queue instead, and a person releases or discards it on GoBuildWP > Held email.
 *
 * - Only agent work is held: a request whose agent identity is not `direct` (an MCP request, a
 *   token call, stdio `wp wppilot mcp serve`), or a call made while an ability is executing (Chat,
 *   core's run endpoint, a replayed approval). Mail from wp-admin, cron and visitors is untouched.
 * - wp_mail() answers true for a held mail, so the code that sent it carries on.
 * - Agents can list held mail (wppilot/list-held-mails, read only). Nothing an agent can call
 *   releases it: release and discard are admin-post handlers behind the manage check and a nonce.
 * - Held mail lasts WPPILOT_HELD_MAIL_TTL (7 days). Expired mail is discarded and logged, never
 *   sent.
 * - Every hold, release, discard and expiry is written to the approval log.
 *
 * Storage: one non-autoloaded option per mail (wppilot_held_mail_<id>) plus a small index
 * (wppilot_held_mail_index), so the index stays cheap to read and a large body is loaded only when
 * someone opens or releases that mail.
 */

if (!defined('ABSPATH')) {
    exit();
}

const WPPILOT_HOLD_AGENT_MAIL_OPTION = 'wppilot_hold_agent_mail';

const WPPILOT_HELD_MAIL_INDEX_OPTION = 'wppilot_held_mail_index';

const WPPILOT_HELD_MAIL_PREFIX = 'wppilot_held_mail_';

const WPPILOT_HELD_MAIL_PRUNE_HOOK = 'wppilot_held_mail_prune';

/** Held mail is discarded (never sent) after this many seconds. */
const WPPILOT_HELD_MAIL_TTL = 7 * 86400;

/** The queue never grows past this many mails; a mail over the cap is refused, not sent. */
const WPPILOT_HELD_MAIL_MAX = 200;

/** A mail whose subject, body and headers together are larger than this is refused, not sent. */
const WPPILOT_HELD_MAIL_MAX_BYTES = 1048576;

/** The approval log's detail column holds this many characters. */
const WPPILOT_HELD_MAIL_LOG_DETAIL_MAX = 255;

/**
 * Whether the hold is switched on. On by default; only an explicit off value turns it off.
 */
function wppilot_hold_agent_mail_enabled(): bool
{
    /** @var mixed $stored */
    $stored = get_option(WPPILOT_HOLD_AGENT_MAIL_OPTION, '1');

    return !in_array($stored, ['0', 0, false, ''], strict: true);
}

function wppilot_hold_agent_mail_set_enabled(bool $enabled): void
{
    update_option(WPPILOT_HOLD_AGENT_MAIL_OPTION, $enabled ? '1' : '0', autoload: true);
}

/**
 * How many ability executions are running in this request. Moved by the before/after hooks.
 */
function wppilot_held_mail_depth(int $change = 0): int
{
    static $depth = 0;
    $depth = max(0, $depth + $change);

    return $depth;
}

function wppilot_held_mail_enter_ability(): void
{
    wppilot_held_mail_depth(1);
}

function wppilot_held_mail_leave_ability(): void
{
    wppilot_held_mail_depth(-1);
}

/**
 * Whether a release is sending right now, so the hold lets that one mail through.
 */
function wppilot_held_mail_bypass(?bool $set = null): bool
{
    static $bypass = false;
    if ($set !== null) {
        $bypass = $set;
    }

    return $bypass;
}

/**
 * The agent method for this request, `direct` when nothing identified an agent.
 */
function wppilot_held_mail_agent_method(): string
{
    if (!function_exists('wppilot_current_agent')) {
        return 'direct';
    }

    return (string) (wppilot_current_agent()['method'] ?? 'direct');
}

/**
 * The decision, with every input passed in.
 */
function wppilot_held_mail_should_hold(bool $enabled, string $agent_method, int $depth, bool $bypass): bool
{
    if (!$enabled || $bypass) {
        return false;
    }

    return ($agent_method !== '' && $agent_method !== 'direct') || $depth > 0;
}

/**
 * Normalise wp_mail()'s arguments to the shape the queue stores.
 *
 * @param array<array-key, mixed> $atts
 * @return array{to: list<string>, subject: string, message: string, headers: list<string>, attachments: list<string>}
 */
function wppilot_held_mail_normalise(array $atts): array
{
    $list = static function (mixed $value, bool $split_commas): array {
        if (is_string($value)) {
            $value = $split_commas ? explode(',', $value) : (preg_split('/\r\n|\r|\n/', $value) ?: []);
        }
        $out = [];
        foreach (is_array($value) ? $value : [] as $key => $item) {
            if (!is_scalar($item)) {
                continue;
            }
            // wp_mail() takes headers as a list of lines or as name => value pairs.
            $line = is_string($key) ? $key . ': ' . (string) $item : (string) $item;
            $line = trim($line);
            if ($line !== '') {
                $out[] = $line;
            }
        }

        return $out;
    };

    return [
        'to' => $list($atts['to'] ?? [], true),
        'subject' => is_scalar($atts['subject'] ?? null) ? (string) $atts['subject'] : '',
        'message' => is_scalar($atts['message'] ?? null) ? (string) $atts['message'] : '',
        'headers' => $list($atts['headers'] ?? [], false),
        'attachments' => $list($atts['attachments'] ?? [], false),
    ];
}

/**
 * The index of held mail, keyed by id. Expired entries are still listed; prune removes them.
 *
 * @return array<string, array{created_at: int, expires_at: int, to: string, subject: string, agent: string, ability: string, user_id: int, attachments: int, bytes: int}>
 */
function wppilot_held_mail_index(): array
{
    /** @var mixed $stored */
    $stored = get_option(WPPILOT_HELD_MAIL_INDEX_OPTION, []);
    $index = [];
    foreach (is_array($stored) ? $stored : [] as $id => $entry) {
        if (!is_array($entry) || !is_string($id) || preg_match('/^[a-f0-9]{20}$/', $id) !== 1) {
            continue;
        }
        $index[$id] = [
            'created_at' => (int) ($entry['created_at'] ?? 0),
            'expires_at' => (int) ($entry['expires_at'] ?? 0),
            'to' => (string) ($entry['to'] ?? ''),
            'subject' => (string) ($entry['subject'] ?? ''),
            'agent' => (string) ($entry['agent'] ?? ''),
            'ability' => (string) ($entry['ability'] ?? ''),
            'user_id' => (int) ($entry['user_id'] ?? 0),
            'attachments' => (int) ($entry['attachments'] ?? 0),
            'bytes' => (int) ($entry['bytes'] ?? 0),
        ];
    }
    uasort($index, static fn(array $a, array $b): int => $b['created_at'] <=> $a['created_at']);

    return $index;
}

/**
 * Change the index under a lock, so two requests holding mail at once do not drop each other's.
 *
 * @param callable(array<string, array<string, mixed>>): array<string, array<string, mixed>> $change
 */
function wppilot_held_mail_change_index(callable $change): void
{
    $write = static function () use ($change): void {
        update_option(WPPILOT_HELD_MAIL_INDEX_OPTION, $change(wppilot_held_mail_index()), autoload: false);
    };
    if (function_exists('wppilot_confirmation_locked')) {
        wppilot_confirmation_locked(WPPILOT_HELD_MAIL_INDEX_OPTION, $write);
        return;
    }
    $write();
}

/**
 * One held mail, or null when it is gone.
 *
 * @return array{to: list<string>, subject: string, message: string, headers: list<string>, attachments: list<string>}|null
 */
function wppilot_held_mail_get(string $id): ?array
{
    if (preg_match('/^[a-f0-9]{20}$/', $id) !== 1) {
        return null;
    }
    /** @var mixed $stored */
    $stored = get_option(WPPILOT_HELD_MAIL_PREFIX . $id, null);

    return is_array($stored) ? wppilot_held_mail_normalise($stored) : null;
}

/**
 * Who and what the hold credits a mail to.
 *
 * @return array{agent: string, ability: string, user_id: int}
 */
function wppilot_held_mail_origin(): array
{
    $agent = function_exists('wppilot_current_agent') ? wppilot_current_agent() : [];
    $label = trim((string) ($agent['label'] ?? '') . ' ' . (string) ($agent['client'] ?? ''));

    return [
        'agent' => $label !== '' ? $label : (string) ($agent['method'] ?? 'direct'),
        'ability' => (string) ($GLOBALS['wppilot_held_mail_ability'] ?? ''),
        'user_id' => function_exists('get_current_user_id') ? (int) get_current_user_id() : 0,
    ];
}

/**
 * Put a mail in the queue.
 *
 * @param array<array-key, mixed> $atts wp_mail() arguments.
 * @param array{agent?: string, ability?: string, user_id?: int} $origin
 * @return string|WP_Error The new id, or why it was refused.
 */
function wppilot_held_mail_store(array $atts, array $origin = [], ?int $now = null): string|WP_Error
{
    $mail = wppilot_held_mail_normalise($atts);
    $bytes = strlen($mail['subject']) + strlen($mail['message']) + strlen(implode("\n", $mail['headers']));
    if ($bytes > WPPILOT_HELD_MAIL_MAX_BYTES) {
        return new WP_Error('wppilot_held_mail_too_large', 'Too large to hold, so it was not sent.');
    }
    if (count(wppilot_held_mail_index()) >= WPPILOT_HELD_MAIL_MAX) {
        return new WP_Error('wppilot_held_mail_full', 'The held email queue is full, so it was not sent.');
    }

    $now ??= time();
    $id = bin2hex(random_bytes(10));
    add_option(WPPILOT_HELD_MAIL_PREFIX . $id, $mail, '', false);
    $entry = [
        'created_at' => $now,
        'expires_at' => $now + WPPILOT_HELD_MAIL_TTL,
        'to' => wppilot_held_mail_clip(implode(', ', $mail['to']), 255),
        'subject' => wppilot_held_mail_clip($mail['subject'], 255),
        'agent' => wppilot_held_mail_clip((string) ($origin['agent'] ?? ''), 191),
        'ability' => wppilot_held_mail_clip((string) ($origin['ability'] ?? ''), 191),
        'user_id' => max(0, (int) ($origin['user_id'] ?? 0)),
        'attachments' => count($mail['attachments']),
        'bytes' => $bytes,
    ];
    wppilot_held_mail_change_index(static function (array $index) use ($id, $entry): array {
        $index[$id] = $entry;
        return $index;
    });

    return $id;
}

function wppilot_held_mail_clip(string $value, int $max): string
{
    $value = trim((string) preg_replace('/[\x00-\x1F\x7F]+/', ' ', $value));

    return function_exists('mb_substr') ? mb_substr($value, 0, $max) : substr($value, 0, $max);
}

/**
 * Remove a mail from the queue without sending it.
 */
function wppilot_held_mail_forget(string $id): void
{
    delete_option(WPPILOT_HELD_MAIL_PREFIX . $id);
    wppilot_held_mail_change_index(static function (array $index) use ($id): array {
        unset($index[$id]);
        return $index;
    });
}

/**
 * Write one queue event to the approval log, when the log is loaded.
 *
 * The detail is stored as data (recipients, subject, reason code), not as a sentence, so the
 * Approvals screen can say it in the admin's language: wppilot_held_mail_log_detail_text().
 *
 * @param array<string, mixed> $entry
 * @param string $reason A reason code: 'expired', 'too_large' or 'full'. Empty when there is none.
 */
function wppilot_held_mail_log(string $event, array $entry, int $actor_id = 0, string $reason = ''): void
{
    if (!function_exists('wppilot_approval_log_record')) {
        return;
    }
    wppilot_approval_log_record($event, [
        'ability' => (string) ($entry['ability'] ?? ''),
        'user_id' => (int) ($entry['user_id'] ?? 0),
        'actor_id' => $actor_id,
        'agent' => (string) ($entry['agent'] ?? ''),
        'detail' => wppilot_held_mail_log_detail((string) ($entry['to'] ?? ''), (string) ($entry['subject'] ?? ''), $reason),
    ]);
}

/**
 * The approval log detail for a mail event: a small JSON object.
 *
 * The column is 255 characters and a clipped JSON string would not decode, so the subject, then
 * the recipients, are shortened until the whole object fits.
 */
function wppilot_held_mail_log_detail(string $to, string $subject, string $reason = ''): string
{
    $fields = ['to' => wppilot_held_mail_clip($to, max: 255), 'subject' => wppilot_held_mail_clip($subject, max: 255)];
    if ($reason !== '') {
        $fields['reason'] = wppilot_held_mail_clip($reason, max: 32);
    }
    $length = static fn(string $value): int => function_exists('mb_strlen') ? mb_strlen($value) : strlen($value);
    $encode = static fn(array $value): string => (string) json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    foreach (['subject', 'to'] as $key) {
        while (($over = $length($encode($fields)) - WPPILOT_HELD_MAIL_LOG_DETAIL_MAX) > 0 && $fields[$key] !== '') {
            $fields[$key] = wppilot_held_mail_clip($fields[$key], max(0, $length($fields[$key]) - $over));
        }
    }

    return $encode($fields);
}

/**
 * The approval log detail of a mail event, in the reader's language. For wp-admin only.
 *
 * Reads the JSON detail written by wppilot_held_mail_log(), and the English sentence rows logged
 * before it ("[reason sentence ]To <recipients>: <subject>"). Anything else comes back unchanged.
 */
function wppilot_held_mail_log_detail_text(string $detail): string
{
    $reasons = [
        'expired' => ['Not sent: held for 7 days with no decision.', __('Not sent: held for 7 days with no decision.', domain: 'wppilot')],
        'too_large' => ['Too large to hold, so it was not sent.', __('Too large to hold, so it was not sent.', domain: 'wppilot')],
        'full' => ['The held email queue is full, so it was not sent.', __('The held email queue is full, so it was not sent.', domain: 'wppilot')],
    ];
    $sentence = static function (string $to, string $subject, string $reason) use ($reasons): string {
        /* translators: 1: the email's recipient addresses, 2: the email's subject line. */
        $summary = trim(sprintf(__('To %1$s: %2$s', domain: 'wppilot'), $to, $subject));
        if ($reason === '') {
            return $summary;
        }

        return ($reasons[$reason][1] ?? $reason) . ' ' . $summary;
    };

    $data = str_starts_with($detail, '{') ? json_decode($detail, associative: true) : null;
    if (is_array($data) && is_string($data['to'] ?? null) && is_string($data['subject'] ?? null)) {
        return $sentence($data['to'], $data['subject'], is_string($data['reason'] ?? null) ? $data['reason'] : '');
    }

    // Rows written before 2026-12: an English sentence.
    $reason = '';
    $rest = $detail;
    foreach ($reasons as $code => [$english]) {
        if (str_starts_with($rest, $english . ' ')) {
            $reason = $code;
            $rest = substr($rest, strlen($english) + 1);
            break;
        }
    }
    if (preg_match('/^To (.*?):(?: (.*))?$/s', $rest, $m) === 1) {
        return $sentence($m[1], $m[2] ?? '', $reason);
    }

    return $detail;
}

/**
 * pre_wp_mail: hold agent mail instead of sending it.
 *
 * @param mixed                   $short_circuit Null to let wp_mail() send.
 * @param array<array-key, mixed> $atts
 * @return mixed True when held, false when refused, or the incoming value.
 */
function wppilot_held_mail_pre_wp_mail(mixed $short_circuit, mixed $atts = []): mixed
{
    if ($short_circuit !== null) {
        return $short_circuit;
    }
    $hold = wppilot_held_mail_should_hold(
        wppilot_hold_agent_mail_enabled(),
        wppilot_held_mail_agent_method(),
        wppilot_held_mail_depth(),
        wppilot_held_mail_bypass(),
    );
    if (!$hold) {
        return $short_circuit;
    }

    $origin = wppilot_held_mail_origin();
    $atts = is_array($atts) ? $atts : [];
    $result = wppilot_held_mail_store($atts, $origin);
    $mail = wppilot_held_mail_normalise($atts);
    $entry = array_merge($origin, ['to' => implode(', ', $mail['to']), 'subject' => $mail['subject']]);
    if ($result instanceof WP_Error) {
        // The reason is logged as a code (too_large, full); the message stays English for the WP_Error.
        wppilot_held_mail_log('mail-refused', $entry, reason: str_replace('wppilot_held_mail_', '', (string) $result->get_error_code()));
        return false;
    }
    wppilot_held_mail_log('mail-held', $entry);
    wppilot_held_mail_held_count(1);
    if (function_exists('wp_next_scheduled') && !wp_next_scheduled(WPPILOT_HELD_MAIL_PRUNE_HOOK)) {
        wp_schedule_event(time() + HOUR_IN_SECONDS, 'daily', WPPILOT_HELD_MAIL_PRUNE_HOOK);
    }

    return true;
}

/**
 * How many mails this request has held. A caller compares the count before and after its own
 * wp_mail() call, because a held mail makes wp_mail() return true without sending anything.
 */
function wppilot_held_mail_held_count(int $change = 0): int
{
    static $count = 0;
    $count += $change;
    return $count;
}

/**
 * Discard every expired mail. Never sends.
 *
 * @return int How many were discarded.
 */
function wppilot_held_mail_prune(?int $now = null): int
{
    $now ??= time();
    $expired = array_filter(wppilot_held_mail_index(), static fn(array $entry): bool => $entry['expires_at'] < $now);
    foreach ($expired as $id => $entry) {
        wppilot_held_mail_forget($id);
        wppilot_held_mail_log('mail-expired', $entry, reason: 'expired');
    }
    if (wppilot_held_mail_index() === [] && function_exists('wp_clear_scheduled_hook')) {
        wp_clear_scheduled_hook(WPPILOT_HELD_MAIL_PRUNE_HOOK);
    }

    return count($expired);
}

/**
 * Send one held mail, with the hold stepped aside for that one call.
 *
 * Refused, and left in the queue, when an attachment file is gone: sending it without would not
 * be the mail that was held.
 *
 * @return true|WP_Error
 */
function wppilot_held_mail_release(string $id, int $actor_id): bool|WP_Error
{
    $index = wppilot_held_mail_index();
    $mail = wppilot_held_mail_get($id);
    if (!isset($index[$id]) || $mail === null) {
        return new WP_Error('wppilot_held_mail_missing', __('That email is no longer held.', domain: 'wppilot'));
    }
    if ($index[$id]['expires_at'] < time()) {
        wppilot_held_mail_prune();
        return new WP_Error('wppilot_held_mail_expired', __('That email expired and was discarded.', domain: 'wppilot'));
    }
    $missing = array_values(array_filter($mail['attachments'], static fn(string $path): bool => !is_file($path)));
    if ($missing !== []) {
        return new WP_Error(
            'wppilot_held_mail_attachment_missing',
            sprintf(
                /* translators: %s: comma-separated file names of the missing attachments. */
                __('An attachment is no longer on the server, so it was not sent: %s', domain: 'wppilot'),
                implode(', ', array_map('basename', $missing)),
            ),
        );
    }

    wppilot_held_mail_bypass(true);
    try {
        $sent = wp_mail($mail['to'], $mail['subject'], $mail['message'], $mail['headers'], $mail['attachments']);
    } finally {
        wppilot_held_mail_bypass(false);
    }
    if (!$sent) {
        return new WP_Error('wppilot_held_mail_send_failed', 'WordPress could not send it. It is still held.');
    }
    wppilot_held_mail_forget($id);
    wppilot_held_mail_log('mail-released', $index[$id], $actor_id);

    return true;
}

/**
 * Drop one held mail without sending it.
 */
function wppilot_held_mail_discard(string $id, int $actor_id): bool
{
    $index = wppilot_held_mail_index();
    if (!isset($index[$id])) {
        return false;
    }
    wppilot_held_mail_forget($id);
    wppilot_held_mail_log('mail-discarded', $index[$id], $actor_id);

    return true;
}

/**
 * Remember which ability is running, so a held mail names it.
 */
function wppilot_held_mail_before_ability(mixed $ability_name = ''): void
{
    wppilot_held_mail_enter_ability();
    if (is_string($ability_name) && $ability_name !== '') {
        $GLOBALS['wppilot_held_mail_ability'] = $ability_name;
    }
}

function wppilot_held_mail_after_ability(): void
{
    wppilot_held_mail_leave_ability();
}

/**
 * Settings > Agent email.
 */
function wppilot_held_mail_register_setting(mixed $sections): mixed
{
    if (!is_array($sections)) {
        return $sections;
    }
    $sections[] = [
        'id' => 'wppilot-held-mail',
        'title' => __('Agent email', domain: 'wppilot'),
        'description' => __('What happens to email that WordPress sends while an agent is working.', domain: 'wppilot'),
        'fields' => [
            [
                'type' => 'toggle',
                'name' => WPPILOT_HOLD_AGENT_MAIL_OPTION,
                'label' => __('Hold email sent during agent work', domain: 'wppilot'),
                'help' => __(
                    'On: email that an agent call makes WordPress send is held under GoBuildWP > Held email until a person sends or discards it. Held email is discarded after 7 days, never sent. Email from wp-admin, visitors and scheduled tasks is not held.',
                    domain: 'wppilot',
                ),
                'value' => wppilot_hold_agent_mail_enabled(),
            ],
        ],
        'save' => 'wppilot_held_mail_save_setting',
    ];

    return $sections;
}

/**
 * @param array<string, mixed> $post
 */
function wppilot_held_mail_save_setting(array $post): void
{
    // An unchecked checkbox is absent from the POST entirely.
    wppilot_hold_agent_mail_set_enabled(($post[WPPILOT_HOLD_AGENT_MAIL_OPTION] ?? null) !== null);
}

function wppilot_held_mail_register_hooks(): void
{
    // Late, so a mail another plugin already short-circuited (a test-mode SMTP plugin) stays theirs.
    add_filter('pre_wp_mail', 'wppilot_held_mail_pre_wp_mail', 99, 2);
    add_action('wp_before_execute_ability', 'wppilot_held_mail_before_ability', 1, 1);
    add_action('wp_after_execute_ability', 'wppilot_held_mail_after_ability', 99, 0);
    add_action(WPPILOT_HELD_MAIL_PRUNE_HOOK, static function (): void {
        wppilot_held_mail_prune();
    });
    add_filter('wppilot_settings_sections', 'wppilot_held_mail_register_setting');
}
