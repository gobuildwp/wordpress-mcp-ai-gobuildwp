<?php

// SPDX-FileCopyrightText: 2026 GoBuildWP <dev@gobuildwp.com>
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace GoBuildWP\Tests\Unit\Kits\SecurityIntegrity;

require_once __DIR__ . '/harness.php';
require_once dirname(__DIR__, 4) . '/includes/kits/security-integrity/src/quick-check.php';

use GoBuildWP\Kits\SecurityIntegrity as SI;
use GoBuildWP\Kits\SecurityIntegrity\TestNet;
use PHPUnit\Framework\TestCase;

/**
 * The quick checksum check against a throwaway WordPress folder: core and WordPress.org plugins
 * compared with primed or scripted checksums; nothing reaches the network.
 */
final class QuickCheckTest extends TestCase
{
    private Fixture $site;

    protected function setUp(): void
    {
        reset_state();
        $this->site = new Fixture();
    }

    protected function tearDown(): void
    {
        $this->site->remove();
        reset_state();
    }

    public function test_core_reports_modified_and_missing_files_and_skips_wp_config_and_wp_content(): void
    {
        $this->site->put('index.php', '<?php // index');
        $this->site->put('wp-admin/index.php', '<?php // edited');
        $this->site->put('wp-config.php', '<?php // secrets');
        TestNet::$transients[SI\core_transient(SI\wp_version(), 'en_US')] = [
            'index.php' => md5('<?php // index'),
            'wp-admin/index.php' => md5('<?php // original'),
            'wp-includes/gone.php' => md5('gone'),
            'wp-config.php' => md5('never read'),
            'wp-content/plugins/hello.php' => md5('ignored'),
        ];

        $result = SI\quick_check(['scope' => 'core']);

        self::assertTrue($result['complete']);
        self::assertSame('changed', $result['core']['status']);
        self::assertSame(2, $result['core']['checked']);
        self::assertSame(['wp-admin/index.php'], $result['core']['modified']);
        self::assertSame(['wp-includes/gone.php'], $result['core']['missing']);
        self::assertSame([], $result['plugins']);
        self::assertSame([], TestNet::$calls);
    }

    public function test_plugins_compare_wordpress_org_ones_and_mark_the_rest(): void
    {
        $hello = "<?php /* Plugin Name: Hello Dolly */\n";
        $this->site->put('wp-content/plugins/hello-dolly/hello.php', $hello);
        $this->site->put('wp-content/plugins/hello-dolly/readme.txt', 'changed readme');
        $this->site->put('wp-content/plugins/custom/custom.php', '<?php /* Plugin Name: Custom */');
        TestNet::$plugins = [
            'hello-dolly/hello.php' => ['Version' => '1.7.2'],
            'custom/custom.php' => ['Version' => '1.0'],
        ];
        TestNet::$site_transients['update_plugins'] = (object) [
            'no_update' => ['hello-dolly/hello.php' => (object) ['id' => 'w.org/plugins/hello-dolly']],
        ];
        TestNet::$responses[] = TestNet::json(['files' => [
            'hello.php' => ['sha256' => hash('sha256', $hello)],
            'readme.txt' => ['sha256' => hash('sha256', 'original readme')],
            'gone.php' => ['sha256' => hash('sha256', 'gone')],
        ]]);

        $result = SI\quick_check(['scope' => 'plugins']);

        self::assertNull($result['core']);
        $by_slug = array_column($result['plugins'], null, 'slug');
        self::assertSame('not_wporg', $by_slug['custom']['status']);
        self::assertSame('changed', $by_slug['hello-dolly']['status']);
        self::assertSame(['readme.txt'], $by_slug['hello-dolly']['modified']);
        self::assertSame(['gone.php'], $by_slug['hello-dolly']['missing']);
        self::assertSame(1, $by_slug['hello-dolly']['missing_count']);
        self::assertCount(1, TestNet::$calls);

        $one = SI\quick_check(['scope' => 'plugins', 'plugin' => 'custom']);
        self::assertSame(['custom'], array_column($one['plugins'], 'slug'));
    }
}
