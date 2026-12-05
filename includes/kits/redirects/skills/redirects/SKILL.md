---
name: redirects
description: Create, check and remove this site's own redirects (301, 302, 307, 308, 410, 451, including regex rules), and turn the 404 log into redirect suggestions. Activate when the user moves or renames pages, asks to redirect an old URL, fix broken links or 404s, retire a page as gone, or asks why a URL lands somewhere unexpected. Not for redirects stored in Redirection, Rank Math, Yoast or other SEO plugins.
---

# Redirects

The site keeps its own redirect list (up to 500). Each redirect has a source path, a match
(`exact`; `prefix` for the path and everything under it; `regex` for a pattern), a target and a
type: 301 moved permanently, 302 temporary, 307 and 308 (temporary and permanent, keeping the
request method, for forms and APIs), 410 gone, 451 unavailable for legal reasons. 410 and 451
take no target.

- `wppilot/redirect-list`: what exists, with hit counts and `origin` (`manual` or `auto`).
- `wppilot/redirect-test`: where a path ends up, hop by hop. Simulated, not a real request.
- `wppilot/redirect-suggest`: most-hit 404s with a likely published page for each.
- `wppilot/redirect-create`: add one. Recorded in the change log; undo removes it.
- `wppilot/redirect-delete`: remove up to 50 by id. Destructive: confirm, and run `dry_run` first.
- `wppilot/redirect-import`: add many from CSV (`source,target[,type[,match]]`, a header row is
  optional). Run `dry_run: true` first.
- `wppilot/redirect-export`: every redirect as CSV, with hit counts.

## Importing a CSV

1. `wppilot/redirect-import` with `csv` and `dry_run: true`. Each row of `report` has a `status`:
   `create`, `unchanged` (already exists), or a problem: `invalid`, `conflict` (the source already
   redirects elsewhere; it is never overwritten), `duplicate_in_file`, `loop`, `chain` (more than
   3 hops) or `full` (past 500 redirects). `chains` lists allowed routes that still take more than
   one hop; suggest pointing those straight at the final page.
2. Show the person the counts and every problem row.
3. Import with the same `csv`. With problems it writes nothing unless `skip_invalid: true`, which
   imports only the `create` rows. Each created redirect is in the change log with its own undo.

## Regex redirects

Use `match: "regex"` only when one rule must cover many URLs that a prefix cannot, for example
`^/product/(\d+)$` to `/shop/$1`. Prefer exact or prefix rules: they are checked first, and a
regex is only tried when none of them matches, in the order the regex rules were created.

- The source is a pattern without delimiters, starting with `^/`, at most 200 characters, matched
  ignoring case against the path without its query string or trailing slash.
- `$1` to `$9` in the target are the captured groups.
- At most 50 regex redirects. A pattern that does not compile, could backtrack excessively,
  matches everything or matches a WordPress endpoint is refused with the reason.
- Test it: `wppilot/redirect-test` on two or three real paths it should and should not catch,
  before and after creating it.

## Automatic redirects

When a published post or page changes its URL (slug, parent, or a parent's slug), a 301 from the
old URL is created with `origin: auto`, for the page and up to 50 published children. Moving a
page back removes the redirect that would now loop, and earlier automatic redirects to the old
URL are pointed straight at the new one. A redirect a person made is never changed.
`redirect-list` reports `auto_redirects`: `on`, `off`, or `elsewhere` when the plugin puts them in the
site's redirect plugin (Redirection, Rank Math and similar) instead.

## Working through 404s

1. `wppilot/redirect-suggest`. Each suggestion gives `source`, `target`, `post_id`, `title` and
   a `reason`: `old_slug` (the page used to have that slug, strong) or `same_slug` (a page has
   that slug now, check it is the same content).
2. Show the user the pairs you mean to create. Skip a suggestion whose page is not what the old
   URL was about; an unrelated redirect is worse for visitors and search than a 404.
3. `wppilot/redirect-create` for each, then `wppilot/redirect-test` on the source.
4. For a page removed for good, a 410 (no target) tells search engines to drop it.

## What is refused

- Sources under `/wp-admin`, `/wp-login.php`, the REST API, `xmlrpc.php` and `wp-cron.php`, and
  prefix or regex sources that would cover them (including `/`), or that match everything.
- Regex sources over 200 characters, that do not compile or backtrack too much; more than 50
  regex redirects; a `$n` the pattern has no group for, or a `$n` in a target's host.
- A source that already has a redirect: delete it first.
- Targets that are IP addresses, carry a user name or password, or are not http(s).
- Anything that would loop or pass a visitor through more than 3 redirects. Point the new
  redirect at the final page instead.

Matching ignores case, a trailing slash and the query string; the visitor's query string is
passed on to the target. Hit counts are a floor: at most one count is saved per second.
