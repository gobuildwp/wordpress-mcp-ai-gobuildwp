<?php

// SPDX-FileCopyrightText: 2026 GoBuildWP <dev@gobuildwp.com>
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

/**
 * The cache-clear kit: hook doubles live in the kit's namespace (the shared bootstrap has no
 * has_action/remove_action); the cache plugins' own functions are global, as they are on a site.
 */

namespace WPPilot\Kits\CacheClear {
    final class TestHooks
    {
        /** @var array<string, array<string, int>> hook => callback name => priority */
        public static array $actions = [];

        /** @var list<string> */
        public static array $log = [];

        public static function reset(): void
        {
            self::$actions = [];
            self::$log = [];
        }
    }

    function has_action(string $hook, mixed $callback = false): bool|int
    {
        if ($callback === false) {
            return isset(TestHooks::$actions[$hook]) && TestHooks::$actions[$hook] !== [];
        }
        return TestHooks::$actions[$hook][(string) $callback] ?? false;
    }

    function remove_action(string $hook, mixed $callback, int $priority = 10): bool
    {
        TestHooks::$log[] = "remove {$hook} {$priority}";
        unset(TestHooks::$actions[$hook][(string) $callback]);
        return true;
    }

    function add_action(string $hook, mixed $callback, int $priority = 10, int $accepted_args = 1): bool
    {
        TestHooks::$log[] = "add {$hook} {$priority}";
        TestHooks::$actions[$hook][(string) $callback] = $priority;
        return true;
    }

    function do_action_ref_array(string $hook, array $args): void
    {
        TestHooks::$log[] = "do {$hook}";
    }

    function get_permalink(int $post_id): string|false
    {
        return $post_id === 7 ? 'https://example.test/hello/' : false;
    }
}

namespace {
    if (!function_exists('wp_cache_clear_cache')) {
        function wp_cache_clear_cache(): void
        {
            \WPPilot\Kits\CacheClear\TestHooks::$log[] = 'wp_cache_clear_cache';
        }
    }
    if (!function_exists('wpsc_delete_post_cache')) {
        function wpsc_delete_post_cache(int $post_id): void
        {
            \WPPilot\Kits\CacheClear\TestHooks::$log[] = "wpsc_delete_post_cache {$post_id}";
        }
    }
    if (!defined('ABSPATH')) {
        define('ABSPATH', __DIR__ . '/');
    }
    require_once dirname(__DIR__, 4) . '/includes/kits/cache-clear/src/purge.php';
}

namespace WPPilot\Tests\Unit\Kits\CacheClear {
    use PHPUnit\Framework\TestCase;
    use WP_Error;
    use WPPilot\Kits\CacheClear\TestHooks;

    use function WPPilot\Kits\CacheClear\purge;
    use function WPPilot\Kits\CacheClear\purge_map;
    use function WPPilot\Kits\CacheClear\with_litespeed_purge_all_held;

    final class CacheClearTest extends TestCase
    {
        protected function setUp(): void
        {
            TestHooks::reset();
            unset($GLOBALS['wp_filter']['wppilot_kit_cache_purge_layers']);
        }

        protected function tearDown(): void
        {
            unset($GLOBALS['wp_filter']['wppilot_kit_cache_purge_layers']);
        }

        public function test_the_map_never_reaches_litespeed_purge_all(): void
        {
            $flat = json_encode(purge_map(), JSON_THROW_ON_ERROR);

            self::assertStringNotContainsString('"litespeed_purge_all"', $flat);
            self::assertStringNotContainsString('"purge_all"', $flat);
            self::assertStringContainsString('purge_all_lscache', $flat);
        }

        public function test_wp_super_cache_is_detected_and_cleared_for_one_post(): void
        {
            $out = purge(['scope' => 'post', 'post_id' => 7]);

            self::assertIsArray($out);
            self::assertSame('https://example.test/hello/', $out['target']);
            $drivers = array_column($out['results'], 'driver');
            self::assertContains('wp_super_cache', $drivers);
            self::assertContains('wpsc_delete_post_cache 7', TestHooks::$log);
            self::assertNotContains('wp_cache_clear_cache', TestHooks::$log);
        }

        public function test_a_url_on_a_plugin_without_a_url_entry_widens_to_all(): void
        {
            // wpsc_delete_url_cache is not defined here, so the url scope falls back to clearing it all.
            $out = purge(['scope' => 'url', 'url' => 'https://example.test/about/']);

            self::assertIsArray($out);
            $row = array_values(array_filter($out['results'], static fn(array $r): bool => $r['driver'] === 'wp_super_cache'))[0];
            self::assertTrue($row['purged']);
            self::assertSame('all', $row['scope']);
            self::assertStringContainsString('whole cache was purged', $row['detail']);
            self::assertContains('wp_cache_clear_cache', TestHooks::$log);
        }

        public function test_an_off_site_url_is_refused(): void
        {
            $out = purge(['scope' => 'url', 'url' => 'https://elsewhere.example/']);

            self::assertInstanceOf(WP_Error::class, $out);
            self::assertSame('cache_foreign_url', $out->get_error_code());
        }

        public function test_a_host_list_replaces_the_lean_detection(): void
        {
            add_filter('wppilot_kit_cache_purge_layers', static fn(): array => [['driver' => 'unknown_cache', 'label' => 'Unknown']]);

            $out = purge([]);

            self::assertIsArray($out);
            self::assertSame(['unknown_cache'], array_column($out['results'], 'driver'));
            self::assertFalse($out['results'][0]['purged']);
            self::assertSame(0, $out['layers_purged']);
        }

        public function test_nothing_found_is_an_error(): void
        {
            add_filter('wppilot_kit_cache_purge_layers', static fn(): array => []);

            $out = purge([]);

            self::assertInstanceOf(WP_Error::class, $out);
            self::assertSame('cache_not_active', $out->get_error_code());
        }

        public function test_litespeed_purge_all_is_held_during_work_and_hooked_back(): void
        {
            TestHooks::$actions['litespeed_purge_all']['LiteSpeed\Purge::purge_all'] = 10;
            $during = null;

            with_litespeed_purge_all_held(static function () use (&$during): void {
                $during = \WPPilot\Kits\CacheClear\has_action('litespeed_purge_all', 'LiteSpeed\Purge::purge_all');
            });

            self::assertFalse($during);
            self::assertSame(10, TestHooks::$actions['litespeed_purge_all']['LiteSpeed\Purge::purge_all']);
            self::assertSame(['remove litespeed_purge_all 10', 'add litespeed_purge_all 10'], TestHooks::$log);
        }

        public function test_the_hold_hooks_back_even_when_the_work_throws(): void
        {
            TestHooks::$actions['litespeed_purge_all']['LiteSpeed\Purge::purge_all'] = 5;

            try {
                with_litespeed_purge_all_held(static function (): void {
                    throw new \RuntimeException('boom');
                });
                self::fail('expected the exception to pass through');
            } catch (\RuntimeException) {
            }

            self::assertSame(5, TestHooks::$actions['litespeed_purge_all']['LiteSpeed\Purge::purge_all']);
        }

        public function test_without_litespeed_the_hold_touches_nothing(): void
        {
            $ran = false;
            with_litespeed_purge_all_held(static function () use (&$ran): void {
                $ran = true;
            });

            self::assertTrue($ran);
            self::assertSame([], TestHooks::$log);
        }
    }
}
