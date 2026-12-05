<?php

// SPDX-FileCopyrightText: 2026 GoBuildWP <dev@gobuildwp.com>
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace WPPilot\Tests\Unit\Kits\BotAccess;

use PHPUnit\Framework\TestCase;
use WP_Error;
use WPPilot\Kits\BotAccess as B;
use WPPilot\Kits\Runtime;
use WPPilot\Kits\Runtime\Host;
use WPPilot\Kits\Runtime\Jobs;
use WPPilot\Kits\Runtime\Ledger;

/**
 * The bot-access kit: robots.txt read the way RFC 9309 reads it (group merging, the `*`
 * fallback, longest match with Allow winning a tie, wildcards), Cloudflare's managed block, and
 * access-log scans that keep only crawler names, counts and times; and the crawler policy that
 * wppilot/bot-access-configure appends to the virtual robots.txt.
 */
final class BotAccessTest extends TestCase
{
    /** @var array<string, mixed> */
    private static array $kit = [];

    public static function setUpBeforeClass(): void
    {
        require_once dirname(__DIR__, 4) . '/includes/kits/_runtime/runtime.php';
        self::$kit = require dirname(__DIR__, 4) . '/includes/kits/bot-access/bootstrap.php';
        Runtime\host(self::host());
        (self::$kit['boot'])(Runtime\host());
    }

    /** @var list<array{ability: string, items: list<array<string, mixed>>}> */
    private static array $recorded = [];

    /** @var array<string, callable> */
    private static array $strategies = [];

    private static bool|WP_Error $confirm = true;

    protected function setUp(): void
    {
        Runtime\host(self::host());
        delete_option(B\POLICY_OPTION);
        delete_option('blog_public');
        self::$recorded = [];
        self::$confirm = true;
        B\environment(static fn(): array => ['physical_file' => '', 'served_source' => 'none', 'served_content' => '', 'home_path' => '']);
    }

    protected function tearDown(): void
    {
        delete_option(B\POLICY_OPTION);
        delete_option('blog_public');
    }

    public function testTheKitDeclaresAReportAndAConfigureAbility(): void
    {
        $manifest = json_decode((string) file_get_contents(dirname(__DIR__, 4) . '/includes/kits/bot-access/kit.json'), true);
        self::assertSame(['wppilot/bot-access-report', 'wppilot/bot-access-configure'], array_column($manifest['abilities'], 'name'));
        self::assertTrue($manifest['abilities'][0]['readonly']);
        self::assertFalse($manifest['abilities'][0]['destructive']);
        self::assertFalse($manifest['abilities'][1]['readonly']);
        self::assertTrue($manifest['abilities'][1]['destructive']);
        self::assertSame('restore:' . B\POLICY_STRATEGY, $manifest['abilities'][1]['ledger']);
        self::assertCount(2, self::$kit['ability_files']);
        self::assertArrayHasKey(B\POLICY_STRATEGY, self::$strategies);
    }

    public function testAnEmptyPolicyAddsNothingToRobotsTxt(): void
    {
        self::assertSame('', B\render_policy(B\policy()));
        self::assertSame(B\core_robots(), apply_filters('robots_txt', B\core_robots(), true));
    }

    public function testBlockingTrainingNamesEveryTrainingCrawlerAndLeavesSearchIn(): void
    {
        $policy = B\normalise_policy(['groups' => ['ai_training' => 'block'], 'disallow' => ['/private/']]);
        $block = B\render_policy($policy);

        self::assertStringStartsWith(B\POLICY_MARKER . "\nUser-agent: GPTBot\nUser-agent: ClaudeBot\n", $block);
        self::assertStringContainsString("User-agent: Bytespider\nDisallow: /\n\nUser-agent: *\nDisallow: /private/\n", $block);
        self::assertStringNotContainsString('Googlebot', $block);
        self::assertStringNotContainsString('OAI-SearchBot', $block);

        $verdicts = array_column(B\crawler_verdicts($policy, B\would_serve($policy)), 'robots', 'name');
        self::assertSame('blocked', $verdicts['GPTBot']);
        self::assertSame('blocked', $verdicts['Google-Extended']);
        self::assertSame('partial', $verdicts['Googlebot'], 'only /wp-admin/ and /private/ are closed');
        self::assertSame('partial', $verdicts['ChatGPT-User'], 'assistant fetches belong to the ai_search group');
    }

    public function testDisallowPathsThatCouldHideTheSiteAreRefused(): void
    {
        self::assertNull(B\disallow_refusal('/private/'));
        self::assertNull(B\disallow_refusal('/*.pdf$'));
        self::assertNotNull(B\disallow_refusal('private/'));
        self::assertNotNull(B\disallow_refusal('/a b'));
        self::assertNotNull(B\disallow_refusal('/x#y'));
        self::assertNotNull(B\disallow_refusal('/' . str_repeat('a', B\MAX_DISALLOW_LENGTH)));
        self::assertStringContainsString('home page', (string) B\disallow_refusal('/'));
        self::assertStringContainsString('home page', (string) B\disallow_refusal('/*'));

        $result = B\configure(['disallow' => ['/'], 'confirm' => true]);
        self::assertInstanceOf(WP_Error::class, $result);
        self::assertSame('kit_bot_access_bad_path', $result->get_error_code());
    }

    public function testADryRunShowsTheRobotsTxtAndSavesNothing(): void
    {
        $result = B\configure(['groups' => ['search' => 'block'], 'dry_run' => true]);

        self::assertTrue($result['dry_run']);
        self::assertTrue($result['changed']);
        self::assertTrue($result['effective']);
        self::assertStringContainsString("User-agent: Googlebot\n", $result['robots_txt']);
        self::assertStringContainsString('drop out of Google', $result['warnings'][0]);
        self::assertNull(get_option(B\POLICY_OPTION, null));
        self::assertSame([], self::$recorded);
    }

    public function testAWriteNeedsConfirmation(): void
    {
        self::$confirm = new WP_Error('confirm_required', 'confirm');
        $result = B\configure(['groups' => ['ai_training' => 'block']]);
        self::assertInstanceOf(WP_Error::class, $result);
        self::assertNull(get_option(B\POLICY_OPTION, null));
    }

    public function testAWriteIsServedRecordedAndUndone(): void
    {
        $result = B\configure(['groups' => ['ai_training' => 'block'], 'confirm' => true]);

        self::assertTrue($result['changed']);
        self::assertTrue($result['verified']);
        self::assertSame('c1', $result['change_id']);
        self::assertStringContainsString("User-agent: GPTBot\n", (string) apply_filters('robots_txt', B\core_robots(), true));
        self::assertSame(['type' => B\POLICY_STRATEGY, 'existed' => false, 'value' => null], self::$recorded[0]['items'][0]['before']);

        $again = B\configure(['groups' => ['ai_training' => 'block'], 'confirm' => true]);
        self::assertFalse($again['changed']);
        self::assertCount(1, self::$recorded);

        $undone = (self::$strategies[B\POLICY_STRATEGY])(['snapshot' => self::$recorded[0]['items'][0]['before']]);
        self::assertTrue($undone['verified']);
        self::assertNull(get_option(B\POLICY_OPTION, null));
        self::assertStringNotContainsString(B\POLICY_MARKER, (string) apply_filters('robots_txt', B\core_robots(), true));
    }

    public function testRulesCrawlersWouldNeverReadAreRefused(): void
    {
        $cases = [
            'physical_file' => ['physical_file' => '/var/www/robots.txt', 'served_source' => 'none', 'served_content' => '', 'home_path' => ''],
            'cloudflare_managed' => ['physical_file' => '', 'served_source' => 'http', 'served_content' => "# BEGIN Cloudflare Managed content\nUser-agent: GPTBot\nDisallow: /\n# END Cloudflare Managed Content\n", 'home_path' => ''],
            'not_at_root' => ['physical_file' => '', 'served_source' => 'none', 'served_content' => '', 'home_path' => '/blog'],
        ];
        foreach ($cases as $code => $env) {
            B\environment(static fn(): array => $env);

            $preview = B\configure(['groups' => ['ai_training' => 'block'], 'dry_run' => true]);
            self::assertFalse($preview['effective'], $code);
            self::assertSame($code, $preview['blockers'][0]['code']);

            $result = B\configure(['groups' => ['ai_training' => 'block'], 'confirm' => true]);
            self::assertInstanceOf(WP_Error::class, $result, $code);
            self::assertSame('kit_bot_access_not_effective', $result->get_error_code());
            self::assertNull(get_option(B\POLICY_OPTION, null), $code);
        }
    }

    public function testANamedGroupOverridesTheStarGroup(): void
    {
        $groups = B\parse_robots("User-agent: *\nDisallow: /wp-admin/\n\nUser-agent: GPTBot\nDisallow: /\n");

        self::assertSame('blocked', B\evaluate($groups, 'GPTBot')['access']);
        self::assertSame('gptbot', B\evaluate($groups, 'GPTBot')['group']);
        self::assertSame('partial', B\evaluate($groups, 'ClaudeBot')['access']);
        self::assertSame('*', B\evaluate($groups, 'ClaudeBot')['group']);
    }

    public function testConsecutiveUserAgentsShareOneGroupAndCaseIsIgnored(): void
    {
        $groups = B\parse_robots("user-agent: ClaudeBot\nUSER-AGENT: perplexitybot # both\ndisallow: /\nSitemap: https://example.com/sitemap.xml\n");

        self::assertCount(1, $groups);
        self::assertSame('blocked', B\evaluate($groups, 'ClaudeBot')['access']);
        self::assertSame('blocked', B\evaluate($groups, 'PerplexityBot')['access']);
        self::assertSame('allowed', B\evaluate($groups, 'Googlebot')['access'], 'no * group: everything else is allowed');
    }

    public function testLongestMatchWinsAndAllowWinsATie(): void
    {
        self::assertSame('partial', B\evaluate(B\parse_robots("User-agent: *\nDisallow: /\nAllow: /\n"), 'Bingbot')['access']);
        self::assertSame('partial', B\evaluate(B\parse_robots("User-agent: *\nDisallow: /\nAllow: /$\n"), 'Bingbot')['access'], 'Allow: /$ is longer and opens the home page');
        self::assertSame('blocked', B\evaluate(B\parse_robots("User-agent: *\nDisallow: /*\n"), 'Bingbot')['access']);
        self::assertSame('allowed', B\evaluate(B\parse_robots("User-agent: *\nDisallow:\n"), 'Bingbot')['access'], 'an empty Disallow allows everything');
    }

    public function testRepeatedGroupsForOneAgentAreMerged(): void
    {
        $groups = B\parse_robots("User-agent: Googlebot\nDisallow: /private/\n\nUser-agent: Bingbot\nAllow: /\n\nUser-agent: Googlebot\nDisallow: /\n");

        self::assertSame('blocked', B\evaluate($groups, 'Googlebot')['access']);
        self::assertSame(2, B\evaluate($groups, 'Googlebot')['disallow_rules']);
    }

    public function testWordPressDefaultRobotsLeaveEveryCrawlerIn(): void
    {
        $groups = B\parse_robots("User-agent: *\nDisallow: /wp-admin/\nAllow: /wp-admin/admin-ajax.php\n");

        foreach (B\crawlers() as $crawler) {
            self::assertNotSame('blocked', B\evaluate($groups, $crawler['token'])['access'], $crawler['token']);
        }
    }

    public function testCloudflareManagedBlockIsRecognised(): void
    {
        self::assertTrue(B\cloudflare_managed("# BEGIN Cloudflare Managed content\nUser-agent: GPTBot\nDisallow: /\n# END Cloudflare Managed Content\n"));
        self::assertFalse(B\cloudflare_managed("User-agent: *\nDisallow:\n"));
    }

    public function testLogScanKeepsOnlyNamesCountsAndTimes(): void
    {
        $seen = B\scan_log_lines([
            '203.0.113.9 - - [10/Oct/2026:13:55:36 +0000] "GET /secret-page/ HTTP/1.1" 200 512 "-" "Mozilla/5.0 AppleWebKit/537.36 (KHTML, like Gecko; compatible; GPTBot/1.2; +https://openai.com/gptbot)"',
            '203.0.113.9 - - [11/Oct/2026:09:00:00 +0200] "GET / HTTP/1.1" 200 512 "-" "Mozilla/5.0 (compatible; GPTBot/1.2)"',
            '198.51.100.4 - - [11/Oct/2026:10:00:00 +0000] "GET / HTTP/1.1" 200 512 "-" "Mozilla/5.0 (compatible; ClaudeBot/1.0; +claudebot@anthropic.com)"',
            '198.51.100.5 - - [11/Oct/2026:10:00:01 +0000] "GET / HTTP/1.1" 200 512 "-" "Mozilla/5.0 (Windows NT 10.0)"',
        ]);

        self::assertSame(['hits' => 2, 'last_seen' => '2026-10-11T07:00:00Z'], $seen['GPTBot']);
        self::assertSame(1, $seen['ClaudeBot']['hits']);
        self::assertCount(2, $seen);
        self::assertStringNotContainsString('203.0.113.9', (string) json_encode($seen));
        self::assertStringNotContainsString('secret-page', (string) json_encode($seen));
    }

    public function testTailDropsTheCutFirstLine(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'bot');
        file_put_contents($file, "first line that gets cut\nsecond\nthird\n");
        try {
            self::assertSame(['second', 'third'], B\tail_lines($file, 16));
            self::assertSame(['first line that gets cut', 'second', 'third'], B\tail_lines($file, 1000));
        } finally {
            unlink($file);
        }
    }

    public function testLogPathsComeFromFixedLocationsAndTheFilterOnly(): void
    {
        add_filter(B\LOG_PATHS_FILTER, static fn(array $paths): array => array_merge($paths, ['/srv/custom/access.log', 42]));
        try {
            $paths = B\log_candidates();
        } finally {
            remove_all_filters(B\LOG_PATHS_FILTER);
        }

        self::assertContains('/srv/custom/access.log', $paths);
        self::assertContains('/var/log/nginx/access.log', $paths);
        foreach ($paths as $path) {
            self::assertIsString($path);
        }
    }

    private static function host(): Host
    {
        $ledger = new class implements Ledger {
            public function capture_for(string $ability_name, callable $capture): void
            {
            }

            public function record_items(string $ability_name, array $items, ?string $group = null): array
            {
                BotAccessTest::recorded($ability_name, $items);
                return ['group' => 'g', 'change_ids' => ['c' . BotAccessTest::recordedCount()], 'without_before_image' => 0];
            }

            public function register_strategy(string $type, callable $restore, ?callable $build = null): bool
            {
                BotAccessTest::strategy($type, $restore);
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
                return BotAccessTest::confirmAnswer();
            }
        };
    }

    /** @param list<array<string, mixed>> $items */
    public static function recorded(string $ability, array $items): void
    {
        self::$recorded[] = ['ability' => $ability, 'items' => $items];
    }

    public static function recordedCount(): int
    {
        return count(self::$recorded);
    }

    public static function strategy(string $type, callable $restore): void
    {
        self::$strategies[$type] = $restore;
    }

    public static function confirmAnswer(): bool|WP_Error
    {
        return self::$confirm;
    }
}
