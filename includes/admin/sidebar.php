<?php

// SPDX-FileCopyrightText: 2026 GoBuildWP <dev@gobuildwp.com>
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

/**
 * One entry in the WordPress sidebar, not fifteen.
 *
 * GoBuildWP has thirteen screens of its own and gains more from Pro. Listed
 * individually in the admin sidebar they pushed every other plugin — and half
 * of WordPress' own menu — below the fold, and they did it on every screen of
 * the site, not just GoBuildWP's. A plugin does not get to own the sidebar
 * because it happens to have a lot of pages. Navigation between GoBuildWP screens
 * belongs on the grouped tab rail inside the plugin, which is easier to read
 * than a flat list of fifteen anyway.
 *
 * This is done with CSS, and that is a deliberate choice rather than a
 * shortcut. The obvious implementation — remove_submenu_page() for each entry —
 * breaks every page it hides:
 *
 *   WordPress resolves a plugin page's hook through get_admin_page_parent(),
 *   which finds the parent by *searching $submenu for the page's slug*. Empty
 *   that array and the parent is unknown, so get_plugin_page_hookname() returns
 *   `admin_page_<slug>` instead of `wppilot_page_<slug>`, no callback is
 *   registered under that name, and admin.php answers "Sorry, you are not
 *   allowed to access this page."
 *
 * So the entries stay registered and stay in $submenu, exactly as WordPress
 * expects. Only their pixels go. The tab rail keeps reading $submenu as it
 * always has, and every page keeps loading.
 */

if (!defined('ABSPATH')) {
    exit();
}

/**
 * The top-level menu slug GoBuildWP registers everything under.
 */
const WPPILOT_SIDEBAR_PARENT = 'wppilot-connect';

/**
 * Whether to collapse the sidebar to the single top-level item.
 *
 * Filterable because it is a presentation choice, and a site that genuinely
 * wants the flat list — or an agency pinning one screen for a client — should
 * be able to say so without editing the plugin.
 */
function wppilot_sidebar_is_collapsed(): bool
{
    return apply_filters('wppilot_collapse_admin_submenu', value: true) !== false;
}

/**
 * Hide GoBuildWP's submenu in the admin sidebar.
 *
 * Scoped to GoBuildWP's own top-level item, so no other plugin's menu is
 * affected, and applied with `display: none` on the container rather than on
 * individual items — WordPress renders that list both as the hover flyout and
 * as the expanded tree on GoBuildWP screens, and both should go.
 *
 * `aria-hidden` is not used and `display: none` is: the items are removed from
 * the accessibility tree along with the visual one, which is correct here
 * because they are duplicated by the tab rail on the page itself. A keyboard or
 * screen-reader user reaches every screen through the rail.
 */
function wppilot_sidebar_hide_submenu(): void
{
    if (!wppilot_sidebar_is_collapsed()) {
        return;
    }

    $selector = '#toplevel_page_' . WPPILOT_SIDEBAR_PARENT;
    $visible = wppilot_sidebar_visible_pages();

    if ($visible === []) {
        $css = $selector . ' .wp-submenu{display:none !important;}';
    } else {
        // Keep one entry per area in the sidebar and hide the rest, which the top bar covers.
        // Slugs are limited to [a-z0-9-] by wppilot_sidebar_visible_pages() and the selector
        // is a constant, so the rule is plain CSS with nothing to escape.
        $keep = [];
        foreach ($visible as $slug) {
            $keep[] = sprintf('%1$s .wp-submenu li:has(> a[href$="page=%2$s"])', $selector, $slug);
        }
        $css = $selector . ' .wp-submenu li:not(.wp-submenu-head){display:none !important;}' . implode(',', $keep) . '{display:list-item !important;}';
    }

    // An inline-only stylesheet: the rule depends on a filter, so there is no file to load.
    wp_register_style('wppilot-collapse-submenu', false, [], WPPILOT_VERSION);
    wp_enqueue_style('wppilot-collapse-submenu');
    wp_add_inline_style('wppilot-collapse-submenu', $css);
}

/**
 * GoBuildWP screens that stay listed in the admin sidebar while the rest collapse into the top bar.
 *
 * By default that is the first screen of each of the seven areas, which the sidebar then
 * labels with the area's name (see wppilot_sidebar_order_pages()), so the sidebar and the
 * top bar show the same seven entries in the same order.
 *
 * @return list<string> Page slugs.
 */
function wppilot_sidebar_visible_pages(): array
{
    /** @var mixed $slugs */
    $slugs = apply_filters('wppilot_sidebar_visible_pages', array_values(wppilot_sidebar_area_entries()));
    if (!is_array($slugs)) {
        return [];
    }
    // A screen GoBuildWP already places in an area is reached through that area's entry, so an
    // add-on asking for it here (Pro's Native websites) does not get a stray sidebar item.
    $entries = wppilot_sidebar_area_entries();
    $placed = function_exists('wppilot_nav_placement') ? wppilot_nav_placement() : [];
    $clean = [];
    foreach ($slugs as $slug) {
        if (!is_string($slug) || preg_match('/^[a-z0-9-]+$/', $slug) !== 1) {
            continue;
        }
        if (isset($placed[$slug]) && !in_array($slug, $entries, true)) {
            continue;
        }
        $clean[] = $slug;
    }
    return array_values(array_unique($clean));
}

/**
 * The screen each area opens on: area key => page slug, for the screens the current user can open.
 *
 * @return array<string, string>
 */
function wppilot_sidebar_area_entries(): array
{
    if (!function_exists('wppilot_admin_sections')) {
        return [];
    }
    $entries = [];
    foreach (wppilot_admin_sections() as $area => $section) {
        $entries[$area] = function_exists('wppilot_area_entry_slug') ? wppilot_area_entry_slug($area, $section) : $section['tabs'][0]['slug'];
    }
    return $entries;
}

/**
 * The menu title a screen registered with, before the sidebar renamed it after its area.
 *
 * The top bar reads screen names from the submenu, so it asks here first.
 */
function wppilot_sidebar_original_title(string $slug, ?string $title = null): ?string
{
    static $titles = [];
    if ($title !== null) {
        $titles[$slug] = $title;
    }
    return $titles[$slug] ?? null;
}

add_action('admin_enqueue_scripts', callback: 'wppilot_sidebar_hide_submenu');

/**
 * Order the sidebar entries by area, then by their place inside the area, and name each
 * area's first screen after the area, so the sidebar reads Home, Connect, Review, Agent,
 * Build, Site care, Settings like the top bar. Nothing is removed from $submenu.
 */
function wppilot_sidebar_order_pages(): void
{
    global $submenu;
    if (!isset($submenu[WPPILOT_SIDEBAR_PARENT]) || !is_array($submenu[WPPILOT_SIDEBAR_PARENT])) {
        return;
    }
    $areas = array_flip(array_keys(wppilot_nav_groups()));
    $keyed = [];
    foreach (array_values($submenu[WPPILOT_SIDEBAR_PARENT]) as $index => $item) {
        $slug = (string) ($item[2] ?? '');
        $area = str_contains($slug, '://') ? count($areas) : ($areas[wppilot_nav_group($slug)] ?? count($areas));
        $keyed[] = ['sort' => [$area, wppilot_nav_rank($slug), $index], 'item' => $item];
    }
    usort($keyed, static fn(array $a, array $b): int => $a['sort'] <=> $b['sort']);
    $submenu[WPPILOT_SIDEBAR_PARENT] = array_column($keyed, 'item');

    // Rename the screens whose registered names do not say what they are; the page title
    // (index 3) follows, so the browser tab agrees with the top bar.
    foreach ($submenu[WPPILOT_SIDEBAR_PARENT] as $i => $item) {
        $relabel = wppilot_nav_relabels()[(string) ($item[2] ?? '')] ?? '';
        if ($relabel !== '') {
            $submenu[WPPILOT_SIDEBAR_PARENT][$i][0] = esc_html($relabel);
            $submenu[WPPILOT_SIDEBAR_PARENT][$i][3] = $relabel;
        }
    }

    if (!wppilot_sidebar_is_collapsed()) {
        return;
    }

    $groups = wppilot_nav_groups();
    $firsts = array_flip(wppilot_sidebar_area_entries());
    foreach ($submenu[WPPILOT_SIDEBAR_PARENT] as $i => $item) {
        $slug = (string) ($item[2] ?? '');
        $area = $firsts[$slug] ?? null;
        if ($area === null || !isset($groups[$area])) {
            continue;
        }
        $title = (string) ($item[0] ?? '');
        wppilot_sidebar_original_title($slug, $title);
        // Keep any count bubble the screen appended to its own title.
        $markup = str_contains($title, '<') ? substr($title, (int) strpos($title, '<')) : '';
        if ($area === 'review' && $markup === '' && function_exists('wppilot_admin_pending_approvals')) {
            $pending = wppilot_admin_pending_approvals();
            if ($pending > 0) {
                $markup = sprintf(' <span class="awaiting-mod"><span class="pending-count">%d</span></span>', $pending);
            }
        }
        $submenu[WPPILOT_SIDEBAR_PARENT][$i][0] = esc_html($groups[$area]) . ($markup !== '' ? ' ' . ltrim($markup) : '');
    }
}
add_action('admin_menu', callback: 'wppilot_sidebar_order_pages', priority: 9999);

/**
 * Highlight the current area's entry in the sidebar while one of its other screens is open.
 */
function wppilot_sidebar_current_entry(mixed $submenu_file, mixed $parent_file): mixed
{
    if ($parent_file !== WPPILOT_SIDEBAR_PARENT || !wppilot_sidebar_is_collapsed()) {
        return $submenu_file;
    }
    $page = isset($_GET['page']) && is_string($_GET['page']) ? sanitize_key(wp_unslash($_GET['page'])) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only: the admin page slug only picks which sidebar entry is highlighted.
    if ($page === '' || in_array($page, wppilot_sidebar_visible_pages(), true)) {
        return $submenu_file;
    }
    return wppilot_sidebar_area_entries()[wppilot_nav_group($page)] ?? $submenu_file;
}
add_filter('submenu_file', 'wppilot_sidebar_current_entry', 10, 2);
