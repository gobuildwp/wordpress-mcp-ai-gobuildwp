<?php

// SPDX-FileCopyrightText: 2026 GoBuildWP <dev@gobuildwp.com>
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace WPPilot\Tests\Unit\Kits\ContentAudit;

use PHPUnit\Framework\TestCase;
use WP_Error;
use WPPilot\Kits\ContentAudit\Linker;

/**
 * Internal link suggestions: which posts are related, which sentence carries the link, the anchor
 * as written, and the refusals that keep links pointing only at pages the site serves.
 */
final class LinkerTest extends TestCase
{
    private const TARGET = 10;

    public static function setUpBeforeClass(): void
    {
        require_once dirname(__DIR__, 4) . '/includes/kits/_runtime/runtime.php';
        require_once dirname(__DIR__, 4) . '/includes/kits/content-audit/bootstrap.php';
    }

    public function testRelatedPostsAreRankedWithASentenceAndAnExactAnchor(): void
    {
        $site = self::site();

        $result = (new Linker($site))->suggest(self::options());

        self::assertIsArray($result);
        self::assertSame('ok', $result['served_check']);
        self::assertSame(['https://example.test/sourdough-starter/'], $site->requests, 'only the target is checked over HTTP');
        self::assertSame([5, 1], array_column(array_column($result['suggestions'], 'source'), 'id'), 'more shared terms rank higher');
        self::assertGreaterThan($result['suggestions'][1]['score'], $result['suggestions'][0]['score']);

        $first = $result['suggestions'][1];
        self::assertSame('Every loaf we sell begins with a lively sourdough starter that we feed twice a day.', $first['sentence']);
        self::assertSame('sourdough starter', $first['anchor_text']);
        self::assertStringContainsString($first['anchor_text'], $first['sentence'], 'the anchor is found as written');
        self::assertSame('content', $first['location']);
        self::assertSame('<a href="https://example.test/sourdough-starter/">sourdough starter</a>', $first['link_html']);
        self::assertContains('sourdough', $first['matched_terms']);

        self::assertSame(1, $result['already_linking']);
        self::assertSame(5, $result['scanned'], 'published posts other than the target; the draft is never read');
        self::assertFalse($result['stopped_early']);
        self::assertStringContainsString('1 related posts used the terms only in headings', implode(' ', $result['notes']), 'post 6 has the terms only in headings');
    }

    public function testASentenceThatAlreadyHoldsALinkOrAHeadingIsNeverProposed(): void
    {
        $sentences = Linker::sentences('<h2>Sourdough starter basics</h2><p>Read <a href="/x/">this sourdough starter page</a> first today. A sourdough starter needs flour and water to stay alive.</p>');

        self::assertSame(['A sourdough starter needs flour and water to stay alive.'], $sentences);
    }

    public function testPostsSharingOneWordAreNotRelated(): void
    {
        $linker = new Linker(self::site());
        $terms = ['sourdough' => 3.0, 'starter' => 3.0, 'feed' => 2.0];

        self::assertSame(0.0, $linker->score(['title' => 'Starter pack', 'content' => '<p>A starter pack for new members of the club.</p>', 'builder' => ''], $terms)['score']);
        self::assertGreaterThan(0.0, $linker->score(['title' => 'Bread', 'content' => '<p>Feed the sourdough starter.</p>', 'builder' => ''], $terms)['score']);
    }

    public function testTheScanStopsAtItsCap(): void
    {
        $result = (new Linker(self::site()))->suggest(['max_scan' => 2] + self::options());

        self::assertSame(2, $result['scanned']);
        self::assertTrue($result['stopped_early']);
        self::assertStringContainsString('Stopped after 2 posts', implode(' ', $result['notes']));
    }

    public function testAnExpiredTimeBudgetStopsBeforeReadingAnything(): void
    {
        $result = (new Linker(self::site()))->suggest(self::options(), microtime(true) - 1);

        self::assertSame(0, $result['scanned']);
        self::assertTrue($result['stopped_early']);
        self::assertSame([], $result['suggestions']);
    }

    public function testATargetTheSiteDoesNotServeIsRefused(): void
    {
        $site = self::site();
        $site->posts[self::TARGET]['status'] = 'draft';
        $draft = (new Linker($site))->suggest(self::options());
        self::assertInstanceOf(WP_Error::class, $draft);
        self::assertSame('kit_links_not_public', $draft->get_error_code());

        $site = self::site();
        $site->http['https://example.test/sourdough-starter/'] = 404;
        $missing = (new Linker($site))->suggest(self::options());
        self::assertInstanceOf(WP_Error::class, $missing);
        self::assertSame('kit_links_target_not_served', $missing->get_error_code());

        $site = self::site();
        $site->http['https://example.test/sourdough-starter/'] = 301;
        $site->locations['https://example.test/sourdough-starter/'] = 'https://example.test/starter/';
        $moved = (new Linker($site))->suggest(self::options());
        self::assertInstanceOf(WP_Error::class, $moved);
        self::assertStringContainsString('https://example.test/starter/', $moved->get_error_message());

        $none = (new Linker(self::site()))->suggest(['post_id' => 999] + self::options());
        self::assertInstanceOf(WP_Error::class, $none);
        self::assertSame('kit_links_not_found', $none->get_error_code());
    }

    public function testAnUnreachableSelfCheckStillSuggestsAndSaysSo(): void
    {
        $site = self::site();
        $site->http['https://example.test/sourdough-starter/'] = new WP_Error('http_request_failed', 'loopback blocked');

        $result = (new Linker($site))->suggest(self::options());

        self::assertSame('not_checked', $result['served_check']);
        self::assertNotSame([], $result['suggestions']);
        self::assertStringContainsString('not over HTTP', $result['notes'][0]);
    }

    /** @return array{post_id: int, post_types: list<string>, limit: int, max_scan: int, time_budget: int} */
    private static function options(): array
    {
        return ['post_id' => self::TARGET, 'post_types' => ['post', 'page'], 'limit' => 10, 'max_scan' => 200, 'time_budget' => 8];
    }

    private static function site(): FakeSite
    {
        $site = new FakeSite();
        $site->add(self::TARGET, 'sourdough-starter', '<p>How to make a sourdough starter from flour and water.</p><h2>Feeding your starter</h2><p>Feed the starter daily with equal flour and water. A healthy sourdough starter doubles in a few hours.</p>', 'post');
        $site->posts[self::TARGET]['title'] = 'Sourdough Starter Guide';
        $site->add(1, 'our-bread', '<p>Our bakery opened in 2019.</p><p>Every loaf we sell begins with a lively sourdough starter that we feed twice a day.</p>', 'post');
        $site->posts[1]['title'] = 'Our Bread';
        $site->add(2, 'linked-already', '<p>We wrote a <a href="https://example.test/sourdough-starter/">guide</a> to the sourdough starter and how to feed it with flour.</p>', 'post');
        $site->add(3, 'opening-hours', '<p>The shop is open from seven until three on weekdays, closed on public holidays.</p>', 'page');
        $site->add(4, 'draft-starter', '<p>Draft about a sourdough starter and flour and water feeding.</p>', 'post', 'draft');
        $site->add(5, 'flour-guide', '<p>Strong flour makes a better sourdough loaf, and rye flour wakes a sleepy starter quickly.</p>', 'post');
        $site->add(6, 'starter-headings', '<h2>Sourdough starter</h2><h3>Feeding flour</h3>', 'post');
        return $site;
    }
}
