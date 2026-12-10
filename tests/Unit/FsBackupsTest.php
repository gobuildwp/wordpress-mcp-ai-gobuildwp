<?php

// SPDX-FileCopyrightText: 2026 GoBuildWP <dev@gobuildwp.com>
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace WPPilot\Tests\Unit;

use PHPUnit\Framework\TestCase;
use WP_Error;
use WPPilot_Test_State;

require_once dirname(__DIR__, 2) . '/includes/fs-backups.php';

/**
 * Protected self-cleaning filesystem backups (`includes/fs-backups.php`).
 */
final class FsBackupsTest extends TestCase
{
    private string $tmpDir = '';

    /** @var array<string, mixed> */
    private array $savedOptions = [];

    /** @var array<string, int> */
    private array $savedCron = [];

    /** @var list<string> */
    private array $savedCaps = [];

    protected function setUp(): void
    {
        $this->savedOptions = WPPilot_Test_State::$options;
        $this->savedCron = WPPilot_Test_State::$cron;
        $this->savedCaps = WPPilot_Test_State::$capabilities;
        WPPilot_Test_State::$options = [];
        WPPilot_Test_State::$cron = [];
        WPPilot_Test_State::$capabilities = ['manage_options'];
        $this->tmpDir = sys_get_temp_dir() . '/wppilot-fs-backups-' . bin2hex(random_bytes(4));
        mkdir($this->tmpDir . '/backup', 0755, true);
        mkdir($this->tmpDir . '/work', 0755, true);

        $backupDir = $this->tmpDir . '/backup';
        add_filter('wppilot_fs_backups_dir', static fn(): string => $backupDir);
    }

    protected function tearDown(): void
    {
        WPPilot_Test_State::$options = $this->savedOptions;
        WPPilot_Test_State::$cron = $this->savedCron;
        WPPilot_Test_State::$capabilities = $this->savedCaps;
        remove_all_filters('wppilot_fs_backups_dir');
        $this->removeTree($this->tmpDir);
    }

    private function removeTree(string $path): void
    {
        if (!is_dir($path)) {
            return;
        }
        $items = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($path, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST,
        );
        foreach ($items as $item) {
            if ($item->isDir() && !$item->isLink()) {
                @rmdir($item->getPathname());
            } else {
                @unlink($item->getPathname());
            }
        }
        @rmdir($path);
    }

    public function test_key_derived_folder_deny_files_and_pre_edit_bak_copy(): void
    {
        remove_all_filters('wppilot_fs_backups_dir');
        $defaultDir = wppilot_fs_backups_dir();
        self::assertMatchesRegularExpression('#/wppilot-fs-backups-[0-9a-f]{16}/$#', $defaultDir);

        $backupDir = $this->tmpDir . '/backup';
        add_filter('wppilot_fs_backups_dir', static fn(): string => $backupDir);

        $target = $this->tmpDir . '/work/theme.css';
        file_put_contents($target, 'body { color: #111; }');

        $res = wppilot_fs_backup_file($target, 'edit');
        self::assertIsArray($res);
        self::assertStringEndsWith('.bak', $res['backup_file']);
        self::assertSame('body { color: #111; }', file_get_contents($backupDir . '/' . $res['backup_file']));

        // Deny guard files exist.
        self::assertFileExists($backupDir . '/.htaccess');
        self::assertFileExists($backupDir . '/web.config');
        self::assertFileExists($backupDir . '/index.php');

        // Daily cron scheduled.
        self::assertIsInt(wp_next_scheduled(WPPILOT_FS_BACKUPS_CRON_HOOK));

        // Non-existent file returns null.
        self::assertNull(wppilot_fs_backup_file($this->tmpDir . '/work/missing.txt', 'write'));
    }

    public function test_prune_removes_expired_and_oversized_backups_preserving_guards(): void
    {
        $backupDir = $this->tmpDir . '/backup';
        wppilot_fs_backups_protect_dir($backupDir);

        $oldFile = $backupDir . '/old.bak';
        file_put_contents($oldFile, str_repeat('A', 1024));
        touch($oldFile, time() - (31 * DAY_IN_SECONDS));

        $newFile1 = $backupDir . '/new1.bak';
        file_put_contents($newFile1, str_repeat('B', 700 * 1024));
        touch($newFile1, time() - 120);

        $newFile2 = $backupDir . '/new2.bak';
        file_put_contents($newFile2, str_repeat('C', 700 * 1024));
        touch($newFile2, time() - 60);

        // Max 30 days and 1 MB budget: old.bak pruned by age, new1.bak pruned by MB cap, new2.bak kept.
        $stats = wppilot_fs_backups_prune(30, 1);
        self::assertSame(2, $stats['deleted_count']);
        self::assertSame(1, $stats['remaining_count']);
        self::assertFileDoesNotExist($oldFile);
        self::assertFileDoesNotExist($newFile1);
        self::assertFileExists($newFile2);
        self::assertFileExists($backupDir . '/.htaccess');
        self::assertFileExists($backupDir . '/web.config');
        self::assertFileExists($backupDir . '/index.php');
    }

    public function test_abilities_disabled_by_default_and_purge_requires_confirm(): void
    {
        self::assertFalse(wppilot_fs_backups_abilities_enabled());
        $perm = wppilot_fs_backups_ability_permission();
        self::assertInstanceOf(WP_Error::class, $perm);
        self::assertSame('wppilot_fs_backups_disabled', $perm->get_error_code());

        WPPilot_Test_State::$options[WPPILOT_FS_BACKUPS_ENABLED_OPTION] = true;
        self::assertTrue(wppilot_fs_backups_abilities_enabled());

        $target = $this->tmpDir . '/work/file.txt';
        file_put_contents($target, 'hello');
        wppilot_fs_backup_file($target, 'delete');

        $list = wppilot_list_fs_backups();
        self::assertSame(1, $list['total_count']);

        $noConfirm = wppilot_purge_fs_backups([]);
        self::assertInstanceOf(WP_Error::class, $noConfirm);
        self::assertSame('confirmation_required', $noConfirm->get_error_code());

        $purged = wppilot_purge_fs_backups(['confirm' => true]);
        self::assertSame(1, $purged['purged_count']);
        self::assertSame(0, $purged['remaining_count']);
    }
}
