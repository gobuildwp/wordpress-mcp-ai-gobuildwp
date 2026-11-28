<?php

// SPDX-FileCopyrightText: 2026 GoBuildWP <dev@gobuildwp.com>
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

/**
 * Features: which kits the site owner switched off.
 *
 * A switched-off kit registers no abilities. It still boots, so what it already set up keeps
 * working and stays undoable: redirect rules keep redirecting, the Changes screen can still
 * restore what its abilities wrote. Every kit is on until someone switches it off, so a site that
 * never opens the screen behaves exactly as before.
 *
 * The kits that guard the site (login protection, two-factor, the admin lock, file integrity,
 * recovery and the change log) can never be switched off: switching them off would weaken the
 * protection, not just hide a tool.
 *
 * wp-config.php can fix the list: define('WPPILOT_KITS_OFF', 'slug,slug'). The screen then shows
 * the list and cannot change it, as with the WPPILOT_SETTING_* locks.
 *
 * Loaded on every request, before the kit loader runs on plugins_loaded.
 */

if (!defined('ABSPATH')) {
    exit();
}

const WPPILOT_KITS_OFF_OPTION = 'wppilot_kits_off';

const WPPILOT_KITS_OFF_CONSTANT = 'WPPILOT_KITS_OFF';

/**
 * The slugs of the kits that stay on, untranslated.
 *
 * The kit runtime asks which kits are switched off while it boots, before `init`, and that
 * question only needs the slugs. Reading them through wppilot_features_always_on() would
 * translate every label that early, which WordPress 6.7+ reports as a notice on every request.
 *
 * @return list<string>
 */
function wppilot_features_always_on_slugs(): array
{
    return [
        'security-protection',
        'security-2fa',
        'admin-lock',
        'security-live',
        'security-integrity',
        'security-recovery',
        'security-status',
        'changes-export',
        'security',
    ];
}

/**
 * Kits that stay on. Each one protects the site, detects an attack, or keeps the record that
 * makes changes undoable. Translated, so call it only for display.
 *
 * @return array<string, string> slug => why it stays on
 */
function wppilot_features_always_on(): array
{
    return [
        'security-protection' => __('Blocks attacks and protects logins.', domain: 'wppilot'),
        'security-2fa' => __('Two-factor sign-in for administrators.', domain: 'wppilot'),
        'admin-lock' => __('Locks wp-admin settings agents must not change.', domain: 'wppilot'),
        'security-live' => __('Watches for attacks while they happen.', domain: 'wppilot'),
        'security-integrity' => __('Finds changed or added core and plugin files.', domain: 'wppilot'),
        'security-recovery' => __('Gets you back in after a lockout.', domain: 'wppilot'),
        'security-status' => __('Reports what protects the site.', domain: 'wppilot'),
        'changes-export' => __('Keeps the record of changes you can undo.', domain: 'wppilot'),
        'security' => __('GoBuildWP Pro security.', domain: 'wppilot'),
    ];
}

/** Whether wp-config.php fixes the list of switched-off kits. */
function wppilot_features_locked(): bool
{
    return defined(WPPILOT_KITS_OFF_CONSTANT);
}

/**
 * The kits switched off on this site, never one that must stay on.
 *
 * @return list<string>
 */
function wppilot_features_switched_off(): array
{
    if (wppilot_features_locked()) {
        $raw = constant(WPPILOT_KITS_OFF_CONSTANT);
        $list = is_array($raw) ? $raw : explode(',', (string) (is_scalar($raw) ? $raw : ''));
    } else {
        $stored = get_option(WPPILOT_KITS_OFF_OPTION, []);
        $list = is_array($stored) ? $stored : [];
    }

    return wppilot_features_clean_list($list);
}

/**
 * @param array<mixed> $list
 * @return list<string>
 */
function wppilot_features_clean_list(array $list): array
{
    $always_on = array_fill_keys(wppilot_features_always_on_slugs(), true);
    $clean = [];
    foreach ($list as $slug) {
        $slug = is_string($slug) ? sanitize_key(trim($slug)) : '';
        if ($slug !== '' && !isset($always_on[$slug])) {
            $clean[$slug] = true;
        }
    }
    $slugs = array_keys($clean);
    sort($slugs);

    return $slugs;
}

/**
 * The kit runtime's kit-switched-off extension point: why a kit registers no abilities, or ''.
 */
function wppilot_features_switched_off_reason(string $slug): string
{
    /** @var array<string, true>|null $off */
    static $off = null;
    if ($off === null) {
        $off = array_fill_keys(wppilot_features_switched_off(), true);
    }
    if (!isset($off[$slug])) {
        return '';
    }

    return wppilot_features_locked()
        ? 'switched off in wp-config.php (WPPILOT_KITS_OFF)'
        : 'switched off on the Features screen';
}

/**
 * Save the list from the Features screen. Refused while wp-config.php fixes it.
 *
 * @param array<mixed> $slugs
 */
function wppilot_features_save(array $slugs): bool
{
    if (wppilot_features_locked()) {
        return false;
    }
    update_option(WPPILOT_KITS_OFF_OPTION, wppilot_features_clean_list($slugs), autoload: true);

    return true;
}
