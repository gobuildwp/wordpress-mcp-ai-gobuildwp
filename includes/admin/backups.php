<?php

/**
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * The Backups screen for a site without GoBuildWP Pro.
 *
 * Pro registers the real Backup & Migrate screen (make, download, restore, schedule).
 * Without it the Backups area would vanish from the top bar, and a site owner would
 * not learn that the plugin can do this at all. This page fills the slot: it reports
 * what the site's own backup plugin says, when one is active, and lists what Pro adds.
 * It makes no backup itself and offers no control that does nothing.
 */

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit();
}

const WPPILOT_BACKUPS_PAGE = 'wppilot-backups';
const WPPILOT_BACKUPS_PRO_PAGE = 'wppilot-pro-migrate';

/**
 * Register the page only when Pro's screen is absent, late enough that Pro has
 * registered its own and before the hubs are counted.
 */
function wppilot_backups_register_menu(): void
{
    global $submenu;
    foreach ((array) ($submenu['wppilot-connect'] ?? []) as $item) {
        if (is_array($item) && ($item[2] ?? '') === WPPILOT_BACKUPS_PRO_PAGE) {
            return;
        }
    }
    add_submenu_page(
        parent_slug: 'wppilot-connect',
        page_title: __('Backups', domain: 'wppilot'),
        menu_title: __('Backups', domain: 'wppilot'),
        capability: wppilot_manage_capability(),
        menu_slug: WPPILOT_BACKUPS_PAGE,
        callback: 'wppilot_backups_render_page',
    );
}
add_action('admin_menu', 'wppilot_backups_register_menu', 9980);

/**
 * What GoBuildWP Pro's backup screen does, each line a control that exists there.
 *
 * @return list<array{title: string, text: string}>
 */
function wppilot_backups_pro_features(): array
{
    return [
        [
            'title' => __('Make a backup when you want one', domain: 'wppilot'),
            'text' => __('The whole site, the database only or the files only, with an optional password that encrypts the archive.', domain: 'wppilot'),
        ],
        [
            'title' => __('See, download and restore', domain: 'wppilot'),
            'text' => __('Every backup is listed with its size and date. Download it, restore it, lock it so it is never removed, or delete it.', domain: 'wppilot'),
        ],
        [
            'title' => __('Automatic backups', domain: 'wppilot'),
            'text' => __('Hourly, twice a day, daily, weekly or monthly, with a rule for how many to keep and an email when one fails.', domain: 'wppilot'),
        ],
        [
            'title' => __('Copies kept off the server', domain: 'wppilot'),
            'text' => __('Send each backup to your own Amazon S3 compatible storage, Google Cloud Storage, Dropbox, pCloud, SFTP or FTPS.', domain: 'wppilot'),
        ],
        [
            'title' => __('Test restore', domain: 'wppilot'),
            'text' => __('Checks that the newest backup can really be read back, before the day you need it.', domain: 'wppilot'),
        ],
        [
            'title' => __('Move the site', domain: 'wppilot'),
            'text' => __('Push this site straight to another server, or import a backup made on another site.', domain: 'wppilot'),
        ],
    ];
}

/**
 * What the site's own backup plugins report, or null when none is active or readable.
 *
 * @return array{labels: list<string>, newest: int, newest_label: string, running: bool}|null
 */
function wppilot_backups_site_status(): ?array
{
    if (!function_exists('wppilot_cloud_backup_summary')) {
        return null;
    }
    try {
        $summary = wppilot_cloud_backup_summary();
    } catch (\Throwable $error) {
        return null;
    }
    if ($summary === null || $summary['providers'] === []) {
        return null;
    }
    $labels = [];
    $by_key = [];
    foreach ($summary['providers'] as $provider) {
        $labels[] = (string) $provider['label'];
        $by_key[(string) $provider['provider']] = (string) $provider['label'];
    }
    $newest = $summary['newest'];

    return [
        'labels' => $labels,
        'newest' => $newest !== null ? (int) $newest['timestamp'] : 0,
        'newest_label' => $newest !== null ? ($by_key[$newest['provider']] ?? (string) $newest['provider']) : '',
        'running' => (bool) $summary['running'],
    ];
}

function wppilot_backups_render_page(): void
{
    if (!wppilot_current_user_can_manage()) {
        wp_die(esc_html__('Not allowed.', domain: 'wppilot'), '', ['response' => 403]);
    }
    $status = wppilot_backups_site_status();
    $hide_links = function_exists('wppilot_hide_brand_links') && wppilot_hide_brand_links();

    if ($status === null) {
        $sentence = __('GoBuildWP found no backup plugin it can read on this site.', domain: 'wppilot');
    } elseif ($status['newest'] > 0) {
        $sentence = sprintf(
            /* translators: 1: backup plugin name, 2: human time difference, such as "2 days" */
            __('%1$s finished the newest backup %2$s ago.', domain: 'wppilot'),
            $status['newest_label'],
            human_time_diff($status['newest']),
        );
    } else {
        $sentence = sprintf(
            /* translators: %s: backup plugin name or names */
            __('%s is active, but no finished backup was found.', domain: 'wppilot'),
            implode(', ', $status['labels']),
        );
    }

    wppilot_render_admin_header();
    ?>
    <div class="wrap gbw-backups">
        <h1><?php esc_html_e('Backups', domain: 'wppilot'); ?></h1>
        <p class="gbw-situation"><?php echo esc_html($sentence); ?></p>

        <section class="gbw-section" aria-labelledby="gbw-backups-now">
            <div class="gbw-section__head">
                <h2 id="gbw-backups-now"><?php esc_html_e('On this site now', domain: 'wppilot'); ?></h2>
            </div>
            <div class="gbw-sheet gbw-card">
                <?php if ($status === null) { ?>
                    <p class="gbw-card__text"><?php esc_html_e('Before an AI app changes anything large, make sure something is backing this site up: your host, a backup plugin, or GoBuildWP Pro.', domain: 'wppilot'); ?></p>
                <?php } else { ?>
                    <dl class="gbw-facts">
                        <div>
                            <dt><?php esc_html_e('Backup plugin', domain: 'wppilot'); ?></dt>
                            <dd><?php echo esc_html(implode(', ', $status['labels'])); ?></dd>
                        </div>
                        <div>
                            <dt><?php esc_html_e('Newest finished backup', domain: 'wppilot'); ?></dt>
                            <dd><?php echo esc_html($status['newest'] > 0
                                ? wp_date(get_option('date_format') . ' ' . get_option('time_format'), $status['newest'])
                                : __('None found', domain: 'wppilot')); ?></dd>
                        </div>
                        <div>
                            <dt><?php esc_html_e('Running now', domain: 'wppilot'); ?></dt>
                            <dd><?php echo esc_html($status['running'] ? __('Yes', domain: 'wppilot') : __('No', domain: 'wppilot')); ?></dd>
                        </div>
                    </dl>
                    <p class="gbw-card__text"><?php esc_html_e('These backups are made and kept by that plugin. Open its own screen to download or restore one.', domain: 'wppilot'); ?></p>
                <?php } ?>
            </div>
        </section>

        <section class="gbw-section" aria-labelledby="gbw-backups-pro">
            <div class="gbw-section__head">
                <h2 id="gbw-backups-pro"><?php esc_html_e('Available in Pro', domain: 'wppilot'); ?> <span class="gbw-tag gbw-tag--pro"><?php esc_html_e('Pro', domain: 'wppilot'); ?></span></h2>
            </div>
            <p class="wppilot-lede"><?php esc_html_e('GoBuildWP Pro adds its own backups to this screen. They are stored on your server and in storage you own, never on ours.', domain: 'wppilot'); ?></p>
            <ul class="gbw-backups__grid">
                <?php foreach (wppilot_backups_pro_features() as $feature) { ?>
                    <li class="gbw-sheet gbw-card">
                        <h3><?php echo esc_html($feature['title']); ?></h3>
                        <p class="gbw-card__text"><?php echo esc_html($feature['text']); ?></p>
                    </li>
                <?php } ?>
            </ul>
            <?php if (!$hide_links) { ?>
                <p class="gbw-card__actions">
                    <a class="gbw-btn gbw-btn--primary" href="<?php echo esc_url(WPPILOT_PRO_URL . '?utm_source=plugin&utm_medium=backups_page'); ?>" target="_blank" rel="noopener"><?php esc_html_e('See GoBuildWP Pro', domain: 'wppilot'); ?></a>
                    <a href="<?php echo esc_url(WPPILOT_PRO_URL . '?utm_source=plugin&utm_medium=backups_page_pricing'); ?>" target="_blank" rel="noopener"><?php esc_html_e('Pricing and licence tiers', domain: 'wppilot'); ?></a>
                </p>
            <?php } ?>
        </section>
    </div>
    <?php
}
