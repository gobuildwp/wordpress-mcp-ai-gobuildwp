<?php

// SPDX-FileCopyrightText: 2026 GoBuildWP <dev@gobuildwp.com>
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace WPPilot\Tests\Unit;

use PHPUnit\Framework\TestCase;
use WP_Error;

use function WPPilot\Abilities\WordPress\wordpress_primary_builder;
use function WPPilot\Abilities\WordPress\wordpress_search_fields;
use function WPPilot\Abilities\WordPress\wordpress_search_match;
use function WPPilot\Abilities\WordPress\wordpress_search_meta_keys;
use function WPPilot\Abilities\WordPress\wordpress_search_meta_text;

/**
 * search-content's result details: where a search matched, the snippet, builder data read as
 * text, which meta keys may be searched, and the builder label.
 */
final class ContentSearchMatchTest extends TestCase
{
    public function testMatchedInListsEveryFieldAndTheSnippetComesFromTheFirst(): void
    {
        $long = str_repeat('filler ', 30) . 'Our Opening Hours are 9 to 5.';
        $match = wordpress_search_match('opening hours', [
            'title' => 'Contact',
            'content' => $long,
            'excerpt' => 'See opening times',
            'meta:_elementor_data' => 'Opening hours',
        ]);

        self::assertSame(['content', 'excerpt', 'meta:_elementor_data'], $match['matched_in']);
        self::assertStringStartsWith('…', $match['snippet']);
        self::assertStringContainsString('Opening Hours are 9 to 5.', $match['snippet']);
        self::assertSame(['matched_in' => [], 'snippet' => ''], wordpress_search_match('zebra', ['title' => 'Contact']));
    }

    public function testBuilderJsonIsReadAsItsTextLeaves(): void
    {
        $json = (string) json_encode([['elements' => [['settings' => ['title' => 'Book a <b>table</b>', 'size' => 3]]]]]);

        self::assertSame('Book a table', wordpress_search_meta_text($json));
        self::assertSame('plain', wordpress_search_meta_text(' plain '));
        self::assertSame('', wordpress_search_meta_text(null));
    }

    public function testProtectedMetaIsRefusedExceptBuilderData(): void
    {
        self::assertSame(['_elementor_data', 'subtitle'], wordpress_search_meta_keys(['_elementor_data', 'subtitle', '', 'subtitle']));
        self::assertInstanceOf(WP_Error::class, wordpress_search_meta_keys(['_wp_attached_file']));
        self::assertSame(['title', 'excerpt'], wordpress_search_fields(['title', 'excerpt', 'guid']));
        self::assertSame(['title', 'content', 'excerpt'], wordpress_search_fields(null));
    }

    public function testPrimaryBuilder(): void
    {
        self::assertSame('elementor', wordpress_primary_builder(['gutenberg_blocks' => true, 'elementor' => true]));
        self::assertSame('gutenberg', wordpress_primary_builder(['gutenberg_blocks' => true, 'elementor' => false]));
        self::assertSame('classic', wordpress_primary_builder([]));
    }
}
