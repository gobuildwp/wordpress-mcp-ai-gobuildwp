<?php

// SPDX-FileCopyrightText: 2026 GoBuildWP <dev@gobuildwp.com>
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace WPPilot\Tests\Unit;

use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__) . '/doubles/admin.php';
require_once dirname(__DIR__, 2) . '/includes/admin/deactivate-dialog.php';

if (!function_exists('wp_create_nonce')) {
    eval('function wp_create_nonce(string|int $action = -1): string { return "nonce-" . $action; }');
}

/**
 * The Deactivate dialog stores "delete on uninstall" only with the exact confirm word, then hands
 * over to WordPress's own deactivate request.
 */
final class UninstallChoiceTest extends TestCase
{
    /**
     * 1.22.0–1.25.0 redirected to wp_nonce_url()'s HTML-escaped URL, so plugins.php got
     * "amp;plugin" and "amp;_wpnonce" and refused with "The link you followed has expired".
     */
    public function testHandlerRedirectsToAPlainDeactivateUrl(): void
    {
        \WPPilot_Test_State::$capabilities = ['deactivate_plugin'];
        $_POST = $_REQUEST = ['_wpnonce' => 'nonce-' . WPPILOT_UNINSTALL_CHOICE_ACTION, 'wppilot_uninstall_choice' => 'keep'];

        try {
            wppilot_uninstall_choice_handle();
            self::fail('the handler must redirect');
        } catch (\WPPilot_Test_Halt $halt) {
            self::assertSame('redirect', $halt->kind);
            $location = $halt->getMessage();
        } finally {
            $_POST = $_REQUEST = [];
        }

        self::assertStringNotContainsString('&amp;', $location);
        self::assertStringStartsWith('https://example.test/wp-admin/plugins.php?', $location);
        parse_str((string) parse_url($location, PHP_URL_QUERY), $query);
        $basename = plugin_basename(WPPILOT_PLUGIN_FILE);
        self::assertSame('deactivate', $query['action'] ?? null);
        self::assertSame($basename, $query['plugin'] ?? null);
        self::assertSame('nonce-deactivate-plugin_' . $basename, $query['_wpnonce'] ?? null);
        self::assertSame('0', get_option(WPPILOT_UNINSTALL_CHOICE_OPTION));
    }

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
