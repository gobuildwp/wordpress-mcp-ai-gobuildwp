<?php

// SPDX-FileCopyrightText: 2026 GoBuildWP <dev@gobuildwp.com>
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace WPPilot\Telemetry;

if (!defined('ABSPATH')) {
    exit();
}

/**
 * The one question about sharing usage data: yes or no, with nothing chosen beforehand.
 *
 * Shown to administrators on GoBuildWP's own screens only, until somebody answers. Both answers are
 * one click and equally easy to find, either is remembered for good, and both can be changed under
 * GoBuildWP > Settings. Leaving it unanswered sends nothing.
 */

const ASK_ACTION = 'wppilot_telemetry_answer';

function render_question(): void
{
    if (!should_ask() || !wppilot_current_user_can_manage() || !function_exists('wppilot_notices_own_screen') || !wppilot_notices_own_screen()) {
        return;
    }
    ?>
    <div class="notice notice-info wppilot-keep" data-wppilot-usage-question>
        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
            <input type="hidden" name="action" value="<?php echo esc_attr(ASK_ACTION); ?>">
            <?php wp_nonce_field(ASK_ACTION); ?>
            <p><strong><?php esc_html_e('Help us fix problems: may GoBuildWP send usage data?', domain: 'wppilot'); ?></strong></p>
            <p>
                <?php esc_html_e('Once a day it would send which GoBuildWP tools were used, how often, and the type of error when one failed, with this site’s address and its GoBuildWP, WordPress and PHP versions.', domain: 'wppilot'); ?>
                <?php esc_html_e('It never sends your content, your chats, names, email addresses or passwords.', domain: 'wppilot'); ?>
                <a href="https://gobuildwp.com/privacy" target="_blank" rel="noopener"><?php esc_html_e('Privacy policy', domain: 'wppilot'); ?></a>
            </p>
            <p>
                <button type="submit" class="button" name="answer" value="yes"><?php esc_html_e('Yes, send usage data', domain: 'wppilot'); ?></button>
                <button type="submit" class="button" name="answer" value="no"><?php esc_html_e('No, send nothing', domain: 'wppilot'); ?></button>
                <span class="description"><?php esc_html_e('You can change this any time in GoBuildWP, Settings.', domain: 'wppilot'); ?></span>
            </p>
        </form>
    </div>
    <?php
}

function handle_answer(): void
{
    if (!wppilot_current_user_can_manage()) {
        wp_die(esc_html__('You are not allowed to do that.', domain: 'wppilot'), '', ['response' => 403]);
    }
    check_admin_referer(ASK_ACTION);
    $answer = isset($_POST['answer']) && is_string($_POST['answer']) ? sanitize_key(wp_unslash($_POST['answer'])) : '';
    if ($answer === 'yes') {
        set_enabled(true);
        set_tools_enabled(true);
    } elseif ($answer === 'no') {
        // A site that already sends the versions-only report keeps that choice; it said no to more.
        set_tools_enabled(false);
        if (!enabled()) {
            set_enabled(false);
        }
    }
    wp_safe_redirect(wp_get_referer() ?: admin_url('admin.php?page=wppilot-connect'));
    exit();
}
