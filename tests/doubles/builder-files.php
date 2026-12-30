<?php

// SPDX-FileCopyrightText: 2026 GoBuildWP <dev@gobuildwp.com>
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

/**
 * The style-cache calls of Beaver Builder, Otter and Breakdance, recorded instead of run. Loaded only
 * by tests that run in their own process, so no other suite sees these builders as installed.
 */

namespace {
    final class FLBuilderModel
    {
        /** @var list<string> */
        public static array $calls = [];

        public static function delete_all_asset_cache(int $post_id): void
        {
            self::$calls[] = 'post ' . $post_id;
        }

        public static function delete_node_template_asset_cache(int $post_id): void
        {
            self::$calls[] = 'template ' . $post_id;
        }

        public static function delete_asset_cache_for_all_posts(): void
        {
            self::$calls[] = 'all';
        }
    }
}

namespace ThemeIsle\GutenbergBlocks\CSS {
    final class CSS_Handler
    {
        /** @var list<int> */
        public static array $generated = [];

        public static function generate_css_file(int $post_id): void
        {
            self::$generated[] = $post_id;
        }
    }
}

namespace Breakdance\Render {
    function generateCacheForPost(int $post_id): void
    {
        $GLOBALS['wppilot_test_breakdance'][] = $post_id;
    }

    function generateCacheForGlobalSettings(): void
    {
        $GLOBALS['wppilot_test_breakdance'][] = 'global';
    }
}
