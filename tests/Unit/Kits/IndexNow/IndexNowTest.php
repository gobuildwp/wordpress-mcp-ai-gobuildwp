<?php

// SPDX-FileCopyrightText: 2026 GoBuildWP <dev@gobuildwp.com>
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace WPPilot\Tests\Unit\Kits\IndexNow {
    use PHPUnit\Framework\TestCase;
    use WP_Error;
    use GoBuildWP\Kits\IndexNow;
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

        /** @var array<string, mixed>|\WP_Error What fetching the key file returns; null body means "echo the key". */
        public static array|\WP_Error $probe = [];

        public static string $environment = 'production';

        /** @var list<array{time: int, hook: string, args: array<int, mixed>}> */
        public static array $scheduled = [];

        /** @var list<array{url: string, args: array<string, mixed>}> */
        public static array $posted = [];

        /** @var array<string, mixed>|\WP_Error */
        public static array|\WP_Error $answer = [];

        /** @var array<int, array<string, mixed>> */
        public static array $meta = [];
    }

    /** A post row with WordPress's post_password column, which the suite's double leaves out. */
    final class PasswordPost extends \WP_Post
    {
        public string $post_password = '';
    }

    /**
     * The indexnow kit: which saves send which URLs, the throttle, the key file, and that the
     * network is only touched from the cron event.
     */
    final class IndexNowTest extends TestCase
    {
        public static function setUpBeforeClass(): void
        {
            require_once dirname(__DIR__, 3) . '/doubles/admin.php';
            require_once dirname(__DIR__, 4) . '/includes/kits/_runtime/runtime.php';
            $kit = require dirname(__DIR__, 4) . '/includes/kits/indexnow/bootstrap.php';
            Runtime\host(self::host());
            ($kit['boot'])(Runtime\host());
            foreach ($kit['ability_files'] as $file) {
                require_once $file;
            }
        }

        protected function setUp(): void
        {
            Runtime\host(self::host());
            delete_option(IndexNow\OPTION);
            delete_option(IndexNow\LOG_OPTION);
            delete_option('blog_public');
            IndexNow\queue(null, true);
            State::$recorded = [];
            State::$scheduled = [];
            State::$posted = [];
            State::$meta = [];
            State::$environment = 'production';
            State::$probe = ['response' => ['code' => 200], 'body' => null];
            State::$answer = ['response' => ['code' => 202], 'body' => ''];
        }

        protected function tearDown(): void
        {
            delete_option(IndexNow\OPTION);
            delete_option(IndexNow\LOG_OPTION);
            delete_option('blog_public');
            IndexNow\queue(null, true);
        }

        public function testTheAbilitiesAreRegisteredAsDeclared(): void
        {
            $manifest = json_decode((string) file_get_contents(dirname(__DIR__, 4) . '/includes/kits/indexnow/kit.json'), true);
            $names = array_column($manifest['abilities'], 'name');
            self::assertSame(['gobuildwp/indexnow-status', 'gobuildwp/indexnow-configure'], $names);
            foreach ($manifest['abilities'] as $declared) {
                $annotations = State::$registered[$declared['name']]['meta']['annotations'];
                self::assertSame($declared['readonly'], $annotations['readonly'], $declared['name']);
                self::assertSame($declared['destructive'], $annotations['destructive'], $declared['name']);
            }
            self::assertSame(['enabled'], State::$registered['gobuildwp/indexnow-configure']['input_schema']['required']);
            self::assertArrayHasKey(IndexNow\STRATEGY, State::$strategies);
        }

        public function testSwitchingOffWhatWasNeverOnChangesNothing(): void
        {
            $result = IndexNow\configure(['enabled' => false]);

            self::assertFalse($result['changed']);
            self::assertNull(get_option(IndexNow\OPTION, null));
            self::assertSame([], State::$recorded);
        }

        public function testItIsOffByDefaultAndSendsNothing(): void
        {
            $status = IndexNow\status();
            self::assertFalse($status['enabled']);
            self::assertFalse($status['pinging']);
            self::assertSame('disabled', $status['reasons'][0]['code']);
            self::assertNull($status['key_url']);

            IndexNow\on_after_insert_post(1, self::post(1, 'hello'), false, null);
            IndexNow\flush_queue(1000);
            self::assertSame([], State::$scheduled);
            self::assertNull(IndexNow\key_response('/anything.txt'));
        }

        public function testTheShutdownCallbackTakesWhatWordPressPasses(): void
        {
            // do_action('shutdown') hands its callbacks an empty string; flush_queue(?int) hooked
            // directly threw a TypeError at the end of every request on a real site.
            $source = (string) file_get_contents(dirname(__DIR__, 4) . '/includes/kits/indexnow/src/indexnow.php');
            self::assertStringContainsString("add_action('shutdown', __NAMESPACE__ . '\\\\on_shutdown')", $source);

            IndexNow\on_shutdown('');
            self::assertSame([], State::$scheduled);
        }

        public function testEnablingMakesAKeyServedAtTheRootAndRecordsTheChange(): void
        {
            $result = IndexNow\configure(['enabled' => true]);

            self::assertIsArray($result);
            self::assertTrue($result['changed']);
            self::assertTrue($result['pinging']);
            self::assertMatchesRegularExpression('/^[a-f0-9]{32}$/', (string) $result['key']);
            self::assertSame('https://example.test/' . $result['key'] . '.txt', $result['key_url']);
            self::assertSame([], $result['warnings']);
            self::assertSame($result['key'], IndexNow\key_response('/' . $result['key'] . '.txt?x=1'));
            self::assertNull(IndexNow\key_response('/other.txt'));
            self::assertNull(IndexNow\key_response('/sub/' . $result['key'] . '.txt'));

            self::assertCount(1, State::$recorded);
            self::assertSame('gobuildwp/indexnow-configure', State::$recorded[0]['ability']);
            self::assertSame(['type' => IndexNow\STRATEGY, 'existed' => false, 'value' => null], State::$recorded[0]['items'][0]['before']);

            $again = IndexNow\configure(['enabled' => true]);
            self::assertFalse($again['changed']);
            self::assertSame($result['key'], $again['key'], 'the key survives a repeat call');

            $fresh = IndexNow\configure(['enabled' => true, 'regenerate_key' => true]);
            self::assertNotSame($result['key'], $fresh['key']);
        }

        public function testAKeyFileThatIsNotServedRefusesAndChangesNothing(): void
        {
            State::$probe = ['response' => ['code' => 404], 'body' => 'Not found'];

            $result = IndexNow\configure(['enabled' => true]);

            self::assertInstanceOf(WP_Error::class, $result);
            self::assertSame('kit_indexnow_key_not_served', $result->get_error_code());
            self::assertSame(409, $result->get_error_data()['status']);
            self::assertNull(get_option(IndexNow\OPTION, null));
            self::assertSame([], State::$recorded);
        }

        public function testAnUnreachableKeyFileSavesWithAWarning(): void
        {
            State::$probe = new WP_Error('http_request_failed', 'cURL error 7');

            $result = IndexNow\configure(['enabled' => true]);

            self::assertIsArray($result);
            self::assertTrue($result['enabled']);
            self::assertStringContainsString('unverified', $result['warnings'][0]);
        }

        public function testUnknownPostTypesAreRefused(): void
        {
            $result = IndexNow\configure(['enabled' => true, 'post_types' => ['post', 'secret']]);
            self::assertInstanceOf(WP_Error::class, $result);
            self::assertSame('kit_indexnow_bad_post_type', $result->get_error_code());
        }

        public function testANonProductionSiteSavesButWarnsAndNeverQueues(): void
        {
            State::$environment = 'staging';
            $result = IndexNow\configure(['enabled' => true]);

            self::assertTrue($result['enabled']);
            self::assertFalse($result['pinging']);
            self::assertStringContainsString('staging', implode(' ', $result['warnings']));

            IndexNow\on_after_insert_post(1, self::post(1, 'hello'), false, null);
            IndexNow\flush_queue(1000);
            self::assertSame([], State::$scheduled);
        }

        public function testWhichSavesSendWhichUrls(): void
        {
            $settings = ['enabled' => true, 'key' => str_repeat('a', 32), 'post_types' => []];

            self::assertSame(['https://example.test/hello/'], IndexNow\changed_urls(self::post(1, 'hello'), null, $settings), 'first publish');
            self::assertSame(['https://example.test/hello/'], IndexNow\changed_urls(self::post(1, 'hello'), self::post(1, 'hello'), $settings), 'update of a published post');
            self::assertSame(
                ['https://example.test/new-name/', 'https://example.test/old-name/'],
                IndexNow\changed_urls(self::post(1, 'new-name'), self::post(1, 'old-name'), $settings),
                'slug change sends both',
            );
            self::assertSame(['https://example.test/hello/'], IndexNow\changed_urls(self::post(1, 'hello__trashed', 'trash'), self::post(1, 'hello'), $settings), 'trash sends the old URL');
            self::assertSame([], IndexNow\changed_urls(self::post(1, 'hello', 'draft'), null, $settings), 'draft');
            self::assertSame([], IndexNow\changed_urls(self::post(1, 'hello', 'publish', 'secret'), null, $settings), 'non-public type');
            self::assertSame([], IndexNow\changed_urls(self::post(1, 'hello', 'publish', 'revision'), null, $settings), 'revision');

            $locked = self::post(2, 'locked');
            $locked->post_password = 'x';
            self::assertSame([], IndexNow\changed_urls($locked, null, $settings), 'password-protected');

            State::$meta[3] = ['_yoast_wpseo_meta-robots-noindex' => '1'];
            self::assertSame([], IndexNow\changed_urls(self::post(3, 'hidden'), null, $settings), 'Yoast noindex');
            State::$meta[4] = ['rank_math_robots' => ['noindex', 'nofollow']];
            self::assertSame([], IndexNow\changed_urls(self::post(4, 'hidden'), null, $settings), 'Rank Math noindex');
            State::$meta[5] = ['_seopress_robots_index' => 'yes'];
            self::assertSame([], IndexNow\changed_urls(self::post(5, 'hidden'), null, $settings), 'SEOPress noindex');

            $pages_only = ['enabled' => true, 'key' => str_repeat('a', 32), 'post_types' => ['page']];
            self::assertSame([], IndexNow\changed_urls(self::post(1, 'hello'), null, $pages_only), 'type not chosen');
        }

        public function testTheQueueIsThrottledPerUrlAndHandedToCron(): void
        {
            self::enable();

            IndexNow\on_after_insert_post(1, self::post(1, 'hello'), false, null);
            IndexNow\on_after_insert_post(2, self::post(2, 'world'), false, null);
            IndexNow\on_after_insert_post(1, self::post(1, 'hello'), true, self::post(1, 'hello'));
            IndexNow\queue(['https://elsewhere.test/x/']);
            IndexNow\flush_queue(1000);

            self::assertCount(1, State::$scheduled);
            self::assertSame(IndexNow\SEND_HOOK, State::$scheduled[0]['hook']);
            self::assertSame([['https://example.test/hello/', 'https://example.test/world/']], State::$scheduled[0]['args']);
            self::assertSame([], State::$posted, 'a save never makes the request itself');
            self::assertSame([], IndexNow\queue(), 'the queue is emptied');

            IndexNow\on_after_insert_post(1, self::post(1, 'hello'), true, self::post(1, 'hello'));
            IndexNow\flush_queue(1000 + IndexNow\THROTTLE - 1);
            self::assertCount(1, State::$scheduled, 'the same URL inside the window is dropped');

            IndexNow\on_after_insert_post(1, self::post(1, 'hello'), true, self::post(1, 'hello'));
            IndexNow\flush_queue(1000 + IndexNow\THROTTLE);
            self::assertCount(2, State::$scheduled);
            self::assertSame([['https://example.test/hello/']], State::$scheduled[1]['args']);
        }

        public function testDeletingAPublishedPostSendsItsUrl(): void
        {
            self::enable();
            IndexNow\on_before_delete_post(7, self::post(7, 'gone'));
            IndexNow\on_before_delete_post(8, self::post(8, 'gone-draft', 'draft'));
            self::assertSame(['https://example.test/gone/'], IndexNow\queue());
        }

        public function testTheCronEventPostsTheBatchAndLogsTheAnswer(): void
        {
            $key = self::enable();

            IndexNow\send(['https://example.test/hello/']);

            self::assertCount(1, State::$posted);
            self::assertSame(IndexNow\ENDPOINT, State::$posted[0]['url']);
            self::assertSame(
                ['host' => 'example.test', 'key' => $key, 'keyLocation' => 'https://example.test/' . $key . '.txt', 'urlList' => ['https://example.test/hello/']],
                json_decode((string) State::$posted[0]['args']['body'], true),
            );
            $status = IndexNow\status();
            self::assertSame('sent', $status['last_pings'][0]['status']);
            self::assertSame(202, $status['last_pings'][0]['http_status']);

            State::$answer = ['response' => ['code' => 403], 'body' => ''];
            IndexNow\send(['https://example.test/hello/']);
            $latest = IndexNow\status()['last_pings'][0];
            self::assertSame('rejected', $latest['status']);
            self::assertStringContainsString('key', $latest['message']);

            State::$answer = new WP_Error('http_request_failed', 'timed out');
            IndexNow\send(['https://example.test/hello/']);
            self::assertSame('error', IndexNow\status()['last_pings'][0]['status']);
        }

        public function testTheCronEventSendsNothingOnceSwitchedOff(): void
        {
            self::enable();
            IndexNow\configure(['enabled' => false]);

            IndexNow\send(['https://example.test/hello/']);

            self::assertSame([], State::$posted);
            self::assertSame('skipped', IndexNow\status()['last_pings'][0]['status']);
        }

        public function testUndoPutsTheSettingBack(): void
        {
            IndexNow\configure(['enabled' => true]);
            $before = State::$recorded[0]['items'][0]['before'];

            $restored = (State::$strategies[IndexNow\STRATEGY])(['snapshot' => $before]);

            self::assertTrue($restored['verified']);
            self::assertFalse($restored['enabled']);
            self::assertNull(get_option(IndexNow\OPTION, null));
            self::assertInstanceOf(WP_Error::class, IndexNow\restore(['snapshot' => ['type' => 'other']]));
        }

        private static function enable(): string
        {
            $result = IndexNow\configure(['enabled' => true]);
            self::assertIsArray($result);
            return (string) $result['key'];
        }

        private static function post(int $id, string $slug, string $status = 'publish', string $type = 'post'): PasswordPost
        {
            $post = new PasswordPost();
            $post->ID = $id;
            $post->post_name = $slug;
            $post->post_status = $status;
            $post->post_type = $type;
            return $post;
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

namespace GoBuildWP\Kits\IndexNow {
    use WPPilot\Tests\Unit\Kits\IndexNow\State;

    if (!function_exists(__NAMESPACE__ . '\\wp_register_ability')) {
        /** @param array<string, mixed> $args */
        function wp_register_ability(string $name, array $args): mixed
        {
            State::$registered[$name] = $args;
            return \wp_register_ability($name, $args);
        }
    }

    function wp_get_environment_type(): string
    {
        return State::$environment;
    }

    /** @return array<string, string> */
    function get_post_types(array $args = []): array
    {
        return ['post' => 'post', 'page' => 'page', 'attachment' => 'attachment'];
    }

    function post_type_exists(string $post_type): bool
    {
        return in_array($post_type, ['post', 'page', 'attachment', 'revision', 'secret'], true);
    }

    function is_post_type_viewable(string $post_type): bool
    {
        return in_array($post_type, ['post', 'page', 'attachment'], true);
    }

    function get_permalink(\WP_Post $post): string
    {
        return 'https://example.test/' . $post->post_name . '/';
    }

    function get_post_meta(int $post_id, string $key = '', bool $single = false): mixed
    {
        return State::$meta[$post_id][$key] ?? '';
    }

    /** @param array<int, mixed> $args */
    function wp_schedule_single_event(int $timestamp, string $hook, array $args = []): bool
    {
        State::$scheduled[] = ['time' => $timestamp, 'hook' => $hook, 'args' => $args];
        return true;
    }

    /** @param array<string, mixed> $args */
    function wp_safe_remote_post(string $url, array $args = []): array|\WP_Error
    {
        State::$posted[] = ['url' => $url, 'args' => $args];
        return State::$answer;
    }

    /** @param array<string, mixed> $args */
    function wp_remote_get(string $url, array $args = []): array|\WP_Error
    {
        if (is_array(State::$probe) && array_key_exists('body', State::$probe) && State::$probe['body'] === null) {
            $key = (string) (get_option(OPTION, [])['key'] ?? '');
            return ['response' => ['code' => 200], 'body' => $key];
        }
        return State::$probe;
    }

    /** @param array<string, mixed>|\WP_Error $response */
    function wp_remote_retrieve_response_code(array|\WP_Error $response): int
    {
        return is_array($response) ? (int) ($response['response']['code'] ?? 0) : 0;
    }

    /** @param array<string, mixed>|\WP_Error $response */
    function wp_remote_retrieve_body(array|\WP_Error $response): string
    {
        return is_array($response) ? (string) ($response['body'] ?? '') : '';
    }
}
