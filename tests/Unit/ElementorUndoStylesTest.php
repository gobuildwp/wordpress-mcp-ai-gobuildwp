<?php

// SPDX-FileCopyrightText: 2026 GoBuildWP <dev@gobuildwp.com>
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace WPPilot\Tests\Unit;

use Elementor\Core\Files\CSS\Post as Stylesheet;
use Elementor\Plugin;
use Kit_Test_Site;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;
use WP_Ability;
use WPPilot_Test_State;

/**
 * After an undo or a redo, a visitor must be served the styles of the restored page: Elementor
 * keeps them in a file the before-image does not hold, and trusts a meta that it does.
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class ElementorUndoStylesTest extends TestCase
{
    private int $page = 0;

    protected function setUp(): void
    {
        require_once dirname(__DIR__) . '/doubles/undo-site.php';
        require_once dirname(__DIR__) . '/doubles/elementor-files.php';
        require_once dirname(__DIR__, 2) . '/includes/elementor/bootstrap.php';
        Kit_Test_Site::reset();
        unset(WPPilot_Test_State::$options[WPPILOT_CHANGE_LOG_OPTION]);
        Plugin::$instance = new Plugin();
        remove_all_filters('wppilot_capture_before_image');
        add_filter('wppilot_capture_before_image', 'WPPilot\\Elementor\\capture_before_image', 99, 3);
        add_filter('wppilot_capture_before_image', 'wppilot_ledger_map_capture', 20, 3);
        wppilot_ledger_map_register_strategies();
        // add_action() records nothing in this suite; do_action() runs what add_filter() recorded.
        add_filter('wppilot_change_restored', 'WPPilot\\Elementor\\refresh_restored_styles');

        $this->page = Kit_Test_Site::insert(['post_title' => 'Home', 'post_type' => 'page', 'post_status' => 'publish']);
        Kit_Test_Site::set_meta($this->page, '_elementor_data', 'red');
        self::assertSame('css of red', Stylesheet::view($this->page));
    }

    /** @return array<string, array{string, bool}> */
    public static function writes(): array
    {
        return [
            'our edit, page not viewed before the undo' => ['wppilot/elementor-edit-element', false],
            'our edit, page viewed before the undo' => ['wppilot/elementor-edit-element', true],
            "Elementor's own edit, page not viewed before the undo" => ['elementor/manage-elements', false],
            "Elementor's own edit, page viewed before the undo" => ['elementor/manage-elements', true],
        ];
    }

    #[DataProvider('writes')]
    public function testAnUndoServesTheOldStylesAndARedoTheNewOnes(string $ability, bool $viewed): void
    {
        $row = $this->edit($ability, $viewed);

        $undo = wppilot_rollback_change($row['id']);

        self::assertIsArray($undo);
        self::assertTrue($undo['verified']);
        self::assertSame('red', get_post_meta($this->page, '_elementor_data', true));
        self::assertSame('css of red', Stylesheet::view($this->page));

        $undone = wppilot_get_change($row['id']);
        $redo = wppilot_change_restore_redo($undone['redo']['snapshot'], $undone);
        self::assertIsArray($redo);
        self::assertTrue($redo['verified']);
        self::assertSame('css of blue', Stylesheet::view($this->page));
    }

    public function testUndoingAGlobalClassRebuildsEveryPage(): void
    {
        $kit = Kit_Test_Site::insert(['post_title' => 'Default Kit', 'post_type' => 'elementor_library']);
        WPPilot_Test_State::$options['elementor_active_kit'] = (string) $kit;
        Kit_Test_Site::set_meta($kit, '_elementor_global_classes', 'old');
        $row = $this->write('elementor/manage-classes', [], static fn() => update_post_meta($kit, '_elementor_global_classes', 'new'));

        self::assertIsArray(wppilot_rollback_change($row['id']));

        self::assertSame(1, Plugin::$instance->files_manager->cleared);
        self::assertSame('', get_post_meta($this->page, '_elementor_css', true));
    }

    public function testAnUndoOnAPageWithoutElementorLeavesElementorAlone(): void
    {
        $post = Kit_Test_Site::insert(['post_title' => 'Old', 'post_type' => 'post', 'post_status' => 'publish']);
        $row = $this->write('wppilot/update-post', ['post_id' => $post], static function () use ($post): void {
            get_post($post)->post_title = 'New';
        });

        self::assertIsArray(wppilot_rollback_change($row['id']));

        self::assertSame('Old', get_post($post)->post_title);
        self::assertSame(0, Plugin::$instance->files_manager->cleared);
        self::assertArrayHasKey($this->page, Stylesheet::$files);
    }

    public function testAStyleFileThatCannotBeDeletedDoesNotFailTheUndo(): void
    {
        $row = $this->edit('wppilot/elementor-edit-element', true);
        Stylesheet::$broken = true;
        $log = ini_set('error_log', PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null');

        $undo = wppilot_rollback_change($row['id']);

        ini_set('error_log', (string) $log);
        self::assertIsArray($undo);
        self::assertTrue($undo['verified']);
        self::assertSame('css of red', Stylesheet::view($this->page), 'the note is gone, so the file is written again');
    }

    /** @return array<string, mixed> The ledger row of an edit from red to blue. */
    private function edit(string $ability, bool $viewed): array
    {
        $row = $this->write($ability, ['post_id' => $this->page], function (): void {
            update_post_meta($this->page, '_elementor_data', 'blue');
            (new Stylesheet($this->page))->delete();
        });
        if ($viewed) {
            self::assertSame('css of blue', Stylesheet::view($this->page));
        }

        return $row;
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    private function write(string $name, array $input, \Closure $write): array
    {
        $ability = new WP_Ability($name);
        wppilot_change_before($name, $input, $ability);
        $write();
        wppilot_change_after($name, $input, ['ok' => true], $ability);
        $log = wppilot_get_change_log();

        return end($log);
    }
}
