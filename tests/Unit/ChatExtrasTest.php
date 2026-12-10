<?php

// SPDX-FileCopyrightText: 2026 GoBuildWP <dev@gobuildwp.com>
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace WPPilot\Tests\Unit;

use PHPUnit\Framework\TestCase;
use WP_Error;
use WP_Post;

/**
 * Unit tests for GoBuildWP Chat upgrades and wp-admin ergonomics:
 * - In-editor floating Chat drawer (Gutenberg & Elementor)
 * - Extra providers (Ollama, LM Studio, DeepSeek, Moonshot, Z.ai) + last-model meta
 * - Chat extras: safe web_fetch, dependency-free image reader / vision fallback, per-user rate guard
 * - Admin Bar MCP status node
 * - Masthead Cloud status pill & Notifications Bell drawer
 * - Abilities Hub auto-enable new tools switch (default OFF + sensitive guard)
 * - Claude Desktop nested per-skill ZIP bundle
 */
final class ChatExtrasTest extends TestCase
{
    private const NOW = 1_791_000_000;

    public static function setUpBeforeClass(): void
    {
        require_once dirname(__DIR__) . '/doubles/admin.php';
        require_once dirname(__DIR__, 2) . '/includes/capabilities.php';
        require_once dirname(__DIR__, 2) . '/includes/admin/nav.php';

        if (!defined('WPPILOT_PLUGIN_URL')) {
            define('WPPILOT_PLUGIN_URL', 'https://example.test/wp-content/plugins/wppilot/');
        }
        if (!defined('WPPILOT_VERSION')) {
            define('WPPILOT_VERSION', '1.25.0');
        }
        if (!defined('WPPILOT_CHAT_PAGE')) {
            define('WPPILOT_CHAT_PAGE', 'wppilot-chat');
        }
        if (!defined('WPPILOT_CHAT_REST_NAMESPACE')) {
            define('WPPILOT_CHAT_REST_NAMESPACE', 'wppilot/v1');
        }
        if (!defined('WPPILOT_CHAT_CONSENT_META')) {
            define('WPPILOT_CHAT_CONSENT_META', 'wppilot_chat_consent');
        }

        if (!function_exists('absint')) {
            eval('function absint(mixed $maybeint): int { return abs((int) $maybeint); }');
        }
        if (!function_exists('get_user_meta')) {
            eval('function get_user_meta(int $u, string $k = "", bool $single = false): mixed { return $GLOBALS["wppilot_test_user_meta"][$u][$k] ?? ($single ? "" : []); }');
        }
        if (!function_exists('update_user_meta')) {
            eval('function update_user_meta(int $u, string $k, mixed $v): bool { $GLOBALS["wppilot_test_user_meta"][$u][$k] = $v; return true; }');
        }
        if (!function_exists('delete_user_meta')) {
            eval('function delete_user_meta(int $u, string $k): bool { unset($GLOBALS["wppilot_test_user_meta"][$u][$k]); return true; }');
        }
        if (!function_exists('get_transient')) {
            eval('function get_transient(string $k): mixed { return $GLOBALS["wppilot_test_transients"][$k] ?? false; }');
        }
        if (!function_exists('set_transient')) {
            eval('function set_transient(string $k, mixed $v, int $exp = 0): bool { $GLOBALS["wppilot_test_transients"][$k] = $v; return true; }');
        }
        if (!function_exists('delete_transient')) {
            eval('function delete_transient(string $k): bool { unset($GLOBALS["wppilot_test_transients"][$k]); return true; }');
        }
        if (!function_exists('wp_nonce_url')) {
            eval('function wp_nonce_url(string $url, string|int $action = -1, string $name = "_wpnonce"): string { return add_query_arg([$name => "nonce-" . $action], $url); }');
        }
        if (!function_exists('wp_nonce_field')) {
            eval('function wp_nonce_field(string|int $action = -1, string $name = "_wpnonce", bool $referer = true, bool $display = true): string { $html = "<input type=\"hidden\" name=\"" . htmlspecialchars($name, ENT_QUOTES) . "\" value=\"nonce-" . htmlspecialchars((string) $action, ENT_QUOTES) . "\" />"; if ($display) { echo $html; } return $html; }');
        }
        if (!function_exists('wp_create_nonce')) {
            eval('function wp_create_nonce(string|int $action = -1): string { return "nonce-" . $action; }');
        }
        if (!function_exists('wp_get_referer')) {
            eval('function wp_get_referer(): string|false { return "https://example.test/wp-admin/"; }');
        }
        if (!function_exists('rest_url')) {
            eval('function rest_url(string $path = ""): string { return "https://example.test/wp-json/" . ltrim($path, "/"); }');
        }
        if (!function_exists('home_url')) {
            eval('function home_url(string $path = ""): string { return "https://example.test/" . ltrim($path, "/"); }');
        }
        if (!function_exists('get_bloginfo')) {
            eval('function get_bloginfo(string $show = ""): string { return $show === "name" ? "Test Site" : ""; }');
        }
        if (!function_exists('esc_attr')) {
            eval('function esc_attr(string $text): string { return htmlspecialchars($text, ENT_QUOTES); }');
        }
        if (!function_exists('esc_url')) {
            eval('function esc_url(string $url): string { return htmlspecialchars($url, ENT_QUOTES); }');
        }
        if (!function_exists('esc_attr_e')) {
            eval('function esc_attr_e(string $text, string $domain = "default"): void { echo htmlspecialchars($text, ENT_QUOTES); }');
        }
        if (!function_exists('esc_html_e')) {
            eval('function esc_html_e(string $text, string $domain = "default"): void { echo htmlspecialchars($text, ENT_QUOTES); }');
        }
        if (!function_exists('_n')) {
            eval('function _n(string $single, string $plural, int $number, string $domain = "default"): string { return $number === 1 ? $single : $plural; }');
        }
        if (!function_exists('checked')) {
            eval('function checked(mixed $checked, mixed $current = true, bool $display = true): string { $r = ((string) $checked === (string) $current) ? " checked=\"checked\"" : ""; if ($display) { echo $r; } return $r; }');
        }
        if (!function_exists('wp_print_inline_script_tag')) {
            eval('function wp_print_inline_script_tag(string $data, array $attributes = []): void { echo "<script id=\"" . htmlspecialchars((string) ($attributes["id"] ?? ""), ENT_QUOTES) . "\">" . $data . "</script>"; }');
        }
        if (!function_exists('is_admin_bar_showing')) {
            eval('function is_admin_bar_showing(): bool { return true; }');
        }
        if (!function_exists('wppilot_is_enabled')) {
            eval('function wppilot_is_enabled(): bool { return (bool) \WPPilot_Test_State::$wppilot_enabled; }');
        }
        if (!function_exists('wppilot_get_mcp_dependency_error')) {
            eval('function wppilot_get_mcp_dependency_error(): ?\WP_Error { return null; }');
        }
        if (!function_exists('wppilot_chat_is_enabled')) {
            eval('function wppilot_chat_is_enabled(): bool { return apply_filters("wppilot_chat_enabled", true) !== false; }');
        }
        if (!function_exists('wppilot_chat_user_has_consented')) {
            eval('function wppilot_chat_user_has_consented(): bool { return get_user_meta(get_current_user_id(), WPPILOT_CHAT_CONSENT_META, true) === "1"; }');
        }
        if (!function_exists('wppilot_chat_status')) {
            eval('function wppilot_chat_status(): array { return ["available" => true, "reason" => "available", "message" => "Ready"]; }');
        }
        if (!function_exists('wppilot_chat_url')) {
            eval('function wppilot_chat_url(): string { return admin_url("admin.php?page=wppilot-chat"); }');
        }
        if (!class_exists('WP_Admin_Bar')) {
            eval('class WP_Admin_Bar { public array $nodes = []; public function add_node(array $args): void { $this->nodes[$args["id"]] = $args; } }');
        }

        require_once dirname(__DIR__, 2) . '/includes/chat/providers-extra.php';
        require_once dirname(__DIR__, 2) . '/includes/chat/chat-extras.php';
        require_once dirname(__DIR__, 2) . '/includes/chat/editor-drawer.php';
        require_once dirname(__DIR__, 2) . '/includes/admin/admin-bar.php';
        require_once dirname(__DIR__, 2) . '/includes/admin/ui.php';
        require_once dirname(__DIR__, 2) . '/includes/admin/abilities-hub.php';
        require_once dirname(__DIR__, 2) . '/includes/skills/cpt.php';
        require_once dirname(__DIR__, 2) . '/includes/skills/parser.php';
        require_once dirname(__DIR__, 2) . '/includes/skills/sources.php';
        require_once dirname(__DIR__, 2) . '/includes/skills/notices.php';
        require_once dirname(__DIR__, 2) . '/includes/skills/abilities/skill-write.php';
        require_once dirname(__DIR__, 2) . '/includes/skills/admin.php';
    }

    protected function setUp(): void
    {
        \WPPilot_Test_State::reset();
        \WPPilot_Test_State::$options = [];
        \WPPilot_Test_State::$current_user_id = 7;
        \WPPilot_Test_State::$capabilities = ['manage_options', 'edit_posts', 'edit_post'];
        $GLOBALS['wppilot_test_user_meta'] = [];
        $GLOBALS['wppilot_test_transients'] = [];
        $_GET = [];
        $_POST = [];
        $_REQUEST = [];
        remove_all_filters('wppilot_chat_enabled');
        remove_all_filters('wppilot_chat_rate_limits');
        remove_all_filters('wppilot_chat_rate_limit_per_minute');
        remove_all_filters('wppilot_chat_rate_limit_per_day');
        remove_all_filters('wppilot_auto_enable_sensitive_abilities');
    }

    public function test_editor_drawer_context_and_capabilities(): void
    {
        $post = new WP_Post();
        $post->ID = 42;
        $post->post_type = 'page';
        $post->post_title = 'Landing Page';
        \WPPilot_Test_State::$posts[42] = $post;
        $_GET['post'] = '42';

        self::assertTrue(wppilot_chat_editor_user_can_use(42));

        $gb = wppilot_chat_editor_context('gutenberg');
        self::assertSame(42, $gb['post_id']);
        self::assertSame('gutenberg', $gb['builder']);
        self::assertSame('page', $gb['post_type']);
        self::assertSame('Landing Page', $gb['post_title']);

        $el = wppilot_chat_editor_context('elementor');
        self::assertSame('elementor', $el['builder']);

        $cfg = wppilot_chat_editor_drawer_config('elementor');
        self::assertSame(42, $cfg['postId']);
        self::assertSame('elementor', $cfg['builder']);
        self::assertSame('nonce-wp_rest', $cfg['nonce']);

        \WPPilot_Test_State::$capabilities = ['edit_posts'];
        self::assertFalse(wppilot_chat_editor_user_can_use(42));

        \WPPilot_Test_State::$capabilities = ['manage_options', 'edit_posts', 'edit_post'];
        add_filter('wppilot_chat_enabled', static fn(): bool => false);
        self::assertFalse(wppilot_chat_editor_user_can_use(42));
    }

    public function test_extra_providers_detection_masking_and_last_model_persistence(): void
    {
        $http_get = static function (string $url): array {
            if (str_contains($url, '11434/api/tags')) {
                return [
                    'response' => ['code' => 200],
                    'body' => json_encode([
                        'models' => [
                            ['name' => 'llama3.2:latest'],
                            ['name' => 'llava:13b'],
                        ],
                    ]),
                ];
            }
            if (str_contains($url, '1234/v1/models')) {
                return [
                    'response' => ['code' => 200],
                    'body' => json_encode([
                        'data' => [
                            ['id' => 'qwen2.5-coder-7b'],
                        ],
                    ]),
                ];
            }

            return ['response' => ['code' => 404], 'body' => ''];
        };

        $save_res = wppilot_chat_save_provider_api_key('deepseek', 'sk-secret-key-1234567890');
        self::assertTrue($save_res);

        $providers = wppilot_chat_list_extra_providers(force_refresh: true, http_get: $http_get);
        $by_id = [];
        foreach ($providers as $p) {
            self::assertArrayNotHasKey('api_key', $p, 'Raw API key must never appear in provider payload.');
            $by_id[$p['id']] = $p;
        }

        self::assertTrue($by_id['ollama']['configured']);
        self::assertCount(2, $by_id['ollama']['models']);
        self::assertFalse($by_id['ollama']['models'][0]['supports_image_input']);
        self::assertTrue($by_id['ollama']['models'][1]['supports_image_input']);

        self::assertTrue($by_id['lmstudio']['configured']);
        self::assertSame('qwen2.5-coder-7b', $by_id['lmstudio']['models'][0]['id']);

        self::assertTrue($by_id['deepseek']['configured']);
        self::assertSame('sk-••••7890', $by_id['deepseek']['masked_key']);
        self::assertStringNotContainsString('123456', $by_id['deepseek']['masked_key']);
        self::assertFalse($by_id['moonshot']['configured']);
        self::assertFalse($by_id['zai']['configured']);

        wppilot_chat_save_user_last_model(7, 'ollama', 'llava:13b');
        self::assertSame(['provider' => 'ollama', 'model' => 'llava:13b'], wppilot_chat_get_user_last_model(7));
        self::assertSame(
            ['provider' => 'ollama', 'model' => 'llava:13b'],
            wppilot_chat_resolve_default_model($providers, 7),
        );

        // OpenAI-compatible step parsing test with mock POST.
        $step = wppilot_chat_generate_extra_provider_step(
            [
                'provider' => 'deepseek',
                'model' => 'deepseek-chat',
                'messages' => [['role' => 'user', 'content' => 'Hello', 'created_at' => 100]],
                'tool_calls' => [],
            ],
            [],
            static fn(): array => [
                'response' => ['code' => 200],
                'body' => json_encode([
                    'choices' => [
                        [
                            'message' => [
                                'content' => 'Checking your site now.',
                                'tool_calls' => [
                                    [
                                        'id' => 'call_1',
                                        'type' => 'function',
                                        'function' => [
                                            'name' => 'discover-abilities',
                                            'arguments' => '{"_":""}',
                                        ],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ]),
            ],
        );
        self::assertIsArray($step);
        self::assertFalse($step['complete']);
        self::assertSame('discover-abilities', $step['tool_calls'][0]['function_name']);
    }

    public function test_web_fetch_blocks_ssrf_and_formats_text_and_html(): void
    {
        foreach (['http://127.0.0.1/secret', 'http://169.254.169.254/latest/meta-data/', 'http://[::1]/', 'file:///etc/passwd'] as $blocked) {
            $err = wppilot_chat_web_fetch($blocked);
            self::assertInstanceOf(WP_Error::class, $err, $blocked);
        }

        // Redirect to loopback must also be refused before hitting the second hop.
        $redirect_err = wppilot_chat_web_fetch(
            'https://93.184.215.14/start',
            'text',
            65536,
            static fn(): array => [
                'response' => ['code' => 302],
                'headers' => ['location' => 'http://127.0.0.1/admin'],
                'body' => '',
            ],
        );
        self::assertInstanceOf(WP_Error::class, $redirect_err);
        self::assertSame('wppilot_media_url_private', $redirect_err->get_error_code());

        $sample_html = '<!DOCTYPE html><html><head><title>Example Title</title><meta name="description" content="Summary"><script>alert(1)</script></head><body><h1>Hello World</h1><p>Body text.</p><script>evil()</script></body></html>';
        $http_ok = static fn(): array => [
            'response' => ['code' => 200],
            'headers' => ['content-type' => 'text/html; charset=utf-8'],
            'body' => $sample_html,
        ];

        $text_res = wppilot_chat_web_fetch('https://93.184.215.14/page', 'text', 65536, $http_ok);
        self::assertIsArray($text_res);
        self::assertSame('Example Title', $text_res['title']);
        self::assertStringContainsString('Hello World', $text_res['content']);
        self::assertStringNotContainsString('alert(1)', $text_res['content']);
        self::assertStringNotContainsString('evil()', $text_res['content']);

        $html_res = wppilot_chat_web_fetch('https://93.184.215.14/page', 'html', 65536, $http_ok);
        self::assertIsArray($html_res);
        self::assertStringContainsString('<head>', $html_res['content']);
        self::assertStringContainsString('<title>Example Title</title>', $html_res['content']);
        self::assertStringContainsString('<meta name="description" content="Summary">', $html_res['content']);
        self::assertStringNotContainsString('<script>', $html_res['content']);
    }

    public function test_image_reader_and_ollama_vision_fallback(): void
    {
        // Minimal valid 2x1 PNG with RGBA (alpha enabled) or GD-generated 16x8 PNG.
        if (function_exists('imagecreatetruecolor')) {
            $img = imagecreatetruecolor(16, 8);
            imagealphablending($img, false);
            imagesavealpha($img, true);
            $fill = imagecolorallocatealpha($img, 64, 128, 224, 20);
            imagefill($img, 0, 0, $fill);
            ob_start();
            imagepng($img);
            $png = (string) ob_get_clean();
            imagedestroy($img);
        } else {
            $png = (string) base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAIAAAABCAYAAAD0In+KAAAAD0lEQVR42mNk+M9QzwAEAAgAAf8v3f4fAAAAAElFTkSuQmCC');
        }

        $data_uri = 'data:image/png;base64,' . base64_encode($png);
        $info = wppilot_chat_inspect_image(
            $data_uri,
            'Describe layout',
            true,
            static fn(): array => [
                'response' => ['code' => 200],
                'body' => json_encode(['message' => ['content' => 'Blue banner graphic.']]),
            ],
        );

        // When no local Ollama vision model is running, vision_description is null unless model specified;
        // verify metadata extraction and explicit Ollama vision call directly.
        self::assertIsArray($info);
        self::assertSame('png', $info['format']);
        self::assertSame('image/png', $info['mime_type']);
        self::assertGreaterThanOrEqual(2, $info['width']);
        self::assertTrue($info['has_alpha']);
        self::assertStringContainsString('PNG', $info['summary']);

        $vision = wppilot_chat_ollama_vision_describe(
            base64_encode($png),
            'What is this?',
            'llava:13b',
            static fn(): array => [
                'response' => ['code' => 200],
                'body' => json_encode(['message' => ['content' => 'Blue test rectangle.']]),
            ],
        );
        self::assertSame('Blue test rectangle.', $vision);
    }

    public function test_chat_rate_limit_guard_per_minute_and_per_day(): void
    {
        add_filter('wppilot_chat_rate_limits', static fn(): array => ['per_minute' => 2, 'per_day' => 3]);

        self::assertTrue(wppilot_chat_rate_limit_check(7, true, self::NOW));
        self::assertTrue(wppilot_chat_rate_limit_check(7, true, self::NOW + 10));

        $min_err = wppilot_chat_rate_limit_check(7, true, self::NOW + 20);
        self::assertInstanceOf(WP_Error::class, $min_err);
        self::assertSame('wppilot_chat_rate_limited', $min_err->get_error_code());
        self::assertSame(429, $min_err->get_error_data()['status']);
        self::assertSame('minute', $min_err->get_error_data()['window']);

        // Next minute allows 3rd call of the day, then 4th hits daily limit.
        self::assertTrue(wppilot_chat_rate_limit_check(7, true, self::NOW + 65));
        $day_err = wppilot_chat_rate_limit_check(7, true, self::NOW + 70);
        self::assertInstanceOf(WP_Error::class, $day_err);
        self::assertSame('day', $day_err->get_error_data()['window']);

        // Next UTC day resets both windows.
        self::assertTrue(wppilot_chat_rate_limit_check(7, true, self::NOW + 86_400));
    }

    public function test_admin_bar_node_and_nonce_toggle(): void
    {
        $bar = new \WP_Admin_Bar();
        \WPPilot_Test_State::$capabilities = [];
        wppilot_admin_bar_add_mcp_node($bar);
        self::assertEmpty($bar->nodes, 'Non-managers must not see the MCP admin bar node.');

        \WPPilot_Test_State::$capabilities = ['manage_options'];
        \WPPilot_Test_State::$wppilot_enabled = true;
        wppilot_admin_bar_add_mcp_node($bar);
        self::assertArrayHasKey('wppilot-mcp-status', $bar->nodes);
        self::assertStringContainsString('Agents on', $bar->nodes['wppilot-mcp-status']['title']);
        self::assertStringContainsString('wppilot-mcp-status--on', $bar->nodes['wppilot-mcp-status']['meta']['class']);
        self::assertArrayHasKey('wppilot-mcp-status-toggle', $bar->nodes);

        \WPPilot_Test_State::$wppilot_enabled = false;
        $off_state = wppilot_admin_bar_mcp_state();
        self::assertSame('off', $off_state['status']);
        self::assertSame('Agents off', $off_state['label']);

        // Toggle without nonce must halt with 403.
        $_GET = ['wppilot_target' => 'on'];
        $_REQUEST = [];
        try {
            wppilot_admin_bar_handle_toggle();
            self::fail('Expected nonce failure');
        } catch (\WPPilot_Test_Halt $halt) {
            self::assertSame('die', $halt->kind);
            self::assertSame(403, $halt->status);
        }

        // Valid nonce toggles option and redirects.
        $_REQUEST['_wpnonce'] = 'nonce-' . WPPILOT_ADMIN_BAR_TOGGLE_ACTION;
        try {
            wppilot_admin_bar_handle_toggle();
            self::fail('Expected redirect');
        } catch (\WPPilot_Test_Halt $halt) {
            self::assertSame('redirect', $halt->kind);
            self::assertStringContainsString('wppilot_toggle_result=on', $halt->getMessage());
        }
        self::assertSame('1', get_option('wppilot_ai_abilities_enabled'));
    }

    public function test_masthead_cloud_pill_and_notifications_bell_drawer(): void
    {
        $disconnected = wppilot_masthead_cloud_status();
        self::assertSame('disconnected', $disconnected['state']);
        self::assertSame('Cloud not connected', $disconnected['label']);
        self::assertStringContainsString('page=wppilot-setup&wppilot_method=cloud', $disconnected['url']);

        // A paired site whose Cloud token row still exists: the pill checks the tokens table.
        require_once dirname(__DIR__) . '/doubles/sqlite-wpdb.php';
        $savedWpdb = $GLOBALS['wpdb'] ?? null;
        $db = new \WPPilot_Test_Sqlite_Wpdb();
        $db->query('CREATE TABLE wp_wppilot_tokens (id INTEGER PRIMARY KEY)');
        $db->query('INSERT INTO wp_wppilot_tokens (id) VALUES (3)');
        $GLOBALS['wpdb'] = $db;

        try {
            update_option('wppilot_cloud_link', ['site_id' => 12, 'token_id' => 3]);
            update_option('wppilot_cloud_keys', ['public' => 'abc', 'secret' => 'xyz']);
            $connected = wppilot_masthead_cloud_status();
            self::assertSame('connected', $connected['state']);
            self::assertSame('Cloud connected', $connected['label']);

            \WPPilot_Test_State::$wppilot_enabled = false;
            $attention = wppilot_masthead_cloud_status();
            self::assertSame('attention', $attention['state']);
            self::assertSame('Cloud needs attention', $attention['label']);

            ob_start();
            wppilot_render_admin_header();
            $html = (string) ob_get_clean();
        } finally {
            $GLOBALS['wpdb'] = $savedWpdb;
        }
        self::assertStringContainsString('id="wppilot-notifications-bell"', $html);
        self::assertStringContainsString('id="wppilot-notifications-drawer"', $html);
        self::assertStringContainsString('Cloud needs attention', $html);
    }

    public function test_auto_enable_new_tools_defaults_off_and_guards_sensitive_abilities(): void
    {
        self::assertFalse(wppilot_auto_enable_new_tools_enabled(), 'Auto-enable must default OFF.');
        self::assertFalse(wppilot_auto_enable_should_allow_new_tool('acme/read-stats'));

        wppilot_set_auto_enable_new_tools(true);
        self::assertTrue(wppilot_auto_enable_new_tools_enabled());
        self::assertTrue(wppilot_auto_enable_should_allow_new_tool('acme/read-stats'));
        self::assertFalse(wppilot_auto_enable_should_allow_new_tool('wppilot/run-wp-cli'));
        self::assertFalse(wppilot_auto_enable_should_allow_new_tool('wppilot/write-file'));
        self::assertFalse(wppilot_auto_enable_should_allow_new_tool('wppilot/execute-php'));
        self::assertFalse(wppilot_auto_enable_should_allow_new_tool('wppilot/create-admin-access-link'));
    }

    public function test_claude_desktop_nested_skill_zip_bundle(): void
    {
        $raw = \WPPilot\Skills\Admin\build_claude_desktop_bundle_zip([
            [
                'slug' => 'site-audit',
                'description' => 'Audit a WordPress site safely.',
                'enable_prompt' => true,
                'enable_agentic' => true,
                'content' => "# Site Audit\nRun checks.",
            ],
            [
                'slug' => 'seo-check',
                'description' => 'Check SEO metadata.',
                'enable_prompt' => false,
                'enable_agentic' => true,
                'content' => "# SEO Check\nInspect titles.",
            ],
        ]);

        self::assertIsString($raw);
        $outer_file = tempnam(sys_get_temp_dir(), 'wppilot-test-outer-');
        self::assertIsString($outer_file);
        file_put_contents($outer_file, $raw);

        $outer = new \ZipArchive();
        self::assertTrue($outer->open($outer_file));
        self::assertSame(2, $outer->numFiles);

        $outer_names = [];
        for ($i = 0; $i < $outer->numFiles; $i++) {
            $name = (string) $outer->getNameIndex($i);
            self::assertStringNotContainsString('\\', $name);
            $outer_names[] = $name;
        }
        self::assertContains('site-audit.zip', $outer_names);
        self::assertContains('seo-check.zip', $outer_names);

        $inner_bytes = $outer->getFromName('site-audit.zip');
        $outer->close();
        @unlink($outer_file);

        self::assertIsString($inner_bytes);
        $inner_file = tempnam(sys_get_temp_dir(), 'wppilot-test-inner-');
        self::assertIsString($inner_file);
        file_put_contents($inner_file, $inner_bytes);

        $inner = new \ZipArchive();
        self::assertTrue($inner->open($inner_file));
        self::assertSame(1, $inner->numFiles);
        $entry_name = (string) $inner->getNameIndex(0);
        self::assertSame('site-audit/SKILL.md', $entry_name);
        self::assertStringNotContainsString('\\', $entry_name);
        $skill_md = (string) $inner->getFromName('site-audit/SKILL.md');
        $inner->close();
        @unlink($inner_file);

        self::assertStringContainsString('name: site-audit', $skill_md);
        self::assertStringContainsString('# Site Audit', $skill_md);
    }
}
