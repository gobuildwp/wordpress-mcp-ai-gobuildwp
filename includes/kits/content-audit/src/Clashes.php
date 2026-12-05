<?php

// SPDX-FileCopyrightText: 2026 GoBuildWP <dev@gobuildwp.com>
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace WPPilot\Kits\ContentAudit;

if (!defined('ABSPATH')) {
    exit();
}

/**
 * Keyword clashes (cannibalization): published posts whose SEO plugin targets the same focus
 * keyphrase, so they compete for the same searches.
 *
 * Phrases are compared normalised (see normalize()). Posts sharing a primary phrase form a
 * clash group. A phrase that fewer than two posts use as primary, but two or more use as primary
 * or secondary between them, is a secondary overlap: reported separately, lower priority.
 *
 * Bounded: at most max_scan published posts, oldest first in ID order, read in batches of
 * BATCH within a time budget. Posts with no keyphrase are counted, not listed.
 */
final class Clashes
{
    public const MAX_SCAN = 5000;
    public const DEFAULT_SCAN = 1000;
    public const MAX_BUDGET = 20;
    public const DEFAULT_BUDGET = 8;
    public const MAX_GROUPS = 200;
    public const DEFAULT_GROUPS = 50;

    /** Posts listed per group; `posts_total` keeps the full count. */
    public const MAX_GROUP_POSTS = 25;

    private const BATCH = 200;

    public const LABELS = [
        'yoast' => 'Yoast SEO',
        'rank-math' => 'Rank Math',
        'aioseo' => 'All in One SEO',
        'seopress' => 'SEOPress',
        'smartcrawl' => 'SmartCrawl',
        'tsf' => 'The SEO Framework',
        'slim-seo' => 'Slim SEO',
    ];

    /**
     * Where each supported plugin keeps a post's keyphrases, verified in its own code (Yoast SEO
     * 28.5, Rank Math 1.0.280, AIOSEO 5.0.3, SEOPress 10.3, SmartCrawl 3.16.4).
     *
     * - yoast: `_yoast_wpseo_focuskw`, one phrase (WPSEO_Meta). `_yoast_wpseo_focuskeywords`
     *   holds Premium's related keyphrases as a JSON list, of `{keyword, score}` objects
     *   (Premium's shape, as free's term-meta sanitiser documents it) or of plain strings (as
     *   free's SEOPressor importer writes it); both are read.
     * - rank-math: `rank_math_focus_keyword`, comma separated; Rank Math itself takes the first as
     *   the primary (get_primary_keyword(), the %focuskw% variable).
     * - seopress: `_seopress_analysis_target_kw`, comma separated (TargetKeywords::processPut).
     *   SEOPress treats every target keyword alike; the first is taken as primary here.
     * - smartcrawl: `_wds_focus-keywords`, comma separated (Post::load_focus_keywords). The first
     *   is taken as primary here.
     * - aioseo: its own table `{prefix}aioseo_posts`: `focus_keyword` (a string) and
     *   `additional_keywords` (JSON list of `{word, score}`) since 5.0, and the older
     *   `keyphrases` JSON (`focus.keyphrase`, `additional[].keyphrase`). Each side falls back
     *   to `keyphrases` on its own when its column is empty, as AIOSEO's
     *   Post::getKeywordColumnsWithLegacyFallback() does.
     */
    public const PLUGINS = [
        'yoast' => ['fields' => ['_yoast_wpseo_focuskw', '_yoast_wpseo_focuskeywords']],
        'rank-math' => ['fields' => ['rank_math_focus_keyword']],
        'aioseo' => ['fields' => ['focus_keyword', 'additional_keywords', 'keyphrases']],
        'seopress' => ['fields' => ['_seopress_analysis_target_kw']],
        'smartcrawl' => ['fields' => ['_wds_focus-keywords']],
    ];

    /** Active SEO plugins this cannot read, and why. Never guessed at. */
    public const UNSUPPORTED = [
        'tsf' => 'The SEO Framework stores no focus keyphrase (its keyword features are in the separate Focus extension, whose storage has not been verified).',
        'slim-seo' => 'Slim SEO has no focus keyphrase field.',
    ];

    public const NORMALIZATION = 'Phrases are compared after decoding entities and dropping markup, Unicode compatibility normalisation (when the intl extension is present), lower-casing, removing apostrophes, turning every other run of non-letters and non-digits into one space, and a light English plural fold per word (ovens = oven, categories = category; words ending in ss, us or is are kept). The phrase shown is one post\'s phrase as written.';

    public function __construct(private Source $site, private KeyphraseSource $phrases)
    {
    }

    /**
     * @param array{post_types: list<string>, max_scan: int, time_budget: int, max_groups: int, include_secondary: bool, link_ability: string} $options
     * @return array<string, mixed>
     */
    public function find(array $options, ?float $deadline = null): array
    {
        $deadline ??= microtime(true) + $options['time_budget'];
        $active = $this->phrases->active_seo_plugins();
        $plugins = [];
        $unsupported = [];
        foreach ($active as $slug => $label) {
            if (isset(self::PLUGINS[$slug])) {
                $plugins[] = ['slug' => $slug, 'label' => $label, 'fields' => self::PLUGINS[$slug]['fields']];
            } else {
                $unsupported[] = ['slug' => $slug, 'label' => $label, 'reason' => self::UNSUPPORTED[$slug] ?? 'Its keyphrase storage has not been verified, so it is not read.'];
            }
        }
        $notes = [];
        $result = [
            'plugins' => ['read' => $plugins, 'unsupported' => $unsupported],
            'groups' => [],
            'secondary_overlaps' => [],
            'counts' => ['published' => 0, 'scanned' => 0, 'with_keyphrase' => 0, 'without_keyphrase' => 0, 'clash_groups' => 0, 'secondary_overlaps' => 0, 'posts_in_clashes' => 0],
            'truncated' => false,
            'stopped_by' => null,
            'normalization' => self::NORMALIZATION,
            'notes' => [],
        ];
        if ($plugins === []) {
            $notes[] = $active === []
                ? 'No SEO plugin is active, so there are no focus keyphrases to compare.'
                : 'None of the active SEO plugins stores a focus keyphrase this can read; see plugins.unsupported.';
            $result['notes'] = $notes;
            return $result;
        }

        $published = $this->site->count_published($options['post_types']);
        /** @var array<string, array<int, array{phrase: string, fields: list<string>}>> $primary */
        $primary = [];
        /** @var array<string, array<int, array{phrase: string, fields: list<string>}>> $secondary */
        $secondary = [];
        $with = [];
        $scanned = 0;
        $after = 0;
        while ($scanned < $options['max_scan']) {
            if (microtime(true) > $deadline) {
                $result['stopped_by'] = 'time_budget';
                break;
            }
            $ids = $this->site->published_ids($options['post_types'], $after, min(self::BATCH, $options['max_scan'] - $scanned));
            if ($ids === []) {
                break;
            }
            foreach ($plugins as $plugin) {
                foreach ($this->phrases->keyphrase_fields($plugin['slug'], $ids) as $id => $fields) {
                    $parsed = self::parse($plugin['slug'], $fields);
                    $found = self::add($primary, (int) $id, $plugin['slug'], $parsed['primary']);
                    $found = self::add($secondary, (int) $id, $plugin['slug'], $parsed['secondary']) || $found;
                    if ($found) {
                        $with[(int) $id] = true;
                    }
                }
            }
            $scanned += count($ids);
            $after = (int) end($ids);
        }
        if ($result['stopped_by'] === null && $scanned >= $options['max_scan'] && $scanned < $published) {
            $result['stopped_by'] = 'max_scan';
        }
        $result['truncated'] = $result['stopped_by'] !== null;
        if ($result['truncated']) {
            $notes[] = sprintf('Stopped after %d of %d published posts (%s). Posts with higher IDs were not read, so clashes involving them are missing. Raise max_scan or time_budget, or narrow post_types.', $scanned, $published, $result['stopped_by'] === 'max_scan' ? 'the max_scan cap' : 'the time budget');
        }

        // A phrase a post holds as primary is not also counted as its secondary.
        foreach ($secondary as $key => $posts) {
            $secondary[$key] = array_diff_key($posts, $primary[$key] ?? []);
        }
        $groups = [];
        $overlaps = [];
        foreach ($primary as $key => $posts) {
            if (count($posts) >= 2) {
                $groups[] = ['key' => (string) $key, 'primary' => $posts, 'secondary' => $secondary[$key] ?? []];
            }
        }
        foreach ($secondary as $key => $posts) {
            $owners = $primary[$key] ?? [];
            if ($posts !== [] && count($owners) < 2 && count($owners) + count($posts) >= 2) {
                $overlaps[] = ['key' => (string) $key, 'primary' => $owners, 'secondary' => $posts];
            }
        }
        $order = static fn(array $a, array $b): int => [count($b['primary']) + count($b['secondary']), $a['key']] <=> [count($a['primary']) + count($a['secondary']), $b['key']];
        usort($groups, $order);
        usort($overlaps, $order);

        $in_clash = [];
        foreach (array_merge($groups, $options['include_secondary'] ? $overlaps : []) as $group) {
            $in_clash += $group['primary'] + $group['secondary'];
        }
        $result['counts'] = [
            'published' => $published,
            'scanned' => $scanned,
            'with_keyphrase' => count($with),
            'without_keyphrase' => $scanned - count($with),
            'clash_groups' => count($groups),
            'secondary_overlaps' => count($overlaps),
            'posts_in_clashes' => count($in_clash),
        ];

        $groups = array_slice($groups, 0, $options['max_groups']);
        $overlaps = $options['include_secondary'] ? array_slice($overlaps, 0, max(0, $options['max_groups'] - count($groups))) : [];
        $wanted = [];
        foreach (array_merge($groups, $overlaps) as $group) {
            foreach (array_slice(array_keys($group['primary'] + $group['secondary']), 0, self::MAX_GROUP_POSTS) as $id) {
                $wanted[(int) $id] = true;
            }
        }
        $details = $wanted === [] ? [] : $this->phrases->post_details(array_keys($wanted));
        $result['groups'] = array_map(fn(array $g): array => $this->present($g, 'primary', $details, $options['link_ability']), $groups);
        $result['secondary_overlaps'] = array_map(fn(array $g): array => $this->present($g, 'secondary', $details, $options['link_ability']), $overlaps);
        if (count($result['groups']) + count($result['secondary_overlaps']) < $result['counts']['clash_groups'] + ($options['include_secondary'] ? $result['counts']['secondary_overlaps'] : 0)) {
            $notes[] = sprintf('Only the %d largest groups are listed (max_groups); counts has the totals.', $options['max_groups']);
        }
        if ($result['counts']['with_keyphrase'] === 0 && $scanned > 0) {
            $notes[] = 'None of the scanned posts has a focus keyphrase set in the active SEO plugins, so nothing could clash.';
        }
        $result['notes'] = $notes;
        return $result;
    }

    /**
     * Index one post's phrases of one role by their normalised form.
     *
     * @param array<string, array<int, array{phrase: string, fields: list<string>}>> $index
     * @param list<array{phrase: string, field: string}> $entries
     * @return bool Whether any phrase was added.
     */
    private static function add(array &$index, int $id, string $plugin, array $entries): bool
    {
        $added = false;
        foreach ($entries as $entry) {
            $key = self::normalize($entry['phrase']);
            if ($key === '') {
                continue;
            }
            $added = true;
            $field = $plugin . ':' . $entry['field'];
            $index[$key][$id] ??= ['phrase' => $entry['phrase'], 'fields' => []];
            if (!in_array($field, $index[$key][$id]['fields'], true)) {
                $index[$key][$id]['fields'][] = $field;
            }
        }
        return $added;
    }

    /**
     * @param array{key: string, primary: array<int, array{phrase: string, fields: list<string>}>, secondary: array<int, array{phrase: string, fields: list<string>}>} $group
     * @param array<int, array{title: string, type: string, url: string, modified: string}> $details
     * @return array<string, mixed>
     */
    private function present(array $group, string $kind, array $details, string $link_ability): array
    {
        ksort($group['primary']);
        ksort($group['secondary']);
        $all = [];
        foreach (['primary', 'secondary'] as $role) {
            foreach ($group[$role] as $id => $use) {
                $all[] = ['id' => (int) $id, 'role' => $role, 'phrase' => $use['phrase'], 'fields' => $use['fields']];
            }
        }
        $posts = [];
        foreach (array_slice($all, 0, self::MAX_GROUP_POSTS) as $entry) {
            $detail = $details[$entry['id']] ?? ['title' => '', 'type' => '', 'url' => '', 'modified' => ''];
            $posts[] = [
                'id' => $entry['id'],
                'title' => $detail['title'],
                'url' => $detail['url'],
                'type' => $detail['type'],
                'modified' => self::iso($detail['modified']),
                'role' => $entry['role'],
                'keyphrase' => $entry['phrase'],
                'fields' => $entry['fields'],
            ];
        }
        $phrase = $all[0]['phrase'];
        $primary = count($group['primary']);
        if ($kind === 'primary') {
            $next = sprintf(
                '%d published posts have "%s" as their focus keyphrase, so they compete for the same searches. Choose one owner page with the person (the most complete one, or the one already ranking for it). For each of the others, either retarget it to a different, more specific phrase, or merge its content into the owner and redirect its URL there. Then link the remaining posts to the owner with an anchor about the phrase: %s on the owner lists sentences where those links fit. Change nothing until the person agrees.',
                $primary,
                $phrase,
                $link_ability,
            );
        } else {
            $next = sprintf(
                '"%s" is %s on %d posts. Lower priority than a shared focus keyphrase: %s Link the other posts to that page (%s on it lists where), and consider dropping the phrase from the others\' related keyphrases.',
                $phrase,
                $primary === 1 ? 'a secondary keyphrase on some and the focus keyphrase of one' : 'a secondary keyphrase',
                count($all),
                $primary === 1 ? 'the post with it as focus keyphrase is the natural owner.' : 'choose which post should own it.',
                $link_ability,
            );
        }
        return [
            'phrase' => $phrase,
            'normalized' => $group['key'],
            'kind' => $kind,
            'posts_total' => count($all),
            'posts' => $posts,
            'next_step' => $next,
        ];
    }

    private static function iso(string $gmt): string
    {
        $time = $gmt === '' || str_starts_with($gmt, '0000') ? false : strtotime($gmt . ' UTC');
        return $time === false ? '' : gmdate('Y-m-d\TH:i:s\Z', $time);
    }

    /**
     * One plugin's stored fields for one post as its primary and secondary phrases, as written.
     *
     * @param array<string, string> $fields
     * @return array{primary: list<array{phrase: string, field: string}>, secondary: list<array{phrase: string, field: string}>}
     */
    public static function parse(string $plugin, array $fields): array
    {
        $primary = [];
        $secondary = [];
        $text = static fn(mixed $value): string => is_scalar($value) ? trim((string) $value) : '';
        switch ($plugin) {
            case 'yoast':
                $focus = $text($fields['_yoast_wpseo_focuskw'] ?? '');
                if ($focus !== '') {
                    $primary[] = ['phrase' => $focus, 'field' => '_yoast_wpseo_focuskw'];
                }
                $related = json_decode($fields['_yoast_wpseo_focuskeywords'] ?? '', true);
                foreach (is_array($related) ? $related : [] as $item) {
                    $phrase = is_array($item) ? $text($item['keyword'] ?? '') : $text($item);
                    if ($phrase !== '') {
                        $secondary[] = ['phrase' => $phrase, 'field' => '_yoast_wpseo_focuskeywords'];
                    }
                }
                break;
            case 'rank-math':
            case 'seopress':
            case 'smartcrawl':
                $field = self::PLUGINS[$plugin]['fields'][0];
                $list = array_values(array_filter(array_map('trim', explode(',', $text($fields[$field] ?? ''))), static fn(string $p): bool => $p !== ''));
                foreach ($list as $index => $phrase) {
                    if ($index === 0) {
                        $primary[] = ['phrase' => $phrase, 'field' => $field];
                    } else {
                        $secondary[] = ['phrase' => $phrase, 'field' => $field];
                    }
                }
                break;
            case 'aioseo':
                $legacy = json_decode($fields['keyphrases'] ?? '', true);
                $legacy = is_array($legacy) ? $legacy : [];
                $focus = $text($fields['focus_keyword'] ?? '');
                if ($focus !== '') {
                    $primary[] = ['phrase' => $focus, 'field' => 'focus_keyword'];
                } elseif (is_array($legacy['focus'] ?? null) && $text($legacy['focus']['keyphrase'] ?? '') !== '') {
                    $primary[] = ['phrase' => $text($legacy['focus']['keyphrase']), 'field' => 'keyphrases'];
                }
                $additional = json_decode($fields['additional_keywords'] ?? '', true);
                $words = [];
                foreach (is_array($additional) ? $additional : [] as $item) {
                    $word = is_array($item) ? $text($item['word'] ?? '') : '';
                    if ($word !== '') {
                        $words[] = ['phrase' => $word, 'field' => 'additional_keywords'];
                    }
                }
                if ($words === []) {
                    foreach (is_array($legacy['additional'] ?? null) ? $legacy['additional'] : [] as $item) {
                        $word = is_array($item) ? $text($item['keyphrase'] ?? '') : '';
                        if ($word !== '') {
                            $words[] = ['phrase' => $word, 'field' => 'keyphrases'];
                        }
                    }
                }
                $secondary = $words;
                break;
        }
        return ['primary' => $primary, 'secondary' => $secondary];
    }

    /** The form two phrases are compared in; '' for a phrase with no letters or digits. See NORMALIZATION. */
    public static function normalize(string $phrase): string
    {
        $phrase = html_entity_decode(strip_tags($phrase), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        if (class_exists('Normalizer')) {
            $normal = \Normalizer::normalize($phrase, \Normalizer::FORM_KC);
            $phrase = is_string($normal) ? $normal : $phrase;
        }
        $phrase = mb_strtolower($phrase, 'UTF-8');
        $phrase = str_replace(["'", "\u{2019}", "\u{2018}"], '', $phrase);
        $phrase = (string) preg_replace('/[^\p{L}\p{N}]+/u', ' ', $phrase);
        $words = preg_split('/\s+/', trim($phrase), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        return implode(' ', array_map([Linker::class, 'stem'], $words));
    }
}
