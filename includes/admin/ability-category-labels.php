<?php

// SPDX-FileCopyrightText: 2026 GoBuildWP <dev@gobuildwp.com>
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Translated names for ability categories, for wp-admin display only.
 *
 * Category labels are registered with the abilities, which agents read and the
 * website's tools reference is built from, so they stay English at the source
 * (scripts/i18n-scope.php). On a Spanish site that left English headings in
 * the Abilities screen and English tags on the Connect screen. Screens a
 * person reads look the name up here instead; product names (Elementor,
 * WooCommerce, Yoast SEO) are not listed and pass through unchanged.
 *
 * Keyed by category slug; each entry is [English label, translated label], so
 * a caller that only has the English label (Pro's integration list) can match too.
 *
 * @return array<string, array{0: string, 1: string}>
 */
function wppilot_ability_category_labels(): array
{
    static $labels = null;
    if ($labels !== null) {
        return $labels;
    }

    /* translators: %s: a plugin name such as Yoast SEO. A "kit" is a smaller GoBuildWP add-on for that plugin. */
    $kit = __('%s (kit)', domain: 'wppilot');
    $labels = [
        'accessibility' => ['Accessibility', __('Accessibility', domain: 'wppilot')],
        'admin-access' => ['Admin Access', __('Admin Access', domain: 'wppilot')],
        'admin-lock' => ['Admin IP lock', __('Admin IP lock', domain: 'wppilot')],
        'ad-conversions' => ['Ad conversions', __('Ad conversions', domain: 'wppilot')],
        'animation' => ['Animation', __('Animation', domain: 'wppilot')],
        'appearance' => ['Appearance', __('Appearance', domain: 'wppilot')],
        'approval' => ['Approvals', __('Approvals', domain: 'wppilot')],
        'backups' => ['Backups', __('Backups', domain: 'wppilot')],
        'brand-guard' => ['Brand guard', __('Brand guard', domain: 'wppilot')],
        'brand-kit' => ['Brand Kit', __('Brand Kit', domain: 'wppilot')],
        'breakpoints' => ['Breakpoint Review', __('Breakpoint Review', domain: 'wppilot')],
        'cache' => ['Cache', __('Cache', domain: 'wppilot')],
        'campaign-links' => ['Campaign links', __('Campaign links', domain: 'wppilot')],
        'changes' => ['Changes', __('Changes', domain: 'wppilot')],
        'client-preview' => ['Client Preview', __('Client Preview', domain: 'wppilot')],
        'code-execution' => ['Code Execution', __('Code Execution', domain: 'wppilot')],
        'codegen' => ['Code Builder', __('Code Builder', domain: 'wppilot')],
        'content-fixes' => ['Content fixes', __('Content fixes', domain: 'wppilot')],
        'content-sync' => ['Content sync', __('Content sync', domain: 'wppilot')],
        'convert' => ['Convert', __('Convert', domain: 'wppilot')],
        'crm-sends' => ['CRM email sends', __('CRM email sends', domain: 'wppilot')],
        'design-system' => ['Design', __('Design', domain: 'wppilot')],
        'diagnostics' => ['Diagnostics', __('Diagnostics', domain: 'wppilot')],
        'docx-import' => ['Word Import', __('Word Import', domain: 'wppilot')],
        'element-visibility' => ['Element Visibility', __('Element Visibility', domain: 'wppilot')],
        'filesystem' => ['Filesystem', __('Filesystem', domain: 'wppilot')],
        'form-notifications' => ['Form notifications', __('Form notifications', domain: 'wppilot')],
        'form-test' => ['Form tests', __('Form tests', domain: 'wppilot')],
        'ghost-mode' => ['Ghost Mode', __('Ghost Mode', domain: 'wppilot')],
        'handoff' => ['Site handoff', __('Site handoff', domain: 'wppilot')],
        'headline-check' => ['Headline check', __('Headline check', domain: 'wppilot')],
        'insights' => ['Insights', __('Insights', domain: 'wppilot')],
        'media' => ['Media', __('Media', domain: 'wppilot')],
        'memory' => ['Memory', __('Memory', domain: 'wppilot')],
        'native-site' => ['Native websites', __('Native websites', domain: 'wppilot')],
        'page-designs' => ['Page designs', __('Page designs', domain: 'wppilot')],
        'performance' => ['Performance', __('Performance', domain: 'wppilot')],
        'preview' => ['Preview', __('Preview', domain: 'wppilot')],
        'recipes' => ['Recipes', __('Recipes', domain: 'wppilot')],
        'redirects' => ['Redirects', __('Redirects', domain: 'wppilot')],
        'routines' => ['Scheduled routines', __('Scheduled routines', domain: 'wppilot')],
        'safe-updates' => ['Safe updates', __('Safe updates', domain: 'wppilot')],
        'sales-reports' => ['Sales Reports', __('Sales Reports', domain: 'wppilot')],
        'security' => ['Security', __('Security', domain: 'wppilot')],
        'security-2fa' => ['Two-factor login', __('Two-factor login', domain: 'wppilot')],
        'security-connectors' => ['Security Connectors', __('Security Connectors', domain: 'wppilot')],
        'security-integrity' => ['Security integrity', __('Security integrity', domain: 'wppilot')],
        'security-live' => ['Live security', __('Live security', domain: 'wppilot')],
        'security-protection' => ['Website protection', __('Website protection', domain: 'wppilot')],
        'security-recovery' => ['Security recovery', __('Security recovery', domain: 'wppilot')],
        'seo' => ['SEO (any plugin)', __('SEO (any plugin)', domain: 'wppilot')],
        // Pro's per-post SEO kits, beside its full Yoast SEO and Rank Math SEO categories on the same
        // site. The Abilities screen groups by this label, so the suffix keeps the two apart.
        'seo-rankmath' => ['Rank Math (kit)', sprintf($kit, 'Rank Math')],
        'seo-yoast' => ['Yoast SEO (kit)', sprintf($kit, 'Yoast SEO')],
        'site-migrate' => ['Backup & Migrate', __('Backup & Migrate', domain: 'wppilot')],
        'site-parts' => ['Site Parts', __('Site Parts', domain: 'wppilot')],
        'skill' => ['Skills', __('Skills', domain: 'wppilot')],
        'split-test' => ['Split Test', __('Split Test', domain: 'wppilot')],
        'staging' => ['Staging', __('Staging', domain: 'wppilot')],
        'static-export' => ['Static export', __('Static export', domain: 'wppilot')],
        'stock-images' => ['Stock images', __('Stock images', domain: 'wppilot')],
        'store-insights' => ['Store insights', __('Store insights', domain: 'wppilot')],
        'structured-data' => ['Structured Data', __('Structured Data', domain: 'wppilot')],
        'theme-bridge' => ['Theme Bridge', __('Theme Bridge', domain: 'wppilot')],
        'theme-draft' => ['Draft theme', __('Draft theme', domain: 'wppilot')],
        'theme-templates' => ['Theme Templates', __('Theme Templates', domain: 'wppilot')],
        'woo-reports' => ['WooCommerce reports', __('WooCommerce reports', domain: 'wppilot')],
        'working-copy' => ['Working Copy', __('Working Copy', domain: 'wppilot')],
    ];

    return $labels;
}

/**
 * The name to show a person for a category, by slug or by its English label.
 * Anything not listed (a product name, another plugin's category) comes back as given.
 */
function wppilot_ability_category_display_label(string $slug, string $label): string
{
    $labels = wppilot_ability_category_labels();
    if ($slug !== '' && isset($labels[$slug])) {
        return $labels[$slug][1];
    }
    foreach ($labels as [$english, $translated]) {
        if ($english === $label) {
            return $translated;
        }
    }

    return $label;
}
