# indexnow kit

Tells IndexNow search engines (Bing, Yandex, Naver, Seznam and others; not Google) when a public
URL is published, changed, moved or removed. Off by default. Backed by two options; no file is
written.

| Ability | Kind | What it does |
|---|---|---|
| `gobuildwp/indexnow-status` | read-only | On or off, why nothing is sent, the key URL, the post types, the last pings. |
| `gobuildwp/indexnow-configure` | write | Switch it on or off, choose post types, make a new key. Undoable (`kits/indexnow`). |

## The key file

Switching on makes a 32-character hex key (`random_bytes`). It is answered from `parse_request`
at the home path plus `/<key>.txt` as `text/plain`, so no rewrite rule or `.htaccess` is needed
(OpenLiteSpeed and nginx hosts work the same). Before saving, the kit fetches that URL; a
definite wrong answer (not 200, or a body other than the key) refuses the change
(`kit_indexnow_key_not_served`) and restores the previous setting. A failed self-request saves
with a warning.

## When URLs are sent

| Event | URLs queued |
|---|---|
| first publish, update while published | the permalink |
| slug or parent change | the new and the old permalink |
| unpublish, trash | the old permalink |
| permanent delete of a published post | its permalink |

Hooks: `wp_after_insert_post` (priority 99, after meta is saved, so a noindex set in the same save
is seen) and `before_delete_post`. URLs are collected in memory; on `shutdown` URLs on another
host or sent in the last 600 seconds are dropped and the rest are scheduled as one WP-Cron event
(`gobuildwp_kit_indexnow_send`) per 500 URLs. The event makes one `wp_safe_remote_post` to
`https://api.indexnow.org/indexnow` with a 15-second timeout and logs the answer. No retries.

Skipped: sites whose `wp_get_environment_type()` is not `production`, `blog_public` = 0, post types
that are not public and viewable, attachments, revisions and autosaves, password-protected
posts, and per-post noindex from Yoast, Rank Math, SEOPress, The SEO Framework / Genesis, Slim SEO,
SmartCrawl and All in One SEO (its own table). The filter `gobuildwp_kit_indexnow_is_noindex`
(`null|bool $noindex, int $post_id`) overrides the check.

## Options

- `gobuildwp_kit_indexnow` (autoloaded): `enabled`, `key`, `post_types` (empty means every public
  type).
- `gobuildwp_kit_indexnow_log` (not autoloaded): the last 20 sends and the per-URL throttle map
  (at most 1000 URLs).
