<?php

// SPDX-FileCopyrightText: 2026 GoBuildWP <dev@gobuildwp.com>
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit();
}

// The Changes screen's export and verify buttons. ledger-chain.php's summary line is also
// returned to agents, so only this person-facing part is translated.

/** The two buttons on the Changes screen, beside its CSV and JSON downloads. */
function wppilot_ledger_render_controls(): void
{
    if (!wppilot_current_user_can_manage()) {
        return;
    }
    $public_key = wppilot_ledger_public_key();
    ?>
    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="wppilot-changes__export">
        <input type="hidden" name="action" value="<?php echo esc_attr(WPPILOT_LEDGER_EXPORT_ACTION); ?>">
        <?php wp_nonce_field(WPPILOT_LEDGER_EXPORT_ACTION); ?>
        <button type="submit" class="button"><?php esc_html_e('Download signed audit (NDJSON)', domain: 'wppilot'); ?></button>
    </form>
    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="wppilot-changes__export">
        <input type="hidden" name="action" value="<?php echo esc_attr(WPPILOT_LEDGER_VERIFY_ACTION); ?>">
        <?php wp_nonce_field(WPPILOT_LEDGER_VERIFY_ACTION); ?>
        <button type="submit" class="button"><?php esc_html_e('Verify ledger chain', domain: 'wppilot'); ?></button>
    </form>
    <p class="description">
        <?php esc_html_e('The signed audit holds the whole ledger, oldest first, with each row\'s hash. Check it away from this site with scripts/verify-ledger-export.php from the GoBuildWP repository.', domain: 'wppilot'); ?>
        <?php if ($public_key !== '') { ?>
            <?php esc_html_e('Keep a copy of this site\'s public key somewhere this site cannot change, and pass it to the verifier with --public-key:', domain: 'wppilot'); ?>
            <code><?php echo esc_html($public_key); ?></code>
        <?php } ?>
    </p>
    <?php
}
