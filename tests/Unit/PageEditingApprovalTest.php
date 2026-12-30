<?php

// SPDX-FileCopyrightText: 2026 GoBuildWP <dev@gobuildwp.com>
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace WPPilot\Tests\Unit;

use PHPUnit\Framework\TestCase;
use WPPilot_Test_State;

require_once dirname(__DIR__, 2) . '/includes/approvals/log.php';

/** "Approve all page editing": one approval for a whole page job, never for anything that deletes or costs money. */
final class PageEditingApprovalTest extends TestCase
{
    /** @var array<string, mixed> */
    private array $savedOptions = [];

    private mixed $savedDb = null;

    protected function setUp(): void
    {
        // No database: the approval log then records nothing, and the approvals themselves are options.
        $this->savedDb = $GLOBALS['wpdb'] ?? null;
        $GLOBALS['wpdb'] = null;
        $this->savedOptions = WPPilot_Test_State::$options;
        unset(WPPilot_Test_State::$options[WPPILOT_CONFIRMATION_SESSIONS_OPTION], WPPilot_Test_State::$options[WPPILOT_CONFIRMATION_ALWAYS_ASK_OPTION]);
    }

    protected function tearDown(): void
    {
        WPPilot_Test_State::$options = $this->savedOptions;
        $GLOBALS['wpdb'] = $this->savedDb;
    }

    private function request(string $ability, string $risk = 'destructive'): string
    {
        $id = bin2hex(random_bytes(16));
        $all = WPPilot_Test_State::$options[WPPILOT_CONFIRMATION_REQUESTS_OPTION] ?? [];
        $all[$id] = ['id' => $id, 'status' => 'pending', 'ability' => $ability, 'risk' => $risk, 'user_id' => 7, 'credential' => 'token:1', 'created_at' => time(), 'expires_at' => time() + 600];
        WPPilot_Test_State::$options[WPPILOT_CONFIRMATION_REQUESTS_OPTION] = $all;

        return $id;
    }

    private function covers(string $ability, string $risk = 'destructive', int $user = 7, string $credential = 'token:1'): bool
    {
        return wppilot_confirmation_claim_session($ability, $risk, 'hash', $user, $credential) > 0;
    }

    public function testOneApprovalCoversTheWholePageJobAndNothingElse(): void
    {
        self::assertTrue(wppilot_confirmation_grant_session($this->request('wppilot/elementor-build-page'), 3, page_editing: true));

        self::assertTrue($this->covers('wppilot/elementor-build-page'));
        self::assertTrue($this->covers('wppilot/elementor-replace-text'));
        self::assertTrue($this->covers('wppilot/gutenberg-write-content'));
        foreach (['delete-post', 'elementor-delete-element', 'elementor-publish-site', 'apply-preview', 'woocommerce-create-refund', 'update-plugin', 'search-replace-apply', 'site-backup-restore', 'execute-ability', 'safe-update'] as $name) {
            self::assertFalse($this->covers('wppilot/' . $name), $name);
        }
        self::assertFalse($this->covers('page-editing'));
        self::assertFalse($this->covers('wppilot/elementor-build-page', 'critical'));
        self::assertFalse($this->covers('wppilot/elementor-build-page', user: 8), 'another user');
        self::assertFalse($this->covers('wppilot/elementor-build-page', credential: 'token:2'), 'another connection');
    }

    public function testItIsOnlyOfferedForPageEditing(): void
    {
        self::assertFalse(wppilot_confirmation_grant_session($this->request('wppilot/delete-post'), 3, page_editing: true));
        self::assertSame([], wppilot_confirmation_sessions());
    }

    public function testASingleAbilityApprovalStaysNarrow(): void
    {
        self::assertTrue(wppilot_confirmation_grant_session($this->request('wppilot/elementor-build-page'), 3));
        self::assertTrue($this->covers('wppilot/elementor-build-page'));
        self::assertFalse($this->covers('wppilot/elementor-replace-text'));
    }

    public function testTheAlwaysAskListWinsAndTheCallsRunOut(): void
    {
        self::assertTrue(wppilot_confirmation_grant_session($this->request('wppilot/elementor-build-page'), 3, page_editing: true));
        wppilot_confirmation_set_always_ask(['wppilot/elementor-replace-text'], 3);
        self::assertFalse($this->covers('wppilot/elementor-replace-text'));
        for ($i = 0; $i < WPPILOT_CONFIRMATION_SESSION_CALLS; $i++) {
            self::assertTrue($this->covers('wppilot/elementor-build-page'), (string) $i);
        }
        self::assertFalse($this->covers('wppilot/elementor-build-page'));
    }

    public function testEveryListedAbilityIsAllowedByName(): void
    {
        foreach (WPPILOT_CONFIRMATION_PAGE_EDITING_ABILITIES as $name) {
            self::assertDoesNotMatchRegularExpression('/delete|publish|trash|refund|order|plugin|theme|backup|execute|user/', $name);
        }
    }
}
