<?php

// SPDX-FileCopyrightText: 2026 GoBuildWP <dev@gobuildwp.com>
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace WPPilot\Tests\Unit;

use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;
use WP_Error;
use WP_Post;
use WPPilot_Test_State;

/**
 * Undo must put back what the change touched and nothing else: a menu reorder must not blank the
 * items, undoing a first template edit must not destroy later edits, and a post taken back out of
 * the trash must bring its comments with it.
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class UndoKeepsLaterDataTest extends TestCase
{
    protected function setUp(): void
    {
        require_once dirname(__DIR__) . '/doubles/undo-site.php';
        require_once dirname(__DIR__, 2) . '/includes/kits/_runtime/runtime.php';
        require_once dirname(__DIR__, 2) . '/includes/kits/block-theme/src/functions.php';
        $GLOBALS['wppilot_test_comments_untrashed'] = [];
    }

    public function testUndoingAMenuReorderKeepsEveryOtherFieldOfTheItems(): void
    {
        WPPilot_Test_State::$nav_menus = [5];
        $this->menuItem(11, 'About \\ us', 1, 0);
        $this->menuItem(12, 'Shop', 2, 11);
        $before = wppilot_snapshot_menu_order(5);
        self::assertIsArray($before);

        // The reorder.
        get_post(11)->menu_order = 2;
        get_post(12)->menu_order = 1;
        update_post_meta(12, '_menu_item_menu_item_parent', '0');

        $result = wppilot_restore_menu_order_snapshot($before);

        self::assertIsArray($result);
        self::assertTrue($result['verified']);
        self::assertSame(1, get_post(11)->menu_order);
        self::assertSame('About \\ us', get_post(11)->post_title);
        self::assertSame('https://example.com/12', get_post_meta(12, '_menu_item_url', true));
        self::assertSame('_blank', get_post_meta(12, '_menu_item_target', true));
        self::assertSame('11', get_post_meta(12, '_menu_item_menu_item_parent', true));
        self::assertSame([], WPPilot_Test_State::$nav_menu_updates, 'wp_update_nav_menu_item() resets every field it is not given');
    }

    public function testAMenuItemDeletedSinceTheReorderStopsTheUndoBeforeAnyWrite(): void
    {
        WPPilot_Test_State::$nav_menus = [5];
        $this->menuItem(11, 'About', 1, 0);
        $this->menuItem(12, 'Shop', 2, 0);
        $before = wppilot_snapshot_menu_order(5);
        get_post(11)->menu_order = 9;
        unset(WPPilot_Test_State::$posts[12]);

        $result = wppilot_restore_menu_order_snapshot((array) $before);

        self::assertInstanceOf(WP_Error::class, $result);
        self::assertSame('wppilot_rollback_menu_items_missing', $result->get_error_code());
        self::assertSame(9, get_post(11)->menu_order);
        self::assertArrayNotHasKey(0, WPPilot_Test_State::$posts);
    }

    public function testUndoingAFirstTemplateEditIsRefusedAfterALaterEdit(): void
    {
        $this->post(40, 'wp_template', 'By the agent');
        $rollback = ['reversible' => true, 'type' => 'block-theme/delete-created-post', 'post_id' => 40, 'post_type' => 'wp_template'];
        $row = wppilot_change_row_with_session(['id' => 'x', 'session' => '', 'rollback' => $rollback]);
        self::assertArrayHasKey('after', $row, 'the state the write left is stored even outside a session');
        self::assertNull(wppilot_change_changed_since_error($row, $rollback));

        get_post(40)->post_content = 'Reworked by a person';

        $error = wppilot_change_changed_since_error($row, $rollback);
        self::assertInstanceOf(WP_Error::class, $error);
        self::assertSame('wppilot_change_changed_since', $error->get_error_code());
    }

    public function testUndoingATemplateRevertIsRefusedOnceTheTemplateWasEditedAgain(): void
    {
        $before = ['type' => 'block-theme/recreate-template', 'template_type' => 'wp_template', 'template_id' => 'shop-theme//single', 'content' => 'Old copy', 'title' => 'Single'];
        foreach ([['reversible' => true] + $before, ['reversible' => true, 'type' => $before['type'], 'snapshot' => $before]] as $rollback) {
            WPPilot_Test_State::$posts = [];
            $row = wppilot_change_row_with_session(['id' => 'x', 'session' => '', 'rollback' => $rollback]);
            self::assertSame('absent', $row['after']['fingerprint'] ?? null, 'after the revert there is no customised copy');
            self::assertNull(wppilot_change_changed_since_error($row, $rollback));

            $this->post(41, 'wp_template', 'Another template');
            get_post(41)->post_name = 'page';
            self::assertNull(wppilot_change_changed_since_error($row, $rollback), 'an edit of another template does not count');

            $this->post(42, 'wp_template', 'Customised again by a person');
            get_post(42)->post_name = 'single';
            $error = wppilot_change_changed_since_error($row, $rollback);
            self::assertInstanceOf(WP_Error::class, $error);
            self::assertSame('wppilot_change_changed_since', $error->get_error_code());
            self::assertStringStartsWith('The template changed', $error->get_error_message());
        }
    }

    public function testUndoingAFirstTemplateEditTrashesTheCopyInsteadOfDeletingIt(): void
    {
        $this->post(40, 'wp_template', 'Reworked by a person');

        $result = \WPPilot\Kits\BlockTheme\undo_created(['post_id' => 40, 'post_type' => 'wp_template']);

        self::assertIsArray($result);
        self::assertTrue($result['verified']);
        self::assertSame('trash', get_post_status(40));
        self::assertSame('Reworked by a person', get_post(40)->post_content);
    }

    public function testUndoingATrashBringsTheCommentsBack(): void
    {
        $this->post(50, 'post', 'Hello');
        $before = wppilot_snapshot_post(50);
        wp_trash_post(50);
        add_post_meta(50, '_wp_trash_meta_comments_status', [7 => '1']);

        $result = wppilot_restore_post_snapshot((array) $before);

        self::assertIsArray($result);
        self::assertTrue($result['verified'], implode(', ', $result['mismatched'] ?? []));
        self::assertSame('publish', get_post_status(50));
        self::assertSame([50], $GLOBALS['wppilot_test_comments_untrashed']);
    }

    private function menuItem(int $id, string $title, int $position, int $parent): void
    {
        $this->post($id, 'nav_menu_item', '');
        get_post($id)->post_title = $title;
        get_post($id)->menu_order = $position;
        update_post_meta($id, '_menu_item_menu_item_parent', (string) $parent);
        update_post_meta($id, '_menu_item_url', 'https://example.com/' . $id);
        update_post_meta($id, '_menu_item_target', '_blank');
    }

    private function post(int $id, string $type, string $content): void
    {
        $post = new WP_Post();
        $post->ID = $id;
        $post->post_type = $type;
        $post->post_status = 'publish';
        $post->post_content = $content;
        WPPilot_Test_State::$posts[$id] = $post;
    }
}
