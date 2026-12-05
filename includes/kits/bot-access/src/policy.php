<?php

// SPDX-FileCopyrightText: 2026 GoBuildWP <dev@gobuildwp.com>
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace WPPilot\Kits\BotAccess;

use WP_Error;
use WPPilot\Kits\Runtime;
use WPPilot\Kits\Runtime\Ledger;

if (!defined('ABSPATH')) {
    exit();
}

/**
 * The crawler policy: allow or block each group of crawlers, plus Disallow lines for everyone,
 * appended to WordPress's virtual robots.txt through the `robots_txt` filter.
 *
 * Nothing is written to disk. A physical robots.txt, Cloudflare's managed robots.txt or a site
 * below the domain root means crawlers would never read these rules, so a write is refused there
 * instead of reporting a change that does not reach them.
 */

/** The stored policy. Not autoloaded: only a robots.txt request reads it. */
const POLICY_OPTION = 'wppilot_kit_bot_access_policy';

const POLICY_STRATEGY = 'kits/bot-access';

const CONFIGURE_ABILITY = 'wppilot/bot-access-configure';

/**
 * The groups a person chooses for. ai_search covers AI answer engines that cite the site
 * (purpose ai_search) and live fetches a person asked an assistant for (purpose ai_user).
 */
const POLICY_GROUPS = ['search', 'ai_search', 'ai_training'];

const MAX_DISALLOW = 50;

const MAX_DISALLOW_LENGTH = 200;

/** Late, so the policy follows whatever an SEO plugin's robots.txt editor added. */
const FILTER_PRIORITY = 99;

/** The comment that opens the appended block. Names no plugin: crawlers and owners read it. */
const POLICY_MARKER = '# Crawler policy set by the site owner';

function register_policy_hooks(): void
{
    add_filter('robots_txt', __NAMESPACE__ . '\\append_policy', FILTER_PRIORITY, 2);
}

function register_policy(Ledger $ledger): void
{
    $ledger->register_strategy(POLICY_STRATEGY, static fn(array $payload): array|WP_Error => restore_policy($payload));
}

/**
 * The stored policy, with defaults: every group allowed, no extra Disallow lines.
 *
 * @return array{groups: array<string, string>, disallow: list<string>}
 */
function policy(): array
{
    /** @var mixed $raw */
    $raw = get_option(POLICY_OPTION, null);
    return normalise_policy(is_array($raw) ? $raw : []);
}

/**
 * @param array<string, mixed> $raw
 * @return array{groups: array<string, string>, disallow: list<string>}
 */
function normalise_policy(array $raw): array
{
    $groups = [];
    $given = is_array($raw['groups'] ?? null) ? $raw['groups'] : [];
    foreach (POLICY_GROUPS as $group) {
        $groups[$group] = ($given[$group] ?? 'allow') === 'block' ? 'block' : 'allow';
    }
    $disallow = [];
    foreach (is_array($raw['disallow'] ?? null) ? $raw['disallow'] : [] as $line) {
        if (is_string($line) && disallow_refusal($line) === null && !in_array($line, $disallow, true)) {
            $disallow[] = $line;
        }
    }
    return ['groups' => $groups, 'disallow' => array_slice($disallow, 0, MAX_DISALLOW)];
}

/** The policy group a crawler purpose belongs to. */
function purpose_group(string $purpose): string
{
    return match ($purpose) {
        'search' => 'search',
        'ai_search', 'ai_user' => 'ai_search',
        default => 'ai_training',
    };
}

/**
 * The robots.txt product tokens in one group, in crawlers() order.
 *
 * @return list<string>
 */
function group_tokens(string $group): array
{
    $tokens = [];
    foreach (crawlers() as $crawler) {
        if (purpose_group($crawler['purpose']) === $group) {
            $tokens[] = $crawler['token'];
        }
    }
    return $tokens;
}

/**
 * Why a Disallow path is refused, or null when it is fine.
 *
 * A path disallowing the home page for every crawler would take the whole site out of search;
 * that is what blocking the search group says out loud, so it is never done by a custom line.
 */
function disallow_refusal(string $line): ?string
{
    if ($line === '' || $line[0] !== '/') {
        return sprintf('"%s" must be a path starting with /, such as /private/.', $line);
    }
    if (strlen($line) > MAX_DISALLOW_LENGTH) {
        return sprintf('A Disallow path may be at most %d characters.', MAX_DISALLOW_LENGTH);
    }
    if (preg_match('/[\x00-\x20\x7f#]/', $line) === 1) {
        return sprintf('"%s" cannot contain spaces, control characters or #; percent-encode them.', $line);
    }
    if (path_matches($line, '/')) {
        return sprintf('"%s" would disallow the home page, and with it the whole site, for every crawler. Block a group instead if that is really meant.', $line);
    }
    return null;
}

/**
 * The block appended to robots.txt, or '' when the policy adds nothing (every group allowed and
 * no Disallow lines): an allowed group needs no rule, because nothing blocks it here.
 *
 * Blocked groups become one group naming every token with `Disallow: /`. Extra Disallow lines
 * become a second `User-agent: *` group, which RFC 9309 (section 2.2.1) merges with WordPress's
 * own `*` group.
 *
 * @param array{groups: array<string, string>, disallow: list<string>} $policy
 */
function render_policy(array $policy): string
{
    $blocked = [];
    foreach (POLICY_GROUPS as $group) {
        if (($policy['groups'][$group] ?? 'allow') === 'block') {
            $blocked = array_merge($blocked, group_tokens($group));
        }
    }
    if ($blocked === [] && $policy['disallow'] === []) {
        return '';
    }
    $lines = [POLICY_MARKER];
    if ($blocked !== []) {
        foreach ($blocked as $token) {
            $lines[] = 'User-agent: ' . $token;
        }
        $lines[] = 'Disallow: /';
    }
    if ($policy['disallow'] !== []) {
        if ($blocked !== []) {
            $lines[] = '';
        }
        $lines[] = 'User-agent: *';
        foreach ($policy['disallow'] as $path) {
            $lines[] = 'Disallow: ' . $path;
        }
    }
    return implode("\n", $lines) . "\n";
}

/**
 * Whether append_policy() stands aside, so a preview can build robots.txt with a proposed policy
 * instead of the stored one.
 */
function policy_suspended(?bool $set = null): bool
{
    /** @var bool $suspended */
    static $suspended = false;
    if ($set !== null) {
        $suspended = $set;
    }
    return $suspended;
}

/**
 * The `robots_txt` filter: the stored policy after whatever WordPress and other plugins built.
 */
function append_policy(mixed $output, mixed $public = true): mixed
{
    if (!is_string($output) || policy_suspended()) {
        return $output;
    }
    $block = render_policy(policy());
    if ($block === '') {
        return $output;
    }
    return rtrim($output) . "\n\n" . $block;
}

/**
 * The robots.txt do_robots() starts from, before the `robots_txt` filter.
 */
function core_robots(): string
{
    $site = function_exists('site_url') ? site_url() : home_url('/');
    $path = wp_parse_url($site, PHP_URL_PATH);
    $path = is_string($path) ? rtrim($path, '/') : '';
    return "User-agent: *\nDisallow: {$path}/wp-admin/\nAllow: {$path}/wp-admin/admin-ajax.php\n";
}

/**
 * The virtual robots.txt WordPress would serve with this policy: core's lines, every other
 * `robots_txt` filter (sitemaps, SEO plugins), then this policy.
 *
 * @param array{groups: array<string, string>, disallow: list<string>} $policy
 */
function would_serve(array $policy): string
{
    $public = (string) get_option('blog_public', '1') !== '0';
    policy_suspended(true);
    try {
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core's robots.txt filter, applied the way do_robots() applies it.
        $output = apply_filters('robots_txt', core_robots(), $public);
    } finally {
        policy_suspended(false);
    }
    $output = is_string($output) ? $output : core_robots();
    $block = render_policy($policy);
    return $block === '' ? $output : rtrim($output) . "\n\n" . $block;
}

/**
 * What decides whether WordPress's robots.txt reaches crawlers here. Replaceable in tests.
 *
 * @param (callable(): array{physical_file: string, served_source: string, served_content: string, home_path: string})|null $set
 * @return array{physical_file: string, served_source: string, served_content: string, home_path: string}
 */
function environment(?callable $set = null): array
{
    /** @var callable|null $override */
    static $override = null;
    if ($set !== null) {
        $override = $set;
    }
    if ($override !== null) {
        return $override();
    }
    $physical = '';
    $candidates = [rtrim((string) ABSPATH, '/\\') . '/robots.txt'];
    if (function_exists('get_home_path')) {
        $candidates[] = rtrim((string) get_home_path(), '/\\') . '/robots.txt';
    }
    foreach (array_unique($candidates) as $path) {
        if (is_file($path)) {
            $physical = $path;
            break;
        }
    }
    $served = read_txt('robots.txt');
    $home_path = wp_parse_url(home_url('/'), PHP_URL_PATH);
    return [
        'physical_file' => $physical,
        'served_source' => $served['source'],
        'served_content' => $served['content'],
        'home_path' => is_string($home_path) ? rtrim($home_path, '/') : '',
    ];
}

/**
 * Why crawlers would not read a policy WordPress serves, one entry per reason.
 *
 * @param array{physical_file: string, served_source: string, served_content: string, home_path: string} $env
 * @return list<array{code: string, message: string}>
 */
function blockers(array $env): array
{
    $blockers = [];
    if ($env['physical_file'] !== '') {
        $blockers[] = [
            'code' => 'physical_file',
            'message' => sprintf('A robots.txt file exists at %s. The web server sends that file and WordPress never builds its own, so these rules would not be served. Edit that file instead, or remove it so WordPress serves robots.txt.', $env['physical_file']),
        ];
    }
    if ($env['served_source'] === 'http' && cloudflare_managed($env['served_content'])) {
        $blockers[] = [
            'code' => 'cloudflare_managed',
            'message' => 'Cloudflare\'s managed robots.txt is in front of this site and adds its own crawler rules at the edge, which decide access for every crawler it names. Change crawler rules in the Cloudflare dashboard (AI Crawl Control, Manage robots.txt), or turn the managed robots.txt off there first.',
        ];
    }
    if ($env['home_path'] !== '') {
        $blockers[] = [
            'code' => 'not_at_root',
            'message' => sprintf('This site lives at %s/, not at the root of its domain. Crawlers read robots.txt only from the root (RFC 9309, section 2.3), so rules served by this WordPress are never read. Set them in the robots.txt at the domain root.', $env['home_path']),
        ];
    }
    return $blockers;
}

/**
 * One row per known crawler: what the policy asks for it and what the robots.txt grants.
 *
 * @param array{groups: array<string, string>, disallow: list<string>} $policy
 * @return list<array{name: string, group: string, wanted: string, robots: string}>
 */
function crawler_verdicts(array $policy, string $robots): array
{
    $groups = parse_robots($robots);
    $rows = [];
    foreach (crawlers() as $crawler) {
        $group = purpose_group($crawler['purpose']);
        $rows[] = [
            'name' => $crawler['token'],
            'group' => $group,
            'wanted' => $policy['groups'][$group],
            'robots' => evaluate($groups, $crawler['token'])['access'],
        ];
    }
    return $rows;
}

/**
 * Warnings a person must hear before the policy goes live.
 *
 * @param array{groups: array<string, string>, disallow: list<string>} $policy
 * @param list<array{name: string, group: string, wanted: string, robots: string}> $verdicts
 * @return list<string>
 */
function policy_warnings(array $policy, array $verdicts): array
{
    $warnings = [];
    if ($policy['groups']['search'] === 'block') {
        $warnings[] = 'Search crawlers (Googlebot, Bingbot, Applebot, DuckDuckBot) are blocked. The site will drop out of Google, Bing and other search results over the following days and weeks. Only do this on a site that must not be found.';
    }
    if ($policy['groups']['ai_search'] === 'block') {
        $warnings[] = 'AI answer crawlers are blocked: ChatGPT search, Claude, Perplexity and similar assistants will stop citing or linking this site.';
    }
    foreach ($verdicts as $row) {
        if ($row['wanted'] === 'allow' && $row['robots'] === 'blocked') {
            $warnings[] = sprintf('%s stays blocked: another rule in robots.txt (from WordPress settings or another plugin) disallows it, and this policy only adds rules.', $row['name']);
        }
    }
    if ((string) get_option('blog_public', '1') === '0') {
        $warnings[] = 'Settings > Reading discourages search engines, so WordPress marks every page noindex whatever robots.txt allows.';
    }
    return $warnings;
}

/**
 * wppilot/bot-access-configure.
 *
 * @param array<string, mixed> $input
 * @return array<string, mixed>|WP_Error
 */
function configure(array $input): array|WP_Error
{
    $groups = $input['groups'] ?? null;
    if ($groups !== null && !is_array($groups)) {
        return new WP_Error('kit_bot_access_bad_input', 'groups must be an object such as {"ai_training": "block"}.', ['status' => 400]);
    }
    foreach (is_array($groups) ? $groups : [] as $group => $choice) {
        if (!in_array($group, POLICY_GROUPS, true) || !in_array($choice, ['allow', 'block'], true)) {
            return new WP_Error('kit_bot_access_bad_input', sprintf('groups takes %s, each "allow" or "block".', implode(', ', POLICY_GROUPS)), ['status' => 400]);
        }
    }
    $disallow = $input['disallow'] ?? null;
    if ($disallow !== null) {
        if (!is_array($disallow) || count($disallow) > MAX_DISALLOW) {
            return new WP_Error('kit_bot_access_bad_input', sprintf('disallow must be a list of at most %d paths.', MAX_DISALLOW), ['status' => 400]);
        }
        foreach ($disallow as $line) {
            $refusal = is_string($line) ? disallow_refusal($line) : 'Each disallow entry must be a path.';
            if ($refusal !== null) {
                return new WP_Error('kit_bot_access_bad_path', $refusal, ['status' => 400]);
            }
        }
    }

    /** @var mixed $before_raw */
    $before_raw = get_option(POLICY_OPTION, null);
    $before = policy();
    $after = normalise_policy([
        'groups' => array_merge($before['groups'], is_array($groups) ? $groups : []),
        'disallow' => $disallow !== null ? array_values($disallow) : $before['disallow'],
    ]);

    $robots = would_serve($after);
    $verdicts = crawler_verdicts($after, $robots);
    $env = environment();
    $blockers = blockers($env);
    $warnings = policy_warnings($after, $verdicts);
    $adds_rules = render_policy($after) !== '';
    if ($env['served_source'] === 'http' && $env['physical_file'] === '' && !str_contains($env['served_content'], rtrim(core_robots()))
        && !cloudflare_managed($env['served_content'])) {
        $warnings[] = 'The robots.txt crawlers receive does not look like the one WordPress builds; a cache, CDN or server rule may serve its own. Check /robots.txt after the change.';
    }
    $view = [
        'policy' => $after,
        'effective' => $blockers === [] || !$adds_rules,
        'blockers' => $blockers,
        'robots_txt' => $robots,
        'crawlers' => $verdicts,
        'warnings' => $warnings,
        'url' => home_url('/robots.txt'),
    ];

    if (($input['dry_run'] ?? false) === true) {
        return ['dry_run' => true, 'changed' => $after !== $before] + $view;
    }
    $confirmed = Runtime\confirm_guard(CONFIGURE_ABILITY, $input);
    if ($confirmed instanceof WP_Error) {
        return $confirmed;
    }
    if ($blockers !== [] && $adds_rules) {
        return new WP_Error(
            'kit_bot_access_not_effective',
            'Nothing was saved: crawlers would never read this policy. ' . implode(' ', array_column($blockers, 'message')),
            ['status' => 409, 'blockers' => $blockers],
        );
    }
    if ($after === $before) {
        return ['dry_run' => false, 'changed' => false, 'change_id' => null] + $view;
    }

    update_option(POLICY_OPTION, $after, false);
    if (policy() !== $after) {
        return new WP_Error('kit_bot_access_not_saved', 'The crawler policy did not save; nothing changed.', ['status' => 500]);
    }
    $public = (string) get_option('blog_public', '1') !== '0';
    // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core's robots.txt filter.
    $served = apply_filters('robots_txt', core_robots(), $public);
    $block = render_policy($after);
    $verified = $block === '' ? !str_contains((string) $served, POLICY_MARKER) : str_contains((string) $served, $block);

    $recorded = Runtime\host()->ledger()->record_items(CONFIGURE_ABILITY, [[
        'input' => array_intersect_key($input, array_flip(['groups', 'disallow'])),
        'before' => ['type' => POLICY_STRATEGY, 'existed' => $before_raw !== null, 'value' => $before_raw],
        'result' => ['policy' => $after],
        'item' => ['option' => POLICY_OPTION],
    ]]);

    return ['dry_run' => false, 'changed' => true, 'verified' => $verified, 'change_id' => $recorded['change_ids'][0] ?? null] + $view;
}

/**
 * Put the policy back as it was before a change, then re-read it.
 *
 * @param array<string, mixed> $payload A ledger rollback payload; the snapshot is under `snapshot`.
 * @return array<string, mixed>|WP_Error
 */
function restore_policy(array $payload): array|WP_Error
{
    $snapshot = is_array($payload['snapshot'] ?? null) ? $payload['snapshot'] : $payload;
    if (($snapshot['type'] ?? '') !== POLICY_STRATEGY || !array_key_exists('existed', $snapshot)) {
        return new WP_Error('kit_rollback_bad_snapshot', 'The change record does not hold the crawler policy.');
    }
    if ($snapshot['existed'] === true) {
        update_option(POLICY_OPTION, $snapshot['value'] ?? null, false);
        $verified = get_option(POLICY_OPTION, null) == ($snapshot['value'] ?? null);
    } else {
        delete_option(POLICY_OPTION);
        $verified = get_option(POLICY_OPTION, null) === null;
    }
    return ['option' => POLICY_OPTION, 'policy' => policy(), 'verified' => $verified];
}
