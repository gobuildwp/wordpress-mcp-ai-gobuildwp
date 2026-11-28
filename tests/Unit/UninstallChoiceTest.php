<?php

// SPDX-FileCopyrightText: 2026 GoBuildWP <dev@gobuildwp.com>
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace WPPilot\Tests\Unit;

use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__, 2) . '/includes/admin/deactivate-dialog.php';

/**
 * The Deactivate dialog stores "delete on uninstall" only with the exact confirm word.
 */
final class UninstallChoiceTest extends TestCase
{
    public function testKeepIsTheDefault(): void
    {
        self::assertSame('0', wppilot_uninstall_choice_value('keep', ''));
        self::assertSame('0', wppilot_uninstall_choice_value('keep', 'DELETE'));
        self::assertSame('0', wppilot_uninstall_choice_value('', ''));
    }

    public function testDeleteNeedsTheExactWord(): void
    {
        self::assertSame('1', wppilot_uninstall_choice_value('delete', 'DELETE'));
        self::assertSame('1', wppilot_uninstall_choice_value('delete', ' DELETE '));
        self::assertSame('0', wppilot_uninstall_choice_value('delete', ''));
        self::assertSame('0', wppilot_uninstall_choice_value('delete', 'delete'));
        self::assertSame('0', wppilot_uninstall_choice_value('delete', 'yes'));
    }
}
