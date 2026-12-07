<?php

// SPDX-FileCopyrightText: 2026 GoBuildWP <dev@gobuildwp.com>
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

/**
 * Release gate for the translation files. Needs only PHP, no WP-CLI.
 *
 * Fails when:
 *  - a translatable string in a file in scope is missing from languages/<domain>.pot
 *    (someone added or changed text and did not run `./scripts/i18n.sh pot`);
 *  - a file in scope registers an ability, which would put ability labels and
 *    descriptions, read by AI agents, into the translation files;
 *  - a .po translation drops, adds or renumbers a printf placeholder, or changes
 *    the HTML tags. A missing %s is a fatal ArgumentCountError in PHP 8 the first
 *    time the screen renders in that language, so it cannot wait for a reviewer;
 *  - a .po names a plural form count that does not match its Plural-Forms header.
 *
 *  - with --compiled: a .po has no .l10n.php/.mo beside it, or its .l10n.php holds
 *    a different number of translations (compiled before the last edit).
 *
 * Usage: php scripts/check-pot.php [--po-only] [--compiled]
 */

require __DIR__ . '/lib/i18n-scan.php';

$root = dirname(__DIR__);
$po_only = in_array('--po-only', $argv, true);
$compiled = in_array('--compiled', $argv, true);
$main = null;
foreach (glob($root . '/*.php') ?: [] as $file) {
    if (preg_match('/^ \* Plugin Name:/m', (string) file_get_contents($file))) {
        $main = $file;
        break;
    }
}
if ($main === null || !preg_match('/^ \* Text Domain:\s*(\S+)/m', (string) file_get_contents($main), $m)) {
    fwrite(STDERR, "No plugin header with a Text Domain found in $root\n");
    exit(1);
}
$domain = $m[1];
$failures = [];

if (!preg_match('/^ \* Domain Path:\s*\/languages\s*$/m', (string) file_get_contents($main))) {
    $failures[] = basename($main) . ': the header has no `Domain Path: /languages`.';
}

$pot_path = "$root/languages/$domain.pot";
if (!is_file($pot_path)) {
    $failures[] = "languages/$domain.pot is missing. Run ./scripts/i18n.sh pot.";
    $pot = [];
} else {
    $pot = i18n_scan_read_po($pot_path);
}

if (!$po_only) {
    $missing = [];
    $ability_files = [];
    $strings = 0;
    foreach (i18n_scan_scope_files($root) as $rel) {
        $path = "$root/$rel";
        if (str_ends_with($rel, '.php') && preg_match('/\bwp_register_ability\s*\(/', (string) file_get_contents($path))) {
            $ability_files[] = $rel;
        }
        $calls = str_ends_with($rel, '.php') ? i18n_scan_php_file($path) : i18n_scan_js_file($path);
        foreach ($calls as $call) {
            if ($call['fn'] === 'unreadable') {
                $failures[] = "$rel:{$call['line']}: a wp.i18n call whose text is not a plain string literal cannot be extracted.";
                continue;
            }
            if ($call['domain'] !== $domain || $call['text'] === null || $call['text'] === '') {
                continue;
            }
            $strings++;
            $key = ($call['context'] ?? '') . "\x04" . $call['text'];
            if (!isset($pot[$key])) {
                $missing[$key] = "$rel:{$call['line']}: " . json_encode($call['text'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            }
        }
    }
    foreach ($ability_files as $rel) {
        $failures[] = "$rel registers an ability but is in translation scope; exclude it in scripts/i18n-scope.php (agents must read ability text in English).";
    }
    if ($missing !== []) {
        $failures[] = count($missing) . " string(s) in scope are not in languages/$domain.pot. Run ./scripts/i18n.sh pot and commit it:\n    "
            . implode("\n    ", array_slice(array_values($missing), 0, 25))
            . (count($missing) > 25 ? "\n    ..." : '');
    }
    echo "  $strings translatable call(s) in scope, " . count($pot) . " entries in the .pot\n";
}

/**
 * Which kinds of file reference each entry of a .po: key => ['php' => bool, 'js' => bool].
 * An entry without references counts as PHP.
 *
 * @return array<string, array{php: bool, js: bool}>
 */
function po_reference_kinds(string $path): array
{
    $out = [];
    $text = str_replace("\r\n", "\n", (string) file_get_contents($path));
    foreach (preg_split("/\n{2,}/", $text) ?: [] as $chunk) {
        if (!preg_match('/^msgid "(.*)"$/m', $chunk)) {
            continue;
        }
        $refs = preg_match_all('/^#: (.+)$/m', $chunk, $m) ? preg_split('/\s+/', trim(implode(' ', $m[1]))) : [];
        $php = $refs === [];
        $js = false;
        foreach ($refs ?: [] as $ref) {
            if (preg_match('/\.(?:m?js|jsx|tsx?)(?::\d+)?$/', $ref)) {
                $js = true;
            } else {
                $php = true;
            }
        }
        $tmp = tempnam(sys_get_temp_dir(), 'po');
        file_put_contents($tmp, $chunk . "\n\n");
        foreach (array_keys(i18n_scan_read_po($tmp)) as $key) {
            $out[$key] = ['php' => $php, 'js' => $js];
        }
        unlink($tmp);
    }
    return $out;
}

$placeholders = static function (string $s): array {
    preg_match_all('/%(?:(\d+)\$)?[-+0#]*\d*(?:\.\d+)?([bcdeEfFgGosuxX])/', str_replace('%%', '', $s), $mm, PREG_SET_ORDER);
    $out = [];
    $n = 0;
    foreach ($mm as $p) {
        $pos = $p[1] !== '' ? (int) $p[1] : ++$n;
        $out[] = $pos . ':' . $p[2];
    }
    sort($out);
    return array_values(array_unique($out));
};
$tags = static function (string $s): array {
    preg_match_all('/<\/?([a-zA-Z][a-zA-Z0-9]*)\b/', $s, $mm);
    $t = $mm[0];
    sort($t);
    return $t;
};

foreach (glob("$root/languages/*.po") ?: [] as $po_path) {
    $name = basename($po_path);
    $head = (string) file_get_contents($po_path, false, null, 0, 4000);
    $nplurals = preg_match('/nplurals\s*=\s*(\d+)/', $head, $pm) ? (int) $pm[1] : 2;
    $entries = i18n_scan_read_po($po_path);
    $translated = 0;
    foreach ($entries as $key => $e) {
        $strs = array_filter($e['msgstr'], static fn($v) => $v !== '');
        if ($strs === []) {
            continue;
        }
        $translated++;
        $label = "$name: " . json_encode($e['msgid'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($e['plural'] !== null && count($e['msgstr']) !== $nplurals) {
            $failures[] = "$label has " . count($e['msgstr']) . " plural form(s), the header says $nplurals.";
        }
        foreach ($e['msgstr'] as $i => $str) {
            if ($str === '') {
                continue;
            }
            // A plural translation may drop the number in the singular form (common in
            // Japanese and for "one"), so compare plurals against the plural source.
            $src = ($e['plural'] !== null && $i > 0) ? $e['plural'] : $e['msgid'];
            $want = $placeholders($src);
            $got = $placeholders($str);
            $one_form = $e['plural'] !== null && $nplurals === 1;
            if ($want !== $got && !($e['plural'] !== null && $i === 0 && array_diff($got, $want) === [])
                && !($one_form && $got === $placeholders($e['plural']))) {
                $failures[] = "$label: placeholders " . json_encode($want) . ' became ' . json_encode($got) . " in form $i.";
            }
            if ($tags($src) !== $tags($str)) {
                $failures[] = "$label: HTML tags changed in form $i.";
            }
        }
        if (!$po_only && $pot !== [] && !isset($pot[$key])) {
            echo "  note: $label is no longer in the .pot\n";
        }
    }
    if ($compiled) {
        $base = substr($po_path, 0, -3);
        // make-mo and make-php leave out strings only JavaScript uses: those ship in
        // the per-script <domain>-<locale>-<md5>.json files that make-json writes.
        $where = po_reference_kinds($po_path);
        $php_side = 0;
        $js_side = [];
        foreach ($entries as $key => $e) {
            if (array_filter($e['msgstr'], static fn($v) => $v !== '') === []) {
                continue;
            }
            $kinds = $where[$key] ?? ['php' => true, 'js' => false];
            if ($kinds['php']) {
                $php_side++;
            }
            if ($kinds['js']) {
                $js_side[$key] = true;
            }
        }
        if (!is_file("$base.mo") || !is_file("$base.l10n.php")) {
            $failures[] = "$name is not compiled (no .mo or .l10n.php). Run ./scripts/i18n.sh compile.";
        } else {
            $php = include "$base.l10n.php";
            $count = is_array($php) && is_array($php['messages'] ?? null) ? count($php['messages']) : -1;
            if ($count !== $php_side) {
                $failures[] = "$name has $php_side translations used from PHP but " . basename("$base.l10n.php") . " has $count. Run ./scripts/i18n.sh compile.";
            }
        }
        $in_json = [];
        foreach (glob($base . '-*.json') ?: [] as $json_path) {
            $data = json_decode((string) file_get_contents($json_path), true);
            foreach (array_keys($data['locale_data']['messages'] ?? []) as $k) {
                if ($k !== '') {
                    $in_json[str_contains((string) $k, "\x04") ? (string) $k : "\x04" . $k] = true;
                }
            }
        }
        $lost = array_diff_key($js_side, $in_json);
        if ($lost !== []) {
            $failures[] = "$name: " . count($lost) . ' translation(s) used from JavaScript are in no ' . basename($base) . '-*.json file. Run ./scripts/i18n.sh compile.';
        }
    }
    echo sprintf("  %s: %d of %d .pot entries translated\n", $name, $translated, count($pot));
}

if ($failures !== []) {
    fwrite(STDERR, "Translation check failed:\n  - " . implode("\n  - ", $failures) . "\n");
    exit(1);
}
echo "Translation check passed.\n";
