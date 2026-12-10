<?php

// SPDX-FileCopyrightText: 2026 GoBuildWP <dev@gobuildwp.com>
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace WPPilot\Skills\Admin;

use WPPilot\Skills\Abilities\SkillWrite;
use WPPilot\Skills\Cpt;
use WPPilot\Skills\Notices;
use WPPilot\Skills\Parser;
use WPPilot\Skills\Sources;

if (!defined('ABSPATH')) {
    exit();
}

const PAGE_SLUG = 'wppilot-skills';

function capability(): string
{
    return \wppilot_manage_capability();
}

function current_user_can_manage(): bool
{
    return \wppilot_current_user_can_manage();
}

/**
 * Skills lives as a submenu under the GoBuildWP top-level menu registered
 * in `wppilot.php`. The parent slug `wppilot-connect` is the canonical
 * Configuration page. Its position in the GoBuildWP submenu is set by the
 * admin_menu priority in bootstrap.php.
 */
function register_menu(): void
{
    add_submenu_page(
        parent_slug: 'wppilot-connect',
        page_title: \wppilot_nav_label('wppilot-skills'),
        menu_title: \wppilot_nav_label('wppilot-skills'),
        capability: capability(),
        menu_slug: PAGE_SLUG,
        callback: __NAMESPACE__ . '\\render_page',
    );
}

function render_page(): void
{
    if (!current_user_can_manage()) {
        wp_die(esc_html__('You do not have permission to manage skills.', domain: 'wppilot'));
    }
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Routing only: the presence of a skill id picks the editor template; changes post to nonce-checked handlers.
    $view = isset($_GET['skill']) ? 'edit' : 'list';
    if ($view === 'edit') {
        require __DIR__ . '/templates/edit.php';
        return;
    }
    require __DIR__ . '/templates/list.php';
    render_claude_desktop_bundle_action();
}

function claude_desktop_download_url(): string
{
    return wp_nonce_url(
        add_query_arg(['action' => 'wppilot_skill_download_claude_desktop'], admin_url('admin-post.php')),
        action: 'wppilot_skill_download_claude_desktop',
    );
}

function render_claude_desktop_bundle_action(): void
{
    $url = claude_desktop_download_url();
    $label = __('Download for Claude Desktop (.zip)', domain: 'wppilot');
    ?>
    <script>
        (function () {
            var wrap = document.querySelector('.wppilot-skills');
            if (!wrap) { return; }
            var hr = wrap.querySelector('hr.wp-header-end');
            if (!hr || wrap.querySelector('[data-wppilot-claude-bundle]')) { return; }
            var link = document.createElement('a');
            link.href = <?php echo \wppilot_script_json($url); ?>;
            link.className = 'page-title-action';
            link.setAttribute('data-wppilot-claude-bundle', '1');
            link.textContent = <?php echo \wppilot_script_json($label); ?>;
            hr.parentNode.insertBefore(link, hr);
        })();
    </script>
    <?php
}

function register_post_handlers(): void
{
    $actions = [
        'wppilot_skill_create',
        'wppilot_skill_update',
        'wppilot_skill_delete',
        'wppilot_skill_restore',
        'wppilot_skill_permanent_delete',
        'wppilot_skill_toggle_status',
        'wppilot_skill_toggle_activation',
        'wppilot_skill_upload',
        'wppilot_skill_download',
        'wppilot_skill_download_all',
        'wppilot_skill_download_claude_desktop',
    ];
    foreach ($actions as $action) {
        $handler = 'handle_' . substr($action, strlen('wppilot_skill_'));
        // The callback is a runtime-built function-name string; the WP stubs type
        // add_action()'s callback as callable(...mixed): mixed, which a plain
        // string can never match precisely.
        // @mago-expect analysis:less-specific-nested-argument-type
        add_action("admin_post_{$action}", __NAMESPACE__ . '\\' . $handler);
    }
}

function enqueue_assets(string $hook): void
{
    // Submenu page hook id is `<parent>_page_<slug>` where `<parent>` is
    // the sanitised menu_title of the parent top-level menu ("GoBuildWP").
    if ($hook !== 'wppilot_page_' . PAGE_SLUG) {
        return;
    }
    wp_enqueue_style(
        'wppilot-skills-admin',
        (string) WPPILOT_PLUGIN_URL . 'includes/skills/assets/admin.css',
        [],
        WPPILOT_VERSION,
    );

    // CodeMirror with markdown syntax highlighting on the body textarea.
    // Only on the edit view — list page has no editor.
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only decides whether the editor view needs the code editor assets; nothing is changed.
    if (!isset($_GET['skill'])) {
        return;
    }
    $settings = wp_enqueue_code_editor(['type' => 'text/markdown']);
    if ($settings === false) {
        return;
    }
    wp_add_inline_script('code-editor', sprintf(
        'jQuery(function($){ var el = document.getElementById("wppilot-skills-content"); if (el && window.wp && wp.codeEditor) { var inst = wp.codeEditor.initialize(el, %s); window.wppilotSkillsEditor = inst && inst.codemirror ? inst.codemirror : null; window.dispatchEvent(new CustomEvent("wppilot-skills-editor-ready")); } });',
        (string) wp_json_encode($settings),
    ));
}

function handle_create(): void
{
    require_capability_and_nonce('wppilot_skill_create');
    $input = collect_input_from_post();
    // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified by require_capability_and_nonce() at the top of this handler.
    $is_draft = isset($_POST['status']) && $_POST['status'] === 'draft';
    $result = SkillWrite\execute($input + [
        'on_conflict' => 'fail',
        // A body typed into this form is literal, not a double-encoded tool
        // argument, and the form's Enabled/Disabled select must be honoured.
        'literal_content' => true,
        'status' => $is_draft ? 'draft' : 'publish',
    ]);
    if (is_wp_error($result)) {
        redirect_with_notice('error', $result->get_error_message());
        return;
    }
    Notices\set_pending_reload_notice();

    $slug = (string) $result['slug'];
    $post = SkillWrite\find_user_post_by_slug($slug);
    $args = ['page' => PAGE_SLUG, 'updated' => '1'];
    if ($post !== null) {
        $args['skill'] = $post->ID;
    }
    wp_safe_redirect(add_query_arg($args, admin_url('admin.php')));
    exit();
}

function handle_update(): void
{
    $post_id = read_post_id();
    require_capability_and_nonce('wppilot_skill_update_' . $post_id);
    $post = load_skill_post($post_id);
    $input = collect_input_from_post();

    $new_title = sanitize_title($input['title']);
    if ($new_title === '') {
        redirect_with_notice(
            'error',
            __('Title must contain at least one letter or digit (lowercase, dash-separated).', domain: 'wppilot'),
            $post_id,
        );
        return;
    }

    if (trim($input['description']) === '') {
        redirect_with_notice('error', __('Description is required.', domain: 'wppilot'), $post_id);
        return;
    }

    // A body typed into this form is literal: stripcslashes() here would turn
    // a regex \d into d and eat backslashes out of Windows paths.
    $content = $input['content'];
    if (strlen($content) > Parser\MAX_BODY_BYTES) {
        redirect_with_notice('error', __('Body exceeds 1 MB.', domain: 'wppilot'), $post_id);
        return;
    }

    // Renaming check: if title changed, ensure no collision with external
    // sources or with another user-cpt post.
    if ($new_title !== $post->post_name) {
        $external = Sources\exists_in_external_source($new_title);
        if ($external !== null) {
            redirect_with_notice(
                'error',
                sprintf(
                    /* translators: 1: slug, 2: source label */
                    __('Title "%1$s" is already used by source "%2$s". Choose a different title.', domain: 'wppilot'),
                    $new_title,
                    $external,
                ),
                $post_id,
            );
            return;
        }
        $clash = SkillWrite\find_user_post_by_slug($new_title);
        if ($clash !== null && (int) $clash->ID !== $post_id) {
            redirect_with_notice('error', __('A skill with this title already exists.', domain: 'wppilot'), $post_id);
            return;
        }
    }

    // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified by require_capability_and_nonce() at the top of this handler.
    $status = isset($_POST['status']) && $_POST['status'] === 'draft' ? 'draft' : 'publish';

    // wp_update_post() unslashes internally, so hand it slashed data.
    wp_update_post(wp_slash([
        'ID' => $post_id,
        'post_title' => $new_title,
        'post_name' => $new_title,
        'post_excerpt' => $input['description'],
        'post_content' => $content,
        'post_status' => $status,
    ]));
    update_post_meta($post_id, Cpt\META_ENABLE_PROMPT, $input['enable_prompt']);
    update_post_meta($post_id, Cpt\META_ENABLE_AGENTIC, $input['enable_agentic']);

    Notices\set_pending_reload_notice();
    wp_safe_redirect(add_query_arg([
        'page' => PAGE_SLUG,
        'skill' => $post_id,
        'updated' => '1',
    ], admin_url('admin.php')));
    exit();
}

function handle_delete(): void
{
    $post_id = read_post_id();
    require_capability_and_nonce('wppilot_skill_delete_' . $post_id);
    load_skill_post($post_id);
    wp_trash_post($post_id);
    Notices\set_pending_reload_notice();
    wp_safe_redirect(add_query_arg(['page' => PAGE_SLUG, 'trashed' => '1'], admin_url('admin.php')));
    exit();
}

function handle_restore(): void
{
    $post_id = read_post_id();
    require_capability_and_nonce('wppilot_skill_restore_' . $post_id);
    wp_untrash_post($post_id);
    Notices\set_pending_reload_notice();
    wp_safe_redirect(add_query_arg(['page' => PAGE_SLUG, 'restored' => '1'], admin_url('admin.php')));
    exit();
}

function handle_permanent_delete(): void
{
    $post_id = read_post_id();
    require_capability_and_nonce('wppilot_skill_permanent_delete_' . $post_id);
    load_skill_post($post_id);
    wp_delete_post($post_id, force_delete: true);
    Notices\set_pending_reload_notice();
    wp_safe_redirect(add_query_arg(['page' => PAGE_SLUG, 'deleted' => '1'], admin_url('admin.php')));
    exit();
}

function handle_toggle_status(): void
{
    $post_id = read_post_id();
    require_capability_and_nonce('wppilot_skill_toggle_status_' . $post_id);
    $post = load_skill_post($post_id);
    $new_status = $post->post_status === 'publish' ? 'draft' : 'publish';
    wp_update_post(['ID' => $post_id, 'post_status' => $new_status]);
    Notices\set_pending_reload_notice();
    wp_safe_redirect(add_query_arg(['page' => PAGE_SLUG, 'updated' => '1'], admin_url('admin.php')));
    exit();
}

function handle_toggle_activation(): void
{
    $post_id = read_post_id();
    // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified by require_capability_and_nonce() on the next line, before the value is used.
    $field = is_string($_POST['field'] ?? null) ? sanitize_text_field(wp_unslash($_POST['field'])) : '';
    require_capability_and_nonce('wppilot_skill_toggle_activation_' . $post_id);
    if (!in_array($field, ['enable_prompt', 'enable_agentic'], strict: true)) {
        wp_die(esc_html__('Invalid field.', domain: 'wppilot'));
    }
    $meta_key = $field === 'enable_prompt' ? Cpt\META_ENABLE_PROMPT : Cpt\META_ENABLE_AGENTIC;
    $current = boolval(get_post_meta($post_id, $meta_key, single: true));
    update_post_meta($post_id, $meta_key, !$current);
    Notices\set_pending_reload_notice();
    wp_safe_redirect(add_query_arg(['page' => PAGE_SLUG, 'updated' => '1'], admin_url('admin.php')));
    exit();
}

const MAX_UPLOAD_FILES = 20;

function handle_upload(): void
{
    require_capability_and_nonce('wppilot_skill_upload');

    // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Nonce verified on the first line of this handler. normalize_uploaded_files() keeps only the name, PHP-provided tmp_name, error and size; process_one_upload() checks the error, the .md extension and the size before reading the file.
    $files = normalize_uploaded_files($_FILES['skill_file'] ?? null);
    if ($files === []) {
        redirect_with_notice('error', __('No files uploaded.', domain: 'wppilot'));
        return;
    }
    if (count($files) > MAX_UPLOAD_FILES) {
        redirect_with_notice('error', sprintf(
            /* translators: %d: maximum number of files allowed per upload */
            __('Too many files. Upload up to %d skills at a time.', domain: 'wppilot'),
            MAX_UPLOAD_FILES,
        ));
        return;
    }

    // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified by require_capability_and_nonce() at the top of this handler.
    $on_conflict = is_string($_POST['on_conflict'] ?? null) ? sanitize_key(wp_unslash($_POST['on_conflict'])) : 'fail';

    $imported = [];
    $failed = [];
    foreach ($files as $file) {
        $result = process_one_upload($file, $on_conflict);
        if (is_wp_error($result)) {
            $failed[] = sprintf('“%s” (%s)', $file['name'], $result->get_error_message());
            continue;
        }

        $imported[] = $result;
    }

    if ($imported !== []) {
        Notices\set_pending_reload_notice();

        // Track freshly imported post IDs so the list view can briefly
        // highlight the new rows (transient, 30s).
        $imported_ids = [];
        foreach ($imported as $slug) {
            $p = SkillWrite\find_user_post_by_slug($slug);
            if ($p !== null) {
                $imported_ids[] = (int) $p->ID;
            }
        }
        if ($imported_ids !== []) {
            set_transient('wppilot_skill_just_imported_' . get_current_user_id(), $imported_ids, expiration: 30);
        }
    }

    $type = match (true) {
        $imported === [] => 'error',
        $failed === [] => 'success',
        default => 'info',
    };
    redirect_with_notice($type, build_upload_notice($imported, $failed), skill_id: 0, extra_args: [
        'imported' => (string) count($imported),
    ]);
}

/**
 * @param array{name: string, tmp_name: string, error: int, size: int} $file
 * @return string|\WP_Error slug on success, error otherwise
 */
function process_one_upload(array $file, string $on_conflict): string|\WP_Error
{
    if ($file['error'] !== UPLOAD_ERR_OK) {
        return new \WP_Error('upload_error', __('upload failed', domain: 'wppilot'));
    }
    if (!str_ends_with(strtolower($file['name']), '.md')) {
        return new \WP_Error('not_md', __('not a .md file', domain: 'wppilot'));
    }
    if ($file['size'] > Parser\MAX_BODY_BYTES) {
        return new \WP_Error('too_large', __('too large (max 1 MB)', domain: 'wppilot'));
    }
    if ($file['tmp_name'] === '' || !is_readable($file['tmp_name'])) {
        return new \WP_Error('unreadable', __('could not be read', domain: 'wppilot'));
    }
    $raw = file_get_contents($file['tmp_name']);
    if ($raw === false) {
        return new \WP_Error('unreadable', __('could not be read', domain: 'wppilot'));
    }

    $parsed = Parser\parse($raw);
    if ($parsed['parse_error'] !== null) {
        return new \WP_Error('parse', $parsed['parse_error']);
    }

    $title_seed = $parsed['name'] !== '' ? $parsed['name'] : basename($file['name'], suffix: '.md');
    $result = SkillWrite\execute([
        'title' => $title_seed,
        'description' => $parsed['description'],
        'content' => $parsed['body'],
        // A file on disk is literal text, never a double-encoded tool argument.
        'literal_content' => true,
        'enable_prompt' => $parsed['enable_prompt'],
        'enable_agentic' => $parsed['enable_agentic'],
        'on_conflict' => $on_conflict,
    ]);
    if (is_wp_error($result)) {
        return $result;
    }
    return (string) $result['slug'];
}

/**
 * Normalize PHP's $_FILES shape (which differs for `name="x"` vs `name="x[]"`)
 * into a flat list of per-file rows.
 *
 * @return list<array{name: string, tmp_name: string, error: int, size: int}>
 */
// @mago-expect lint:cyclomatic-complexity
function normalize_uploaded_files(mixed $raw): array
{
    if (!is_array($raw) || !array_key_exists('name', $raw)) {
        return [];
    }
    $names = is_array($raw['name']) ? $raw['name'] : [$raw['name']];
    $tmps = is_array($raw['tmp_name'] ?? null) ? $raw['tmp_name'] : [$raw['tmp_name'] ?? ''];
    $errors = is_array($raw['error'] ?? null) ? $raw['error'] : [$raw['error'] ?? UPLOAD_ERR_NO_FILE];
    $sizes = is_array($raw['size'] ?? null) ? $raw['size'] : [$raw['size'] ?? 0];

    $out = [];
    /** @var mixed $name */
    foreach ($names as $i => $name) {
        $err = (int) ($errors[$i] ?? UPLOAD_ERR_NO_FILE);
        if ($err === UPLOAD_ERR_NO_FILE) {
            continue;
        }
        $out[] = [
            'name' => is_string($name) ? $name : '',
            'tmp_name' => is_string($tmps[$i] ?? null) ? $tmps[$i] : '',
            'error' => $err,
            'size' => (int) ($sizes[$i] ?? 0),
        ];
    }
    return $out;
}

/**
 * @param list<string> $imported  Slugs of successfully imported skills.
 * @param list<string> $failed    Pre-formatted "<name> (<reason>)" strings.
 */
function build_upload_notice(array $imported, array $failed): string
{
    if ($imported === [] && $failed !== []) {
        return sprintf(
            /* translators: %s: list of failed files */
            __('Upload failed: %s', domain: 'wppilot'),
            implode(', ', $failed),
        );
    }
    $head = sprintf(
        /* translators: %d: count */
        _n('%d skill imported.', plural: '%d skills imported.', number: count($imported), domain: 'wppilot'),
        count($imported),
    );
    if ($failed === []) {
        return $head;
    }
    return sprintf(
        /* translators: 1: import count message, 2: list of failed files */
        __('%1$s Failed: %2$s', domain: 'wppilot'),
        $head,
        implode(', ', $failed),
    );
}

function handle_download(): void
{
    $post_id = read_post_id();
    require_capability_and_nonce('wppilot_skill_download_' . $post_id);
    $post = load_skill_post($post_id);

    $enable_prompt = boolval(get_post_meta($post_id, Cpt\META_ENABLE_PROMPT, single: true));
    $enable_agentic = boolval(get_post_meta($post_id, Cpt\META_ENABLE_AGENTIC, single: true));

    $slug = $post->post_name !== '' ? $post->post_name : 'skill';
    $body = Parser\render_skill_md([
        'slug' => $slug,
        'description' => $post->post_excerpt,
        'enable_prompt' => $enable_prompt,
        'enable_agentic' => $enable_agentic,
        'content' => $post->post_content,
    ]);

    nocache_headers();
    header('Content-Type: text/markdown; charset=utf-8');
    header(sprintf('Content-Disposition: attachment; filename="%s.md"', $slug));
    header('Content-Length: ' . strlen($body));
    echo $body; // phpcs:ignore WordPress.Security.EscapeOutput
    exit();
}

function handle_download_all(): void
{
    require_capability_and_nonce('wppilot_skill_download_all');

    if (!class_exists(\ZipArchive::class)) {
        redirect_with_notice('error', __(
            'Cannot build a ZIP. The PHP "zip" extension is not installed on this server.',
            domain: 'wppilot',
        ));
        return;
    }

    /** @var list<\WP_Post> $posts */
    $posts = get_posts([
        'post_type' => Cpt\POST_TYPE,
        'post_status' => ['publish', 'draft'],
        'posts_per_page' => -1,
        'orderby' => 'title',
        'order' => 'ASC',
    ]);
    if ($posts === []) {
        redirect_with_notice('error', __('No skills to download.', domain: 'wppilot'));
        return;
    }

    $tmp = wp_tempnam('wppilot-skills-' . time() . '.zip');
    if ($tmp === '') {
        redirect_with_notice('error', __('Could not create temporary ZIP file.', domain: 'wppilot'));
        return;
    }

    $zip = new \ZipArchive();
    if ($zip->open($tmp, \ZipArchive::OVERWRITE) !== true) {
        wp_delete_file($tmp);
        redirect_with_notice('error', __('Could not open the ZIP file for writing.', domain: 'wppilot'));
        return;
    }

    foreach ($posts as $post) {
        $enable_prompt = boolval(get_post_meta($post->ID, Cpt\META_ENABLE_PROMPT, single: true));
        $enable_agentic = boolval(get_post_meta($post->ID, Cpt\META_ENABLE_AGENTIC, single: true));
        $slug = $post->post_name !== '' ? $post->post_name : 'skill-' . $post->ID;
        $md = Parser\render_skill_md([
            'slug' => $slug,
            'description' => $post->post_excerpt,
            'enable_prompt' => $enable_prompt,
            'enable_agentic' => $enable_agentic,
            'content' => $post->post_content,
        ]);
        $zip->addFromString($slug . '.md', $md);
    }
    $zip->close();

    $raw = file_get_contents($tmp);
    wp_delete_file($tmp);
    if ($raw === false) {
        redirect_with_notice('error', __('Could not read the generated ZIP.', domain: 'wppilot'));
        return;
    }

    $filename = sprintf('wppilot-skills-%s.zip', wp_date('Y-m-d'));
    nocache_headers();
    header('Content-Type: application/zip');
    header(sprintf('Content-Disposition: attachment; filename="%s"', $filename));
    header('Content-Length: ' . strlen($raw));
    echo $raw; // phpcs:ignore WordPress.Security.EscapeOutput
    exit();
}

/**
 * Build a nested ZIP archive for Claude Desktop (`gobuildwp-skills-claude-desktop.zip`)
 * where each skill directory `<slug>/SKILL.md` is packed into `<slug>.zip` inside the outer ZIP.
 * All ZipArchive entry paths strictly use forward slashes.
 *
 * @param list<array<string, mixed>> $skills
 * @return string|\WP_Error Raw ZIP binary or WP_Error.
 */
function build_claude_desktop_bundle_zip(array $skills): string|\WP_Error
{
    if (!class_exists(\ZipArchive::class)) {
        return new \WP_Error(
            'zip_missing',
            __('Cannot build a ZIP. The PHP "zip" extension is not installed on this server.', domain: 'wppilot'),
        );
    }

    $unique_skills = [];
    foreach ($skills as $skill) {
        if (!is_array($skill)) {
            continue;
        }
        $raw_slug = is_string($skill['slug'] ?? null) ? $skill['slug'] : '';
        $slug = Parser\normalize_slug($raw_slug);
        if ($slug === '' || str_contains($slug, '/') || str_contains($slug, '\\') || str_contains($slug, '..')) {
            continue;
        }
        if (isset($unique_skills[$slug])) {
            continue;
        }
        $unique_skills[$slug] = [
            'slug' => $slug,
            'description' => is_string($skill['description'] ?? null) ? $skill['description'] : '',
            'enable_prompt' => (bool) ($skill['enable_prompt'] ?? false),
            'enable_agentic' => array_key_exists('enable_agentic', $skill) ? (bool) $skill['enable_agentic'] : true,
            'content' => is_string($skill['content'] ?? null) ? $skill['content'] : '',
        ];
    }

    if ($unique_skills === []) {
        return new \WP_Error('no_skills', __('No skills to download.', domain: 'wppilot'));
    }

    $create_temp = static function (string $prefix): string {
        if (function_exists('wp_tempnam')) {
            $path = wp_tempnam($prefix . '.zip');
            if (is_string($path) && $path !== '') {
                return $path;
            }
        }
        $tmp = tempnam(sys_get_temp_dir(), $prefix);

        return is_string($tmp) ? $tmp : '';
    };
    $delete_temp = static function (string $path): void {
        if ($path === '') {
            return;
        }
        if (function_exists('wp_delete_file')) {
            wp_delete_file($path);
        } elseif (is_file($path)) {
            // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Fallback only when WP helper is absent in unit tests.
            @unlink($path);
        }
    };

    $outer_tmp = $create_temp('gobuildwp-skills-claude-desktop-');
    if ($outer_tmp === '') {
        return new \WP_Error('zip_tmp_failed', __('Could not create temporary ZIP file.', domain: 'wppilot'));
    }

    $outer_zip = new \ZipArchive();
    if ($outer_zip->open($outer_tmp, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) {
        $delete_temp($outer_tmp);
        return new \WP_Error('zip_open_failed', __('Could not open the ZIP file for writing.', domain: 'wppilot'));
    }

    foreach ($unique_skills as $slug => $skill) {
        $inner_tmp = $create_temp('gobuildwp-skill-' . $slug . '-');
        if ($inner_tmp === '') {
            $outer_zip->close();
            $delete_temp($outer_tmp);
            return new \WP_Error('zip_tmp_failed', __('Could not create temporary skill ZIP file.', domain: 'wppilot'));
        }

        $inner_zip = new \ZipArchive();
        if ($inner_zip->open($inner_tmp, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) {
            $delete_temp($inner_tmp);
            $outer_zip->close();
            $delete_temp($outer_tmp);
            return new \WP_Error('zip_open_failed', __('Could not open the skill ZIP file for writing.', domain: 'wppilot'));
        }

        $md = Parser\render_skill_md($skill);
        $entry_path = str_replace('\\', '/', $slug . '/SKILL.md');
        $inner_zip->addFromString($entry_path, $md);
        $inner_zip->close();

        $inner_raw = file_get_contents($inner_tmp);
        $delete_temp($inner_tmp);
        if (!is_string($inner_raw)) {
            $outer_zip->close();
            $delete_temp($outer_tmp);
            return new \WP_Error('zip_read_failed', __('Could not read the generated skill ZIP.', domain: 'wppilot'));
        }

        $outer_entry = str_replace('\\', '/', $slug . '.zip');
        $outer_zip->addFromString($outer_entry, $inner_raw);
    }

    $outer_zip->close();

    $raw = file_get_contents($outer_tmp);
    $delete_temp($outer_tmp);
    if (!is_string($raw)) {
        return new \WP_Error('zip_read_failed', __('Could not read the generated ZIP.', domain: 'wppilot'));
    }

    return $raw;
}

function handle_download_claude_desktop(): void
{
    require_capability_and_nonce('wppilot_skill_download_claude_desktop');

    $skills = Sources\all();
    $raw = build_claude_desktop_bundle_zip($skills);
    if (is_wp_error($raw)) {
        redirect_with_notice('error', $raw->get_error_message());
        return;
    }

    $filename = 'gobuildwp-skills-claude-desktop.zip';
    nocache_headers();
    header('Content-Type: application/zip');
    header(sprintf('Content-Disposition: attachment; filename="%s"', $filename));
    header('Content-Length: ' . strlen($raw));
    echo $raw; // phpcs:ignore WordPress.Security.EscapeOutput
    exit();
}

function require_capability_and_nonce(string $nonce_action): void
{
    if (!current_user_can_manage()) {
        wp_die(esc_html__('Not allowed.', domain: 'wppilot'), title: '', args: ['response' => 403]);
    }
    check_admin_referer($nonce_action);
}

function load_skill_post(int $post_id): \WP_Post
{
    /** @var mixed $maybe_post */
    $maybe_post = get_post($post_id);
    if (!$maybe_post instanceof \WP_Post || $maybe_post->post_type !== Cpt\POST_TYPE) {
        wp_die(esc_html__('Skill not found.', domain: 'wppilot'));
    }
    /** @var \WP_Post $maybe_post */
    return $maybe_post;
}

function read_post_id(): int
{
    // phpcs:disable WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended -- The id names the nonce action: every handler passes it straight to require_capability_and_nonce('wppilot_skill_*_' . $id) before acting on it.
    if (isset($_POST['post_id'])) {
        return is_scalar($_POST['post_id']) ? absint($_POST['post_id']) : 0;
    }
    return isset($_GET['post_id']) && is_scalar($_GET['post_id']) ? absint($_GET['post_id']) : 0;
    // phpcs:enable WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended
}

/**
 * @return array{title: string, description: string, content: string, enable_prompt: bool, enable_agentic: bool}
 */
function collect_input_from_post(): array
{
    // phpcs:disable WordPress.Security.NonceVerification.Missing -- Only called from handle_create() and handle_update(), after require_capability_and_nonce().
    // The title becomes the skill's slug, so it is sanitized as one (the handlers apply
    // sanitize_title() again, which leaves it unchanged).
    $title = is_string($_POST['title'] ?? null) ? sanitize_title(wp_unslash($_POST['title'])) : '';
    // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- The description is multi-line plain-text guidance for agents, saved as the post excerpt through wp_insert_post()/wp_update_post() (core's excerpt filters apply) and esc_textarea()'d on output; sanitize_text_field() would strip its newlines and any literal tag it names.
    $description = is_string($_POST['description'] ?? null) ? wp_unslash($_POST['description']) : '';
    // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- The skill body is a Markdown document kept verbatim (size-limited by the handlers, saved through wp_insert_post()/wp_update_post(), esc_textarea()'d on output); sanitizing would strip its newlines and code samples.
    $content = is_string($_POST['content'] ?? null) ? wp_unslash($_POST['content']) : '';
    $input = [
        'title' => $title,
        'description' => $description,
        'content' => $content,
        'enable_prompt' => isset($_POST['enable_prompt']),
        'enable_agentic' => isset($_POST['enable_agentic']),
    ];
    // phpcs:enable WordPress.Security.NonceVerification.Missing
    return $input;
}

/**
 * @param array<string, string> $extra_args Additional query args merged into the redirect URL.
 */
function redirect_with_notice(string $type, string $message, int $skill_id = 0, array $extra_args = []): void
{
    set_transient(
        'wppilot_skill_admin_notice_' . get_current_user_id(),
        ['type' => $type, 'message' => $message],
        expiration: 30,
    );
    $args = array_merge(['page' => PAGE_SLUG], $extra_args);
    if ($skill_id > 0) {
        $args['skill'] = $skill_id;
    }
    wp_safe_redirect(add_query_arg($args, admin_url('admin.php')));
    exit();
}
