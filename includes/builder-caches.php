<?php

// SPDX-FileCopyrightText: 2026 GoBuildWP <dev@gobuildwp.com>
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit();
}

/**
 * What page builders derive from a page, and dropping it after an undo or a redo.
 *
 * A builder compiles a page into a stylesheet, on disk or in a meta of its own, and serves that until
 * its own save clears it. A restore writes the content back without going through that save, so the
 * page kept the look of the edit that was undone while the undo read as verified. Elementor needs more
 * than this and has its own listener in includes/elementor/bootstrap.php.
 */

/** Post meta builders write by themselves when a page is viewed, never the page's content. */
const WPPILOT_BUILDER_DERIVED_META = '/\A(?:'
    // Spectra: the compiled styles, and the names of the files they were written to.
    . '_uag_(?:page_assets|css_file_name|js_file_name)'
    // Breakdance and Oxygen 6: the compiled file paths and dependencies.
    . '|_(?:breakdance|oxygen)_[a-z0-9_]*cache[a-z0-9_]*'
    // Divi: which modules and features the page used when it was last rendered.
    . '|_et_dynamic_cached_(?:shortcodes|attributes)|_et_builder_module_features_cache|_divi_dynamic_assets_cached_[a-z0-9_]+'
    . ')\z/';

/** Otter's compiled styles. Kept on a restore, because a page that embeds this one reads them from here. */
const WPPILOT_OTTER_STYLE_META = '/\A_themeisle_gutenberg_block_(?:styles|stylesheet|fonts)\z/';

/** WordPress's own cache of an embed (a video, a post), filled in on the first view of the page. */
const WPPILOT_EMBED_CACHE_META = '/\A_oembed_(?:time_)?[0-9a-f]{32}\z/';

/** Whether a post meta key only caches something derived from the page, so a change to it is no edit. */
function wppilot_meta_is_derived_cache(string $key): bool
{
    return preg_match(WPPILOT_BUILDER_DERIVED_META, $key) === 1
        || preg_match(WPPILOT_OTTER_STYLE_META, $key) === 1
        || preg_match(WPPILOT_EMBED_CACHE_META, $key) === 1;
}

/** The post an undo or a redo restored: a whole image names it in its row, a partial one in post_id. */
function wppilot_restored_post_id(mixed $rollback): int
{
    $snapshot = is_array($rollback) && is_array($rollback['snapshot'] ?? null) ? $rollback['snapshot'] : [];
    $post = is_array($snapshot['post'] ?? null) ? $snapshot['post'] : [];

    return (int) ($post['ID'] ?? $snapshot['post_id'] ?? 0);
}

/**
 * Make the builders rebuild their styles for what an undo or a redo just restored.
 *
 * Runs after the restore was verified, so dropping derived meta does not read as a mismatch.
 */
function wppilot_refresh_restored_builder_styles(mixed $rollback): void
{
    $post_id = wppilot_restored_post_id($rollback);
    if ($post_id > 0) {
        wppilot_refresh_builder_post_styles($post_id);
        return;
    }

    $snapshot = is_array($rollback) && is_array($rollback['snapshot'] ?? null) ? $rollback['snapshot'] : [];
    $options = array_merge(
        array_keys(is_array($snapshot['values'] ?? null) ? $snapshot['values'] : []),
        array_values(array_filter(is_array($snapshot['absent'] ?? null) ? $snapshot['absent'] : [], 'is_string')),
    );
    wppilot_refresh_builder_global_styles(array_map('strval', $options));
}

function wppilot_refresh_builder_post_styles(int $post_id): void
{
    $meta = get_post_meta($post_id);
    $keys = array_map('strval', array_keys(is_array($meta) ? $meta : []));
    foreach ($keys as $key) {
        if (preg_match(WPPILOT_BUILDER_DERIVED_META, $key) === 1) {
            delete_post_meta($post_id, $key);
        }
    }

    if (
        array_intersect($keys, ['_fl_builder_enabled', '_fl_builder_data', '_fl_builder_draft']) !== []
        && is_callable(['FLBuilderModel', 'delete_all_asset_cache'])
    ) {
        \FLBuilderModel::delete_all_asset_cache($post_id);
        // A global row or module is drawn into the stylesheet of every page that uses it.
        if (is_callable(['FLBuilderModel', 'delete_node_template_asset_cache'])) {
            \FLBuilderModel::delete_node_template_asset_cache($post_id);
        }
    }

    $otter = ['ThemeIsle\\GutenbergBlocks\\CSS\\CSS_Handler', 'generate_css_file'];
    if (preg_grep(WPPILOT_OTTER_STYLE_META, $keys) && is_callable($otter)) {
        $otter($post_id);
    }

    // Breakdance and Oxygen 6 share this engine; its own save calls the same function.
    if (preg_grep('/\A_(?:breakdance|oxygen)_/', $keys) && function_exists('Breakdance\\Render\\generateCacheForPost')) {
        \Breakdance\Render\generateCacheForPost($post_id);
    }
}

/**
 * Site-wide colours and settings are part of every page's stylesheet.
 *
 * @param array<int, string> $options The options that were restored.
 */
function wppilot_refresh_builder_global_styles(array $options): void
{
    if (preg_grep('/\A_fl_builder_/', $options) && is_callable(['FLBuilderModel', 'delete_asset_cache_for_all_posts'])) {
        \FLBuilderModel::delete_asset_cache_for_all_posts();
    }
    if (preg_grep('/\A(?:breakdance|oxygen)_/', $options) && function_exists('Breakdance\\Render\\generateCacheForGlobalSettings')) {
        \Breakdance\Render\generateCacheForGlobalSettings();
    }
}

add_action('wppilot_change_restored', 'wppilot_refresh_restored_builder_styles');
