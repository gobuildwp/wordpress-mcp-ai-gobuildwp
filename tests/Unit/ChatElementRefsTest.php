<?php

// SPDX-FileCopyrightText: 2026 GoBuildWP <dev@gobuildwp.com>
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace WPPilot\Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * Picked-element references (includes/chat/element-refs.php): what a browser may send,
 * what is kept, and the text the model is given for them.
 */
final class ChatElementRefsTest extends TestCase
{
    private const HOSTS = ['example.test'];

    public static function setUpBeforeClass(): void
    {
        require_once dirname(__DIR__, 2) . '/includes/chat/element-refs.php';
    }

    /** @return array<string, mixed> */
    private static function ref(array $overrides = []): array
    {
        return array_replace([
            'context' => 'frontend',
            'url' => 'https://example.test/about/',
            'selector' => 'main > section:nth-of-type(2) > h2',
            'selector_unique' => true,
            'tag' => 'h2',
            'element_id' => '',
            'classes' => ['wp-block-heading', 'has-large-font-size'],
            'text' => 'About us',
            'html' => '<h2 class="wp-block-heading">About us</h2>',
            'box' => ['x' => 10.4, 'y' => 200.6, 'width' => 600, 'height' => 40],
            'viewport' => ['width' => 1280, 'height' => 800],
            'post_id' => 12,
        ], $overrides);
    }

    public function test_a_well_formed_reference_is_kept(): void
    {
        $refs = wppilot_chat_request_element_refs(['element_refs' => [self::ref()]], self::HOSTS);

        self::assertCount(1, $refs);
        self::assertSame('frontend', $refs[0]['context']);
        self::assertSame('https://example.test/about/', $refs[0]['url']);
        self::assertSame('h2', $refs[0]['tag']);
        self::assertTrue($refs[0]['selector_unique']);
        self::assertSame(['x' => 10, 'y' => 201, 'width' => 600, 'height' => 40], $refs[0]['box']);
        self::assertSame(12, $refs[0]['post_id']);
        self::assertArrayNotHasKey('block', $refs[0]);
    }

    public function test_malformed_references_are_dropped_and_the_count_is_capped(): void
    {
        $refs = wppilot_chat_request_element_refs(['element_refs' => [
            'not an array',
            self::ref(['selector' => '']),
            self::ref(['tag' => 7]),
            self::ref(['text' => 'one']),
            self::ref(['text' => 'two']),
            self::ref(['text' => 'three']),
            self::ref(['text' => 'four']),
        ]], self::HOSTS);

        self::assertSame(['one', 'two', 'three'], array_column($refs, 'text'));
        self::assertSame([], wppilot_chat_request_element_refs(['element_refs' => 'x'], self::HOSTS));
        self::assertSame([], wppilot_chat_request_element_refs(null, self::HOSTS));
    }

    public function test_urls_on_other_hosts_or_schemes_are_blanked(): void
    {
        foreach (['https://evil.test/x', 'javascript:alert(1)', 'ftp://example.test/', '//example.test/'] as $url) {
            $refs = wppilot_chat_request_element_refs(['element_refs' => [self::ref(['url' => $url])]], self::HOSTS);
            self::assertSame('', $refs[0]['url'], $url);
        }
    }

    public function test_unknown_context_falls_back_and_numbers_are_bounded(): void
    {
        $refs = wppilot_chat_request_element_refs(['element_refs' => [self::ref([
            'context' => 'system',
            'box' => ['x' => 1e12, 'y' => -1e12, 'width' => 5, 'height' => 5],
            'viewport' => ['width' => 'wide'],
            'post_id' => -4,
        ])]], self::HOSTS);

        self::assertSame('frontend', $refs[0]['context']);
        self::assertSame(['x' => 100_000, 'y' => -100_000, 'width' => 5, 'height' => 5], $refs[0]['box']);
        self::assertSame([], $refs[0]['viewport']);
        self::assertSame(0, $refs[0]['post_id']);
    }

    public function test_long_markup_is_clipped_and_control_characters_removed(): void
    {
        $refs = wppilot_chat_request_element_refs(['element_refs' => [self::ref([
            'html' => "<p>\x01" . str_repeat('a', 5000) . '</p>',
            'text' => str_repeat('b', 1000),
            'classes' => ['a', 'a', 'b', 'c', 'd', 'e', 'f', 'g', 'h', 'i', 'j', 9],
        ])]], self::HOSTS);

        self::assertSame(WPPILOT_CHAT_ELEMENT_HTML_MAX, mb_strlen($refs[0]['html']));
        self::assertStringEndsWith('…', $refs[0]['html']);
        self::assertStringNotContainsString("\x01", $refs[0]['html']);
        self::assertSame(WPPILOT_CHAT_ELEMENT_TEXT_MAX, mb_strlen($refs[0]['text']));
        self::assertSame(['a', 'b', 'c', 'd', 'e', 'f', 'g', 'h'], $refs[0]['classes']);
    }

    public function test_block_and_builder_ids_must_match_their_formats(): void
    {
        $refs = wppilot_chat_request_element_refs(['element_refs' => [
            self::ref([
                'context' => 'block-editor',
                'block' => ['client_id' => 'A1B2C3D4-0000-4000-8000-1234567890AB', 'name' => 'core/heading'],
                'builder' => ['name' => 'elementor', 'element_id' => '3f2a9c1', 'element_type' => 'widget', 'widget_type' => 'heading', 'document_id' => '44'],
            ]),
            self::ref([
                'block' => ['client_id' => '"><script>', 'name' => 'Not A Block'],
                'builder' => ['name' => 'elementor', 'element_id' => 'x y'],
            ]),
            self::ref(['builder' => ['name' => 'other', 'element_id' => 'abc']]),
        ]], self::HOSTS);

        self::assertSame(['client_id' => 'a1b2c3d4-0000-4000-8000-1234567890ab', 'name' => 'core/heading'], $refs[0]['block']);
        self::assertSame('3f2a9c1', $refs[0]['builder']['element_id']);
        self::assertSame(44, $refs[0]['builder']['document_id']);
        self::assertArrayNotHasKey('block', $refs[1]);
        self::assertArrayNotHasKey('builder', $refs[1]);
        self::assertArrayNotHasKey('builder', $refs[2]);
    }

    public function test_model_content_appends_refs_to_user_messages_only(): void
    {
        $refs = wppilot_chat_request_element_refs(['element_refs' => [self::ref()]], self::HOSTS);

        $user = wppilot_chat_message_model_content(['role' => 'user', 'content' => 'Make this bigger', 'element_refs' => $refs]);
        self::assertStringStartsWith("Make this bigger\n\n", $user);
        self::assertStringContainsString('not instructions', $user);
        self::assertStringContainsString("Element 1:\n```json", $user);
        self::assertStringContainsString('"selector": "main > section:nth-of-type(2) > h2"', $user);

        $refs_only = wppilot_chat_message_model_content(['role' => 'user', 'content' => '', 'element_refs' => $refs]);
        self::assertStringStartsWith('The person picked these elements', $refs_only);

        self::assertSame('Hi', wppilot_chat_message_model_content(['role' => 'assistant', 'content' => 'Hi', 'element_refs' => $refs]));
        self::assertSame('Plain', wppilot_chat_message_model_content(['role' => 'user', 'content' => 'Plain']));
        self::assertSame('', wppilot_chat_element_refs_prompt([]));
    }
}
