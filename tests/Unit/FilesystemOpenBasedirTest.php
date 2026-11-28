<?php

// SPDX-FileCopyrightText: 2026 GoBuildWP <dev@gobuildwp.com>
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace WPPilot\Tests\Unit;

use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__, levels: 2) . '/includes/filesystem.php';

/**
 * Under open_basedir, resolving a folder probes its parent, which is usually outside the allowed
 * tree. PHP answers that probe with a warning, so on such hosts every file ability call logged
 * four warnings to the site issues log. The probes are a "no" and must stay silent.
 */
final class FilesystemOpenBasedirTest extends TestCase
{
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testResolvingTheAllowedRootRaisesNoWarning(): void
    {
        // ABSPATH is the tests folder: allow it, but not the repository root above it.
        $root = (string) realpath(ABSPATH);
        $vendor = (string) realpath(dirname(__DIR__, levels: 2) . '/vendor');
        // open_basedir can only be narrowed at runtime, so this runs in its own process.
        ini_set('open_basedir', implode(PATH_SEPARATOR, [$root, $vendor, sys_get_temp_dir()]));

        // PHPUnit's child process may run with a narrower level; a host logs everything.
        error_reporting(E_ALL);
        $warnings = [];
        set_error_handler(static function (int $errno, string $message) use (&$warnings): bool {
            // Like PHP's own error log, ignore what @ silenced.
            if ((error_reporting() & $errno) !== 0) {
                $warnings[] = $message;
            }
            return true;
        });
        try {
            // '' is ABSPATH itself, whose parent is outside open_basedir.
            $existing = wppilot_resolve_path('', true);
            $candidate = wppilot_resolve_path('', false);
            $missing = wppilot_resolve_path('gbw-missing-' . bin2hex(random_bytes(4)) . '/file.txt', false);
        } finally {
            restore_error_handler();
        }

        self::assertSame([], $warnings);
        self::assertSame($root, $existing);
        self::assertIsString($candidate);
        self::assertSame($root, rtrim($candidate, '/\\'));
        self::assertIsString($missing);
        self::assertStringStartsWith($root, $missing);
    }
}
