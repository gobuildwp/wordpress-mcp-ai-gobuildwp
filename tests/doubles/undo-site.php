<?php

// SPDX-FileCopyrightText: 2026 GoBuildWP <dev@gobuildwp.com>
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

/**
 * The WordPress functions the built-in undo paths call and the shared doubles leave out: post
 * status and type, trash, trashed comments, menu items. Loaded only by tests that run in their own
 * process, so the definitions cannot collide with another suite's.
 */

require_once __DIR__ . '/kit-site.php';

function get_post_type(int $post_id): string|false
{
    return get_post($post_id)?->post_type ?? false;
}

function get_post_status(int $post_id): string|false
{
    return get_post($post_id)?->post_status ?? false;
}

function clean_post_cache(int $post_id): void {}

function wp_trash_post(int $post_id): WP_Post|false
{
    $post = get_post($post_id);
    if ($post === null) {
        return false;
    }
    add_post_meta($post_id, '_wp_trash_meta_status', $post->post_status);
    $post->post_status = 'trash';

    return $post;
}

/** As core: does nothing once the meta holding the old statuses is gone. */
function wp_untrash_post_comments(int $post_id): void
{
    if (isset(WPPilot_Test_State::$post_meta[$post_id]['_wp_trash_meta_comments_status'])) {
        $GLOBALS['wppilot_test_comments_untrashed'][] = $post_id;
        delete_post_meta($post_id, '_wp_trash_meta_comments_status');
    }
}

/** @return list<object> */
function wp_get_nav_menu_items(int $menu_id): array
{
    $items = [];
    foreach (WPPilot_Test_State::$posts as $post) {
        if ($post->post_type === 'nav_menu_item') {
            $items[] = (object) [
                'ID' => $post->ID,
                'menu_order' => $post->menu_order,
                'menu_item_parent' => get_post_meta($post->ID, '_menu_item_menu_item_parent', true),
            ];
        }
    }
    usort($items, static fn(object $a, object $b): int => $a->menu_order <=> $b->menu_order);

    return $items;
}

/** As core: the customised copy when there is one, else the theme file (wp_id 0). */
function get_block_template(string $id, string $type = 'wp_template'): ?object
{
    foreach (WPPilot_Test_State::$posts as $post) {
        if ($post->post_type === $type && $post->post_status === 'publish' && $id === 'shop-theme//' . $post->post_name) {
            return (object) ['id' => $id, 'wp_id' => $post->ID, 'source' => 'custom'];
        }
    }

    return (object) ['id' => $id, 'wp_id' => null, 'source' => 'theme'];
}
