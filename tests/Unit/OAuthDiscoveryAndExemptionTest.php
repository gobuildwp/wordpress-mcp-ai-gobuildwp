<?php

// SPDX-FileCopyrightText: 2026 GoBuildWP <dev@gobuildwp.com>
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace WPPilot\OAuth\DiscoveryFiles {
    function home_url(string $path = ''): string
    {
        return ($GLOBALS['wppilot_test_home_url'] ?? 'https://example.test') . $path;
    }

    function admin_url(string $path = ''): string
    {
        return ($GLOBALS['wppilot_test_home_url'] ?? 'https://example.test') . '/wp-admin/' . ltrim($path, '/');
    }

    function rest_url(string $path = ''): string
    {
        return ($GLOBALS['wppilot_test_home_url'] ?? 'https://example.test') . '/wp-json/' . ltrim($path, '/');
    }

    function wp_mkdir_p(string $target): bool
    {
        return is_dir($target) || @mkdir($target, 0755, true);
    }
}

namespace WPPilot\OAuth\Endpoints\Discovery {
    function home_url(string $path = ''): string
    {
        return ($GLOBALS['wppilot_test_home_url'] ?? 'https://example.test') . $path;
    }

    function admin_url(string $path = ''): string
    {
        return ($GLOBALS['wppilot_test_home_url'] ?? 'https://example.test') . '/wp-admin/' . ltrim($path, '/');
    }

    function rest_url(string $path = ''): string
    {
        return ($GLOBALS['wppilot_test_home_url'] ?? 'https://example.test') . '/wp-json/' . ltrim($path, '/');
    }
}

namespace WPPilot\Tests\Unit {

    use PHPUnit\Framework\TestCase;
    use WP_Error;
    use WPPilot\OAuth\DiscoveryFiles;
    use WPPilot\OAuth\Middleware;
    use WPPilot\OAuth\RestExemption;
    use WPPilot_Test_State;

    require_once dirname(__DIR__, 2) . '/includes/oauth/discovery-files.php';
    require_once dirname(__DIR__, 2) . '/includes/oauth/rest-exemption.php';

    final class OAuthDiscoveryAndExemptionTest extends TestCase
    {
        private string $rootDir = '';

        /** @var array<string, mixed> */
        private array $savedOptions = [];

        /** @var array<string, mixed> */
        private array $savedServer = [];

        protected function setUp(): void
        {
            $this->savedOptions = WPPilot_Test_State::$options;
            $this->savedServer = $_SERVER;
            WPPilot_Test_State::$options = ['permalink_structure' => '/%postname%/'];
            WPPilot_Test_State::$current_user_id = 0;
            $GLOBALS['wppilot_test_home_url'] = 'https://example.test';
            Middleware\reset_request_context();
            $this->rootDir = sys_get_temp_dir() . '/wppilot-df-' . bin2hex(random_bytes(4));
            mkdir($this->rootDir, 0755, true);
        }

        protected function tearDown(): void
        {
            WPPilot_Test_State::$options = $this->savedOptions;
            WPPilot_Test_State::$current_user_id = 0;
            $_SERVER = $this->savedServer;
            unset($GLOBALS['wppilot_test_home_url'], $GLOBALS['wp'], $_GET['rest_route']);
            Middleware\reset_request_context();
            remove_all_filters('wppilot_oauth_rest_exemption');
            $this->removeTree($this->rootDir);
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

        public function test_create_discovery_files_writes_marked_json_syncs_and_cleans_up(): void
        {
            $res = DiscoveryFiles\create_discovery_files($this->rootDir);
            self::assertIsArray($res);
            $asFile = $this->rootDir . '/.well-known/oauth-authorization-server';
            $prFile = $this->rootDir . '/.well-known/oauth-protected-resource';
            self::assertFileExists($asFile);
            self::assertFileExists($prFile);

            $asJson = json_decode((string) file_get_contents($asFile), true);
            $prJson = json_decode((string) file_get_contents($prFile), true);
            self::assertTrue($asJson['_gobuildwp_managed'] ?? false);
            self::assertTrue($prJson['_gobuildwp_managed'] ?? false);
            self::assertSame('https://example.test', $asJson['issuer'] ?? null);

            // Syncs automatically when home_url changes.
            $GLOBALS['wppilot_test_home_url'] = 'https://moved.example.test';
            DiscoveryFiles\sync_discovery_files($this->rootDir);
            $asMoved = json_decode((string) file_get_contents($asFile), true);
            self::assertSame('https://moved.example.test', $asMoved['issuer'] ?? null);

            // Cleans up on Plain permalinks.
            WPPilot_Test_State::$options['permalink_structure'] = '';
            DiscoveryFiles\sync_discovery_files($this->rootDir);
            self::assertFileDoesNotExist($asFile);
            self::assertFileDoesNotExist($prFile);
        }

        public function test_refuses_subfolder_installs_and_non_gobuildwp_files(): void
        {
            $GLOBALS['wppilot_test_home_url'] = 'https://example.test/subsite';
            $sub = DiscoveryFiles\create_discovery_files($this->rootDir);
            self::assertInstanceOf(WP_Error::class, $sub);
            self::assertSame('wppilot_discovery_subfolder', $sub->get_error_code());

            // Restore root install, place a foreign file, and ensure it is never overwritten or deleted.
            $GLOBALS['wppilot_test_home_url'] = 'https://example.test';
            mkdir($this->rootDir . '/.well-known', 0755, true);
            $foreignPath = $this->rootDir . '/.well-known/oauth-authorization-server';
            file_put_contents($foreignPath, '{"issuer":"https://other-idp.test"}');

            $err = DiscoveryFiles\create_discovery_files($this->rootDir);
            self::assertInstanceOf(WP_Error::class, $err);
            self::assertSame('wppilot_discovery_foreign_file', $err->get_error_code());
            self::assertSame('{"issuer":"https://other-idp.test"}', file_get_contents($foreignPath));

            $cleaned = DiscoveryFiles\cleanup_discovery_files($this->rootDir);
            self::assertSame(['/.well-known/oauth-authorization-server'], $cleaned['skipped']);
            self::assertFileExists($foreignPath);
        }

        public function test_rest_exemption_allows_only_public_oauth_routes_and_valid_bearer_tokens(): void
        {
            $lockError = new WP_Error('rest_cannot_access', 'REST API restricted to authenticated users.', ['status' => 401]);

            // Public OAuth token/register/authorize/discovery routes pass.
            foreach (['/wppilot/v1/oauth/token', '/wppilot/v1/oauth/register', '/wppilot/v1/oauth/authorize', '/wppilot/v1/oauth/discovery'] as $route) {
                $GLOBALS['wp'] = (object) ['query_vars' => ['rest_route' => $route]];
                self::assertTrue(RestExemption\exempt($lockError), "Route {$route} should be exempted.");
            }

            // Revoke or arbitrary WP core routes remain blocked when unauthenticated.
            $GLOBALS['wp'] = (object) ['query_vars' => ['rest_route' => '/wp/v2/users']];
            self::assertSame($lockError, RestExemption\exempt($lockError));

            $GLOBALS['wp'] = (object) ['query_vars' => ['rest_route' => '/wppilot/v1/oauth/revoke']];
            self::assertSame($lockError, RestExemption\exempt($lockError));

            // Valid GoBuildWP Bearer MCP identity passes on MCP route.
            $GLOBALS['wp'] = (object) ['query_vars' => ['rest_route' => '/mcp/wppilot-oauth']];
            WPPilot_Test_State::$current_user_id = 5;
            Middleware\record_oauth_identity(5, ['mcp'], 'client-1', 'oauth');
            self::assertTrue(RestExemption\exempt($lockError));

            // Filter wppilot_oauth_rest_exemption=false disables exemption.
            add_filter('wppilot_oauth_rest_exemption', static fn(): bool => false);
            self::assertSame($lockError, RestExemption\exempt($lockError));
            remove_all_filters('wppilot_oauth_rest_exemption');

            // GoBuildWP's own rest_oauth_error is never cleared.
            $oauthErr = new WP_Error('rest_oauth_error', 'Invalid token.', ['status' => 401]);
            self::assertSame($oauthErr, RestExemption\exempt($oauthErr));
        }
    }
}
