<?php

// SPDX-FileCopyrightText: 2026 GoBuildWP <dev@gobuildwp.com>
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace WPPilot\Tests\Unit;

use JsonSerializable;
use PHPUnit\Framework\TestCase;

/**
 * The adapter's response bodies are arrays up to 0.6 and objects from 0.7 on. Whatever GoBuildWP
 * reads has to look the same, and whatever it writes back has to encode to the same JSON.
 */
final class McpResponseBodyTest extends TestCase
{
    public function testAnArrayBodyIsUnchanged(): void
    {
        $body = ['jsonrpc' => '2.0', 'id' => 1, 'result' => ['tools' => [], 'x' => [1, null, 'a']]];

        self::assertSame($body, wppilot_mcp_plain_body($body));
        self::assertNull(wppilot_mcp_plain_body(null));
    }

    public function testObjectsAndRecordsBecomeArraysWithTheSameJson(): void
    {
        $record = new class () implements JsonSerializable {
            public function jsonSerialize(): \stdClass
            {
                return (object) ['name' => 't', 'inputSchema' => (object) ['type' => 'object', 'properties' => new \stdClass()]];
            }
        };
        $body = (object) ['id' => 1, 'result' => (object) ['tools' => [$record], 'keyed' => (object) ['0' => 'a', '1' => 'b'], 'empty' => []]];

        $plain = wppilot_mcp_plain_body($body);

        self::assertIsArray($plain);
        self::assertSame('object', $plain['result']['tools'][0]['inputSchema']['type']);
        self::assertSame(json_encode($body), json_encode($plain));
    }
}
