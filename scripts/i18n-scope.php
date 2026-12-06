<?php

// SPDX-FileCopyrightText: 2026 GoBuildWP <dev@gobuildwp.com>
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

/**
 * Which files feed languages/wppilot.pot.
 *
 * Only text a person reads in wp-admin (screens, notices, settings, emails, the
 * consent and device screens, the login 2FA step, the maintenance page) is
 * translated. Ability labels, descriptions, input/output schemas and the errors
 * abilities return are read by AI agents, and the website's tools reference and
 * its checks are built from them, so those files stay out of the .pot and no
 * translation file can carry their strings. includes/i18n.php adds a second
 * line of defence: MCP, Abilities API and Cloud REST requests never load the
 * translations at all, so a mixed file in scope cannot leak Spanish to an agent.
 *
 * `**` crosses folders, `*` does not. Exclude wins over include.
 */
return [
    'include' => [
        'wppilot.php',
        'includes/**',
    ],
    'exclude' => [
        // Ability definitions and the machinery agents talk to.
        'includes/abilities/**',
        'includes/elementor/**',
        'includes/design/abilities/**',
        'includes/skills/abilities/**',
        'includes/skills/prompts.php',
        'includes/troubleshoot/doctor-ability.php',
        'includes/mcp/**',
        'includes/rest/**',
        'includes/rest-bridge.php',
        'includes/oauth/endpoints/register.php',
        'includes/oauth/endpoints/introspect.php',
        'includes/oauth/endpoints/revoke.php',
        'includes/oauth/endpoints/token.php',
        'includes/oauth/endpoints/legacy-fallback.php',
        'includes/oauth/discovery-cache.php',
        'includes/oauth/cli.php',
        'includes/oauth/client-validation.php',
        'includes/cloud/**',
        'includes/cli/**',
        'includes/sandbox/**',
        'includes/safety.php',
        'includes/safe-fetch.php',
        'includes/foreign-gate.php',
        'includes/gate-pipeline.php',
        'includes/output-guard.php',
        'includes/idempotency.php',
        'includes/ledger-chain.php',
        'includes/ledger-map.php',
        'includes/wp-cli-policy.php',
        'includes/read-mode.php',
        'includes/refused-calls.php',
        'includes/rate-limit.php',
        'includes/pdf-text.php',
        'includes/filesystem.php',
        'includes/file-write-guard.php',
        'includes/content-guard.php',
        'includes/confirmation.php',
        'includes/post-lock.php',
        'includes/child-theme.php',
        'includes/widgets.php',
        'includes/agent-context.php',
        'includes/write-receipts.php',
        'includes/restore-points.php',
        // Design engine internals: what agents send and get back.
        'includes/design/adopt.php',
        'includes/design/capture.php',
        'includes/design/contract.php',
        'includes/design/contrast.php',
        'includes/design/distinct.php',
        'includes/design/gate.php',
        'includes/design/generate.php',
        'includes/design/parser.php',
        'includes/design/preflight.php',
        'includes/design/rendered.php',
        'includes/design/revisions.php',
        'includes/design/spec.php',
        'includes/design/typefaces.php',
        'includes/skills/parser.php',
        // Chat: the model's side of the conversation.
        'includes/chat/ai.php',
        'includes/chat/tools.php',
        // Kits are portable ability bundles; only their person-facing parts are in.
        'includes/kits/*/src/**',
        'includes/kits/*/tests/**',
        'includes/kits/*/kit.php',
        'includes/kits/_runtime/**',
        // Prebuilt chat bundle: its strings come from src/chat at build time.
        'includes/assets/chat/**',
        'includes/assets/visual-runtime.js',
        'includes/assets/gutenberg-finalizer.js',
        'includes/kits/site-header/src/probe.js',
    ],
    // Exceptions to the excludes above: person-facing files inside excluded folders.
    'force' => [
        'includes/kits/security-2fa/src/profile.php',
        'includes/kits/security-2fa/src/login.php',
        'includes/kits/maintenance-mode/src/mode.php',
        'includes/kits/scheduled-audits/src/report.php',
        'includes/kits/admin-lock/src/lock.php',
    ],
];
