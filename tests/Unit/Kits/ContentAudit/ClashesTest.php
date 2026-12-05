<?php

// SPDX-FileCopyrightText: 2026 GoBuildWP <dev@gobuildwp.com>
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace WPPilot\Tests\Unit\Kits\ContentAudit;

use PHPUnit\Framework\TestCase;
use WPPilot\Kits\ContentAudit\Clashes;

/**
 * Keyword clashes: each SEO plugin's stored keyphrases parsed as written, phrases compared in one
 * normal form, primary clashes kept apart from secondary overlaps, and the caps that bound a scan.
 */
final class ClashesTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        require_once dirname(__DIR__, 4) . '/includes/kits/_runtime/runtime.php';
        require_once dirname(__DIR__, 4) . '/includes/kits/content-audit/bootstrap.php';
        require_once __DIR__ . '/FakeSite.php';
    }

    public function testEachPluginsStorageIsParsedIntoPrimaryAndSecondaryPhrases(): void
    {
        $yoast = Clashes::parse('yoast', [
            '_yoast_wpseo_focuskw' => ' Sourdough Starter ',
            '_yoast_wpseo_focuskeywords' => '[{"keyword":"rye starter","score":"good"},{"keyword":"","score":"na"}]',
        ]);
        self::assertSame([['phrase' => 'Sourdough Starter', 'field' => '_yoast_wpseo_focuskw']], $yoast['primary']);
        self::assertSame([['phrase' => 'rye starter', 'field' => '_yoast_wpseo_focuskeywords']], $yoast['secondary']);
        self::assertSame(['levain'], array_column(Clashes::parse('yoast', ['_yoast_wpseo_focuskeywords' => '["levain"]'])['secondary'], 'phrase'), 'plain string lists are read too');
        self::assertSame(['primary' => [], 'secondary' => []], Clashes::parse('yoast', ['_yoast_wpseo_focuskeywords' => 'not json']));

        foreach (['rank-math' => 'rank_math_focus_keyword', 'seopress' => '_seopress_analysis_target_kw', 'smartcrawl' => '_wds_focus-keywords'] as $plugin => $field) {
            $parsed = Clashes::parse($plugin, [$field => 'bread oven, , pizza oven ,wood fired']);
            self::assertSame(['bread oven'], array_column($parsed['primary'], 'phrase'), $plugin);
            self::assertSame(['pizza oven', 'wood fired'], array_column($parsed['secondary'], 'phrase'), $plugin);
            self::assertSame([$field], array_values(array_unique(array_column(array_merge($parsed['primary'], $parsed['secondary']), 'field'))), $plugin);
        }

        $aioseo = Clashes::parse('aioseo', [
            'focus_keyword' => 'cast iron',
            'additional_keywords' => '[{"word":"skillet","score":0},{"word":""}]',
            'keyphrases' => '{"focus":{"keyphrase":"old focus"},"additional":[{"keyphrase":"old extra"}]}',
        ]);
        self::assertSame([['phrase' => 'cast iron', 'field' => 'focus_keyword']], $aioseo['primary']);
        self::assertSame([['phrase' => 'skillet', 'field' => 'additional_keywords']], $aioseo['secondary']);

        $legacy = Clashes::parse('aioseo', [
            'focus_keyword' => '',
            'keyphrases' => '{"focus":{"keyphrase":"old focus"},"additional":[{"keyphrase":"old extra"}]}',
        ]);
        self::assertSame([['phrase' => 'old focus', 'field' => 'keyphrases']], $legacy['primary'], 'each side falls back to the legacy column');
        self::assertSame([['phrase' => 'old extra', 'field' => 'keyphrases']], $legacy['secondary']);

        self::assertSame(['primary' => [], 'secondary' => []], Clashes::parse('tsf', ['anything' => 'x']), 'an unsupported plugin parses to nothing');
    }

    public function testPhrasesAreComparedIgnoringCasePunctuationApostrophesAndPlurals(): void
    {
        self::assertSame(Clashes::normalize('Best Pizza Ovens!'), Clashes::normalize('best pizza-oven'));
        self::assertSame(Clashes::normalize("Baker's Guide"), Clashes::normalize('bakers guide'));
        self::assertSame(Clashes::normalize('Baker’s guide'), Clashes::normalize("baker's GUIDE"));
        self::assertSame(Clashes::normalize('<b>Bread</b> &amp; Butter'), Clashes::normalize('bread butter'));
        self::assertNotSame(Clashes::normalize('bread oven'), Clashes::normalize('pizza oven'));
        self::assertSame('', Clashes::normalize(' -- '));
    }

    public function testPostsSharingAFocusKeyphraseAreGroupedAndSecondaryOverlapsListedApart(): void
    {
        $site = self::site(6);
        $site->seoPlugins = ['yoast' => 'Yoast SEO', 'tsf' => 'The SEO Framework'];
        $site->keyphrases['yoast'] = [
            1 => ['_yoast_wpseo_focuskw' => 'Sourdough Starters'],
            2 => ['_yoast_wpseo_focuskw' => 'sourdough starter', '_yoast_wpseo_focuskeywords' => '[{"keyword":"Rye Bread"}]'],
            3 => ['_yoast_wpseo_focuskw' => 'Rye bread', '_yoast_wpseo_focuskeywords' => '["sourdough starter"]'],
            4 => ['_yoast_wpseo_focuskeywords' => '["rye breads"]'],
        ];

        $result = (new Clashes($site, $site))->find(self::options());

        self::assertSame(['yoast'], array_column($result['plugins']['read'], 'slug'));
        self::assertSame(['tsf'], array_column($result['plugins']['unsupported'], 'slug'));
        self::assertSame(Clashes::UNSUPPORTED['tsf'], $result['plugins']['unsupported'][0]['reason']);

        self::assertCount(1, $result['groups']);
        $group = $result['groups'][0];
        self::assertSame('primary', $group['kind']);
        self::assertSame('sourdough starter', $group['normalized']);
        self::assertSame(3, $group['posts_total'], 'the post with it as a related keyphrase is listed too, as secondary');
        self::assertSame([1, 2, 3], array_column($group['posts'], 'id'));
        self::assertSame(['primary', 'primary', 'secondary'], array_column($group['posts'], 'role'));
        $first = $group['posts'][0];
        self::assertSame('Sourdough Starters', $first['keyphrase'], 'the phrase as written');
        self::assertSame(['yoast:_yoast_wpseo_focuskw'], $first['fields']);
        self::assertSame('Post1', $first['title']);
        self::assertSame('post', $first['type']);
        self::assertSame('https://example.test/post1/', $first['url']);
        self::assertSame('2026-11-02T10:00:00Z', $first['modified']);
        self::assertStringContainsString('test/suggest-internal-links', $group['next_step']);
        self::assertStringContainsString('owner', $group['next_step']);

        self::assertCount(1, $result['secondary_overlaps'], 'rye bread: one focus owner, two related');
        $overlap = $result['secondary_overlaps'][0];
        self::assertSame('secondary', $overlap['kind']);
        self::assertSame([3, 2, 4], array_column($overlap['posts'], 'id'), 'the owner first');
        self::assertStringContainsString('natural owner', $overlap['next_step']);

        self::assertSame(['published' => 6, 'scanned' => 6, 'with_keyphrase' => 4, 'without_keyphrase' => 2, 'clash_groups' => 1, 'secondary_overlaps' => 1, 'posts_in_clashes' => 4], $result['counts']);
        self::assertFalse($result['truncated']);
        self::assertNull($result['stopped_by']);
        self::assertSame(Clashes::NORMALIZATION, $result['normalization']);
        self::assertStringNotContainsString('Post5', (string) json_encode($result), 'posts without a keyphrase are counted, not listed');

        $without = (new Clashes($site, $site))->find(['include_secondary' => false] + self::options());
        self::assertSame([], $without['secondary_overlaps']);
        self::assertSame(1, $without['counts']['secondary_overlaps'], 'still counted');
        self::assertSame(3, $without['counts']['posts_in_clashes']);
    }

    public function testTheSamePhraseInTwoPluginsIsOnePostEntryWithBothFields(): void
    {
        $site = self::site(2);
        $site->seoPlugins = ['yoast' => 'Yoast SEO', 'rank-math' => 'Rank Math'];
        $site->keyphrases['yoast'][1] = ['_yoast_wpseo_focuskw' => 'Pizza Oven'];
        $site->keyphrases['rank-math'][1] = ['rank_math_focus_keyword' => 'pizza ovens,brick'];

        $alone = (new Clashes($site, $site))->find(self::options());
        self::assertSame([], $alone['groups'], 'one post in two plugins is not a clash');
        self::assertSame(1, $alone['counts']['with_keyphrase']);

        $site->keyphrases['rank-math'][2] = ['rank_math_focus_keyword' => 'Pizza oven'];
        $result = (new Clashes($site, $site))->find(self::options());
        self::assertCount(1, $result['groups']);
        self::assertSame(['yoast:_yoast_wpseo_focuskw', 'rank-math:rank_math_focus_keyword'], $result['groups'][0]['posts'][0]['fields']);
        self::assertSame(2, $result['groups'][0]['posts_total']);
    }

    public function testNoReadablePluginIsReportedWithoutReadingAnything(): void
    {
        $site = self::site(3);

        $none = (new Clashes($site, $site))->find(self::options());
        self::assertSame([], $none['plugins']['read']);
        self::assertStringContainsString('No SEO plugin is active', $none['notes'][0]);
        self::assertSame(0, $none['counts']['scanned']);

        $site->seoPlugins = ['tsf' => 'The SEO Framework', 'slim-seo' => 'Slim SEO', 'other' => 'Other SEO'];
        $unsupported = (new Clashes($site, $site))->find(self::options());
        self::assertSame(['tsf', 'slim-seo', 'other'], array_column($unsupported['plugins']['unsupported'], 'slug'));
        self::assertStringContainsString('not been verified', $unsupported['plugins']['unsupported'][2]['reason'], 'an unknown plugin is never guessed at');
        self::assertStringContainsString('plugins.unsupported', $unsupported['notes'][0]);
        self::assertSame([], $site->keyphraseReads);
    }

    public function testScanStopsAtMaxScanAndAtTheDeadline(): void
    {
        $site = self::site(450);
        $site->seoPlugins = ['seopress' => 'SEOPress'];
        foreach ([1, 2, 449, 450] as $id) {
            $site->keyphrases['seopress'][$id] = ['_seopress_analysis_target_kw' => $id < 100 ? 'early' : 'late'];
        }

        $capped = (new Clashes($site, $site))->find(['max_scan' => 300] + self::options());
        self::assertTrue($capped['truncated']);
        self::assertSame('max_scan', $capped['stopped_by']);
        self::assertSame(300, $capped['counts']['scanned']);
        self::assertSame(['early'], array_column($capped['groups'], 'normalized'), 'posts past the cap are not read');
        self::assertSame([200, 100], array_map(static fn(array $read): int => count($read['ids']), $site->keyphraseReads), 'read in batches');
        self::assertStringContainsString('Stopped after 300 of 450', implode(' ', $capped['notes']));

        $full = (new Clashes($site, $site))->find(self::options());
        self::assertFalse($full['truncated']);
        self::assertSame(['early', 'late'], array_column($full['groups'], 'normalized'), 'equal sizes sort by phrase');

        $site->keyphraseReads = [];
        $late = (new Clashes($site, $site))->find(self::options(), microtime(true) - 1);
        self::assertTrue($late['truncated']);
        self::assertSame('time_budget', $late['stopped_by']);
        self::assertSame(0, $late['counts']['scanned']);
        self::assertSame([], $site->keyphraseReads);
    }

    public function testMaxGroupsListsTheLargestAndCountsTheRest(): void
    {
        $site = self::site(7);
        $site->seoPlugins = ['smartcrawl' => 'SmartCrawl'];
        foreach ([1 => 'small', 2 => 'small', 3 => 'big', 4 => 'big', 5 => 'big', 6 => 'tiny', 7 => 'tiny, small'] as $id => $phrase) {
            $site->keyphrases['smartcrawl'][$id] = ['_wds_focus-keywords' => $phrase];
        }

        $result = (new Clashes($site, $site))->find(['max_groups' => 1] + self::options());

        self::assertSame(['big'], array_column($result['groups'], 'normalized'));
        self::assertSame([], $result['secondary_overlaps'], 'overlaps share the max_groups budget');
        self::assertSame(3, $result['counts']['clash_groups']);
        self::assertStringContainsString('Only the 1 largest groups', implode(' ', $result['notes']));

        $all = (new Clashes($site, $site))->find(self::options());
        self::assertSame(['big', 'small', 'tiny'], array_column($all['groups'], 'normalized'), 'small ties big on three posts (two focus, one secondary); ties sort by phrase');
        self::assertSame(['primary', 'primary', 'secondary'], array_column($all['groups'][1]['posts'], 'role'));
    }

    private static function site(int $posts): FakeSite
    {
        $site = new FakeSite();
        for ($id = 1; $id <= $posts; $id++) {
            $site->add($id, 'post' . $id, '', 'post');
        }
        return $site;
    }

    /** @return array{post_types: list<string>, max_scan: int, time_budget: int, max_groups: int, include_secondary: bool, link_ability: string} */
    private static function options(): array
    {
        return ['post_types' => ['post', 'page'], 'max_scan' => 1000, 'time_budget' => 8, 'max_groups' => 50, 'include_secondary' => true, 'link_ability' => 'test/suggest-internal-links'];
    }
}
