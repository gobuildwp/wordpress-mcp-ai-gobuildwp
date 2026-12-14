<?php

// SPDX-FileCopyrightText: 2026 GoBuildWP <dev@gobuildwp.com>
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

/**
 * Plugins screen: a small dialog on GoBuildWP's Deactivate link that asks what to do with the
 * site's designs and skills if the plugin is later deleted.
 *
 * - Keep them (the default, and what happens today without the dialog).
 * - Delete them too, which takes typing DELETE.
 *
 * The choice is stored in wppilot_delete_content_on_uninstall, which only uninstall.php reads.
 * Nothing is deleted here or on deactivation. Settings, logs and tokens are removed on delete
 * whichever is picked, as before. Without JavaScript the link deactivates as it always has.
 */

if (!defined('ABSPATH')) {
    exit();
}

const WPPILOT_UNINSTALL_CHOICE_OPTION = 'wppilot_delete_content_on_uninstall';

const WPPILOT_UNINSTALL_CHOICE_ACTION = 'wppilot_uninstall_choice';

const WPPILOT_UNINSTALL_CONFIRM_WORD = 'DELETE';

/**
 * The stored value for a choice: '1' only for delete with the exact confirm word, else '0'.
 */
function wppilot_uninstall_choice_value(string $choice, string $typed): string
{
    return $choice === 'delete' && trim($typed) === WPPILOT_UNINSTALL_CONFIRM_WORD ? '1' : '0';
}

function wppilot_uninstall_choice_basename(): string
{
    return plugin_basename(WPPILOT_PLUGIN_FILE);
}

function wppilot_uninstall_choice_handle(): void
{
    $basename = wppilot_uninstall_choice_basename();
    if (!current_user_can('deactivate_plugin', $basename)) {
        wp_die(esc_html__('Not allowed.', domain: 'wppilot'), '', ['response' => 403]);
    }
    check_admin_referer(WPPILOT_UNINSTALL_CHOICE_ACTION);
    // phpcs:disable WordPress.Security.NonceVerification.Missing -- Checked above.
    $choice = is_string($_POST['wppilot_uninstall_choice'] ?? null) ? sanitize_key(wp_unslash($_POST['wppilot_uninstall_choice'])) : 'keep';
    $typed = is_string($_POST['wppilot_uninstall_confirm'] ?? null) ? sanitize_text_field(wp_unslash($_POST['wppilot_uninstall_confirm'])) : '';
    // phpcs:enable
    $value = wppilot_uninstall_choice_value($choice, $typed);
    update_option(WPPILOT_UNINSTALL_CHOICE_OPTION, $value, autoload: false);
    if (function_exists('wppilot_approval_log_record') && $value === '1') {
        wppilot_approval_log_record('uninstall-delete-chosen', ['actor_id' => get_current_user_id()]);
    }

    wp_safe_redirect(wppilot_uninstall_choice_deactivate_url($basename));
    exit();
}

/**
 * WordPress's own deactivate URL for a redirect. Not wp_nonce_url(): that returns the URL
 * HTML-escaped for a link (&amp;), so a redirect to it reaches plugins.php without plugin or
 * _wpnonce and WordPress answers "The link you followed has expired" (1.22.0 to 1.25.0).
 */
function wppilot_uninstall_choice_deactivate_url(string $basename): string
{
    return add_query_arg([
        'action' => 'deactivate',
        'plugin' => $basename,
        '_wpnonce' => wp_create_nonce('deactivate-plugin_' . $basename),
    ], admin_url('plugins.php'));
}

/**
 * Print the dialog and its script on plugins.php, single site only (network deactivation keeps
 * WordPress's own flow).
 */
function wppilot_uninstall_choice_render(): void
{
    if (is_network_admin() || !current_user_can('deactivate_plugin', wppilot_uninstall_choice_basename())) {
        return;
    }
    // Administrators outside Management access keep WordPress's plain Deactivate link: the
    // handler below is a GoBuildWP admin-post action, which includes/access/managers.php refuses them.
    if (function_exists('wppilot_current_user_is_manager') && !wppilot_current_user_is_manager()) {
        return;
    }
    $basename = wppilot_uninstall_choice_basename();
    $delete_now = get_option(WPPILOT_UNINSTALL_CHOICE_OPTION, false);
    $delete_now = $delete_now === '1' || $delete_now === 1 || $delete_now === true;
    ?>
    <dialog id="wppilot-deactivate-dialog" style="max-width:34em;">
        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
            <?php wp_nonce_field(WPPILOT_UNINSTALL_CHOICE_ACTION); ?>
            <input type="hidden" name="action" value="<?php echo esc_attr(WPPILOT_UNINSTALL_CHOICE_ACTION); ?>">
            <h2 style="margin-top:0;"><?php esc_html_e('Deactivate GoBuildWP', domain: 'wppilot'); ?></h2>
            <p><?php esc_html_e('Deactivating deletes nothing. Choose what happens to your designs and skills if you later delete the plugin. Settings, logs and connections are removed on delete either way.', domain: 'wppilot'); ?></p>
            <p><label><input type="radio" name="wppilot_uninstall_choice" value="keep" <?php checked(!$delete_now); ?>> <?php esc_html_e('Keep my designs and skills', domain: 'wppilot'); ?></label></p>
            <p><label><input type="radio" name="wppilot_uninstall_choice" value="delete" <?php checked($delete_now); ?>> <?php esc_html_e('Delete my designs and skills too', domain: 'wppilot'); ?></label></p>
            <p id="wppilot-deactivate-confirm" hidden>
                <label for="wppilot-deactivate-word"><?php echo esc_html(sprintf(
                    /* translators: %s: DELETE */
                    __('Type %s to confirm. This cannot be undone once the plugin is deleted.', domain: 'wppilot'),
                    WPPILOT_UNINSTALL_CONFIRM_WORD,
                )); ?></label><br>
                <input type="text" id="wppilot-deactivate-word" name="wppilot_uninstall_confirm" autocomplete="off">
            </p>
            <p>
                <button type="submit" class="button button-primary" id="wppilot-deactivate-submit"><?php esc_html_e('Deactivate', domain: 'wppilot'); ?></button>
                <button type="button" class="button" id="wppilot-deactivate-cancel"><?php esc_html_e('Cancel', domain: 'wppilot'); ?></button>
            </p>
        </form>
    </dialog>
    <script>
    (function () {
        var dialog = document.getElementById('wppilot-deactivate-dialog');
        var row = document.querySelector('tr[data-plugin="' + <?php echo wp_json_encode($basename); ?> + '"]');
        var link = row ? row.querySelector('.deactivate a') : null;
        if (!dialog || !link || typeof dialog.showModal !== 'function') {
            return;
        }
        var confirmBox = document.getElementById('wppilot-deactivate-confirm');
        var word = document.getElementById('wppilot-deactivate-word');
        var submit = document.getElementById('wppilot-deactivate-submit');
        var expected = <?php echo wp_json_encode(WPPILOT_UNINSTALL_CONFIRM_WORD); ?>;
        function choice() {
            var picked = dialog.querySelector('input[name="wppilot_uninstall_choice"]:checked');
            return picked ? picked.value : 'keep';
        }
        function sync() {
            var del = choice() === 'delete';
            confirmBox.hidden = !del;
            submit.disabled = del && word.value.trim() !== expected;
        }
        dialog.addEventListener('change', sync);
        word.addEventListener('input', sync);
        document.getElementById('wppilot-deactivate-cancel').addEventListener('click', function () {
            dialog.close();
        });
        link.addEventListener('click', function (event) {
            event.preventDefault();
            sync();
            dialog.showModal();
        });
    })();
    </script>
    <?php
}

add_action('admin_post_' . WPPILOT_UNINSTALL_CHOICE_ACTION, 'wppilot_uninstall_choice_handle');
add_action('admin_footer-plugins.php', 'wppilot_uninstall_choice_render');
