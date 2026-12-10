<?php

// SPDX-FileCopyrightText: 2026 GoBuildWP <dev@gobuildwp.com>
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

/**
 * GoBuildWP > Held email: email held during agent work (includes/mail-hold.php), with Send and
 * Discard. The only place held email can be sent from.
 *
 * Loaded in wp-admin only (admin-post.php counts as admin). Every POST checks the manage
 * capability and its own nonce.
 */

if (!defined('ABSPATH')) {
    exit();
}

const WPPILOT_HELD_MAIL_PAGE = 'wppilot-held-mail';

function wppilot_held_mail_register_menu(): void
{
    add_submenu_page(
        parent_slug: 'wppilot-connect',
        page_title: wppilot_nav_label(WPPILOT_HELD_MAIL_PAGE, fallback: __('Held email', domain: 'wppilot')),
        menu_title: wppilot_nav_label(WPPILOT_HELD_MAIL_PAGE, fallback: __('Held email', domain: 'wppilot')),
        capability: wppilot_manage_capability(),
        menu_slug: WPPILOT_HELD_MAIL_PAGE,
        callback: 'wppilot_held_mail_render_page',
    );
}

function wppilot_held_mail_register_nav(mixed $map): mixed
{
    if (!is_array($map)) {
        return $map;
    }
    $map[WPPILOT_HELD_MAIL_PAGE] = ['label' => __('Held email', domain: 'wppilot'), 'group' => 'activity'];

    return $map;
}

function wppilot_held_mail_page_url(array $args = []): string
{
    return add_query_arg(array_merge(['page' => WPPILOT_HELD_MAIL_PAGE], $args), admin_url('admin.php'));
}

/**
 * The id posted to a Send or Discard handler, after the capability and nonce checks.
 */
function wppilot_held_mail_posted_id(string $nonce_action): string
{
    if (!wppilot_current_user_can_manage()) {
        wp_die(esc_html__('Not allowed.', domain: 'wppilot'), '', ['response' => 403]);
    }
    check_admin_referer($nonce_action);
    // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Checked just above.
    $id = is_string($_POST['mail'] ?? null) ? sanitize_key(wp_unslash($_POST['mail'])) : '';

    return preg_match('/^[a-f0-9]{20}$/', $id) === 1 ? $id : '';
}

/**
 * Fixed error messages for held-mail redirect codes so arbitrary query text cannot be reflected.
 */
function wppilot_held_mail_error_message(string $code): ?string
{
    return match ($code) {
        'wppilot_held_mail_missing' => __('That email is no longer held.', domain: 'wppilot'),
        'wppilot_held_mail_expired' => __('That email expired and was discarded.', domain: 'wppilot'),
        'wppilot_held_mail_attachment_missing' => __('An attachment is no longer on the server, so the email was not sent.', domain: 'wppilot'),
        'wppilot_held_mail_send_failed' => __('WordPress could not send it. It is still held.', domain: 'wppilot'),
        default => null,
    };
}

function wppilot_held_mail_handle_release(): void
{
    $id = wppilot_held_mail_posted_id('wppilot_held_mail_release');
    $result = $id === '' ? new WP_Error('wppilot_held_mail_missing', '') : wppilot_held_mail_release($id, get_current_user_id());
    if ($result === true) {
        $args = ['sent' => '1'];
    } else {
        $code = sanitize_key((string) $result->get_error_code());
        $args = ['error' => wppilot_held_mail_error_message($code) !== null ? $code : 'wppilot_held_mail_send_failed'];
    }

    wp_safe_redirect(wppilot_held_mail_page_url($args));
    exit();
}

function wppilot_held_mail_handle_discard(): void
{
    $id = wppilot_held_mail_posted_id('wppilot_held_mail_discard');
    $done = $id !== '' && wppilot_held_mail_discard($id, get_current_user_id());

    wp_safe_redirect(wppilot_held_mail_page_url($done ? ['discarded' => '1'] : ['error' => 'wppilot_held_mail_missing']));
    exit();
}

function wppilot_held_mail_render_page(): void
{
    if (!wppilot_current_user_can_manage()) {
        wp_die(esc_html__('Not allowed.', domain: 'wppilot'), '', ['response' => 403]);
    }
    wppilot_held_mail_prune();
    $index = wppilot_held_mail_index();

    wppilot_render_admin_header();
    ?>
    <div class="wrap">
        <h1><?php esc_html_e('Held email', domain: 'wppilot'); ?></h1>
        <p class="wppilot-lede"><?php esc_html_e(
            'Email that WordPress tried to send while an agent was working. Nothing here has been sent. Send it or discard it. Email left here for 7 days is discarded, never sent.',
            domain: 'wppilot',
        ); ?></p>
        <?php // phpcs:disable WordPress.Security.NonceVerification.Recommended -- Display-only flags from this page's own redirects.
        if (isset($_GET['sent'])) { ?>
            <div class="notice notice-success is-dismissible"><p><?php esc_html_e('Email sent.', domain: 'wppilot'); ?></p></div>
        <?php } elseif (isset($_GET['discarded'])) { ?>
            <div class="notice notice-success is-dismissible"><p><?php esc_html_e('Email discarded. It was not sent.', domain: 'wppilot'); ?></p></div>
        <?php } elseif (is_string($_GET['error'] ?? null)) {
            $error_message = wppilot_held_mail_error_message(sanitize_key(wp_unslash($_GET['error'])));
            if ($error_message !== null) { ?>
                <div class="notice notice-error is-dismissible"><p><?php echo esc_html($error_message); ?></p></div>
            <?php }
        }
        // phpcs:enable ?>

        <?php if (!wppilot_hold_agent_mail_enabled()) { ?>
            <div class="notice notice-warning inline"><p><?php esc_html_e('Holding is switched off, so email sent during agent work goes out at once. Switch it on under Settings > Agent email.', domain: 'wppilot'); ?></p></div>
        <?php } ?>

        <?php if ($index === []) { ?>
            <p><?php esc_html_e('No email is held.', domain: 'wppilot'); ?></p>
        <?php } else { ?>
            <table class="wp-list-table widefat fixed striped">
                <thead><tr>
                    <th><?php esc_html_e('To', domain: 'wppilot'); ?></th>
                    <th><?php esc_html_e('Subject', domain: 'wppilot'); ?></th>
                    <th><?php esc_html_e('Agent', domain: 'wppilot'); ?></th>
                    <th><?php esc_html_e('Ability', domain: 'wppilot'); ?></th>
                    <th><?php esc_html_e('Held (UTC)', domain: 'wppilot'); ?></th>
                    <th><?php esc_html_e('Discarded on (UTC)', domain: 'wppilot'); ?></th>
                    <th></th>
                </tr></thead>
                <tbody>
                <?php foreach ($index as $id => $entry) {
                    $mail = wppilot_held_mail_get($id); ?>
                    <tr>
                        <td><?php echo esc_html($entry['to']); ?></td>
                        <td>
                            <?php echo esc_html($entry['subject']); ?>
                            <?php if ($mail !== null) { ?>
                                <details>
                                    <summary><?php esc_html_e('Show email', domain: 'wppilot'); ?></summary>
                                    <?php if ($mail['headers'] !== []) { ?>
                                        <pre style="white-space:pre-wrap;"><?php echo esc_html(implode("\n", $mail['headers'])); ?></pre>
                                    <?php } ?>
                                    <pre style="white-space:pre-wrap;max-height:20em;overflow:auto;"><?php echo esc_html($mail['message']); ?></pre>
                                    <?php if ($mail['attachments'] !== []) { ?>
                                        <p><?php esc_html_e('Attachments:', domain: 'wppilot'); ?> <?php echo esc_html(implode(', ', array_map('basename', $mail['attachments']))); ?></p>
                                    <?php } ?>
                                </details>
                            <?php } ?>
                        </td>
                        <td><?php echo esc_html($entry['agent']); ?></td>
                        <td><code><?php echo esc_html($entry['ability']); ?></code></td>
                        <td><?php echo esc_html(gmdate('Y-m-d H:i', $entry['created_at'])); ?></td>
                        <td><?php echo esc_html(gmdate('Y-m-d H:i', $entry['expires_at'])); ?></td>
                        <td>
                            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="display:inline;">
                                <input type="hidden" name="action" value="wppilot_held_mail_release">
                                <input type="hidden" name="mail" value="<?php echo esc_attr($id); ?>">
                                <?php wp_nonce_field('wppilot_held_mail_release'); ?>
                                <button type="submit" class="button button-primary"><?php esc_html_e('Send', domain: 'wppilot'); ?></button>
                            </form>
                            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="display:inline;">
                                <input type="hidden" name="action" value="wppilot_held_mail_discard">
                                <input type="hidden" name="mail" value="<?php echo esc_attr($id); ?>">
                                <?php wp_nonce_field('wppilot_held_mail_discard'); ?>
                                <button type="submit" class="button"><?php esc_html_e('Discard', domain: 'wppilot'); ?></button>
                            </form>
                        </td>
                    </tr>
                <?php } ?>
                </tbody>
            </table>
        <?php } ?>
    </div>
    <?php
}

add_action('admin_menu', 'wppilot_held_mail_register_menu', priority: 38);
add_filter('wppilot_nav_map', 'wppilot_held_mail_register_nav');
add_action('admin_post_wppilot_held_mail_release', 'wppilot_held_mail_handle_release');
add_action('admin_post_wppilot_held_mail_discard', 'wppilot_held_mail_handle_discard');
