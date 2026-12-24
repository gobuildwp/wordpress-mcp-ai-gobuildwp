<?php

// SPDX-FileCopyrightText: 2026 GoBuildWP <dev@gobuildwp.com>
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

/**
 * What each GoBuildWP screen is for and what it currently holds.
 *
 * One reader of live state per screen feeds three places, so they cannot
 * disagree: the area hubs (a card per screen with one figure), the header of the
 * screen itself (a situation sentence and a row of figures), and the hub's own
 * summary line. Nothing here is invented: a figure whose source is not on this
 * site is left out rather than shown as zero.
 *
 * Also here: the hub pages themselves, and the collapsing of other plugins'
 * admin notices into one disclosure on GoBuildWP screens.
 */

if (!defined('ABSPATH')) {
    exit();
}

/**
 * Hub page slugs are this prefix plus the area key.
 */
const WPPILOT_HUB_PREFIX = 'wppilot-hub-';

/**
 * Per screen: a dashicon, whether Pro provides it, and one plain sentence on what it is for.
 *
 * @return array<string, array{icon: string, pro: bool, desc: string}>
 */
function wppilot_screen_catalog(): array
{
    static $catalog = null;
    if ($catalog !== null) {
        return $catalog;
    }

    $catalog = [
        'wppilot-setup' => ['icon' => 'admin-links', 'pro' => false, 'desc' => __('Add an AI app, and see every app that has connected.', domain: 'wppilot')],
        'wppilot-troubleshoot' => ['icon' => 'sos', 'pro' => false, 'desc' => __('Find out why an AI app cannot connect, and fix it.', domain: 'wppilot')],

        'wppilot-changes' => ['icon' => 'backup', 'pro' => false, 'desc' => __('Every change an agent made, with undo where it is possible.', domain: 'wppilot')],
        'wppilot-pro-approvals' => ['icon' => 'yes-alt', 'pro' => true, 'desc' => __('Agent actions held until you approve or deny them.', domain: 'wppilot')],
        'wppilot-approvals' => ['icon' => 'shield', 'pro' => false, 'desc' => __('How often agents stop to ask, and every decision a person made.', domain: 'wppilot')],
        'wppilot-preview' => ['icon' => 'visibility', 'pro' => false, 'desc' => __('Changes an agent proposed. Nothing happens until you apply one.', domain: 'wppilot')],
        'wppilot-held-mail' => ['icon' => 'email-alt', 'pro' => false, 'desc' => __('Email WordPress tried to send while an agent was working.', domain: 'wppilot')],
        'wppilot-routines' => ['icon' => 'clock', 'pro' => false, 'desc' => __('Checks that run on a schedule and report what they find.', domain: 'wppilot')],
        'wppilot-request-log' => ['icon' => 'list-view', 'pro' => false, 'desc' => __('Each request an AI app sent to this site, newest first.', domain: 'wppilot')],

        'wppilot-features' => ['icon' => 'screenoptions', 'pro' => false, 'desc' => __('Switch off the tool groups agents do not need here.', domain: 'wppilot')],
        'wppilot-abilities' => ['icon' => 'admin-tools', 'pro' => false, 'desc' => __('Every ability agents can call, and the ones you switched off.', domain: 'wppilot')],
        'wppilot-context' => ['icon' => 'format-aside', 'pro' => false, 'desc' => __('Standing instructions agents read before they start.', domain: 'wppilot')],
        'wppilot-skills' => ['icon' => 'welcome-learn-more', 'pro' => false, 'desc' => __('Step-by-step guides agents follow for common jobs.', domain: 'wppilot')],
        'wppilot-pro-memory' => ['icon' => 'database', 'pro' => true, 'desc' => __('What agents keep about this site between sessions.', domain: 'wppilot')],
        'wppilot-pro-guardrails' => ['icon' => 'shield-alt', 'pro' => true, 'desc' => __('Rules that refuse matching agent writes and tell the agent why.', domain: 'wppilot')],
        'wppilot-codegen' => ['icon' => 'editor-code', 'pro' => true, 'desc' => __('Code an agent generated for this site, switched on only by you.', domain: 'wppilot')],
        'wppilot-sandbox' => ['icon' => 'hammer', 'pro' => false, 'desc' => __('PHP plugins an agent wrote, loaded with crash recovery.', domain: 'wppilot')],

        'wppilot-prompts' => ['icon' => 'lightbulb', 'pro' => false, 'desc' => __('Industry briefs to start a build from.', domain: 'wppilot')],
        'wppilot-design' => ['icon' => 'art', 'pro' => false, 'desc' => __('The design agents build with: colours, type and spacing.', domain: 'wppilot')],
        'wppilot-themes' => ['icon' => 'admin-appearance', 'pro' => false, 'desc' => __('Free GoBuildWP themes you can install from here.', domain: 'wppilot')],
        'wppilot-chat' => ['icon' => 'format-chat', 'pro' => false, 'desc' => __('Talk to an agent without leaving WordPress.', domain: 'wppilot')],
        'gbw-native-sites' => ['icon' => 'admin-site-alt3', 'pro' => true, 'desc' => __('Plan, draft and preview a new site, then install it once approved.', domain: 'wppilot')],
        'wppilot-client-preview' => ['icon' => 'share', 'pro' => true, 'desc' => __('Links that show one unpublished post to someone without an account.', domain: 'wppilot')],
        'wppilot-breakpoints' => ['icon' => 'smartphone', 'pro' => true, 'desc' => __('Check how a page changes across screen sizes before you publish it.', domain: 'wppilot')],

        'wppilot-pro-insights' => ['icon' => 'chart-area', 'pro' => true, 'desc' => __('Visitors, where they came from and what they did, counted on this site.', domain: 'wppilot')],
        'wppilot-pro-store-insights' => ['icon' => 'store', 'pro' => true, 'desc' => __('Sales, customers, refunds and where shoppers stop before they buy.', domain: 'wppilot')],
        'wppilot-pro-sales' => ['icon' => 'chart-bar', 'pro' => true, 'desc' => __('Sales of downloads, memberships, courses and donations.', domain: 'wppilot')],
        'wppilot-pro-campaign-links' => ['icon' => 'megaphone', 'pro' => true, 'desc' => __('Tagged links for newsletters, ads and posts, so you see which one worked.', domain: 'wppilot')],
        'wppilot-pro-ad-conversions' => ['icon' => 'money-alt', 'pro' => true, 'desc' => __('Tell ad platforms about purchases and leads from visitors who agreed.', domain: 'wppilot')],

        'wppilot-pro-migrate' => ['icon' => 'migrate', 'pro' => true, 'desc' => __('Encrypted backups, test restores and site-to-site moves.', domain: 'wppilot')],
        'wppilot-pro-staging' => ['icon' => 'admin-multisite', 'pro' => true, 'desc' => __('Copies of this site to try changes on, merged back when ready.', domain: 'wppilot')],

        'wppilot-settings' => ['icon' => 'admin-generic', 'pro' => false, 'desc' => __('Agent access, the safety profile and how the plugin behaves.', domain: 'wppilot')],
        'wppilot-pro-white-label' => ['icon' => 'tag', 'pro' => true, 'desc' => __('Your own name and logo in place of GoBuildWP.', domain: 'wppilot')],
        'wppilot-pro-license' => ['icon' => 'admin-network', 'pro' => true, 'desc' => __('Your Pro licence and what it covers.', domain: 'wppilot')],
        'wppilot-pro-activate' => ['icon' => 'unlock', 'pro' => true, 'desc' => __('Activate Pro on this site.', domain: 'wppilot')],
        'wppilot-pro-pricing' => ['icon' => 'cart', 'pro' => true, 'desc' => __('Pro plans and what each one includes.', domain: 'wppilot')],
    ];

    return $catalog;
}

/**
 * Whether a Pro screen should show as locked: Pro is installed but its licence is not active.
 * The licence, activation and pricing screens are how it gets unlocked, so they never lock.
 */
function wppilot_screen_is_locked(string $slug): bool
{
    $entry = wppilot_screen_catalog()[$slug] ?? null;
    if ($entry === null || !$entry['pro'] || in_array($slug, ['wppilot-pro-license', 'wppilot-pro-activate', 'wppilot-pro-pricing'], true)) {
        return false;
    }

    return !(function_exists('wppilot_pro_is_active') && wppilot_pro_is_active());
}

/**
 * The page slug of the current admin request.
 */
function wppilot_screens_current_page(): string
{
    return isset($_GET['page']) && is_string($_GET['page']) ? sanitize_key(wp_unslash($_GET['page'])) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only: the admin page slug only decides what is displayed.
}

/**
 * The AI apps that have connected, read once per request.
 *
 * @return array<string, array<string, mixed>>
 */
function wppilot_screens_clients(): array
{
    static $clients = null;
    if ($clients === null) {
        $clients = function_exists('wppilot_dashboard_client_activity') ? wppilot_dashboard_client_activity() : [];
    }

    return $clients;
}

/**
 * MCP requests logged since a time, or null without the request log.
 */
function wppilot_screens_requests_since(int $since): ?int
{
    if (!function_exists('wppilot_mcp_request_log_installed') || !wppilot_mcp_request_log_installed()) {
        return null;
    }
    // @mago-expect lint:no-global -- $wpdb is WordPress' database handle.
    global $wpdb;
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- COUNT over the plugin's own capped, indexed table.
    $count = $wpdb->get_var($wpdb->prepare(
        'SELECT COUNT(*) FROM %i WHERE created_at >= %s',
        wppilot_mcp_request_log_table(),
        gmdate('Y-m-d H:i:s', $since),
    ));

    return (int) $count;
}

/**
 * Start of today in the site's time zone, as a Unix timestamp.
 */
function wppilot_screens_today_start(): int
{
    return (new DateTimeImmutable('today', wp_timezone()))->getTimestamp();
}

/**
 * Saved memories, or null without Pro's memory store.
 */
function wppilot_screens_memory_count(): ?int
{
    if (!post_type_exists('wppilot_memory')) {
        return null;
    }
    $total = 0;
    foreach ((array) wp_count_posts('wppilot_memory') as $status => $count) {
        if (!in_array($status, ['trash', 'auto-draft', 'inherit'], true)) {
            $total += (int) $count;
        }
    }

    return $total;
}

/**
 * Skills agents can find, or null without the skills registry.
 */
function wppilot_screens_skill_count(): ?int
{
    if (!function_exists('WPPilot\\Skills\\Sources\\all')) {
        return null;
    }
    try {
        return count(\WPPilot\Skills\Sources\all());
    } catch (\Throwable) {
        return null;
    }
}

/**
 * Abilities agents can use and how many the site owner switched off.
 *
 * @return array{total: int, off: int}
 */
function wppilot_screens_abilities(): array
{
    static $abilities = null;
    if ($abilities !== null) {
        return $abilities;
    }
    $exposure = function_exists('wppilot_dashboard_exposure') ? wppilot_dashboard_exposure() : ['total' => 0];
    $off = 0;
    if (function_exists('wppilot_get_ability_rules')) {
        foreach (wppilot_get_ability_rules() as $rule) {
            $off += !empty($rule['disabled']) ? 1 : 0;
        }
    }
    $total = (int) ($exposure['total'] ?? 0);
    // The Abilities screen keeps blocked abilities registered so it can list them, which
    // would count abilities agents cannot call. Count there the way the policy enforces
    // everywhere else, so this number matches Home and the Agent overview.
    if (
        function_exists('wppilot_is_ability_hub_screen')
        && wppilot_is_ability_hub_screen()
        && function_exists('wppilot_registered_abilities')
        && function_exists('wppilot_ability_is_hub_protected')
    ) {
        $rules = function_exists('wppilot_get_ability_rules') ? wppilot_get_ability_rules() : [];
        $total = 0;
        foreach (wppilot_registered_abilities() as $ability) {
            if (!$ability instanceof WP_Ability) {
                continue;
            }
            $name = $ability->get_name();
            $blocked = ($rules[$name]['disabled'] ?? false) === true
                || (function_exists('wppilot_ability_is_held') && wppilot_ability_is_held($name))
                || (function_exists('wppilot_safety_profile_allows_ability') && !wppilot_safety_profile_allows_ability($ability));
            if (!$blocked || wppilot_ability_is_hub_protected($name)) {
                $total++;
            }
        }
    }
    $abilities = ['total' => $total, 'off' => $off];

    return $abilities;
}

/**
 * Backups Pro holds and when the newest finished, or null without Pro's backup store.
 *
 * @return array{count: int, last: int}|null
 */
function wppilot_screens_backups(): ?array
{
    if (!function_exists('WPPilot\\Kits\\SiteMigrate\\backups_index')) {
        return null;
    }
    $count = 0;
    $last = 0;
    foreach (\WPPilot\Kits\SiteMigrate\backups_index() as $record) {
        if (!is_array($record)) {
            continue;
        }
        $done = (int) ($record['completed_at'] ?? 0);
        if ($done > 0 && ($record['status'] ?? '') !== 'failed') {
            $count++;
            $last = max($last, $done);
        }
    }

    return ['count' => $count, 'last' => $last];
}

/**
 * Staging copies Pro tracks, or null without Pro's staging store.
 */
function wppilot_screens_staging_count(): ?int
{
    return function_exists('WPPilot\\Kits\\Staging\\staging_sites_index') ? count(\WPPilot\Kits\Staging\staging_sites_index()) : null;
}

/**
 * The active design's name, '' when none is active, or null without the design library.
 */
function wppilot_screens_design_name(): ?string
{
    if (!function_exists('WPPilot\\Design\\Store\\get_active_slug') || !function_exists('WPPilot\\Design\\Library\\find')) {
        return null;
    }
    $slug = \WPPilot\Design\Store\get_active_slug();
    if ($slug === '') {
        return '';
    }
    $design = \WPPilot\Design\Library\find($slug);

    return $design !== null && $design['name'] !== '' ? $design['name'] : $slug;
}

/**
 * The safety profile's label.
 */
function wppilot_screens_profile_label(): string
{
    $profiles = wppilot_safety_profiles();
    $profile = wppilot_get_safety_profile();

    return (string) ($profiles[$profile]['label'] ?? $profile);
}

/**
 * A figure for a screen's header row.
 *
 * @return array{label: string, value: string, note: string, url: string, warn: bool}
 */
function wppilot_screens_figure(string $label, int|string $value, string $note = '', string $url = '', bool $warn = false): array
{
    return [
        'label' => $label,
        'value' => is_int($value) ? number_format_i18n($value) : $value,
        'note' => $note,
        'url' => $url,
        'warn' => $warn,
    ];
}

/**
 * What a screen holds right now.
 *
 * - card: the short figure on the screen's hub card, with its lamp
 * - sentence: the situation sentence under the screen's title
 * - figures: two to four figures for the row under that sentence
 *
 * Every key is optional; a screen without a cheap, real reading has none.
 *
 * @return array{card?: string, lamp?: string, sentence?: string, figures?: list<array{label: string, value: string, note: string, url: string, warn: bool}>}
 */
function wppilot_screen_facts(string $slug): array
{
    static $cache = [];
    if (isset($cache[$slug])) {
        return $cache[$slug];
    }

    try {
        $facts = wppilot_screen_facts_read($slug);
    } catch (\Throwable) {
        // A reading that fails leaves the screen without figures; it never takes the screen down.
        $facts = [];
    }
    $cache[$slug] = $facts;

    return $facts;
}

/**
 * @return array{card?: string, lamp?: string, sentence?: string, figures?: list<array{label: string, value: string, note: string, url: string, warn: bool}>}
 */
function wppilot_screen_facts_read(string $slug): array
{
    $url = static fn(string $page): string => admin_url('admin.php?page=' . $page);

    switch ($slug) {
        case 'wppilot-setup':
            $clients = wppilot_screens_clients();
            $reachable = count(array_filter($clients, static fn(array $c): bool => !empty($c['reachable'])));
            $last = '';
            foreach ($clients as $client) {
                $last = max($last, (string) ($client['last_seen'] ?? ''));
            }
            $last_ts = $last !== '' ? strtotime(preg_match('/[TZ+]/', $last) === 1 ? $last : $last . ' UTC') : false;
            return [
                'card' => sprintf(
                    /* translators: 1: AI apps that can reach the site, 2: AI apps that ever connected */
                    __('%1$d of %2$d can reach this site', domain: 'wppilot'),
                    $reachable,
                    count($clients),
                ),
                'lamp' => $reachable > 0 ? 'on' : 'off',
                'sentence' => $clients === []
                    ? __('No AI app has connected yet.', domain: 'wppilot')
                    : sprintf(
                        /* translators: %d: number of AI apps */
                        _n('%d AI app can reach this site.', '%d AI apps can reach this site.', $reachable, domain: 'wppilot'),
                        $reachable,
                    ),
                'figures' => [
                    wppilot_screens_figure(__('Can reach this site', domain: 'wppilot'), $reachable),
                    wppilot_screens_figure(__('Have ever connected', domain: 'wppilot'), count($clients)),
                    wppilot_screens_figure(
                        __('Last seen', domain: 'wppilot'),
                        $last_ts !== false ? sprintf(
                            /* translators: %s: human time difference, such as "5 mins" */
                            __('%s ago', domain: 'wppilot'),
                            human_time_diff($last_ts),
                        ) : __('Never', domain: 'wppilot'),
                    ),
                ],
            ];

        case 'wppilot-troubleshoot':
            $error = wppilot_get_mcp_dependency_error();
            $enabled = wppilot_is_enabled();
            return [
                'card' => $error !== null
                    ? __('The MCP server cannot start', domain: 'wppilot')
                    : ($enabled ? __('The MCP server is loaded', domain: 'wppilot') : __('Agent access is off', domain: 'wppilot')),
                'lamp' => $error !== null ? 'bad' : ($enabled ? 'on' : 'off'),
                'sentence' => $error !== null
                    ? __('The MCP server cannot start, so no AI app can connect.', domain: 'wppilot')
                    : ($enabled
                        ? __('The MCP server is loaded. If an app still cannot connect, start here.', domain: 'wppilot')
                        : __('Agent access is off, so no AI app can connect until it is on.', domain: 'wppilot')),
            ];

        case 'wppilot-changes':
            $day = wppilot_count_change_log(['kind' => 'change', 'since' => gmdate('Y-m-d H:i:s', time() - DAY_IN_SECONDS)]);
            // Home's figure is the sum of its seven cached calendar days; use the same number here
            // so the two screens never disagree.
            $week = function_exists('wppilot_home_week')
                ? (int) array_sum(wppilot_home_week()['changes'])
                : wppilot_count_change_log(['kind' => 'change', 'since' => gmdate('Y-m-d H:i:s', time() - 7 * DAY_IN_SECONDS)]);
            $undoable = wppilot_count_change_log(['status' => 'undoable']);
            $undone = wppilot_count_change_log(['status' => 'rolled-back']);
            return [
                'card' => sprintf(
                    /* translators: %d: number of changes */
                    _n('%d in the last 24 hours', '%d in the last 24 hours', $day, domain: 'wppilot'),
                    $day,
                ),
                'lamp' => $day > 0 ? 'on' : 'off',
                'sentence' => sprintf(
                    /* translators: 1: changes in the last day, 2: changes that can be undone */
                    _n(
                        'Agents made %1$d change in the last day. %2$d in the log can be undone.',
                        'Agents made %1$d changes in the last day. %2$d in the log can be undone.',
                        $day,
                        domain: 'wppilot',
                    ),
                    $day,
                    $undoable,
                ),
                'figures' => [
                    wppilot_screens_figure(__('Last 24 hours', domain: 'wppilot'), $day),
                    wppilot_screens_figure(__('Last 7 days', domain: 'wppilot'), $week),
                    wppilot_screens_figure(__('Can be undone', domain: 'wppilot'), $undoable),
                    wppilot_screens_figure(__('Undone', domain: 'wppilot'), $undone),
                ],
            ];

        case 'wppilot-pro-approvals':
            if (!function_exists('WPPilot\\Pro\\Approval\\count_pending')) {
                return [];
            }
            $pending = wppilot_admin_pending_approvals();
            return [
                'card' => sprintf(
                    /* translators: %d: number of actions waiting */
                    __('%d waiting', domain: 'wppilot'),
                    $pending,
                ),
                'lamp' => $pending > 0 ? 'warn' : 'off',
                'sentence' => $pending === 0
                    ? __('Nothing is waiting for you.', domain: 'wppilot')
                    : sprintf(
                        /* translators: %d: number of actions waiting */
                        _n('%d action is waiting for you.', '%d actions are waiting for you.', $pending, domain: 'wppilot'),
                        $pending,
                    ),
            ];

        case 'wppilot-approvals':
            if (!function_exists('wppilot_approval_level_current') || !function_exists('wppilot_approval_levels')) {
                return [];
            }
            $levels = wppilot_approval_levels();
            $current = wppilot_approval_level_current();
            $level = isset($levels[$current]) ? $levels[$current]['label'] : __('Custom', domain: 'wppilot');
            $sessions = function_exists('wppilot_confirmation_sessions') ? count(wppilot_confirmation_sessions()) : 0;
            return [
                'card' => sprintf(
                    /* translators: %s: approval level name, such as "Balanced" */
                    __('Level: %s', domain: 'wppilot'),
                    $level,
                ),
                'lamp' => 'on',
                'sentence' => sprintf(
                    /* translators: 1: approval level name, 2: number of active session approvals */
                    _n(
                        'Agents ask at the %1$s level. %2$d session approval is active.',
                        'Agents ask at the %1$s level. %2$d session approvals are active.',
                        $sessions,
                        domain: 'wppilot',
                    ),
                    $level,
                    $sessions,
                ),
            ];

        case 'wppilot-preview':
            $proposed = function_exists('wppilot_home_proposed_count') ? wppilot_home_proposed_count() : null;
            if ($proposed === null) {
                return [];
            }
            return [
                'card' => sprintf(
                    /* translators: %d: number of proposed changes */
                    __('%d waiting', domain: 'wppilot'),
                    $proposed,
                ),
                'lamp' => $proposed > 0 ? 'warn' : 'off',
                'sentence' => $proposed === 0
                    ? __('No proposed change is waiting.', domain: 'wppilot')
                    : sprintf(
                        /* translators: %d: number of proposed changes */
                        _n('%d proposed change is waiting for you.', '%d proposed changes are waiting for you.', $proposed, domain: 'wppilot'),
                        $proposed,
                    ),
            ];

        case 'wppilot-held-mail':
            $held = function_exists('wppilot_home_held_mail_count') ? wppilot_home_held_mail_count() : null;
            if ($held === null) {
                return [];
            }
            return [
                'card' => sprintf(
                    /* translators: %d: number of held emails */
                    __('%d held', domain: 'wppilot'),
                    $held,
                ),
                'lamp' => $held > 0 ? 'warn' : 'off',
                'sentence' => $held === 0
                    ? __('No email is held.', domain: 'wppilot')
                    : sprintf(
                        /* translators: %d: number of held emails */
                        _n('%d email is held and has not been sent.', '%d emails are held and have not been sent.', $held, domain: 'wppilot'),
                        $held,
                    ),
            ];

        case 'wppilot-routines':
            if (!function_exists('WPPilot\\Kits\\ScheduledAudits\\all_routines')) {
                return [];
            }
            $routines = \WPPilot\Kits\ScheduledAudits\all_routines();
            $active = count(array_filter($routines, static fn(array $r): bool => ($r['enabled'] ?? true) === true));
            return [
                'card' => $routines === []
                    ? __('None set up yet', domain: 'wppilot')
                    : sprintf(
                        /* translators: 1: active routines, 2: all routines */
                        __('%1$d of %2$d active', domain: 'wppilot'),
                        $active,
                        count($routines),
                    ),
                'lamp' => $active > 0 ? 'on' : 'off',
                'sentence' => $routines === []
                    ? __('No routine is set up yet.', domain: 'wppilot')
                    : sprintf(
                        /* translators: 1: active routines, 2: all routines */
                        _n('%1$d of %2$d routine is running on schedule.', '%1$d of %2$d routines are running on schedule.', count($routines), domain: 'wppilot'),
                        $active,
                        count($routines),
                    ),
            ];

        case 'wppilot-request-log':
            $today = wppilot_screens_requests_since(wppilot_screens_today_start());
            if ($today === null) {
                return [];
            }
            $day = (int) wppilot_screens_requests_since(time() - DAY_IN_SECONDS);
            return [
                'card' => sprintf(
                    /* translators: %d: number of requests */
                    __('%d today', domain: 'wppilot'),
                    $today,
                ),
                'lamp' => $today > 0 ? 'on' : 'off',
                'sentence' => sprintf(
                    /* translators: %d: number of requests */
                    _n('AI apps sent %d request today.', 'AI apps sent %d requests today.', $today, domain: 'wppilot'),
                    $today,
                ),
                'figures' => [
                    wppilot_screens_figure(__('Today', domain: 'wppilot'), $today),
                    wppilot_screens_figure(__('Last 24 hours', domain: 'wppilot'), $day),
                    wppilot_screens_figure(
                        __('Kept in the log', domain: 'wppilot'),
                        defined('WPPILOT_MCP_REQUEST_LOG_MAX_ROWS') ? (int) WPPILOT_MCP_REQUEST_LOG_MAX_ROWS : 0,
                        __('Newest requests only', domain: 'wppilot'),
                    ),
                ],
            ];

        case 'wppilot-features':
            if (!function_exists('WPPilot\\Kits\\Runtime\\seen_kit') || !function_exists('wppilot_features_switched_off')) {
                return [];
            }
            $kits = count(\WPPilot\Kits\Runtime\seen_kit());
            $off = count(wppilot_features_switched_off());
            return [
                'card' => sprintf(
                    /* translators: 1: tool groups on, 2: all tool groups */
                    __('%1$d of %2$d groups on', domain: 'wppilot'),
                    max(0, $kits - $off),
                    $kits,
                ),
                'lamp' => 'on',
                'sentence' => sprintf(
                    /* translators: 1: tool groups on, 2: tool groups switched off */
                    _n('%1$d tool group is on and %2$d is switched off.', '%1$d tool groups are on and %2$d are switched off.', max(0, $kits - $off), domain: 'wppilot'),
                    max(0, $kits - $off),
                    $off,
                ),
            ];

        case 'wppilot-abilities':
            $abilities = wppilot_screens_abilities();
            $held = 0;
            if (function_exists('wppilot_ability_hold_groups')) {
                foreach (wppilot_ability_hold_groups() as $names) {
                    $held += is_array($names) ? count($names) : 0;
                }
            }
            return [
                'card' => sprintf(
                    /* translators: 1: abilities available, 2: abilities switched off */
                    __('%1$d available, %2$d switched off', domain: 'wppilot'),
                    $abilities['total'],
                    $abilities['off'],
                ),
                'lamp' => $held > 0 ? 'warn' : 'on',
                'sentence' => sprintf(
                    /* translators: 1: abilities available, 2: abilities switched off */
                    _n('Agents can use %1$d ability. You switched off %2$d.', 'Agents can use %1$d abilities. You switched off %2$d.', $abilities['total'], domain: 'wppilot'),
                    $abilities['total'],
                    $abilities['off'],
                ),
                'figures' => [
                    wppilot_screens_figure(__('Available to agents', domain: 'wppilot'), $abilities['total']),
                    wppilot_screens_figure(__('Switched off by you', domain: 'wppilot'), $abilities['off']),
                    wppilot_screens_figure(__('New, held for you', domain: 'wppilot'), $held, '', '', $held > 0),
                ],
            ];

        case 'wppilot-context':
            if (!function_exists('WPPilot\\Context\\instructions_is_enabled') || !function_exists('WPPilot\\Context\\instructions_get_content')) {
                return [];
            }
            $on = \WPPilot\Context\instructions_is_enabled();
            $written = trim(\WPPilot\Context\instructions_get_content()) !== '';
            return [
                'card' => $on && $written ? __('On', domain: 'wppilot') : ($written ? __('Written, switched off', domain: 'wppilot') : __('None written', domain: 'wppilot')),
                'lamp' => $on && $written ? 'on' : 'off',
                'sentence' => $on && $written
                    ? __('Agents read your instructions before they start.', domain: 'wppilot')
                    : ($written
                        ? __('Your instructions are written but switched off, so agents do not see them.', domain: 'wppilot')
                        : __('No instructions are written yet.', domain: 'wppilot')),
            ];

        case 'wppilot-skills':
            $skills = wppilot_screens_skill_count();
            if ($skills === null) {
                return [];
            }
            return [
                'card' => sprintf(
                    /* translators: %d: number of skills */
                    _n('%d skill', '%d skills', $skills, domain: 'wppilot'),
                    $skills,
                ),
                'lamp' => $skills > 0 ? 'on' : 'off',
                'sentence' => sprintf(
                    /* translators: %d: number of skills */
                    _n('Agents can follow %d skill on this site.', 'Agents can follow %d skills on this site.', $skills, domain: 'wppilot'),
                    $skills,
                ),
            ];

        case 'wppilot-pro-memory':
            $memories = wppilot_screens_memory_count();
            if ($memories === null) {
                return [];
            }
            return [
                'card' => sprintf(
                    /* translators: %d: number of saved memories */
                    _n('%d memory', '%d memories', $memories, domain: 'wppilot'),
                    $memories,
                ),
                'lamp' => $memories > 0 ? 'on' : 'off',
                'sentence' => sprintf(
                    /* translators: %d: number of saved memories */
                    _n('Agents keep %d memory about this site.', 'Agents keep %d memories about this site.', $memories, domain: 'wppilot'),
                    $memories,
                ),
            ];

        case 'wppilot-design':
            $design = wppilot_screens_design_name();
            if ($design === null) {
                return [];
            }
            return [
                'card' => $design !== '' ? $design : __('No design active', domain: 'wppilot'),
                'lamp' => $design !== '' ? 'on' : 'off',
                'sentence' => $design !== ''
                    ? sprintf(
                        /* translators: %s: design name */
                        __('Agents build with the %s design.', domain: 'wppilot'),
                        $design,
                    )
                    : __('No design is active, so agents use the theme as it is.', domain: 'wppilot'),
            ];

        case 'wppilot-themes':
            if (!function_exists('wppilot_free_themes')) {
                return [];
            }
            $themes = count(wppilot_free_themes());
            return [
                'card' => sprintf(
                    /* translators: %d: number of free themes */
                    _n('%d free theme', '%d free themes', $themes, domain: 'wppilot'),
                    $themes,
                ),
                'lamp' => 'on',
            ];

        case 'wppilot-pro-migrate':
            $backups = wppilot_screens_backups();
            if ($backups === null) {
                return [];
            }
            return [
                'card' => $backups['last'] > 0
                    ? sprintf(
                        /* translators: %s: human time difference, such as "2 days" */
                        __('Last backup %s ago', domain: 'wppilot'),
                        human_time_diff($backups['last']),
                    )
                    : __('No backup yet', domain: 'wppilot'),
                'lamp' => $backups['last'] > 0 ? 'on' : 'warn',
                'sentence' => $backups['last'] > 0
                    ? sprintf(
                        /* translators: 1: number of backups, 2: human time difference */
                        _n('%1$d backup is stored. The newest finished %2$s ago.', '%1$d backups are stored. The newest finished %2$s ago.', $backups['count'], domain: 'wppilot'),
                        $backups['count'],
                        human_time_diff($backups['last']),
                    )
                    : __('No backup has finished on this site yet.', domain: 'wppilot'),
            ];

        case 'wppilot-pro-staging':
            $staging = wppilot_screens_staging_count();
            if ($staging === null) {
                return [];
            }
            return [
                'card' => sprintf(
                    /* translators: %d: number of staging copies */
                    _n('%d staging copy', '%d staging copies', $staging, domain: 'wppilot'),
                    $staging,
                ),
                'lamp' => $staging > 0 ? 'on' : 'off',
                'sentence' => $staging === 0
                    ? __('There is no staging copy of this site.', domain: 'wppilot')
                    : sprintf(
                        /* translators: %d: number of staging copies */
                        _n('There is %d staging copy of this site.', 'There are %d staging copies of this site.', $staging, domain: 'wppilot'),
                        $staging,
                    ),
            ];

        case 'wppilot-settings':
            $enabled = wppilot_is_enabled();
            $profile = wppilot_screens_profile_label();
            return [
                'card' => sprintf(
                    /* translators: %s: safety profile name */
                    __('Profile: %s', domain: 'wppilot'),
                    $profile,
                ),
                'lamp' => $enabled ? 'on' : 'off',
                'sentence' => $enabled
                    ? sprintf(
                        /* translators: %s: safety profile name */
                        __('Agent access is on, within the %s profile.', domain: 'wppilot'),
                        $profile,
                    )
                    : sprintf(
                        /* translators: %s: safety profile name */
                        __('Agent access is off. When it is on, agents work within the %s profile.', domain: 'wppilot'),
                        $profile,
                    ),
            ];

        case 'wppilot-pro-license':
            $active = function_exists('wppilot_pro_is_active') && wppilot_pro_is_active();
            return [
                'card' => $active ? __('Licence active', domain: 'wppilot') : __('Licence not active', domain: 'wppilot'),
                'lamp' => $active ? 'on' : 'warn',
                'sentence' => $active
                    ? __('Your Pro licence is active on this site.', domain: 'wppilot')
                    : __('Pro is installed, but its licence is not active on this site.', domain: 'wppilot'),
            ];
    }

    return [];
}

/**
 * One live sentence for an area's hub header, built from its screens' readings.
 *
 * @param list<array{slug: string, label: string}> $tabs
 */
function wppilot_area_summary(string $area, array $tabs): string
{
    $slugs = array_column($tabs, 'slug');
    $has = static fn(string $slug): bool => in_array($slug, $slugs, true);

    switch ($area) {
        case 'connect':
            return (string) (wppilot_screen_facts('wppilot-setup')['sentence'] ?? '');

        case 'review':
            $day = wppilot_count_change_log(['kind' => 'change', 'since' => gmdate('Y-m-d H:i:s', time() - DAY_IN_SECONDS)]);
            // Counted as Home and the bell count: one per kind of thing waiting (approvals,
            // proposed changes, held email), not one per item. The cards below give the items.
            $waiting = (int) (($has('wppilot-pro-approvals') ? wppilot_admin_pending_approvals() : 0) > 0)
                + (int) ((function_exists('wppilot_home_proposed_count') ? wppilot_home_proposed_count() : 0) > 0)
                + (int) ((function_exists('wppilot_home_held_mail_count') ? wppilot_home_held_mail_count() : 0) > 0);
            $made = sprintf(
                /* translators: %d: changes in the last day */
                _n('Agents made %d change in the last day.', 'Agents made %d changes in the last day.', $day, domain: 'wppilot'),
                $day,
            );
            $wait = $waiting === 0
                ? __('Nothing is waiting for you.', domain: 'wppilot')
                : sprintf(
                    /* translators: %d: items waiting for a decision */
                    _n('%d thing is waiting for you.', '%d things are waiting for you.', $waiting, domain: 'wppilot'),
                    $waiting,
                );
            return $made . ' ' . $wait;

        case 'agent':
            return (string) (wppilot_screen_facts('wppilot-abilities')['sentence'] ?? '');

        case 'build':
            $design = wppilot_screens_design_name();
            if ($design !== null && $design !== '') {
                return (string) wppilot_screen_facts('wppilot-design')['sentence'];
            }
            return __('No design is active yet. Start from a brief, a design or a free theme.', domain: 'wppilot');

        case 'backups':
            return $has('wppilot-pro-migrate') ? (string) (wppilot_screen_facts('wppilot-pro-migrate')['sentence'] ?? '') : '';
            // Free's own Backups page states its situation itself; the area has one screen, so no hub reads this.

        case 'care':
            $parts = [];
            if ($has('wppilot-pro-staging')) {
                $parts[] = (string) (wppilot_screen_facts('wppilot-pro-staging')['sentence'] ?? '');
            }
            return trim(implode(' ', array_filter($parts)));

        case 'settings':
            return (string) (wppilot_screen_facts('wppilot-settings')['sentence'] ?? '');
    }

    return '';
}

/* -------------------------------------------------------------------- hubs -- */

/**
 * Area key => hub page slug, for the areas that have a hub. Set once while the menu is built.
 *
 * @param array<string, string>|null $set
 * @return array<string, string>
 */
function wppilot_hub_slugs(?array $set = null): array
{
    static $hubs = [];
    if ($set !== null) {
        $hubs = $set;
    }

    return $hubs;
}

/**
 * The page an area opens on: its hub when it has one, else its first screen.
 *
 * @param array{heading: string, tabs: non-empty-list<array{slug: string, label: string}>} $section
 */
function wppilot_area_entry_slug(string $area, array $section): string
{
    return wppilot_hub_slugs()[$area] ?? $section['tabs'][0]['slug'];
}

/**
 * Register one hub per area with two or more screens, after every screen has registered.
 *
 * Hubs sit in GoBuildWP's submenu like any screen, so WordPress resolves their hook and
 * the sidebar can link to them; the top bar's screen row leaves them out.
 */
function wppilot_hub_register(): void
{
    if (!function_exists('wppilot_admin_sections') || !wppilot_current_user_can_manage()) {
        return;
    }
    $hubs = [];
    foreach (wppilot_admin_sections() as $area => $section) {
        if (count($section['tabs']) < 2) {
            continue;
        }
        $slug = WPPILOT_HUB_PREFIX . $area;
        $hook = add_submenu_page(
            'wppilot-connect',
            $section['heading'],
            $section['heading'],
            'manage_options',
            $slug,
            'wppilot_hub_render_page',
        );
        if ($hook !== false) {
            $hubs[$area] = $slug;
        }
    }
    wppilot_hub_slugs($hubs);
}
add_action('admin_menu', 'wppilot_hub_register', 9990);

/**
 * The area a hub slug belongs to, or '' when the slug is not a hub.
 */
function wppilot_hub_area(string $slug): string
{
    return str_starts_with($slug, WPPILOT_HUB_PREFIX) ? substr($slug, strlen(WPPILOT_HUB_PREFIX)) : '';
}

/**
 * An area's hub: the navy header with its question and a live summary, then a card per screen.
 */
function wppilot_hub_render_page(): void
{
    if (!wppilot_current_user_can_manage()) {
        wp_die(esc_html__('Not allowed.', domain: 'wppilot'), '', ['response' => 403]);
    }
    $area = wppilot_hub_area(wppilot_screens_current_page());
    $sections = wppilot_admin_sections();
    $section = $sections[$area] ?? null;

    wppilot_render_admin_header();
    if ($section === null) {
        echo '<div class="wrap"><p>' . esc_html__('This area has no screens you can open.', domain: 'wppilot') . '</p></div>';
        return;
    }
    $question = wppilot_nav_area_questions()[$area] ?? '';
    $summary = wppilot_area_summary($area, $section['tabs']);
    ?>
    <div class="wrap gbw-hub" data-area="<?php echo esc_attr($area); ?>">
        <section class="gbw-hubhead" aria-labelledby="gbw-hub-title">
            <span class="gbw-hubhead__tile" aria-hidden="true"><?php
                // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Fixed SVG markup from a literal table in wppilot_ui_area_glyph().
                echo wppilot_ui_area_glyph($area);
            ?></span>
            <div class="gbw-hubhead__text">
                <h1 id="gbw-hub-title" class="gbw-hubhead__title"><?php echo esc_html($section['heading']); ?></h1>
                <?php if ($question !== '') { ?>
                    <p class="gbw-hubhead__question"><?php echo esc_html($question); ?></p>
                <?php } ?>
                <?php if ($summary !== '') { ?>
                    <p class="gbw-hubhead__summary"><?php echo esc_html($summary); ?></p>
                <?php } ?>
            </div>
        </section>
        <ul class="gbw-hubgrid">
            <?php foreach ($section['tabs'] as $tab) {
                wppilot_hub_card($tab['slug'], $tab['label']);
            } ?>
        </ul>
    </div>
    <?php
}

/**
 * One hub card: icon tile in the area tint, name, purpose, and a live reading when there is one.
 */
function wppilot_hub_card(string $slug, string $label): void
{
    $entry = wppilot_screen_catalog()[$slug] ?? ['icon' => 'admin-page', 'pro' => false, 'desc' => ''];
    $locked = wppilot_screen_is_locked($slug);
    $facts = $locked ? [] : wppilot_screen_facts($slug);
    ?>
    <li>
        <a class="gbw-hubcard<?php echo $locked ? ' is-locked' : ''; ?>" href="<?php echo esc_url(admin_url('admin.php?page=' . $slug)); ?>">
            <span class="gbw-hubcard__top">
                <span class="gbw-hubcard__tile" aria-hidden="true"><span class="dashicons dashicons-<?php echo esc_attr($entry['icon']); ?>"></span></span>
                <?php if ($entry['pro']) { ?>
                    <span class="gbw-tag<?php echo $locked ? '' : ' gbw-tag--pro'; ?>"><?php esc_html_e('Pro', domain: 'wppilot'); ?></span>
                <?php } ?>
            </span>
            <span class="gbw-hubcard__name"><?php echo esc_html($label); ?></span>
            <?php if ($entry['desc'] !== '') { ?>
                <span class="gbw-hubcard__desc"><?php echo esc_html($entry['desc']); ?></span>
            <?php } ?>
            <?php if ($locked) { ?>
                <span class="gbw-hubcard__state"><?php wppilot_ui_lamp('off'); ?><span><?php esc_html_e('Needs an active Pro licence', domain: 'wppilot'); ?></span></span>
            <?php } elseif (isset($facts['card'])) { ?>
                <span class="gbw-hubcard__state"><?php wppilot_ui_lamp($facts['lamp'] ?? 'off'); ?><span><?php echo esc_html($facts['card']); ?></span></span>
            <?php } ?>
        </a>
    </li>
    <?php
}

/* ------------------------------------------------------- screen headers -- */

/**
 * Per screen: one or two plain sentences on what it does and what it leaves alone, and the
 * gobuildwp.com docs page that explains it. Shown at the top of the screen.
 *
 * Every URL is a page that exists on gobuildwp.com; a screen with no page of its own links
 * the closest one. Pro registers its own screens' entries through the filter.
 *
 * @return array<string, array{text: string, url: string}>
 */
function wppilot_screen_explainers(): array
{
    static $explainers = null;
    if ($explainers !== null) {
        return $explainers;
    }

    $docs = 'https://gobuildwp.com/docs/';
    $explainers = [
        'wppilot-connect' => [
            'text' => __('Your starting point: whether agents can act on this site, what they did recently and anything waiting for you. Nothing on this screen changes the site by itself.', domain: 'wppilot'),
            'url' => $docs . 'getting-started',
        ],
        'wppilot-setup' => [
            'text' => __('Connect an AI app such as Claude, ChatGPT or Cursor to this site over MCP, and see every app that has connected. An app can only do what agent access, the safety profile and its own sign-in allow; Cloud is optional.', domain: 'wppilot'),
            'url' => $docs . 'connect-ai-client',
        ],
        'wppilot-troubleshoot' => [
            'text' => __('Checks why an AI app cannot connect and says what to fix. The checks only read; a repair runs only when you press its button.', domain: 'wppilot'),
            'url' => $docs . 'troubleshooting',
        ],
        'wppilot-connected-apps' => [
            'text' => __('The apps you allowed to connect with your account through OAuth. Revoke an app here and it loses access.', domain: 'wppilot'),
            'url' => $docs . 'oauth-setup',
        ],
        'wppilot-oauth-consent' => [
            'text' => __('An app is asking to connect to this site with your account. Allow it only if you started this connection yourself; you can revoke it later under Connected Apps.', domain: 'wppilot'),
            'url' => $docs . 'oauth-setup',
        ],
        'wppilot-device' => [
            'text' => __('An AI app or command-line tool showed you a sign-in code. Approve it only if you started that sign-in yourself; opening this page approves nothing.', domain: 'wppilot'),
            'url' => $docs . 'connect-ai-client',
        ],

        'wppilot-changes' => [
            'text' => __('Every change an agent made on this site, newest first, so you can see what happened and undo it. Changes marked not reversible, such as an email that was sent, cannot be undone.', domain: 'wppilot'),
            'url' => $docs . 'change-ledger-and-rollback',
        ],
        'wppilot-approvals' => [
            'text' => __('Choose which actions always stop to ask a person, see the approvals given in live sessions, and read the log of every decision.', domain: 'wppilot'),
            'url' => $docs . 'approvals-memory-and-skills',
        ],
        'wppilot-confirm' => [
            'text' => __('An agent wants to run an action that needs a person to approve it. Check exactly what it will do, then approve or deny; nothing runs until you decide.', domain: 'wppilot'),
            'url' => $docs . 'approvals-memory-and-skills',
        ],
        'wppilot-preview' => [
            'text' => __('Changes an agent proposed instead of making them. Nothing on the site changes until you apply one, and applying is refused if the target changed since.', domain: 'wppilot'),
            'url' => $docs . 'change-ledger-and-rollback',
        ],
        'wppilot-held-mail' => [
            'text' => __('Email WordPress tried to send while an agent was working is held here instead of going out. Nothing is sent until you press Send; held email is discarded after 7 days.', domain: 'wppilot'),
            'url' => $docs . 'safety-profiles',
        ],
        'wppilot-routines' => [
            'text' => __('Accessibility, content and image alt-text audits that run on a schedule with no agent connected, and email the results to the administrators you choose. Routines only read the site.', domain: 'wppilot'),
            'url' => $docs . 'reference/routines',
        ],
        'wppilot-request-log' => [
            'text' => __('Each request an AI app sent to this site, newest first, with filters and a CSV download. Useful when an agent did something unexpected; this screen only reads.', domain: 'wppilot'),
            'url' => $docs . 'troubleshooting',
        ],

        'wppilot-features' => [
            'text' => __('Switch off whole tool groups this site does not need. A group that is off does not load, so agents cannot see or call its tools.', domain: 'wppilot'),
            'url' => $docs . 'reference',
        ],
        'wppilot-abilities' => [
            'text' => __('Every ability agents can call on this site. Switch one off and no agent can call it, whatever the safety profile allows.', domain: 'wppilot'),
            'url' => $docs . 'reference',
        ],
        'wppilot-context' => [
            'text' => __('Standing instructions every agent reads before it starts, such as house style or pages not to touch. They guide agents but enforce nothing; the safety profile and approvals do that.', domain: 'wppilot'),
            'url' => $docs . 'approvals-memory-and-skills',
        ],
        'wppilot-skills' => [
            'text' => __('Step-by-step guides agents follow for common jobs on this site. Add or edit your own so agents do the work the way you want.', domain: 'wppilot'),
            'url' => $docs . 'approvals-memory-and-skills',
        ],
        'wppilot-sandbox' => [
            'text' => __('PHP plugins an agent wrote load only from this sandbox folder, where you can enable, disable or delete each one. If one crashes the site, the sandbox stops loading files until you exit safe mode.', domain: 'wppilot'),
            'url' => $docs . 'reference/platform',
        ],

        'wppilot-prompts' => [
            'text' => __('Ready-made briefs by industry and page builder, to copy into your AI app and start a build. Briefs marked Pro need GoBuildWP Pro.', domain: 'wppilot'),
            'url' => $docs . 'page-builder-workflows',
        ],
        'wppilot-design' => [
            'text' => __('The design agents build with: colours, type and spacing. Pick a starter kit, edit your own or import a DESIGN.md.', domain: 'wppilot'),
            'url' => $docs . 'reference/design',
        ],
        'wppilot-themes' => [
            'text' => __('Free GoBuildWP block themes with a demo and a download. Install a theme yourself under Appearance > Themes > Add theme > Upload; this screen installs nothing.', domain: 'wppilot'),
            'url' => $docs . 'reference/block-themes',
        ],
        'wppilot-chat' => [
            'text' => __('Talk to an agent without leaving WordPress. It uses the AI provider set up in WordPress 7 or newer and the same abilities and safety rules as any other AI app.', domain: 'wppilot'),
            'url' => $docs . 'wordpress-chat',
        ],
        'wppilot-gutenberg-finalize' => [
            'text' => __('A helper page: it uses the block editor to save blocks an agent sent as post content. Leave this tab open while an agent works; closing it only pauses that work.', domain: 'wppilot'),
            'url' => $docs . 'reference/gutenberg',
        ],
        'wppilot-visual-runtime' => [
            'text' => __('A helper page that takes the page screenshots an agent asked for. Keep the tab open while captures run; it changes nothing on the site.', domain: 'wppilot'),
            'url' => $docs . 'reference/design',
        ],

        'wppilot-backups' => [
            'text' => __('What your backup plugin reports about your latest backups. The free plugin makes no backups itself; Pro adds Backup & Migrate.', domain: 'wppilot'),
            'url' => $docs . 'reference/site-migrate',
        ],

        'wppilot-settings' => [
            'text' => __('Turn agent access on or off, choose the safety profile that limits what agents may do, and set how the plugin behaves. These settings apply to every connected AI app.', domain: 'wppilot'),
            'url' => $docs . 'safety-profiles',
        ],

        WPPILOT_HUB_PREFIX . 'connect' => [
            'text' => __('Connect an AI app to this site, and fix one that cannot get through. Each card opens its screen; this overview changes nothing.', domain: 'wppilot'),
            'url' => $docs . 'connect-ai-client',
        ],
        WPPILOT_HUB_PREFIX . 'review' => [
            'text' => __('What agents did and what is waiting for your decision: changes you can undo, approval rules, proposed changes, held email, routines and the request log. This overview changes nothing.', domain: 'wppilot'),
            'url' => $docs . 'change-ledger-and-rollback',
        ],
        WPPILOT_HUB_PREFIX . 'agent' => [
            'text' => __('Limit what agents may call (features, abilities) and shape how they work (instructions, skills, sandbox). Each card opens its screen; this overview changes nothing.', domain: 'wppilot'),
            'url' => $docs . 'approvals-memory-and-skills',
        ],
        WPPILOT_HUB_PREFIX . 'build' => [
            'text' => __('Tools for building with an agent: briefs to copy, the design it builds with, free themes and chat inside WordPress. This overview changes nothing.', domain: 'wppilot'),
            'url' => $docs . 'page-builder-workflows',
        ],
        WPPILOT_HUB_PREFIX . 'growth' => [
            'text' => __('Who visits this site, what they buy and which campaign brought them. Each card opens its screen; this overview changes nothing.', domain: 'wppilot'),
            'url' => $docs . 'reference/insights',
        ],
        WPPILOT_HUB_PREFIX . 'backups' => [
            'text' => __('Check that a recent backup exists before an agent changes the site. Each card opens its screen; this overview changes nothing.', domain: 'wppilot'),
            'url' => $docs . 'reference/site-migrate',
        ],
        WPPILOT_HUB_PREFIX . 'care' => [
            'text' => __('Copies of the site and checks that make a change safer to try. Each card opens its screen; this overview changes nothing.', domain: 'wppilot'),
            'url' => $docs . 'reference/staging',
        ],
        WPPILOT_HUB_PREFIX . 'settings' => [
            'text' => __('How the plugin is set up for every connected AI app: agent access, the safety profile and, with Pro, your licence. This overview changes nothing.', domain: 'wppilot'),
            'url' => $docs . 'safety-profiles',
        ],
    ];

    /**
     * Filter the explainer shown at the top of each screen.
     *
     * @param array<string, array{text: string, url: string}> $explainers Page slug to text and docs URL.
     */
    /** @var mixed $filtered */
    $filtered = apply_filters('wppilot_screen_explainers', $explainers);
    if (is_array($filtered)) {
        $safe = [];
        /** @var mixed $entry */
        foreach ($filtered as $slug => $entry) {
            if (is_array($entry) && is_string($entry['text'] ?? null) && $entry['text'] !== '') {
                $safe[(string) $slug] = ['text' => $entry['text'], 'url' => is_string($entry['url'] ?? null) ? $entry['url'] : ''];
            }
        }
        $explainers = $safe;
    }

    return $explainers;
}

/**
 * The explainer at the top of a screen: what it does and a "Learn more" link to its docs page.
 *
 * Printed once per request, so a screen that also calls it directly does not show it twice.
 * The link is left out where the brand's links are hidden (white label).
 *
 * @param string $slug Page slug; the current page when empty.
 */
function wppilot_render_screen_explainer(string $slug = ''): void
{
    static $done = false;
    $slug = $slug !== '' ? $slug : wppilot_screens_current_page();
    $entry = wppilot_screen_explainers()[$slug] ?? null;
    if ($done || $entry === null) {
        return;
    }
    $done = true;
    $show_link = $entry['url'] !== '' && !(function_exists('wppilot_hide_brand_links') && wppilot_hide_brand_links());
    ?>
    <div class="gbw-notice gbw-explainer" role="note">
        <p class="gbw-notice__text"><?php echo esc_html($entry['text']); ?></p>
        <?php if ($show_link) { ?>
            <a class="button button-small" href="<?php echo esc_url($entry['url']); ?>" target="_blank" rel="noopener noreferrer"><?php
                esc_html_e('Learn more', domain: 'wppilot');
            ?><span class="screen-reader-text"> <?php esc_html_e('(opens in a new tab)', domain: 'wppilot'); ?></span></a>
        <?php } ?>
    </div>
    <?php
}

/**
 * The block placed under a screen's title: its area tag, a situation sentence and a figures row.
 *
 * It is printed with the top bar and moved under the screen's own h1 by a small script at
 * the end of the page, so no screen's markup has to change. Without that h1 (Home, the hubs,
 * full-width tools) it is not printed at all.
 */
function wppilot_render_page_head(): void
{
    $page = wppilot_screens_current_page();
    if ($page === '' || $page === 'wppilot-connect' || wppilot_hub_area($page) !== '') {
        return;
    }
    // A change's detail view is its own page; the list's figures do not belong on it.
    if ($page === 'wppilot-changes' && isset($_GET['change'])) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only: only decides which header is shown.
        return;
    }
    $facts = wppilot_screen_facts($page);
    $area = wppilot_admin_current_section();
    $groups = wppilot_nav_groups();
    $entry = wppilot_screen_catalog()[$page] ?? null;
    $figures = $facts['figures'] ?? [];
    ?>
    <div class="gbw-pagehead gbw-pagehead--pending" data-area="<?php echo esc_attr($area); ?>">
        <p class="gbw-pagehead__tags">
            <?php if (isset($groups[$area])) { ?>
                <span class="gbw-tag gbw-tag--area"><?php echo esc_html($groups[$area]); ?></span>
            <?php } ?>
            <?php if ($entry !== null && $entry['pro']) { ?>
                <span class="gbw-tag gbw-tag--pro"><?php esc_html_e('Pro', domain: 'wppilot'); ?></span>
            <?php } ?>
        </p>
        <?php if (isset($facts['sentence']) && $facts['sentence'] !== '') { ?>
            <p class="gbw-situation gbw-pagehead__sentence"><?php echo esc_html($facts['sentence']); ?></p>
        <?php } ?>
        <?php if ($figures !== []) { ?>
            <ul class="gbw-sheet gbw-figures gbw-figures--compact" style="--cols: <?php echo esc_attr((string) count($figures)); ?>">
                <?php foreach ($figures as $figure) { ?>
                    <li><?php if ($figure['url'] !== '') { ?><a class="gbw-figure<?php echo $figure['warn'] ? ' is-warn' : ''; ?>" href="<?php echo esc_url($figure['url']); ?>"><?php } else { ?><span class="gbw-figure<?php echo $figure['warn'] ? ' is-warn' : ''; ?>"><?php } ?>
                        <span class="gbw-figure__label"><?php echo esc_html($figure['label']); ?></span>
                        <span class="gbw-figure__value"><span class="gbw-num"><?php echo esc_html($figure['value']); ?></span></span>
                        <?php if ($figure['note'] !== '') { ?><span class="gbw-figure__note"><?php echo esc_html($figure['note']); ?></span><?php } ?>
                    <?php echo $figure['url'] !== '' ? '</a>' : '</span>'; ?></li>
                <?php } ?>
            </ul>
        <?php } ?>
    </div>
    <?php
}

/**
 * Move the screen head under the screen's own title, before WordPress moves notices.
 *
 * Runs inline at the end of the page body, so it finishes before WordPress' common.js,
 * whose ready handler moves notices to the .wp-header-end marker this places.
 */
function wppilot_page_head_script(): void
{
    if (!str_starts_with(wppilot_screens_current_page(), 'wppilot') && !isset(wppilot_nav_placement()[wppilot_screens_current_page()])) {
        return;
    }
    $js = <<<'JS'
(function () {
    // Empty states carry the area's glyph, copied from the area track.
    var glyph = document.querySelector('.gbw-area.is-current .gbw-area__tile svg');
    if (glyph) {
        document.querySelectorAll('#wpbody-content .gbw-empty, #wpbody-content .wppilot-skills-empty, #wpbody-content .wppilot-design-empty, #wpbody-content .wppilot-sandbox-empty, #wpbody-content .wp-list-table .no-items td').forEach(function (box) {
            if (box.querySelector('.gbw-empty__glyph')) { return; }
            var tile = document.createElement('span');
            tile.className = 'gbw-empty__glyph';
            tile.setAttribute('aria-hidden', 'true');
            tile.appendChild(glyph.cloneNode(true));
            box.insertBefore(tile, box.firstChild);
        });
    }
    var head = document.querySelector('.gbw-pagehead--pending');
    if (!head) { return; }
    var title = document.querySelector('#wpbody-content .wrap h1:not(.screen-reader-text)');
    if (!title) { head.parentNode.removeChild(head); return; }
    var anchor = title;
    while (anchor.nextElementSibling && anchor.nextElementSibling.classList.contains('page-title-action')) {
        anchor = anchor.nextElementSibling;
    }
    anchor.parentNode.insertBefore(head, anchor.nextSibling);
    var tags = head.querySelector('.gbw-pagehead__tags');
    if (tags && tags.children.length) {
        title.classList.add('gbw-title');
        title.parentNode.insertBefore(tags, title.nextSibling);
    }
    head.classList.remove('gbw-pagehead--pending');
    var end = title.parentNode.querySelector('.wp-header-end') || document.createElement('hr');
    end.className = 'wp-header-end';
    head.parentNode.insertBefore(end, head.nextSibling);
})();
JS;
    wp_print_inline_script_tag($js);
}
add_action('admin_footer', 'wppilot_page_head_script', 1);

/**
 * The current area as a body class (gbw-area-review, ...), so area tints reach any screen.
 */
function wppilot_screens_body_class(string $classes): string
{
    if (!wppilot_notices_own_screen()) {
        return $classes;
    }
    $area = wppilot_admin_current_section();

    return $area !== '' ? $classes . ' gbw-area-' . sanitize_html_class($area) : $classes;
}
add_filter('admin_body_class', 'wppilot_screens_body_class');

/* ------------------------------------------------- other plugins' notices -- */

/**
 * Whether the current screen is one of GoBuildWP's own.
 */
function wppilot_notices_own_screen(): bool
{
    $page = wppilot_screens_current_page();

    return $page !== '' && (str_starts_with($page, 'wppilot') || isset(wppilot_nav_placement()[$page]));
}

/**
 * Whether a hooked callback is GoBuildWP's own: defined in this plugin or another plugin
 * folder of ours (Pro). Anything else, WordPress core's update nag included, is another's.
 */
function wppilot_notices_callback_is_own(mixed $callback): bool
{
    try {
        if (is_string($callback) && str_contains($callback, '::')) {
            $callback = explode('::', $callback, 2);
        }
        if (is_array($callback) && count($callback) === 2) {
            $reflection = new ReflectionMethod($callback[0], (string) $callback[1]);
        } elseif ($callback instanceof Closure || is_string($callback)) {
            $reflection = new ReflectionFunction($callback);
        } elseif (is_object($callback) && method_exists($callback, '__invoke')) {
            $reflection = new ReflectionMethod($callback, '__invoke');
        } else {
            return true;
        }
        $file = $reflection->getFileName();
    } catch (\Throwable) {
        // Anything that cannot be traced stays where it is.
        return true;
    }
    if (!is_string($file) || $file === '') {
        return true;
    }
    $file = wp_normalize_path($file);
    $plugins = trailingslashit(wp_normalize_path(WP_PLUGIN_DIR));
    if (!str_starts_with($file, $plugins)) {
        return false;
    }
    $folder = strtok(substr($file, strlen($plugins)), '/');

    return is_string($folder) && preg_match('/^(wppilot|gobuildwp)/', $folder) === 1;
}

/**
 * Other plugins' notice HTML collected on this request.
 */
function wppilot_notices_collect(?string $html = null): string
{
    static $collected = '';
    if ($html !== null) {
        $collected .= $html;
    }

    return $collected;
}

/**
 * On GoBuildWP screens, wrap every notice callback that is not ours so its output is
 * collected instead of printed; the header prints it inside one disclosure.
 *
 * The callbacks still run, at their own priority and with their own arguments, so a
 * notice that sets up its dismiss handler or enqueues a script keeps doing so.
 */
function wppilot_notices_start(): void
{
    if (!wppilot_notices_own_screen()) {
        return;
    }
    // @mago-expect lint:no-global -- $wp_filter is WordPress' hook registry.
    global $wp_filter;
    foreach (['admin_notices', 'all_admin_notices'] as $hook_name) {
        $hook = $wp_filter[$hook_name] ?? null;
        if (!$hook instanceof WP_Hook) {
            continue;
        }
        foreach ($hook->callbacks as $priority => $callbacks) {
            foreach ($callbacks as $id => $callback) {
                $function = $callback['function'] ?? null;
                if ($function === 'wppilot_notices_start' || wppilot_notices_callback_is_own($function)) {
                    continue;
                }
                $hook->callbacks[$priority][$id]['function'] = static function (mixed ...$args) use ($function): void {
                    ob_start();
                    try {
                        call_user_func_array($function, $args);
                    } finally {
                        wppilot_notices_collect((string) ob_get_clean());
                    }
                };
            }
        }
    }
}
add_action('admin_notices', 'wppilot_notices_start', PHP_INT_MIN);

/**
 * Print the collected notices once: inside the disclosure when the header calls this,
 * or plainly at the end of the page if a screen never printed the header.
 */
function wppilot_render_foreign_notices(): void
{
    static $printed = false;
    if ($printed) {
        return;
    }
    $printed = true;
    $html = wppilot_notices_collect();
    if (trim($html) === '') {
        return;
    }
    $count = (int) preg_match_all('/<div\b[^>]*\bclass\s*=\s*(["\'])[^"\']*\b(notice|error|updated|update-nag)\b/i', $html);
    if ($count === 0 || doing_action('admin_footer')) {
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Other plugins' own notice markup, printed as they would have printed it.
        echo $html;
        return;
    }
    $label = sprintf(
        esc_html(
            /* translators: %s: number of notices */
            _n('%s notice from other plugins', '%s notices from other plugins', $count, domain: 'wppilot'),
        ),
        '<span class="gbw-notices__count">' . esc_html(number_format_i18n($count)) . '</span>',
    );
    ?>
    <details class="gbw-notices" id="gbw-foreign-notices">
        <summary class="gbw-notices__summary">
            <?php wppilot_ui_lamp('off'); ?>
            <span class="gbw-notices__label"><?php echo wp_kses($label, ['span' => ['class' => true]]); ?></span>
            <span class="gbw-notices__hint" aria-hidden="true"><span class="gbw-notices__show"><?php esc_html_e('Show', domain: 'wppilot'); ?></span><span class="gbw-notices__hide"><?php esc_html_e('Hide', domain: 'wppilot'); ?></span></span>
        </summary>
        <div class="gbw-notices__body">
            <?php
            // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Other plugins' own notice markup, printed as they would have printed it.
            echo $html;
            ?>
        </div>
    </details>
    <?php
    $js = <<<'JS'
(function () {
    var box = document.getElementById('gbw-foreign-notices');
    if (!box) { return; }
    var body = box.querySelector('.gbw-notices__body');
    var count = box.querySelector('.gbw-notices__count');
    var selector = 'div.notice, div.error, div.updated, div.update-nag';
    // "inline" tells WordPress' common.js to leave these where they are.
    body.querySelectorAll(selector).forEach(function (n) { n.classList.add('inline'); });
    function sync() {
        var n = body.querySelectorAll(selector).length;
        if (count) { count.textContent = String(n); }
        if (n === 0) { box.hidden = true; }
    }
    if (window.MutationObserver) {
        new MutationObserver(function () { window.setTimeout(sync, 0); }).observe(body, { childList: true, subtree: true });
    }
})();
JS;
    wp_print_inline_script_tag($js);
}

/**
 * A screen that never printed the header still shows the notices it collected.
 */
function wppilot_notices_fallback(): void
{
    if (wppilot_notices_own_screen()) {
        wppilot_render_foreign_notices();
    }
}
add_action('admin_footer', 'wppilot_notices_fallback', 0);
