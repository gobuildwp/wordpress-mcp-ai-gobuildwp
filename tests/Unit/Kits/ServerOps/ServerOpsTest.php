<?php

// SPDX-FileCopyrightText: 2026 GoBuildWP <dev@gobuildwp.com>
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace WPPilot\Tests\Unit\Kits\ServerOps;

use PHPUnit\Framework\TestCase;
use WP_Error;
use WPPilot\Kits\Runtime;
use WPPilot\Kits\Runtime\Hosts\StandaloneHost;
use WPPilot\Kits\ServerOps;

require_once dirname(__DIR__, 4) . '/includes/kits/_runtime/runtime.php';
require_once dirname(__DIR__, 4) . '/includes/kits/_runtime/hosts/standalone.php';
require_once dirname(__DIR__, 1) . '/doubles/runtime-abilities.php';

/**
 * Free kit `server-ops`: access log search, Linux-only process inspection & kill guards,
 * and toggleable site hardening with ledger undo.
 */
final class ServerOpsTest extends TestCase
{
    private string $tmpDir = '';

    /** @var array<string, mixed> */
    private array $savedServer = [];

    /** @var array<string, mixed> */
    private array $savedGet = [];

    public static function setUpBeforeClass(): void
    {
        require_once dirname(__DIR__, 4) . '/includes/kits/server-ops/src/logs.php';
        require_once dirname(__DIR__, 4) . '/includes/kits/server-ops/src/processes.php';
        require_once dirname(__DIR__, 4) . '/includes/kits/server-ops/src/harden.php';
    }

    protected function setUp(): void
    {
        delete_option(ServerOps\HARDEN_OPTION);
        $this->savedServer = $_SERVER;
        $this->savedGet = $_GET;
        $this->tmpDir = sys_get_temp_dir() . '/kit-server-ops-' . bin2hex(random_bytes(4));
        mkdir($this->tmpDir . '/logs', 0755, true);
        mkdir($this->tmpDir . '/outside', 0755, true);
        mkdir($this->tmpDir . '/proc', 0755, true);

        Runtime\host(new StandaloneHost('kit-test', ['safety_profile' => 'developer']));
        \WPPilot\Tests\Unit\Kits\RuntimeAbilities::add('wppilot/kill-process', [
            'annotations' => ['destructive' => true],
            'safety' => ['min_profile' => 'developer'],
        ]);
    }

    protected function tearDown(): void
    {
        delete_option(ServerOps\HARDEN_OPTION);
        $_SERVER = $this->savedServer;
        $_GET = $this->savedGet;
        remove_all_filters('wppilot_kit_server_ops_log_paths');
        remove_all_filters('wppilot_kit_server_ops_processes_enabled');
        $this->removeTree($this->tmpDir);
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

    public function test_search_access_log_filters_plain_and_gz_and_strips_query_strings_by_default(): void
    {
        $logDir = $this->tmpDir . '/logs';
        $plain = implode("\n", [
            '203.0.113.10 - - [08/Dec/2026:10:00:00 +0000] "GET /wp-login.php?secret=tok123 HTTP/1.1" 200 512',
            '198.51.100.7 - - [08/Dec/2026:10:05:00 +0000] "POST /xmlrpc.php HTTP/1.1" 403 128',
        ]) . "\n";
        file_put_contents($logDir . '/access.log', $plain);
        file_put_contents($this->tmpDir . '/outside/secret.log', "203.0.113.10 - - [08/Dec/2026:10:00:00 +0000] \"GET /etc/passwd HTTP/1.1\" 200 1\n");

        if (function_exists('gzopen')) {
            $gz = gzopen($logDir . '/access.log.1.gz', 'wb');
            self::assertNotFalse($gz);
            gzwrite($gz, '203.0.113.10 - - [08/Dec/2026:11:00:00 +0000] "GET /admin-ajax.php?nonce=abc HTTP/1.1" 500 99' . "\n");
            gzclose($gz);
        }

        add_filter('wppilot_kit_server_ops_log_paths', static fn(): array => [$logDir]);

        // Default strips query strings so secret=tok123 and nonce=abc are not exposed.
        $res = ServerOps\search_access_log(['ip' => '203.0.113.10']);
        self::assertIsArray($res);
        self::assertTrue($res['query_strings_stripped']);
        self::assertGreaterThanOrEqual(1, $res['match_count']);
        foreach ($res['matches'] as $match) {
            self::assertStringNotContainsString('secret=tok123', $match['line']);
            self::assertStringNotContainsString('nonce=abc', $match['line']);
        }

        // Explicit include_query_string=true preserves query string.
        $withQuery = ServerOps\search_access_log(['ip' => '203.0.113.10', 'method' => 'GET', 'status' => 200, 'include_query_string' => true]);
        self::assertSame(1, $withQuery['match_count']);
        self::assertStringContainsString('secret=tok123', $withQuery['matches'][0]['line']);

        // 4xx status class filter and time window.
        $status4xx = ServerOps\search_access_log(['status' => '4xx', 'since' => '2026-12-08T10:04:00Z', 'until' => '2026-12-08T10:06:00Z']);
        self::assertSame(1, $status4xx['match_count']);
        self::assertSame('/xmlrpc.php', $status4xx['matches'][0]['path']);

        // Refuses files outside candidate directories.
        $outside = ServerOps\search_access_log(['file' => $this->tmpDir . '/outside/secret.log']);
        self::assertInstanceOf(WP_Error::class, $outside);
        self::assertSame('kit_server_ops_log_outside_candidates', $outside->get_error_code());
    }

    public function test_processes_disabled_by_default_and_flags_suspicious_within_uid(): void
    {
        self::assertFalse(ServerOps\processes_enabled());

        $procDir = $this->tmpDir . '/proc';
        $myUid = 1001;

        // Suspicious process owned by site UID.
        mkdir($procDir . '/2001');
        file_put_contents($procDir . '/2001/status', "Name:\txmrig\nUid:\t1001\t1001\t1001\t1001\n");
        file_put_contents($procDir . '/2001/comm', "xmrig\n");
        file_put_contents($procDir . '/2001/cmdline', "/tmp/xmrig\0--donate-level=1\0");
        file_put_contents($procDir . '/2001/stat', "2001 (xmrig) S 1 2001 2001 0 -1\n");

        // Protected nginx process owned by same UID.
        mkdir($procDir . '/2002');
        file_put_contents($procDir . '/2002/status', "Name:\tnginx\nUid:\t1001\t1001\t1001\t1001\n");
        file_put_contents($procDir . '/2002/comm', "nginx\n");
        file_put_contents($procDir . '/2002/cmdline', "nginx: worker process\0");
        file_put_contents($procDir . '/2002/stat', "2002 (nginx) S 1 2002 2002 0 -1\n");

        // Process owned by another UID must be ignored.
        mkdir($procDir . '/2003');
        file_put_contents($procDir . '/2003/status', "Name:\tbash\nUid:\t0\t0\t0\t0\n");
        file_put_contents($procDir . '/2003/comm', "bash\n");
        file_put_contents($procDir . '/2003/cmdline', "/bin/bash\0");

        $list = ServerOps\list_processes([], $myUid, $procDir);
        self::assertIsArray($list);
        self::assertSame(2, $list['count']);
        self::assertSame(1, $list['suspicious_count']);
        self::assertSame(2001, $list['processes'][0]['pid']);
        self::assertTrue($list['processes'][0]['suspicious']);
        self::assertTrue($list['processes'][1]['protected']);
    }

    public function test_kill_process_refuses_protected_daemons_uid_mismatch_and_unconfirmed_calls(): void
    {
        $procDir = $this->tmpDir . '/proc';
        $myUid = 1001;

        foreach ([
            3001 => ['apache2', '/usr/sbin/apache2 -k start', 1001],
            3002 => ['httpd', '/usr/sbin/httpd', 1001],
            3003 => ['nginx', 'nginx: worker process', 1001],
            3004 => ['litespeed', 'litespeed (lshttpd - main)', 1001],
            3005 => ['lshttpd', 'lshttpd', 1001],
            3006 => ['openlitespeed', 'openlitespeed', 1001],
            3007 => ['caddy', 'caddy run', 1001],
            3008 => ['php-fpm8.3', 'php-fpm: pool www', 1001],
            3009 => ['mysqld', '/usr/sbin/mysqld', 1001],
            3010 => ['mariadbd', '/usr/sbin/mariadbd', 1001],
            3011 => ['postgres', 'postgres: writer', 1001],
            3012 => ['xmrig', '/tmp/xmrig', 1001],
            3013 => ['xmrig', '/tmp/xmrig', 9999],
        ] as $pid => [$comm, $cmd, $uid]) {
            mkdir($procDir . '/' . $pid);
            file_put_contents($procDir . '/' . $pid . '/status', "Name:\t{$comm}\nUid:\t{$uid}\t{$uid}\t{$uid}\t{$uid}\n");
            file_put_contents($procDir . '/' . $pid . '/comm', $comm . "\n");
            file_put_contents($procDir . '/' . $pid . '/cmdline', $cmd . "\0");
        }

        // Requires confirm=true on standalone host.
        $noConfirm = ServerOps\kill_process(['pid' => 3012], $myUid, $procDir, static fn(): bool => true);
        self::assertInstanceOf(WP_Error::class, $noConfirm);

        // Protected processes must all be refused.
        for ($pid = 3001; $pid <= 3011; $pid++) {
            $err = ServerOps\kill_process(['pid' => $pid, 'confirm' => true], $myUid, $procDir, static fn(): bool => true);
            self::assertInstanceOf(WP_Error::class, $err, "PID {$pid} must be protected");
            self::assertSame('kit_server_ops_protected_process', $err->get_error_code());
        }

        // UID mismatch must be refused.
        $uidErr = ServerOps\kill_process(['pid' => 3013, 'confirm' => true], $myUid, $procDir, static fn(): bool => true);
        self::assertInstanceOf(WP_Error::class, $uidErr);
        self::assertSame('kit_server_ops_uid_mismatch', $uidErr->get_error_code());

        // Non-protected process owned by site UID succeeds.
        $killed = [];
        $ok = ServerOps\kill_process(
            ['pid' => 3012, 'signal' => 'KILL', 'confirm' => true],
            $myUid,
            $procDir,
            static function (int $pid, int $sig) use (&$killed): bool {
                $killed[] = [$pid, $sig];
                return true;
            },
        );
        self::assertIsArray($ok);
        self::assertTrue($ok['signaled']);
        self::assertSame([[3012, defined('SIGKILL') ? (int) SIGKILL : 9]], $killed);
    }

    public function test_harden_site_toggles_version_masking_enumeration_and_ledger_undo(): void
    {
        $ledger = Runtime\host()->ledger();
        ServerOps\register_hardening_ledger($ledger);

        $initial = ServerOps\harden_site(['action' => 'status']);
        self::assertFalse($initial['settings']['disable_xmlrpc']);
        self::assertFalse($initial['settings']['hide_wp_version']);
        self::assertFalse($initial['settings']['block_user_enumeration']);

        $updated = ServerOps\harden_site([
            'disable_xmlrpc' => true,
            'hide_wp_version' => true,
            'block_user_enumeration' => true,
        ]);
        self::assertTrue($updated['changed']);
        self::assertTrue($updated['settings']['version_token_set']);

        // Asset version query param hides real WP version while keeping a deterministic token.
        $masked = ServerOps\filter_asset_version_src('https://example.test/style.css?ver=7.0', '7.0');
        self::assertStringNotContainsString('ver=7.0', $masked);
        self::assertStringContainsString('ver=', $masked);

        // User enumeration checks.
        self::assertTrue(ServerOps\is_author_enum_request(false, ['author' => '1']));
        self::assertFalse(ServerOps\is_author_enum_request(true, ['author' => '1']));
        $restRequest = new class {
            public function get_route(): string
            {
                return '/wp/v2/users';
            }
        };
        $restBlocked = ServerOps\filter_rest_user_enumeration(null, null, $restRequest);
        self::assertInstanceOf(WP_Error::class, $restBlocked);
        self::assertSame('rest_user_enumeration_blocked', $restBlocked->get_error_code());

        // Ledger undo restores prior state cleanly.
        $restore = ServerOps\restore_hardening([
            'existed' => false,
            'settings' => [
                'disable_xmlrpc' => false,
                'hide_wp_version' => false,
                'block_user_enumeration' => false,
                'version_token' => '',
            ],
        ]);
        self::assertTrue($restore['verified']);
        self::assertFalse(ServerOps\hardening_settings()['disable_xmlrpc']);
    }
}
