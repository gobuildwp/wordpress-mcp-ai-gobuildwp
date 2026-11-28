<?php

// SPDX-FileCopyrightText: 2026 GoBuildWP <dev@gobuildwp.com>
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace WPPilot\Tests\Unit;

use PHPUnit\Framework\TestCase;

use function WPPilot\Troubleshoot\Doctor\check_hosting;
use function WPPilot\Troubleshoot\Doctor\detect_host;
use function WPPilot\Troubleshoot\Doctor\host_notes;

require_once dirname(__DIR__, 2) . '/includes/troubleshoot/doctor.php';

/**
 * The Connection Doctor's host detection, from collected constants, variables, headers and paths.
 */
final class HostingDetectionTest extends TestCase
{
    public function testHostsFromTheirOwnSignals(): void
    {
        self::assertSame('kinsta', detect_host(['KINSTAMU_VERSION' => true], [], [], '/www/x/public/', '')['host']);
        self::assertSame('kinsta', detect_host([], [], ['x-kinsta-cache' => 'HIT'], '', '')['host']);
        self::assertSame('wpengine', detect_host(['is_wpe()' => true], [], [], '', '')['host']);
        self::assertSame('wpengine', detect_host([], [], ['x-powered-by' => 'WP Engine'], '', '')['host']);
        self::assertSame('pantheon', detect_host([], ['PANTHEON_ENVIRONMENT' => 'live'], [], '', '')['host']);
        self::assertSame(['PANTHEON_ENVIRONMENT = live'], detect_host([], ['PANTHEON_ENVIRONMENT' => 'live'], [], '', '')['signals']);
        self::assertSame('pressable', detect_host(['IS_PRESSABLE' => true], [], [], '', '')['host']);
        self::assertSame('godaddy', detect_host(['WPaaS\\Plugin' => true], [], [], '', '')['host']);
        self::assertSame('siteground', detect_host([], [], [], '/home/customer/www/example.com/public_html/', '')['host']);
        self::assertSame('cloudways', detect_host([], [], [], '/home/master/applications/abc/public_html/', '')['host']);
        self::assertSame('hostinger', detect_host([], [], [], '/home/u123456789/domains/example.com/public_html/', 'LiteSpeed')['host']);
        self::assertSame('', detect_host([], [], [], '/var/www/html/', 'Apache')['host']);
    }

    public function testLiteSpeedEditionAndNotes(): void
    {
        $ols = detect_host([], ['LSWS_EDITION' => 'Openlitespeed 1.7.19'], ['server' => 'LiteSpeed'], '/www/wwwroot/site/', '');
        self::assertSame('', $ols['host']);
        self::assertSame('openlitespeed', $ols['server']);

        $notes = host_notes('', 'openlitespeed', true, false, true);
        self::assertCount(3, $notes);
        self::assertStringContainsString('.htaccess', $notes[0]);
        self::assertStringContainsString('DISABLE_WP_CRON', $notes[1]);
        self::assertSame([], host_notes('', '', false, false, false));
    }

    public function testTheDoctorRowIsAlwaysInfo(): void
    {
        $row = check_hosting(['host' => 'kinsta', 'label' => 'Kinsta', 'signals' => ['constant KINSTAMU_VERSION'], 'notes' => ['Clear the cache.']]);

        self::assertSame('hosting', $row['id']);
        self::assertSame('info', $row['status']);
        self::assertSame('Host: Kinsta. Clear the cache.', $row['finding']);
        self::assertSame(['constant KINSTAMU_VERSION'], $row['evidence']);
    }
}
