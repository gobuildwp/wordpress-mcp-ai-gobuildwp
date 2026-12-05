# redirects

The site's own redirects: 301, 302, 307, 308, 410 and 451, matched exactly, by prefix or by a
regular expression, with hit counts, a 301 whenever a published URL changes, and suggestions from
the not-found-log kit's 404 log.

## Storage

Rules live in the autoloaded option `wppilot_kit_redirects` (id => rule, at most 500), because
every front-end request reads them. Hit counts live in the non-autoloaded option
`wppilot_kit_redirect_hits` and are written at most once per second, so they are a floor.

A rule is `{id, source, match, target, type, origin, post_id, created}`: `match` is `exact`,
`prefix` or `regex` (or a kind an extension adds), `type` is 301, 302, 307, 308, 410 or 451
(`target` is '' for 410 and 451), and `origin` is `manual` or `auto`. 307 and 308 are 302 and 301
that keep the request method; 451 (unavailable for legal reasons) is served like a 410.

## Serving

`template_redirect` at priority 0, before `redirect_canonical` and `wp_old_slug_redirect`. Exact
rules win, then the longest prefix, then regex rules in stored order, then extension kinds. Matching ignores case, a trailing slash
and the query string; the request's query string is appended to a target that has none. A prefix
rule appends the rest of the path. A 410 or 451 sets the 404 template with its status and stops
core's guessed redirects. WordPress endpoints are never redirected.

## Regex rules

`source` is a PCRE pattern, without delimiters, matched case-insensitively (`iu`) against the
decoded path: percent-decoded, repeated slashes collapsed, no trailing slash except for `/`, no
query string. The target may use `$1` to `$9`; each capture is percent-encoded per path segment,
a capture may not appear in the scheme or host of an absolute target, and a local target always
keeps a single leading slash, so a capture cannot turn it into `//host`. Limits checked on write:

- at most 50 regex rules (`kit_redirect_full`) and 200 characters per pattern; no whitespace or
  control characters; the pattern must start with `^/`;
- it must compile (the PCRE error is returned);
- it must not backtrack past the limit on two stress paths (400 `a`s; 60 `a/` segments then 150
  `a-`), each ending in `!`;
- it must not match `/` and two random probe paths (a catch-all), nor any protected endpoint
  (`/wp-admin`, `/wp-login.php`, the REST prefix, `xmlrpc.php`, `wp-cron.php`, and paths below
  them);
- a `$n` above the pattern's group count is refused.

At request time `pcre.backtrack_limit` and `pcre.recursion_limit` are lowered to 20000 (only when
higher, and only if `ini_set()` works) and restored in `finally`; paths over 1000 bytes are not
tried. Any PCRE error is no match. Loops and chains are traced from each regex rule through its
target, filled with a sample value for every capture; the import, tester and export handle regex
rules like any other (an export imports back unchanged). Two regex rules are the same source only
when written identically.

An extension that registered a `regex` kind through `wppilot_kit_redirect_match_types` is now
superseded: built-in kinds are matched first, so its matcher is no longer called for `regex`.

## Writes

Every create, delete and automatic change is one change-log row with strategy
`kits/redirect-rule`, holding the rule before and after. Undo refuses a rule that changed since,
and re-checks loops before putting a deleted rule back. Loops and chains of more than 3
redirects are refused, traced from every rule's source (a chain entering a prefix rule below its
source is not seen).

## CSV import and export

Import reads `source,target[,type[,match]]` (header optional; recognised names include `from`,
`to`, `old url`, `new url`, `status`), comma, semicolon or tab separated, UTF-8 with or without a
BOM, at most 512 KB and 500 rows. Every row is validated like `redirect-create`, against the
stored rules plus the rows before it. Row statuses: `create`, `unchanged`, `invalid`, `conflict`
(an existing redirect for the source is never overwritten), `duplicate_in_file`, `loop`, `chain`,
`full`. `chains` names every allowed multi-hop route an imported rule takes part in. A real import
with problems writes nothing unless `skip_invalid`; created rules get one change-log row each
(strategy `kits/redirect-rule`), all under the lock that guards every write.

Export writes `source,target,type,match,origin,hits,last_hit`, oldest first; `origin` filters to
`manual` or `auto`. Sources and targets always start with `/` or `http`, so no cell can be read
as a spreadsheet formula. An export imports back unchanged.

## Automatic redirects

`pre_post_update` remembers the published URLs a save may move (the post and up to 50
published children, while the database still has the old parent chain); `post_updated` at 99
creates the 301s. Off when the filter `wppilot_kit_redirects_auto` returns false, or when the
host's `auto-redirects-elsewhere` extension point is true.

## Extension points

| Hook | Purpose |
|---|---|
| `wppilot_kit_redirects_enabled` | Return false to stop serving (rules are kept). |
| `wppilot_kit_redirects_auto` | Return false to stop automatic redirects. |
| `wppilot_kit_redirect_match_types` | Add match kinds (for example `glob`) to the list `redirect-create` accepts. `exact`, `prefix` and `regex` are built in. |
| `wppilot_kit_redirect_match` | `(null, $rule, $path)`: the location a rule of an added kind sends `$path` to, or null. |

| Ability | Kind |
|---|---|
| `wppilot/redirect-list` | Read-only. |
| `wppilot/redirect-test` | Read-only. Simulated trace. |
| `wppilot/redirect-suggest` | Read-only. Needs not-found-log. |
| `wppilot/redirect-create` | Write, undoable. |
| `wppilot/redirect-delete` | Destructive, undoable, needs confirmation. |
| `wppilot/redirect-import` | Write, undoable per rule. CSV, `dry_run`, `skip_invalid`. |
| `wppilot/redirect-export` | Read-only. CSV with hit counts. |

Tests: `tests/Unit/Kits/Redirects`.
