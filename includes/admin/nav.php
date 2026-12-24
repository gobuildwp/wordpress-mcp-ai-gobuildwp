<?php

// SPDX-FileCopyrightText: 2026 GoBuildWP <dev@gobuildwp.com>
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

/**
 * The one place GoBuildWP's screens are named and ordered.
 *
 * Thirteen screens used to name themselves at their own registration site, which
 * produced two problems this file exists to fix.
 *
 * The names drifted apart. "Configuration" and "Settings" were separate screens
 * whose titles are synonyms, so no label told you which one held the thing you
 * wanted. "Abilities Hub" and "Block Editor Queue" carried internal vocabulary
 * outward. Every screen now takes its label from wppilot_nav_label(), so a
 * rename happens once and reaches the sidebar and the tab rail together.
 *
 * And thirty sibling items read as a list to be searched rather than a
 * structure to be navigated. They sit in seven areas, each named for the
 * question it answers: Home, Connect, Review, Agent, Build, Site care and
 * Settings (see wppilot_nav_area_questions()).
 *
 * Slugs are deliberately untouched. They are in bookmarks, in support threads,
 * and in the `page=` links other plugins may hold; renaming a screen should not
 * break a URL someone saved.
 */

if (!defined('ABSPATH')) {
    exit();
}

/**
 * The seven areas of the top bar, in the order they appear.
 *
 * Each is named for the question it answers: Home (is everything all right),
 * Connect (how an AI app gets in, and who has access), Review (what the AI did
 * and what waits for you), Agent (what it may do and know), Build (what you can
 * make with it), Growth (who visits and what they buy; Pro's screens), Site care (is the site safe to change) and Settings.
 *
 * @return array<string, string>
 */
function wppilot_nav_groups(): array
{
    $groups = [
        'home' => __('Home', domain: 'wppilot'),
        'connect' => __('Connect', domain: 'wppilot'),
        'review' => __('Review', domain: 'wppilot'),
        'agent' => __('Agent', domain: 'wppilot'),
        'build' => __('Build', domain: 'wppilot'),
        'growth' => __('Growth', domain: 'wppilot'),
        'backups' => __('Backups', domain: 'wppilot'),
        'care' => __('Site care', domain: 'wppilot'),
        'settings' => __('Settings', domain: 'wppilot'),
    ];

    /**
     * Filter the top bar's areas.
     *
     * @param array<string, string> $groups Area key to label, in display order.
     */
    /** @var mixed $filtered */
    $filtered = apply_filters('wppilot_nav_groups', $groups);
    if (!is_array($filtered)) {
        return $groups;
    }

    $safe = [];
    /** @var mixed $heading */
    foreach ($filtered as $key => $heading) {
        $safe[(string) $key] = (string) (is_scalar($heading) ? $heading : $key);
    }

    return $safe;
}

/**
 * The question each area answers, shown as the area's lede in the top bar's second row.
 *
 * @return array<string, string>
 */
function wppilot_nav_area_questions(): array
{
    return [
        'home' => __('Is everything all right?', domain: 'wppilot'),
        'connect' => __('How do I let my AI app in, and who has access?', domain: 'wppilot'),
        'review' => __('What did the AI do, and what is waiting for me?', domain: 'wppilot'),
        'agent' => __('What may the AI do, and what does it know?', domain: 'wppilot'),
        'build' => __('What can I make with it?', domain: 'wppilot'),
        'growth' => __('Who visits, and what do they buy?', domain: 'wppilot'),
        'backups' => __('Can I get my site back if something goes wrong?', domain: 'wppilot'),
        'care' => __('Is my site safe to change?', domain: 'wppilot'),
        'settings' => __('How is the plugin set up?', domain: 'wppilot'),
    ];
}

/**
 * Where each known screen sits, in the order it appears inside its area.
 *
 * This wins over the group a screen names for itself through wppilot_nav_map,
 * because the screens that name themselves (Changes, Preview, Prompts, and Pro's
 * Approvals, Licence and Plans) were written against older groupings and would
 * otherwise land wherever their stale key happened to fall.
 *
 * @return array<string, string>
 */
function wppilot_nav_placement(): array
{
    return [
        'wppilot-connect' => 'home',

        'wppilot-setup' => 'connect',
        'wppilot-troubleshoot' => 'connect',

        'wppilot-changes' => 'review',
        'wppilot-pro-approvals' => 'review',
        'wppilot-approvals' => 'review',
        'wppilot-preview' => 'review',
        'wppilot-held-mail' => 'review',
        'wppilot-routines' => 'review',
        'wppilot-request-log' => 'review',

        'wppilot-features' => 'agent',
        'wppilot-abilities' => 'agent',
        'wppilot-context' => 'agent',
        'wppilot-skills' => 'agent',
        'wppilot-pro-memory' => 'agent',
        'wppilot-pro-guardrails' => 'agent',
        'wppilot-codegen' => 'agent',
        'wppilot-sandbox' => 'agent',

        'wppilot-prompts' => 'build',
        'wppilot-design' => 'build',
        'wppilot-themes' => 'build',
        'wppilot-chat' => 'build',
        'gbw-native-sites' => 'build',
        'wppilot-client-preview' => 'build',
        'wppilot-breakpoints' => 'build',

        'wppilot-pro-insights' => 'growth',
        'wppilot-pro-store-insights' => 'growth',
        'wppilot-pro-sales' => 'growth',
        'wppilot-pro-campaign-links' => 'growth',
        'wppilot-pro-ad-conversions' => 'growth',

        'wppilot-pro-migrate' => 'backups',
        'wppilot-backups' => 'backups',
        'wppilot-pro-staging' => 'care',

        'wppilot-settings' => 'settings',
        'wppilot-pro-white-label' => 'settings',
        'wppilot-pro-license' => 'settings',
        'wppilot-pro-activate' => 'settings',
        'wppilot-pro-pricing' => 'settings',
    ];
}

/**
 * Translate a group key from an older navigation to the seven areas, so an
 * add-on that still says 'connection', 'activity' or 'studio' lands somewhere sensible.
 */
function wppilot_nav_legacy_group(string $group): string
{
    return match ($group) {
        'dashboard' => 'home',
        'connection' => 'connect',
        'activity' => 'review',
        'studio', 'prompts' => 'build',
        'system' => 'settings',
        default => $group,
    };
}

/**
 * Every GoBuildWP screen: its label and the group it belongs to.
 *
 * An add-on registering a screen adds itself here through the filter; anything
 * absent still appears on the rail, in the group named by the fallback below.
 *
 * @return array<string, array<array-key, mixed>>
 */
function wppilot_nav_map(): array
{
    $map = [
        // The home screen. The slug stays `wppilot-connect` because it is the parent
        // every other GoBuildWP screen registers under, and renaming it would break
        // every one of those registrations along with any saved link.
        'wppilot-connect' => ['label' => __('Home', domain: 'wppilot'), 'group' => 'home'],

        // How agents reach this site, and whether they are getting through.
        'wppilot-setup' => ['label' => __('Connect a client', domain: 'wppilot'), 'group' => 'connect'],
        'wppilot-troubleshoot' => ['label' => __('Fix a connection', domain: 'wppilot'), 'group' => 'connect'],

        // What an agent is allowed to do, and what it knows before it starts.
        'wppilot-abilities' => ['label' => __('Abilities', domain: 'wppilot'), 'group' => 'agent'],
        'wppilot-context' => ['label' => __('Instructions', domain: 'wppilot'), 'group' => 'agent'],
        'wppilot-skills' => ['label' => __('Skills', domain: 'wppilot'), 'group' => 'agent'],
        'wppilot-pro-memory' => ['label' => __('Memory', domain: 'wppilot'), 'group' => 'agent'],

        // Where work on the site actually gets made.
        'wppilot-chat' => ['label' => __('Chat', domain: 'wppilot'), 'group' => 'build'],
        'wppilot-design' => ['label' => __('Design', domain: 'wppilot'), 'group' => 'build'],
        'wppilot-themes' => ['label' => __('Themes', domain: 'wppilot'), 'group' => 'build'],

        // Deliberately absent: wppilot-gutenberg-finalize. It is a hidden
        // machinery page rather than a destination — see
        // includes/admin/gutenberg-finalizer.php — and keeping it out of this
        // map keeps it off the tab rail as well as out of the sidebar. It names
        // itself through gutenberg_finalizer_title(), which still consults this
        // map first so a rename here would reach it.

        // The machinery underneath.
        'wppilot-sandbox' => ['label' => __('Sandbox', domain: 'wppilot'), 'group' => 'agent'],
        'wppilot-pro-migrate' => ['label' => __('Backup & Migrate', domain: 'wppilot'), 'group' => 'backups'],
        'wppilot-settings' => ['label' => __('Settings', domain: 'wppilot'), 'group' => 'settings'],
    ];

    /**
     * Filter the GoBuildWP screen registry.
     *
     * @param array<string, array<string, mixed>> $map Page slug to label and group.
     */
    /** @var mixed $filtered */
    $filtered = apply_filters('wppilot_nav_map', $map);
    if (!is_array($filtered)) {
        return $map;
    }

    $safe = [];
    /** @var mixed $entry */
    foreach ($filtered as $slug => $entry) {
        if (is_array($entry)) {
            $safe[(string) $slug] = $entry;
        }
    }

    return $safe;
}

/**
 * The label for a screen, for both the WordPress sidebar and the tab rail.
 *
 * Registration sites pass their own previous title as the fallback, so a screen
 * this file does not know about keeps working and simply keeps its old name.
 */
function wppilot_nav_label(string $slug, string $fallback = ''): string
{
    $relabel = wppilot_nav_relabels()[$slug] ?? '';
    if ($relabel !== '') {
        return $relabel;
    }
    $entry = wppilot_nav_map()[$slug] ?? null;
    if (is_array($entry) && is_string($entry['label'] ?? null) && $entry['label'] !== '') {
        return $entry['label'];
    }

    return $fallback !== '' ? $fallback : $slug;
}

/**
 * The group a screen belongs to.
 *
 * Unknown screens land in the last group rather than being dropped: an add-on
 * that has not declared itself should still be reachable.
 */
function wppilot_nav_group(string $slug): string
{
    // An area's hub belongs to that area.
    if (str_starts_with($slug, 'wppilot-hub-') && isset(wppilot_nav_groups()[substr($slug, 12)])) {
        return substr($slug, 12);
    }

    $placed = wppilot_nav_placement()[$slug] ?? null;
    if ($placed !== null && isset(wppilot_nav_groups()[$placed])) {
        return $placed;
    }

    $entry = wppilot_nav_map()[$slug] ?? null;
    if (is_array($entry) && is_string($entry['group'] ?? null) && $entry['group'] !== '') {
        $group = wppilot_nav_legacy_group($entry['group']);
        if (isset(wppilot_nav_groups()[$group])) {
            return $group;
        }
    }

    $groups = wppilot_nav_groups();
    $keys = array_keys($groups);

    return $keys === [] ? 'settings' : (string) end($keys);
}

/**
 * Position of a screen inside its section: placed screens in placement order,
 * everything else after them in the order WordPress registered it.
 */
function wppilot_nav_rank(string $slug): int
{
    if (str_starts_with($slug, 'wppilot-hub-')) {
        return -1;
    }
    $position = array_search($slug, array_keys(wppilot_nav_placement()), strict: true);

    return $position === false ? 1000 : (int) $position;
}

/**
 * Screens whose registered name does not say what the screen is, renamed wherever
 * GoBuildWP lists them: the top bar, the hubs, the sidebar and the browser title.
 *
 * Free's screen holds the rules (approval level, always-ask list, session approvals and
 * the decision log); Pro's holds the queue of actions waiting for a decision.
 *
 * @return array<string, string>
 */
function wppilot_nav_relabels(): array
{
    return [
        'wppilot-approvals' => __('Approval rules', domain: 'wppilot'),
        'wppilot-pro-approvals' => __('Approval queue', domain: 'wppilot'),
    ];
}

/**
 * Top-level sidebar menu label, respecting active white-label settings.
 */
function wppilot_nav_menu_label(): string
{
    return function_exists('wppilot_menu_label') ? wppilot_menu_label() : 'GoBuildWP';
}

/**
 * Product brand name for navigation chrome, respecting active white-label settings.
 */
function wppilot_nav_brand_name(): string
{
    return function_exists('wppilot_brand_name') ? wppilot_brand_name() : 'GoBuildWP';
}
