<?php

// SPDX-FileCopyrightText: 2026 GoBuildWP <dev@gobuildwp.com>
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace WPPilot\Tests\Unit;

use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__, 2) . '/includes/filesystem.php';

/**
 * Windows drive-letter roots must survive missing-ancestor normalization when an
 * intermediate parent directory cannot be resolved with realpath() (e.g. open_basedir).
 */
final class FilesystemNormalizeMissingPathTest extends TestCase
{
    public function testMissingAncestorNormalizationPreservesWindowsDriveRootAndMixedSlashes(): void
    {
        $missing = 'Z:' . DIRECTORY_SEPARATOR . 'nonexistent-parent-99' . DIRECTORY_SEPARATOR . 'leaf.txt';
        $normalized = wppilot_normalize_missing_path($missing);

        self::assertStringStartsWith('Z:' . DIRECTORY_SEPARATOR, $normalized);
        self::assertSame('Z:' . DIRECTORY_SEPARATOR . 'nonexistent-parent-99' . DIRECTORY_SEPARATOR . 'leaf.txt', $normalized);

        $mixed = wppilot_normalize_absolute_path('Z:/alpha\\beta/../gamma');
        self::assertSame('Z:' . DIRECTORY_SEPARATOR . 'alpha' . DIRECTORY_SEPARATOR . 'gamma', $mixed);
    }
}
