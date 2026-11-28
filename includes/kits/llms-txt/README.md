# llms-txt kit

Serves `/llms.txt` in the llmstxt.org format from the site's own content, backed by one option.
No file is written.

| Ability | Kind | What it does |
|---|---|---|
| `gobuildwp/llms-txt-status` | read-only | What answers `/llms.txt` now, the active SEO plugins, advice. |
| `gobuildwp/llms-txt-preview` | read-only | The file the site would serve, with optional settings to try. |
| `gobuildwp/set-llms-txt` | write | Switch it on or off and save its settings. Undoable (`kits/llms-txt`). |

## What it serves

```
# Site name

> Summary (or the tagline)

Optional details.

## Pages

- [Title](https://example.com/page/): first words of the excerpt or content
```

Pages are ordered by menu order, posts and products newest first. Only published content without
a password is listed. Products appear when a `product` post type exists.

The response is `text/plain; charset=utf-8` with `Cache-Control: public, max-age=3600`, sent from
`parse_request` when the path is the home path plus `/llms.txt`.

## Never a second llms.txt

Switching on is refused when:

- a file named `llms.txt` exists in the WordPress or home directory (`kit_llms_txt_file_exists`):
  the web server sends it before WordPress runs, and the kit never overwrites it;
- the site's own `/llms.txt` already answers with a text response
  (`kit_llms_txt_served_elsewhere`), naming any active SEO plugin so the person uses that
  plugin's setting;
- the check cannot fetch `/llms.txt` and an SEO plugin is active (`kit_llms_txt_unverified`).

The check fetches `/llms.txt?gobuildwp_kit_llms_probe=1`. The kit does not answer that request,
so the check sees what else would. SEO plugins are recognised by their version constants only;
whether one serves an llms.txt is decided by fetching it, not by reading its settings.

Switching off always works.
