<?php

// SPDX-FileCopyrightText: 2026 GoBuildWP <dev@gobuildwp.com>
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace WPPilot\Kits\ContentAudit;

if (!defined('ABSPATH')) {
    exit();
}

/**
 * What the keyword clash check reads from the site besides Source: which SEO plugins are active
 * and the raw values of their keyphrase fields. Parsing those values is Clashes' job, so it is
 * tested against a fake of this; WpKeyphrases answers it from WordPress.
 */
interface KeyphraseSource
{
    /**
     * SEO plugins active on this request, supported by the clash check or not, slug => label.
     * Slugs: yoast, rank-math, aioseo, seopress, smartcrawl, tsf, slim-seo.
     *
     * @return array<string, string>
     */
    public function active_seo_plugins(): array;

    /**
     * The stored keyphrase fields of one plugin for these posts, raw, as the plugin wrote them.
     * Field names are those in Clashes::PLUGINS. A post with none of the fields is left out.
     *
     * @param list<int> $ids
     * @return array<int, array<string, string>> post id => field => value
     */
    public function keyphrase_fields(string $plugin, array $ids): array;

    /**
     * @param list<int> $ids
     * @return array<int, array{title: string, type: string, url: string, modified: string}> `modified` is GMT, Y-m-d H:i:s.
     */
    public function post_details(array $ids): array;
}
