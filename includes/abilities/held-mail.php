<?php

// SPDX-FileCopyrightText: 2026 GoBuildWP <dev@gobuildwp.com>
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit();
}

/*
 * The held email queue, read only (includes/mail-hold.php). There is deliberately no ability to
 * send or discard held email: a person decides that on GoBuildWP > Held email. The body and
 * headers are never returned either, because a held mail can carry a password-reset or login
 * link that an agent must not be able to follow.
 */

wp_register_ability('wppilot/list-held-mails', [
    'label' => __('List Held Email', domain: 'wppilot'),
    'description' => __(
        'Lists email WordPress tried to send during agent work and GoBuildWP held instead, newest first: id, recipients, subject, the ability that was running, number of attachments, and when it expires. Held email is not sent until a person sends it from GoBuildWP > Held email in wp-admin; agents cannot send or discard it. Tell the user when something you did is waiting there. Expired email is discarded, never sent. The body and headers are not returned.',
        domain: 'wppilot',
    ),
    'category' => 'diagnostics',
    'input_schema' => [
        'type' => 'object',
        'default' => [],
        'properties' => [
            'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 200, 'default' => 50],
        ],
        'additionalProperties' => false,
    ],
    'output_schema' => ['type' => 'object'],
    'execute_callback' => static function (array $input): array {
        wppilot_held_mail_prune();
        $index = wppilot_held_mail_index();
        $mails = [];
        foreach (array_slice($index, 0, (int) ($input['limit'] ?? 50), preserve_keys: true) as $id => $entry) {
            $mails[] = [
                'id' => $id,
                'to' => $entry['to'],
                'subject' => $entry['subject'],
                'ability' => $entry['ability'],
                'attachments' => $entry['attachments'],
                'held_at' => gmdate('c', $entry['created_at']),
                'expires_at' => gmdate('c', $entry['expires_at']),
            ];
        }

        return [
            'hold_enabled' => wppilot_hold_agent_mail_enabled(),
            'count' => count($index),
            'mails' => $mails,
            'release_url' => admin_url('admin.php?page=wppilot-held-mail'),
        ];
    },
    'permission_callback' => 'wppilot_permission_callback',
    'meta' => [
        'show_in_rest' => true,
        'mcp' => ['public' => true],
        'annotations' => ['readonly' => true, 'destructive' => false, 'idempotent' => true],
    ],
]);
