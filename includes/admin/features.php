<?php

// SPDX-FileCopyrightText: 2026 GoBuildWP <dev@gobuildwp.com>
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

/**
 * GoBuildWP > Features: switch kits off for this site.
 *
 * Loaded in wp-admin only (admin-post.php counts as admin, so the save handler loads too). The
 * save checks the manage capability and its own nonce. The list itself lives in
 * includes/features.php, which the kit loader asks on every request.
 */

if (!defined('ABSPATH')) {
    exit();
}

const WPPILOT_FEATURES_PAGE = 'wppilot-features';

const WPPILOT_FEATURES_SAVE_ACTION = 'wppilot_features_save';

function wppilot_features_register_menu(): void
{
    add_submenu_page(
        parent_slug: 'wppilot-connect',
        page_title: wppilot_nav_label(WPPILOT_FEATURES_PAGE, fallback: __('Features', domain: 'wppilot')),
        menu_title: wppilot_nav_label(WPPILOT_FEATURES_PAGE, fallback: __('Features', domain: 'wppilot')),
        capability: wppilot_manage_capability(),
        menu_slug: WPPILOT_FEATURES_PAGE,
        callback: 'wppilot_features_render_page',
    );
}

function wppilot_features_register_nav(mixed $map): mixed
{
    if (!is_array($map)) {
        return $map;
    }
    $map[WPPILOT_FEATURES_PAGE] = ['label' => __('Features', domain: 'wppilot'), 'group' => 'agent'];

    return $map;
}

function wppilot_features_page_url(array $args = []): string
{
    return add_query_arg(array_merge(['page' => WPPILOT_FEATURES_PAGE], $args), admin_url('admin.php'));
}

/**
 * A readable name for a kit. kit.json carries none (kits are portable and their manifest
 * stays English for agents), so the names of the bundled kits are listed here where they can
 * be translated, and a kit this list does not know has its slug spelled out.
 */
function wppilot_features_kit_label(string $slug): string
{
    $names = [
        'a11y-audit' => __('Accessibility audit', domain: 'wppilot'),
        'admin-lock' => __('Admin lock', domain: 'wppilot'),
        'backup-status' => __('Backup status', domain: 'wppilot'),
        'batch-run' => __('Batch run', domain: 'wppilot'),
        'block-notes' => __('Block notes', domain: 'wppilot'),
        'block-theme' => __('Block theme', domain: 'wppilot'),
        'bot-access' => __('Bot access', domain: 'wppilot'),
        'builder-quality' => __('Builder quality', domain: 'wppilot'),
        'cache-clear' => __('Cache clear', domain: 'wppilot'),
        'changes-export' => __('Changes export', domain: 'wppilot'),
        'content-audit' => __('Content audit', domain: 'wppilot'),
        'db-cleanup' => __('Database cleanup', domain: 'wppilot'),
        'db-read' => __('Database read', domain: 'wppilot'),
        'db-write' => __('Database write', domain: 'wppilot'),
        'forms-basics' => __('Forms basics', domain: 'wppilot'),
        'image-optimize' => __('Image optimization', domain: 'wppilot'),
        'indexnow' => __('IndexNow', domain: 'wppilot'),
        'launch-check' => __('Launch check', domain: 'wppilot'),
        'llms-txt' => __('llms.txt', domain: 'wppilot'),
        'maintenance-mode' => __('Maintenance mode', domain: 'wppilot'),
        'media-edit' => __('Media edit', domain: 'wppilot'),
        'media-rename' => __('Media rename', domain: 'wppilot'),
        'multisite' => __('Multisite', domain: 'wppilot'),
        'not-found-log' => __('404 log', domain: 'wppilot'),
        'pagespeed' => __('PageSpeed', domain: 'wppilot'),
        'php-compat' => __('PHP compatibility', domain: 'wppilot'),
        'redirects' => __('Redirects', domain: 'wppilot'),
        'scheduled-audits' => __('Scheduled audits', domain: 'wppilot'),
        'search-replace' => __('Search and replace', domain: 'wppilot'),
        'security-2fa' => __('Security: two-factor', domain: 'wppilot'),
        'security-integrity' => __('Security: integrity', domain: 'wppilot'),
        'security-live' => __('Security: live checks', domain: 'wppilot'),
        'security-protection' => __('Security: protection', domain: 'wppilot'),
        'security-recovery' => __('Security: recovery', domain: 'wppilot'),
        'security-status' => __('Security: status', domain: 'wppilot'),
        'seo-basics' => __('SEO basics', domain: 'wppilot'),
        'site-header' => __('Site header', domain: 'wppilot'),
        'site-issues' => __('Site issues', domain: 'wppilot'),
        'site-kit-sharing' => __('Site Kit sharing', domain: 'wppilot'),
        'site-tools' => __('Site tools', domain: 'wppilot'),
        'woo-basics' => __('WooCommerce basics', domain: 'wppilot'),
    ];
    if (isset($names[$slug])) {
        return $names[$slug];
    }
    $label = ucfirst(str_replace('-', ' ', $slug));
    foreach (['Seo' => 'SEO', 'Db ' => 'Database ', 'A11y' => 'Accessibility', '2fa' => 'two-factor', 'Woo ' => 'WooCommerce '] as $from => $to) {
        $label = str_replace($from, $to, $label);
    }

    return $label;
}

function wppilot_features_handle_save(): void
{
    if (!wppilot_current_user_can_manage()) {
        wp_die(esc_html__('Not allowed.', domain: 'wppilot'), '', ['response' => 403]);
    }
    check_admin_referer(WPPILOT_FEATURES_SAVE_ACTION);
    // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Checked above.
    $known = isset($_POST['kits']) && is_array($_POST['kits']) ? array_map('sanitize_key', array_keys(wp_unslash($_POST['kits']))) : [];
    // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Checked above.
    $on = isset($_POST['on']) && is_array($_POST['on']) ? array_map('sanitize_key', array_keys(wp_unslash($_POST['on']))) : [];
    // Only kits shown on the form change. A kit that did not load this time (its plugin is
    // inactive) keeps the state it had.
    $off = array_diff(wppilot_features_switched_off(), $known);
    foreach ($known as $slug) {
        if (!in_array($slug, $on, strict: true)) {
            $off[] = $slug;
        }
    }
    $saved = wppilot_features_save(array_values($off));
    wp_safe_redirect(wppilot_features_page_url(['saved' => $saved ? '1' : '0']));
    exit();
}

// @mago-expect lint:halstead
function wppilot_features_render_page(): void
{
    if (!wppilot_current_user_can_manage()) {
        wp_die(esc_html__('Not allowed.', domain: 'wppilot'), '', ['response' => 403]);
    }
    $kits = function_exists('WPPilot\\Kits\\Runtime\\seen_kit') ? \WPPilot\Kits\Runtime\seen_kit() : [];
    $registry = function_exists('WPPilot\\Kits\\Runtime\\registry') ? \WPPilot\Kits\Runtime\registry() : ['loaded' => [], 'skipped' => []];
    $off = array_fill_keys(wppilot_features_switched_off(), true);
    $always_on = wppilot_features_always_on();
    $locked = wppilot_features_locked();
    ksort($kits);
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display of the save result only.
    $saved = isset($_GET['saved']) ? (string) $_GET['saved'] : '';

    wppilot_render_admin_header();
    ?>
    <div class="wrap">
        <h1><?php esc_html_e('Features', domain: 'wppilot'); ?></h1>
        <?php if ($saved === '1') : ?>
            <div class="notice notice-success"><p><?php esc_html_e('Saved. Agents see the change on their next request.', domain: 'wppilot'); ?></p></div>
        <?php elseif ($saved === '0') : ?>
            <div class="notice notice-error"><p><?php esc_html_e('Not saved: wp-config.php sets this list.', domain: 'wppilot'); ?></p></div>
        <?php endif; ?>
        <section class="wppilot-panel">
            <p class="description"><?php esc_html_e('Switch off the tool groups agents do not need on this site. A switched-off group gives agents no abilities. What it already set up keeps working, and its changes can still be undone. Security groups always stay on.', domain: 'wppilot'); ?></p>
            <?php if ($locked) : ?>
                <p><strong><?php esc_html_e('WPPILOT_KITS_OFF in wp-config.php sets this list, so it cannot be changed here.', domain: 'wppilot'); ?></strong></p>
            <?php endif; ?>
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                <input type="hidden" name="action" value="<?php echo esc_attr(WPPILOT_FEATURES_SAVE_ACTION); ?>">
                <?php wp_nonce_field(WPPILOT_FEATURES_SAVE_ACTION); ?>
                <table class="widefat striped">
                    <thead>
                        <tr>
                            <th scope="col"><?php esc_html_e('On', domain: 'wppilot'); ?></th>
                            <th scope="col"><?php esc_html_e('Group', domain: 'wppilot'); ?></th>
                            <th scope="col"><?php esc_html_e('Plugin', domain: 'wppilot'); ?></th>
                            <th scope="col"><?php esc_html_e('Abilities', domain: 'wppilot'); ?></th>
                            <th scope="col"><?php esc_html_e('Notes', domain: 'wppilot'); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($kits as $slug => $kit) :
                        $slug = (string) $slug;
                        $required = isset($always_on[$slug]);
                        $is_on = $required || !isset($off[$slug]);
                        $skip = (string) ($registry['skipped'][$slug] ?? '');
                        $note = $required ? $always_on[$slug] : ($is_on ? '' : $skip);
                        $field = 'wppilot-feature-' . $slug;
                        ?>
                        <tr>
                            <td>
                                <?php if (!$required) : ?>
                                    <input type="hidden" name="kits[<?php echo esc_attr($slug); ?>]" value="1">
                                <?php endif; ?>
                                <input type="checkbox" id="<?php echo esc_attr($field); ?>" name="on[<?php echo esc_attr($slug); ?>]" value="1" <?php checked($is_on); ?> <?php disabled($required || $locked); ?>>
                            </td>
                            <td><label for="<?php echo esc_attr($field); ?>"><?php echo esc_html(wppilot_features_kit_label($slug)); ?></label> <code><?php echo esc_html($slug); ?></code></td>
                            <td><?php echo esc_html($kit['tier'] === 'pro' ? __('Pro', domain: 'wppilot') : __('Free', domain: 'wppilot')); ?></td>
                            <td><?php echo esc_html((string) $kit['abilities']); ?></td>
                            <td><?php echo esc_html($required ? __('Always on: ', domain: 'wppilot') . $note : $note); ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
                <?php if (!$locked) : ?>
                    <?php submit_button(__('Save', domain: 'wppilot')); ?>
                <?php endif; ?>
            </form>
        </section>
    </div>
    <?php
}

add_action('admin_menu', 'wppilot_features_register_menu', priority: 39);
add_filter('wppilot_nav_map', 'wppilot_features_register_nav');
add_action('admin_post_' . WPPILOT_FEATURES_SAVE_ACTION, 'wppilot_features_handle_save');
