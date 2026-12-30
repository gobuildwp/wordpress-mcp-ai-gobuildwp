<?php

// SPDX-FileCopyrightText: 2026 GoBuildWP <dev@gobuildwp.com>
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

/**
 * Elementor's compiled stylesheet, as far as an undo can see it: a file outside the database, and
 * the `_elementor_css` meta that Elementor trusts without looking at the file. Loaded only by tests
 * that run in their own process, because defining Elementor\Plugin switches Elementor on.
 */

namespace Elementor {
    final class Plugin
    {
        public static ?Plugin $instance = null;

        public object $files_manager;

        public function __construct()
        {
            $this->files_manager = new class {
                public int $cleared = 0;

                public function clear_cache(): void
                {
                    $this->cleared++;
                    Core\Files\CSS\Post::$files = [];
                    foreach (array_keys(\WPPilot_Test_State::$post_meta) as $post_id) {
                        \delete_post_meta((int) $post_id, '_elementor_css');
                    }
                }
            };
        }
    }
}

namespace Elementor\Core\Files\CSS {
    final class Post
    {
        /** @var array<int, string> Post ID => what is in uploads/elementor/css/post-<id>.css. */
        public static array $files = [];

        public static bool $broken = false;

        public function __construct(private int $post_id) {}

        public function delete(): void
        {
            if (self::$broken) {
                throw new \RuntimeException('The uploads folder is not writable.');
            }
            unset(self::$files[$this->post_id]);
            \delete_post_meta($this->post_id, '_elementor_css');
        }

        /** What a visitor is served: Base::enqueue() rebuilds only when the meta is empty. */
        public static function view(int $post_id): string
        {
            if (\get_post_meta($post_id, '_elementor_css', true) === '') {
                self::$files[$post_id] = 'css of ' . \get_post_meta($post_id, '_elementor_data', true);
                \update_post_meta($post_id, '_elementor_css', ['status' => 'file', 'time' => 1]);
            }

            return self::$files[$post_id] ?? '404';
        }
    }
}
