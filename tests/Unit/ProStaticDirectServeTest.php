<?php

// SPDX-FileCopyrightText: 2026 GoBuildWP <dev@gobuildwp.com>
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace WPPilot\Tests\Unit;

use PHPUnit\Framework\TestCase;
use WPPilot\Kits\Runtime;
use WPPilot\Kits\Runtime\Hosts\StandaloneHost;
use WPPilot\Kits\StaticExport;
use WPPilot_Test_State;

/**
 * Pro Static Export direct serving (`wppilot-pro/includes/kits/static-export/src/serve.php`).
 */
final class ProStaticDirectServeTest extends TestCase
{
    private string $siteDir = '';

    /** @var array<string, mixed> */
    private array $savedOptions = [];

    private bool $savedLoggedIn = false;

    public static function setUpBeforeClass(): void
    {
        $proStatic = dirname(__DIR__, 3) . '/wppilot-pro/includes/kits/static-export';
        if (!is_file($proStatic . '/src/serve.php')) {
            return;
        }
        require_once dirname(__DIR__, 2) . '/includes/kits/_runtime/runtime.php';
        require_once dirname(__DIR__, 2) . '/includes/kits/_runtime/hosts/standalone.php';
        require_once $proStatic . '/src/rewrite.php';
        require_once $proStatic . '/src/export.php';
        require_once $proStatic . '/src/serve.php';
    }

    protected function setUp(): void
    {
        // Snapshot before the skip: PHPUnit still runs tearDown() after a skip in setUp(), and
        // restoring the unsnapshotted defaults would leave every later test logged out with no options.
        $this->savedOptions = WPPilot_Test_State::$options;
        $this->savedLoggedIn = WPPilot_Test_State::$logged_in;

        if (!function_exists('WPPilot\\Kits\\StaticExport\\resolve_serve_file')) {
            self::markTestSkipped('Pro static-export kit is not present.');
        }

        WPPilot_Test_State::$options = [];
        WPPilot_Test_State::$logged_in = false;
        WPPilot_Test_State::$current_user_id = 0;

        Runtime\host(new StandaloneHost('wppilot', ['safety_profile' => 'production']));

        $this->siteDir = sys_get_temp_dir() . '/wppilot-static-serve-' . bin2hex(random_bytes(4));
        mkdir($this->siteDir . '/about', 0755, true);
        mkdir($this->siteDir . '/page-42', 0755, true);
        file_put_contents($this->siteDir . '/index.html', '<html>home</html>');
        file_put_contents($this->siteDir . '/about/index.html', '<html>about</html>');
        file_put_contents($this->siteDir . '/page-42/index.html', '<html>page42</html>');
    }

    protected function tearDown(): void
    {
        WPPilot_Test_State::$options = $this->savedOptions;
        WPPilot_Test_State::$logged_in = $this->savedLoggedIn;
        $this->removeTree($this->siteDir);
    }

    private function removeTree(string $path): void
    {
        if (!is_dir($path)) {
            return;
        }
        $items = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($path, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST,
        );
        foreach ($items as $item) {
            if ($item->isDir() && !$item->isLink()) {
                @rmdir($item->getPathname());
            } else {
                @unlink($item->getPathname());
            }
        }
        @rmdir($path);
    }

    public function test_opt_in_serving_serves_logged_out_visitors_and_bypasses_dynamic_routes(): void
    {
        // Off by default.
        self::assertNull(StaticExport\resolve_serve_file(['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/'], [], [], $this->siteDir));

        // Opt in.
        WPPilot_Test_State::$options[StaticExport\OPTION_SERVE] = ['enabled' => true, 'export_id' => 'se_test', 'updated_at' => time()];

        $home = StaticExport\resolve_serve_file(['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/'], [], [], $this->siteDir);
        self::assertNotNull($home);
        self::assertStringEndsWith('index.html', str_replace('\\', '/', $home));

        $about = StaticExport\resolve_serve_file(['REQUEST_METHOD' => 'HEAD', 'REQUEST_URI' => '/about/'], [], [], $this->siteDir);
        self::assertNotNull($about);
        self::assertStringEndsWith('about/index.html', str_replace('\\', '/', $about));

        $plain = StaticExport\resolve_serve_file(['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/?page_id=42'], [], ['page_id' => '42'], $this->siteDir);
        self::assertNotNull($plain);
        self::assertStringEndsWith('page-42/index.html', str_replace('\\', '/', $plain));

        // Bypass paths.
        foreach (['/wp-admin/', '/wp-login.php', '/wp-json/wp/v2/posts', '/cart/', '/checkout/', '/my-account/'] as $bypassPath) {
            self::assertNull(
                StaticExport\resolve_serve_file(['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => $bypassPath], [], [], $this->siteDir),
                "Expected {$bypassPath} to bypass static serving.",
            );
        }

        // Bypass cookies.
        self::assertNull(StaticExport\resolve_serve_file(
            ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/'],
            ['wordpress_logged_in_abc123' => 'user'],
            [],
            $this->siteDir,
        ));
        self::assertNull(StaticExport\resolve_serve_file(
            ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/'],
            ['woocommerce_items_in_cart' => '1'],
            [],
            $this->siteDir,
        ));

        // Bypass logged-in user and POST requests.
        WPPilot_Test_State::$logged_in = true;
        self::assertNull(StaticExport\resolve_serve_file(['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/'], [], [], $this->siteDir));
        WPPilot_Test_State::$logged_in = false;
        self::assertNull(StaticExport\resolve_serve_file(['REQUEST_METHOD' => 'POST', 'REQUEST_URI' => '/'], [], [], $this->siteDir));
    }
}
