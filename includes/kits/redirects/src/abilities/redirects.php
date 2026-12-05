<?php

// SPDX-FileCopyrightText: 2026 GoBuildWP <dev@gobuildwp.com>
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace WPPilot\Kits\Redirects;

use WP_Error;
use WPPilot\Kits\Runtime;

if (!defined('ABSPATH')) {
    exit();
}

const DRY_RUN_PROPERTY = [
    'type' => 'boolean',
    'default' => false,
    'description' => 'true to check everything and show what would change, without saving.',
];

wp_register_ability('wppilot/redirect-list', [
    'label' => __('List Redirects', domain: 'wppilot'),
    'description' => sprintf(
        /* translators: %d: most redirects the site keeps. */
        __(
            'Lists this site\'s own redirects, newest first: id, source (a path, or a pattern for match regex), match (exact; prefix for a path and everything under it; regex), target, type (301 or 308 permanent, 302 or 307 temporary, 410 gone, 451 unavailable for legal reasons), origin (manual, or auto when made because a published URL changed), hit count and last hit (Unix time; counts are a floor). Also says whether automatic redirects are on, off, or made elsewhere (elsewhere: the site\'s redirect plugin gets them instead). Up to %d redirects are kept. Redirects stored by plugins such as Redirection, Rank Math or Yoast are not listed.',
            domain: 'wppilot',
        ),
        MAX_RULES,
    ),
    'category' => 'seo',
    'input_schema' => [
        'type' => 'object',
        'default' => [],
        'properties' => [
            'origin' => ['type' => 'string', 'enum' => ['any', 'manual', 'auto'], 'default' => 'any'],
            'search' => ['type' => 'string', 'maxLength' => 200, 'description' => 'Only redirects whose source or target contains this text.'],
            'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => MAX_RULES, 'default' => 100],
            'offset' => ['type' => 'integer', 'minimum' => 0, 'default' => 0],
        ],
        'additionalProperties' => false,
    ],
    'output_schema' => ['type' => 'object'],
    'execute_callback' => static fn(array $input = []): array => list_rules($input),
    'permission_callback' => static fn(): bool => Runtime\can_run(),
    'meta' => [
        'show_in_rest' => true,
        'mcp' => ['public' => true],
        'annotations' => ['readonly' => true, 'destructive' => false, 'idempotent' => true],
    ],
]);

wp_register_ability('wppilot/redirect-create', [
    'label' => __('Create a Redirect', domain: 'wppilot'),
    'description' => sprintf(
        /* translators: 1: most redirects one request may pass through, 2: most regex redirects, 3: longest regex. */
        __(
            'Adds a redirect from a path on this site. type: 301 (moved permanently, the default), 302 (temporary), 307 (temporary, keeps the request method), 308 (permanent, keeps the request method), 410 (gone) or 451 (unavailable for legal reasons); 410 and 451 take no target. match exact (default) redirects that path only; prefix redirects the path and everything under it, keeping the rest of the path (/old/a goes to /new/a); regex takes source as a PCRE pattern (no delimiters, at most %3$d characters, starting with ^/) matched case-insensitively against the decoded path without its query string or trailing slash (/blog/2020/post), and target may use $1 to $9 from its capture groups in its path or query. Exact rules are checked first, then the longest prefix, then regex rules in the order they were made. A regex that matches the home page or any made-up path (a catch-all such as ^/.*), matches a WordPress endpoint, or backtracks too much is refused; at most %2$d regex redirects. Matching ignores case, a trailing slash and the query string, and the visitor\'s query string is passed on. target is a path on this site or an http(s) URL; IP addresses are refused. Refused: the dashboard, login, REST API, XML-RPC and cron URLs, a source that already redirects, and anything that would make a loop or a chain of more than %1$d redirects. Recorded in the change log so it can be undone. Run wppilot/redirect-test afterwards to check it.',
            domain: 'wppilot',
        ),
        MAX_HOPS,
        MAX_REGEX_RULES,
        MAX_REGEX_LENGTH,
    ),
    'category' => 'seo',
    'input_schema' => [
        'type' => 'object',
        'properties' => [
            'source' => ['type' => 'string', 'minLength' => 1, 'maxLength' => MAX_PATH_LENGTH, 'description' => 'Path to redirect, for example /old-page/. A full URL on this site is accepted and reduced to its path. For match regex, a pattern such as ^/blog/(\d{4})/(.+)$.'],
            'target' => ['type' => 'string', 'maxLength' => MAX_TARGET_LENGTH, 'description' => 'Where to send visitors: /new-page/ or https://example.com/page; with match regex, $1..$9 insert capture groups (/news/$2). Leave out for a 410 or 451.'],
            'type' => ['type' => 'integer', 'enum' => TYPES, 'default' => 301],
            'match' => ['type' => 'string', 'default' => 'exact', 'description' => 'exact, prefix or regex.'],
            'dry_run' => DRY_RUN_PROPERTY,
        ],
        'required' => ['source'],
        'additionalProperties' => false,
    ],
    'output_schema' => ['type' => 'object'],
    'execute_callback' => static fn(array $input): array|WP_Error => create_rule($input),
    'permission_callback' => static fn(): bool => Runtime\can_run(),
    'meta' => [
        'show_in_rest' => true,
        'mcp' => ['public' => true],
        'annotations' => ['readonly' => false, 'destructive' => false, 'idempotent' => false],
    ],
]);

wp_register_ability('wppilot/redirect-delete', [
    'label' => __('Delete Redirects', domain: 'wppilot'),
    'description' => sprintf(
        /* translators: %d: most redirects one call may delete. */
        __(
            'Deletes redirects by id (from wppilot/redirect-list), at most %d per call. All ids must exist or nothing is deleted. Visitors to a deleted redirect\'s source get whatever WordPress serves there, often a 404. Each deletion is recorded in the change log and can be undone. Run with dry_run first.',
            domain: 'wppilot',
        ),
        MAX_DELETE,
    ),
    'category' => 'seo',
    'input_schema' => [
        'type' => 'object',
        'properties' => [
            'ids' => ['type' => 'array', 'items' => ['type' => 'string', 'pattern' => '^r[0-9a-f]{32}$'], 'minItems' => 1, 'maxItems' => MAX_DELETE, 'uniqueItems' => true],
            'dry_run' => DRY_RUN_PROPERTY,
        ],
        'required' => ['ids'],
        'additionalProperties' => false,
    ],
    'output_schema' => ['type' => 'object'],
    'execute_callback' => static fn(array $input): array|WP_Error => delete_rules($input),
    'permission_callback' => static fn(): bool => Runtime\can_run(),
    'meta' => [
        'show_in_rest' => true,
        'mcp' => ['public' => true],
        'annotations' => ['readonly' => false, 'destructive' => true, 'idempotent' => false],
    ],
]);

wp_register_ability('wppilot/redirect-suggest', [
    'label' => __('Suggest Redirects for 404s', domain: 'wppilot'),
    'description' => __(
        'Goes through the most-hit paths in the 404 log (wppilot/not-found-log) that no redirect covers and suggests a published page for each: one that used to have that slug (reason old_slug) or has it now (reason same_slug). Paths with no likely page are listed as unmatched. Creates nothing: check each target, then call wppilot/redirect-create.',
        domain: 'wppilot',
    ),
    'category' => 'seo',
    'input_schema' => [
        'type' => 'object',
        'default' => [],
        'properties' => [
            'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 50, 'default' => 20],
        ],
        'additionalProperties' => false,
    ],
    'output_schema' => ['type' => 'object'],
    'execute_callback' => static fn(array $input = []): array => suggest($input),
    'permission_callback' => static fn(): bool => Runtime\can_run(),
    'meta' => [
        'show_in_rest' => true,
        'mcp' => ['public' => true],
        'annotations' => ['readonly' => true, 'destructive' => false, 'idempotent' => true],
    ],
]);

wp_register_ability('wppilot/redirect-test', [
    'label' => __('Test a Redirect', domain: 'wppilot'),
    'description' => sprintf(
        /* translators: %d: most redirects one request may pass through. */
        __(
            'Shows where a path on this site ends up through the stored redirects: every hop (from, to, type, redirect id), the final path or URL, and whether it is gone (410 or 451), loops, passes through more than %d redirects or leaves the site. Regex redirects are matched as when serving. Simulated without a request, so other plugins\' redirects and WordPress\'s own canonical redirects are not included.',
            domain: 'wppilot',
        ),
        MAX_HOPS,
    ),
    'category' => 'seo',
    'input_schema' => [
        'type' => 'object',
        'properties' => [
            'path' => ['type' => 'string', 'minLength' => 1, 'maxLength' => MAX_TARGET_LENGTH, 'description' => 'A path such as /old-page/, or a full URL on this site.'],
        ],
        'required' => ['path'],
        'additionalProperties' => false,
    ],
    'output_schema' => ['type' => 'object'],
    'execute_callback' => static fn(array $input): array|WP_Error => test_path($input),
    'permission_callback' => static fn(): bool => Runtime\can_run(),
    'meta' => [
        'show_in_rest' => true,
        'mcp' => ['public' => true],
        'annotations' => ['readonly' => true, 'destructive' => false, 'idempotent' => true],
    ],
]);

wp_register_ability('wppilot/redirect-import', [
    'label' => __('Import Redirects from CSV', domain: 'wppilot'),
    'description' => sprintf(
        /* translators: 1: largest CSV in KB, 2: most redirects the site keeps, 3: most redirects one request may pass through. */
        __(
            'Imports redirects from CSV text (at most %1$d KB): columns source, target, type (301, 302, 307, 308, 410 or 451; default 301) and match (exact, prefix or regex; default exact; a regex source is a pattern checked as in wppilot/redirect-create), with an optional header row naming them in any order (from/old and to/new/destination are understood too); comma, semicolon or tab separated. Every row is checked like wppilot/redirect-create, and the report gives each row a status: create, unchanged (already exists), conflict (the source already redirects elsewhere; existing redirects are never overwritten), duplicate_in_file, invalid, loop, chain (more than %3$d redirects) or full (the site keeps at most %2$d). chains lists allowed routes that still pass through more than one redirect. Run with dry_run true first and show the person the report. A real import writes nothing while any row has a problem, unless skip_invalid is true, which imports only the create rows. Each created redirect is recorded in the change log and can be undone.',
            domain: 'wppilot',
        ),
        MAX_IMPORT_BYTES / 1024,
        MAX_RULES,
        MAX_HOPS,
    ),
    'category' => 'seo',
    'input_schema' => [
        'type' => 'object',
        'properties' => [
            'csv' => ['type' => 'string', 'minLength' => 1, 'maxLength' => MAX_IMPORT_BYTES, 'description' => 'The CSV text itself.'],
            'dry_run' => DRY_RUN_PROPERTY,
            'skip_invalid' => ['type' => 'boolean', 'default' => false, 'description' => 'true to import the valid rows and skip the rest.'],
        ],
        'required' => ['csv'],
        'additionalProperties' => false,
    ],
    'output_schema' => ['type' => 'object'],
    'execute_callback' => static fn(array $input): array|WP_Error => import_rules($input),
    'permission_callback' => static fn(): bool => Runtime\can_run(),
    'meta' => [
        'show_in_rest' => true,
        'mcp' => ['public' => true],
        'annotations' => ['readonly' => false, 'destructive' => false, 'idempotent' => false],
    ],
]);

wp_register_ability('wppilot/redirect-export', [
    'label' => __('Export Redirects as CSV', domain: 'wppilot'),
    'description' => __(
        'Returns this site\'s own redirects as CSV text, oldest first, with the columns source, target, type, match, origin, hits and last_hit (UTC). The first four are what wppilot/redirect-import reads, so an export imports back as is, on this site or another. Redirects stored by plugins such as Redirection, Rank Math or Yoast are not included.',
        domain: 'wppilot',
    ),
    'category' => 'seo',
    'input_schema' => [
        'type' => 'object',
        'default' => [],
        'properties' => [
            'origin' => ['type' => 'string', 'enum' => ['any', 'manual', 'auto'], 'default' => 'any'],
        ],
        'additionalProperties' => false,
    ],
    'output_schema' => [
        'type' => 'object',
        'properties' => [
            'csv' => ['type' => 'string'],
            'count' => ['type' => 'integer'],
            'columns' => ['type' => 'array', 'items' => ['type' => 'string']],
        ],
    ],
    'execute_callback' => static fn(array $input = []): array => export_rules($input),
    'permission_callback' => static fn(): bool => Runtime\can_run(),
    'meta' => [
        'show_in_rest' => true,
        'mcp' => ['public' => true],
        'annotations' => ['readonly' => true, 'destructive' => false, 'idempotent' => true],
    ],
]);
