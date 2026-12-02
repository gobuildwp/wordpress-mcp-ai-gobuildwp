<?php

// SPDX-FileCopyrightText: 2026 GoBuildWP <dev@gobuildwp.com>
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace WPPilot\Tests\Unit;

use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;

/**
 * Unauthenticated GETs to login-gate entrypoints must NOT reveal the hidden
 * custom login slug unless the request proves an active pending flow or locally
 * registered OAuth client + PKCE + redirect_uri match (zero remote CIMD calls).
 */
final class LoginUrlGateTest extends TestCase
{
    private static function bootDoubles(): void
    {
        if (!defined('ARRAY_A')) {
            define('ARRAY_A', 'ARRAY_A');
        }
        if (!function_exists('is_admin')) {
            eval('function is_admin(): bool { return (bool) ($GLOBALS["wppilot_test_is_admin"] ?? true); }');
        }
        if (!function_exists('wp_doing_ajax')) {
            eval('function wp_doing_ajax(): bool { return false; }');
        }
        if (!function_exists('wp_doing_cron')) {
            eval('function wp_doing_cron(): bool { return false; }');
        }
        require_once dirname(__DIR__) . '/doubles/mcp-surface.php';
        require_once dirname(__DIR__, 2) . '/includes/access/login-url.php';

        $GLOBALS['wpdb'] = new class {
            public string $prefix = 'wp_';

            /** @var array<string, array{client_id: string, client_name: string, redirect_uris: string, is_confidential: int}> */
            public array $clients = [];

            private ?string $lastClientId = null;

            public function prepare(string $query, mixed ...$args): string
            {
                $this->lastClientId = isset($args[1]) && is_string($args[1]) ? $args[1] : null;
                return $query;
            }

            /** @return array<string, mixed>|null */
            public function get_row(string $query, mixed $output = null): ?array
            {
                return $this->lastClientId !== null ? ($this->clients[$this->lastClientId] ?? null) : null;
            }
        };
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testBareUnauthenticatedGetsDoNotTriggerLoginGate(): void
    {
        self::bootDoubles();
        \WPPilot_Test_State::$logged_in = false;
        $_SERVER['REQUEST_METHOD'] = 'GET';

        $GLOBALS['pagenow'] = 'admin-post.php';
        $_GET = ['action' => 'wppilot_cloud_return'];
        self::assertFalse(wppilot_login_gate_applies());

        $GLOBALS['pagenow'] = 'admin.php';
        foreach (['wppilot-oauth-authorize', 'wppilot-oauth-consent', 'wppilot-device', 'wppilot-confirm'] as $page) {
            $_GET = ['page' => $page];
            self::assertFalse(wppilot_login_gate_applies(), "bare GET for {$page} must not redirect");
        }
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testValidPendingFlowsTriggerLoginGateAndRemoteCimdClientDoesNot(): void
    {
        self::bootDoubles();
        \WPPilot_Test_State::$logged_in = false;
        $_SERVER['REQUEST_METHOD'] = 'GET';

        // 1. Valid Cloud return state transient
        $state = str_repeat('a', 64);
        $GLOBALS['wppilot_test_transients']['wppilot_cloud_pair_' . $state] = ['expires' => time() + 60];
        $GLOBALS['pagenow'] = 'admin-post.php';
        $_GET = ['action' => 'wppilot_cloud_return', 'state' => $state];
        self::assertTrue(wppilot_login_gate_applies());

        // 2. Valid OAuth consent pending transient
        $token = str_repeat('b', 32);
        $GLOBALS['wppilot_test_transients']['wppilot_oauth_pending_' . $token] = ['user_id' => 1];
        $GLOBALS['pagenow'] = 'admin.php';
        $_GET = ['page' => 'wppilot-oauth-consent', 'token' => $token];
        self::assertTrue(wppilot_login_gate_applies());

        // 3. Valid confirm request stored in WordPress options
        $req = str_repeat('c', 32);
        \WPPilot_Test_State::$options[WPPILOT_CONFIRMATION_REQUESTS_OPTION] = [
            $req => ['status' => 'pending', 'expires_at' => time() + 120],
        ];
        $_GET = ['page' => 'wppilot-confirm', 'request' => $req];
        self::assertTrue(wppilot_login_gate_applies());

        // 4. Valid device user_code stored via device-auth option helpers
        $userCode = wppilot_device_random_user_code();
        $deviceHash = hash('sha256', 'dev-1');
        $expires = time() + 120;
        \WPPilot_Test_State::$options[WPPILOT_DEVICE_INDEX_OPTION] = [
            $deviceHash => ['user' => wppilot_device_user_code_hmac($userCode), 'expires' => $expires, 'ip' => ''],
        ];
        \WPPilot_Test_State::$options[wppilot_device_record_option($deviceHash)] = [
            'user' => wppilot_device_user_code_hmac($userCode),
            'client' => 'Test Agent',
            'ip' => '',
            'agent' => '',
            'created' => time(),
            'expires' => $expires,
        ];
        $_GET = ['page' => 'wppilot-device', 'user_code' => $userCode];
        self::assertTrue(wppilot_login_gate_applies());

        // 5. Valid local OAuth client + PKCE + redirect_uri; unknown/CIMD https client must stay false
        $clientId = str_repeat('d', 32);
        $GLOBALS['wpdb']->clients[$clientId] = [
            'client_id' => $clientId,
            'client_name' => 'Local Client',
            'redirect_uris' => json_encode(['http://localhost:53683/callback']),
            'is_confidential' => 0,
        ];
        $_GET = [
            'page' => 'wppilot-oauth-authorize',
            'response_type' => 'code',
            'code_challenge_method' => 'S256',
            'code_challenge' => str_repeat('E', 43),
            'client_id' => $clientId,
            'redirect_uri' => 'http://127.0.0.1:53683/callback',
        ];
        self::assertTrue(wppilot_login_gate_applies());

        $_GET['client_id'] = 'https://attacker.example/client.json';
        self::assertFalse(wppilot_login_gate_applies());
    }
}
