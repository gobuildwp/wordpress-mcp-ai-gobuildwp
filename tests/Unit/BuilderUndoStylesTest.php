<?php

// SPDX-FileCopyrightText: 2026 GoBuildWP <dev@gobuildwp.com>
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace WPPilot\Tests\Unit;

use FLBuilderModel;
use Kit_Test_Site;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;
use ThemeIsle\GutenbergBlocks\CSS\CSS_Handler;
use WP_Ability;
use WP_Error;
use WPPilot_Test_State;

/**
 * Undo on pages of the builders other than Elementor: their compiled styles are rebuilt afterwards,
 * and the caches they fill in when somebody views the page do not read as somebody's edit.
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class BuilderUndoStylesTest extends TestCase
{
    private const EMBED = '_oembed_979b95ed04848bda293c66c371de8b69';

    private int $page = 0;

    protected function setUp(): void
    {
        require_once dirname(__DIR__) . '/doubles/undo-site.php';
        require_once dirname(__DIR__) . '/doubles/builder-files.php';
        Kit_Test_Site::reset();
        unset(WPPilot_Test_State::$options[WPPILOT_CHANGE_LOG_OPTION]);
        $GLOBALS['wppilot_test_breakdance'] = [];
        // add_action() records nothing in this suite; do_action() runs what add_filter() recorded.
        add_filter('wppilot_change_restored', 'wppilot_refresh_restored_builder_styles');
        $this->page = Kit_Test_Site::insert(['post_title' => 'Old', 'post_type' => 'page', 'post_status' => 'publish']);
    }

    public function testBeaverStylesheetsAreDroppedForThePageAndForPagesUsingItAsATemplate(): void
    {
        Kit_Test_Site::set_meta($this->page, '_fl_builder_data', 'layout');

        $this->undo($this->edit());

        self::assertSame(['post ' . $this->page, 'template ' . $this->page], FLBuilderModel::$calls);
        self::assertSame([], CSS_Handler::$generated);
        self::assertSame([], $GLOBALS['wppilot_test_breakdance']);
    }

    public function testBreakdanceAndOtterRebuildThePage(): void
    {
        Kit_Test_Site::set_meta($this->page, '_breakdance_data', 'tree');
        Kit_Test_Site::set_meta($this->page, '_breakdance_css_file_paths_cache', 'old files');
        Kit_Test_Site::set_meta($this->page, '_themeisle_gutenberg_block_styles', 'css');

        $this->undo($this->edit());

        self::assertSame([$this->page], $GLOBALS['wppilot_test_breakdance']);
        self::assertSame([$this->page], CSS_Handler::$generated);
        self::assertSame('', get_post_meta($this->page, '_breakdance_css_file_paths_cache', true));
        self::assertSame('tree', get_post_meta($this->page, '_breakdance_data', true));
        self::assertSame('css', get_post_meta($this->page, '_themeisle_gutenberg_block_styles', true));
    }

    public function testSpectraStylesAreDropped(): void
    {
        Kit_Test_Site::set_meta($this->page, '_uag_page_assets', 'css of old');

        $this->undo($this->edit());

        self::assertSame('', get_post_meta($this->page, '_uag_page_assets', true));
    }

    public function testAPageWithoutABuilderTouchesNone(): void
    {
        $this->undo($this->edit());

        self::assertSame([], FLBuilderModel::$calls);
        self::assertSame([], CSS_Handler::$generated);
        self::assertSame([], $GLOBALS['wppilot_test_breakdance']);
    }

    public function testSiteWideBuilderSettingsRefreshEveryPageAndOtherSettingsNone(): void
    {
        wppilot_refresh_restored_builder_styles(['snapshot' => ['values' => ['blogname' => 'x']]]);
        self::assertSame([], FLBuilderModel::$calls);

        wppilot_refresh_restored_builder_styles(['snapshot' => ['values' => ['_fl_builder_settings' => 'x'], 'absent' => ['breakdance_global_settings_json_string']]]);

        self::assertSame(['all'], FLBuilderModel::$calls);
        self::assertSame(['global'], $GLOBALS['wppilot_test_breakdance']);
    }

    /** @return array<string, array{string}> */
    public static function caches(): array
    {
        return array_map(static fn(string $key): array => [$key], [
            'Spectra styles' => '_uag_page_assets',
            'Spectra file name' => '_uag_css_file_name',
            'Otter file name' => '_themeisle_gutenberg_block_stylesheet',
            'Breakdance' => '_breakdance_dependency_cache',
            'Divi' => '_et_dynamic_cached_shortcodes',
            'an embed' => self::EMBED,
            'the time of an embed' => str_replace('_oembed_', '_oembed_time_', self::EMBED),
        ]);
    }

    #[DataProvider('caches')]
    public function testViewingThePageAfterAnEditDoesNotBlockTheUndo(string $key): void
    {
        $row = $this->edit();
        Kit_Test_Site::set_meta($this->page, $key, 'written by a page view');

        $this->undo($row);
    }

    /** @return array<string, array{string}> */
    public static function content(): array
    {
        return array_map(static fn(string $key): array => [$key], [
            'Beaver' => '_fl_builder_data',
            'Breakdance' => '_breakdance_data',
            'Divi' => '_et_pb_use_builder',
            'Otter' => '_themeisle_gutenberg_block_has_review',
            'like an embed' => '_oembed_notes',
            'who Elementor trusts' => '_elementor_data_last_editor',
        ]);
    }

    #[DataProvider('content')]
    public function testARealLaterEditStillBlocksTheUndo(string $key): void
    {
        $row = $this->edit();
        Kit_Test_Site::set_meta($this->page, $key, 'a person changed this');

        $undo = wppilot_rollback_change($row['id']);

        self::assertInstanceOf(WP_Error::class, $undo);
        self::assertSame('wppilot_change_changed_since', $undo->get_error_code());
        self::assertSame('New', get_post($this->page)->post_title);
    }

    public function testARowStoredBeforeACacheWasIgnoredStillMatches(): void
    {
        $parts = ['meta.color' => 'aa', 'meta.' . self::EMBED => 'bb', 'post.post_title' => 'cc'];

        $digest = wppilot_change_digest_or_null(['fingerprint' => 'stored', 'parts' => $parts]);

        self::assertSame(['meta.color' => 'aa', 'post.post_title' => 'cc'], $digest['parts']);
        self::assertSame(hash('sha256', (string) wp_json_encode($digest['parts'])), $digest['fingerprint']);
    }

    /** Elementor 4.4 stores who wrote the page on every write, a restore's writes included. */
    public function testMetaWrittenDuringARestoreIsPutBack(): void
    {
        Kit_Test_Site::set_meta($this->page, '_elementor_data_last_editor', '7');
        Kit_Test_Site::set_meta($this->page, 'my_api_key', 'secret');
        $snapshot = wppilot_snapshot_post($this->page);
        self::assertIsArray($snapshot);
        add_post_meta($this->page, '_elementor_data_last_editor', '1');
        add_post_meta($this->page, 'new_by_a_hook', '1');
        update_post_meta($this->page, 'my_api_key', 'newer secret');

        wppilot_restore_meddled_post_meta($this->page, $snapshot, []);

        self::assertSame(['7'], get_post_meta($this->page, '_elementor_data_last_editor'));
        self::assertSame([], get_post_meta($this->page, 'new_by_a_hook'));
        self::assertSame('newer secret', get_post_meta($this->page, 'my_api_key', true), 'a private key is never in the image, so it is left alone');
    }

    /** @return array<string, mixed> The ledger row of a title change. */
    private function edit(): array
    {
        $ability = new WP_Ability('wppilot/update-post');
        wppilot_change_before('wppilot/update-post', ['post_id' => $this->page], $ability);
        get_post($this->page)->post_title = 'New';
        wppilot_change_after('wppilot/update-post', ['post_id' => $this->page], ['ok' => true], $ability);
        $log = wppilot_get_change_log();

        return end($log);
    }

    /** @param array<string, mixed> $row */
    private function undo(array $row): void
    {
        $undo = wppilot_rollback_change($row['id']);
        self::assertIsArray($undo, $undo instanceof WP_Error ? $undo->get_error_message() : '');
        self::assertTrue($undo['verified']);
        self::assertSame('Old', get_post($this->page)->post_title);
    }
}
