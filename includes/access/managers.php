<?php

// SPDX-FileCopyrightText: 2026 GoBuildWP <dev@gobuildwp.com>
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

/**
 * Management access: which administrators may manage GoBuildWP in wp-admin.
 *
 * By default every administrator can (super admins on multisite), as before. Setting a list on
 * Settings > Management access, or `define('WPPILOT_MANAGERS', '1, jane')` in wp-config.php (user
 * IDs or logins, comma or space separated), narrows that to the people listed. The constant wins
 * over the screen and locks it, like the other wp-config locks (includes/config-locks.php).
 *
 * What a person who is not listed loses: every GoBuildWP screen, settings form and admin-post or
 * admin-ajax handler (connections, tokens, OAuth consent, approvals, held email, settings,
 * export/import). The GoBuildWP menu is hidden for them.
 *
 * What it does not change: the permission check abilities run (wppilot_permission_callback), so a
 * connection made before the list existed keeps working until it is revoked; WP-CLI; and
 * WordPress's own plugin screen, where any administrator can still deactivate or delete plugins.
 */

if (!defined('ABSPATH')) {
    exit();
}

const WPPILOT_MANAGERS_OPTION = 'wppilot_managers';

const WPPILOT_MANAGERS_CONSTANT = 'WPPILOT_MANAGERS';

const WPPILOT_MANAGERS_SAVE_ACTION = 'wppilot_managers_save';

/**
 * Split a list of user IDs or logins. Empty entries are dropped; order is kept; duplicates go.
 *
 * @return list<string>
 */
function wppilot_managers_parse(mixed $raw): array
{
    if (is_int($raw)) {
        $raw = (string) $raw;
    }
    $items = is_array($raw) ? $raw : (is_string($raw) ? (preg_split('/[\s,;]+/', $raw) ?: []) : []);
    $out = [];
    foreach ($items as $item) {
        if (!is_scalar($item)) {
            continue;
        }
        $item = trim((string) $item);
        if ($item !== '' && !in_array($item, $out, strict: true)) {
            $out[] = $item;
        }
    }

    return $out;
}

/**
 * Whether wp-config.php sets the list.
 */
function wppilot_managers_locked(): bool
{
    return defined(WPPILOT_MANAGERS_CONSTANT);
}

/**
 * The list in force: from the constant when defined, else the saved option.
 *
 * @return list<string>
 */
function wppilot_managers_entries(): array
{
    if (wppilot_managers_locked()) {
        return wppilot_managers_parse(constant(WPPILOT_MANAGERS_CONSTANT));
    }

    return wppilot_managers_parse(get_option(WPPILOT_MANAGERS_OPTION, []));
}

/**
 * Whether one entry names this user: a number is a user ID, anything else a login.
 */
function wppilot_managers_entry_matches(string $entry, int $user_id, string $login): bool
{
    if (ctype_digit($entry)) {
        return $user_id > 0 && (int) $entry === $user_id;
    }

    return $login !== '' && strtolower($entry) === strtolower($login);
}

/**
 * Whether a list lets this user manage GoBuildWP. An empty list lets everyone through; whether
 * the user is an administrator at all is a separate check.
 *
 * @param list<string> $entries
 */
function wppilot_managers_allows(array $entries, int $user_id, string $login): bool
{
    if ($entries === []) {
        return true;
    }
    foreach ($entries as $entry) {
        if (wppilot_managers_entry_matches($entry, $user_id, $login)) {
            return true;
        }
    }

    return false;
}

/**
 * Whether the current user may manage GoBuildWP in wp-admin: an administrator, and on the list
 * when there is one.
 */
function wppilot_current_user_is_manager(): bool
{
    if (!wppilot_current_user_can_manage()) {
        return false;
    }
    $user = wp_get_current_user();

    return wppilot_managers_allows(
        wppilot_managers_entries(),
        (int) ($user->ID ?? 0),
        (string) ($user->user_login ?? ''),
    );
}

/**
 * Whether a wp-admin request is for a GoBuildWP screen or handler.
 *
 * @param array<array-key, mixed> $query   $_GET
 * @param array<array-key, mixed> $request $_REQUEST
 */
function wppilot_managers_request_is_ours(string $script, array $query, array $request): bool
{
    $ours = static fn(mixed $value): bool => is_string($value)
        && preg_match('/^(wppilot|gobuildwp)[_-]/i', $value) === 1;

    if (in_array($script, ['admin-post.php', 'admin-ajax.php'], strict: true)) {
        return $ours($request['action'] ?? null);
    }

    return $ours($query['page'] ?? null);
}

/**
 * Whether the request is the emergency stop: pausing every agent stays open to every
 * administrator, because whoever spots an agent misbehaving may not be on the list. Resuming
 * is a management decision and is not exempt.
 *
 * @param array<array-key, mixed> $query $_GET
 */
function wppilot_managers_request_is_pause(string $script, array $query): bool
{
    return $script === 'admin-post.php'
        && ($query['action'] ?? null) === 'wppilot_agents_pause'
        && ($query['wppilot_target'] ?? null) === 'on';
}

/**
 * admin_init: refuse GoBuildWP screens and handlers to administrators who are not on the list.
 */
function wppilot_managers_guard(): void
{
    if (!wppilot_current_user_can_manage() || wppilot_current_user_is_manager()) {
        return;
    }
    $script = basename((string) ($GLOBALS['pagenow'] ?? ''));
    // phpcs:ignore WordPress.Security.NonceVerification -- Routing only; nothing is read beyond the page or action name.
    if (!wppilot_managers_request_is_ours($script, wp_unslash($_GET), wp_unslash($_REQUEST))) {
        return;
    }
    // phpcs:ignore WordPress.Security.NonceVerification -- Routing only; the handler checks its nonce.
    if (wppilot_managers_request_is_pause($script, wp_unslash($_GET))) {
        return;
    }
    wp_die(
        esc_html__('Only the people listed under GoBuildWP > Settings > Management access can manage GoBuildWP on this site.', domain: 'wppilot'),
        esc_html__('Not allowed', domain: 'wppilot'),
        ['response' => 403],
    );
}

/**
 * admin_menu, late: hide the GoBuildWP menu from administrators who are not on the list.
 */
function wppilot_managers_hide_menu(): void
{
    if (wppilot_current_user_can_manage() && !wppilot_current_user_is_manager()) {
        remove_menu_page('wppilot-connect');
    }
}

/**
 * Resolve the entries a person typed to user IDs, refusing anything that would lock them out.
 *
 * @param list<string> $entries
 * @return list<int>|WP_Error
 */
function wppilot_managers_resolve(array $entries, int $current_user_id): array|WP_Error
{
    $ids = [];
    foreach ($entries as $entry) {
        $user = ctype_digit($entry) ? get_userdata((int) $entry) : get_user_by('login', $entry);
        if (!$user instanceof WP_User) {
            return new WP_Error('wppilot_managers_unknown', sprintf(
                /* translators: %s: the user login or ID that was typed. */
                __('No user "%s" on this site.', domain: 'wppilot'),
                $entry,
            ));
        }
        if (!wppilot_user_can_manage($user)) {
            return new WP_Error('wppilot_managers_not_admin', sprintf(
                /* translators: %s: a user login. */
                __('%s is not an administrator.', domain: 'wppilot'),
                $user->user_login,
            ));
        }
        $ids[] = (int) $user->ID;
    }
    $ids = array_values(array_unique($ids));
    if ($ids !== [] && !in_array($current_user_id, $ids, strict: true)) {
        return new WP_Error('wppilot_managers_self', __('Add yourself to the list, or you would lose access to GoBuildWP.', domain: 'wppilot'));
    }

    return $ids;
}

function wppilot_managers_handle_save(): void
{
    if (!wppilot_current_user_is_manager()) {
        wp_die(esc_html__('Not allowed.', domain: 'wppilot'), '', ['response' => 403]);
    }
    check_admin_referer(WPPILOT_MANAGERS_SAVE_ACTION);
    $back = admin_url('admin.php?page=wppilot-settings');
    if (wppilot_managers_locked()) {
        wp_safe_redirect(add_query_arg('wppilot_managers', 'locked', $back) . '#wppilot-managers');
        exit();
    }
    // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Checked above.
    $raw = is_string($_POST['wppilot_managers'] ?? null) ? sanitize_textarea_field(wp_unslash($_POST['wppilot_managers'])) : '';
    $ids = wppilot_managers_resolve(wppilot_managers_parse($raw), get_current_user_id());
    if ($ids instanceof WP_Error) {
        wp_safe_redirect(add_query_arg(['wppilot_managers' => 'error', 'wppilot_managers_error' => rawurlencode($ids->get_error_message())], $back) . '#wppilot-managers');
        exit();
    }
    $before = wppilot_managers_entries();
    update_option(WPPILOT_MANAGERS_OPTION, $ids, autoload: true);
    if (function_exists('wppilot_approval_log_record') && array_map('strval', $ids) !== $before) {
        wppilot_approval_log_record('managers-changed', [
            'actor_id' => get_current_user_id(),
            'detail' => $ids === [] ? 'All administrators' : 'User IDs ' . implode(', ', $ids),
        ]);
    }
    wp_safe_redirect(add_query_arg('wppilot_managers', 'saved', $back) . '#wppilot-managers');
    exit();
}

/**
 * A label for each entry in force: login (#id), or the raw entry when it names no user.
 *
 * @return list<string>
 */
function wppilot_managers_labels(): array
{
    $labels = [];
    foreach (wppilot_managers_entries() as $entry) {
        $user = ctype_digit($entry) ? get_userdata((int) $entry) : get_user_by('login', $entry);
        $labels[] = $user instanceof WP_User ? $user->user_login . ' (#' . $user->ID . ')' : $entry . ' ' . __('(no such user)', domain: 'wppilot');
    }

    return $labels;
}

/**
 * Settings screen panel: Management access.
 */
function wppilot_managers_render_panel(): void
{
    // phpcs:disable WordPress.Security.NonceVerification.Recommended -- Display-only result of this panel's own redirect.
    $result = is_string($_GET['wppilot_managers'] ?? null) ? sanitize_key(wp_unslash($_GET['wppilot_managers'])) : '';
    $error = is_string($_GET['wppilot_managers_error'] ?? null) ? sanitize_text_field(rawurldecode(wp_unslash($_GET['wppilot_managers_error']))) : '';
    // phpcs:enable
    $locked = wppilot_managers_locked();
    $value = $locked ? '' : implode("\n", wppilot_managers_entries());
    ?>
    <section class="wppilot-panel" id="wppilot-managers">
        <h2 class="wppilot-setting-group__title"><?php esc_html_e('Management access', domain: 'wppilot'); ?></h2>
        <p class="wppilot-setting-group__note"><?php esc_html_e(
            'Who can manage GoBuildWP here: settings, connections, tokens and approvals. Leave empty to let every administrator manage it. Agents keep working on connections that already exist; revoke those under Connections.',
            domain: 'wppilot',
        ); ?></p>
        <?php if ($result === 'saved') { ?>
            <div class="notice notice-success inline"><p><?php esc_html_e('Management access saved.', domain: 'wppilot'); ?></p></div>
        <?php } elseif ($result === 'error' && $error !== '') { ?>
            <div class="notice notice-error inline"><p><?php echo esc_html($error . ' ' . __('Nothing was changed.', domain: 'wppilot')); ?></p></div>
        <?php } ?>
        <?php if ($locked) { ?>
            <p><?php echo esc_html(sprintf(
                /* translators: %s: WPPILOT_MANAGERS */
                __('Locked by %s in wp-config.php. Remove that line to change it here.', domain: 'wppilot'),
                WPPILOT_MANAGERS_CONSTANT,
            )); ?></p>
            <p><?php echo esc_html(wppilot_managers_entries() === [] ? __('Every administrator.', domain: 'wppilot') : implode(', ', wppilot_managers_labels())); ?></p>
        <?php } else { ?>
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                <?php wp_nonce_field(WPPILOT_MANAGERS_SAVE_ACTION); ?>
                <input type="hidden" name="action" value="<?php echo esc_attr(WPPILOT_MANAGERS_SAVE_ACTION); ?>">
                <p>
                    <label for="wppilot-managers-list"><?php esc_html_e('Administrators allowed (user ID or login, one per line)', domain: 'wppilot'); ?></label><br>
                    <textarea id="wppilot-managers-list" name="wppilot_managers" rows="3" class="large-text code"><?php echo esc_textarea($value); ?></textarea>
                </p>
                <p class="description"><?php esc_html_e('You must include yourself. To pin the list, define WPPILOT_MANAGERS in wp-config.php, for example define( \'WPPILOT_MANAGERS\', \'1, jane\' ).', domain: 'wppilot'); ?></p>
                <p><button type="submit" class="button"><?php esc_html_e('Save management access', domain: 'wppilot'); ?></button></p>
            </form>
        <?php } ?>
    </section>
    <?php
}

function wppilot_managers_register_hooks(): void
{
    add_action('admin_init', 'wppilot_managers_guard', 0);
    add_action('admin_menu', 'wppilot_managers_hide_menu', PHP_INT_MAX);
    add_action('admin_post_' . WPPILOT_MANAGERS_SAVE_ACTION, 'wppilot_managers_handle_save');
}
