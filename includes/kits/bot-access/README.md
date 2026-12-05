# bot-access kit

Which search and AI crawlers may read the site, which actually visit, and a crawler policy the
site owner sets, appended to WordPress's virtual robots.txt.

| Ability | Kind | What it does |
|---|---|---|
| `wppilot/bot-access-report` | read | robots.txt verdict per known crawler (allowed, blocked, partial), Settings > Reading visibility, Cloudflare managed robots.txt, ai.txt, crawler hits from readable access logs. `include_logs` (true). |
| `wppilot/bot-access-configure` | write, destructive | Allow or block the `search`, `ai_search` and `ai_training` groups and add Disallow paths for every crawler. `dry_run` returns the robots.txt that would be served; a real call needs `confirm`. Undoable (`kits/bot-access`). |

## robots.txt

Read as crawlers receive it: a loopback HTTP request to `/robots.txt` first, so a Cloudflare or
cache-layer rewrite is what gets judged; the file in the WordPress root when the request fails;
WordPress's virtual robots.txt (with the `robots_txt` filter applied) when there is no file.
Groups and rules follow RFC 9309: groups naming the crawler's token are merged, else `*` applies,
and the home page `/` is decided by the longest matching rule with Allow winning a tie.

## Access logs

Only fixed, common host locations are tried (cPanel `../logs`, aaPanel `/www/wwwlogs/<host>.log`,
nginx, Apache, OpenLiteSpeed), plus paths added with the `wppilot_kit_bot_access_log_paths`
filter. At most three logs, the last 2 MiB of each. Only the crawler's name, hit count and newest
timestamp leave the scan; addresses, paths and user-agent strings are never returned. A path
outside `open_basedir` counts as unreadable.

## Crawler policy

Stored in `wppilot_kit_bot_access_policy` (not autoloaded): `groups` (each `allow` or `block`) and
`disallow` (up to 50 paths, each starting with `/`, at most 200 characters, no whitespace or `#`;
a path matching `/` is refused). It is appended by a `robots_txt` filter at priority 99, after core
and SEO plugins:

```
# Crawler policy set by the site owner
User-agent: GPTBot
User-agent: ClaudeBot
...
Disallow: /

User-agent: *
Disallow: /private/
```

Blocked groups name every token of the group in one group; extra paths are a second `*` group,
which RFC 9309 merges with WordPress's own. An allowed group writes nothing, so a crawler blocked
by another rule stays blocked (reported in `warnings`). `ai_user` crawlers (assistant fetches)
belong to `ai_search`.

A write is refused with `kit_bot_access_not_effective` (409) when crawlers would never read the
rules: a physical `robots.txt` in the WordPress or home directory, Cloudflare's managed
robots.txt seen in the loopback response, or a home URL below the domain root. A dry run reports
the same `blockers` with `effective: false`. After saving, the filter output is re-read and
`verified` says whether the block is in it.

## Not covered

Cloudflare's bot settings (no API connection here), and enforcement: robots.txt is advisory.
