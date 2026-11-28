# php-compat kit

PHP upgrade hints for the active plugins and theme. Read-only. Hints, not a full compatibility
test.

| Ability | Kind | What it does |
|---|---|---|
| `wppilot/php-compat-check` | read | Server PHP version, target version (next minor by default), and per active plugin and theme: Requires PHP (header, else readme.txt), whether the server meets it, readme.txt Tested up to, and token-scan hints. `target`, `component`, `scan`. |

## What the scan looks for

- Removed functions (PHP 8.0): `each`, `create_function`, `money_format`, `fgetss` and others.
- Deprecated functions: `strftime` family (8.1), `utf8_encode`/`utf8_decode` (8.2), `lcg_value`
  and some `mysqli_*` (8.4).
- `"${var}"` string interpolation (8.2).
- Dynamic properties (8.2): `$this->x = ...` in a class that does not declare `x`, has no
  `__set`, no `#[AllowDynamicProperties]` and does not extend another class.
- Implicitly nullable parameters such as `Foo $x = null` and the `E_STRICT` constant (8.4).

Hints at or below the server's version are `applies: now`; up to the target are `next`. A
function the same file defines (a polyfill) is not reported.

## Limits

At most 400 PHP files per component, files up to 512 KB, 16 MB in total and 15 seconds per
request. It reads tokens, not types, so it cannot follow inheritance or dynamic calls, and code
behind a version check is still listed.
