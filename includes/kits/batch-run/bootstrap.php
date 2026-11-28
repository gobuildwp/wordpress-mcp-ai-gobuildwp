<?php

// SPDX-FileCopyrightText: 2026 GoBuildWP <dev@gobuildwp.com>
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace GoBuildWP\Kits\BatchRun;

if (!defined('ABSPATH')) {
    exit();
}

/**
 * batch-run: run an ordered list of other abilities in one call.
 *
 * Every step is run through Runtime\run_ability(), so it meets the same controls a direct call
 * would: the host's safety profile and token scope, its confirmation contract (a destructive step
 * still needs its own `confirm: true`), the preview and design gates, the ability's own permission
 * callback and input validation, and its change-log record. The batch adds nothing a step could
 * use to skip them, and records nothing itself: each step's write is recorded by that step.
 *
 * Two abilities, because a risk class is declared once at registration and cannot follow the
 * steps a call carries. gobuildwp/batch-read takes only read-only steps and is itself read-only,
 * so it keeps working under the Read-only profile and Read Mode. gobuildwp/batch-run takes writes
 * too and is declared destructive, the highest class it can carry, because it refuses critical
 * steps: so it needs confirmation, is held by every approval mode that holds destructive calls,
 * and is never shown as read-only.
 */
require_once __DIR__ . '/src/batch.php';

return [
    'ability_files' => [
        __DIR__ . '/src/abilities/batch-read.php',
        __DIR__ . '/src/abilities/batch-run.php',
    ],
];
