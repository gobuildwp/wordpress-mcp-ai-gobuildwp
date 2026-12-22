<?php

// SPDX-FileCopyrightText: 2026 GoBuildWP <dev@gobuildwp.com>
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

/**
 * Shared admin chrome.
 *
 * The header every GoBuildWP screen renders, and the date/time format
 * helper those screens format timestamps with.
 */

if (!defined('ABSPATH')) {
    exit();
}

/**
 * JSON encoded for embedding directly inside a <script> block.
 *
 * Plain wp_json_encode() is already safe against the obvious attack: it escapes
 * forward slashes by default, so an embedded "</script>" comes out as
 * "<\/script>" and cannot close the block. This goes further and escapes the
 * angle brackets and ampersand too.
 *
 * The reason is that the existing safety rests entirely on slash escaping, which
 * is a default someone could switch off later by adding JSON_UNESCAPED_SLASHES
 * for prettier URLs — a change that looks cosmetic and would quietly reopen the
 * hole. Escaping the brackets themselves does not depend on that.
 *
 * The output is still valid JSON: a browser reads the hex escapes back to the
 * original characters, so the JavaScript sees exactly the intended value.
 */
function wppilot_script_json(mixed $value): string
{
    $json = wp_json_encode($value, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);

    return $json === false ? 'null' : $json;
}

/**
 * Enqueue one of GoBuildWP's admin scripts, includes/assets/<file>, in the footer.
 *
 * Screens call this from the function that prints the markup the script works
 * on. WordPress prints a footer script enqueued that late in
 * admin_print_footer_scripts, so it still runs after that markup and before
 * DOMContentLoaded, as the inline block it replaced did, and scripts enqueued
 * in page order run in page order.
 *
 * $data, when given, is assigned to window[$data_var] immediately before the
 * script, encoded by wppilot_script_json() so no value can close the script
 * element. A second call for a handle already enqueued changes nothing, data
 * included, matching the "printed once" behaviour of the blocks it replaced.
 *
 * @param list<string> $deps
 */
function wppilot_enqueue_admin_script(string $handle, string $file, array $deps = [], string $data_var = '', mixed $data = null): void
{
    if (wp_script_is($handle)) {
        return;
    }

    // phpcs:disable WordPress.WP.EnqueuedResourceParameters.NotInFooter -- `args: true` IS the in_footer flag; the sniff cannot read PHP named arguments.
    wp_register_script(
        $handle,
        (string) WPPILOT_PLUGIN_URL . 'includes/assets/' . $file,
        array_values(array_unique(array_merge(['wp-i18n'], $deps))),
        WPPILOT_VERSION,
        args: true,
    );
    // phpcs:enable WordPress.WP.EnqueuedResourceParameters.NotInFooter
    wppilot_script_translations($handle);
    if ($data_var !== '') {
        wp_add_inline_script($handle, 'window.' . $data_var . ' = ' . wppilot_script_json($data) . ';', 'before');
    }
    wp_enqueue_script($handle);
}

/**
 * Build a combined date/time format string from WordPress settings.
 *
 * Falls back to 'Y-m-d H:i:s' if either format is empty.
 *
 * @param string $fallback Optional fallback format.
 * @return string
 */
function wppilot_get_datetime_format($fallback = 'Y-m-d H:i:s')
{
    $date_format = (string) get_option('date_format');
    $time_format = (string) get_option('time_format');

    if ($date_format === '' || $time_format === '') {
        return $fallback;
    }

    return $date_format . ' ' . $time_format;
}

/**
 * Render the GoBuildWP header: the top bar and the current area's screens under it.
 *
 * Styling lives in includes/assets/admin.css and includes/assets/workspace.css,
 * which every GoBuildWP screen loads.
 *
 * The first row carries the brand, the site it is looking after and three
 * readings: whether agents can currently act (the single most consequential
 * fact about GoBuildWP's state, linked to the switch that changes it), the
 * Cloud connection, and notifications. The second row is the seven areas, with
 * the current one filled in navy, and the third the screens inside that area.
 *
 * @param string $legend Kept for callers that still pass a section name; the
 *                       screen row under the bar now names the screen.
 */
function wppilot_render_admin_header(string $legend = ''): void
{
    unset($legend);
    $dependency_error = wppilot_get_mcp_dependency_error();
    $armed = wppilot_is_enabled() && $dependency_error === null;
    $blocked = wppilot_is_enabled() && $dependency_error !== null;

    // Off is idle, not "good": a lit lamp next to "agents off" would read as a
    // healthy running system, which is the opposite of what it means.
    $state_lamp = match (true) {
        $armed => 'on',
        $blocked => 'bad',
        default => 'off',
    };
    $state_text = match (true) {
        $armed => __('Agents can act', domain: 'wppilot'),
        $blocked => __('Agents blocked', domain: 'wppilot'),
        default => __('Agents off', domain: 'wppilot'),
    };
    $pro_active = function_exists('wppilot_pro_is_active') && wppilot_pro_is_active();
    $whitelabel_active = function_exists('wppilot_whitelabel_is_active') && wppilot_whitelabel_is_active();
    $brand_name = function_exists('wppilot_brand_name') ? wppilot_brand_name() : 'GoBuildWP';
    $brand_logo = function_exists('wppilot_brand_logo_url') ? wppilot_brand_logo_url() : '';
    $support_url = function_exists('wppilot_support_url') ? wppilot_support_url() : '';
    $hide_brand_links = function_exists('wppilot_hide_brand_links') && wppilot_hide_brand_links();
    $cloud_status = wppilot_masthead_cloud_status();
    $cloud_lamp = match ($cloud_status['state']) {
        'connected' => 'on',
        'attention' => 'warn',
        default => 'off',
    };
    $notifications = wppilot_masthead_notifications();
    $site_name = get_bloginfo('name') !== '' ? get_bloginfo('name') : (string) wp_parse_url(home_url(), PHP_URL_HOST);
    // The optional Cloud pointer belongs where connections are chosen, not on every
    // screen: WordPress.org asks plugins to keep promotional notices limited in scope.
    $current_page = isset($_GET['page']) && is_string($_GET['page']) ? sanitize_key(wp_unslash($_GET['page'])) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only: the admin page slug only decides whether the Cloud banner is shown.
    $show_cloud_banner = !$hide_brand_links && $current_page === 'wppilot-setup'; // Connect's own screen; wppilot-connect is Home.
    $current_area = wppilot_admin_current_section();
    ?>
    <div class="gbw-topbar" data-area="<?php echo esc_attr($current_area); ?>">
        <div class="gbw-topbar__row">
            <a class="wppilot-masthead__brand gbw-topbar__brand" href="<?php echo esc_url(admin_url('admin.php?page=wppilot-connect')); ?>">
                <?php if ($brand_logo !== '') : ?>
                    <img class="gbw-topbar__logo" src="<?php echo esc_url($brand_logo); ?>" alt="" height="36">
                <?php elseif (!$whitelabel_active) : ?>
                    <img class="gbw-topbar__mark" src="<?php echo esc_url((string) WPPILOT_PLUGIN_URL . 'assets/wppilot-mark.svg'); ?>" alt="" width="36" height="36">
                <?php endif; ?>
                <span class="gbw-topbar__names">
                    <span class="gbw-topbar__product"><?php echo esc_html($brand_name); ?></span>
                    <span class="gbw-topbar__site" title="<?php echo esc_attr(home_url()); ?>"><?php echo esc_html($site_name); ?></span>
                </span>
            </a>
            <div class="gbw-topbar__tools">
                <a class="gbw-chip" href="<?php echo esc_url(admin_url('admin.php?page=wppilot-settings')); ?>" title="<?php esc_attr_e('Turn agent access on or off in Settings', domain: 'wppilot'); ?>">
                    <?php wppilot_ui_lamp($state_lamp); ?>
                    <span><?php echo esc_html($state_text); ?></span>
                </a>
                <a class="gbw-chip" href="<?php echo esc_url($cloud_status['url']); ?>" title="<?php echo esc_attr(sprintf(/* translators: %s: brand name */ __('Manage %s Cloud connection', domain: 'wppilot'), $brand_name)); ?>">
                    <?php wppilot_ui_lamp($cloud_lamp); ?>
                    <span><?php echo esc_html($cloud_status['label']); ?></span>
                </a>
                <button
                    type="button"
                    id="wppilot-notifications-bell"
                    class="wppilot-masthead__bell gbw-iconbtn"
                    aria-expanded="false"
                    aria-controls="wppilot-notifications-drawer"
                    aria-label="<?php echo esc_attr(sprintf(
                        /* translators: 1: brand name, 2: number of things that need a person */
                        _n('%1$s notifications, %2$d needs you', '%1$s notifications, %2$d need you', $notifications['unread'], domain: 'wppilot'),
                        $brand_name,
                        $notifications['unread'],
                    )); ?>"
                >
                    <span class="dashicons dashicons-bell" aria-hidden="true"></span>
                    <?php if ($notifications['unread'] > 0): ?>
                        <span class="wppilot-masthead__bell-badge"><?php echo esc_html((string) $notifications['unread']); ?></span>
                    <?php endif; ?>
                </button>
                <?php if ($support_url !== ''): ?>
                    <a class="gbw-topbar__link" href="<?php echo esc_url($support_url); ?>" target="_blank" rel="noopener noreferrer"><?php
                        esc_html_e('Support', domain: 'wppilot');
                    ?></a>
                <?php elseif (!$hide_brand_links): ?>
                    <a class="gbw-topbar__link" href="https://gobuildwp.com/docs/" target="_blank" rel="noopener noreferrer"><?php
                        esc_html_e('Docs', domain: 'wppilot');
                    ?></a>
                <?php endif; ?>
                <?php if (!$pro_active && !$hide_brand_links && defined('WPPILOT_PRO_URL')): ?>
                    <a class="gbw-topbar__link gbw-topbar__link--pro" href="<?php
                        echo esc_url((string) constant('WPPILOT_PRO_URL') . '?utm_source=plugin&utm_medium=header');
                    ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e('Get Pro', domain: 'wppilot'); ?></a>
                <?php endif; ?>
                <span class="gbw-topbar__version"><?php echo esc_html('v' . (string) WPPILOT_VERSION); ?></span>
            </div>
        </div>
        <?php wppilot_render_admin_tabs(); ?>
    </div>
    <?php
    wppilot_render_notifications_drawer($notifications);
    ?>
    <div class="gbw-belowbar">
        <?php if ($show_cloud_banner) : ?>
            <div class="gbw-notice">
                <?php wppilot_ui_lamp('off'); ?>
                <p class="gbw-notice__text"><strong><?php esc_html_e('GoBuildWP Cloud', domain: 'wppilot'); ?></strong> <?php esc_html_e('is optional: connect your sites through one workspace.', domain: 'wppilot'); ?></p>
                <a class="gbw-btn gbw-btn--sm" href="<?php echo esc_url(admin_url('admin.php?page=wppilot-setup&wppilot_method=cloud')); ?>"><?php esc_html_e('View Cloud connection', domain: 'wppilot'); ?></a>
            </div>
        <?php endif; ?>
        <?php
        if (function_exists('wppilot_render_screen_explainer')) {
            wppilot_render_screen_explainer();
        }
        if (function_exists('wppilot_render_foreign_notices')) {
            wppilot_render_foreign_notices();
        }
        if (function_exists('wppilot_render_page_head')) {
            wppilot_render_page_head();
        }
        ?>
    </div>
    <?php
}

/**
 * A square status lamp. It never carries meaning alone: every caller prints a text label beside it.
 *
 * @param 'on'|'warn'|'bad'|'off' $state
 */
function wppilot_ui_lamp(string $state): void
{
    $state = in_array($state, ['on', 'warn', 'bad', 'off'], true) ? $state : 'off';
    echo '<span class="gbw-lamp gbw-lamp--' . esc_attr($state) . '" aria-hidden="true"></span>';
}

/**
 * The 24px line glyph for an area, as inline SVG. Unknown areas get none.
 */
function wppilot_ui_area_glyph(string $area): string
{
    $paths = [
        'home' => '<path d="M4 10.5 12 4l8 6.5"/><path d="M6 9v10h12V9"/><path d="M10 19v-5h4v5"/>',
        'connect' => '<path d="M9 3v4M15 3v4"/><path d="M6.5 7h11v3.5a5.5 5.5 0 0 1-11 0z"/><path d="M12 16v5"/>',
        'review' => '<path d="M8 4h8M8 4a2 2 0 0 0-2 2v0H5v15h14V6h-1a2 2 0 0 0-2-2"/><path d="m9 13 2 2 4-4.5"/>',
        'agent' => '<rect x="5" y="8" width="14" height="11" rx="3.5"/><path d="M12 8V4.5"/><circle cx="12" cy="3.5" r="1"/><path d="M9.5 13v1M14.5 13v1"/><path d="M3 12.5v2M21 12.5v2"/>',
        'build' => '<path d="M4 20h16"/><rect x="5" y="12" width="6" height="8" rx="1"/><rect x="13" y="8" width="6" height="12" rx="1"/><path d="m6.5 8 2.5-4 2.5 4z"/>',
        'growth' => '<path d="M4 4.5V20h16"/><path d="m7.5 15 3.5-4 3 2.5 5-6"/><path d="M15.5 7.5H19V11"/>',
        'backups' => '<path d="M4 7.5 12 4l8 3.5v9L12 20l-8-3.5z"/><path d="M12 9v6"/><path d="m9.5 12.5 2.5 2.5 2.5-2.5"/>',
        'care' => '<path d="M12 3.5 5 6v5.5c0 4.2 3 7.6 7 9 4-1.4 7-4.8 7-9V6z"/><path d="M12 15.5s-3-1.8-3-4a1.6 1.6 0 0 1 3-.8 1.6 1.6 0 0 1 3 .8c0 2.2-3 4-3 4z"/>',
        'settings' => '<path d="M4 7h9M17 7h3M4 17h3M11 17h9"/><circle cx="15" cy="7" r="2"/><circle cx="9" cy="17" r="2"/>',
    ];
    if (!isset($paths[$area])) {
        return '';
    }

    return '<svg class="gbw-glyph" viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . $paths[$area] . '</svg>';
}

/**
 * Local-only Cloud connection status for the masthead pill.
 *
 * @return array{state: string, label: string, url: string}
 */
function wppilot_masthead_cloud_status(): array
{
    $url = admin_url('admin.php?page=wppilot-setup&wppilot_method=cloud');
    $link = function_exists('wppilot_cloud_link') ? wppilot_cloud_link() : get_option('wppilot_cloud_link', null);

    if (!is_array($link) || empty($link['site_id'])) {
        return [
            'state' => 'disconnected',
            'label' => __('Cloud not connected', domain: 'wppilot'),
            'url' => $url,
        ];
    }

    $needs_attention =
        (function_exists('wppilot_is_enabled') && !wppilot_is_enabled())
        || (function_exists('wppilot_get_mcp_dependency_error') && wppilot_get_mcp_dependency_error() !== null)
        || (function_exists('wppilot_mcp_disabled') && wppilot_mcp_disabled())
        || (function_exists('wppilot_agents_paused') && wppilot_agents_paused())
        || (
            function_exists('wppilot_cloud_token_row_gone')
            && isset($link['token_id'])
            && wppilot_cloud_token_row_gone((int) $link['token_id'])
        )
        || get_option('wppilot_cloud_keys', null) === null;

    if (!$needs_attention && function_exists('wppilot_cloud_approvals_status')) {
        $approvals = wppilot_cloud_approvals_status();
        if (($approvals['pending'] ?? 0) > 0) {
            $needs_attention = true;
        }
    }

    if ($needs_attention) {
        return [
            'state' => 'attention',
            'label' => __('Cloud needs attention', domain: 'wppilot'),
            'url' => $url,
        ];
    }

    return [
        'state' => 'connected',
        'label' => __('Cloud connected', domain: 'wppilot'),
        'url' => $url,
    ];
}

/**
 * What the bell shows: first everything that needs a person, read from the same list
 * Home counts ("N things need you"), so the badge and Home always agree; then the newest
 * changes, with their time, which are history and are not counted.
 * Makes zero external HTTP requests.
 *
 * @return array{unread: int, items: list<array{id: string, lamp: string, title: string, detail: string, url: string, time: int, counted: bool, fresh: bool}>}
 */
function wppilot_masthead_notifications(): array
{
    $items = [];
    $attention = function_exists('wppilot_home_attention_items') && function_exists('wppilot_screens_clients')
        ? wppilot_home_attention_items(wppilot_screens_clients())
        : [];
    foreach ($attention as $index => $item) {
        $items[] = [
            'id' => 'attention-' . $index,
            'lamp' => $item['lamp'],
            'title' => $item['title'],
            'detail' => $item['detail'],
            'url' => $item['url'],
            'time' => 0,
            'counted' => true,
            'fresh' => true,
        ];
    }

    if (function_exists('wppilot_notifications_recent_changes') && function_exists('wppilot_notifications_seen_at')) {
        $seen_at = wppilot_notifications_seen_at(get_current_user_id());
        foreach (array_slice(wppilot_notifications_recent_changes(), 0, 5) as $change) {
            $label = function_exists('wppilot_notifications_ability_label')
                ? wppilot_notifications_ability_label($change['ability'])
                : $change['ability'];
            $items[] = [
                'id' => 'change-' . $change['id'],
                'lamp' => $change['at'] > $seen_at ? 'on' : 'off',
                'title' => $label,
                'detail' => (string) $change['who'],
                'url' => add_query_arg(['page' => 'wppilot-changes', 'change' => rawurlencode($change['id'])], admin_url('admin.php')),
                'time' => (int) $change['at'],
                'counted' => false,
                'fresh' => $change['at'] > $seen_at,
            ];
        }
    }

    return [
        'unread' => count($attention),
        'items' => $items,
    ];
}

/**
 * Render the Notifications sheet the bell opens: ruled rows, each with a lamp, its time
 * and a link to the screen that resolves it, or one sentence when there is nothing.
 *
 * @param array{unread: int, items: list<array{id: string, lamp: string, title: string, detail: string, url: string, time: int, counted: bool, fresh: bool}>} $notifications
 */
function wppilot_render_notifications_drawer(array $notifications): void
{
    static $assets_printed = false;
    $brand_name = function_exists('wppilot_brand_name') ? wppilot_brand_name() : 'GoBuildWP';
    $needs = array_values(array_filter($notifications['items'], static fn(array $i): bool => $i['counted']));
    $history = array_values(array_filter($notifications['items'], static fn(array $i): bool => !$i['counted']));
    $row = static function (array $item): void {
        ?>
        <li class="gbw-bellrow<?php echo $item['fresh'] ? ' is-fresh' : ''; ?>">
            <a href="<?php echo esc_url($item['url']); ?>">
                <?php wppilot_ui_lamp($item['lamp']); ?>
                <span class="gbw-bellrow__text">
                    <span class="gbw-bellrow__title"><?php echo esc_html($item['title']); ?></span>
                    <?php if ($item['detail'] !== '') { ?>
                        <span class="gbw-bellrow__detail"><?php echo esc_html($item['detail']); ?></span>
                    <?php } ?>
                </span>
                <?php if ($item['time'] > 0) { ?>
                    <time class="gbw-bellrow__time" datetime="<?php echo esc_attr(gmdate('c', $item['time'])); ?>"><?php
                        echo esc_html(sprintf(
                            /* translators: %s: human time difference, such as "5 mins" */
                            __('%s ago', domain: 'wppilot'),
                            human_time_diff($item['time']),
                        ));
                    ?></time>
                <?php } else { ?>
                    <span class="gbw-bellrow__time"><?php esc_html_e('Now', domain: 'wppilot'); ?></span>
                <?php } ?>
            </a>
        </li>
        <?php
    };
    ?>
    <aside
        id="wppilot-notifications-drawer"
        class="wppilot-notifications-drawer gbw-bell"
        role="dialog"
        aria-label="<?php echo esc_attr(sprintf(/* translators: %s: brand name */ __('%s Notifications', domain: 'wppilot'), $brand_name)); ?>"
        hidden
    >
        <div class="gbw-bell__head">
            <strong><?php esc_html_e('Notifications', domain: 'wppilot'); ?></strong>
            <button
                type="button"
                class="wppilot-notifications-drawer__close gbw-iconbtn"
                aria-label="<?php esc_attr_e('Close notifications', domain: 'wppilot'); ?>"
            ><span class="dashicons dashicons-no-alt" aria-hidden="true"></span></button>
        </div>
        <div class="gbw-bell__body">
            <p class="gbw-bell__group"><?php echo esc_html($needs === []
                ? __('Nothing needs you right now.', domain: 'wppilot')
                : sprintf(
                    /* translators: %d: number of things waiting */
                    _n('%d thing needs you.', '%d things need you.', count($needs), domain: 'wppilot'),
                    count($needs),
                )); ?></p>
            <?php if ($needs !== []) { ?>
                <ul class="gbw-bell__rows"><?php foreach ($needs as $item) { $row($item); } ?></ul>
            <?php } ?>
            <?php if ($history !== []) { ?>
                <p class="gbw-bell__group"><?php esc_html_e('Latest changes', domain: 'wppilot'); ?></p>
                <ul class="gbw-bell__rows"><?php foreach ($history as $item) { $row($item); } ?></ul>
            <?php } ?>
        </div>
        <div class="gbw-bell__foot">
            <a href="<?php echo esc_url(admin_url('admin.php?page=wppilot-changes')); ?>"><?php esc_html_e('View all changes', domain: 'wppilot'); ?></a>
            <?php if (function_exists('wppilot_notifications_seen_url') && $history !== []): ?>
                <a href="<?php echo esc_url(wppilot_notifications_seen_url()); ?>"><?php esc_html_e('Mark changes seen', domain: 'wppilot'); ?></a>
            <?php endif; ?>
        </div>
    </aside>
    <?php if (!$assets_printed):
        $assets_printed = true;
        $js = <<<'JS'
(function () {
    var bell = document.getElementById('wppilot-notifications-bell');
    var drawer = document.getElementById('wppilot-notifications-drawer');
    if (!bell || !drawer) { return; }
    var closeBtn = drawer.querySelector('.wppilot-notifications-drawer__close');
    function setOpen(open) {
        bell.setAttribute('aria-expanded', open ? 'true' : 'false');
        if (open) {
            drawer.removeAttribute('hidden');
            var first = drawer.querySelector('a, button');
            if (first) { first.focus(); }
        } else {
            drawer.setAttribute('hidden', 'hidden');
        }
    }
    bell.addEventListener('click', function () { setOpen(drawer.hasAttribute('hidden')); });
    if (closeBtn) { closeBtn.addEventListener('click', function () { setOpen(false); bell.focus(); }); }
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && !drawer.hasAttribute('hidden')) { setOpen(false); bell.focus(); }
    });
    document.addEventListener('click', function (e) {
        if (!drawer.hasAttribute('hidden') && !drawer.contains(e.target) && !bell.contains(e.target)) { setOpen(false); }
    });
})();
JS;
        wp_print_inline_script_tag($js, ['id' => 'wppilot-masthead-extras-js']);
    endif;
}

/**
 * The seven areas as a track, with the current one filled in navy, and under it
 * the screens inside the current area.
 *
 * Built from the registered submenu rather than a hardcoded list, so it cannot
 * drift when a screen is added, removed, or capability-gated — Pro's Memory tab
 * appears here only because Pro registered it.
 */
function wppilot_render_admin_tabs(): void
{
    $sections = wppilot_admin_sections();
    if (count($sections) < 2) {
        return;
    }

    $current = wppilot_admin_current_section();
    $brand_name = function_exists('wppilot_brand_name') ? wppilot_brand_name() : 'GoBuildWP';
    ?>
    <nav class="gbw-areas" aria-label="<?php echo esc_attr(sprintf(/* translators: %s: brand name */ __('%s areas', domain: 'wppilot'), $brand_name)); ?>">
        <ul class="gbw-areas__track">
        <?php foreach ($sections as $key => $section) {
            $is_current = $key === $current;
            $badge = wppilot_admin_section_badge($key);
            ?>
            <li data-area="<?php echo esc_attr($key); ?>"><a
                class="gbw-area<?php echo $is_current ? ' is-current' : ''; ?>"
                href="<?php echo esc_url(admin_url('admin.php?page=' . (function_exists('wppilot_area_entry_slug') ? wppilot_area_entry_slug($key, $section) : $section['tabs'][0]['slug']))); ?>"
                <?php echo $is_current ? 'aria-current="page"' : ''; ?>
            ><span class="gbw-area__tile"><?php
                // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Fixed SVG markup from a literal table in wppilot_ui_area_glyph().
                echo wppilot_ui_area_glyph($key);
            ?></span><span class="gbw-area__label"><?php echo esc_html($section['heading']); ?></span><?php if ($badge > 0): ?><span class="gbw-count" title="<?php
                esc_attr_e('Waiting for a decision', domain: 'wppilot');
            ?>"><?php echo esc_html((string) $badge); ?></span><?php endif; ?></a></li>
        <?php
        } ?>
        </ul>
    </nav>
    <?php

    wppilot_render_admin_subtabs($sections[$current]['tabs'] ?? [], $current);
}

/**
 * The screens inside the current area, as the third row of the top bar.
 *
 * @param list<array{slug: string, label: string}> $tabs
 */
function wppilot_render_admin_subtabs(array $tabs, string $area = ''): void
{
    if (count($tabs) < 2) {
        return;
    }

    $current = isset($_GET['page']) && is_string($_GET['page']) ? sanitize_key(wp_unslash($_GET['page'])) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only: the admin page slug only marks which tab is current.
    $question = wppilot_nav_area_questions()[$area] ?? '';
    // The area's hub leads the row, so the way back to the overview is always in view.
    $hub = function_exists('wppilot_hub_slugs') ? (wppilot_hub_slugs()[$area] ?? '') : '';
    if ($hub !== '') {
        array_unshift($tabs, ['slug' => $hub, 'label' => __('Overview', domain: 'wppilot')]);
    }
    ?>
    <nav class="gbw-screens" data-area="<?php echo esc_attr($area); ?>" aria-label="<?php esc_attr_e('Screens in this area', domain: 'wppilot'); ?>">
        <?php if ($question !== '') { ?>
            <span class="gbw-screens__question"><?php echo esc_html($question); ?></span>
        <?php } ?>
        <ul class="gbw-screens__list">
        <?php foreach ($tabs as $tab) {
            $is_current = $tab['slug'] === $current;
            ?>
            <li><a
                class="gbw-screen<?php echo $is_current ? ' is-current' : ''; ?>"
                href="<?php echo esc_url(admin_url('admin.php?page=' . $tab['slug'])); ?>"
                <?php echo $is_current ? 'aria-current="page"' : ''; ?>
            ><?php if ($tab['slug'] === $hub) { ?><span class="gbw-screen__glyph" aria-hidden="true"><?php
                // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Fixed SVG markup from a literal table in wppilot_ui_area_glyph().
                echo wppilot_ui_area_glyph($area);
            ?></span><?php } ?><?php echo esc_html($tab['label']); ?></a></li>
        <?php
        } ?>
        </ul>
    </nav>
    <?php
}

/**
 * The current screen's section key.
 */
function wppilot_admin_current_section(): string
{
    $page = isset($_GET['page']) && is_string($_GET['page']) ? sanitize_key(wp_unslash($_GET['page'])) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only: the admin page slug only selects which navigation section is highlighted.

    return wppilot_nav_group($page);
}

/**
 * Count shown beside a section when something there is waiting on a person.
 *
 * Only approvals qualify: a held agent write does nothing until someone decides,
 * so it is the one thing worth pulling attention from every screen.
 */
function wppilot_admin_section_badge(string $section): int
{
    if ($section !== 'review') {
        return 0;
    }

    return wppilot_admin_pending_approvals();
}

/**
 * Agent writes held for a decision, or 0 without Pro's approval queue.
 */
function wppilot_admin_pending_approvals(): int
{
    static $count = null;
    if ($count !== null) {
        return $count;
    }

    $count = 0;
    $counter = 'WPPilot\\Pro\\Approval\\count_pending';
    if (function_exists($counter)) {
        try {
            $count = (int) $counter();
        } catch (\Throwable) {
            $count = 0;
        }
    }

    return $count;
}

/**
 * The sections the current user can open, each with its screens in order.
 *
 * @return array<string, array{heading: string, tabs: non-empty-list<array{slug: string, label: string}>}>
 */
function wppilot_admin_sections(): array
{
    /** @var array<string, list<array{slug: string, label: string, rank: int}>> $bucketed */
    $bucketed = [];
    foreach (wppilot_admin_tabs() as $index => $tab) {
        $bucketed[wppilot_nav_group($tab['slug'])][] = $tab + ['rank' => wppilot_nav_rank($tab['slug']) * 100 + $index];
    }

    $sections = [];
    foreach (wppilot_nav_groups() as $key => $heading) {
        $group_tabs = $bucketed[$key] ?? [];
        if ($group_tabs === []) {
            continue;
        }
        usort($group_tabs, static fn(array $a, array $b): int => $a['rank'] <=> $b['rank']);
        $sections[$key] = [
            'heading' => $heading,
            'tabs' => array_map(
                static fn(array $t): array => ['slug' => $t['slug'], 'label' => $t['label']],
                $group_tabs,
            ),
        ];
    }

    return $sections;
}

/**
 * The GoBuildWP sections the current user may open, in menu order.
 *
 * @return list<array{slug: string, label: string}>
 */
function wppilot_admin_tabs(): array
{
    // @mago-expect lint:no-global -- $submenu is WordPress' menu registry.
    global $submenu;

    // The sidebar hides these entries with CSS rather than unregistering them
    // (see includes/admin/sidebar.php for why removing them breaks the pages),
    // so this array is still the full, authoritative list.
    /** @var array<string, list<array<int, string>>> $submenu */
    $items = $submenu['wppilot-connect'] ?? [];
    if (!is_array($items)) {
        return [];
    }

    $tabs = [];
    foreach ($items as $item) {
        $slug = (string) ($item[2] ?? '');
        if ($slug === '') {
            continue;
        }

        // WordPress allows a submenu entry whose "slug" is an external URL, and
        // the Get Pro link is one. Rendering it here produced a tab labelled with
        // the raw URL, pointing at admin.php?page=https://... — so anything that
        // is not a real page slug belongs in the sidebar only.
        if (str_contains($slug, '://') || str_starts_with($slug, 'wppilot-hub-')) {
            continue;
        }

        $capability = (string) ($item[1] ?? '');
        if ($capability !== '' && !current_user_can($capability)) {
            continue;
        }

        // The sidebar renames each area's first screen after its area; the top bar wants the screen's own name.
        $original = function_exists('wppilot_sidebar_original_title') ? wppilot_sidebar_original_title($slug) : null;
        $label = wppilot_nav_relabels()[$slug] ?? wppilot_admin_tab_label($original ?? (string) ($item[0] ?? $slug), $slug);
        if ($label === $slug) {
            // The title was entirely markup, so there is no text to put on a tab.
            continue;
        }

        $tabs[] = ['slug' => $slug, 'label' => $label];
    }

    return $tabs;
}

/**
 * Reduce a menu title to plain tab text.
 *
 * Menu titles may append markup — "Visual" carries an Experimental badge, and
 * WordPress adds count bubbles the same way. Only the text before the first tag
 * belongs on the tab, or it reads "Visual Experimental".
 */
function wppilot_admin_tab_label(string $title, string $fallback): string
{
    $head = explode('<', $title, limit: 2)[0];
    $label = trim(wp_strip_all_tags($head));

    return $label === '' ? $fallback : $label;
}

/**
 * Give GoBuildWP's link-only screens (approval, OAuth consent, Block Editor Queue, visual runtime,
 * connected apps) their title.
 *
 * They are registered with no parent so they stay out of the menu, and get_admin_page_title()
 * never looks there, so it leaves the global null. admin-header.php then passes that null to
 * strip_tags(), which PHP 8.1 and later report as deprecated on every visit.
 */
function wppilot_title_hidden_admin_page(): void
{
    global $title, $plugin_page, $submenu;

    if (!empty($title) || !is_string($plugin_page) || !str_starts_with($plugin_page, 'wppilot')) {
        return;
    }
    foreach (is_array($submenu[''] ?? null) ? $submenu[''] : [] as $item) {
        if (is_array($item) && ($item[2] ?? null) === $plugin_page && is_string($item[3] ?? null)) {
            $title = $item[3];
            return;
        }
    }
}
add_action('admin_init', 'wppilot_title_hidden_admin_page');
