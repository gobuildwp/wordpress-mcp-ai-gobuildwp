<?php

// SPDX-FileCopyrightText: 2026 GoBuildWP <dev@gobuildwp.com>
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

/**
 * Translation string scanner shared by the .pot tooling.
 *
 * Why this exists instead of trusting `wp i18n make-pot` alone: make-pot's PHP
 * scanner does not understand named arguments, and almost every call in this
 * plugin is written `__('Text', domain: 'wppilot')`. make-pot silently drops
 * those calls (464 of about 3,600 strings came out), so a .pot built from the
 * raw tree looks fine and translates almost nothing. scripts/make-pot.sh stages
 * a copy with the label removed before running make-pot, and the freshness gate
 * uses this tokenizer, which reads named arguments correctly, to prove that
 * every string in scope is in the committed .pot.
 *
 * Scope: only text a person reads in wp-admin is translated. Ability labels,
 * descriptions, schemas and the errors abilities return are read by AI agents,
 * and the website's tools reference and checks are built from them, so they
 * must stay English whatever the site language is. scripts/i18n-scope.php
 * lists the files that are in scope; everything else is left out of the .pot,
 * so no translation file can ever carry those strings.
 */

/** @return array<string, list<string>> function => ordered parameter names */
function i18n_scan_signatures(): array
{
    return [
        '__' => ['text', 'domain'],
        '_e' => ['text', 'domain'],
        'esc_html__' => ['text', 'domain'],
        'esc_html_e' => ['text', 'domain'],
        'esc_attr__' => ['text', 'domain'],
        'esc_attr_e' => ['text', 'domain'],
        '_x' => ['text', 'context', 'domain'],
        '_ex' => ['text', 'context', 'domain'],
        'esc_html_x' => ['text', 'context', 'domain'],
        'esc_attr_x' => ['text', 'context', 'domain'],
        '_n' => ['single', 'plural', 'number', 'domain'],
        '_nx' => ['single', 'plural', 'number', 'context', 'domain'],
        '_n_noop' => ['singular', 'plural', 'domain'],
        '_nx_noop' => ['singular', 'plural', 'context', 'domain'],
    ];
}

/**
 * Evaluate a PHP string literal token (or a `.` concatenation of them).
 *
 * @param list<array{0:int,1:string,2:int}|string> $tokens
 */
function i18n_scan_literal(array $tokens): ?string
{
    $out = '';
    $expect_string = true;
    foreach ($tokens as $t) {
        if (is_array($t) && in_array($t[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) {
            continue;
        }
        if ($expect_string) {
            if (!is_array($t) || $t[0] !== T_CONSTANT_ENCAPSED_STRING) {
                return null;
            }
            $raw = $t[1];
            if ($raw[0] === "'") {
                $out .= str_replace(["\\\\", "\\'"], ["\\", "'"], substr($raw, 1, -1));
            } else {
                // Double-quoted without interpolation (T_CONSTANT_ENCAPSED_STRING guarantees that).
                $out .= stripcslashes(str_replace('\\$', '$', substr($raw, 1, -1)));
            }
            $expect_string = false;
            continue;
        }
        if ($t !== '.') {
            return null;
        }
        $expect_string = true;
    }
    return $expect_string ? null : $out;
}

/**
 * Every translation call in one PHP file.
 *
 * @return list<array{fn:string,line:int,text:?string,plural:?string,context:?string,domain:?string}>
 */
function i18n_scan_php_file(string $path): array
{
    $code = (string) file_get_contents($path);
    $tokens = token_get_all($code);
    $sigs = i18n_scan_signatures();
    $found = [];
    $n = count($tokens);
    for ($i = 0; $i < $n; $i++) {
        $t = $tokens[$i];
        if (!is_array($t) || $t[0] !== T_STRING || !isset($sigs[$t[1]])) {
            continue;
        }
        // Skip method calls and declarations: ->__(, ::__(, function __(.
        $p = $i - 1;
        while ($p >= 0 && is_array($tokens[$p]) && $tokens[$p][0] === T_WHITESPACE) {
            $p--;
        }
        if ($p >= 0 && is_array($tokens[$p]) && in_array($tokens[$p][0], [T_OBJECT_OPERATOR, T_DOUBLE_COLON, T_FUNCTION, T_NULLSAFE_OBJECT_OPERATOR], true)) {
            continue;
        }
        $j = $i + 1;
        while ($j < $n && is_array($tokens[$j]) && $tokens[$j][0] === T_WHITESPACE) {
            $j++;
        }
        if ($j >= $n || $tokens[$j] !== '(') {
            continue;
        }
        // Collect top-level arguments.
        $args = [];
        $cur = [];
        $depth = 0;
        for ($k = $j + 1; $k < $n; $k++) {
            $tk = $tokens[$k];
            if (in_array($tk, ['(', '[', '{'], true) || (is_array($tk) && in_array($tk[0], [T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES], true))) {
                $depth++;
            } elseif (in_array($tk, [')', ']', '}'], true)) {
                if ($depth === 0) {
                    break;
                }
                $depth--;
            } elseif ($tk === ',' && $depth === 0) {
                $args[] = $cur;
                $cur = [];
                continue;
            }
            $cur[] = $tk;
        }
        if ($cur !== []) {
            $args[] = $cur;
        }
        $names = $sigs[$t[1]];
        $vals = [];
        foreach ($args as $pos => $arg) {
            $name = $names[$pos] ?? null;
            // Named argument: T_STRING ':' value.
            $clean = array_values(array_filter($arg, static fn($x) => !(is_array($x) && $x[0] === T_WHITESPACE)));
            if (count($clean) >= 2 && is_array($clean[0]) && $clean[0][0] === T_STRING && $clean[1] === ':') {
                $name = $clean[0][1];
                $arg = array_slice($clean, 2);
            }
            if ($name !== null) {
                $vals[$name] = i18n_scan_literal($arg);
            }
        }
        $found[] = [
            'fn' => $t[1],
            'line' => (int) $t[2],
            'text' => $vals['text'] ?? $vals['single'] ?? $vals['singular'] ?? null,
            'plural' => $vals['plural'] ?? null,
            'context' => $vals['context'] ?? null,
            'domain' => $vals['domain'] ?? null,
        ];
    }
    return $found;
}

/**
 * Translation calls in an admin script that uses wp.i18n. Matches
 * `__( 'text', 'domain' )`, `_x( 'text', 'ctx', 'domain' )` and
 * `_n( 'one', 'many', n, 'domain' )` with single or double quoted literals,
 * in source form or as webpack writes them in a built bundle:
 * `(0,o.__)("text","domain")`, `(0,o._x)(...)`, `(0,o._n)(...)`.
 *
 * @return list<array{fn:string,line:int,text:?string,plural:?string,context:?string,domain:?string}>
 */
function i18n_scan_js_file(string $path): array
{
    $code = (string) file_get_contents($path);
    $str = "(?:'((?:[^'\\\\]|\\\\.)*)'|\"((?:[^\"\\\\]|\\\\.)*)\")";
    $found = [];
    $unq = static function (array $m, int $a): string {
        $v = ($m[$a][0] ?? '') !== '' || ($m[$a + 1][0] ?? '') === '' ? ($m[$a][0] ?? '') : $m[$a + 1][0];
        return stripcslashes($v);
    };
    $line = static fn(int $off): int => substr_count($code, "\n", 0, $off) + 1;
    // A bare call `__(` (not a method, not part of a longer name), or the form
    // webpack emits for a function imported from @wordpress/i18n in a built
    // bundle: `(0,o.__)(`. The module alias is any identifier.
    $callee = static fn(string $fn): string => '(?:(?<![\w.$])' . $fn . '|\(0,\s*[A-Za-z_$][\w$]*\.' . $fn . '\))\(';
    if (preg_match_all('/' . $callee('__') . '\s*' . $str . '\s*,\s*' . $str . '\s*\)/', $code, $ms, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
        foreach ($ms as $m) {
            $found[] = ['fn' => '__', 'line' => $line($m[0][1]), 'text' => $unq($m, 1), 'plural' => null, 'context' => null, 'domain' => $unq($m, 3)];
        }
    }
    if (preg_match_all('/' . $callee('_x') . '\s*' . $str . '\s*,\s*' . $str . '\s*,\s*' . $str . '\s*\)/', $code, $ms, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
        foreach ($ms as $m) {
            $found[] = ['fn' => '_x', 'line' => $line($m[0][1]), 'text' => $unq($m, 1), 'plural' => null, 'context' => $unq($m, 3), 'domain' => $unq($m, 5)];
        }
    }
    if (preg_match_all('/' . $callee('_n') . '\s*' . $str . '\s*,\s*' . $str . '\s*,[^,()]+(?:\([^()]*\))?[^,()]*,\s*' . $str . '\s*\)/', $code, $ms, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
        foreach ($ms as $m) {
            $found[] = ['fn' => '_n', 'line' => $line($m[0][1]), 'text' => $unq($m, 1), 'plural' => $unq($m, 3), 'context' => null, 'domain' => $unq($m, 5)];
        }
    }
    // A call the patterns above could not read (a variable, a template literal)
    // is reported so it does not drop out of the .pot unnoticed.
    if (preg_match_all('/' . $callee('(?:__|_x|_n)') . '\s*[^\'"\s)]/', $code, $bad, PREG_OFFSET_CAPTURE)) {
        foreach ($bad[0] as $b) {
            $found[] = ['fn' => 'unreadable', 'line' => $line($b[1]), 'text' => null, 'plural' => null, 'context' => null, 'domain' => null];
        }
    }
    return $found;
}

/**
 * Files in scope, relative to the plugin root, from scripts/i18n-scope.php.
 *
 * @return list<string>
 */
function i18n_scan_scope_files(string $root): array
{
    /** @var array{include:list<string>,exclude:list<string>,force?:list<string>} $scope */
    $scope = require $root . '/scripts/i18n-scope.php';
    $files = [];
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));
    foreach ($it as $f) {
        /** @var SplFileInfo $f */
        $rel = str_replace('\\', '/', substr($f->getPathname(), strlen($root) + 1));
        if (!preg_match('/\.(php|js)$/', $rel)) {
            continue;
        }
        if (preg_match('#(^|/)(vendor|node_modules|build|tests|freemius|languages)/#', $rel)) {
            continue;
        }
        $in = i18n_scan_matches($rel, $scope['include']) && !i18n_scan_matches($rel, $scope['exclude']);
        if (!$in && !i18n_scan_matches($rel, $scope['force'] ?? [])) {
            continue;
        }
        $files[] = $rel;
    }
    sort($files);
    return $files;
}

/** @param list<string> $globs */
function i18n_scan_matches(string $rel, array $globs): bool
{
    foreach ($globs as $g) {
        // `**` crosses folders, `*` does not.
        $re = '#^' . str_replace(['\*\*/', '\*\*', '\*'], ['(?:.*/)?', '.*', '[^/]*'], preg_quote($g, '#')) . '$#';
        if (preg_match($re, $rel)) {
            return true;
        }
    }
    return false;
}

/**
 * Read msgctxt/msgid pairs from a .pot or .po file.
 *
 * @return array<string, array{msgid:string,plural:?string,context:?string,msgstr:list<string>}>
 */
function i18n_scan_read_po(string $path): array
{
    return i18n_scan_parse_po((string) file_get_contents($path));
}

/** The same, from text already read. */
function i18n_scan_parse_po(string $text): array
{
    $entries = [];
    $cur = null;
    $field = null;
    $flush = static function () use (&$cur, &$entries): void {
        if ($cur !== null && $cur['msgid'] !== '') {
            $entries[($cur['context'] ?? '') . "\x04" . $cur['msgid']] = $cur;
        }
    };
    foreach (preg_split('/\r?\n/', $text) ?: [] as $line) {
        if ($line === '' || $line[0] === '#') {
            if ($line === '' && $cur !== null) {
                $flush();
                $cur = null;
            }
            continue;
        }
        if (preg_match('/^(msgctxt|msgid|msgid_plural|msgstr(?:\[(\d+)\])?)\s+"(.*)"$/', $line, $m)) {
            if ($m[1] === 'msgctxt' || ($m[1] === 'msgid' && ($cur === null || $field !== 'msgctxt'))) {
                $flush();
                $cur = ['msgid' => '', 'plural' => null, 'context' => null, 'msgstr' => []];
            }
            $val = stripcslashes($m[3]);
            $field = $m[1];
            if ($m[1] === 'msgctxt') {
                $cur['context'] = $val;
            } elseif ($m[1] === 'msgid') {
                $cur['msgid'] = $val;
            } elseif ($m[1] === 'msgid_plural') {
                $cur['plural'] = $val;
            } else {
                $idx = isset($m[2]) && $m[2] !== '' ? (int) $m[2] : 0;
                $cur['msgstr'][$idx] = $val;
                $field = 'msgstr:' . $idx;
            }
            continue;
        }
        if (preg_match('/^"(.*)"$/', $line, $m) && $cur !== null) {
            $val = stripcslashes($m[1]);
            if ($field === 'msgctxt') {
                $cur['context'] .= $val;
            } elseif ($field === 'msgid') {
                $cur['msgid'] .= $val;
            } elseif ($field === 'msgid_plural') {
                $cur['plural'] .= $val;
            } elseif (is_string($field) && str_starts_with($field, 'msgstr:')) {
                $cur['msgstr'][(int) substr($field, 7)] .= $val;
            }
        }
    }
    $flush();
    return $entries;
}
