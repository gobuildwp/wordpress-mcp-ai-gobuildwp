<?php

// SPDX-FileCopyrightText: 2026 GoBuildWP <dev@gobuildwp.com>
// SPDX-License-Identifier: GPL-2.0-or-later

/**
 * One shape for the MCP Adapter's response bodies.
 *
 * The bundled adapter shares its classes with every other plugin that ships a copy, and the
 * newest copy on the site is the one that runs. Up to 0.6 it answers with nested arrays; since
 * 0.7 with `stdClass` and JsonSerializable record objects. Code that reads or corrects a
 * response goes through here, so it works with either.
 */

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit();
}

/**
 * A response body with its JSON objects as arrays, encoding to the same JSON as the original.
 *
 * An object that would come out as a JSON list - an empty one, or one with the keys 0, 1, 2... -
 * stays a `stdClass`, because as an array it would be encoded as `[]`.
 */
function wppilot_mcp_plain_body(mixed $value): mixed
{
    if ($value instanceof JsonSerializable) {
        return wppilot_mcp_plain_body($value->jsonSerialize());
    }
    if ($value instanceof stdClass) {
        $fields = array_map('wppilot_mcp_plain_body', get_object_vars($value));

        return array_is_list($fields) ? (object) $fields : $fields;
    }

    return is_array($value) ? array_map('wppilot_mcp_plain_body', $value) : $value;
}
