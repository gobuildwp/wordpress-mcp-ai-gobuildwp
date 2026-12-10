<?php

// SPDX-FileCopyrightText: 2026 GoBuildWP <dev@gobuildwp.com>
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

/**
 * GoBuildWP Chat: compact, accessible floating AI Chat drawer inside the
 * Gutenberg Block Editor and Elementor Editor.
 */

if (!defined('ABSPATH')) {
    exit();
}

function wppilot_chat_editor_drawer_register_hooks(): void
{
    add_action('enqueue_block_editor_assets', 'wppilot_chat_enqueue_gutenberg_drawer');
    add_action('elementor/editor/after_enqueue_scripts', 'wppilot_chat_enqueue_elementor_drawer');
}

function wppilot_chat_enqueue_gutenberg_drawer(): void
{
    wppilot_chat_enqueue_editor_drawer('gutenberg');
}

function wppilot_chat_enqueue_elementor_drawer(): void
{
    wppilot_chat_enqueue_editor_drawer('elementor');
}

/**
 * Determine whether the current user may open the in-editor AI Chat drawer.
 */
function wppilot_chat_editor_user_can_use(int $post_id = 0): bool
{
    if (!function_exists('wppilot_chat_is_enabled') || !wppilot_chat_is_enabled()) {
        return false;
    }

    if (!function_exists('wppilot_current_user_can_manage') || !wppilot_current_user_can_manage()) {
        return false;
    }

    if (function_exists('current_user_can')) {
        if ($post_id > 0) {
            return current_user_can('edit_post', $post_id);
        }

        return current_user_can('edit_posts');
    }

    return true;
}

/**
 * Resolve the current post ID and builder mode (`gutenberg` or `elementor`).
 *
 * @return array{post_id: int, builder: string, post_type: string, post_title: string}
 */
function wppilot_chat_editor_context(string $builder_mode): array
{
    $builder = $builder_mode === 'elementor' ? 'elementor' : 'gutenberg';

    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only post ID lookup in editor screens.
    $post_id = isset($_GET['post']) && is_scalar($_GET['post']) ? absint($_GET['post']) : 0;
    if ($post_id <= 0 && function_exists('get_the_ID')) {
        $maybe_id = get_the_ID();
        if (is_int($maybe_id) && $maybe_id > 0) {
            $post_id = $maybe_id;
        }
    }
    if ($post_id <= 0 && function_exists('get_queried_object_id')) {
        $post_id = absint(get_queried_object_id());
    }

    $post_type = '';
    $post_title = '';
    if ($post_id > 0 && function_exists('get_post')) {
        $post = get_post($post_id);
        if ($post instanceof WP_Post) {
            $post_type = (string) $post->post_type;
            $post_title = (string) $post->post_title;
        }
    }

    return [
        'post_id' => $post_id,
        'builder' => $builder,
        'post_type' => $post_type,
        'post_title' => $post_title,
    ];
}

/**
 * Build the localized configuration payload for the in-editor drawer script.
 *
 * @return array<string, mixed>
 */
function wppilot_chat_editor_drawer_config(string $builder_mode): array
{
    $context = wppilot_chat_editor_context($builder_mode);
    $status = function_exists('wppilot_chat_status')
        ? wppilot_chat_status()
        : ['available' => false, 'reason' => 'unknown', 'message' => ''];

    $root = function_exists('rest_url')
        ? esc_url_raw(rest_url(WPPILOT_CHAT_REST_NAMESPACE))
        : '';

    return [
        'root' => $root,
        'nonce' => function_exists('wp_create_nonce') ? wp_create_nonce('wp_rest') : '',
        'postId' => $context['post_id'],
        'builder' => $context['builder'],
        'postType' => $context['post_type'],
        'postTitle' => $context['post_title'],
        'status' => $status,
        'consented' => function_exists('wppilot_chat_user_has_consented') ? wppilot_chat_user_has_consented() : false,
        'connectorsUrl' => function_exists('admin_url') ? admin_url('options-connectors.php') : '',
        'chatUrl' => function_exists('wppilot_chat_url') ? wppilot_chat_url() : '',
        'strings' => [
            'title' => __('GoBuildWP AI Chat', domain: 'wppilot'),
            'toggleLabel' => __('AI Chat', domain: 'wppilot'),
            'close' => __('Close AI Chat', domain: 'wppilot'),
            'placeholder' => __('Ask GoBuildWP to inspect or edit this page…', domain: 'wppilot'),
            'send' => __('Send', domain: 'wppilot'),
            'sending' => __('Thinking…', domain: 'wppilot'),
            'refreshModels' => __('Refresh models', domain: 'wppilot'),
            'noProvider' => __('No AI provider is configured yet. Connect an AI provider in Connectors or configure DeepSeek / Moonshot / Z.ai / local Ollama or LM Studio.', domain: 'wppilot'),
            'openConnectors' => __('Open Connectors', domain: 'wppilot'),
            'openFullChat' => __('Full Chat', domain: 'wppilot'),
            'consentTitle' => __('AI requests are sent to your selected provider and may incur provider usage costs.', domain: 'wppilot'),
            'consentAction' => __('I understand, start Chat', domain: 'wppilot'),
            'approve' => __('Approve', domain: 'wppilot'),
            'deny' => __('Deny', domain: 'wppilot'),
            'newChat' => __('New', domain: 'wppilot'),
        ],
    ];
}

function wppilot_chat_enqueue_editor_drawer(string $builder_mode): void
{
    $context = wppilot_chat_editor_context($builder_mode);
    if (!wppilot_chat_editor_user_can_use($context['post_id'])) {
        return;
    }

    if (wp_script_is('wppilot-chat-editor-drawer', 'enqueued')) {
        return;
    }

    $plugin_url = defined('WPPILOT_PLUGIN_URL') ? (string) WPPILOT_PLUGIN_URL : '';
    $version = defined('WPPILOT_VERSION') ? (string) WPPILOT_VERSION : '1.0.0';

    wp_enqueue_style(
        'wppilot-chat-editor-drawer',
        $plugin_url . 'includes/assets/chat-editor-drawer.css',
        [],
        $version,
    );

    // phpcs:disable WordPress.WP.EnqueuedResourceParameters.NotInFooter -- `args: true` IS the in_footer flag.
    wp_enqueue_script(
        'wppilot-chat-editor-drawer',
        $plugin_url . 'includes/assets/chat-editor-drawer.js',
        ['wp-i18n'],
        $version,
        args: true,
    );
    // phpcs:enable WordPress.WP.EnqueuedResourceParameters.NotInFooter

    if (function_exists('wppilot_script_translations')) {
        wppilot_script_translations('wppilot-chat-editor-drawer');
    }

    $config = wppilot_chat_editor_drawer_config($builder_mode);
    $json = function_exists('wppilot_script_json')
        ? wppilot_script_json($config)
        : (string) wp_json_encode($config, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);

    wp_add_inline_script('wppilot-chat-editor-drawer', 'window.wppilotEditorChat = ' . $json . ';', 'before');
}
