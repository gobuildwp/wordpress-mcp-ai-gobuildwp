<?php

// SPDX-FileCopyrightText: 2026 GoBuildWP <dev@gobuildwp.com>
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace WPPilot\Tests\Unit;

use PHPUnit\Framework\TestCase;

use function WPPilot\Mcp\tool_result;

/**
 * An ability that reports failure as `{success: false, error}` must reach an MCP client as a tool
 * error, as it does through the MCP adapter's own handler; otherwise the agent reads a no-op as done.
 */
final class TransportFailureResultTest extends TestCase
{
    public function testSuccessFalseWithAnErrorIsAToolError(): void
    {
        $result = tool_result([
            'success' => false,
            'error' => "Element 'nope999' not found on post 1295.",
            'receipt' => ['change_id' => null],
        ]);

        self::assertTrue($result['isError']);
        self::assertSame(['change_id' => null], $result['structuredContent']['receipt'], 'The receipt still says why nothing changed.');
    }

    public function testSuccessTrueStaysASuccess(): void
    {
        self::assertFalse(tool_result(['success' => true, 'post_id' => 1])['isError']);
    }

    public function testSuccessFalseWithoutAnErrorMessageIsNotGuessedAt(): void
    {
        // A dry run or a check may legitimately say success=false with no error text.
        self::assertFalse(tool_result(['success' => false])['isError']);
        self::assertFalse(tool_result(['success' => false, 'error' => '  '])['isError']);
    }

    public function testAResultWithoutASuccessKeyIsUnchanged(): void
    {
        self::assertFalse(tool_result(['error' => 'listed as data', 'items' => []])['isError']);
    }
}
