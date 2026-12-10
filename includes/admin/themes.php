<?php

// SPDX-FileCopyrightText: 2026 GoBuildWP <dev@gobuildwp.com>
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

/**
 * Build > Themes: the free GoBuildWP themes, a gallery and one page per theme.
 *
 * The list is a registry rather than a feed: a PHP array behind the
 * `wppilot_free_themes` filter, so this screen makes no remote request and shows
 * only themes someone deliberately put in it. Each entry carries what its own
 * style.css header says (name, version, requirements) and two links, a demo and
 * a download. A download link nobody has published yet is left empty, and the
 * screen then says so instead of offering a button that goes nowhere.
 *
 * Installing is left to WordPress: the download is a zip the person uploads
 * under Appearance > Themes > Add theme > Upload. This screen only reads whether
 * a theme with the same slug is already installed or active.
 */

if (!defined('ABSPATH')) {
    exit();
}

const WPPILOT_THEMES_PAGE = 'wppilot-themes';

/**
 * The free themes, with every field checked and every URL limited to http(s).
 *
 * @return array<string, array{slug: string, name: string, description: string, summary: string, version: string, type: string, requires_wp: string, requires_php: string, tested_wp: string, screenshot: string, demo_url: string, download_url: string}>
 */
function wppilot_free_themes(): array
{
    $themes = [
        'aetheris-saas' => [
            'name' => 'Aetheris SaaS',
            'summary' => __('Animated landing pages for software and AI startups.', domain: 'wppilot'),
            'description' => __('Premium animated SaaS and AI Startup WordPress block theme powered by native FSE blocks, GSAP ScrollTrigger choreography, Interactivity API, and GoBuildWP MCP support.', domain: 'wppilot'),
            'version' => '1.0.0',
            'type' => 'block',
            'requires_wp' => '6.7',
            'requires_php' => '8.0',
            'tested_wp' => '7.2',
            // No real screenshot yet: the theme's own screenshot.png is a wireframe, so the
            // card shows the neutral tile instead.
            'screenshot' => '',
            // No demo page is published on gobuildwp.com yet (/themes/aetheris-saas is a
            // 404), so the demo button and link stay hidden until one returns 200.
            'demo_url' => '',
            'download_url' => '',
        ],
        'barograph' => [
            'name' => 'Barograph',
            'summary' => __('A dark and light B2B SaaS theme drawn like a weather chart.', domain: 'wppilot'),
            'description' => __('High-craft dark and light B2B SaaS block theme inspired by synoptic weather charts, with interactive isobar canvases, SVG forecast charts, GSAP scroll choreography, custom editable Gutenberg blocks, and a unified admin panel.', domain: 'wppilot'),
            'version' => '1.0.0',
            'type' => 'block',
            'requires_wp' => '6.7',
            'requires_php' => '8.0',
            'tested_wp' => '7.2',
            'screenshot' => (string) WPPILOT_PLUGIN_URL . 'assets/themes/barograph.jpg',
            // No demo page is published on gobuildwp.com yet (/themes/barograph is a 404).
            'demo_url' => '',
            'download_url' => '',
        ],
    ];

    /**
     * Filter the free themes shown under Build > Themes and on Home.
     *
     * Keys are theme slugs (the folder name the theme installs into). Each entry may set
     * name, summary, description, version, type ('block' or 'classic'), requires_wp,
     * requires_php, tested_wp, screenshot, demo_url and download_url. URLs other than
     * http(s) are dropped; an empty download_url shows "Download link coming soon".
     *
     * @param array<string, array<string, mixed>> $themes
     */
    /** @var mixed $filtered */
    $filtered = apply_filters('wppilot_free_themes', $themes);
    if (!is_array($filtered)) {
        $filtered = $themes;
    }

    $clean = [];
    /** @var mixed $entry */
    foreach ($filtered as $slug => $entry) {
        $slug = sanitize_key((string) $slug);
        if ($slug === '' || !is_array($entry)) {
            continue;
        }
        $text = static fn(string $key): string => is_scalar($entry[$key] ?? null) ? trim(wp_strip_all_tags((string) $entry[$key])) : '';
        $name = $text('name');
        if ($name === '') {
            continue;
        }
        $clean[$slug] = [
            'slug' => $slug,
            'name' => $name,
            'summary' => $text('summary'),
            'description' => $text('description'),
            'version' => $text('version'),
            'type' => $text('type') === 'classic' ? 'classic' : 'block',
            'requires_wp' => $text('requires_wp'),
            'requires_php' => $text('requires_php'),
            'tested_wp' => $text('tested_wp'),
            'screenshot' => wppilot_themes_http_url($text('screenshot')),
            'demo_url' => wppilot_themes_http_url($text('demo_url')),
            'download_url' => wppilot_themes_http_url($text('download_url')),
        ];
    }

    return $clean;
}

/**
 * The URL when it is an absolute http(s) URL, else an empty string.
 */
function wppilot_themes_http_url(string $url): string
{
    if ($url === '') {
        return '';
    }
    $clean = esc_url_raw($url, ['http', 'https']);
    $scheme = (string) wp_parse_url($clean, PHP_URL_SCHEME);

    return in_array(strtolower($scheme), ['http', 'https'], true) ? $clean : '';
}

/**
 * Whether this site already has the theme: 'active', 'installed' or ''.
 */
function wppilot_themes_site_state(string $slug): string
{
    if (get_stylesheet() === $slug || get_template() === $slug) {
        return 'active';
    }

    return wp_get_theme($slug)->exists() ? 'installed' : '';
}

/**
 * Whether this site meets the theme's stated WordPress and PHP minimums.
 *
 * @param array{requires_wp: string, requires_php: string} $theme
 */
function wppilot_themes_requirements_met(array $theme): bool
{
    $wp_ok = $theme['requires_wp'] === '' || version_compare((string) get_bloginfo('version'), $theme['requires_wp'], '>=');
    $php_ok = $theme['requires_php'] === '' || version_compare(PHP_VERSION, $theme['requires_php'], '>=');

    return $wp_ok && $php_ok;
}

/**
 * The URL of the Themes screen, or of one theme's page.
 */
function wppilot_themes_url(string $slug = ''): string
{
    $args = ['page' => WPPILOT_THEMES_PAGE];
    if ($slug !== '') {
        $args['theme'] = $slug;
    }

    return add_query_arg($args, admin_url('admin.php'));
}

function wppilot_themes_register_menu(): void
{
    add_submenu_page(
        parent_slug: 'wppilot-connect',
        page_title: wppilot_nav_label(WPPILOT_THEMES_PAGE, fallback: __('Themes', domain: 'wppilot')),
        menu_title: wppilot_nav_label(WPPILOT_THEMES_PAGE, fallback: __('Themes', domain: 'wppilot')),
        capability: wppilot_manage_capability(),
        menu_slug: WPPILOT_THEMES_PAGE,
        callback: 'wppilot_themes_render_page',
    );
}

/**
 * The screenshot, or a plain branded tile with the theme's initial when the registry has none.
 *
 * @param array{name: string, screenshot: string} $theme
 */
function wppilot_themes_thumb(array $theme, string $class = ''): void
{
    ?>
    <span class="gbw-theme-thumb<?php echo $class !== '' ? ' ' . esc_attr($class) : ''; ?>">
        <?php if ($theme['screenshot'] !== '') { ?>
            <img src="<?php echo esc_url($theme['screenshot']); ?>" alt="<?php echo esc_attr(sprintf(
                /* translators: %s: theme name */
                __('Screenshot of the %s theme', domain: 'wppilot'),
                $theme['name'],
            )); ?>" width="1200" height="900" loading="lazy" decoding="async">
        <?php } else { ?>
            <span class="gbw-theme-thumb__blank" aria-hidden="true"><?php echo esc_html(function_exists('mb_substr') ? mb_substr($theme['name'], 0, 1) : substr($theme['name'], 0, 1)); ?></span>
        <?php } ?>
    </span>
    <?php
}

/**
 * The demo and download actions for one theme, or the installed state when the site has it.
 *
 * @param array{slug: string, name: string, demo_url: string, download_url: string} $theme
 */
function wppilot_themes_actions(array $theme, bool $with_hint = false): void
{
    $state = wppilot_themes_site_state($theme['slug']);
    ?>
    <div class="gbw-theme-actions">
        <?php if ($theme['demo_url'] !== '') { ?>
            <a class="button" href="<?php echo esc_url($theme['demo_url']); ?>" target="_blank" rel="noopener"><?php
                esc_html_e('View demo', domain: 'wppilot');
            ?><span class="screen-reader-text"> <?php echo esc_html(sprintf(
                /* translators: %s: theme name */
                __('of %s (opens in a new tab)', domain: 'wppilot'),
                $theme['name'],
            )); ?></span></a>
        <?php } ?>
        <?php if ($state !== '') { ?>
            <span class="gbw-lampline"><?php wppilot_ui_lamp('on'); ?><span><?php
                echo esc_html($state === 'active'
                    ? __('Active on this site', domain: 'wppilot')
                    : __('Installed on this site', domain: 'wppilot'));
            ?></span></span>
            <?php if (current_user_can('switch_themes')) { ?>
                <a class="gbw-theme-actions__link" href="<?php echo esc_url(admin_url('themes.php?theme=' . rawurlencode($theme['slug']))); ?>"><?php
                    esc_html_e('Open in Appearance', domain: 'wppilot');
                ?></a>
            <?php } ?>
        <?php } elseif ($theme['download_url'] !== '') { ?>
            <a class="button button-primary" href="<?php echo esc_url($theme['download_url']); ?>" target="_blank" rel="noopener"><?php
                esc_html_e('Download', domain: 'wppilot');
            ?><span class="screen-reader-text"> <?php echo esc_html($theme['name']); ?></span></a>
        <?php } else { ?>
            <button type="button" class="button button-primary" disabled aria-describedby="<?php echo esc_attr('gbw-dl-note-' . $theme['slug']); ?>"><?php
                esc_html_e('Download', domain: 'wppilot');
            ?></button>
            <span class="gbw-theme-actions__note" id="<?php echo esc_attr('gbw-dl-note-' . $theme['slug']); ?>"><?php
                esc_html_e('Download link coming soon', domain: 'wppilot');
            ?></span>
        <?php } ?>
    </div>
    <?php if ($with_hint && $state === '' && $theme['download_url'] !== '') { ?>
        <p class="gbw-theme-hint"><?php
            if (current_user_can('upload_themes')) {
                printf(
                    /* translators: %s: link to the theme upload screen */
                    esc_html__('Then upload the zip in %s.', domain: 'wppilot'),
                    '<a href="' . esc_url(admin_url('theme-install.php?upload')) . '">' . esc_html__('Appearance → Themes → Add theme → Upload', domain: 'wppilot') . '</a>',
                );
            } else {
                esc_html_e('Then upload the zip in Appearance → Themes → Add theme → Upload.', domain: 'wppilot');
            }
        ?></p>
    <?php }
}

/**
 * One theme as a gallery card.
 *
 * @param array{slug: string, name: string, summary: string, type: string, screenshot: string, demo_url: string, download_url: string} $theme
 */
function wppilot_themes_card(array $theme): void
{
    ?>
    <li class="gbw-theme-card">
        <a class="gbw-theme-card__shot" href="<?php echo esc_url(wppilot_themes_url($theme['slug'])); ?>" tabindex="-1" aria-hidden="true"><?php wppilot_themes_thumb($theme); ?></a>
        <div class="gbw-theme-card__body">
            <h3><a href="<?php echo esc_url(wppilot_themes_url($theme['slug'])); ?>"><?php echo esc_html($theme['name']); ?></a></h3>
            <?php if ($theme['summary'] !== '') { ?>
                <p><?php echo esc_html($theme['summary']); ?></p>
            <?php } ?>
            <p class="gbw-theme-card__tags">
                <span class="gbw-tag gbw-tag--inverse"><?php echo esc_html($theme['type'] === 'block' ? __('Block theme', domain: 'wppilot') : __('Classic theme', domain: 'wppilot')); ?></span>
                <span class="gbw-tag"><?php esc_html_e('Free', domain: 'wppilot'); ?></span>
            </p>
            <?php wppilot_themes_actions($theme); ?>
        </div>
    </li>
    <?php
}

/**
 * The gallery, or one theme's page when ?theme= names a theme in the registry.
 */
function wppilot_themes_render_page(): void
{
    if (!wppilot_current_user_can_manage()) {
        wp_die(esc_html__('Not allowed.', domain: 'wppilot'), '', ['response' => 403]);
    }
    $themes = wppilot_free_themes();
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only routing between the gallery and one theme's page.
    $requested = isset($_GET['theme']) && is_string($_GET['theme']) ? sanitize_key(wp_unslash($_GET['theme'])) : '';

    wppilot_render_admin_header();
    if ($requested !== '') {
        wppilot_themes_render_detail($themes[$requested] ?? null);
        return;
    }
    $count = count($themes);
    ?>
    <div class="wrap gbw-themes">
        <h1><?php echo esc_html(wppilot_nav_label(WPPILOT_THEMES_PAGE, fallback: __('Themes', domain: 'wppilot'))); ?></h1>
        <p class="gbw-situation"><?php echo esc_html($count === 0
            ? __('No free themes are listed yet.', domain: 'wppilot')
            : sprintf(
                /* translators: %d: number of themes */
                _n('%d free theme for the block editor, made by GoBuildWP.', '%d free themes for the block editor, made by GoBuildWP.', $count, domain: 'wppilot'),
                $count,
            )); ?></p>
        <p class="wppilot-lede"><?php esc_html_e('Block themes are edited with the WordPress Site Editor you already have: headers, footers and templates are made of blocks, so your AI app can change them with the block abilities. No extra plugin is needed.', domain: 'wppilot'); ?></p>

        <?php if ($themes !== []) { ?>
            <section class="gbw-section" aria-labelledby="gbw-themes-gallery">
                <div class="gbw-section__head">
                    <h2 id="gbw-themes-gallery"><?php esc_html_e('Gallery', domain: 'wppilot'); ?></h2>
                </div>
                <ul class="gbw-theme-grid">
                    <?php foreach ($themes as $theme) {
                        wppilot_themes_card($theme);
                    } ?>
                </ul>
            </section>
        <?php } ?>
    </div>
    <?php
}

/**
 * One theme's page: a large screenshot, its facts, and the same actions as the card.
 *
 * @param array{slug: string, name: string, summary: string, description: string, version: string, type: string, requires_wp: string, requires_php: string, tested_wp: string, screenshot: string, demo_url: string, download_url: string}|null $theme
 */
function wppilot_themes_render_detail(?array $theme): void
{
    $back = wppilot_themes_url();
    ?>
    <div class="wrap gbw-themes gbw-theme-detail">
        <p class="gbw-crumbs"><a href="<?php echo esc_url($back); ?>"><span aria-hidden="true">←</span> <?php esc_html_e('All themes', domain: 'wppilot'); ?></a></p>
        <?php if ($theme === null) { ?>
            <h1><?php esc_html_e('This theme is not in the list', domain: 'wppilot'); ?></h1>
            <p><a class="button" href="<?php echo esc_url($back); ?>"><?php esc_html_e('Back to Themes', domain: 'wppilot'); ?></a></p>
        </div>
            <?php
            return;
        }
        $state = wppilot_themes_site_state($theme['slug']);
        $meets = wppilot_themes_requirements_met($theme);
        ?>
        <h1><?php echo esc_html($theme['name']); ?></h1>
        <p class="gbw-situation"><?php
            echo esc_html(match ($state) {
                'active' => sprintf(
                    /* translators: %s: theme name */
                    __('%s is the active theme on this site.', domain: 'wppilot'),
                    $theme['name'],
                ),
                'installed' => sprintf(
                    /* translators: %s: theme name */
                    __('%s is installed on this site but not active.', domain: 'wppilot'),
                    $theme['name'],
                ),
                default => $theme['download_url'] !== ''
                    ? sprintf(
                        /* translators: %s: theme name */
                        __('%s is a free block theme. Download it, then upload it to this site.', domain: 'wppilot'),
                        $theme['name'],
                    )
                    : sprintf(
                        /* translators: %s: theme name */
                        __('%s is a free block theme. Its download link is not published yet.', domain: 'wppilot'),
                        $theme['name'],
                    ),
            });
        ?></p>
        <div class="gbw-theme-detail__grid">
            <div class="gbw-theme-detail__preview">
                <?php wppilot_themes_thumb($theme, 'gbw-theme-thumb--large'); ?>
            </div>
            <aside class="gbw-sheet gbw-theme-detail__facts" aria-label="<?php esc_attr_e('About this theme', domain: 'wppilot'); ?>">
                <?php if ($theme['summary'] !== '') { ?>
                    <p class="gbw-theme-detail__summary"><?php echo esc_html($theme['summary']); ?></p>
                <?php } ?>
                <?php if ($theme['description'] !== '') { ?>
                    <p class="wppilot-muted"><?php echo esc_html($theme['description']); ?></p>
                <?php } ?>
                <dl class="gbw-facts">
                    <div><dt><?php esc_html_e('Kind', domain: 'wppilot'); ?></dt><dd><?php echo esc_html($theme['type'] === 'block' ? __('Block theme', domain: 'wppilot') : __('Classic theme', domain: 'wppilot')); ?></dd></div>
                    <?php if ($theme['version'] !== '') { ?>
                        <div><dt><?php esc_html_e('Version', domain: 'wppilot'); ?></dt><dd class="gbw-num"><?php echo esc_html($theme['version']); ?></dd></div>
                    <?php } ?>
                    <?php if ($theme['requires_wp'] !== '' || $theme['requires_php'] !== '') { ?>
                        <div><dt><?php esc_html_e('What it needs', domain: 'wppilot'); ?></dt><dd><?php
                            echo esc_html(implode(', ', array_filter([
                                $theme['requires_wp'] !== '' ? sprintf(/* translators: %s: version */ __('WordPress %s or later', domain: 'wppilot'), $theme['requires_wp']) : '',
                                $theme['requires_php'] !== '' ? sprintf(/* translators: %s: version */ __('PHP %s or later', domain: 'wppilot'), $theme['requires_php']) : '',
                            ])));
                        ?><br><span class="gbw-lampline"><?php wppilot_ui_lamp($meets ? 'on' : 'warn'); ?><span><?php
                            echo esc_html($meets ? __('This site meets it', domain: 'wppilot') : __('This site does not meet it', domain: 'wppilot'));
                        ?></span></span></dd></div>
                    <?php } ?>
                    <?php if ($theme['tested_wp'] !== '') { ?>
                        <div><dt><?php esc_html_e('Tested up to', domain: 'wppilot'); ?></dt><dd class="gbw-num"><?php echo esc_html(sprintf(
                            /* translators: %s: WordPress version number */
                            __('WordPress %s', domain: 'wppilot'),
                            $theme['tested_wp'],
                        )); ?></dd></div>
                    <?php } ?>
                    <div><dt><?php esc_html_e('Price', domain: 'wppilot'); ?></dt><dd><?php esc_html_e('Free, GPL licensed', domain: 'wppilot'); ?></dd></div>
                    <?php if ($theme['demo_url'] !== '') { ?>
                        <div><dt><?php esc_html_e('Demo', domain: 'wppilot'); ?></dt><dd class="gbw-break"><a href="<?php echo esc_url($theme['demo_url']); ?>" target="_blank" rel="noopener"><?php echo esc_html((string) preg_replace('#^https?://#', '', $theme['demo_url'])); ?></a></dd></div>
                    <?php } ?>
                </dl>
                <?php wppilot_themes_actions($theme, with_hint: true); ?>
            </aside>
        </div>
    </div>
    <?php
}

add_action('admin_menu', 'wppilot_themes_register_menu', priority: 40);
