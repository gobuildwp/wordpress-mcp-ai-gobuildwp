<?php

// SPDX-FileCopyrightText: 2026 GoBuildWP <dev@gobuildwp.com>
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

/**
 * wp_mail() as far as the held-mail tests need: pre_wp_mail runs first, as in core, and a mail it
 * does not short-circuit is recorded in $GLOBALS['wppilot_test_sent_mail'] instead of sent.
 */

if (!function_exists('wp_mail')) {
    /**
     * @param string|list<string> $to
     * @param string|list<string> $headers
     * @param string|list<string> $attachments
     */
    function wp_mail(string|array $to, string $subject, string $message, string|array $headers = '', string|array $attachments = []): bool
    {
        $atts = compact('to', 'subject', 'message', 'headers', 'attachments');
        $short = apply_filters('pre_wp_mail', null, $atts);
        if ($short !== null) {
            return (bool) $short;
        }
        $GLOBALS['wppilot_test_sent_mail'][] = $atts;

        return !empty($GLOBALS['wppilot_test_mail_works'] ?? true);
    }
}
