<?php

// SPDX-FileCopyrightText: 2026 GoBuildWP <dev@gobuildwp.com>
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace WPPilot\Kits\PhpCompat;

if (!defined('ABSPATH')) {
    exit();
}

/**
 * A light token scan for code that newer PHP versions removed or deprecated.
 *
 * Hints, not a compatibility test: it reads tokens, not types, so it cannot follow inheritance,
 * dynamic calls or code paths, and code guarded by a version check is still reported. A rule
 * names the PHP version that removed or deprecated what it finds.
 */
final class Scanner
{
    /**
     * Functions removed (kind "removed": a call is a fatal error) or deprecated (a notice) in a
     * PHP version, from the PHP manual's migration guides.
     *
     * @var array<string, array{0: string, 1: string}> name => [version, kind]
     */
    public const FUNCTIONS = [
        'each' => ['8.0', 'removed'],
        'create_function' => ['8.0', 'removed'],
        'money_format' => ['8.0', 'removed'],
        'ezmlm_hash' => ['8.0', 'removed'],
        'restore_include_path' => ['8.0', 'removed'],
        'get_magic_quotes_gpc' => ['8.0', 'removed'],
        'get_magic_quotes_runtime' => ['8.0', 'removed'],
        'fgetss' => ['8.0', 'removed'],
        'hebrevc' => ['8.0', 'removed'],
        'convert_cyr_string' => ['8.0', 'removed'],
        'is_real' => ['8.0', 'removed'],
        'image2wbmp' => ['8.0', 'removed'],
        'strftime' => ['8.1', 'deprecated'],
        'gmstrftime' => ['8.1', 'deprecated'],
        'date_sunrise' => ['8.1', 'deprecated'],
        'date_sunset' => ['8.1', 'deprecated'],
        'strptime' => ['8.1', 'deprecated'],
        'utf8_encode' => ['8.2', 'deprecated'],
        'utf8_decode' => ['8.2', 'deprecated'],
        'lcg_value' => ['8.4', 'deprecated'],
        'mysqli_ping' => ['8.4', 'deprecated'],
        'mysqli_refresh' => ['8.4', 'deprecated'],
        'mysqli_kill' => ['8.4', 'deprecated'],
    ];

    /** Hits kept per file; the count stays complete. */
    public const MAX_HITS_PER_FILE = 20;

    /**
     * @return list<array{line: int, rule: string, php: string, kind: string, detail: string}>
     */
    public static function scan(string $code): array
    {
        try {
            $tokens = token_get_all($code);
        } catch (\Throwable) {
            return [];
        }
        $defined = self::defined_functions($tokens);
        $hits = [];
        $count = count($tokens);
        for ($i = 0; $i < $count; $i++) {
            $token = $tokens[$i];
            if (!is_array($token)) {
                continue;
            }
            if ($token[0] === T_DOLLAR_OPEN_CURLY_BRACES) {
                $hits[] = ['line' => $token[2], 'rule' => 'dollar_brace_interpolation', 'php' => '8.2', 'kind' => 'deprecated', 'detail' => '"${var}" in a string; use "{$var}".'];
                continue;
            }
            if ($token[0] === T_STRING && strtoupper($token[1]) === 'E_STRICT' && !self::is_member($tokens, $i)) {
                $hits[] = ['line' => $token[2], 'rule' => 'e_strict', 'php' => '8.4', 'kind' => 'deprecated', 'detail' => 'The E_STRICT constant.'];
                continue;
            }
            $name = self::function_name($token);
            if ($name === '' || !isset(self::FUNCTIONS[$name]) || isset($defined[$name])) {
                continue;
            }
            if (self::is_member($tokens, $i) || self::next_meaningful($tokens, $i) !== '(') {
                continue;
            }
            [$version, $kind] = self::FUNCTIONS[$name];
            $hits[] = ['line' => $token[2], 'rule' => 'function_' . $name, 'php' => $version, 'kind' => $kind, 'detail' => $name . '() is ' . $kind . ' in PHP ' . $version . '.'];
        }
        foreach (self::implicit_nullable($tokens) as $line) {
            $hits[] = ['line' => $line, 'rule' => 'implicit_nullable_parameter', 'php' => '8.4', 'kind' => 'deprecated', 'detail' => 'A typed parameter defaulting to null without ?Type.'];
        }
        foreach (self::dynamic_properties($tokens) as $hit) {
            $hits[] = ['line' => $hit[0], 'rule' => 'dynamic_property', 'php' => '8.2', 'kind' => 'deprecated', 'detail' => '$this->' . $hit[1] . ' is set but not declared in the class.'];
        }
        usort($hits, static fn(array $a, array $b): int => $a['line'] <=> $b['line']);

        return $hits;
    }

    /** Version as major.minor, '' when it does not look like one. */
    public static function minor(string $version): string
    {
        return preg_match('/^(\d+)\.(\d+)/', trim($version), $m) === 1 ? $m[1] . '.' . $m[2] : '';
    }

    /** The PHP minor version after this one: 8.3 -> 8.4, 8.4 -> 8.5. */
    public static function next_minor(string $version): string
    {
        $minor = self::minor($version);
        if ($minor === '') {
            return '';
        }
        [$major, $min] = array_map('intval', explode('.', $minor));
        return $major . '.' . ($min + 1);
    }

    /**
     * How a hit relates to the server: 'now' (already removed or deprecated on this PHP), 'next'
     * (the target version), or '' when it only matters after the target.
     */
    public static function applies(string $rule_version, string $current, string $target): string
    {
        if (version_compare($rule_version, $current, '<=')) {
            return 'now';
        }
        return version_compare($rule_version, $target, '<=') ? 'next' : '';
    }

    /** @param array{0: int, 1: string, 2: int} $token */
    private static function function_name(array $token): string
    {
        if ($token[0] === T_STRING) {
            return strtolower($token[1]);
        }
        if (defined('T_NAME_FULLY_QUALIFIED') && $token[0] === T_NAME_FULLY_QUALIFIED) {
            $name = ltrim($token[1], '\\');
            return str_contains($name, '\\') ? '' : strtolower($name);
        }
        return '';
    }

    /**
     * Functions the file itself defines, so a polyfill guarded by function_exists() is not
     * reported as a call.
     *
     * @param list<mixed> $tokens
     * @return array<string, true>
     */
    private static function defined_functions(array $tokens): array
    {
        $defined = [];
        foreach ($tokens as $i => $token) {
            if (is_array($token) && $token[0] === T_FUNCTION) {
                $next = self::next_token($tokens, $i);
                if (is_array($next) && $next[0] === T_STRING) {
                    $defined[strtolower($next[1])] = true;
                }
            }
        }
        return $defined;
    }

    /** @param list<mixed> $tokens */
    private static function is_member(array $tokens, int $i): bool
    {
        $previous = self::previous_token($tokens, $i);
        if (!is_array($previous)) {
            return false;
        }
        $member = [T_OBJECT_OPERATOR, T_DOUBLE_COLON, T_FUNCTION, T_NEW, T_CONST];
        if (defined('T_NULLSAFE_OBJECT_OPERATOR')) {
            $member[] = T_NULLSAFE_OBJECT_OPERATOR;
        }
        return in_array($previous[0], $member, strict: true);
    }

    /** @param list<mixed> $tokens */
    private static function next_meaningful(array $tokens, int $i): string
    {
        $next = self::next_token($tokens, $i);
        if ($next === null) {
            return '';
        }
        return is_array($next) ? $next[1] : (string) $next;
    }

    /**
     * @param list<mixed> $tokens
     * @return array{0: int, 1: string, 2: int}|string|null
     */
    private static function next_token(array $tokens, int $i): array|string|null
    {
        for ($j = $i + 1, $n = count($tokens); $j < $n; $j++) {
            if (!self::is_noise($tokens[$j])) {
                return $tokens[$j];
            }
        }
        return null;
    }

    /**
     * @param list<mixed> $tokens
     * @return array{0: int, 1: string, 2: int}|string|null
     */
    private static function previous_token(array $tokens, int $i): array|string|null
    {
        for ($j = $i - 1; $j >= 0; $j--) {
            if (!self::is_noise($tokens[$j])) {
                return $tokens[$j];
            }
        }
        return null;
    }

    private static function is_noise(mixed $token): bool
    {
        return is_array($token) && in_array($token[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], strict: true);
    }

    /**
     * Lines of parameters like `Foo $x = null`: a type without ? or a null in a union, and a
     * null default. Deprecated in PHP 8.4.
     *
     * @param list<mixed> $tokens
     * @return list<int>
     */
    private static function implicit_nullable(array $tokens): array
    {
        $lines = [];
        $count = count($tokens);
        for ($i = 0; $i < $count; $i++) {
            if (!is_array($tokens[$i]) || !in_array($tokens[$i][0], [T_FUNCTION, T_FN], strict: true)) {
                continue;
            }
            // Find the parameter list.
            $j = $i + 1;
            while ($j < $count && $tokens[$j] !== '(') {
                if ($tokens[$j] === '{' || $tokens[$j] === ';') {
                    continue 2;
                }
                $j++;
            }
            $depth = 0;
            $param = [];
            for (; $j < $count; $j++) {
                $token = $tokens[$j];
                if ($token === '(' || $token === '[') {
                    $depth++;
                    if ($depth === 1) {
                        continue;
                    }
                } elseif ($token === ')' || $token === ']') {
                    $depth--;
                    if ($depth === 0) {
                        $line = self::implicit_nullable_param($param);
                        if ($line > 0) {
                            $lines[] = $line;
                        }
                        break;
                    }
                }
                if ($depth === 1 && $token === ',') {
                    $line = self::implicit_nullable_param($param);
                    if ($line > 0) {
                        $lines[] = $line;
                    }
                    $param = [];
                    continue;
                }
                if (!self::is_noise($token)) {
                    $param[] = $token;
                }
            }
            $i = $j;
        }
        return $lines;
    }

    /**
     * @param list<mixed> $param
     */
    private static function implicit_nullable_param(array $param): int
    {
        $variable = null;
        foreach ($param as $k => $token) {
            if (is_array($token) && $token[0] === T_VARIABLE) {
                $variable = $k;
                break;
            }
        }
        if ($variable === null || $variable === 0) {
            return 0;
        }
        $default = array_slice($param, $variable + 1);
        if (count($default) !== 2 || $default[0] !== '=' || !is_array($default[1]) || strtolower($default[1][1]) !== 'null') {
            return 0;
        }
        $has_type = false;
        foreach (array_slice($param, 0, $variable) as $token) {
            if ($token === '?') {
                return 0;
            }
            if (is_array($token)) {
                $text = strtolower($token[1]);
                if ($text === 'null' || $text === 'mixed') {
                    return 0;
                }
                if (in_array($token[0], [T_STRING, T_ARRAY, T_CALLABLE], strict: true)
                    || (defined('T_NAME_QUALIFIED') && in_array($token[0], [T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED], strict: true))) {
                    $has_type = true;
                }
            }
        }
        return $has_type ? (int) $param[$variable][2] : 0;
    }

    /**
     * `$this->name = ...` in a class that neither declares the property nor allows dynamic
     * properties. Classes that extend another are skipped: the parent may declare it.
     *
     * @param list<mixed> $tokens
     * @return list<array{0: int, 1: string}>
     */
    private static function dynamic_properties(array $tokens): array
    {
        $found = [];
        $count = count($tokens);
        for ($i = 0; $i < $count; $i++) {
            if (!is_array($tokens[$i]) || $tokens[$i][0] !== T_CLASS) {
                continue;
            }
            $previous = self::previous_token($tokens, $i);
            if (is_array($previous) && in_array($previous[0], [T_NEW, T_DOUBLE_COLON], strict: true)) {
                continue;
            }
            $allows = self::allows_dynamic($tokens, $i);
            // Header: up to the opening brace.
            $j = $i + 1;
            $extends = false;
            while ($j < $count && $tokens[$j] !== '{') {
                if (is_array($tokens[$j]) && $tokens[$j][0] === T_EXTENDS) {
                    $extends = true;
                }
                $j++;
            }
            $depth = 0;
            $declared = [];
            $assigned = [];
            $magic_set = false;
            $in_params = false;
            for (; $j < $count; $j++) {
                $token = $tokens[$j];
                if ($token === '{' || (is_array($token) && in_array($token[0], [T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES], strict: true))) {
                    $depth++;
                    continue;
                }
                if ($token === '}') {
                    $depth--;
                    if ($depth === 0) {
                        break;
                    }
                    continue;
                }
                if (!is_array($token)) {
                    if ($depth === 1 && $token === '(') {
                        $in_params = true;
                    } elseif ($depth === 1 && $token === ')') {
                        $in_params = false;
                    }
                    continue;
                }
                if ($token[0] === T_FUNCTION) {
                    $next = self::next_token($tokens, $j);
                    if (is_array($next) && strtolower($next[1]) === '__set') {
                        $magic_set = true;
                    }
                }
                // Declared properties sit at class depth; promoted ones in the constructor's parameters.
                if ($token[0] === T_VARIABLE && $depth === 1) {
                    if (!$in_params || self::is_promoted($tokens, $j)) {
                        $declared[substr($token[1], 1)] = true;
                    }
                    continue;
                }
                if ($token[0] === T_VARIABLE && $token[1] === '$this' && $depth >= 2) {
                    $arrow = self::next_token($tokens, $j);
                    if (!is_array($arrow) || $arrow[0] !== T_OBJECT_OPERATOR) {
                        continue;
                    }
                    $k = $j + 1;
                    while (self::is_noise($tokens[$k]) || $tokens[$k] !== $arrow) {
                        $k++;
                    }
                    $property = self::next_token($tokens, $k);
                    if (!is_array($property) || $property[0] !== T_STRING) {
                        continue;
                    }
                    $m = $k + 1;
                    while ($tokens[$m] !== $property) {
                        $m++;
                    }
                    if (self::next_token($tokens, $m) === '=' && !isset($assigned[$property[1]])) {
                        $assigned[$property[1]] = (int) $property[2];
                    }
                }
            }
            if ($allows || $extends || $magic_set) {
                $i = $j;
                continue;
            }
            foreach ($assigned as $name => $line) {
                if (!isset($declared[$name])) {
                    $found[] = [$line, (string) $name];
                }
            }
            $i = $j;
        }
        return $found;
    }

    /** @param list<mixed> $tokens */
    private static function is_promoted(array $tokens, int $i): bool
    {
        for ($j = $i - 1; $j >= 0; $j--) {
            $token = $tokens[$j];
            if ($token === ',' || $token === '(') {
                return false;
            }
            if (is_array($token) && in_array($token[0], [T_PUBLIC, T_PROTECTED, T_PRIVATE], strict: true)) {
                return true;
            }
            if (is_array($token) && defined('T_READONLY') && $token[0] === T_READONLY) {
                return true;
            }
        }
        return false;
    }

    /** Whether an #[AllowDynamicProperties] attribute (or stdClass-like marker) precedes the class. */
    private static function allows_dynamic(array $tokens, int $i): bool
    {
        for ($j = $i - 1, $stop = max(0, $i - 40); $j >= $stop; $j--) {
            $token = $tokens[$j];
            if ($token === ';' || $token === '}' || $token === '{') {
                return false;
            }
            if (is_array($token) && stripos($token[1], 'AllowDynamicProperties') !== false) {
                return true;
            }
        }
        return false;
    }
}
