# content-audit kit

Audits published content and reports findings with a suggested fix for each. Read-only: the
fixes are other abilities, named in each finding with whether they are available on the site.

| Ability | Kind | What it does |
|---|---|---|
| `wppilot/audit-content` | read | Starts a whole-site audit as a background job (default), or audits one post (`post_id`) or one batch (`mode: "page"`, `cursor`/`limit`) inline. |
| `wppilot/audit-content-status` | read | A job's status, progress and findings so far, worst first, paged and filterable; without `job_id`, the caller's recent audits. |
| `wppilot/suggest-internal-links` | read | For one target post, the published posts that should link to it, each with a sentence of their own text, the anchor inside it and the link HTML. |
| `wppilot/list-structured-data` | read | One page's JSON-LD as served, entity by entity, with structural problems. |
| `wppilot/find-keyword-clashes` | read | Keyword cannibalization: published posts whose SEO plugin targets the same focus keyphrase, grouped, with a next step per group. |

## Checks

- **broken_links**: links in `post_content` and Elementor's `_elementor_data`. Internal URLs are
  resolved without HTTP where WordPress can answer (`url_to_postid()` and the target's status;
  uploads URLs against the file on disk). Only what neither covers — archives, feeds, custom
  routes — gets a HEAD request to the site itself, at most `internal_http_limit` per run, with
  redirects not followed so they can be reported.
- **external_links** (opt-in): HEAD through `wp_safe_remote_head()`, falling back to a 2 KB GET
  where HEAD is refused, 5 s timeout, at most `external_limit` distinct URLs per run. 401, 403
  and 429 are reported as low severity: often a bot wall, not a dead page.
- **orphans**: published content that no other scanned published content links to, excluding the
  front page, the posts page and anything a navigation menu contains. Needs every post, so only a
  background run (or a first page that covers the site) decides it.
- **thin_content**: words in post content plus Elementor text fields, under `thin_words`
  (default 300). Block comments and shortcodes are not counted.
- **seo_meta**: missing description or title in Yoast, Rank Math, SEOPress, AIOSEO, The SEO Framework, Slim SEO or SmartCrawl post meta. Where the host offers an `seo-provider-registry` extension, the active SEO plugins are read through their own readers instead, which also covers storage the meta keys miss.
  The plugin is detected by which of their meta keys exist on the site; no plugin API is called.
  AIOSEO keeps its data in its own table and mirrors only some of it to post meta, so it can be
  under-reported. The source used is in each finding and in `stats.seo_sources`.
- **schema**: the served HTML of a sample of pages (`schema_sample`, spread over the run),
  fetched with `Runtime\Page::fetch()`. Reports invalid JSON-LD, a missing or non-schema.org
  `@context`, entities without `@type`, pages that return an HTTP error, and FAQPage/HowTo markup
  with Google's rule stated: FAQ rich results limited to authoritative government and health
  sites (August 2023), HowTo rich results no longer shown (September 2023). That markup is valid
  schema.org and is not reported as invalid.

Not seen: links a theme, a menu or a shortcode prints; content other builders keep outside
`post_content`; text in languages written without spaces is under-counted by the word count.

## Internal link suggestions

The target must exist, be published and public (no password, viewable type) and, when the server
can request itself, answer 200; a redirect or error is refused (`kit_links_target_not_served`),
a failed self-request gives `served_check: "not_checked"`. Target terms: title words (weight 3),
heading words (2) and the most frequent body words (1), with a light plural fold and stop words
removed. Each source is scored by the weighted terms its title and text share (two or more
needed). Sources already linking to the target (by permalink, `?p=` or `page_id=`) are counted,
not suggested. The anchor is the best run of up to five words that starts and ends on a target
term, taken verbatim from a sentence without a link, outside headings, code and figures.
Bounded by `max_scan` (default 200, max 1000, newest first) and `time_budget` (default 8 s,
max 20); `stopped_early` says when either cut the scan short.

## Keyword clashes

`find-keyword-clashes` reads the focus keyphrases the active SEO plugins store, without calling
any plugin API, from storage verified in each plugin's code:

| Plugin (version checked) | Where | Primary / secondary |
|---|---|---|
| Yoast SEO (28.5) | `_yoast_wpseo_focuskw`; `_yoast_wpseo_focuskeywords` (JSON, Premium related keyphrases) | focus / related |
| Rank Math (1.0.280) | `rank_math_focus_keyword`, comma separated | first / the rest |
| All in One SEO (5.0.3) | `{prefix}aioseo_posts`: `focus_keyword`, `additional_keywords`, legacy `keyphrases` | focus / additional, each falling back to `keyphrases` |
| SEOPress (10.3) | `_seopress_analysis_target_kw`, comma separated | first / the rest |
| SmartCrawl (3.16.4) | `_wds_focus-keywords`, comma separated | first / the rest |

The SEO Framework and Slim SEO have no focus keyphrase field; when active they are listed in
`plugins.unsupported` with the reason, as is any other plugin reported by the source. Phrases are
compared after entity decoding, Unicode NFKC (with intl), lower-casing, dropping apostrophes,
collapsing other punctuation to spaces and the same light English plural fold the link
suggestions use (`ovens` = `oven`, `categories` = `category`; words ending in ss, us or is are
kept). `groups` are phrases two or more posts hold as primary; `secondary_overlaps` (lower
priority) are phrases at most one post holds as primary but two or more hold at all. A post's
own primary phrase is never also counted as its secondary. Posts without a keyphrase are only
counted. Bounded by `max_scan` (default 1000, max 5000, ID order, read in batches of 200),
`time_budget` (default 8 s, max 20) and `max_groups` (default 50, max 200, shared by both lists);
at most 25 posts are listed per group. `truncated` and `stopped_by` say when a cap cut the scan.

## Background runs

`audit-content` enqueues a job on the runtime's jobs runner (`host()->jobs()`), kind
`content-audit`, registered in `bootstrap.php` on every request so a cron tick finds it. Each step
audits 20 posts after a keyset cursor and saves its state; a step that dies loses only itself. The
state keeps at most 1000 findings (the most severe, when there are more) with exact counts. Jobs
are kept 7 days after they finish.

## Host needs

- `jobs()`: the runner, which is the runtime's own `Runner` on every host.
- `id()`: the namespace fix suggestions are looked up in; a suggested ability is reported only
  when it is registered on the site.

## Safety

Every ability in this kit is read-only (`readonly: true`), so they run under every safety profile and are
never confirmation-gated. Outbound requests go only through `wp_safe_remote_*()` (private
addresses refused, redirects re-checked), and a page fetch only to this site. A job's findings are
readable by the user who started it and by administrators.

<!-- kit-export:omit -->
Fix suggestions name GoBuildWP abilities: `wppilot/search-replace-preview`/`-apply` and
`wppilot/update-post` (Free), and the redirect and SEO-meta abilities Pro ships per plugin.

## Tests

`tests/Unit/Kits/ContentAudit/` in the GoBuildWP repository (not shipped).
<!-- /kit-export:omit -->
