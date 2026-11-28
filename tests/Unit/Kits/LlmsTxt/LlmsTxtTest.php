<?php

// SPDX-FileCopyrightText: 2026 GoBuildWP <dev@gobuildwp.com>
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace WPPilot\Tests\Unit\Kits\LlmsTxt {
    use PHPUnit\Framework\Attributes\PreserveGlobalState;
    use PHPUnit\Framework\Attributes\RunInSeparateProcess;
    use PHPUnit\Framework\TestCase;
    use WP_Error;
    use GoBuildWP\Kits\LlmsTxt;
    use WPPilot\Kits\Runtime;
    use WPPilot\Kits\Runtime\Host;
    use WPPilot\Kits\Runtime\Jobs;
    use WPPilot\Kits\Runtime\Ledger;

    final class State
    {
        /** @var array<string, array<string, mixed>> */
        public static array $registered = [];

        /** @var list<array{ability: string, items: list<array<string, mixed>>}> */
        public static array $recorded = [];

        /** @var array<string, callable> */
        public static array $strategies = [];

        /** @var array<string, mixed>|\WP_Error What fetching the site's own /llms.txt returns. */
        public static array|\WP_Error $probe = [];

        /** @var list<string> */
        public static array $fetched = [];

        public static string $name = 'Acme Bakery';

        public static string $tagline = 'Bread & cakes, baked daily';

        /** @var array<int, \WP_Post> */
        public static array $posts = [];

        public static bool $products = false;
    }

    /** A post row with WordPress's post_password column, which the suite's double leaves out. */
    final class PasswordPost extends \WP_Post
    {
        public string $post_password = '';
    }

    /**
     * The llms-txt kit: the file's format, what it lists, and the refusals that keep a site from
     * ever serving two llms.txt files.
     */
    final class LlmsTxtTest extends TestCase
    {
        public static function setUpBeforeClass(): void
        {
            require_once dirname(__DIR__, 3) . '/doubles/admin.php';
            require_once dirname(__DIR__, 4) . '/includes/kits/_runtime/runtime.php';
            $kit = require dirname(__DIR__, 4) . '/includes/kits/llms-txt/bootstrap.php';
            Runtime\host(self::host());
            ($kit['boot'])(Runtime\host());
            foreach ($kit['ability_files'] as $file) {
                require_once $file;
            }
        }

        protected function setUp(): void
        {
            Runtime\host(self::host());
            delete_option(LlmsTxt\OPTION);
            State::$posts = [];
            State::$products = false;
            State::$recorded = [];
            State::$fetched = [];
            State::$probe = self::notFound();
            State::$tagline = 'Bread & cakes, baked daily';
        }

        protected function tearDown(): void
        {
            delete_option(LlmsTxt\OPTION);
            State::$posts = [];
            @unlink(self::physicalPath());
        }

        public function testTheAbilitiesAreRegisteredAsDeclared(): void
        {
            $manifest = json_decode((string) file_get_contents(dirname(__DIR__, 4) . '/includes/kits/llms-txt/kit.json'), true);
            $names = array_column($manifest['abilities'], 'name');
            self::assertSame(['gobuildwp/llms-txt-status', 'gobuildwp/llms-txt-preview', 'gobuildwp/set-llms-txt'], $names);
            foreach ($manifest['abilities'] as $declared) {
                $annotations = State::$registered[$declared['name']]['meta']['annotations'];
                self::assertSame($declared['readonly'], $annotations['readonly'], $declared['name']);
                self::assertSame($declared['destructive'], $annotations['destructive'], $declared['name']);
            }
            self::assertSame(['enabled'], State::$registered['gobuildwp/set-llms-txt']['input_schema']['required']);
            self::assertArrayHasKey(LlmsTxt\STRATEGY, State::$strategies);
        }

        public function testThePreviewFollowsTheLlmsTxtFormat(): void
        {
            self::post(1, 'page', 'Home', '', menu_order: 1);
            self::post(2, 'page', 'About [us]', 'We bake <b>bread</b> every morning.', menu_order: 2);
            self::post(3, 'post', 'Spring menu', "<!-- wp:paragraph -->\n<p>New loaves for spring.</p>\n<!-- /wp:paragraph -->");
            self::post(4, 'post', 'Secret', 'Hidden.', password: 'x');
            self::post(5, 'post', 'Draft', 'Not yet.', status: 'draft');

            $preview = LlmsTxt\preview([]);

            self::assertSame(
                "# Acme Bakery\n\n> Bread & cakes, baked daily\n\n## Pages\n\n"
                . "- [Home](https://example.test/?p=1)\n"
                . "- [About \\[us\\]](https://example.test/?p=2): We bake bread every morning.\n\n"
                . "## Posts\n\n- [Spring menu](https://example.test/?p=3): New loaves for spring.\n",
                $preview['content'],
            );
            self::assertSame(['pages' => 2, 'posts' => 1, 'products' => 0], $preview['counts']);
            self::assertSame([], State::$recorded, 'a preview saves nothing');
            self::assertNull(get_option(LlmsTxt\OPTION, null));
        }

        public function testPreviewSettingsChangeTheSummaryOrderAndLimit(): void
        {
            State::$products = true;
            self::post(1, 'product', 'Sourdough', 'A slow loaf.');
            self::post(2, 'post', 'One', 'a');
            self::post(3, 'post', 'Two', 'b');

            $preview = LlmsTxt\preview([
                'summary' => "A <i>small</i>\nbakery.",
                'details' => "# Not a heading\n\nOpen 7–3.",
                'sections' => ['products', 'posts', 'nonsense', 'posts'],
                'limit' => 1,
            ]);

            self::assertStringStartsWith("# Acme Bakery\n\n> A small bakery.\n\nNot a heading\n\nOpen 7–3.\n\n## Products\n\n- [Sourdough]", $preview['content']);
            self::assertSame(['products' => 1, 'posts' => 1], $preview['counts']);
            self::assertStringNotContainsString('## Pages', $preview['content']);
            self::assertStringNotContainsString('keywords', strtolower($preview['content']));
        }

        public function testEnablingSavesTheSettingRecordsItAndCanBeUndone(): void
        {
            self::post(1, 'page', 'Home', '');

            $on = LlmsTxt\set(['enabled' => true, 'summary' => 'Fresh bread.']);

            self::assertIsArray($on);
            self::assertTrue($on['changed']);
            self::assertSame('c1', $on['change_id']);
            self::assertTrue(get_option(LlmsTxt\OPTION)['enabled']);
            self::assertSame(['https://example.test/llms.txt?' . LlmsTxt\PROBE_PARAM . '=1'], State::$fetched);
            $item = State::$recorded[0]['items'][0];
            self::assertSame('gobuildwp/set-llms-txt', State::$recorded[0]['ability']);
            self::assertSame(['type' => LlmsTxt\STRATEGY, 'existed' => false, 'value' => null], $item['before']);

            $body = LlmsTxt\response_for('/llms.txt', []);
            self::assertIsString($body);
            self::assertStringContainsString("> Fresh bread.\n", $body);

            $undone = (State::$strategies[LlmsTxt\STRATEGY])(['snapshot' => $item['before']]);
            self::assertSame(['option' => LlmsTxt\OPTION, 'enabled' => false, 'verified' => true], $undone);
            self::assertNull(LlmsTxt\response_for('/llms.txt', []));
        }

        public function testDisablingAlwaysWorksAndIsUndoable(): void
        {
            update_option(LlmsTxt\OPTION, ['enabled' => true, 'summary' => 'Kept.'] + LlmsTxt\settings());
            $before = get_option(LlmsTxt\OPTION);
            State::$probe = self::serving();
            file_put_contents(self::physicalPath(), "# Theirs\n");

            $off = LlmsTxt\set(['enabled' => false]);

            self::assertIsArray($off);
            self::assertFalse($off['enabled']);
            self::assertSame('Kept.', get_option(LlmsTxt\OPTION)['summary']);
            self::assertSame([], State::$fetched, 'switching off checks nothing');

            $item = State::$recorded[0]['items'][0];
            $undone = (State::$strategies[LlmsTxt\STRATEGY])(['snapshot' => $item['before']]);
            self::assertTrue($undone['verified']);
            self::assertSame($before, get_option(LlmsTxt\OPTION));
        }

        public function testAPhysicalFileIsNeverReplaced(): void
        {
            file_put_contents(self::physicalPath(), "# Theirs\n");

            $refused = LlmsTxt\set(['enabled' => true]);

            self::assertInstanceOf(WP_Error::class, $refused);
            self::assertSame('kit_llms_txt_file_exists', $refused->get_error_code());
            self::assertSame("# Theirs\n", file_get_contents(self::physicalPath()));
            self::assertNull(get_option(LlmsTxt\OPTION, null));
            self::assertSame([], State::$recorded);
            self::assertSame('file', LlmsTxt\status()['served_by']);
        }

        public function testAnotherPluginsLlmsTxtIsNotDuplicated(): void
        {
            State::$probe = self::serving();

            $refused = LlmsTxt\set(['enabled' => true]);

            self::assertInstanceOf(WP_Error::class, $refused);
            self::assertSame('kit_llms_txt_served_elsewhere', $refused->get_error_code());
            self::assertStringContainsString('that plugin\'s llms.txt setting', $refused->get_error_message());
            self::assertNull(get_option(LlmsTxt\OPTION, null));
            $status = LlmsTxt\status();
            self::assertSame('other', $status['served_by']);
            self::assertSame(200, $status['other_source']['status']);
        }

        /** The constant would leak into every later test, so this one runs on its own. */
        #[RunInSeparateProcess]
        #[PreserveGlobalState(false)]
        public function testAnSeoPluginNamesItselfInTheRefusal(): void
        {
            define('SLIM_SEO_VER', '4.0.0');
            State::$probe = self::serving();
            $refused = LlmsTxt\set(['enabled' => true]);
            self::assertStringContainsString('Slim SEO', $refused->get_error_message());
            self::assertContains('Slim SEO', $refused->get_error_data()['seo_plugins']);

            // When the check cannot run and an SEO plugin is active, the kit does not guess.
            State::$probe = new \WP_Error('http_request_failed', 'timed out');
            $unverified = LlmsTxt\set(['enabled' => true]);
            self::assertSame('kit_llms_txt_unverified', $unverified->get_error_code());
            self::assertStringContainsString('Slim SEO', $unverified->get_error_message());
        }

        public function testAThemePageOrRedirectIsNotAnotherLlmsTxt(): void
        {
            State::$probe = ['response' => ['code' => 200], 'headers' => ['content-type' => 'text/html; charset=UTF-8'], 'body' => '<html>'];
            self::assertSame('none', LlmsTxt\status()['served_by']);
            State::$probe = ['response' => ['code' => 301], 'headers' => ['content-type' => 'text/plain'], 'body' => ''];
            self::assertIsArray(LlmsTxt\set(['enabled' => true]));
        }

        public function testOnlyTheRootPathIsAnsweredAndTheCheckIsLeftAlone(): void
        {
            update_option(LlmsTxt\OPTION, ['enabled' => true] + LlmsTxt\settings());

            self::assertIsString(LlmsTxt\response_for('/llms.txt', []));
            self::assertIsString(LlmsTxt\response_for('/llms.txt?utm=1', ['utm' => '1']));
            self::assertNull(LlmsTxt\response_for('/llms.txt', [LlmsTxt\PROBE_PARAM => '1']));
            self::assertNull(LlmsTxt\response_for('/blog/llms.txt', []));
            self::assertNull(LlmsTxt\response_for('/llms.txt.bak', []));
            self::assertNull(LlmsTxt\response_for('/', []));
        }

        public function testAnUnchangedSettingRecordsNothing(): void
        {
            $first = LlmsTxt\set(['enabled' => true]);
            $again = LlmsTxt\set(['enabled' => true]);

            self::assertTrue($first['changed']);
            self::assertFalse($again['changed']);
            self::assertCount(1, State::$recorded);
            self::assertInstanceOf(WP_Error::class, LlmsTxt\set([]));
        }

        private static function physicalPath(): string
        {
            return rtrim(ABSPATH, '/\\') . '/llms.txt';
        }

        /** @return array<string, mixed> */
        private static function notFound(): array
        {
            return ['response' => ['code' => 404], 'headers' => ['content-type' => 'text/html; charset=UTF-8'], 'body' => 'Not found'];
        }

        /** @return array<string, mixed> */
        private static function serving(): array
        {
            return ['response' => ['code' => 200], 'headers' => ['content-type' => 'text/plain; charset=utf-8'], 'body' => "# Someone else\n"];
        }

        private static function post(int $id, string $type, string $title, string $content, int $menu_order = 0, string $status = 'publish', string $password = ''): void
        {
            $post = new PasswordPost();
            $post->ID = $id;
            $post->post_type = $type;
            $post->post_status = $status;
            $post->post_title = $title;
            $post->post_content = $content;
            $post->menu_order = $menu_order;
            if ($password !== '') {
                $post->post_password = $password;
            }
            State::$posts[$id] = $post;
        }

        private static function host(): Host
        {
            $ledger = new class implements Ledger {
                public function capture_for(string $ability_name, callable $capture): void
                {
                }

                public function record_items(string $ability_name, array $items, ?string $group = null): array
                {
                    State::$recorded[] = ['ability' => $ability_name, 'items' => $items];
                    return ['group' => 'g', 'change_ids' => ['c' . count(State::$recorded)], 'without_before_image' => 0];
                }

                public function register_strategy(string $type, callable $restore, ?callable $build = null): bool
                {
                    State::$strategies[$type] = $restore;
                    return true;
                }

                public function query(array $filters = []): array
                {
                    return [];
                }

                public function export_row(array $entry): array
                {
                    return $entry;
                }

                public function snapshot_budget(): int
                {
                    return 1_048_576;
                }

                public function download_url(): string
                {
                    return '';
                }
            };
            return new class ($ledger) implements Host {
                public function __construct(private Ledger $ledger)
                {
                }

                public function id(): string
                {
                    return 'test';
                }

                public function can_manage(): bool
                {
                    return true;
                }

                public function is_enabled(): bool
                {
                    return true;
                }

                public function safety_profile(): string
                {
                    return 'developer';
                }

                public function ledger(): Ledger
                {
                    return $this->ledger;
                }

                public function jobs(): Jobs
                {
                    throw new \LogicException('not used');
                }

                public function extension(string $point): mixed
                {
                    return null;
                }

                public function admin_parent_slug(): string
                {
                    return 'tools.php';
                }

                public function confirm_guard(string $ability_name, array $input): bool|WP_Error
                {
                    return true;
                }
            };
        }
    }
}

namespace GoBuildWP\Kits\LlmsTxt {
    use WPPilot\Tests\Unit\Kits\LlmsTxt\State;

    if (!function_exists(__NAMESPACE__ . '\\wp_register_ability')) {
        /** @param array<string, mixed> $args */
        function wp_register_ability(string $name, array $args): mixed
        {
            State::$registered[$name] = $args;
            return \wp_register_ability($name, $args);
        }
    }

    function get_bloginfo(string $show = ''): string
    {
        return match ($show) {
            'name' => State::$name,
            'description' => State::$tagline,
            default => '',
        };
    }

    function post_type_exists(string $post_type): bool
    {
        return $post_type !== 'product' || State::$products;
    }

    /**
     * Type and status filtered; pages in menu order when asked, the rest newest (highest ID)
     * first; posts_per_page applied.
     *
     * @param array<string, mixed> $args
     * @return list<\WP_Post>
     */
    function get_posts(array $args = []): array
    {
        $matches = array_values(array_filter(
            State::$posts,
            static fn(\WP_Post $post): bool => $post->post_type === ($args['post_type'] ?? 'post')
                && $post->post_status === ($args['post_status'] ?? 'publish'),
        ));
        $by_menu = is_array($args['orderby'] ?? null) && isset($args['orderby']['menu_order']);
        usort($matches, static fn(\WP_Post $a, \WP_Post $b): int => $by_menu
            ? [$a->menu_order, $a->ID] <=> [$b->menu_order, $b->ID]
            : $b->ID <=> $a->ID);
        return array_slice($matches, 0, (int) ($args['posts_per_page'] ?? 5));
    }

    function get_permalink(\WP_Post $post): string
    {
        return 'https://example.test/?p=' . $post->ID;
    }

    /** @param array<string, mixed> $args */
    function wp_remote_get(string $url, array $args = []): array|\WP_Error
    {
        State::$fetched[] = $url;
        return State::$probe;
    }

    /** @param array<string, mixed>|\WP_Error $response */
    function wp_remote_retrieve_response_code(array|\WP_Error $response): int
    {
        return is_array($response) ? (int) ($response['response']['code'] ?? 0) : 0;
    }

    /** @param array<string, mixed>|\WP_Error $response */
    function wp_remote_retrieve_header(array|\WP_Error $response, string $header): string
    {
        return is_array($response) ? (string) ($response['headers'][strtolower($header)] ?? '') : '';
    }

    /** @param array<string, mixed>|\WP_Error $response */
    function wp_remote_retrieve_body(array|\WP_Error $response): string
    {
        return is_array($response) ? (string) ($response['body'] ?? '') : '';
    }
}
