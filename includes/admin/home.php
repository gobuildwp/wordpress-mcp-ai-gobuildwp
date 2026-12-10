<?php

// SPDX-FileCopyrightText: 2026 GoBuildWP <dev@gobuildwp.com>
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

/**
 * The Dashboard: the first screen, and the answer to "is everything fine, what did
 * agents do, and does anything need me?".
 *
 * The home screen used to be the connection wizard with the site's state stacked
 * under it, 6,500 pixels of it. That is the right screen once, on the day a client
 * is connected, and the wrong one every day after: someone checking on a site had
 * to scroll past three setup steps to learn whether an agent had changed anything.
 * The wizard now has its own screen (Connect), and this one leads with state.
 *
 * Everything here is read from the same sources the detail screens use: the change
 * ledger, the connection registry, Pro's approval queue and the safety profile.
 * Nothing is computed only for this screen, so it cannot disagree with them.
 */

if (!defined('ABSPATH')) {
    exit();
}

/** Rows in the recent-changes list. The Changes screen has the rest. */
const WPPILOT_HOME_RECENT_CHANGES = 8;

/**
 * Render Home.
 *
 * Top to bottom: the navy "today" panel (a greeting, how many things need a
 * person, three lamps and the one item to act on first), the figures, the rest
 * of what is waiting, getting started while it is unfinished, what the AI
 * changed recently, the AI apps that can reach the site, and the free themes.
 */
function wppilot_render_home_page(): void
{
    if (!wppilot_current_user_can_manage()) {
        return;
    }

    $dependency_error = wppilot_get_mcp_dependency_error();
    $clients = wppilot_dashboard_client_activity();
    $items = wppilot_home_attention_items($clients);
    $top = $items[0] ?? null;
    $rest = array_slice($items, 1);
    $setup_url = admin_url('admin.php?page=' . WPPILOT_SETUP_PAGE);
    ?>
    <?php wppilot_render_admin_header(); ?>
    <div class="wrap wppilot-home gbw-home">
        <h1 class="screen-reader-text"><?php echo esc_html(wppilot_nav_label('wppilot-connect')); ?></h1>
        <?php wppilot_render_mcp_dependency_inline_notice($dependency_error); ?>
        <?php wppilot_render_authorization_header_warning(); ?>

        <?php wppilot_home_today($items, $top, $clients); ?>

        <?php $cols = wppilot_home_figures($clients); ?>

        <?php wppilot_home_this_week(); ?>

        <?php wppilot_home_site(); ?>

        <div class="gbw-home__grid" style="--cols: <?php echo esc_attr((string) $cols); ?>">
            <div class="gbw-home__main">
                <?php if ($rest !== []) { ?>
                    <section class="gbw-section" aria-labelledby="gbw-home-waiting">
                        <div class="gbw-section__head">
                            <h2 id="gbw-home-waiting"><?php esc_html_e('Also waiting for you', domain: 'wppilot'); ?> <span class="gbw-count gbw-count--warn"><?php echo esc_html(number_format_i18n(count($rest))); ?></span></h2>
                        </div>
                        <ul class="gbw-sheet gbw-rows">
                            <?php foreach ($rest as $item) { ?>
                                <li class="gbw-row">
                                    <?php wppilot_ui_lamp($item['lamp']); ?>
                                    <div class="gbw-row__text">
                                        <strong><?php echo esc_html($item['title']); ?></strong>
                                        <span><?php echo esc_html($item['detail']); ?></span>
                                    </div>
                                    <a class="button" href="<?php echo esc_url($item['url']); ?>"><?php echo esc_html($item['action']); ?></a>
                                </li>
                            <?php } ?>
                        </ul>
                    </section>
                <?php } ?>
                <?php wppilot_home_recent_changes(); ?>
            </div>
            <div class="gbw-home__side">
                <?php wppilot_home_getting_started($clients); ?>
                <?php wppilot_home_apps($clients, $setup_url); ?>
                <?php wppilot_home_pro(); ?>
            </div>
        </div>

        <?php
        // Full width, below the two columns: in the narrow side column this card ran far
        // past the end of the main column and left a tall empty gap beside it.
        if (function_exists('wppilot_render_cloud_pro_card')) { ?>
            <div class="gbw-home__band"><?php wppilot_render_cloud_pro_card(); ?></div>
        <?php } ?>

        <?php wppilot_home_themes(); ?>
    </div>
    <?php
}

/**
 * Everything that is waiting on a person, most urgent first. Each item is read
 * from the screen that resolves it, and nothing is listed that the site cannot count.
 *
 * @param array<string, array<string, mixed>> $clients
 * @return list<array{lamp: string, title: string, detail: string, action: string, url: string}>
 */
function wppilot_home_attention_items(array $clients): array
{
    $items = [];
    $enabled = wppilot_is_enabled();
    $blocked = $enabled && wppilot_get_mcp_dependency_error() !== null;

    if (!$enabled) {
        $items[] = [
            'lamp' => 'warn',
            'title' => __('Agents are switched off', domain: 'wppilot'),
            'detail' => __('No AI app can reach this site until agent access is turned on.', domain: 'wppilot'),
            'action' => __('Turn on in Settings', domain: 'wppilot'),
            'url' => admin_url('admin.php?page=wppilot-settings'),
        ];
    } elseif ($blocked) {
        $items[] = [
            'lamp' => 'bad',
            'title' => __('Agents are blocked', domain: 'wppilot'),
            'detail' => __('The MCP server cannot start, so AI apps cannot connect.', domain: 'wppilot'),
            'action' => __('Fix the connection', domain: 'wppilot'),
            'url' => admin_url('admin.php?page=wppilot-troubleshoot'),
        ];
    }

    if (function_exists('wppilot_agents_paused') && wppilot_agents_paused()) {
        $items[] = [
            'lamp' => 'warn',
            'title' => __('Agents are paused', domain: 'wppilot'),
            'detail' => __('Agent calls are refused until you resume them.', domain: 'wppilot'),
            'action' => __('Open Settings', domain: 'wppilot'),
            'url' => admin_url('admin.php?page=wppilot-settings'),
        ];
    }

    $approvals = wppilot_admin_pending_approvals();
    if ($approvals > 0) {
        $items[] = [
            'lamp' => 'warn',
            'title' => sprintf(
                /* translators: %d: number of agent actions waiting */
                _n('%d action is waiting for approval', '%d actions are waiting for approval', $approvals, domain: 'wppilot'),
                $approvals,
            ),
            'detail' => __('The agent is paused on each one until you approve or deny it.', domain: 'wppilot'),
            'action' => __('Review them', domain: 'wppilot'),
            'url' => admin_url('admin.php?page=wppilot-pro-approvals'),
        ];
    }

    $proposed = wppilot_home_proposed_count();
    if ($proposed !== null && $proposed > 0) {
        $items[] = [
            'lamp' => 'warn',
            'title' => sprintf(
                /* translators: %d: number of proposed changes */
                _n('%d proposed change to review', '%d proposed changes to review', $proposed, domain: 'wppilot'),
                $proposed,
            ),
            'detail' => __('Nothing changes on the site until you apply them.', domain: 'wppilot'),
            'action' => __('See the changes', domain: 'wppilot'),
            'url' => admin_url('admin.php?page=wppilot-preview'),
        ];
    }

    $held = wppilot_home_held_mail_count();
    if ($held !== null && $held > 0) {
        $items[] = [
            'lamp' => 'warn',
            'title' => sprintf(
                /* translators: %d: number of held emails */
                _n('%d email is held', '%d emails are held', $held, domain: 'wppilot'),
                $held,
            ),
            'detail' => _n(
                'WordPress tried to send it while an agent was working. It has not been sent.',
                'WordPress tried to send them while an agent was working. They have not been sent.',
                $held,
                domain: 'wppilot',
            ),
            'action' => __('Read and decide', domain: 'wppilot'),
            'url' => admin_url('admin.php?page=wppilot-held-mail'),
        ];
    }

    if (function_exists('wppilot_ability_hold_groups')) {
        $held_abilities = 0;
        foreach (wppilot_ability_hold_groups() as $names) {
            $held_abilities += is_array($names) ? count($names) : 0;
        }
        if ($held_abilities > 0) {
            $items[] = [
                'lamp' => 'warn',
                'title' => sprintf(
                    /* translators: %d: number of abilities */
                    _n('%d new ability is held', '%d new abilities are held', $held_abilities, domain: 'wppilot'),
                    $held_abilities,
                ),
                'detail' => _n(
                    'A plugin added it. Agents cannot use it until you allow it.',
                    'Plugins added them. Agents cannot use them until you allow them.',
                    $held_abilities,
                    domain: 'wppilot',
                ),
                'action' => __('Allow or keep off', domain: 'wppilot'),
                'url' => admin_url('admin.php?page=wppilot-abilities'),
            ];
        }
    }

    $cloud = wppilot_masthead_cloud_status();
    if ($cloud['state'] === 'attention') {
        $items[] = [
            'lamp' => 'warn',
            'title' => __('Cloud needs attention', domain: 'wppilot'),
            'detail' => __('The Cloud connection to this site is not working as it should.', domain: 'wppilot'),
            'action' => __('Check the connection', domain: 'wppilot'),
            'url' => $cloud['url'],
        ];
    }

    if ($enabled && !$blocked && $clients === []) {
        $items[] = [
            'lamp' => 'off',
            'title' => __('Connect your first AI app', domain: 'wppilot'),
            'detail' => __('Claude, ChatGPT, Cursor and about twenty other apps can connect. It takes about a minute.', domain: 'wppilot'),
            'action' => __('Add an AI app', domain: 'wppilot'),
            'url' => admin_url('admin.php?page=' . WPPILOT_SETUP_PAGE),
        ];
    }

    return $items;
}

/**
 * Proposed changes waiting for a decision, or null when the Preview feature is not loaded.
 */
function wppilot_home_proposed_count(): ?int
{
    if (!function_exists('WPPilot\\Preview\\Store\\all') || !defined('WPPilot\\Preview\\Store\\STATUS_PENDING')) {
        return null;
    }
    $pending = 0;
    foreach (\WPPilot\Preview\Store\all() as $record) {
        if (($record['status'] ?? '') === \WPPilot\Preview\Store\STATUS_PENDING) {
            $pending++;
        }
    }

    return $pending;
}

/**
 * Held emails, or null when mail holding is not loaded.
 */
function wppilot_home_held_mail_count(): ?int
{
    return function_exists('wppilot_held_mail_index') ? count(wppilot_held_mail_index()) : null;
}

/**
 * The navy panel: who, how much needs them, three lamps, and the first thing to do.
 *
 * @param list<array{lamp: string, title: string, detail: string, action: string, url: string}> $items
 * @param array{lamp: string, title: string, detail: string, action: string, url: string}|null $top
 * @param array<string, array<string, mixed>> $clients
 */
function wppilot_home_today(array $items, ?array $top, array $clients): void
{
    $user = wp_get_current_user();
    $name = trim((string) $user->first_name) !== '' ? trim((string) $user->first_name) : (string) $user->display_name;
    $hour = (int) current_time('G');
    $greeting = match (true) {
        $hour < 12 => __('Good morning', domain: 'wppilot'),
        $hour < 18 => __('Good afternoon', domain: 'wppilot'),
        default => __('Good evening', domain: 'wppilot'),
    };
    $site = get_bloginfo('name') !== '' ? get_bloginfo('name') : (string) wp_parse_url(home_url(), PHP_URL_HOST);
    $count = count($items);
    $enabled = wppilot_is_enabled();
    $live = $enabled && wppilot_get_mcp_dependency_error() === null;
    $profiles = wppilot_safety_profiles();
    $profile = wppilot_get_safety_profile();
    $profile_label = (string) ($profiles[$profile]['label'] ?? $profile);
    $cloud = wppilot_masthead_cloud_status();
    $reachable = count(array_filter($clients, static fn(array $c): bool => !empty($c['reachable'])));
    ?>
    <section class="gbw-today" aria-labelledby="gbw-today-title">
        <div class="gbw-today__main">
            <p class="gbw-today__site"><?php echo esc_html($site); ?></p>
            <p class="gbw-today__hello" id="gbw-today-title"><?php echo esc_html($name !== '' ? sprintf(
                /* translators: 1: greeting such as "Good morning", 2: the person's first name */
                __('%1$s, %2$s.', domain: 'wppilot'),
                $greeting,
                $name,
            ) : $greeting . '.'); ?></p>
            <p class="gbw-today__count" role="status"><?php echo esc_html($count === 0
                ? __('Nothing needs you right now.', domain: 'wppilot')
                : sprintf(
                    /* translators: %d: number of things waiting */
                    _n('%d thing needs you.', '%d things need you.', $count, domain: 'wppilot'),
                    $count,
                )); ?></p>
            <p class="gbw-today__line"><?php
                if ($live) {
                    echo esc_html(sprintf(
                        /* translators: 1: safety profile name, 2: number of AI apps, 3: site name */
                        _n(
                            'Agents are working within the %1$s profile, and %2$d AI app can reach %3$s.',
                            'Agents are working within the %1$s profile, and %2$d AI apps can reach %3$s.',
                            $reachable,
                            domain: 'wppilot',
                        ),
                        $profile_label,
                        $reachable,
                        $site,
                    ));
                } elseif (!$enabled) {
                    echo esc_html(sprintf(
                        /* translators: %s: site name */
                        __('Agent access is off, so no AI app can act on %s.', domain: 'wppilot'),
                        $site,
                    ));
                } else {
                    esc_html_e('Agent access is on, but the MCP server cannot start, so no AI app can connect.', domain: 'wppilot');
                }
            ?></p>
            <dl class="gbw-today__lamps">
                <div>
                    <dt><?php esc_html_e('Agents', domain: 'wppilot'); ?></dt>
                    <dd><?php wppilot_ui_lamp($live ? 'on' : ($enabled ? 'bad' : 'off')); ?><a href="<?php echo esc_url(admin_url('admin.php?page=wppilot-settings')); ?>"><?php
                        echo esc_html($live ? __('On', domain: 'wppilot') : ($enabled ? __('Blocked', domain: 'wppilot') : __('Off', domain: 'wppilot')));
                    ?></a></dd>
                </div>
                <div>
                    <dt><?php esc_html_e('Safety profile', domain: 'wppilot'); ?></dt>
                    <dd><?php wppilot_ui_lamp('on'); ?><a href="<?php echo esc_url(admin_url('admin.php?page=wppilot-settings')); ?>"><?php echo esc_html($profile_label); ?></a></dd>
                </div>
                <div>
                    <dt><?php esc_html_e('Cloud', domain: 'wppilot'); ?></dt>
                    <dd><?php wppilot_ui_lamp(match ($cloud['state']) {
                        'connected' => 'on',
                        'attention' => 'warn',
                        default => 'off',
                    }); ?><a href="<?php echo esc_url($cloud['url']); ?>"><?php echo esc_html(match ($cloud['state']) {
                        'connected' => __('Connected', domain: 'wppilot'),
                        'attention' => __('Needs attention', domain: 'wppilot'),
                        default => __('Not connected', domain: 'wppilot'),
                    }); ?></a></dd>
                </div>
            </dl>
        </div>
        <div class="gbw-today__first">
            <?php if ($top !== null) { ?>
                <p class="gbw-today__eyebrow"><?php wppilot_ui_lamp($top['lamp']); ?><span><?php esc_html_e('Needs you first', domain: 'wppilot'); ?></span></p>
                <h2><?php echo esc_html($top['title']); ?></h2>
                <p><?php echo esc_html($top['detail']); ?></p>
                <a class="gbw-btn gbw-btn--cream gbw-btn--lg" href="<?php echo esc_url($top['url']); ?>"><?php echo esc_html($top['action']); ?></a>
            <?php } else { ?>
                <p class="gbw-today__eyebrow"><?php wppilot_ui_lamp('on'); ?><span><?php esc_html_e('All clear', domain: 'wppilot'); ?></span></p>
                <h2><?php esc_html_e('No approvals, held email or broken connections.', domain: 'wppilot'); ?></h2>
                <p><?php esc_html_e('New items appear here first.', domain: 'wppilot'); ?></p>
                <a class="gbw-btn gbw-btn--cream gbw-btn--lg" href="<?php echo esc_url(admin_url('admin.php?page=wppilot-changes')); ?>"><?php esc_html_e('See what the AI did', domain: 'wppilot'); ?></a>
            <?php } ?>
        </div>
    </section>
    <?php
}

/**
 * Seven daily counts, oldest first, for the figures' small bar charts: changes from the
 * ledger and MCP requests from the request log, bucketed by this site's local days.
 * Cached for five minutes; the other figures are read live.
 *
 * Also the week's three busiest AI apps (from the request log's client column) and its most
 * used abilities (from the change log), both counted over the same seven days.
 *
 * @return array{days: list<string>, changes: list<int>, requests: list<int>|null, requests_capped: bool, apps: array<string, int>, abilities: array<string, int>}
 */
function wppilot_home_week(): array
{
    $cached = get_transient('wppilot_home_week');
    if (is_array($cached) && isset($cached['days'], $cached['changes']) && ($cached['v'] ?? 0) === 2) {
        /** @var array{days: list<string>, changes: list<int>, requests: list<int>|null, requests_capped: bool, apps: array<string, int>, abilities: array<string, int>} $cached */
        return $cached;
    }

    $tz = wp_timezone();
    $today = new DateTimeImmutable('today', $tz);
    $days = [];
    $bounds = [];
    for ($i = 6; $i >= 0; $i--) {
        $start = $today->modify('-' . $i . ' days');
        $end = $start->modify('+1 day');
        $days[] = $start->format('Y-m-d');
        $bounds[] = [$start->getTimestamp(), $end->getTimestamp()];
    }

    $changes = [];
    foreach ($bounds as [$from, $to]) {
        $changes[] = wppilot_count_change_log([
            'kind' => 'change',
            'since' => gmdate('Y-m-d H:i:s', $from),
            'until' => gmdate('Y-m-d H:i:s', $to - 1),
        ]);
    }

    $abilities = [];
    // At most a week of the ledger's newest rows; the result is cached with the rest below.
    foreach (wppilot_query_change_log(['kind' => 'change', 'since' => gmdate('Y-m-d H:i:s', $bounds[0][0])], 1000) as $row) {
        $name = (string) ($row['ability'] ?? '');
        if ($name !== '') {
            $abilities[$name] = ($abilities[$name] ?? 0) + 1;
        }
    }
    arsort($abilities);
    $abilities = array_slice($abilities, 0, 3, true);

    $requests = null;
    $capped = false;
    $apps = [];
    if (function_exists('wppilot_mcp_request_log_installed') && wppilot_mcp_request_log_installed()) {
        // @mago-expect lint:no-global -- $wpdb is WordPress' database handle.
        global $wpdb;
        $requests = array_fill(0, 7, 0);
        // The log holds at most WPPILOT_MCP_REQUEST_LOG_MAX_ROWS rows, so this reads a bounded set.
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Bounded read of the plugin's own table; the result is cached in a transient below.
        $rows = $wpdb->get_results($wpdb->prepare(
            'SELECT created_at, client, credential_label FROM %i WHERE created_at >= %s',
            wppilot_mcp_request_log_table(),
            gmdate('Y-m-d H:i:s', $bounds[0][0]),
        ), ARRAY_A);
        $stamps = [];
        foreach (is_array($rows) ? $rows : [] as $request) {
            $stamps[] = (string) ($request['created_at'] ?? '');
            $app = trim((string) ($request['client'] ?? ''));
            if ($app === '') {
                $app = trim((string) ($request['credential_label'] ?? ''));
            }
            if ($app !== '') {
                $apps[$app] = ($apps[$app] ?? 0) + 1;
            }
        }
        arsort($apps);
        $apps = array_slice($apps, 0, 3, true);
        foreach ($stamps as $stamp) {
            $ts = strtotime((string) $stamp . ' UTC');
            if ($ts === false) {
                continue;
            }
            foreach ($bounds as $index => [$from, $to]) {
                if ($ts >= $from && $ts < $to) {
                    $requests[$index]++;
                    break;
                }
            }
        }
        $capped = defined('WPPILOT_MCP_REQUEST_LOG_MAX_ROWS') && count($stamps) >= (int) WPPILOT_MCP_REQUEST_LOG_MAX_ROWS;
    }

    $week = ['v' => 2, 'days' => $days, 'changes' => $changes, 'requests' => $requests, 'requests_capped' => $capped, 'apps' => $apps, 'abilities' => $abilities];
    set_transient('wppilot_home_week', $week, 5 * MINUTE_IN_SECONDS);

    return $week;
}

/**
 * The figures: ruled cells on one sheet, each a link to the screen it counts.
 * A figure whose source is not on this site (Pro's approval queue without Pro) is left out;
 * a real zero is shown as 0.
 *
 * @param array<string, array<string, mixed>> $clients
 */
function wppilot_home_figures(array $clients): int
{
    $week = wppilot_home_week();
    $since = gmdate('Y-m-d H:i:s', time() - DAY_IN_SECONDS);
    $day = wppilot_count_change_log(['kind' => 'change', 'since' => $since]);
    $undoable = wppilot_count_change_log(['status' => 'undoable']);
    $changes_week = array_sum($week['changes']);
    $changes_url = admin_url('admin.php?page=wppilot-changes');

    $figures = [];
    $figures[] = [
        'label' => __('AI changes, last 24 hours', domain: 'wppilot'),
        'value' => $day,
        'note' => sprintf(
            /* translators: %d: number of changes that can still be undone */
            _n('%d change in the whole log can still be undone.', '%d changes in the whole log can still be undone.', $undoable, domain: 'wppilot'),
            $undoable,
        ),
        'url' => $changes_url,
    ];
    $figures[] = [
        'label' => __('AI changes, last 7 days', domain: 'wppilot'),
        'value' => $changes_week,
        'note' => $changes_week === 0 ? __('No changes this week.', domain: 'wppilot') : __('By day under This week.', domain: 'wppilot'),
        'url' => $changes_url,
    ];
    if (function_exists('WPPilot\\Pro\\Approval\\count_pending')) {
        $pending = wppilot_admin_pending_approvals();
        $figures[] = [
            'label' => __('Waiting for approval', domain: 'wppilot'),
            'value' => $pending,
            'note' => $pending > 0 ? __('Agents wait until you decide.', domain: 'wppilot') : __('Nothing is waiting.', domain: 'wppilot'),
            'url' => admin_url('admin.php?page=wppilot-pro-approvals'),
            'warn' => $pending > 0,
        ];
    }
    $proposed = wppilot_home_proposed_count();
    if ($proposed !== null) {
        $figures[] = [
            'label' => __('Proposed changes', domain: 'wppilot'),
            'value' => $proposed,
            'note' => $proposed > 0 ? __('Waiting for you to apply or discard.', domain: 'wppilot') : __('None waiting.', domain: 'wppilot'),
            'url' => admin_url('admin.php?page=wppilot-preview'),
            'warn' => $proposed > 0,
        ];
    }
    $held = wppilot_home_held_mail_count();
    if ($held !== null) {
        $figures[] = [
            'label' => __('Held email', domain: 'wppilot'),
            'value' => $held,
            'note' => $held > 0 ? __('Not sent until you decide.', domain: 'wppilot') : __('No email is held.', domain: 'wppilot'),
            'url' => admin_url('admin.php?page=wppilot-held-mail'),
            'warn' => $held > 0,
        ];
    }
    $last_seen = '';
    foreach ($clients as $client) {
        $last_seen = max($last_seen, (string) ($client['last_seen'] ?? ''));
    }
    $last_seen_ts = wppilot_home_time($last_seen);
    $figures[] = [
        'label' => __('AI apps that have connected', domain: 'wppilot'),
        'value' => count($clients),
        'note' => $last_seen_ts !== false
            ? sprintf(
                /* translators: %s: human time difference, such as "5 mins" */
                __('Last seen %s ago.', domain: 'wppilot'),
                human_time_diff($last_seen_ts),
            )
            : __('None connected yet.', domain: 'wppilot'),
        'url' => admin_url('admin.php?page=' . WPPILOT_SETUP_PAGE),
    ];
    if ($week['requests'] !== null) {
        $requests_week = array_sum($week['requests']);
        $figures[] = [
            'label' => __('MCP requests, last 7 days', domain: 'wppilot'),
            'value' => $requests_week,
            'note' => $week['requests_capped']
                ? __('The log keeps only the newest 500, so this is a floor.', domain: 'wppilot')
                : sprintf(
                    /* translators: %s: number of requests today */
                    __('%s today.', domain: 'wppilot'),
                    number_format_i18n((int) end($week['requests'])),
                ),
            'url' => admin_url('admin.php?page=wppilot-request-log'),
        ];
    }
    $exposure = wppilot_dashboard_exposure();
    $off = 0;
    if (function_exists('wppilot_get_ability_rules')) {
        foreach (wppilot_get_ability_rules() as $rule) {
            $off += $rule['disabled'] ? 1 : 0;
        }
    }
    $figures[] = [
        'label' => __('Abilities agents can use', domain: 'wppilot'),
        'value' => $exposure['total'],
        'note' => sprintf(
            /* translators: %d: number of abilities switched off */
            _n('%d switched off by you.', '%d switched off by you.', $off, domain: 'wppilot'),
            $off,
        ),
        'url' => admin_url('admin.php?page=wppilot-abilities'),
    ];
    if (function_exists('WPPilot\\Kits\\ScheduledAudits\\all_routines')) {
        $routines = \WPPilot\Kits\ScheduledAudits\all_routines();
        $active = count(array_filter($routines, static fn(array $r): bool => ($r['enabled'] ?? true) === true));
        $figures[] = [
            'label' => __('Active routines', domain: 'wppilot'),
            'value' => $active,
            'note' => $routines === []
                ? __('No scheduled audits yet.', domain: 'wppilot')
                : sprintf(
                    /* translators: %d: number of routines in total */
                    _n('Of %d set up.', 'Of %d set up.', count($routines), domain: 'wppilot'),
                    count($routines),
                ),
            'url' => admin_url('admin.php?page=wppilot-routines'),
        ];
    }
    $skills = function_exists('wppilot_screens_skill_count') ? wppilot_screens_skill_count() : null;
    if ($skills !== null) {
        $figures[] = [
            'label' => __('Skills agents can follow', domain: 'wppilot'),
            'value' => $skills,
            'note' => __('Built in, from plugins and your own.', domain: 'wppilot'),
            'url' => admin_url('admin.php?page=wppilot-skills'),
        ];
    }
    $memories = function_exists('wppilot_screens_memory_count') ? wppilot_screens_memory_count() : null;
    if ($memories !== null) {
        $figures[] = [
            'label' => __('Memories agents keep', domain: 'wppilot'),
            'value' => $memories,
            'note' => __('Carried from one session to the next.', domain: 'wppilot'),
            'url' => admin_url('admin.php?page=wppilot-pro-memory'),
        ];
    }

    // Columns that leave no cell alone in the last row: four or three when the count divides,
    // otherwise four with the last cell widened to close the row.
    $count = count($figures);
    $cols = $count % 4 === 0 ? 4 : ($count % 3 === 0 ? 3 : 4);
    $span = $count % $cols === 0 ? 1 : $cols - $count % $cols + 1;
    ?>
    <section class="gbw-section" aria-labelledby="gbw-home-figures">
        <div class="gbw-section__head">
            <h2 id="gbw-home-figures"><?php esc_html_e('In figures', domain: 'wppilot'); ?></h2>
        </div>
        <ul class="gbw-sheet gbw-figures" style="--cols: <?php echo esc_attr((string) $cols); ?>">
            <?php foreach ($figures as $index => $figure) { ?>
                <li<?php echo $index === $count - 1 && $span > 1 ? ' class="gbw-figures__last" style="--span: ' . esc_attr((string) $span) . '"' : ''; ?>><a class="gbw-figure<?php echo !empty($figure['warn']) ? ' is-warn' : ''; ?>" href="<?php echo esc_url($figure['url']); ?>">
                    <span class="gbw-figure__label"><?php echo esc_html($figure['label']); ?></span>
                    <span class="gbw-figure__value">
                        <span class="gbw-num"><?php echo esc_html(number_format_i18n((int) $figure['value'])); ?></span>
                    </span>
                    <span class="gbw-figure__note"><?php echo esc_html($figure['note']); ?></span>
                </a></li>
            <?php } ?>
        </ul>
    </section>
    <?php

    return $cols;
}

/**
 * This week: changes and requests by day as labelled bars, the three busiest AI apps and
 * the most used abilities. All from wppilot_home_week()'s five-minute cache.
 */
function wppilot_home_this_week(): void
{
    $week = wppilot_home_week();
    $total_changes = array_sum($week['changes']);
    ?>
    <section class="gbw-section" aria-labelledby="gbw-home-week">
        <div class="gbw-section__head">
            <h2 id="gbw-home-week"><?php esc_html_e('This week', domain: 'wppilot'); ?></h2>
        </div>
        <div class="gbw-sheet gbw-week">
            <div class="gbw-week__cell">
                <h3><?php esc_html_e('Changes by day', domain: 'wppilot'); ?></h3>
                <?php wppilot_home_week_chart($week['changes'], $week['days'], __('Changes by day', domain: 'wppilot')); ?>
            </div>
            <?php if ($week['requests'] !== null) { ?>
                <div class="gbw-week__cell">
                    <h3><?php esc_html_e('Requests by day', domain: 'wppilot'); ?></h3>
                    <?php wppilot_home_week_chart($week['requests'], $week['days'], __('Requests by day', domain: 'wppilot')); ?>
                    <?php if ($week['requests_capped']) { ?>
                        <p class="gbw-week__note"><?php esc_html_e('The log keeps the newest 500 only, so older days may read low.', domain: 'wppilot'); ?></p>
                    <?php } ?>
                </div>
                <div class="gbw-week__cell">
                    <h3><?php esc_html_e('Busiest AI apps', domain: 'wppilot'); ?></h3>
                    <?php wppilot_home_week_list($week['apps'], __('No requests this week.', domain: 'wppilot'), static fn(string $name): string => $name); ?>
                </div>
            <?php } ?>
            <div class="gbw-week__cell">
                <h3><?php esc_html_e('Most used abilities', domain: 'wppilot'); ?></h3>
                <?php wppilot_home_week_list(
                    $week['abilities'],
                    $total_changes === 0 ? __('No changes this week.', domain: 'wppilot') : '',
                    static fn(string $name): string => wppilot_home_ability_label($name),
                ); ?>
            </div>
        </div>
    </section>
    <?php
}

/**
 * Seven labelled bars, oldest first, with the numbers in the chart's accessible name.
 *
 * @param list<int> $values
 * @param list<string> $days
 */
function wppilot_home_week_chart(array $values, array $days, string $label): void
{
    $max = max(1, ...$values);
    $parts = [];
    foreach ($values as $i => $value) {
        $parts[] = sprintf('%s %s', wp_date('l', (int) strtotime($days[$i] . ' 12:00:00')), number_format_i18n($value));
    }
    ?>
    <div class="gbw-chart" role="img" aria-label="<?php echo esc_attr($label . ': ' . implode(', ', $parts)); ?>">
        <?php foreach ($values as $i => $value) { ?>
            <span class="gbw-chart__col<?php echo $i === count($values) - 1 ? ' is-today' : ''; ?>" aria-hidden="true">
                <span class="gbw-chart__num gbw-num"><?php echo esc_html(number_format_i18n($value)); ?></span>
                <span class="gbw-chart__bar" style="--h: <?php echo esc_attr((string) ($value === 0 ? 0 : max(4, (int) round(100 * $value / $max)))); ?>%"></span>
                <span class="gbw-chart__day"><?php echo esc_html(wp_date('D', (int) strtotime($days[$i] . ' 12:00:00'))); ?></span>
            </span>
        <?php } ?>
    </div>
    <?php
}

/**
 * A short ranked list of name and count.
 *
 * @param array<string, int> $counts
 * @param callable(string): string $label
 */
function wppilot_home_week_list(array $counts, string $empty, callable $label): void
{
    if ($counts === []) {
        echo '<p class="gbw-week__note">' . esc_html($empty !== '' ? $empty : __('Nothing yet.', domain: 'wppilot')) . '</p>';
        return;
    }
    ?>
    <ol class="gbw-ranks">
        <?php foreach ($counts as $name => $count) { ?>
            <li><span class="gbw-ranks__name"><?php echo esc_html($label((string) $name)); ?></span><span class="gbw-ranks__num gbw-num"><?php echo esc_html(number_format_i18n($count)); ?></span></li>
        <?php } ?>
    </ol>
    <?php
}

/**
 * The site in one ruled row: WordPress, theme, Pro integrations, safety, access, Cloud,
 * licence, and the latest backup and staging copy when Pro keeps them.
 */
function wppilot_home_site(): void
{
    $theme = wp_get_theme();
    $pro = wppilot_dashboard_pro_status();
    $cloud = wppilot_masthead_cloud_status();
    $enabled = wppilot_is_enabled();
    $live = $enabled && wppilot_get_mcp_dependency_error() === null;
    $facts = [
        [__('WordPress', domain: 'wppilot'), (string) get_bloginfo('version'), '', ''],
        [__('Theme', domain: 'wppilot'), (string) $theme->get('Name'), function_exists('wppilot_themes_url') ? wppilot_themes_url() : '', ''],
    ];
    if ($pro !== null) {
        $facts[] = [
            __('Integrations', domain: 'wppilot'),
            sprintf(
                /* translators: 1: integrations matched on this site, 2: integrations Pro has */
                __('%1$d of %2$d matched', domain: 'wppilot'),
                count($pro['active_integrations']),
                $pro['total_integrations'],
            ),
            admin_url('admin.php?page=wppilot-abilities'),
            '',
        ];
    }
    $facts[] = [__('Safety profile', domain: 'wppilot'), function_exists('wppilot_screens_profile_label') ? wppilot_screens_profile_label() : '', admin_url('admin.php?page=wppilot-settings'), 'on'];
    $facts[] = [
        __('Agent access', domain: 'wppilot'),
        $live ? __('On', domain: 'wppilot') : ($enabled ? __('Blocked', domain: 'wppilot') : __('Off', domain: 'wppilot')),
        admin_url('admin.php?page=wppilot-settings'),
        $live ? 'on' : ($enabled ? 'bad' : 'off'),
    ];
    $facts[] = [
        __('Cloud', domain: 'wppilot'),
        match ($cloud['state']) {
            'connected' => __('Connected', domain: 'wppilot'),
            'attention' => __('Needs attention', domain: 'wppilot'),
            default => __('Not connected', domain: 'wppilot'),
        },
        $cloud['url'],
        match ($cloud['state']) {
            'connected' => 'on',
            'attention' => 'warn',
            default => 'off',
        },
    ];
    $facts[] = [
        __('Plan', domain: 'wppilot'),
        $pro !== null
            ? (wppilot_pro_is_active() ? sprintf(
                /* translators: %s: Pro version */
                __('Pro %s, licensed', domain: 'wppilot'),
                $pro['version'],
            ) : __('Pro, licence not active', domain: 'wppilot'))
            : __('Free', domain: 'wppilot'),
        $pro !== null ? admin_url('admin.php?page=wppilot-pro-license') : '',
        $pro !== null ? (wppilot_pro_is_active() ? 'on' : 'warn') : '',
    ];
    $backups = function_exists('wppilot_screens_backups') ? wppilot_screens_backups() : null;
    if ($backups !== null) {
        $facts[] = [
            __('Last backup', domain: 'wppilot'),
            $backups['last'] > 0 ? sprintf(
                /* translators: %s: human time difference, such as "2 days" */
                __('%s ago', domain: 'wppilot'),
                human_time_diff($backups['last']),
            ) : __('None yet', domain: 'wppilot'),
            admin_url('admin.php?page=wppilot-pro-migrate'),
            $backups['last'] > 0 ? 'on' : 'warn',
        ];
    }
    $staging = function_exists('wppilot_screens_staging_count') ? wppilot_screens_staging_count() : null;
    if ($staging !== null) {
        $facts[] = [
            __('Staging', domain: 'wppilot'),
            sprintf(
                /* translators: %d: number of staging copies */
                _n('%d copy', '%d copies', $staging, domain: 'wppilot'),
                $staging,
            ),
            admin_url('admin.php?page=wppilot-pro-staging'),
            '',
        ];
    }
    ?>
    <section class="gbw-section" aria-labelledby="gbw-home-site">
        <div class="gbw-section__head">
            <h2 id="gbw-home-site"><?php esc_html_e('Site', domain: 'wppilot'); ?></h2>
        </div>
        <dl class="gbw-sheet gbw-siterow">
            <?php foreach ($facts as [$label, $value, $url, $lamp]) {
                if ($value === '') {
                    continue;
                } ?>
                <div>
                    <dt><?php echo esc_html($label); ?></dt>
                    <dd><?php if ($lamp !== '') { wppilot_ui_lamp($lamp); } ?><?php if ($url !== '') { ?><a href="<?php echo esc_url($url); ?>"><?php echo esc_html($value); ?></a><?php } else { echo esc_html($value); } ?></dd>
                </div>
            <?php } ?>
        </dl>
    </section>
    <?php
}

/**
 * Three first steps, each checked off from real state. Gone once all three are done.
 *
 * @param array<string, array<string, mixed>> $clients
 */
function wppilot_home_getting_started(array $clients): void
{
    $steps = [
        [
            'done' => wppilot_is_enabled(),
            'label' => __('Turn agents on', domain: 'wppilot'),
            'url' => admin_url('admin.php?page=wppilot-settings'),
            'action' => __('Open Settings', domain: 'wppilot'),
        ],
        [
            'done' => $clients !== [],
            'label' => __('Add your first AI app', domain: 'wppilot'),
            'url' => admin_url('admin.php?page=' . WPPILOT_SETUP_PAGE),
            'action' => __('Add an app', domain: 'wppilot'),
        ],
        [
            'done' => wppilot_count_change_log(['kind' => 'change']) > 0,
            'label' => __('See its first change', domain: 'wppilot'),
            'url' => admin_url('admin.php?page=wppilot-changes'),
            'action' => __('Open Changes', domain: 'wppilot'),
        ],
    ];
    $done = count(array_filter($steps, static fn(array $s): bool => $s['done']));
    if ($done === count($steps)) {
        return;
    }
    ?>
    <section class="gbw-sheet gbw-sheet--inset gbw-start" aria-labelledby="gbw-home-start">
        <div class="gbw-start__head">
            <span class="gbw-start__ring gbw-num"><?php echo esc_html(sprintf('%d/%d', $done, count($steps))); ?></span>
            <div>
                <h2 id="gbw-home-start"><?php esc_html_e('Getting started', domain: 'wppilot'); ?></h2>
                <p class="wppilot-muted"><?php esc_html_e('Three steps to your first AI change.', domain: 'wppilot'); ?></p>
            </div>
        </div>
        <ul class="gbw-start__steps">
            <?php foreach ($steps as $step) { ?>
                <li class="<?php echo $step['done'] ? 'is-done' : ''; ?>">
                    <span class="gbw-start__box" aria-hidden="true"></span>
                    <span class="gbw-start__label"><?php echo esc_html($step['label']); ?><?php if ($step['done']) { ?><span class="screen-reader-text"> <?php esc_html_e('(done)', domain: 'wppilot'); ?></span><?php } ?></span>
                    <?php if (!$step['done']) { ?>
                        <a class="gbw-btn gbw-btn--primary gbw-btn--sm" href="<?php echo esc_url($step['url']); ?>"><?php echo esc_html($step['action']); ?></a>
                    <?php } ?>
                </li>
            <?php } ?>
        </ul>
    </section>
    <?php
}

/**
 * Two letters for an AI app's tile: the initials of a two-word name, else its first two letters.
 */
function wppilot_home_monogram(string $label): string
{
    $words = preg_split('/[\s\-_]+/u', trim($label), -1, PREG_SPLIT_NO_EMPTY);
    $words = is_array($words) ? $words : [];
    if ($words === []) {
        return '?';
    }
    $mb = function_exists('mb_substr');
    $cut = static fn(string $s, int $start): string => $mb ? (string) mb_substr($s, $start, 1) : substr($s, $start, 1);
    $up = static fn(string $s): string => $mb ? mb_strtoupper($s) : strtoupper($s);
    $down = static fn(string $s): string => $mb ? mb_strtolower($s) : strtolower($s);
    if (count($words) >= 2) {
        return $up($cut($words[0], 0)) . $down($cut($words[1], 0));
    }

    return $up($cut($words[0], 0)) . $down($cut($words[0], 1));
}

/**
 * The AI apps that can reach the site, as monogram tiles, newest activity first.
 *
 * @param array<string, array<string, mixed>> $clients
 */
function wppilot_home_apps(array $clients, string $setup_url): void
{
    $tints = ['connect', 'review', 'agent', 'build', 'backups', 'care', 'settings'];
    ?>
    <section class="gbw-section" aria-labelledby="gbw-home-apps">
        <div class="gbw-section__head">
            <h2 id="gbw-home-apps"><?php esc_html_e('Your AI apps', domain: 'wppilot'); ?></h2>
            <a href="<?php echo esc_url($setup_url . '#wppilot-clients'); ?>"><?php esc_html_e('Manage', domain: 'wppilot'); ?></a>
        </div>
        <ul class="gbw-apps">
            <?php foreach (array_slice($clients, 0, 8) as $client) {
                $label = (string) ($client['label'] ?? '');
                $seen = wppilot_home_time((string) ($client['last_seen'] ?? ''));
                $reachable = !empty($client['reachable']);
                $tint = $tints[abs(crc32($label)) % count($tints)];
                ?>
                <li class="gbw-app">
                    <span class="gbw-app__tile" data-tint="<?php echo esc_attr($tint); ?>" aria-hidden="true"><?php echo esc_html(wppilot_home_monogram($label)); ?><?php wppilot_ui_lamp($reachable ? 'on' : 'bad'); ?></span>
                    <span class="gbw-app__name"><?php echo esc_html($label); ?></span>
                    <span class="gbw-app__meta"><?php
                        echo esc_html(!$reachable
                            ? __('Cannot sign in', domain: 'wppilot')
                            : ($seen !== false
                                ? sprintf(
                                    /* translators: %s: human time difference, such as "5 mins" */
                                    __('Seen %s ago', domain: 'wppilot'),
                                    human_time_diff($seen),
                                )
                                : __('Not seen yet', domain: 'wppilot')));
                    ?></span>
                </li>
            <?php } ?>
            <li class="gbw-app">
                <a class="gbw-app__add" href="<?php echo esc_url($setup_url); ?>">
                    <span class="gbw-app__tile gbw-app__tile--add" aria-hidden="true">+</span>
                    <span class="gbw-app__name"><?php esc_html_e('Add an app', domain: 'wppilot'); ?></span>
                </a>
            </li>
        </ul>
        <?php if (count($clients) > 8) { ?>
            <p class="wppilot-muted"><a href="<?php echo esc_url($setup_url . '#wppilot-clients'); ?>"><?php
                echo esc_html(sprintf(
                    /* translators: %d: number of further apps */
                    __('and %d more', domain: 'wppilot'),
                    count($clients) - 8,
                ));
            ?></a></p>
        <?php } ?>
    </section>
    <?php
}

/**
 * The free themes, as on Build > Themes, three at most.
 */
function wppilot_home_themes(): void
{
    if (!function_exists('wppilot_free_themes')) {
        return;
    }
    $themes = wppilot_free_themes();
    if ($themes === []) {
        return;
    }
    ?>
    <section class="gbw-section gbw-home__themes" aria-labelledby="gbw-home-themes">
        <div class="gbw-section__head">
            <h2 id="gbw-home-themes"><?php esc_html_e('Free themes', domain: 'wppilot'); ?></h2>
            <a href="<?php echo esc_url(wppilot_themes_url()); ?>"><?php esc_html_e('All themes', domain: 'wppilot'); ?></a>
        </div>
        <ul class="gbw-theme-grid">
            <?php foreach (array_slice($themes, 0, 3) as $theme) {
                wppilot_themes_card($theme);
            } ?>
        </ul>
    </section>
    <?php
}

/**
 * A stored time as a Unix timestamp, or false.
 *
 * The ledger stores ISO 8601 with an offset and the connection registry stores
 * MySQL DATETIME in UTC with none; both are read as UTC.
 */
function wppilot_home_time(string $value): int|false
{
    if ($value === '') {
        return false;
    }

    return strtotime(preg_match('/[TZ+]/', $value) === 1 ? $value : $value . ' UTC');
}

/**
 * The newest ledger rows, each with its undo button when one exists.
 */
function wppilot_home_recent_changes(): void
{
    $rows = wppilot_query_change_log(['kind' => 'change'], WPPILOT_HOME_RECENT_CHANGES);
    $changes_url = admin_url('admin.php?page=wppilot-changes');
    ?>
    <section class="gbw-section" aria-labelledby="gbw-home-changes">
        <div class="gbw-section__head">
            <h2 id="gbw-home-changes"><?php esc_html_e('Recent AI changes', domain: 'wppilot'); ?></h2>
            <a href="<?php echo esc_url($changes_url); ?>"><?php esc_html_e('See all changes', domain: 'wppilot'); ?></a>
        </div>
        <?php if ($rows === []) { ?>
            <div class="gbw-sheet gbw-empty">
                <p><strong><?php esc_html_e('No changes yet', domain: 'wppilot'); ?></strong></p>
                <p><?php esc_html_e('Every edit an agent makes through GoBuildWP shows up here, with a one-click undo when one is possible.', domain: 'wppilot'); ?></p>
            </div>
        <?php } else { ?>
            <ul class="gbw-sheet gbw-rows wppilot-home__changes">
                <?php foreach ($rows as $entry) {
                    wppilot_home_change_row($entry);
                } ?>
            </ul>
        <?php } ?>
    </section>
    <?php
}

/**
 * One change: what happened in words, who did it, when, and the way back.
 *
 * @param array<string, mixed> $entry
 */
function wppilot_home_change_row(array $entry): void
{
    $id = (string) ($entry['id'] ?? '');
    $ability = (string) ($entry['ability'] ?? '');
    $status = wppilot_change_status($entry);
    $recorded = wppilot_home_time((string) ($entry['recorded_at'] ?? ''));
    $who = function_exists('WPPilot\\Admin\\Changes\\actor_label')
        ? \WPPilot\Admin\Changes\actor_label($entry)
        : '';
    $pill = match ($status) {
        'undoable' => ['ready', __('Can be undone', domain: 'wppilot')],
        'rolled-back' => ['', __('Undone', domain: 'wppilot')],
        default => ['', __('Not reversible', domain: 'wppilot')],
    };
    $detail_url = add_query_arg(['page' => 'wppilot-changes', 'change' => $id], admin_url('admin.php'));
    ?>
    <li class="gbw-row wppilot-home__change">
        <div class="wppilot-home__change-main">
            <a class="wppilot-home__change-title" href="<?php echo esc_url($detail_url); ?>"><?php
                echo esc_html(wppilot_home_ability_label($ability));
            ?></a>
            <span class="wppilot-home__change-meta"><?php
                echo esc_html(implode(' · ', array_filter([
                    wppilot_home_change_target($entry),
                    $who,
                    $recorded !== false
                        ? sprintf(
                            /* translators: %s: human time difference, such as "5 mins" */
                            __('%s ago', domain: 'wppilot'),
                            human_time_diff($recorded),
                        )
                        : '',
                ])));
            ?></span>
        </div>
        <span class="wppilot-pill<?php echo $pill[0] !== '' ? ' wppilot-pill--' . esc_attr($pill[0]) : ''; ?>"><?php echo esc_html($pill[1]); ?></span>
        <?php if ($status === 'undoable') { ?>
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" onsubmit="return window.confirm(this.dataset.confirm);" data-confirm="<?php esc_attr_e('Undo this change?', domain: 'wppilot'); ?>">
                <input type="hidden" name="action" value="wppilot_changes_undo">
                <input type="hidden" name="change_id" value="<?php echo esc_attr($id); ?>">
                <?php wp_nonce_field('wppilot_changes_undo'); ?>
                <button type="submit" class="button button-small"><?php esc_html_e('Undo', domain: 'wppilot'); ?></button>
            </form>
        <?php } ?>
    </li>
    <?php
}

/**
 * What a change was made to, in human terms: the post's title when the change names a post,
 * else the name or slug the agent passed. '' when the ledger does not say.
 *
 * @param array<string, mixed> $entry
 */
function wppilot_home_change_target(array $entry): string
{
    $input = is_array($entry['input'] ?? null) ? $entry['input'] : [];
    $rollback = is_array($entry['rollback'] ?? null) ? $entry['rollback'] : [];
    $result = is_array($entry['result']['summary'] ?? null) ? $entry['result']['summary'] : [];

    foreach ([$rollback['post_id'] ?? null, $input['post_id'] ?? null, $result['post_id'] ?? null] as $candidate) {
        if (is_numeric($candidate) && (int) $candidate > 0) {
            $post = get_post((int) $candidate);
            if ($post instanceof WP_Post) {
                $title = trim(get_the_title($post));
                return $title !== '' ? $title : sprintf(
                    /* translators: %d: post ID */
                    __('Post %d', domain: 'wppilot'),
                    $post->ID,
                );
            }
            return sprintf(
                /* translators: %d: post ID of a post that no longer exists */
                __('Post %d (deleted)', domain: 'wppilot'),
                (int) $candidate,
            );
        }
    }
    foreach (['title', 'name', 'slug', 'plugin', 'theme'] as $key) {
        foreach ([$input, $result] as $source) {
            $value = $source[$key] ?? null;
            if (is_string($value) && trim($value) !== '') {
                return wp_html_excerpt(trim($value), 60, '…');
            }
        }
    }

    return '';
}

/**
 * The ability's own label when it is registered, else its name made readable.
 *
 * "wppilot/seo-bulk-update-meta" means something to a developer and little to
 * the person approving what an agent did; the registry carries a label for it.
 */
function wppilot_home_ability_label(string $name): string
{
    if ($name === '') {
        return __('Unknown change', domain: 'wppilot');
    }
    // wp_has_ability() first: a change made by an ability whose plugin has since been switched off
    // (an SEO plugin's edit) is ordinary history, and wp_get_ability() logs a notice for it.
    if (function_exists('wp_get_ability') && function_exists('wp_has_ability') && wp_has_ability($name)) {
        $ability = wp_get_ability($name);
        if (is_object($ability) && method_exists($ability, 'get_label')) {
            $label = trim((string) $ability->get_label());
            if ($label !== '') {
                return $label;
            }
        }
    }

    // Abilities from a plugin that is inactive right now (Yoast switched off since the
    // change) are not registered, so their label is gone; spell the name out instead.
    $slug = str_contains($name, '/') ? substr($name, (int) strpos($name, '/') + 1) : $name;
    $words = array_map(
        static fn(string $word): string => match ($word) {
            'seo', 'css', 'html', 'url', 'faq', 'acf', 'api', 'wp', 'cli', 'sql', 'db', 'ai' => strtoupper($word),
            'woocommerce' => 'WooCommerce',
            default => $word,
        },
        explode('-', $slug),
    );

    return ucfirst(implode(' ', $words));
}

/**
 * Pro, in one card: what it covers here when active, what it would add when not.
 */
function wppilot_home_pro(): void
{
    $status = wppilot_dashboard_pro_status();
    if ($status !== null) {
        ?>
        <section class="gbw-sheet gbw-card" aria-labelledby="gbw-home-pro">
            <p class="gbw-card__eyebrow"><span class="gbw-tag gbw-tag--pro"><?php esc_html_e('Pro', domain: 'wppilot'); ?></span><?php if ($status['version'] !== '') { ?><span class="gbw-tag"><?php echo esc_html('v' . $status['version']); ?></span><?php } ?></p>
            <h2 id="gbw-home-pro"><?php esc_html_e('GoBuildWP Pro', domain: 'wppilot'); ?></h2>
            <p class="gbw-card__text"><?php echo esc_html(sprintf(
                /* translators: 1: integrations matched on this site, 2: integrations in the licence, 3: abilities Pro adds */
                __('%1$d of %2$d integrations match plugins on this site, adding %3$d abilities.', domain: 'wppilot'),
                count($status['active_integrations']),
                $status['total_integrations'],
                $status['abilities'],
            )); ?></p>
            <?php if ($status['active_integrations'] !== []) { ?>
                <p class="gbw-card__tags"><?php foreach (array_slice($status['active_integrations'], 0, 8) as $name) { ?><span class="gbw-tag"><?php echo esc_html(wppilot_ability_category_display_label('', (string) $name)); ?></span><?php } ?></p>
            <?php } ?>
        </section>
        <?php
        return;
    }

    if (function_exists('wppilot_render_pro_upsell_card')) {
        wppilot_render_pro_upsell_card();
    }
}
