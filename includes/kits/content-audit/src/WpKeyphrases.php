<?php

// SPDX-FileCopyrightText: 2026 GoBuildWP <dev@gobuildwp.com>
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace WPPilot\Kits\ContentAudit;

if (!defined('ABSPATH')) {
    exit();
}

/**
 * Keyphrase storage, read from WordPress. Read-only: post meta, and AIOSEO's own table.
 *
 * Every field read here was checked against the plugin's own code (versions in Clashes::PLUGINS);
 * no plugin API is called, so the check also runs where a plugin's classes have not loaded yet.
 */
final class WpKeyphrases implements KeyphraseSource
{
    /** AIOSEO's columns this reads, when its table has them (focus_keyword and additional_keywords arrived in 5.0). */
    private const AIOSEO_COLUMNS = ['focus_keyword', 'additional_keywords', 'keyphrases'];

    public function active_seo_plugins(): array
    {
        // By the constant (or class) each plugin defines as its main file loads, as seo-basics
        // detects them. SmartCrawl defines SMARTCRAWL_VERSION in constants.php, loaded on init.
        $active = [
            'yoast' => defined('WPSEO_VERSION'),
            'rank-math' => defined('RANK_MATH_VERSION'),
            'aioseo' => defined('AIOSEO_VERSION'),
            'seopress' => defined('SEOPRESS_VERSION'),
            'smartcrawl' => defined('SMARTCRAWL_VERSION') || class_exists('SmartCrawl\\SmartCrawl'),
            'tsf' => defined('THE_SEO_FRAMEWORK_VERSION'),
            'slim-seo' => defined('SLIM_SEO_VER'),
        ];
        $out = [];
        foreach ($active as $slug => $on) {
            if ($on) {
                $out[$slug] = Clashes::LABELS[$slug];
            }
        }
        return $out;
    }

    public function keyphrase_fields(string $plugin, array $ids): array
    {
        $ids = array_values(array_filter(array_map('intval', $ids), static fn(int $id): bool => $id > 0));
        if ($ids === [] || !isset(Clashes::PLUGINS[$plugin])) {
            return [];
        }
        return $plugin === 'aioseo' ? $this->aioseo($ids) : $this->meta($ids, Clashes::PLUGINS[$plugin]['fields']);
    }

    /**
     * @param list<int> $ids
     * @param list<string> $keys
     * @return array<int, array<string, string>>
     */
    private function meta(array $ids, array $keys): array
    {
        global $wpdb;
        $id_list = implode(',', array_fill(0, count($ids), '%d'));
        $key_list = implode(',', array_fill(0, count($keys), '%s'));
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT post_id, meta_key, meta_value FROM {$wpdb->postmeta} WHERE post_id IN ({$id_list}) AND meta_key IN ({$key_list}) AND meta_value <> '' ORDER BY meta_id ASC",
            ...array_values(array_merge($ids, $keys)),
        ), ARRAY_A);
        $out = [];
        foreach (is_array($rows) ? $rows : [] as $row) {
            $id = (int) $row['post_id'];
            $key = (string) $row['meta_key'];
            // The first row wins, as get_post_meta($id, $key, true) does.
            $out[$id][$key] ??= (string) $row['meta_value'];
        }
        return $out;
    }

    /**
     * @param list<int> $ids
     * @return array<int, array<string, string>>
     */
    private function aioseo(array $ids): array
    {
        global $wpdb;
        $columns = $this->aioseo_columns();
        if ($columns === []) {
            return [];
        }
        $table = $wpdb->prefix . 'aioseo_posts';
        $select = implode(', ', array_map(static fn(string $column): string => '`' . $column . '`', $columns));
        $id_list = implode(',', array_fill(0, count($ids), '%d'));
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT post_id, {$select} FROM `{$table}` WHERE post_id IN ({$id_list}) ORDER BY id ASC",
            ...$ids,
        ), ARRAY_A);
        $out = [];
        foreach (is_array($rows) ? $rows : [] as $row) {
            $id = (int) $row['post_id'];
            if (isset($out[$id])) {
                continue;
            }
            $fields = [];
            foreach ($columns as $column) {
                if (is_string($row[$column] ?? null) && $row[$column] !== '') {
                    $fields[$column] = $row[$column];
                }
            }
            if ($fields !== []) {
                $out[$id] = $fields;
            }
        }
        return $out;
    }

    /**
     * The keyword columns AIOSEO's table has on this site; empty when there is no table.
     *
     * @return list<string>
     */
    private function aioseo_columns(): array
    {
        global $wpdb;
        /** @var list<string>|null $known */
        static $known = null;
        if ($known !== null) {
            return $known;
        }
        $table = $wpdb->prefix . 'aioseo_posts';
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($table))) !== $table) {
            return $known = [];
        }
        $present = $wpdb->get_col("SHOW COLUMNS FROM `{$table}`", 0);
        $present = array_map('strval', is_array($present) ? $present : []);
        return $known = array_values(array_intersect(self::AIOSEO_COLUMNS, $present));
    }

    public function post_details(array $ids): array
    {
        $ids = array_values(array_filter(array_map('intval', $ids), static fn(int $id): bool => $id > 0));
        if ($ids === []) {
            return [];
        }
        if (function_exists('_prime_post_caches')) {
            _prime_post_caches($ids, false, false);
        }
        $out = [];
        foreach ($ids as $id) {
            $post = get_post($id);
            if (!$post instanceof \WP_Post) {
                continue;
            }
            $url = get_permalink($post);
            $out[$id] = [
                'title' => (string) $post->post_title,
                'type' => (string) $post->post_type,
                'url' => is_string($url) ? $url : '',
                'modified' => (string) $post->post_modified_gmt,
            ];
        }
        return $out;
    }
}
