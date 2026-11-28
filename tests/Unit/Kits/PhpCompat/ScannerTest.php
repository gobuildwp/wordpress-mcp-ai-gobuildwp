<?php

// SPDX-FileCopyrightText: 2026 GoBuildWP <dev@gobuildwp.com>
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace WPPilot\Tests\Unit\Kits\PhpCompat;

use PHPUnit\Framework\TestCase;
use WPPilot\Kits\PhpCompat as P;
use WPPilot\Kits\PhpCompat\Scanner;

/**
 * The php-compat token scan on fixtures, and the readme and version helpers.
 */
final class ScannerTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        require_once dirname(__DIR__, 4) . '/includes/kits/_runtime/runtime.php';
        require_once dirname(__DIR__, 4) . '/includes/kits/php-compat/bootstrap.php';
    }

    /** @return list<string> */
    private static function rules(string $code): array
    {
        return array_column(Scanner::scan($code), 'rule');
    }

    public function testRemovedAndDeprecatedFunctionCallsAreFound(): void
    {
        $code = "<?php\n\$x = each(\$a);\n\$f = create_function('', '');\n\$s = \\utf8_encode(\$t);\n";

        $hits = Scanner::scan($code);

        self::assertSame(['function_each', 'function_create_function', 'function_utf8_encode'], array_column($hits, 'rule'));
        self::assertSame([2, 3, 4], array_column($hits, 'line'));
        self::assertSame('removed', $hits[0]['kind']);
        self::assertSame('8.2', $hits[2]['php']);
    }

    public function testMethodsPolyfillsStringsAndCommentsAreNotCalls(): void
    {
        $code = <<<'PHP'
            <?php
            $items->each(fn($i) => $i);
            Collection::each($x);
            // each($a) in a comment
            $s = 'create_function()';
            if (!function_exists('money_format')) { function money_format($f, $n) { return (string) $n; } }
            $y = money_format('%i', 1);
            PHP;

        self::assertSame([], self::rules($code));
    }

    public function testDollarBraceInterpolationIsFoundButBraceDollarIsNot(): void
    {
        $code = "<?php\n\$a = \"Hi \${name}\";\n\$b = \"Hi {\$name}\";\n";

        $hits = Scanner::scan($code);

        self::assertSame(['dollar_brace_interpolation'], array_column($hits, 'rule'));
        self::assertSame(2, $hits[0]['line']);
    }

    public function testDynamicPropertiesOnlyInPlainClassesThatDoNotDeclareThem(): void
    {
        $code = <<<'PHP'
            <?php
            class Plain {
                public $declared;
                public function __construct(private int $promoted = 0) {
                    $this->declared = 1;
                    $this->promoted = 2;
                    $this->undeclared = 3;
                }
            }
            #[\AllowDynamicProperties]
            class Allowed { public function go() { $this->anything = 1; } }
            class Child extends Base { public function go() { $this->fromParent = 1; } }
            class Magic { public function __set($n, $v) {} public function go() { $this->x = 1; } }
            PHP;

        $hits = array_values(array_filter(Scanner::scan($code), static fn(array $h): bool => $h['rule'] === 'dynamic_property'));

        self::assertCount(1, $hits);
        self::assertSame(7, $hits[0]['line']);
        self::assertStringContainsString('undeclared', $hits[0]['detail']);
    }

    public function testImplicitlyNullableParametersAndEStrict(): void
    {
        $code = <<<'PHP'
            <?php
            function a(Foo $x = null, ?Bar $y = null, $z = null, int|null $w = null, string $v = 'a') {}
            $fn = fn(array $list = null) => $list;
            error_reporting(E_ALL & ~E_STRICT);
            PHP;

        $hits = Scanner::scan($code);

        self::assertSame(['implicit_nullable_parameter', 'implicit_nullable_parameter', 'e_strict'], array_column($hits, 'rule'));
        self::assertSame([2, 3, 4], array_column($hits, 'line'));
    }

    public function testVersionHelpers(): void
    {
        self::assertSame('8.4', Scanner::next_minor('8.3.16'));
        self::assertSame('8.3', Scanner::minor('8.3.16-1ubuntu'));
        self::assertSame('now', Scanner::applies('8.2', '8.3', '8.4'));
        self::assertSame('next', Scanner::applies('8.4', '8.3', '8.4'));
        self::assertSame('', Scanner::applies('8.4', '8.2', '8.3'));
    }

    public function testReadmeHeadersAndFileWalk(): void
    {
        $dir = sys_get_temp_dir() . '/php-compat-' . bin2hex(random_bytes(4));
        mkdir($dir . '/inc/node_modules', 0777, true);
        file_put_contents($dir . '/readme.txt', "=== X ===\nTested up to: 6.9\nRequires PHP: 7.4\n");
        file_put_contents($dir . '/x.php', '<?php');
        file_put_contents($dir . '/inc/y.php', '<?php');
        file_put_contents($dir . '/inc/node_modules/z.php', '<?php');
        file_put_contents($dir . '/inc/notes.txt', 'x');

        try {
            self::assertSame(['requires_php' => '7.4', 'tested_up_to' => '6.9'], P\readme_headers($dir));
            $files = array_map(static fn(string $f): string => substr(str_replace('\\', '/', $f), strlen(str_replace('\\', '/', $dir)) + 1), P\php_files($dir));
            self::assertSame(['inc/y.php', 'x.php'], $files);
        } finally {
            foreach (['inc/node_modules/z.php', 'inc/y.php', 'inc/notes.txt', 'x.php', 'readme.txt'] as $f) {
                @unlink($dir . '/' . $f);
            }
            @rmdir($dir . '/inc/node_modules');
            @rmdir($dir . '/inc');
            @rmdir($dir);
        }
    }
}
