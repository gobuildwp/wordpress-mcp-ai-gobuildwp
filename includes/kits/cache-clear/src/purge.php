<?php

// SPDX-FileCopyrightText: 2026 GoBuildWP <dev@gobuildwp.com>
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace WPPilot\Kits\CacheClear;

use WP_Error;

if (!defined('ABSPATH')) {
    exit();
}

/**
 * The purge bridge: one entry point map per cache plugin, and an executor that only calls
 * something it can first prove exists.
 *
 * Nothing fires blind: an
 * action is dispatched only when has_action() confirms a listener, a function only when
 * function_exists() agrees, a static call only when the class and method both exist. A wrong
 * guess is inert and reported as "no purge entry point", never a fatal and never a false claim.
 *
 * LiteSpeed Cache: never its purge-all. `LiteSpeed\Purge::purge_all()` (and the
 * `litespeed_purge_all` action it is hooked to) ends in opcache_reset(), which breaks long
 * requests on LiteSpeed hosts. The map calls purge_all_lscache() (page cache only, LSCWP 7.7+),
 * and Elementor's own clear runs with LiteSpeed's purge-all hook held, because LSCWP's Elementor
 * integration fires `litespeed_purge_all` from `elementor/core/files/clear_cache`
 * (thirdparty/elementor.cls.php, read 2026-11-27).
 */

/** LiteSpeed Cache's purge-all callback, as its api.cls.php and core.cls.php hook it. */
const LSCWP_PURGE_ALL = 'LiteSpeed\\Purge::purge_all';

/** The action LiteSpeed Cache's integrations purge everything through. */
const LSCWP_PURGE_ALL_ACTION = 'litespeed_purge_all';

const ELEMENTOR_LAYER = 'elementor_css';

/**
 * Purge entry points per driver and scope.
 *
 * Each scope holds an ordered list of candidates; the first one that resolves wins. `args` is a
 * token list: 'url', 'url_list' and 'post' are filled in from the request, anything else is
 * passed as is. Entry kinds: `action`, `function`, `static` (Class::method), `instance`
 * (Class::factory()->method) and `chain` (an accessor chain).
 *
 * @return array<string, array<string, list<array<string, mixed>>>>
 */
function purge_map(): array
{
    return [
        'litespeed' => [
            // Not the litespeed_purge_all action: that runs Purge::purge_all(),
            // which ends in opcache_reset() and breaks long requests (128 MB
            // sites OOM while OPcache recompiles). purge_all_lscache() clears
            // the page cache only; it exists from LSCWP 7.7, and older
            // versions report no purge entry point.
            'all' => [['static' => ['LiteSpeed\Purge', 'purge_all_lscache'], 'args' => ['agent request']]],
            'url' => [['action' => 'litespeed_purge_url', 'args' => ['url']]],
            'post' => [['action' => 'litespeed_purge_post', 'args' => ['post']]],
        ],
        'wp_rocket' => [
            'all' => [['function' => 'rocket_clean_domain', 'args' => []]],
            'url' => [['function' => 'rocket_clean_files', 'args' => ['url_list']]],
            'post' => [['function' => 'rocket_clean_post', 'args' => ['post']]],
        ],
        'wp_fastest_cache' => [
            'all' => [['action' => 'wpfc_clear_all_cache', 'args' => [true]]],
            'url' => [['action' => 'wpfc_delete_cache_by_url', 'args' => ['url', true]]],
            'post' => [['action' => 'wpfc_delete_cache_by_post_id', 'args' => ['post']]],
        ],
        'sg_optimizer' => [
            'all' => [['function' => 'sg_cachepress_purge_cache', 'args' => []]],
            'url' => [['function' => 'sg_cachepress_purge_cache', 'args' => ['url']]],
            'post' => [],
        ],
        // WP-Optimize's whole-cache purge is an instance method reached through
        // its own singleton; only its targeted deletes are static.
        'wp_optimize' => [
            'all' => [['instance' => ['WPO_Page_Cache', 'instance', 'purge'], 'args' => []]],
            'url' => [['static' => ['WPO_Page_Cache', 'delete_cache_by_url'], 'args' => ['url', true]]],
            'post' => [['static' => ['WPO_Page_Cache', 'delete_single_post_cache'], 'args' => ['post']]],
        ],
        'w3tc' => [
            'all' => [['function' => 'w3tc_flush_all', 'args' => []]],
            'url' => [['function' => 'w3tc_flush_url', 'args' => ['url']]],
            'post' => [['function' => 'w3tc_flush_post', 'args' => ['post']]],
        ],
        // Autoptimize caches concatenated CSS/JS bundles, not pages. There is
        // no per-URL entry: the bundle is shared, so a targeted purge is not a
        // thing it can express.
        'autoptimize' => [
            'all' => [['static' => ['autoptimizeCache', 'clearall'], 'args' => []]],
            'url' => [],
            'post' => [],
        ],
        // SpeedyCache's only public purge is its Delete class; the plugin's own
        // admin handler is a nonce-checked POST route and cannot be called from
        // here. `url` takes a list.
        'speedycache' => [
            'all' => [['static' => ['SpeedyCache\Delete', 'all_cache'], 'args' => []]],
            'url' => [['static' => ['SpeedyCache\Delete', 'url'], 'args' => ['url_list']]],
            'post' => [['static' => ['SpeedyCache\Delete', 'cache'], 'args' => ['post']]],
        ],
        'breeze' => [
            'all' => [['action' => 'breeze_clear_all_cache', 'args' => []]],
            'url' => [],
            'post' => [],
        ],
        'cache_enabler' => [
            'all' => [['static' => ['Cache_Enabler', 'clear_complete_cache'], 'args' => []]],
            'url' => [['static' => ['Cache_Enabler', 'clear_page_cache_by_url'], 'args' => ['url']]],
            'post' => [['static' => ['Cache_Enabler', 'clear_page_cache_by_post_id'], 'args' => ['post']]],
        ],
        // Perfmatters disables and defers assets; it holds no cache of its own,
        // so there is deliberately nothing to purge.
        'perfmatters' => ['all' => [], 'url' => [], 'post' => []],
        // FlyingPress documents its purge API on the class `FlyingPress\Purge`:
        // purge_everything(), purge_pages() and purge_urls(array $urls), which
        // takes a list of absolute URLs — there is no single-URL method.
        // Source: https://docs.flyingpress.com/en/articles/11406092-programmatically-purge-and-preload-cache
        // (read 2026-09-30). Earlier releases mapped `FlyingPress\Purger`,
        // a name that appears nowhere in those docs, so on a real install
        // the bridge found no class and reported "no purge entry point" for a
        // plugin that has one. The old name stays as a trailing candidate in
        // case some FlyingPress version shipped it; the bridge dispatches it
        // only when the class and method both exist, so it is inert otherwise.
        'flyingpress' => [
            'all' => [
                ['static' => ['FlyingPress\Purge', 'purge_everything'], 'args' => []],
                ['static' => ['FlyingPress\Purger', 'purge_everything'], 'args' => []],
            ],
            'url' => [
                ['static' => ['FlyingPress\Purge', 'purge_urls'], 'args' => ['url_list']],
                ['static' => ['FlyingPress\Purger', 'purge_url'], 'args' => ['url']],
            ],
            'post' => [],
        ],
        'wp_super_cache' => [
            'all' => [['function' => 'wp_cache_clear_cache', 'args' => []]],
            'url' => [['function' => 'wpsc_delete_url_cache', 'args' => ['url']]],
            'post' => [['function' => 'wpsc_delete_post_cache', 'args' => ['post']]],
        ],
        'redis_cache' => [
            'all' => [['function' => 'wp_cache_flush', 'args' => []]],
            'url' => [],
            'post' => [],
        ],
        'docket_cache' => [
            'all' => [['function' => 'wp_cache_flush', 'args' => []]],
            'url' => [],
            'post' => [],
        ],
        'sqlite_object_cache' => [
            'all' => [['function' => 'wp_cache_flush', 'args' => []]],
            'url' => [],
            'post' => [],
        ],
        'jetpack_boost' => [
            'all' => [['action' => 'jetpack_boost_clear_page_cache', 'args' => []]],
            'url' => [],
            'post' => [],
        ],
        // Aruba HiSpeed exposes only AJAX and admin-bar handlers, all of which
        // read request state and check nonces. There is nothing here that can
        // be called programmatically, so it is left with no entry point rather
        // than a guess — check-setup reports that honestly.
        'aruba_hispeed' => ['all' => [], 'url' => [], 'post' => []],
        // nitropack_purge( $url, $tag, $reason ) with everything optional. The
        // two names guessed before it existed on no install.
        'nitropack' => [
            'all' => [['function' => 'nitropack_purge', 'args' => []]],
            'url' => [['function' => 'nitropack_purge', 'args' => ['url']]],
            'post' => [],
        ],
        // `wphb_clear_page_cache` is an event Hummingbird FIRES, not a hook it
        // listens on, so has_action() rightly found nothing and the layer
        // reported no purge at all. Its actual purge is a method on the
        // page-cache module, reached through the plugin's own accessor.
        'hummingbird' => [
            'all' => [[
                'chain' => [
                    ['static', 'Hummingbird\Core\Utils', 'get_module', ['page_cache']],
                    ['method', 'clear_cache'],
                ],
                'args' => [],
            ]],
            'url' => [],
            'post' => [],
        ],
        // 10Web Booster's clear_cache is an instance method with no public
        // accessor to reach it through, and its optimisation lives in its own
        // cloud regardless. No entry point rather than a guess.
        'tenweb_booster' => ['all' => [], 'url' => [], 'post' => []],
        // powered_cache_flush is a namespaced function, not an action. Mapped
        // as a hook it found no listener; mapped by its bare name it did not
        // exist either. Both readings reported "no purge available" on a plugin
        // that has one, which is what installing it revealed.
        'powered_cache' => [
            'all' => [['function' => 'PoweredCache\Utils\powered_cache_flush', 'args' => []]],
            'url' => [],
            'post' => [],
        ],
        // Both editions share the same cache class; the hook guessed earlier
        // exists in neither.
        'swift_performance' => [
            'all' => [['static' => ['Swift_Performance_Cache', 'clear_all_cache'], 'args' => []]],
            'url' => [],
            'post' => [],
        ],
        'swift_performance_lite' => [
            'all' => [['static' => ['Swift_Performance_Cache', 'clear_all_cache'], 'args' => []]],
            'url' => [],
            'post' => [],
        ],
        // The hook takes a reason string and fatals without one.
        'cloudflare_page_cache' => [
            'all' => [['action' => 'swcfpc_purge_cache', 'args' => ['agent request']]],
            'url' => [],
            'post' => [],
        ],
        // Without Pro, the persistent object cache in use is one layer, whatever plugin runs it.
        'object_cache' => [
            'all' => [['function' => 'wp_cache_flush', 'args' => []]],
            'url' => [],
            'post' => [],
        ],
    ];
}

/**
 * Display names, and how to tell a layer is installed when its purge entry point cannot be
 * found (an LSCWP older than 7.7 has no purge_all_lscache(), but it is still a layer the
 * caller should hear about).
 *
 * @return array<string, array{label: string, constant?: string, class?: string}>
 */
function layer_labels(): array
{
    return [
        'litespeed' => ['label' => 'LiteSpeed Cache', 'constant' => 'LSCWP_V'],
        'wp_rocket' => ['label' => 'WP Rocket', 'constant' => 'WP_ROCKET_VERSION'],
        'wp_fastest_cache' => ['label' => 'WP Fastest Cache', 'class' => 'WpFastestCache'],
        'sg_optimizer' => ['label' => 'SiteGround Speed Optimizer'],
        'wp_optimize' => ['label' => 'WP-Optimize', 'class' => 'WPO_Page_Cache'],
        'w3tc' => ['label' => 'W3 Total Cache', 'constant' => 'W3TC'],
        'autoptimize' => ['label' => 'Autoptimize', 'class' => 'autoptimizeCache'],
        'speedycache' => ['label' => 'SpeedyCache'],
        'breeze' => ['label' => 'Breeze'],
        'cache_enabler' => ['label' => 'Cache Enabler', 'class' => 'Cache_Enabler'],
        'flyingpress' => ['label' => 'FlyingPress'],
        'wp_super_cache' => ['label' => 'WP Super Cache'],
        'jetpack_boost' => ['label' => 'Jetpack Boost'],
        'nitropack' => ['label' => 'NitroPack'],
        'hummingbird' => ['label' => 'Hummingbird'],
        'powered_cache' => ['label' => 'Powered Cache'],
        'swift_performance' => ['label' => 'Swift Performance', 'class' => 'Swift_Performance_Cache'],
        'cloudflare_page_cache' => ['label' => 'Super Page Cache'],
    ];
}

/**
 * Substitute the argument tokens for this request.
 *
 * @param list<mixed> $tokens
 * @return list<mixed>
 */
function purge_args(array $tokens, string $url, int $post_id): array
{
    $args = [];
    /** @var mixed $token */
    foreach ($tokens as $token) {
        $args[] = match ($token) {
            'url' => $url,
            // WP Rocket's rocket_clean_files() and others take a list of URLs.
            'url_list' => [$url],
            'post' => $post_id,
            default => $token,
        };
    }
    return $args;
}

/**
 * Walk an accessor chain to the object holding the final method, without calling it.
 *
 * @param list<mixed> $chain
 * @return array{label: string, callable: callable}|null
 */
function walk_chain(array $chain): ?array
{
    /** @var mixed $subject */
    $subject = null;
    $label = '';

    foreach ($chain as $index => $step) {
        if (!is_array($step) || count($step) < 2) {
            return null;
        }
        $kind = (string) $step[0];
        $name = (string) $step[1];
        $last = $index === array_key_last($chain);

        if ($kind === 'static') {
            $method = (string) ($step[2] ?? '');
            /** @var list<mixed> $call_args */
            $call_args = is_array($step[3] ?? null) ? array_values($step[3]) : [];
            if (!class_exists($name) || !method_exists($name, $method)) {
                return null;
            }
            /** @var callable $factory */
            $factory = [$name, $method];
            if ($last) {
                return ['label' => "{$name}::{$method}()", 'callable' => $factory];
            }
            /** @var mixed $subject */
            $subject = $factory(...$call_args);
            $label = "{$name}::{$method}()";
            continue;
        }

        if ($kind === 'function') {
            if (!function_exists($name)) {
                return null;
            }
            if ($last) {
                return ['label' => "{$name}()", 'callable' => $name];
            }
            /** @var mixed $subject */
            $subject = $name();
            $label = "{$name}()";
            continue;
        }

        if ($kind !== 'method' || !is_object($subject) || !method_exists($subject, $name)) {
            return null;
        }
        if ($last) {
            /** @var callable $callable */
            $callable = [$subject, $name];
            return ['label' => "{$label}->{$name}()", 'callable' => $callable];
        }
        /** @var mixed $subject */
        $subject = $subject->{$name}();
        $label .= "->{$name}()";
    }

    return null;
}

/**
 * Whether a candidate entry point can be reached on this install, and the label to report it
 * by. Null when it cannot. Checking never purges anything.
 *
 * @param array<string, mixed> $entry
 */
function entry_available(array $entry): ?string
{
    /** @var mixed $action */
    $action = $entry['action'] ?? null;
    if (is_string($action)) {
        return has_action($action) === false ? null : "do_action({$action})";
    }

    /** @var mixed $function */
    $function = $entry['function'] ?? null;
    if (is_string($function)) {
        return function_exists($function) ? "{$function}()" : null;
    }

    /** @var mixed $static */
    $static = $entry['static'] ?? null;
    if (is_array($static) && count($static) === 2) {
        $class = (string) $static[0];
        $method = (string) $static[1];
        return class_exists($class) && method_exists($class, $method) ? "{$class}::{$method}()" : null;
    }

    /** @var mixed $instance */
    $instance = $entry['instance'] ?? null;
    if (is_array($instance) && count($instance) === 3) {
        $class = (string) $instance[0];
        $factory = (string) $instance[1];
        $method = (string) $instance[2];
        return class_exists($class) && method_exists($class, $factory) && method_exists($class, $method)
            ? "{$class}::{$factory}()->{$method}()"
            : null;
    }

    if (is_array($entry['chain'] ?? null)) {
        $resolved = walk_chain(array_values($entry['chain']));
        return $resolved['label'] ?? null;
    }

    return null;
}

/**
 * Run one candidate entry point, or return null when it is not available here.
 *
 * @param array<string, mixed> $entry
 * @param list<mixed> $args
 */
function run_entry(array $entry, array $args): ?string
{
    $detail = entry_available($entry);
    if ($detail === null) {
        return null;
    }

    /** @var mixed $action */
    $action = $entry['action'] ?? null;
    if (is_string($action)) {
        do_action_ref_array($action, $args);
        return $detail;
    }

    /** @var mixed $function */
    $function = $entry['function'] ?? null;
    if (is_string($function)) {
        $function(...$args);
        return $detail;
    }

    /** @var mixed $static */
    $static = $entry['static'] ?? null;
    if (is_array($static)) {
        /** @var callable $callable */
        $callable = [(string) $static[0], (string) $static[1]];
        $callable(...$args);
        return $detail;
    }

    if (is_array($entry['chain'] ?? null)) {
        $resolved = walk_chain(array_values($entry['chain']));
        if ($resolved === null) {
            return null;
        }
        ($resolved['callable'])(...$args);
        return $detail;
    }

    /** @var list<string> $instance */
    $instance = $entry['instance'];
    /** @var callable $factory */
    $factory = [(string) $instance[0], (string) $instance[1]];
    /** @var mixed $object */
    $object = $factory();
    if (!is_object($object)) {
        return null;
    }
    /** @var callable $callable */
    $callable = [$object, (string) $instance[2]];
    $callable(...$args);
    return $detail;
}

/**
 * The purge scopes this driver can serve on this install.
 *
 * @return array{all: bool, url: bool, post: bool}
 */
function scopes_supported(string $driver): array
{
    $scopes = purge_map()[$driver] ?? [];
    $supported = ['all' => false, 'url' => false, 'post' => false];
    foreach (array_keys($supported) as $scope) {
        foreach ($scopes[$scope] ?? [] as $entry) {
            if (entry_available($entry) !== null) {
                $supported[$scope] = true;
                break;
            }
        }
    }
    return $supported;
}

/**
 * One layer's purge outcome, in the shape every caller reports.
 *
 * @return array{driver: string, label: string, scope: string, purged: bool, detail: string}
 */
function result(string $driver, string $label, string $scope, bool $purged, string $detail): array
{
    return ['driver' => $driver, 'label' => $label, 'scope' => $scope, 'purged' => $purged, 'detail' => $detail];
}

/**
 * Purge one layer at one scope.
 *
 * A targeted scope on a plugin with no targeted entry point widens to a full purge, and says
 * so in `detail`. A layer whose entry point throws is reported as failed; the others still run.
 *
 * @param array{driver: string, label: string} $layer
 * @return array{driver: string, label: string, scope: string, purged: bool, detail: string}
 */
function purge_layer(array $layer, string $scope, string $url, int $post_id): array
{
    $map = purge_map();
    $driver = $layer['driver'];
    $label = $layer['label'];

    if (!array_key_exists($driver, $map)) {
        return result($driver, $label, $scope, false, 'No purge entry point is mapped for this layer.');
    }

    $order = $scope === 'all' ? ['all'] : [$scope, 'all'];
    foreach ($order as $attempt) {
        foreach ($map[$driver][$attempt] ?? [] as $entry) {
            /** @var list<mixed> $tokens */
            $tokens = is_array($entry['args'] ?? null) ? array_values($entry['args']) : [];
            try {
                $detail = run_entry($entry, purge_args($tokens, $url, $post_id));
            } catch (\Throwable $error) {
                return result($driver, $label, $scope, false, 'Its purge entry point threw: ' . $error->getMessage());
            }
            if ($detail === null) {
                continue;
            }
            $widened = $attempt !== $scope
                ? " (no {$scope} entry point on this plugin, so the whole cache was purged)"
                : '';
            return result($driver, $label, $attempt, true, $detail . $widened);
        }
    }

    return result($driver, $label, $scope, false, 'This plugin exposes no purge entry point that is callable on this install.');
}

/**
 * The cache layers found on this site, before Elementor.
 *
 * Without a host that supplies its own detection this is a lean check: a plugin counts when its whole-cache purge entry
 * point is callable (or its marker constant or class is present), and one object-cache layer
 * counts when a persistent object cache is in use. A host can replace the list with its own detection
 * through the `wppilot_kit_cache_purge_layers` filter.
 *
 * @return list<array{driver: string, label: string}>
 */
function detected_layers(): array
{
    $layers = [];
    $map = purge_map();
    foreach (layer_labels() as $driver => $info) {
        $found = false;
        foreach ($map[$driver]['all'] ?? [] as $entry) {
            if (entry_available($entry) !== null) {
                $found = true;
                break;
            }
        }
        if (!$found && isset($info['constant']) && defined($info['constant'])) {
            $found = true;
        }
        if (!$found && isset($info['class']) && class_exists($info['class'])) {
            $found = true;
        }
        if ($found) {
            $layers[] = ['driver' => $driver, 'label' => $info['label']];
        }
    }

    if (function_exists('wp_using_ext_object_cache') && wp_using_ext_object_cache()) {
        $layers[] = ['driver' => 'object_cache', 'label' => 'Object cache'];
    }

    /**
     * Filter the cache layers wppilot/cache-purge clears (Elementor's CSS is added after this).
     *
     * @param list<array{driver: string, label: string}> $layers
     */
    $filtered = apply_filters('wppilot_kit_cache_purge_layers', $layers);
    if (!is_array($filtered)) {
        return $layers;
    }

    $clean = [];
    foreach ($filtered as $layer) {
        if (is_array($layer) && is_string($layer['driver'] ?? null) && is_string($layer['label'] ?? null)) {
            $clean[] = ['driver' => $layer['driver'], 'label' => $layer['label']];
        }
    }
    return $clean;
}

/**
 * Run $work with LiteSpeed Cache's purge-all callback unhooked, then hook it back.
 *
 * @param callable(): void $work
 */
function with_litespeed_purge_all_held(callable $work): void
{
    $priority = has_action(LSCWP_PURGE_ALL_ACTION, LSCWP_PURGE_ALL);
    if ($priority !== false) {
        remove_action(LSCWP_PURGE_ALL_ACTION, LSCWP_PURGE_ALL, (int) $priority);
    }
    try {
        $work();
    } finally {
        if ($priority !== false) {
            add_action(LSCWP_PURGE_ALL_ACTION, LSCWP_PURGE_ALL, (int) $priority);
        }
    }
}

/**
 * Elementor's generated CSS: the whole set for scope "all", one document's file otherwise.
 * Null when Elementor is not active.
 *
 * @return array{driver: string, label: string, scope: string, purged: bool, detail: string}|null
 */
function purge_elementor(string $scope, string $url, int $post_id): ?array
{
    if (!class_exists('\Elementor\Plugin') || !isset(\Elementor\Plugin::$instance)) {
        return null;
    }
    $label = 'Elementor CSS files';

    try {
        if ($scope !== 'all') {
            $id = $post_id > 0 ? $post_id : (function_exists('url_to_postid') ? (int) url_to_postid($url) : 0);
            $class = '\Elementor\Core\Files\CSS\Post';
            if ($id > 0 && class_exists($class) && method_exists($class, 'create')) {
                $file = $class::create($id);
                if (is_object($file) && method_exists($file, 'delete')) {
                    $file->delete();
                    return result(ELEMENTOR_LAYER, $label, $scope, true, "The CSS file for post {$id} was deleted; Elementor rebuilds it on the next view.");
                }
            }
            return result(ELEMENTOR_LAYER, $label, $scope, false, 'No Elementor page was found for this target, so its CSS was left alone.');
        }

        $files = \Elementor\Plugin::$instance->files_manager ?? null;
        if (!is_object($files) || !method_exists($files, 'clear_cache')) {
            return result(ELEMENTOR_LAYER, $label, $scope, false, 'This Elementor version has no files manager to clear.');
        }
        with_litespeed_purge_all_held(static function () use ($files): void {
            $files->clear_cache();
        });
    } catch (\Throwable $error) {
        return result(ELEMENTOR_LAYER, $label, $scope, false, 'Elementor threw while clearing: ' . $error->getMessage());
    }

    return result(ELEMENTOR_LAYER, $label, $scope, true, 'Same as Elementor > Tools > Regenerate CSS & Data: all generated CSS was deleted and is rebuilt on the next view.');
}

/**
 * Purge every detected layer.
 *
 * @return list<array{driver: string, label: string, scope: string, purged: bool, detail: string}>
 */
function purge_all_layers(string $scope, string $url, int $post_id): array
{
    $results = [];
    foreach (detected_layers() as $layer) {
        $results[] = purge_layer($layer, $scope, $url, $post_id);
    }
    return $results;
}

/**
 * The URL to purge for a targeted scope: a post's permalink, or a URL on this site.
 */
function resolve_url(?string $url, ?int $post_id): string|WP_Error
{
    if ($post_id !== null && $post_id > 0) {
        $permalink = get_permalink($post_id);
        if (!is_string($permalink) || $permalink === '') {
            return new WP_Error('cache_no_permalink', "Post {$post_id} has no permalink to purge.", ['status' => 400]);
        }
        return $permalink;
    }

    if ($url === null || trim($url) === '') {
        return new WP_Error('cache_url_required', 'A url or post_id is required for this scope.', ['status' => 400]);
    }

    $clean = esc_url_raw(trim($url));
    if ($clean === '') {
        return new WP_Error('cache_invalid_url', 'The url could not be parsed.', ['status' => 400]);
    }

    // A purge is local. An off-site URL is either a silent no-op or, on drivers that pass it to
    // an edge API, a request aimed at someone else's site.
    $home = wp_parse_url(home_url('/'), PHP_URL_HOST);
    $target = wp_parse_url($clean, PHP_URL_HOST);
    if (is_string($home) && is_string($target) && strtolower($home) !== strtolower($target)) {
        return new WP_Error(
            'cache_foreign_url',
            'The url must belong to this site.',
            ['status' => 400, 'site_host' => $home, 'requested_host' => $target],
        );
    }

    return $clean;
}

/**
 * wppilot/cache-purge.
 *
 * @param array{scope?: string, url?: string, post_id?: int} $args
 * @return array{scope: string, target: string|null, layers_total: int, layers_purged: int, results: list<array<string, mixed>>}|WP_Error
 */
function purge(array $args): array|WP_Error
{
    $scope = $args['scope'] ?? 'all';
    if (!in_array($scope, ['all', 'url', 'post'], true)) {
        return new WP_Error('cache_invalid_scope', 'scope must be one of: all, url, post.', ['status' => 400]);
    }

    $url = '';
    $post_id = 0;
    if ($scope !== 'all') {
        $post_id = $scope === 'post' ? (int) ($args['post_id'] ?? 0) : 0;
        if ($scope === 'post' && $post_id <= 0) {
            return new WP_Error('cache_post_required', 'post_id is required when scope is "post".', ['status' => 400]);
        }
        $resolved = resolve_url($scope === 'url' ? (string) ($args['url'] ?? '') : null, $post_id > 0 ? $post_id : null);
        if ($resolved instanceof WP_Error) {
            return $resolved;
        }
        $url = $resolved;
    }

    // Elementor first, so page caches cleared after it do not keep pages that point at old CSS.
    $results = [];
    $elementor = purge_elementor($scope, $url, $post_id);
    if ($elementor !== null) {
        $results[] = $elementor;
    }
    foreach (purge_all_layers($scope, $url, $post_id) as $layer_result) {
        $results[] = $layer_result;
    }

    if ($results === []) {
        return new WP_Error(
            'cache_not_active',
            'No cache plugin, object cache or Elementor CSS was found on this site, so there was nothing to clear.',
            ['status' => 400],
        );
    }

    $purged = 0;
    foreach ($results as $one) {
        if ($one['purged']) {
            ++$purged;
        }
    }

    return [
        'scope' => $scope,
        'target' => $scope === 'all' ? null : $url,
        'layers_total' => count($results),
        'layers_purged' => $purged,
        'results' => $results,
    ];
}
