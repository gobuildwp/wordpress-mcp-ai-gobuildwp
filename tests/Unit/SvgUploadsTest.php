<?php

// SPDX-FileCopyrightText: 2026 GoBuildWP <dev@gobuildwp.com>
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace WPPilot\Tests\Unit;

use PHPUnit\Framework\TestCase;
use WPPilot_Test_State;

/**
 * Safe SVG uploads: off by default, administrators only, and every SVG cleaned before it is stored.
 */
final class SvgUploadsTest extends TestCase
{
    /** @var array<string, mixed> */
    private array $savedOptions = [];

    /** @var list<string> */
    private array $savedCaps = [];

    protected function setUp(): void
    {
        $this->savedOptions = WPPilot_Test_State::$options;
        $this->savedCaps = WPPilot_Test_State::$capabilities;
        unset(WPPilot_Test_State::$options[WPPILOT_SVG_UPLOADS_OPTION]);
        WPPilot_Test_State::$capabilities = [];
    }

    protected function tearDown(): void
    {
        WPPilot_Test_State::$options = $this->savedOptions;
        WPPilot_Test_State::$capabilities = $this->savedCaps;
    }

    private static function svg(string $body, string $attrs = ''): string
    {
        return '<svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" viewBox="0 0 10 10"' . $attrs . '>' . $body . '</svg>';
    }

    public function test_off_by_default_and_admins_only(): void
    {
        WPPilot_Test_State::$capabilities = ['manage_options'];
        self::assertArrayNotHasKey('svg', wppilot_svg_upload_mimes(['jpg' => 'image/jpeg']));

        WPPilot_Test_State::$options[WPPILOT_SVG_UPLOADS_OPTION] = '1';
        self::assertSame('image/svg+xml', wppilot_svg_upload_mimes([])['svg']);

        WPPilot_Test_State::$capabilities = ['upload_files'];
        self::assertArrayNotHasKey('svg', wppilot_svg_upload_mimes([]));
    }

    public function test_scripts_handlers_and_foreign_object_are_removed(): void
    {
        $dirty = self::svg(
            '<script>alert(1)</script>'
            . '<rect width="5" height="5" onclick="alert(2)" onload="x()" fill="red"/>'
            . '<foreignObject><div xmlns="http://www.w3.org/1999/xhtml">hi</div></foreignObject>'
            . '<a href="javascript:alert(3)"><circle r="1"/></a>'
            . '<set attributeName="href" to="javascript:alert(4)"/>'
            . '<!-- note --><?php echo 1; ?>',
            ' onload="alert(5)"',
        );

        $clean = (string) wppilot_svg_sanitize($dirty);

        self::assertStringContainsString('<rect', $clean);
        self::assertStringContainsString('fill="red"', $clean);
        foreach (['script', 'onclick', 'onload', 'foreignObject', 'javascript', 'alert', '<set', '<a', 'note', 'php'] as $gone) {
            self::assertStringNotContainsStringIgnoringCase($gone, $clean, $gone);
        }
    }

    public function test_external_references_are_removed_and_internal_ones_kept(): void
    {
        $clean = (string) wppilot_svg_sanitize(self::svg(
            '<defs><linearGradient id="g"><stop offset="0"/></linearGradient></defs>'
            . '<use xlink:href="#g"/>'
            . '<use href="https://evil.example/x.svg#a"/>'
            . '<image href="https://evil.example/track.png"/>'
            . '<image href="data:image/png;base64,iVBORw0KGgo="/>'
            . '<image href="data:image/svg+xml;base64,PHN2Zz4="/>'
            . '<rect fill="url(#g)"/>'
            . '<rect fill="url(https://evil.example/f)"/>'
            . '<rect style="fill:url(https://evil.example/f)"/>',
        ));

        self::assertStringContainsString('xlink:href="#g"', $clean);
        self::assertStringContainsString('fill="url(#g)"', $clean);
        self::assertStringContainsString('data:image/png;base64', $clean);
        self::assertStringNotContainsString('evil.example', $clean);
        self::assertStringNotContainsString('image/svg+xml', $clean);
    }

    public function test_css_that_loads_or_runs_anything_is_dropped(): void
    {
        $clean = (string) wppilot_svg_sanitize(self::svg(
            '<style>.a{fill:red}</style>'
            . '<style>@import url(https://evil.example/x.css);</style>'
            . '<style>.b{background:url(//evil.example/p)}</style>'
            . '<style>.c{fill:\\75 rl(https://evil.example/q)}</style>',
        ));

        self::assertStringContainsString('.a{fill:red}', $clean);
        self::assertStringNotContainsString('evil.example', $clean);
        self::assertStringNotContainsString('@import', $clean);
    }

    public function test_entities_doctype_non_svg_and_broken_xml_are_refused(): void
    {
        self::assertNull(wppilot_svg_sanitize('<?xml version="1.0"?><!DOCTYPE svg [<!ENTITY x SYSTEM "file:///etc/passwd">]><svg xmlns="http://www.w3.org/2000/svg">&x;</svg>'));
        self::assertNull(wppilot_svg_sanitize('<html><body>no</body></html>'));
        self::assertNull(wppilot_svg_sanitize('<svg xmlns="http://www.w3.org/2000/svg"><rect></svg>'));
        self::assertNull(wppilot_svg_sanitize(''));
        self::assertNull(wppilot_svg_sanitize("\x1f\x8b\x08rest"));
    }

    public function test_namespaced_html_inside_is_removed(): void
    {
        $clean = (string) wppilot_svg_sanitize(self::svg(
            '<h:script xmlns:h="http://www.w3.org/1999/xhtml">alert(1)</h:script><h:rect xmlns:h="http://www.w3.org/1999/xhtml"/>',
        ));

        self::assertStringNotContainsString('alert', $clean);
        self::assertStringNotContainsString('xhtml', $clean);
    }

    public function test_the_prefilter_cleans_the_file_in_place(): void
    {
        WPPilot_Test_State::$options[WPPILOT_SVG_UPLOADS_OPTION] = '1';
        $tmp = (string) tempnam(sys_get_temp_dir(), 'svg');
        file_put_contents($tmp, self::svg('<script>alert(1)</script><rect width="1" height="1"/>'));

        $file = wppilot_svg_prefilter(['name' => 'logo.svg', 'type' => 'image/svg+xml', 'tmp_name' => $tmp, 'size' => 1]);

        self::assertArrayNotHasKey('error', $file);
        $stored = (string) file_get_contents($tmp);
        self::assertStringNotContainsString('script', $stored);
        self::assertSame(strlen($stored), $file['size']);
        unlink($tmp);
    }

    public function test_the_prefilter_refuses_what_cannot_be_cleaned_and_ignores_other_files(): void
    {
        WPPilot_Test_State::$options[WPPILOT_SVG_UPLOADS_OPTION] = '1';
        $tmp = (string) tempnam(sys_get_temp_dir(), 'svg');
        file_put_contents($tmp, '<!DOCTYPE svg><svg/>');

        $refused = wppilot_svg_prefilter(['name' => 'x.svg', 'type' => 'image/svg+xml', 'tmp_name' => $tmp]);
        self::assertArrayHasKey('error', $refused);

        $photo = ['name' => 'a.jpg', 'type' => 'image/jpeg', 'tmp_name' => $tmp];
        self::assertSame($photo, wppilot_svg_prefilter($photo));
        unlink($tmp);
    }

    public function test_the_prefilter_does_nothing_while_off(): void
    {
        $file = ['name' => 'x.svg', 'type' => 'image/svg+xml', 'tmp_name' => '/nope'];

        self::assertSame($file, wppilot_svg_prefilter($file));
    }

    public function test_settings_save_stores_the_toggle(): void
    {
        wppilot_svg_uploads_settings_save([WPPILOT_SVG_UPLOADS_OPTION => '1']);
        self::assertTrue(wppilot_svg_uploads_enabled());

        wppilot_svg_uploads_settings_save([]);
        self::assertFalse(wppilot_svg_uploads_enabled());
    }
}
