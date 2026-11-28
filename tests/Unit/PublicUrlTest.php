<?php

// SPDX-FileCopyrightText: 2026 GoBuildWP <dev@gobuildwp.com>
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace WPPilot\Tests\Unit;

use PHPUnit\Framework\TestCase;
use WPPilot_Test_State;

/**
 * Server address override: only the origin of this site's own URLs is swapped.
 */
final class PublicUrlTest extends TestCase
{
    /** @var array<string, mixed> */
    private array $savedOptions = [];

    protected function setUp(): void
    {
        $this->savedOptions = WPPilot_Test_State::$options;
        WPPilot_Test_State::$options['home'] = 'https://example.test';
        WPPilot_Test_State::$options['siteurl'] = 'https://example.test/wp';
        unset(WPPilot_Test_State::$options[WPPILOT_PUBLIC_URL_OPTION]);
    }

    protected function tearDown(): void
    {
        WPPilot_Test_State::$options = $this->savedOptions;
    }

    public function test_normalize_keeps_only_scheme_host_and_port(): void
    {
        self::assertSame('https://proxy.example.com', wppilot_public_url_normalize(' HTTPS://Proxy.Example.com/some/path?x=1 '));
        self::assertSame('http://10.0.0.5:8080', wppilot_public_url_normalize('http://10.0.0.5:8080/'));
        self::assertSame('', wppilot_public_url_normalize('ftp://example.com'));
        self::assertSame('', wppilot_public_url_normalize('https://user:pass@example.com'));
        self::assertSame('', wppilot_public_url_normalize('example.com'));
        self::assertSame('', wppilot_public_url_normalize(''));
    }

    public function test_no_override_leaves_urls_unchanged(): void
    {
        $url = 'https://example.test/wp-json/mcp/wppilot';
        self::assertSame($url, wppilot_public_url($url));
    }

    public function test_override_swaps_the_origin_of_own_urls_only(): void
    {
        WPPilot_Test_State::$options[WPPILOT_PUBLIC_URL_OPTION] = 'https://tunnel.example.com';

        self::assertSame(
            'https://tunnel.example.com/wp-json/mcp/wppilot',
            wppilot_public_url('https://example.test/wp-json/mcp/wppilot'),
        );
        self::assertSame(
            'https://tunnel.example.com/wp/wp-admin/admin.php?page=wppilot-device',
            wppilot_public_url('https://example.test/wp/wp-admin/admin.php?page=wppilot-device'),
        );
        self::assertSame('https://tunnel.example.com', wppilot_public_url('https://example.test'));
        self::assertSame('https://other.example.org/x', wppilot_public_url('https://other.example.org/x'));
    }

    public function test_settings_save_stores_the_origin_or_clears_it(): void
    {
        wppilot_public_url_settings_save([WPPILOT_PUBLIC_URL_OPTION => 'https://Tunnel.example.com/ignored']);
        self::assertSame('https://tunnel.example.com', WPPilot_Test_State::$options[WPPILOT_PUBLIC_URL_OPTION] ?? null);

        wppilot_public_url_settings_save([WPPILOT_PUBLIC_URL_OPTION => 'not a url']);
        self::assertArrayNotHasKey(WPPILOT_PUBLIC_URL_OPTION, WPPilot_Test_State::$options);

        // A save from another section (field absent) leaves the value alone.
        WPPilot_Test_State::$options[WPPILOT_PUBLIC_URL_OPTION] = 'https://kept.example.com';
        wppilot_public_url_settings_save([]);
        self::assertSame('https://kept.example.com', WPPilot_Test_State::$options[WPPILOT_PUBLIC_URL_OPTION]);
    }
}
