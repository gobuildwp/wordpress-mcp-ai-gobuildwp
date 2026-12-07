<?php

// SPDX-FileCopyrightText: 2026 GoBuildWP <dev@gobuildwp.com>
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

/**
 * Keep languages/<domain>-<locale>.po in step with the .pot, and move
 * translations in and out as JSON for translating in batches.
 *
 *   php scripts/i18n-po.php merge  <locale|all>          rebuild each .po from the .pot, keeping translations
 *   php scripts/i18n-po.php export <locale> <dir> [size] untranslated entries as <dir>/<locale>-NN.json
 *   php scripts/i18n-po.php import <locale> <file.json>...
 *   php scripts/i18n-po.php stats
 *
 * A .po is always rewritten from the .pot, so its references (#: file:line),
 * which `wp i18n make-json` uses to sort JS strings into per-script files,
 * always match the current code. A translation whose msgid left the .pot is
 * dropped. JSON items are {"key": ..., "msgid": ..., "plural"?: ..., "context"?: ...,
 * "note"?: ..., "msgstr": "..." | ["one", "other"]}.
 */

require __DIR__ . '/lib/i18n-scan.php';

const LOCALES = [
    'es_ES' => ['Spanish (Spain)', 'nplurals=2; plural=(n != 1);'],
    'de_DE' => ['German', 'nplurals=2; plural=(n != 1);'],
    'fr_FR' => ['French (France)', 'nplurals=2; plural=(n > 1);'],
    'ja' => ['Japanese', 'nplurals=1; plural=0;'],
    'pt_BR' => ['Portuguese (Brazil)', 'nplurals=2; plural=(n > 1);'],
    'it_IT' => ['Italian', 'nplurals=2; plural=(n != 1);'],
];

$root = dirname(__DIR__);
$main = null;
foreach (glob($root . '/*.php') ?: [] as $file) {
    if (preg_match('/^ \* Plugin Name:/m', (string) file_get_contents($file))) {
        $main = $file;
    }
}
preg_match('/^ \* Text Domain:\s*(\S+)/m', (string) file_get_contents((string) $main), $m);
$domain = $m[1];
preg_match('/^ \* Plugin Name:\s*(.+)$/m', (string) file_get_contents((string) $main), $m);
$name = trim($m[1]);
$pot_path = "$root/languages/$domain.pot";

/**
 * The .pot as blocks: comments + key, in file order.
 *
 * @return list<array{key:string,comments:list<string>,msgid:string,plural:?string,context:?string}>
 */
function pot_blocks(string $path): array
{
    $text = str_replace("\r\n", "\n", (string) file_get_contents($path));
    $blocks = [];
    foreach (preg_split("/\n{2,}/", trim($text)) ?: [] as $chunk) {
        $tmp = tempnam(sys_get_temp_dir(), 'pot');
        file_put_contents($tmp, $chunk . "\n\n");
        $entries = i18n_scan_read_po($tmp);
        unlink($tmp);
        if ($entries === []) {
            continue; // header
        }
        $e = reset($entries);
        $comments = array_values(array_filter(explode("\n", $chunk), static fn($l) => $l !== '' && $l[0] === '#'));
        $blocks[] = ['key' => (string) key($entries), 'comments' => $comments, 'msgid' => $e['msgid'], 'plural' => $e['plural'], 'context' => $e['context']];
    }
    return $blocks;
}

function po_quote(string $s): string
{
    $esc = addcslashes($s, "\\\"\t");
    $esc = str_replace("\n", '\\n', $esc);
    if (!str_contains($s, "\n") || $s === "\n") {
        return '"' . $esc . '"';
    }
    // Multi-line: break after each \n like gettext tools do.
    $parts = preg_split('/(?<=\\\\n)/', $esc) ?: [$esc];
    return "\"\"\n" . implode("\n", array_map(static fn($p) => '"' . $p . '"', array_filter($parts, static fn($p) => $p !== '')));
}

function po_path(string $root, string $domain, string $locale): string
{
    return "$root/languages/$domain-$locale.po";
}

/** @param array<string, list<string>> $translations key => msgstr forms */
function write_po(string $path, string $locale, string $name, string $domain, array $blocks, array $translations): void
{
    [$lang_name, $plural_forms] = LOCALES[$locale];
    $out = "# $lang_name translation of $name.\n# Copyright (C) GoBuildWP. This file is distributed under the GPL-2.0-or-later.\n"
        . "msgid \"\"\nmsgstr \"\"\n"
        . "\"Project-Id-Version: $name\\n\"\n"
        . "\"Language: $locale\\n\"\n"
        . "\"MIME-Version: 1.0\\n\"\n"
        . "\"Content-Type: text/plain; charset=UTF-8\\n\"\n"
        . "\"Content-Transfer-Encoding: 8bit\\n\"\n"
        . "\"Plural-Forms: $plural_forms\\n\"\n"
        . "\"X-Domain: $domain\\n\"\n";
    $nplurals = (int) preg_replace('/\D.*/', '', substr($plural_forms, 9));
    foreach ($blocks as $b) {
        $out .= "\n" . implode("\n", $b['comments']) . "\n";
        if ($b['context'] !== null) {
            $out .= 'msgctxt ' . po_quote($b['context']) . "\n";
        }
        $out .= 'msgid ' . po_quote($b['msgid']) . "\n";
        $forms = $translations[$b['key']] ?? [];
        if ($b['plural'] !== null) {
            $out .= 'msgid_plural ' . po_quote($b['plural']) . "\n";
            for ($i = 0; $i < $nplurals; $i++) {
                $out .= "msgstr[$i] " . po_quote($forms[$i] ?? '') . "\n";
            }
        } else {
            $out .= 'msgstr ' . po_quote($forms[0] ?? '') . "\n";
        }
    }
    file_put_contents($path, $out);
}

/** @return array<string, list<string>> */
function read_translations(string $path): array
{
    if (!is_file($path)) {
        return [];
    }
    $out = [];
    foreach (i18n_scan_read_po($path) as $key => $e) {
        if (array_filter($e['msgstr'], static fn($v) => $v !== '') !== []) {
            ksort($e['msgstr']);
            $out[$key] = array_values($e['msgstr']);
        }
    }
    return $out;
}

$cmd = $argv[1] ?? '';
$blocks = is_file($pot_path) ? pot_blocks($pot_path) : [];
if ($blocks === [] && $cmd !== '') {
    fwrite(STDERR, "languages/$domain.pot is missing or empty\n");
    exit(1);
}

switch ($cmd) {
    case 'merge':
        $locales = ($argv[2] ?? 'all') === 'all' ? array_keys(LOCALES) : [$argv[2]];
        foreach ($locales as $locale) {
            $path = po_path($root, $domain, $locale);
            if (!is_file($path) && ($argv[2] ?? 'all') === 'all') {
                continue;
            }
            write_po($path, $locale, $name, $domain, $blocks, read_translations($path));
            echo "merged " . basename($path) . "\n";
        }
        break;

    case 'export':
        [$locale, $dir] = [$argv[2], $argv[3]];
        $size = (int) ($argv[4] ?? 200);
        $have = read_translations(po_path($root, $domain, $locale));
        $todo = [];
        foreach ($blocks as $b) {
            if (isset($have[$b['key']])) {
                continue;
            }
            $item = ['key' => $b['key'], 'msgid' => $b['msgid']];
            if ($b['plural'] !== null) {
                $item['plural'] = $b['plural'];
            }
            if ($b['context'] !== null) {
                $item['context'] = $b['context'];
            }
            $notes = [];
            $refs = [];
            foreach ($b['comments'] as $c) {
                if (str_starts_with($c, '#. ')) {
                    $notes[] = substr($c, 3);
                } elseif (str_starts_with($c, '#: ')) {
                    $refs[] = substr($c, 3);
                }
            }
            if ($notes !== []) {
                $item['note'] = implode(' ', $notes);
            }
            $item['where'] = implode(' ', array_slice(preg_split('/\s+/', implode(' ', $refs)) ?: [], 0, 2));
            $item['msgstr'] = $b['plural'] !== null ? [] : '';
            $todo[] = $item;
        }
        @mkdir($dir, 0777, true);
        foreach (array_chunk($todo, max(1, $size)) as $i => $chunk) {
            $file = sprintf('%s/%s-%s-%02d.json', $dir, $domain, $locale, $i + 1);
            file_put_contents($file, json_encode($chunk, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n");
            echo "$file (" . count($chunk) . ")\n";
        }
        echo count($todo) . " untranslated\n";
        break;

    case 'import':
        $locale = $argv[2];
        $path = po_path($root, $domain, $locale);
        $have = read_translations($path);
        $known = [];
        foreach ($blocks as $b) {
            $known[$b['key']] = $b;
        }
        $added = 0;
        $skipped = 0;
        foreach (array_slice($argv, 3) as $file) {
            $items = json_decode((string) file_get_contents($file), true);
            if (!is_array($items)) {
                fwrite(STDERR, "$file: not a JSON array\n");
                exit(1);
            }
            foreach ($items as $item) {
                $key = is_array($item) && isset($item['key']) ? (string) $item['key'] : (isset($item['msgid']) ? (($item['context'] ?? '') . "\x04" . $item['msgid']) : '');
                $str = $item['msgstr'] ?? null;
                if (!isset($known[$key]) || $str === null || $str === '' || $str === []) {
                    $skipped++;
                    continue;
                }
                $have[$key] = is_array($str) ? array_values(array_map('strval', $str)) : [(string) $str];
                $added++;
            }
        }
        write_po($path, $locale, $name, $domain, $blocks, $have);
        echo basename($path) . ": imported $added, skipped $skipped, now " . count($have) . ' of ' . count($blocks) . "\n";
        break;

    case 'stats':
        foreach (array_keys(LOCALES) as $locale) {
            $path = po_path($root, $domain, $locale);
            if (is_file($path)) {
                echo "$locale: " . count(read_translations($path)) . ' of ' . count($blocks) . "\n";
            }
        }
        break;

    default:
        fwrite(STDERR, "usage: php scripts/i18n-po.php merge|export|import|stats ...\n");
        exit(2);
}
