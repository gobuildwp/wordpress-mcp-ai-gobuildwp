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
 * @return array<string, array{slug: string, name: string, package_name: string, description: string, summary: string, version: string, type: string, requires_wp: string, requires_php: string, tested_wp: string, screenshot: string, demo_url: string, download_url: string}>
 */
function wppilot_free_themes(): array
{
    // Same themes, names, versions and links as gobuildwp.com/themes (website lib/free-themes.ts and
    // its generated build data). Downloads go through GoBuildWP Cloud, which asks for a free
    // account first; the zip installs into a folder named after the slug.
    $asset = static fn(string $slug): string => (string) WPPILOT_PLUGIN_URL . 'assets/themes/' . $slug . '.webp';
    $themes = [
        'aetheris-saas' => [
            'name' => __('AI Startup', domain: 'wppilot'),
            'package_name' => 'Aetheris SaaS',
            'summary' => __('AI startups and SaaS products launching a marketing site.', domain: 'wppilot'),
            'description' => __('A dark, animated block theme for AI and SaaS startups: indigo and cyan on near-black, a product dashboard mockup, a billing switch on pricing and 30 starter pages.', domain: 'wppilot'),
            'version' => '1.0.0',
            'type' => 'block',
            'requires_wp' => '6.7',
            'requires_php' => '8.0',
            'tested_wp' => '7.2',
            'screenshot' => $asset('aetheris-saas'),
            'demo_url' => 'https://demo.gobuildwp.com/aetheris-saas/',
            'download_url' => 'https://app.gobuildwp.com/themes/download/aetheris-saas',
        ],
        'brightside-cleaning' => [
            'name' => __('Cleaning Company', domain: 'wppilot'),
            'package_name' => 'Brightside Cleaning',
            'summary' => __('Home and office cleaning companies.', domain: 'wppilot'),
            'description' => __('A bright blue, navy and citrus theme for home and office cleaners, with a price estimator in the hero, room-by-room checklists, a pricing table and a quote form.', domain: 'wppilot'),
            'version' => '1.0.0',
            'type' => 'block',
            'requires_wp' => '6.7',
            'requires_php' => '8.0',
            'tested_wp' => '7.2',
            'screenshot' => $asset('brightside-cleaning'),
            'demo_url' => 'https://demo.gobuildwp.com/brightside-cleaning/',
            'download_url' => 'https://app.gobuildwp.com/themes/download/brightside-cleaning',
        ],
        'ferrous-atelier' => [
            'name' => __('Construction Firm', domain: 'wppilot'),
            'package_name' => 'Ferrous Atelier',
            'summary' => __('Construction, architecture and engineering firms.', domain: 'wppilot'),
            'description' => __('A construction and architecture theme laid out as a drawing set: a sheet index rail, title blocks, a section-cut hero, live site progress and a project map.', domain: 'wppilot'),
            'version' => '1.0.0',
            'type' => 'block',
            'requires_wp' => '6.7',
            'requires_php' => '8.0',
            'tested_wp' => '7.2',
            'screenshot' => $asset('ferrous-atelier'),
            'demo_url' => 'https://demo.gobuildwp.com/ferrous-atelier/',
            'download_url' => 'https://app.gobuildwp.com/themes/download/ferrous-atelier',
        ],
        'halden-meridian' => [
            'name' => __('Consulting Firm', domain: 'wppilot'),
            'package_name' => 'Halden Meridian',
            'summary' => __('Strategy, management consulting and advisory firms.', domain: 'wppilot'),
            'description' => __('A white, navy and ultramarine consulting theme set out like an annual report, with an interactive value chart, board questions, a sector heatmap and case studies.', domain: 'wppilot'),
            'version' => '1.0.0',
            'type' => 'block',
            'requires_wp' => '6.7',
            'requires_php' => '8.0',
            'tested_wp' => '7.2',
            'screenshot' => $asset('halden-meridian'),
            'demo_url' => 'https://demo.gobuildwp.com/halden-meridian/',
            'download_url' => 'https://app.gobuildwp.com/themes/download/halden-meridian',
        ],
        'volta-studio' => [
            'name' => __('Creative Agency', domain: 'wppilot'),
            'package_name' => 'Volta Studio',
            'summary' => __('Creative, branding and digital product agencies.', domain: 'wppilot'),
            'description' => __('An ultramarine and hot magenta agency theme that opens on a draggable wall of projects, with a scroll-driven showcase, a sortable project index and a floating bottom menu.', domain: 'wppilot'),
            'version' => '1.0.0',
            'type' => 'block',
            'requires_wp' => '6.7',
            'requires_php' => '8.0',
            'tested_wp' => '7.2',
            'screenshot' => $asset('volta-studio'),
            'demo_url' => 'https://demo.gobuildwp.com/volta-studio/',
            'download_url' => 'https://app.gobuildwp.com/themes/download/volta-studio',
        ],
        'solace-clinic' => [
            'name' => __('Dental & Skin Clinic', domain: 'wppilot'),
            'package_name' => 'Solace Clinic',
            'summary' => __('Private dental, medical and skin clinics.', domain: 'wppilot'),
            'description' => __('A deep teal and saffron theme for private dental, medical and skin clinics, opening on a What brings you in? selector, with clinician tabs, a first-visit timeline and plain fees.', domain: 'wppilot'),
            'version' => '1.0.0',
            'type' => 'block',
            'requires_wp' => '6.7',
            'requires_php' => '8.0',
            'tested_wp' => '7.2',
            'screenshot' => $asset('solace-clinic'),
            'demo_url' => 'https://demo.gobuildwp.com/solace-clinic/',
            'download_url' => 'https://app.gobuildwp.com/themes/download/solace-clinic',
        ],
        'maya-okonkwo' => [
            'name' => __('Designer Portfolio', domain: 'wppilot'),
            'package_name' => 'Maya Okonkwo',
            'summary' => __('Freelance product designers and front-end developers.', domain: 'wppilot'),
            'description' => __('A white, ink and signal-green portfolio theme laid out like a README, with a typing headline, a filterable work grid, case study pages and a printable CV.', domain: 'wppilot'),
            'version' => '1.0.0',
            'type' => 'block',
            'requires_wp' => '6.7',
            'requires_php' => '8.0',
            'tested_wp' => '7.2',
            'screenshot' => $asset('maya-okonkwo'),
            'demo_url' => 'https://demo.gobuildwp.com/maya-okonkwo/',
            'download_url' => 'https://app.gobuildwp.com/themes/download/maya-okonkwo',
        ],
        'tessel' => [
            'name' => __('Digital Agency', domain: 'wppilot'),
            'package_name' => 'Tessel',
            'summary' => __('Independent digital, design and branding agencies.', domain: 'wppilot'),
            'description' => __('A white and ink agency theme with blue, orange, yellow and green tiles, an interactive three.js tile-wall hero and 36 starter pages.', domain: 'wppilot'),
            'version' => '1.0.1',
            'type' => 'block',
            'requires_wp' => '6.7',
            'requires_php' => '8.0',
            'tested_wp' => '7.1',
            'screenshot' => $asset('tessel'),
            'demo_url' => 'https://demo.gobuildwp.com/tessel/',
            'download_url' => 'https://app.gobuildwp.com/themes/download/tessel',
        ],
        'petal-stem' => [
            'name' => __('Florist', domain: 'wppilot'),
            'package_name' => 'Petal & Stem',
            'summary' => __('Independent florists, flower shops and wedding florists.', domain: 'wppilot'),
            'description' => __('A bright florist theme in forest green, fuchsia and marigold, with arched bouquet photos, bouquet size pickers, a delivery-day checker and swing-tag subscriptions.', domain: 'wppilot'),
            'version' => '1.0.0',
            'type' => 'block',
            'requires_wp' => '6.7',
            'requires_php' => '8.0',
            'tested_wp' => '7.2',
            'screenshot' => $asset('petal-stem'),
            'demo_url' => 'https://demo.gobuildwp.com/petal-stem/',
            'download_url' => 'https://app.gobuildwp.com/themes/download/petal-stem',
        ],
        'tempo-athletic' => [
            'name' => __('Gym & Fitness', domain: 'wppilot'),
            'package_name' => 'Tempo Athletic Club',
            'summary' => __('Gyms, boutique fitness studios and training clubs.', domain: 'wppilot'),
            'description' => __('A black, white and red theme for gyms and boutique studios, with a next-class countdown, an intensity slider, a filterable weekly timetable, a coach rail and membership plans.', domain: 'wppilot'),
            'version' => '1.0.0',
            'type' => 'block',
            'requires_wp' => '6.7',
            'requires_php' => '8.0',
            'tested_wp' => '7.2',
            'screenshot' => $asset('tempo-athletic'),
            'demo_url' => 'https://demo.gobuildwp.com/tempo-athletic/',
            'download_url' => 'https://app.gobuildwp.com/themes/download/tempo-athletic',
        ],
        'ashcombe-rowe' => [
            'name' => __('Law Firm', domain: 'wppilot'),
            'package_name' => 'Ashcombe & Rowe',
            'summary' => __('Solicitors, law firms and small legal practices.', domain: 'wppilot'),
            'description' => __('An editorial law firm theme in paper, ink and oxblood: a specimen client letter with margin notes, tabbed case files and a fees table that switches VAT on and off.', domain: 'wppilot'),
            'version' => '1.0.0',
            'type' => 'block',
            'requires_wp' => '6.7',
            'requires_php' => '8.0',
            'tested_wp' => '7.2',
            'screenshot' => $asset('ashcombe-rowe'),
            'demo_url' => 'https://demo.gobuildwp.com/ashcombe-rowe/',
            'download_url' => 'https://app.gobuildwp.com/themes/download/ashcombe-rowe',
        ],
        'noa-lindqvist' => [
            'name' => __('Photographer', domain: 'wppilot'),
            'package_name' => 'Noa Lindqvist',
            'summary' => __('Wedding, portrait and travel photographers.', domain: 'wppilot'),
            'description' => __('A white, ink and cobalt violet portfolio for wedding, portrait and travel photographers, with a filterable contact sheet, a full-screen lightbox, photo stories and a date-check form.', domain: 'wppilot'),
            'version' => '1.0.0',
            'type' => 'block',
            'requires_wp' => '6.7',
            'requires_php' => '8.0',
            'tested_wp' => '7.2',
            'screenshot' => $asset('noa-lindqvist'),
            'demo_url' => 'https://demo.gobuildwp.com/noa-lindqvist/',
            'download_url' => 'https://app.gobuildwp.com/themes/download/noa-lindqvist',
        ],
        'voltline-trades' => [
            'name' => __('Plumber & Electrician', domain: 'wppilot'),
            'package_name' => 'Voltline Trades',
            'summary' => __('Plumbers, electricians, heating engineers and emergency trade services.', domain: 'wppilot'),
            'description' => __('A high-contrast white, black and safety-orange theme for plumbers, electricians and heating engineers, with a problem picker, call-out fees, a coverage map and job booking.', domain: 'wppilot'),
            'version' => '1.0.0',
            'type' => 'block',
            'requires_wp' => '6.7',
            'requires_php' => '8.0',
            'tested_wp' => '7.2',
            'screenshot' => $asset('voltline-trades'),
            'demo_url' => 'https://demo.gobuildwp.com/voltline-trades/',
            'download_url' => 'https://app.gobuildwp.com/themes/download/voltline-trades',
        ],
        'corvane' => [
            'name' => __('Renovation Studio', domain: 'wppilot'),
            'package_name' => 'Corvane',
            'summary' => __('Architects, renovation and home-improvement studios.', domain: 'wppilot'),
            'description' => __('A deep green, ivory and brass theme for architects and renovation studios, with arched image frames, serif display type and before/after comparisons.', domain: 'wppilot'),
            'version' => '1.0.1',
            'type' => 'block',
            'requires_wp' => '6.7',
            'requires_php' => '8.0',
            'tested_wp' => '7.1',
            'screenshot' => $asset('corvane'),
            'demo_url' => 'https://demo.gobuildwp.com/corvane/',
            'download_url' => 'https://app.gobuildwp.com/themes/download/corvane',
        ],
        'barograph' => [
            'name' => __('SaaS Analytics', domain: 'wppilot'),
            'package_name' => 'Barograph',
            'summary' => __('B2B SaaS and revenue or analytics software sites.', domain: 'wppilot'),
            'description' => __('A dark-first SaaS theme drawn like a synoptic weather chart: isobar lines, pressure readings and a forecast chart, with a light mode toggle in the header.', domain: 'wppilot'),
            'version' => '1.0.1',
            'type' => 'block',
            'requires_wp' => '6.7',
            'requires_php' => '8.0',
            'tested_wp' => '7.1',
            'screenshot' => $asset('barograph'),
            'demo_url' => 'https://demo.gobuildwp.com/barograph/',
            'download_url' => 'https://app.gobuildwp.com/themes/download/barograph',
        ],
        'kindred-therapy' => [
            'name' => __('Therapist', domain: 'wppilot'),
            'package_name' => 'Kindred Therapy',
            'summary' => __('Therapists, counsellors and small psychotherapy practices.', domain: 'wppilot'),
            'description' => __('A quiet aubergine and lilac theme for counselling practices, with a breathing orb, a feelings word field, a three-question therapist matcher and a sliding-scale fee slider.', domain: 'wppilot'),
            'version' => '1.0.0',
            'type' => 'block',
            'requires_wp' => '6.7',
            'requires_php' => '8.0',
            'tested_wp' => '7.2',
            'screenshot' => $asset('kindred-therapy'),
            'demo_url' => 'https://demo.gobuildwp.com/kindred-therapy/',
            'download_url' => 'https://app.gobuildwp.com/themes/download/kindred-therapy',
        ],
        'wagtail-vet' => [
            'name' => __('Vet Clinic', domain: 'wppilot'),
            'package_name' => 'Wagtail Veterinary',
            'summary' => __('Veterinary clinics, animal hospitals and independent vet practices.', domain: 'wppilot'),
            'description' => __('A green and pink vet clinic theme with illustrated pets peeking into the hero, a 24/7 emergency strip, species tabs, a health plan builder and a drag rail of vet polaroids.', domain: 'wppilot'),
            'version' => '1.0.0',
            'type' => 'block',
            'requires_wp' => '6.7',
            'requires_php' => '8.0',
            'tested_wp' => '7.2',
            'screenshot' => $asset('wagtail-vet'),
            'demo_url' => 'https://demo.gobuildwp.com/wagtail-vet/',
            'download_url' => 'https://app.gobuildwp.com/themes/download/wagtail-vet',
        ],
    ];

    /**
     * Filter the free themes shown under Build > Themes and on Home.
     *
     * Keys are theme slugs (the folder name the theme installs into). Each entry may set
     * name, package_name (the name WordPress shows once it is installed), summary, description,
     * version, type ('block' or 'classic'), requires_wp,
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
            'package_name' => $text('package_name'),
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
            esc_html_e('Downloading needs a free GoBuildWP account: sign in or register and the download starts.', domain: 'wppilot');
            echo ' ';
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
                    <?php if ($theme['package_name'] !== '' && $theme['package_name'] !== $theme['name']) { ?>
                        <div><dt><?php esc_html_e('Installs as', domain: 'wppilot'); ?></dt><dd><?php echo esc_html($theme['package_name']); ?></dd></div>
                    <?php } ?>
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
