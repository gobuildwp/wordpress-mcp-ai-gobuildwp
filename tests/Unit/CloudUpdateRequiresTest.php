<?php

// SPDX-FileCopyrightText: 2026 GoBuildWP <dev@gobuildwp.com>
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace WPPilot\Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * The PHP and WordPress requirements an update offer carries, as the Cloud status report passes
 * them on so Cloud can skip an update the site cannot run.
 */
final class CloudUpdateRequiresTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        require_once dirname(__DIR__, 2) . '/includes/cloud/updates.php';
    }

    public function testAPluginOfferNamesBothRequirements(): void
    {
        $offer = (object) ['new_version' => '6.2.6', 'requires_php' => '8.3', 'requires' => '7.1'];

        self::assertSame(['requires_php' => '8.3', 'requires_wp' => '7.1'], wppilot_cloud_update_requires($offer));
    }

    public function testAThemeOfferIsAnArray(): void
    {
        self::assertSame(['requires_php' => '7.4'], wppilot_cloud_update_requires(['new_version' => '2.0', 'requires_php' => ' 7.4 ', 'requires' => false]));
    }

    public function testOnlyPlainVersionNumbersArePassedOn(): void
    {
        $offer = (object) ['requires_php' => '8.3<script>', 'requires' => 'latest'];

        self::assertSame([], wppilot_cloud_update_requires($offer));
        self::assertSame([], wppilot_cloud_update_requires(null));
        self::assertSame([], wppilot_cloud_update_requires((object) []));
    }
}
