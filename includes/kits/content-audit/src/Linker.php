<?php

// SPDX-FileCopyrightText: 2026 GoBuildWP <dev@gobuildwp.com>
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace WPPilot\Kits\ContentAudit;

use WP_Error;

if (!defined('ABSPATH')) {
    exit();
}

/**
 * Internal link suggestions: which published posts should link to a target post, from which
 * sentence, with which words as the anchor.
 *
 * Relevance is shared vocabulary, weighted: a term in the target's title counts three times, one
 * in its headings twice, a frequent body term once. A source scores by the weighted target terms
 * its title and body use. The anchor is the run of target terms (stop words allowed inside) in
 * one sentence of the source's own text, returned exactly as written there so it can be found
 * and wrapped. Sentences already holding a link, and headings, are never proposed.
 *
 * Bounded: at most max_scan posts, newest first, and a time budget. The target's URL is its
 * permalink, offered only when the post is public and, where the server can ask itself, answers
 * 200.
 */
final class Linker
{
    public const MAX_SCAN = 1000;
    public const DEFAULT_SCAN = 200;
    public const MAX_LIMIT = 20;
    public const MAX_BUDGET = 20;

    /** Longest anchor, in words. */
    private const ANCHOR_WORDS = 5;

    /** Target terms kept for matching. */
    private const TERMS = 25;

    private const STOPWORDS = [
        'about', 'above', 'after', 'again', 'against', 'all', 'also', 'and', 'any', 'are', 'because', 'been', 'before',
        'being', 'below', 'between', 'both', 'but', 'can', 'could', 'did', 'does', 'doing', 'down', 'during', 'each',
        'even', 'every', 'few', 'for', 'from', 'further', 'get', 'got', 'had', 'has', 'have', 'having', 'her', 'here',
        'hers', 'him', 'his', 'how', 'into', 'its', 'just', 'like', 'make', 'many', 'more', 'most', 'much', 'must',
        'not', 'now', 'off', 'once', 'one', 'only', 'other', 'our', 'ours', 'out', 'over', 'own', 'same', 'see', 'she',
        'should', 'some', 'such', 'than', 'that', 'the', 'their', 'theirs', 'them', 'then', 'there', 'these', 'they',
        'this', 'those', 'through', 'too', 'under', 'until', 'use', 'used', 'using', 'very', 'was', 'way', 'well',
        'were', 'what', 'when', 'where', 'which', 'while', 'who', 'whom', 'why', 'will', 'with', 'would', 'you', 'your',
        'yours', 'yourself', 'may', 'might', 'new', 'via', 'per', 'etc', 'yet', 'let', 'lets', 'two', 'three',
    ];

    public function __construct(private Source $source)
    {
    }

    /**
     * @param array{post_id: int, post_types: list<string>, limit: int, max_scan: int, time_budget: int} $options
     * @return array<string, mixed>|WP_Error
     */
    public function suggest(array $options, ?float $deadline = null): array|WP_Error
    {
        $target_id = $options['post_id'];
        $target = $this->source->post($target_id);
        if ($target === null) {
            return new WP_Error('kit_links_not_found', sprintf('No post has id %d.', $target_id), ['status' => 404]);
        }
        if (!$this->source->is_public($target_id) || $target['url'] === '') {
            return new WP_Error('kit_links_not_public', sprintf('Post %d is not published and public (it may be a draft, private or password protected), so nothing should link to it yet.', $target_id), ['status' => 409]);
        }
        $notes = [];
        $served = $this->source->head($target['url'], 5);
        if ($served instanceof WP_Error) {
            $served_check = 'not_checked';
            $notes[] = 'The server could not request its own page, so the target URL was checked as published and public only, not over HTTP.';
        } elseif ($served['status'] !== 200) {
            return new WP_Error(
                'kit_links_target_not_served',
                $served['status'] >= 300 && $served['status'] < 400
                    ? sprintf('%s redirects (HTTP %d) to %s. Link to the final page instead.', $target['url'], $served['status'], $served['location'])
                    : sprintf('%s answers HTTP %d, so links to it would not work.', $target['url'], $served['status']),
                ['status' => 409, 'http_status' => $served['status']],
            );
        } else {
            $served_check = 'ok';
        }

        $terms = $this->target_terms($target);
        if (count($terms) < 2) {
            return new WP_Error('kit_links_no_terms', 'The target has too little text (title, headings and body) to find related posts by.', ['status' => 409]);
        }
        $title_phrase = implode(' ', array_map([self::class, 'stem'], self::words($target['title'])));

        $deadline ??= microtime(true) + $options['time_budget'];
        // Two over the cap: one slot may be the target itself, the other shows there was more to read.
        $ids = $this->source->recent_published_ids($options['post_types'], $options['max_scan'] + 2);
        $scored = [];
        $scanned = 0;
        $already = 0;
        $stopped = false;
        foreach ($ids as $id) {
            if ($id === $target_id) {
                continue;
            }
            if ($scanned >= $options['max_scan'] || microtime(true) > $deadline) {
                $stopped = true;
                break;
            }
            $scanned++;
            $post = $this->source->post($id);
            if ($post === null) {
                continue;
            }
            if ($this->links_to($post, $target)) {
                $already++;
                continue;
            }
            $match = $this->score($post, $terms);
            if ($match['score'] > 0) {
                $scored[] = ['post' => $post, 'score' => $match['score'], 'matched' => $match['matched']];
            }
        }
        usort($scored, static fn(array $a, array $b): int => [$b['score'], $a['post']['id']] <=> [$a['score'], $b['post']['id']]);

        $suggestions = [];
        $no_sentence = 0;
        foreach ($scored as $candidate) {
            if (count($suggestions) >= $options['limit']) {
                break;
            }
            $place = $this->place($candidate['post'], $terms, $title_phrase);
            if ($place === null) {
                $no_sentence++;
                continue;
            }
            $suggestions[] = [
                'source' => [
                    'id' => $candidate['post']['id'],
                    'title' => $candidate['post']['title'],
                    'url' => $candidate['post']['url'],
                    'type' => $candidate['post']['type'],
                ],
                'score' => round($candidate['score'], 2),
                'matched_terms' => $candidate['matched'],
                'sentence' => $place['sentence'],
                'anchor_text' => $place['anchor'],
                'location' => $place['location'],
                'link_html' => '<a href="' . esc_url_raw($target['url']) . '">' . esc_html($place['anchor']) . '</a>',
            ];
        }
        if ($stopped) {
            $notes[] = sprintf('Stopped after %d posts (the scan cap or the time budget); older posts were not read. Raise max_scan or time_budget to look further.', $scanned);
        }
        if ($no_sentence > 0) {
            $notes[] = sprintf('%d related posts used the terms only in headings, in existing links or across sentences, so no sentence was proposed for them.', $no_sentence);
        }
        if ($suggestions === []) {
            $notes[] = 'No related post had a sentence that could carry the link. Consider writing a sentence about it into the closest related post, or adding the post to a menu.';
        }

        return [
            'target' => ['id' => $target_id, 'title' => $target['title'], 'url' => $target['url'], 'type' => $target['type']],
            'served_check' => $served_check,
            'terms' => array_slice(array_keys($terms), 0, 10),
            'suggestions' => $suggestions,
            'scanned' => $scanned,
            'already_linking' => $already,
            'stopped_early' => $stopped,
            'notes' => $notes,
        ];
    }

    /**
     * The target's weighted terms, strongest first.
     *
     * @param array{title: string, content: string, builder: string} $post
     * @return array<string, float>
     */
    public function target_terms(array $post): array
    {
        $weights = [];
        foreach (self::words($post['title']) as $word) {
            $weights[self::stem($word)] = ($weights[self::stem($word)] ?? 0) + 3.0;
        }
        foreach (self::headings($post['content']) as $heading) {
            foreach (self::words($heading) as $word) {
                $weights[self::stem($word)] = ($weights[self::stem($word)] ?? 0) + 2.0;
            }
        }
        $counts = [];
        foreach (self::words(Links::text($post['content'], $post['builder'])) as $word) {
            $counts[self::stem($word)] = ($counts[self::stem($word)] ?? 0) + 1;
        }
        arsort($counts);
        $minimum = array_sum($counts) > 150 ? 2 : 1;
        foreach (array_slice($counts, 0, 30, true) as $stem => $count) {
            if ($count >= $minimum) {
                $weights[(string) $stem] = ($weights[(string) $stem] ?? 0) + 1.0;
            }
        }
        arsort($weights);
        return array_slice($weights, 0, self::TERMS, true);
    }

    /**
     * @param array{title: string, content: string, builder: string} $post
     * @param array<string, float> $terms
     * @return array{score: float, matched: list<string>}
     */
    public function score(array $post, array $terms): array
    {
        $counts = [];
        foreach (self::words($post['title']) as $word) {
            $counts[self::stem($word)] = ($counts[self::stem($word)] ?? 0) + 2;
        }
        foreach (self::words(Links::text($post['content'], $post['builder'])) as $word) {
            $counts[self::stem($word)] = ($counts[self::stem($word)] ?? 0) + 1;
        }
        $score = 0.0;
        $matched = [];
        foreach ($terms as $stem => $weight) {
            $count = $counts[(string) $stem] ?? 0;
            if ($count > 0) {
                $score += $weight * (1 + log($count));
                $matched[] = (string) $stem;
            }
        }
        // One shared word is coincidence, not a topic.
        return count($matched) < 2 ? ['score' => 0.0, 'matched' => []] : ['score' => $score, 'matched' => $matched];
    }

    /**
     * The sentence of the source to put the link in, and the anchor inside it.
     *
     * @param array{content: string, builder: string} $post
     * @param array<string, float> $terms
     * @return array{sentence: string, anchor: string, location: string}|null
     */
    public function place(array $post, array $terms, string $title_phrase): ?array
    {
        $location = trim($post['content']) !== '' ? 'content' : 'elementor';
        $sentences = $location === 'content' ? self::sentences($post['content']) : self::sentences(esc_html(Links::text('', $post['builder'])));
        $best = null;
        foreach ($sentences as $sentence) {
            $anchor = self::anchor($sentence, $terms, $title_phrase);
            if ($anchor === null) {
                continue;
            }
            if ($best === null || $anchor['score'] > $best['score'] || ($anchor['score'] === $best['score'] && strlen($sentence) < strlen($best['sentence']))) {
                $best = ['score' => $anchor['score'], 'sentence' => $sentence, 'anchor' => $anchor['text']];
            }
        }
        return $best === null ? null : ['sentence' => $best['sentence'], 'anchor' => $best['anchor'], 'location' => $location];
    }

    /**
     * The best run of target terms in one sentence: it starts and ends on a target term, may hold
     * stop words between them, and is at most ANCHOR_WORDS words. A run that is part of the
     * target's title scores extra.
     *
     * @param array<string, float> $terms
     * @return array{text: string, score: float}|null
     */
    public static function anchor(string $sentence, array $terms, string $title_phrase): ?array
    {
        preg_match_all('/[\p{L}\p{N}][\p{L}\p{N}\'\x{2019}-]*/u', $sentence, $found, PREG_OFFSET_CAPTURE);
        $words = $found[0];
        $best = null;
        $count = count($words);
        for ($i = 0; $i < $count; $i++) {
            $first = self::stem(mb_strtolower($words[$i][0]));
            if (!isset($terms[$first])) {
                continue;
            }
            $score = 0.0;
            $stems = [];
            for ($j = $i; $j < $count && $j < $i + self::ANCHOR_WORDS; $j++) {
                $lower = mb_strtolower($words[$j][0]);
                $stem = self::stem($lower);
                if (!isset($terms[$stem]) && !in_array($lower, self::STOPWORDS, true) && mb_strlen($lower) >= 3) {
                    break;
                }
                $stems[] = $stem;
                if (!isset($terms[$stem])) {
                    continue;
                }
                $score += $terms[$stem];
                $phrase = implode(' ', $stems);
                $total = $score + ($j > $i && $title_phrase !== '' && str_contains(' ' . $title_phrase . ' ', ' ' . $phrase . ' ') ? 3.0 : 0.0);
                $start = $words[$i][1];
                $end = $words[$j][1] + strlen($words[$j][0]);
                if ($best === null || $total > $best['score']) {
                    $best = ['text' => substr($sentence, $start, $end - $start), 'score' => $total];
                }
            }
        }
        return $best;
    }

    /**
     * Sentences of stored HTML a link can go in: no headings, scripts or block comments, and
     * none that already holds a link. Entities are decoded.
     *
     * @return list<string>
     */
    public static function sentences(string $html): array
    {
        $html = (string) preg_replace('/<!--.*?-->/s', "\n", $html);
        $html = (string) preg_replace('#<(script|style|h[1-6]|figure|pre|code)\b[^>]*>.*?</\1>#is', "\n", $html);
        $html = (string) preg_replace('/\[[^\]]+\]/', ' ', $html);
        // Mark linked text so the sentence around it is skipped.
        $html = (string) preg_replace('#<a\b[^>]*>.*?</a>#is', "\x01", $html);
        $html = (string) preg_replace('#</?(p|li|div|td|th|br|blockquote|section|ul|ol|table|tr)\b[^>]*>#i', "\n", $html);
        $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $out = [];
        foreach (preg_split('/\n+/', $text) ?: [] as $block) {
            foreach (preg_split('/(?<=[.!?])\s+/u', trim((string) preg_replace('/[ \t\x{00A0}]+/u', ' ', $block))) ?: [] as $sentence) {
                $sentence = trim($sentence);
                if ($sentence === '' || str_contains($sentence, "\x01") || mb_strlen($sentence) < 20 || mb_strlen($sentence) > 500) {
                    continue;
                }
                $out[] = $sentence;
            }
        }
        return $out;
    }

    /**
     * Whether the source already links to the target, by permalink or ?p= / page_id=.
     *
     * @param array{content: string, builder: string} $post
     * @param array{id: int, url: string} $target
     */
    public function links_to(array $post, array $target): bool
    {
        $home = $this->source->home_url();
        $want = self::url_key($target['url']);
        foreach (array_merge(Links::from_html($post['content']), Links::from_builder($post['builder'])) as $href) {
            if (Links::classify($href, $home) !== 'internal') {
                continue;
            }
            $url = Links::absolute($href, $home);
            if (self::url_key($url) === $want) {
                return true;
            }
            $query = (string) parse_url($url, PHP_URL_QUERY);
            parse_str($query, $args);
            if ((int) ($args['p'] ?? $args['page_id'] ?? 0) === $target['id']) {
                return true;
            }
        }
        return false;
    }

    private static function url_key(string $url): string
    {
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        $host = str_starts_with($host, 'www.') ? substr($host, 4) : $host;
        $path = strtolower(rtrim(rawurldecode((string) parse_url($url, PHP_URL_PATH)), '/'));
        $query = (string) parse_url($url, PHP_URL_QUERY);
        return $host . $path . ($query !== '' ? '?' . $query : '');
    }

    /**
     * Heading texts in stored HTML.
     *
     * @return list<string>
     */
    public static function headings(string $html): array
    {
        preg_match_all('#<h[1-6]\b[^>]*>(.*?)</h[1-6]>#is', $html, $matches);
        return array_map(static fn(string $text): string => html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8'), $matches[1]);
    }

    /**
     * Lower-case content words: three characters or more, not a stop word, not a number.
     *
     * @return list<string>
     */
    public static function words(string $text): array
    {
        preg_match_all('/[\p{L}\p{N}][\p{L}\p{N}\'\x{2019}-]*/u', mb_strtolower($text), $found);
        $out = [];
        foreach ($found[0] as $word) {
            if (mb_strlen($word) < 3 || ctype_digit($word) || in_array($word, self::STOPWORDS, true)) {
                continue;
            }
            $out[] = $word;
        }
        return $out;
    }

    /** A light English plural fold, so "loaves" and "loaf" stay apart but "ovens" meets "oven". */
    public static function stem(string $word): string
    {
        if (mb_strlen($word) > 4 && str_ends_with($word, 'ies')) {
            return mb_substr($word, 0, -3) . 'y';
        }
        if (mb_strlen($word) > 3 && str_ends_with($word, 's') && !str_ends_with($word, 'ss') && !str_ends_with($word, 'us') && !str_ends_with($word, 'is')) {
            return mb_substr($word, 0, -1);
        }
        return $word;
    }
}
