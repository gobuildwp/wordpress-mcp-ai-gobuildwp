<?php

// SPDX-FileCopyrightText: 2026 GoBuildWP <dev@gobuildwp.com>
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace WPPilot\Tests\Unit;

use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;
use WP_Error;

/**
 * Upload links name their creator, their site and themselves.
 *
 * The token used to carry only a path and limits, signed with the salts every site of a network
 * shares: a link made on one network site wrote on another, and outlived its creator's rights.
 */
final class UploadLinkBindingTest extends TestCase
{
    private static function load(): void
    {
        if (!function_exists('get_current_blog_id')) {
            eval('function get_current_blog_id(): int { return (int) ($GLOBALS["wppilot_test_blog_id"] ?? 1); }');
        }
        if (!function_exists('get_transient')) {
            eval('function get_transient(string $k): mixed { return $GLOBALS["wppilot_test_transients"][$k] ?? false; }');
        }
        require_once dirname(__DIR__, 2) . '/includes/links/upload.php';
    }

    /** @param array<string, mixed> $extra */
    private static function token(array $extra): string
    {
        $token = wppilot_sign_upload_payload(array_merge([
            'path' => '/tmp/x.txt',
            'expires_at' => time() + 600,
            'max_bytes' => 10,
            'overwrite' => false,
            'create_directories' => true,
        ], $extra));
        self::assertIsString($token);

        return $token;
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_a_link_that_names_no_creator_is_refused(): void
    {
        self::load();
        $payload = wppilot_verify_upload_token(self::token([]));

        self::assertInstanceOf(WP_Error::class, $payload);
        self::assertSame('invalid_upload_token', $payload->get_error_code());
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_a_link_works_only_on_its_own_site_and_only_once(): void
    {
        self::load();
        $payload = wppilot_verify_upload_token(self::token(['user_id' => 1, 'blog_id' => 2, 'link_id' => 'abc']));
        self::assertIsArray($payload);

        $GLOBALS['wppilot_test_blog_id'] = 3;
        $other = wppilot_upload_link_access_error($payload);
        self::assertInstanceOf(WP_Error::class, $other);
        self::assertSame('invalid_upload_token', $other->get_error_code());

        $GLOBALS['wppilot_test_blog_id'] = 2;
        $GLOBALS['wppilot_test_transients'][wppilot_upload_link_used_key('abc')] = '1';
        $used = wppilot_upload_link_access_error($payload);
        self::assertInstanceOf(WP_Error::class, $used);
        self::assertSame('upload_token_used', $used->get_error_code());
    }
}
