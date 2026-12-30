# GoBuildWP: WordPress MCP server and AI website builder for Claude, ChatGPT, Antigravity and Cursor

<!-- current-releases:start -->
Current releases: **GoBuildWP Free 1.29.0 / Pro 1.22.0**. Pro requires Free 1.18.1 or newer; that minimum is not the latest Free release.
<!-- current-releases:end -->

[![Version](https://img.shields.io/github/v/release/gobuildwp/wordpress-mcp-ai-gobuildwp?color=6D28D9&label=version)](https://github.com/gobuildwp/wordpress-mcp-ai-gobuildwp/releases)
[![Quality](https://github.com/gobuildwp/wordpress-mcp-ai-gobuildwp/actions/workflows/quality.yml/badge.svg?branch=main)](https://github.com/gobuildwp/wordpress-mcp-ai-gobuildwp/actions/workflows/quality.yml)
[![WordPress](https://img.shields.io/badge/WordPress-6.9%2B-6D28D9)](https://wordpress.org/)
[![Tested up to](https://img.shields.io/badge/tested%20up%20to-WordPress%207.2-6D28D9)](https://wordpress.org/)
[![PHP](https://img.shields.io/badge/PHP-8.0%2B-6D28D9)](https://www.php.net/)
[![License](https://img.shields.io/badge/license-GPL--2.0--or--later-6D28D9)](LICENSE)

[![Download gobuildwp.zip](https://img.shields.io/badge/Download-gobuildwp.zip-6D28D9?style=for-the-badge)](https://github.com/gobuildwp/wordpress-mcp-ai-gobuildwp/releases/latest/download/gobuildwp.zip)

**GoBuildWP turns your WordPress site into an MCP server.** Connect Claude, ChatGPT, Claude Code, Codex, Cursor or any other MCP client, and an AI agent can build and edit pages, Elementor layouts, Gutenberg blocks, menus, media and SEO metadata, check PageSpeed and security, and read your WooCommerce store, all through typed WordPress abilities that your user permissions, a safety profile and an undoable change ledger still govern. The free plugin in this repository is a complete WordPress MCP server and a free Elementor MCP server. [GoBuildWP Pro](https://gobuildwp.com/pro) adds WooCommerce writes, the other page builders, SEO suites, visitor and sales reports, safe updates and backups. [GoBuildWP Cloud](https://app.gobuildwp.com) is an optional hosted link for many sites, with SEO tools across all of them. ChatGPT users can also add [GoBuildWP for ChatGPT](https://chatgpt.com/plugins/plugin_asdk_app_6adbb21b3df48191bc9ee218927faf56) straight from the ChatGPT plugin directory ([how it works](#gobuildwp-for-chatgpt-add-it-from-the-chatgpt-plugin-directory)).

> **GoBuildWP was previously called WPPilot.** It is the same plugin, with the same slug and settings, and existing installs keep working.

Website: <https://gobuildwp.com> · Docs: <https://gobuildwp.com/docs> · Client setup guides: <https://gobuildwp.com/wordpress-mcp> · ChatGPT plugin: <https://gobuildwp.com/chatgpt> · Video tutorials: <https://www.youtube.com/@Gobuildwpai> · Release notes on X: <https://x.com/gobuildwp>

---

## What's new in 1.29.0

Works with **GoBuildWP Pro 1.22.0**. Full list: [CHANGELOG.txt](CHANGELOG.txt), the [1.29.0 release notes](https://github.com/gobuildwp/wordpress-mcp-ai-gobuildwp/releases/tag/v1.29.0) and the [changelog for both plugins](https://gobuildwp.com/changelog).

- **You decide about usage data.** A yes or no question on GoBuildWP's own screens asks whether the site may send which GoBuildWP tools are used, how often, and the type of error when one fails. Nothing is sent without a yes. It never sends content, chats, names, emails or passwords, and the answer can be changed in Settings.
- **Install count.** We count active installs from the update check and keep the site address only as a one-way code.

## What's new in 1.28.0

Released together with **GoBuildWP Pro 1.22.0**. Full list: [CHANGELOG.txt](CHANGELOG.txt), the [1.28.0 release notes](https://github.com/gobuildwp/wordpress-mcp-ai-gobuildwp/releases/tag/v1.28.0) and the [changelog for both plugins](https://gobuildwp.com/changelog).

- **Approve page editing once.** One click on the approval screen covers page editing for 30 minutes, up to 25 changes. Deleting, users, settings and code still ask every time.
- **Firewall help.** When Cloudflare, Wordfence or another firewall blocks GoBuildWP Cloud, the Connect screen names it and says what to allow.
- **Clearer answers for AI apps** that try to change a protected SEO field or a page template.
- **Lighter visitor pages (Pro).** About 4 MB less PHP memory per page.

## What's new in 1.27.2

Works with **GoBuildWP Pro 1.21.2**. Full list: [CHANGELOG.txt](CHANGELOG.txt), the [1.27.2 release notes](https://github.com/gobuildwp/wordpress-mcp-ai-gobuildwp/releases/tag/v1.27.2) and the [changelog for both plugins](https://gobuildwp.com/changelog).

- **Undo and redo bring back the look too.** On Elementor and Beaver Builder the content came back but the page could keep the styles of the other version, or lose them.
- **Elementor 4.4.** Undoing a GoBuildWP edit is no longer reported as failed after the page was put back.
- **Viewing a page is not an edit.** Undo is no longer refused after a visit to a page with Spectra blocks or an embedded video. It is still refused when somebody really edited the page since.
- **Redo** is no longer refused on pages with Otter blocks.

## What's new in 1.27.1

Released together with **GoBuildWP Pro 1.21.1**. Full list: [CHANGELOG.txt](CHANGELOG.txt), the [1.27.1 release notes](https://github.com/gobuildwp/wordpress-mcp-ai-gobuildwp/releases/tag/v1.27.1) and the [changelog for both plugins](https://gobuildwp.com/changelog).

- **Large databases (Pro).** Backups with a very large table can be checked and restored without running out of memory, and restore much faster.
- **Backups in Cloud.** GoBuildWP Pro's own backups are reported to GoBuildWP Cloud on sites without another backup plugin.
- **Restore points** work on servers without PHP's sodium extension.
- **File checks** are no longer stopped by PHP's time limit when several scheduled tasks run together.

## What's new in 1.27.0

Released together with **GoBuildWP Pro 1.21.0**. Full list: [CHANGELOG.txt](CHANGELOG.txt), the [1.27.0 release notes](https://github.com/gobuildwp/wordpress-mcp-ai-gobuildwp/releases/tag/v1.27.0) and the [changelog for both plugins](https://gobuildwp.com/changelog).

**In the free plugin**

- **Every error in full.** Errors, warnings and notices are recorded with the whole message and the stack trace, up to 500 different ones. Failed emails, scheduled tasks, database queries and API requests are recorded too.
- **All of them in GoBuildWP Cloud.** A connected site reports them by itself. Passwords, keys, emails and card numbers are hidden on the site first.

**In GoBuildWP Pro 1.21.0**

- **Crashes before WordPress has started** are recorded too, which most plugins cannot see.
- **Logs in Cloud.** Read, search, watch and download the site's PHP error log and plugin logs in GoBuildWP Cloud (paid plans). They are read live and not stored there.
- **Private error log.** One click moves a debug.log that anyone can open into a file visitors cannot reach.

## Earlier releases

- **1.26.0**: a Growth area for the Insights, Store, Sales, Campaign links and Ad conversions screens of GoBuildWP Pro, a fix for sites with a newer MCP Adapter, clearer approvals and safer undo.
- **1.25.6**: safer undo: menu reorders, trashed posts, site editor templates and patterns can be undone without losing links, comments or later edits.
- **1.25.5**: clearer PageSpeed errors, faster image previews for writing alt text, and an easier Elementor widget lookup.
- **1.25.4**: all 17 free GoBuildWP themes on the Themes screen with demos and downloads, and a short explanation with a docs link on every screen.
- **1.25.3**: optional Cloud features (activity log, profiler, visitor concierge, agentic commerce catalog), clear errors on hosts without PHP's DOM extension, and both Elementor direction spellings accepted.
- **1.25.2**: GoBuildWP Pro's own backups count for safe updates and Cloud; Cloud skips updates that need a newer PHP than the site has.
- **1.25.1**: fixed the Deactivate button, which ended on "The link you followed has expired".
- **1.25.0**: wp-admin redesigned and translated into six languages, Elementor 4 global variables, site hardening, access log search, MCP tool presets, white-labeling, a Backups screen, `.bak` copies of edited files, and Chat in the block and Elementor editors.
- **1.24.0**: SEO abilities for crawler access in robots.txt, internal link suggestions, IndexNow and keyword clashes; CSV import, regex and 307/308/451 redirects; refused agent calls listed on the Changes screen; destructive flags corrected on four abilities.
- **1.23.2**: Security hardening and stability fixes across OAuth, batch runs, permission guards and Windows `open_basedir` path resolution; released with GoBuildWP Pro 1.17.1.
- **1.23.1**: Let verified GoBuildWP Cloud calls that write through a nested REST request (block themes, site header, Site Kit sharing, PageSpeed, REST bridge) succeed while keeping unsigned direct callers refused.
- **1.23.0**: Enforced front-controller checks on `?rest_route=` bearer tokens, parent-post read permissions on comment abilities, full gate pipeline checks on preview applies, and creator/site-bound one-time upload links; widened the OAuth `client_id` column for URL metadata clients and added a PHP 8.0 `array_is_list()` fallback.
- **1.22.0 / 1.22.1**: Served `llms.txt` from settings (`gobuildwp/llms-txt-*`), added `gobuildwp/batch-read` and `gobuildwp/batch-run` (up to 20 abilities in one call), held agent-sent email by default on **GoBuildWP → Held email**, added `list-structured-data`, `php-compat-check`, and `integrity-quick-check`, element picking in Chat, PHP warning/notice tracking in Site issues, silenced `open_basedir` path probe warnings, and fixed tool error propagation and Elementor memory usage. (Released alongside **Pro 1.16.0** with static export deploy, Breakpoints, Theme templates, Page designs, Backup restore, and Brizy/Ollie/Uncode support.)
- **1.21.0**: maintenance mode with scheduled windows, an admin IP lock, redirects, classic widgets, single-block Gutenberg edits and Markdown to blocks, a REST bridge, WP-CLI without a wp binary, and agent safety guards: pause agents, an in-chat approval card, content-loss and stale-read guards, write receipts and a hash-chained change ledger.
- **1.20.1**: GoBuildWP and Pro stay active during native WordPress updates, so Cloud reconnects and verifies the new version; plugin startup asks for WordPress's higher memory limit.
- **1.19.0**: security scans with GoBuildWP Cloud (file integrity, PHP in uploads, injected scripts and spam links), undoable fixes, firewall and login lockouts, two-factor sign-in, database cleanup, a 404 log and AI change notifications in wp-admin.
- **1.18.8**: works with strict MCP clients when ACF Pro is active; `tools/list` carries read-only and destructive hints.
- **1.18.7**: build a whole Elementor page in one call (`wppilot/elementor-build-page`), validated before anything is written, as one undoable change.

Full history: [CHANGELOG.txt](CHANGELOG.txt).

## What GoBuildWP does

GoBuildWP is a self-hosted **WordPress MCP server** built on the WordPress Abilities API and the official WordPress MCP Adapter. AI clients discover, inspect and run *typed* WordPress abilities through a compact three-tool interface instead of loading hundreds of one-off endpoints into context.

It is a control layer, not an AI wrapper. **No AI model is bundled**: your MCP client brings its own model access, and policy is enforced on your own server. The free plugin needs no licence, key or account.

What an agent can do with the free plugin alone:

- **Build and edit the site**: posts and pages, Gutenberg block content, block-theme templates, template parts, global styles and patterns, menus and menu locations, the front page, media with alt text, a site-wide header, and taxonomies.
- **Edit Elementor pages**: read the element tree, then add, edit, move, duplicate, reorder and delete elements. This is a free Elementor MCP server, with no Pro install needed.
- **Design to a system**: typed design tokens, saved designs, and checks that grade a built page for contrast, composition and layout.
- **Audit and fix**: WCAG 2.2 accessibility audits, content audits for broken links, orphan pages and missing meta descriptions, search and replace with undo, and an Elementor editability score.
- **Check site health**: Google PageSpeed Insights with no Google key needed, configuration-security checks, a log of PHP fatal errors and warnings, core and plugin file checksums, PHP compatibility hints, and status from your backup and security plugins.
- **Read WooCommerce, SEO and form plugins**: store reads plus a single-product editor, per-post SEO title, description and robots in seven SEO plugins, and form entries with contact details redacted.
- **Run several steps at once**: up to 20 abilities in one batch call, each with its own permission check and change-log entry.
- **Serve an llms.txt**: preview it, then switch it on, without overwriting a file or another plugin's.
- **Undo**: every supported write is recorded and can be undone one change at a time, as a batch, or as a whole agent session.

**You do not have to phrase prompts in a particular way.** A client's first call is discovery. GoBuildWP answers with every ability registered on your install, plus a catalogue of the skills available for them, so "rebuild the pricing page and keep our spacing" already pulls in the right build skill, the element schemas and your design tokens.

GoBuildWP also ships a **prompt library** in wp-admin: ten complete landing-page briefs, one per industry. Each has its own palette, type pairing, design signature and content facts, so a bakery and a law firm do not come out as the same page. Pick Elementor or the block editor and the brief is written for it. [GoBuildWP Pro](https://gobuildwp.com/pro) adds 300 more industry briefs.

### Example: editing an Elementor page from Claude Code

This is an illustration of the sequence an agent follows, not a recorded transcript. You type:

> On the About page, change the hero heading to "Family law in Leeds since 1998" and point the hero button at /contact.

The agent then makes these calls on your site:

| Step | Ability | What happens |
| --- | --- | --- |
| 1 | `wppilot/elementor-check-setup` | Confirms Elementor is active and which element model (v3 widgets or v4 atomic) the install offers. |
| 2 | `wppilot/elementor-find-elements` | Finds the hero heading and the button on the About page by their text. |
| 3 | `wppilot/elementor-edit-element` (twice) | Changes the heading text and the button link in place, validated against the widget schema. The rest of the page is untouched. |
| 4 | `wppilot/elementor-clear-document-cache` | Regenerates Elementor's CSS for the page. |

Both edits are checked against your WordPress capabilities and the active safety profile before they run. They appear on **GoBuildWP → Changes**, attributed to the agent that made them, and `wppilot/undo-session` (or **Undo session** on that screen) reverses them.

### Real results: full pages built through GoBuildWP

Each page below was built from one plain-language request through the real MCP, in native Elementor, saved as a draft and checked on desktop and mobile. Nothing was edited by hand afterwards. Full pages and the exact requests: [gobuildwp.com](https://gobuildwp.com/).

| SaaS homepage (Lumora) | Car showroom (Noir Motor House) | Bakery (Hearth & Crumb) |
|---|---|---|
| ![Lumora SaaS homepage built by GoBuildWP in native Elementor](.github/readme/result-lumora.webp) | ![Noir Motor House car showroom homepage built by GoBuildWP in native Elementor](.github/readme/result-noir.webp) | ![Hearth & Crumb bakery homepage built by GoBuildWP in native Elementor](.github/readme/result-hearth-crumb.webp) |
| 250 Elementor elements, checked at 1440 and 390 px | 130 elements, checked at 1920 to 390 px | 295 elements, checked at 1920 to 390 px |

**Inside WordPress:** every change an agent makes is listed with a way back, and each site shows what is connected.

| Changes and undo | Connect your AI client | Dashboard |
|---|---|---|
| ![GoBuildWP Changes screen listing an agent edit that can be undone](.github/readme/screen-changes.webp) | ![GoBuildWP Connect screen with AI client setup](.github/readme/screen-connection.webp) | ![GoBuildWP dashboard in WordPress admin](.github/readme/screen-dashboard.webp) |

### How it compares to other WordPress MCP servers

WordPress MCP servers differ most in what happens *after* an agent writes: who confirms a destructive call, whether a change can be undone, and whether the server runs on your own site or through someone else's relay. GoBuildWP runs on your site, can require a person rather than the model to confirm destructive calls, and verifies every undo against the recorded before-image instead of assuming it worked.

[Best WordPress MCP servers](https://gobuildwp.com/compare/wordpress-mcp-servers) · [vs Respira](https://gobuildwp.com/compare/respira-vs-gobuildwp) · [vs Easy MCP AI](https://gobuildwp.com/compare/easy-mcp-ai-vs-gobuildwp) · [vs EMCP](https://gobuildwp.com/compare/emcp-vs-gobuildwp) · [vs Elementor's MCP](https://gobuildwp.com/compare/elementor-mcp-vs-gobuildwp) · [vs WPVibe](https://gobuildwp.com/compare/wpvibe-vs-gobuildwp) · [vs Royal MCP](https://gobuildwp.com/compare/royal-mcp-vs-gobuildwp) · [vs AI Engine](https://gobuildwp.com/compare/ai-engine-mcp-vs-gobuildwp) · [vs the WordPress MCP Adapter](https://gobuildwp.com/compare/wordpress-mcp-adapter-vs-gobuildwp) · [Undo and rollback, compared](https://gobuildwp.com/wordpress-mcp/undo-rollback)

## What the free plugin can do

283 registered abilities, plus one MCP prompt per skill you save. The WooCommerce, SEO, form, backup, security and Site Kit abilities register only while their plugin is active, and developer abilities only under Developer Full Access, so a fresh install with none of those plugins registers 187 on the default profile. Each ability can be switched off individually on the Abilities screen.

<details>
<summary><strong>Full table of free abilities by domain</strong></summary>

| Domain | Abilities | What it covers |
| --- | --- | --- |
| **Content** | `8` | List, search and read posts, pages and public custom post types. Create, update, trash, restore, and permanently delete with explicit confirmation. |
| **Taxonomies** | `7` | Discover taxonomies, list and read terms, create, update, delete with confirmation, and assign terms to content. |
| **Media** | `11` | List, read, read the text of a PDF, import from a URL, search openly-licensed stock, update metadata and alt text, set and clear featured images, attach and detach, delete with confirmation. |
| **Comments** | `7` | List and read with commenter email and IP withheld below `moderate_comments`. Reply, edit, approve, hold, spam, unspam, trash, restore, delete with confirmation. Approve, unapprove, spam or trash up to 100 at a time by id or filter, after a count preview. |
| **Menus** | `10` | Create, rename and delete menus, add, update, reorder and remove items, list theme locations and assign menus to them. |
| **Widgets** | `4` | List the theme's widget areas with the block and legacy widgets in each. Add, change, move and remove a widget (to the inactive widgets, or deleted with confirmation). Legacy settings go through the widget's own save routine. Every write can be undone. |
| **Revisions** | `3` | List with autosaves distinguished, read against the live post, and restore. |
| **Users** | `4` | Privacy-minimized reads. Login name, roles and registration date need `list_users`; the email address needs `edit_users`. |
| **Site** | `3` | Site information, an explicit settings allowlist, and a REST bridge that calls the site's own REST API as the connected user, one namespace at a time once an administrator turns its Read or Write switch on. |
| **Plugins and themes** | `13` | Search the WordPress.org plugin directory and read one extension in detail. Activate, deactivate, update and switch themes with explicit confirmation. Create a child theme of an installed theme, with undo. Install and delete are Developer Full Access only: they write executable code to the server. |
| **Gutenberg** | `13` | Block-editor content, single-block edits by path, Markdown import, staged pending changes and browser finalization for native blocks. |
| **Elementor** | `24` | Read a document, inspect the widgets and style properties this install offers, build a whole page from one description, edit the element tree, respect Element Manager disabled widgets, and manage Elementor 4 global variables. Page settings included. [Detail below.](#elementor-mcp-free-elementor-editing) |
| **Design system** | `19` | Typed design tokens, saved designs and activation, plus the checks that grade a built page against them: contrast, composition, layout grammars and a rendered-page verification pass. |
| **Preview** | `9` | Compute what a write would change without performing it, then apply the reviewed result. Plus a view link, so an agent with a browser can look at the page it built, including a draft, a capture store that compares two screenshots of a page and reports which regions moved, and the HTML a logged-out visitor is served for a page, with scripts and styles stripped on request. |
| **Skills** | `4` + prompts | Reusable skills and site-wide instructions. Each saved skill also registers one MCP prompt, so this grows with the skills you write. |
| **Changes** | `9` | Read the redacted change ledger, attributed to the agent credential that made each write, export it as rows for a client report or an audit, see the calls GoBuildWP refused (kind `refused`, with the reason and a repeat count, never the input), roll a change back, undo or redo everything one agent session did, and verify the ledger's hash chain to find the first row edited or deleted outside GoBuildWP. Batch calls run up to 20 abilities in order, each step with its own permission check and ledger entry. |
| **Diagnostics** | `10` | Scoped health, performance and configuration-security checks, a pre-launch checklist (search visibility, HTTPS, errors shown to visitors, favicon, analytics, privacy page, broken links, forms to test), PHP compatibility hints for the active plugins and theme, a bot access report (which search and AI crawlers robots.txt lets in and which visit) and a crawler policy that allows or blocks search, AI answer and AI training crawlers in the virtual robots.txt, with a dry run, confirmation and undo, a Connection Doctor that finds what blocks an MCP client and names the fix, and a site issues log: the PHP fatal errors behind "There has been a critical error", plus warnings, notices and deprecations, grouped with the file and plugin they came from, plus paused plugins, rolled-back updates and failed backups. Plus a read-only list of email held during agent work, which only a person can send, and a quick check of WordPress core and WordPress.org plugin files against their published checksums. |
| **Search and replace** | `4` | Preview a search-and-replace across posts and their meta (serialized and builder JSON included) as a reviewed plan, apply only posts unchanged since, 100 per call or as a background job, cancel it, and undo one post or the whole run. |
| **Media and accessibility** | `5` | Resize, crop, rotate or flip an image as a copy or in place, with undo. Audit a served page against WCAG 2.2, find images with missing or filename alt text, show an image to the model so it can write real alt text, and set alt text in bulk with undo. |
| **Content audit** | `5` | Broken internal links, orphan pages, thin content, missing SEO descriptions and structured-data problems across the site, as a background job, the JSON-LD on one page, listed and checked, internal link suggestions: which published posts should link to a page, from which sentence, with which anchor, and keyword clashes: published posts whose Yoast SEO, Rank Math, All in One SEO, SEOPress or SmartCrawl focus keyphrase is the same, grouped with a next step. An llms.txt kit previews and serves /llms.txt, never over a physical file or another plugin's, and an IndexNow kit, off by default, tells Bing and the other IndexNow engines about published, changed, moved and removed URLs. |
| **Builder quality** | `1` | Score how editable an Elementor page is, 0-100, and list per element what to fix: layout in HTML widgets, scripts, shortcodes, inline styles, custom CSS, fixed colours instead of the global palette, deep nesting and empty containers. |
| **Block themes** | `11` | Global Styles, templates and template parts (list, read, save, revert to the theme file), the site's own synced and unsynced patterns, and block navigation menus, all through WordPress's own REST controllers and all undoable. |
| **Site header** | `1` | Build the site-wide header: logo and title, the menu (a menu button on tablets and phones), a language dropdown, an optional button and the cart, one header per Polylang language. It checks the served header before reporting success and can be undone. Needs Elementor Pro (Elementor's own paid plugin), or a block theme. |
| **Block Notes** | `4` | Leave a note on a block for a person, reply, resolve, and read the notes they resolved. Every one can be undone. |
| **Site tools** | `8` | WP-Cron list, run and delete (undoable), Site Health tests, transient flush, and, on Developer Full Access and audited, an options explorer and a read-only database SELECT with redaction. |
| **Database cleanup** | `2` | Preview, then permanently remove spam comments, trashed comments and post revisions older than a number of days, oldest first and up to a limit, with undo through the change log. |
| **Database rows** | `3` | On Developer Full Access, insert, update (up to 200) and delete (up to 50, confirmed) rows in a plugin's own table by an equality match and an expected row count, each row recorded for undo. WordPress core, credential and GoBuildWP tables are refused. |
| **404 log** | `1` | The paths visitors hit that returned 404, most-hit first, with the referring host and when each was last seen, to find broken links and moved pages that need a redirect. |
| **Maintenance mode** | `2` | Show visitors a 503 "down for maintenance" page with Retry-After for a set number of minutes, then switch back by itself. Administrators still see the site, with a notice in the admin bar; wp-admin, login and the REST API are never blocked. |
| **Admin IP lock** | `2` | Restrict wp-login.php and wp-admin to a list of IP addresses and ranges, with Cloudflare and proxy support. A list that leaves out the address saving it is refused, the front end, REST API and admin-ajax are never restricted, and a wp-config.php constant or a WP-CLI command switches it off. |
| **Redirects** | `7` | The site's own 301, 302, 307, 308, 410 and 451 redirects, exact, by prefix or by regular expression with $1-$9 in the target: list with hit counts, create, delete with confirmation, trace where a path ends up, turn the 404 log into suggested redirects, and import or export them as CSV, with a dry run that lists loops, chains and conflicts. Loops, chains of more than 3 redirects, the dashboard, login and REST URLs, and catch-all or runaway patterns are refused, every change can be undone, and a published page whose URL changes gets a 301 from its old one. |
| **Multisite** | `2` | List a network's sites and run an ability on one of them through that site's own safety profile and gates. Loads only on a multisite network. |
| **WooCommerce** | `13` | Check the setup, list and read products, variations, categories, tags and store settings, read orders and customers, and edit one product's name, description, prices and stock with undo. |
| **SEO** | `14` | One post's SEO title, meta description and robots in Yoast SEO, Rank Math, All in One SEO, SEOPress, The SEO Framework, Slim SEO and SmartCrawl, read and set with undo. |
| **Forms** | `8` | List the forms of WPForms, Contact Form 7, Gravity Forms and Forminator and read their entries with email addresses, phone numbers and sensitive fields withheld. |
| **Backups and security** | `5` | Backup status and history (UpdraftPlus, Duplicator, BackWPup, All-in-One WP Migration); security plugin status, scan findings and lockouts with IPs shown as networks (Wordfence, Solid Security). |
| **Cache** | `1` | Clear every cache in one call: Elementor's generated CSS, each page-cache plugin found (LiteSpeed Cache, WP Rocket, WP Super Cache, W3 Total Cache and others), asset optimisers and the object cache. On LiteSpeed Cache only the page cache is cleared, never its purge-all, which also resets OPcache. |
| **Page speed** | `2` | Google PageSpeed Insights for any page of the site (Lighthouse scores, lab metrics, Core Web Vitals field data and the biggest opportunities) with no Google key needed. With Site Kit by Google active, turn on its read-only dashboard sharing for Administrators, undoably. |
| **Scheduled audits** | `5` | Routines that run the accessibility, content and alt-text audits on a schedule, store each report, compare it with the last and email what changed. |
| **Server operations** | `4` | Site hardening (XML-RPC toggle, WordPress version/generator hiding, user enumeration blocking) and Developer-gated access log search and non-critical process management. |
| **Developer** | `15` | PHP execution, WP-CLI, filesystem and pre-edit backup management, and temporary admin access. Blocked outside Developer Full Access, and excluded entirely from the WordPress.org build. |

</details>

Content creation is draft-first: an absent, blank or malformed status resolves to `draft` before any capability check, so nothing is published by accident.

## Learn: video tutorials and guides

Tutorials on the [GoBuildWP YouTube channel](https://www.youtube.com/@Gobuildwpai/videos):

| Video | What you will see |
| --- | --- |
| [Connect WordPress to any AI client with MCP](https://www.youtube.com/watch?v=Rj5jkf1C8m8) | Install the free plugin and connect Claude, ChatGPT, Cursor or another MCP client. |
| [Build a full Elementor website with one prompt](https://www.youtube.com/watch?v=Gg76mveBNO0) | Claude or ChatGPT builds a complete native Elementor site through the WordPress MCP. |
| [Edit Elementor pages with AI prompts](https://www.youtube.com/watch?v=gg6ctghh26c) | Change headings, buttons and layouts on a live Elementor page from a chat. |
| [WordPress SEO with AI, step by step](https://www.youtube.com/watch?v=9WFCpZpxOY0) | Claude or ChatGPT audits and fixes SEO titles, descriptions and content across the site. |
| [Manage multiple WordPress sites with AI](https://www.youtube.com/watch?v=rl1bQ9Ygvvg) | One AI client, many sites, through the free MCP and GoBuildWP Cloud. |
| [A premium WordPress theme from one AI prompt (Pro)](https://www.youtube.com/watch?v=KJk96c-XW4c) | Claude builds Afterglyph, an animated agency theme with GSAP: brief, private preview, approval and content editing. |

Short demos:

- [One WordPress plugin, 27 AI clients](https://www.youtube.com/watch?v=oKY0U2r16hM)
- [I restyled an Elementor card without any CSS](https://www.youtube.com/watch?v=TBnu8ZLSX_s)
- [Bulk SEO updates in WordPress, with a dry run first](https://www.youtube.com/watch?v=W-msiz0Umv8)
- [My 7-step WordPress SEO checklist with AI](https://www.youtube.com/watch?v=Z4fsXgW9Blg)
- [Which WordPress SEO tools are free?](https://www.youtube.com/watch?v=fMdqOJEL6PI)
- [AI SEO works with Rank Math, Yoast and 5 more](https://www.youtube.com/watch?v=kqWK1oRSXBo)
- [AI in WooCommerce: what is free and what is Pro](https://www.youtube.com/watch?v=efqSMrhgqRk)
- [I let AI handle my WooCommerce orders](https://www.youtube.com/watch?v=kIdZIQzmjKY)
- [Set up WooCommerce so AI never sees payment keys](https://www.youtube.com/watch?v=dSEby1XoZcM)

Guides:

- **AI WordPress theme builder (Pro):** how the managed theme workflow goes from brief to installed theme. <https://gobuildwp.com/ai-wordpress-theme-builder>
- **Connect your AI client:** step-by-step setup for ChatGPT, Claude, Cursor and other MCP clients. <https://gobuildwp.com/wordpress-mcp>
- **Documentation and ability reference:** <https://gobuildwp.com/docs>
- **Release notes and build demos:** [YouTube](https://www.youtube.com/@Gobuildwpai) · [X](https://x.com/gobuildwp)

## Quick setup

### 1. Install the plugin

1. [**Download `gobuildwp.zip`**](https://github.com/gobuildwp/wordpress-mcp-ai-gobuildwp/releases/latest/download/gobuildwp.zip) and upload it in **Plugins → Add New → Upload Plugin**. The folder inside the archive is `wppilot/`, so the plugin installs as `wp-content/plugins/wppilot`. That is its internal id, kept so existing installs update in place.
   *GitHub's own "Source code (zip)" download is **not** installable: it has no `vendor/` and uses a versioned folder name. Older versions are on the [releases page](https://github.com/gobuildwp/wordpress-mcp-ai-gobuildwp/releases).*
2. Activate GoBuildWP.
3. Open **GoBuildWP → Configuration** and leave **Production Safe** selected.
4. Open **GoBuildWP → Connect** and choose your AI client. The screen generates the exact configuration for that client, with your site's URL and a suggested server name (`gobuildwp-<your-site>`) filled in.

The MCP endpoints:

```text
https://example.com/wp-json/mcp/wppilot         # application passwords and access tokens
https://example.com/wp-json/mcp/wppilot-oauth   # OAuth clients
```

The older `/wp-json/mcp/mcp-adapter-default-server` route still resolves as a legacy alias, but new configurations should use the paths above.

### 2. Connect your AI client

Replace `example.com` with your site and `gobuildwp-example` with any name you like. Hosted web apps (Claude on the web, ChatGPT and the Codex desktop app) connect from their own servers, so the site must be reachable over public HTTPS.

**Claude Code** (WordPress MCP for Claude Code)

```bash
claude mcp add gobuildwp-example --transport http https://example.com/wp-json/mcp/wppilot-oauth
```

Then run `/mcp` inside Claude Code and complete the browser sign-in.

**Claude on the web and Claude Desktop.** On the web, open **Customize → Connectors → Add custom connector**. In Claude Desktop, open **Settings → Connectors → Add custom connector**. Paste `https://example.com/wp-json/mcp/wppilot-oauth` and sign in. The Connect screen also offers a `.mcpb` bundle for Claude Desktop.

**ChatGPT** (WordPress MCP for ChatGPT). The quickest way in is the [GoBuildWP plugin in the ChatGPT directory](https://chatgpt.com/plugins/plugin_asdk_app_6adbb21b3df48191bc9ee218927faf56), which connects through GoBuildWP Cloud ([details](#gobuildwp-for-chatgpt-add-it-from-the-chatgpt-plugin-directory)). For a direct connection to one site instead, open **Settings → Apps → Advanced settings → Developer mode**, then **Create app**, and use the OAuth URL above. This needs ChatGPT on the web and a site on public HTTPS. To reach several sites from ChatGPT through one link, use [GoBuildWP Cloud](#gobuildwp-cloud-every-site-behind-one-mcp-link).

**Codex CLI**

```bash
codex mcp add gobuildwp-example --url https://example.com/wp-json/mcp/wppilot-oauth
codex mcp login gobuildwp-example
```

In the **Codex desktop app**, open Settings from your account menu, add the URL as a remote MCP server and approve the browser sign-in.

**Cursor**: use the one-click button on the Connect screen, or add this to `~/.cursor/mcp.json` or `.cursor/mcp.json`:

```json
{
  "mcpServers": {
    "gobuildwp-example": { "url": "https://example.com/wp-json/mcp/wppilot-oauth" }
  }
}
```

**VS Code and GitHub Copilot**: add this to `.vscode/mcp.json` (VS Code 1.101 or later). Copilot CLI reads `mcpServers` instead, and the Connect screen generates that file too.

```json
{
  "servers": {
    "gobuildwp-example": { "type": "http", "url": "https://example.com/wp-json/mcp/wppilot-oauth" }
  }
}
```

**Everything else.** The Connect screen also writes configuration for Gemini CLI and Qwen Code (which want `httpUrl`), Antigravity and Devin Desktop, formerly Windsurf (which want `serverUrl`), Factory Droid, Zed, Cline, Roo Code, Kilo Code, Amazon Q, OpenCode, OpenClaw, Kimi Code CLI, ZCode (GLM), Mistral Le Chat, Perplexity and Manus. Which route each takes: [`docs/ai-client-compatibility.md`](docs/ai-client-compatibility.md). Per-client guides: <https://gobuildwp.com/wordpress-mcp>.

**Scripts, cron and APIs.** The Claude Messages API MCP connector, the OpenAI Responses API `mcp` tool, automation platforms and `curl` use an access token, `Authorization: Bearer wpp_…`, on the canonical `/wp-json/mcp/wppilot` endpoint.

**Same machine, no credential (stdio).** A client running on the same machine as the site can start the MCP server itself over WP-CLI, with the same abilities, safety profile and confirmations:

```bash
claude mcp add gobuildwp-local -- wp --path=/var/www/html wppilot mcp serve --user=admin
```

Cursor and other clients that take a command can run `wp` with the arguments `--path=/var/www/html wppilot mcp serve --user=admin`. The Connect screen shows these with your path and login filled in.

### Authentication

Three methods, all chosen on **GoBuildWP → Connect**. None of them is a product licence.

- **OAuth 2.1 with PKCE**, recommended wherever the client can open a browser. Access tokens last 1 hour and refresh tokens 14 days, and every authorization is listed under **Connected Apps** so it can be revoked on its own. Client ID Metadata Documents are the preferred registration mechanism; RFC 7591 dynamic client registration remains as a fallback.
- **Application Passwords**, for clients that cannot run a browser flow. Sent as HTTP Basic.
- **Access tokens** for callers with no browser. Created with an optional expiry, shown once, stored only as a SHA-256 digest and revocable per token. A token borrows the capabilities of the user who created it, re-checked on every request, so demoting or deleting that user closes the token immediately.

### MCP protocol support

GoBuildWP serves both protocol revisions during the migration window: the stateless `2026-07-28` revision (no `initialize` and no session; each request carries its version and client capabilities in `_meta`) and the legacy `2025-11-25` revision through the bundled MCP Adapter. Existing clients do not need to reconnect. `server/discover` advertises both. **MCP Tasks shipped in Free 1.15.0 on the modern transport**; it is on by default and can be disabled with the `wppilot_mcp_tasks_enabled` filter; cancelling a task does not undo writes it already completed. Full detail: [`docs/wordpress-mcp.md`](docs/wordpress-mcp.md).

## Free vs Pro vs Cloud

**Free** is this repository. **Pro** is a separate paid plugin that runs on top of Free (Free 1.18.1 or newer, and an active licence or trial). **Cloud** is an optional hosted gateway: every tool a site offers (Free, plus Pro where it is installed) is reachable through it, so the Cloud column lists only what Cloud itself adds. A dash means that edition adds nothing for that row.

| Capability | Free | Pro | Cloud |
| --- | --- | --- | --- |
| **Full website creation and editing** | **Free**: pages, posts, Gutenberg blocks, menus, front page, media, taxonomies, design system, block-theme templates and parts, site-wide header, a whole Elementor page in one call | **Pro**: whole multi-page Elementor websites planned, built, published and undone as one job, Elementor Theme Builder templates and display conditions, page builder and theme modules | **Cloud**: the same site tools for many sites through one link |
| **Landing pages** | **Free**: 10 industry landing-page briefs, built in Elementor or the block editor | **Pro**: 300 more industry briefs, built with design-spec roles and section grammars | — |
| **Elementor editing** | **Free**: 24 abilities, whole-page build and Elementor 4 global variables included (Elementor 3.6+; Elementor Pro not required) | **Pro**: up to 66 more: multi-page sites, design specs, templates and display conditions, popups, loops, forms, dynamic tags, global classes, v3 global colours and typography, interactions, custom code. Theme Builder and form features need Elementor Pro, Elementor's own paid plugin | — |
| **Gutenberg and blocks** | **Free**: block content, staged block batches, block themes (global styles, templates, patterns, navigation), Block Notes | **Pro**: GenerateBlocks, Kadence Blocks, Spectra and Spectra One modules (each needs that plugin) | — |
| **Other page builders** | — (Free refuses writes that a builder would ignore, instead of reporting a false success) | **Pro**: Bricks, Divi, Oxygen, Beaver Builder, Breakdance, WPBakery, Etch, Mosaic, Flatsome UX Builder, Avada, Thrive Architect, BeBuilder, Brizy and Bricksforge (each needs that builder); converting a page from one builder to another | — |
| **WooCommerce** | **Free**: 13 abilities: catalogue, store, order and customer reads, and one product's name, description, prices and stock with undo (WooCommerce 9.0+) | **Pro**: up to 112 more: products, variations, attributes and categories, bulk edits, orders and order items, customers, reviews, shipping zones, tax rates, payment gateway and email settings, webhooks, product feeds, sales reports, and WooCommerce Subscriptions, Bookings and Memberships | — |
| **SEO** | **Free**: one post's SEO title, description and robots in 7 SEO plugins; site content audit (broken links, orphans, missing descriptions), internal link suggestions and keyword clash check; crawler access rules in robots.txt and IndexNow; 301, 302, 307, 308, 410 and 451 redirects (exact, prefix or regex) with CSV import and export, automatic redirects on a URL change and suggestions from the 404 log | **Pro**: focus keywords, canonicals, social previews, schema, redirects in SEO and redirect plugins, bulk SEO, reviewable content-fix plans, a headline check and eight SEO skills | **Cloud Pro**: an SEO score per site, Search Console through your own Google connection or each site's Site Kit, a to-do list, keyword research, rankings and indexing status. **Agency and up**: site audit, title and description fixes, AI visibility |
| **Visitor and sales analytics** | — | **Pro**: Insights (33 visitor reports, no cookies), Store (12 WooCommerce reports), Sales (Easy Digital Downloads, MemberPress, LifterLMS, GiveWP), campaign links, and ad conversions to 7 platforms; readable by an AI app over MCP | **Cloud Pro**: visitors, conversions and sales for every site with Pro in one table |
| **PageSpeed and performance** | **Free**: PageSpeed Insights (Lighthouse, Core Web Vitals) with no Google key; performance health checks | **Free** also clears every cache in one call. **Pro**: cache plugin abilities (settings, warm, measure) and step-by-step PageSpeed fix plans that re-measure after each change | **Cloud**: answers the free PageSpeed check when Site Kit cannot, no account needed |
| **Security checks** | **Free**: configuration-security checks; Wordfence and Solid Security status, scan findings and lockouts | **Pro**: hardening plan you confirm, applied with before-and-after checks and rollback; IP block and unblock; start scans | — |
| **Updates** | **Free**: update plugins and themes with explicit confirmation (recorded, not reversible) | **Pro**: safe updates: backup check, before-and-after page checks, automatic rollback, undo for 7 days | **Cloud**: see pending updates (sites on Free 1.18.0+). **Cloud Pro**: start updates from Cloud |
| **Backups** | **Free**: status and history from UpdraftPlus, Duplicator, BackWPup and All-in-One WP Migration, shown on the Backups screen | **Pro**: Backup & Migrate (its own scheduled, optionally encrypted backups with retention, copies to S3-compatible storage, Google Cloud Storage, Dropbox, pCloud, SFTP or FTPS, test restores, restore, moving a site to another server); staging copies with diff and push; start a backup in UpdraftPlus, BackWPup or All-in-One WP Migration; optionally refuse risky calls until a fresh backup exists | **Cloud**: see backup status. **Cloud Pro**: start backups from Cloud |
| **Forms** | **Free**: list forms and read redacted entries (WPForms, Contact Form 7, Gravity Forms, Forminator) | **Pro**: build and edit forms in 11 form plugins, full entry values, exports, notification recipients, marked test submissions that report broken forms | — |
| **Custom fields, multilingual, LMS, events** | — | **Pro**: ACF, Meta Box, JetEngine, Pods, ACPT, WPML, Polylang, Weglot, Tutor LMS, The Events Calendar and more | — |
| **Multi-site management** | **Free**: one site per direct connection; on a WordPress multisite network, run an ability on any network site | — | **Cloud**: up to 3 sites in one MCP link. **Cloud Pro**: more sites by plan, bulk actions across sites with a dry run |
| **Approvals and confirmations** | **Free**: safety profiles, per-ability switches, explicit confirmation for destructive calls, optional "a person approves" mode | **Pro**: approval queue that holds an agent's write until a person approves it, with email notification | **Cloud Pro**: safety policies pushed to sites whose owner allows it |
| **Undo and change history** | **Free**: change ledger with agent attribution; undo one change, a batch, or a whole agent session, verified against the before-image | **Pro**: Pro writes recorded in the same ledger | **Cloud**: review and undo changes on each connected site |
| **Agent memory** | Skills and site-wide instructions | **Pro**: persistent, approved memory across conversations; guardrails an administrator turns on to refuse matching writes | — |
| **White label** | **Free**: Settings → White-Labeling renames GoBuildWP in wp-admin and can hide its Plugins rows and upgrade links | **Pro**: White label screen for Unlimited Sites licences, renaming GoBuildWP and GoBuildWP Pro; Ghost Mode hides GoBuildWP from every administrator not on an owner list | — |
| **Licence and price** | GPL-2.0-or-later, no key, no account | Paid licence from [gobuildwp.com](https://gobuildwp.com/pricing) | Free account for up to 3 sites; Cloud Pro plans (Care, Agency, Agency Plus, Enterprise) for more sites, Security Guardian and Site Rescue |

[Compare Free vs Pro](https://gobuildwp.com/free-vs-pro) · [Pricing](https://gobuildwp.com/pricing) · [All integrations](https://gobuildwp.com/integrations)

## Elementor MCP: free Elementor editing

**Editing an Elementor page is free.** The Elementor abilities load automatically when Elementor 3.6 or newer is active and stay unregistered otherwise, so an agent is never offered a tool that cannot work on this site. Elementor Pro is not required.

Writing generated HTML into `post_content` does not change an Elementor page. The layout lives in postmeta as a typed element tree, and Elementor renders from that. These abilities work on the tree itself, and GoBuildWP refuses a `post_content` write to an Elementor page by name rather than reporting a success that changes nothing.

| Ability | What it does |
| --- | --- |
| `wppilot/elementor-check-setup` | Elementor and Elementor Pro versions, and whether the v4 atomic runtime, the style schema, global classes, variables and interactions are available. The call an agent should make first. |
| `wppilot/elementor-get-schema` | Discover widgets, or describe named ones compactly: which controls exist, their types and their allowed values. |
| `wppilot/elementor-get-style-schema` | The 73 style properties Elementor's atomic engine accepts, with the value shape each one takes. |
| `wppilot/elementor-get-widget-params` | The parameters one widget accepts, without reading its whole schema. |
| `wppilot/elementor-get-content` | Read the element tree of a document, as structure or in full. |
| `wppilot/elementor-find-elements` | Locate elements by type, widget, id or the text they contain. |
| `wppilot/elementor-set-content` | Replace a document's tree in one call. Invalid properties are dropped and reported; pass `strict` to refuse instead. |
| `wppilot/elementor-build-page` | Build a whole page from one nested description in one call, validated before anything is written; `dry_run` checks it without touching the page. |
| `wppilot/elementor-add-element` | Insert a widget, a container or a whole subtree at a chosen position, validated against the schema first. |
| `wppilot/elementor-edit-element` | Change one element's settings or styles in place. |
| `wppilot/elementor-move-element` | Move an element to a new parent or position. |
| `wppilot/elementor-duplicate-element` | Copy an element, with fresh ids throughout its subtree. |
| `wppilot/elementor-reorder-children` | Reorder a container's children in one call. |
| `wppilot/elementor-delete-element` | Remove an element and its subtree. |
| `wppilot/elementor-get-page-settings` · `set-page-settings` | Read and write document-level settings such as page layout, title visibility and background. |
| `wppilot/elementor-clear-document-cache` | Regenerate Elementor's CSS for a document after a write. |
| `wppilot/elementor-list-global-variables` · `create-` · `update-` · `delete-` · `restore-` · `batch-global-variables` | Elementor 4 global colour, font and size variables. Delete is a soft delete that `restore` brings back. Needs Elementor's Variables module. |

Both element models are supported: Elementor v4 atomic elements (`e-div-block`, `e-heading`, `e-paragraph`, `e-button`, `e-image` and the rest) and classic v3 widgets and containers. The free plugin also includes `wppilot/elementor-audit-atomic-readiness`, which reports how much of the site uses v4 atomic elements, and `wppilot/elementor-audit-output`, which scores how editable a page is. Full detail: [`docs/elementor-mcp.md`](docs/elementor-mcp.md).

**What Pro adds on top.** Composition: whole multi-page websites (`elementor-plan-site`, `elementor-build-site`, `elementor-publish-site`) undone as one change, design-spec roles and section grammars inside `elementor-build-page`, and `elementor-compile-spec` and `elementor-build-from-spec` turn a reproduction spec into global classes and a matching tree. Reuse: templates, theme parts and display conditions, popups, loop items, global classes, and v3 global colours and typography. Content: Elementor Pro forms and submissions, dynamic tags, interactions and site-wide custom code. Free can build and edit an Elementor page; Pro builds the whole website. [MCP for Elementor](https://gobuildwp.com/mcp-for-elementor)

## WooCommerce MCP

**Free:** 13 WooCommerce abilities, on WooCommerce 9.0 or newer. An agent can check the store setup, list and read products, variations, categories, tags and store settings, read orders and customers (these two also need `manage_woocommerce`), and edit one product's name, description, prices and stock. The edit saves through WooCommerce, so its lookup tables and caches follow, and it can be undone from the Changes screen.

**Pro** adds up to 112 more: creating, editing and deleting products, variations, attributes, categories, tags and shipping classes; bulk prices, stock, shipping and tax classes; catalogue checks (duplicate SKUs, incomplete products); order creation, items, notes, status and search, refund previews and order export; customers, reviews and downloadable-file access; shipping zones, tax rates, payment gateway, store and email settings; webhooks and product feeds; sales and product-performance reports for a date range; and WooCommerce Subscriptions, Bookings and Memberships when those extensions are active.

Every call is capability-checked against the connected WordPress user, so an agent connected as a shop manager cannot do what that account could not do by hand. Order status changes and anything touching money are classed destructive, so they need explicit confirmation and are recorded in the change ledger. Full detail: [`docs/woocommerce-mcp.md`](docs/woocommerce-mcp.md) · [MCP for WooCommerce](https://gobuildwp.com/mcp-for-woocommerce)

## Gutenberg MCP and block themes

Block editing is in the **free** plugin. An agent can read and write block-editor content, and stage changes as a pending batch. Core blocks are validated and serialised by the block editor's own JavaScript, so staged batches are finalised in a browser tab through the Block Editor Queue rather than written blind. The plugin says so instead of failing silently. One block can be changed by its path without resending the page, refused if it changed since the agent read it, and Markdown can be turned into native blocks.

On a block theme, the free block themes abilities edit Global Styles, templates and template parts (header, footer), the site's own patterns and block navigation menus through WordPress's own REST controllers, and every change can be undone. Block Notes let an agent leave a note on a block for a person and read the ones they resolved. Pro adds modules for GenerateBlocks, Kadence Blocks, Spectra and Spectra One. [MCP for Gutenberg](https://gobuildwp.com/mcp-for-gutenberg)

## Page builder MCP servers: Bricks, Divi, Beaver Builder, Oxygen, Breakdance, WPBakery, Etch and Mosaic

One endpoint covers every builder below, and each builder registers only when it is installed. A page builder does not store a page as HTML: it stores an element tree, references to shared classes and design tokens, template rules and dynamic bindings. Writing generated markup into that store is how a layout stops opening in its own editor, so GoBuildWP gives the agent each builder's own vocabulary instead.

| Builder | Abilities | Edition | Guide |
| --- | --- | --- | --- |
| **Elementor** | **24 free** + up to 66 Pro | Free and Pro | [MCP for Elementor](https://gobuildwp.com/mcp-for-elementor) |
| Etch | 60 | Pro | [MCP for Etch](https://gobuildwp.com/mcp-for-etch) |
| Bricks | 49 | Pro | [MCP for Bricks](https://gobuildwp.com/mcp-for-bricks) |
| Divi | 47 | Pro | [MCP for Divi](https://gobuildwp.com/mcp-for-divi) |
| Mosaic | 41 | Pro | [MCP for Mosaic](https://gobuildwp.com/mcp-for-mosaic) |
| Oxygen | 37 | Pro | [MCP for Oxygen](https://gobuildwp.com/mcp-for-oxygen) |
| Breakdance | 33 | Pro | [MCP for Breakdance](https://gobuildwp.com/mcp-for-breakdance) |
| Beaver Builder | 21 | Pro | [MCP for Beaver Builder](https://gobuildwp.com/mcp-for-beaver-builder) |
| WPBakery | 18 | Pro | [MCP for WPBakery](https://gobuildwp.com/mcp-for-wpbakery) |
| Flatsome UX Builder | 11 | Pro | [MCP for Flatsome](https://gobuildwp.com/mcp-for-flatsome) |

- **Bricks MCP**: patches the Bricks element tree in place with `bricks-patch-elements`, so a change to one section does not rewrite the page around it.
- **Divi MCP**: works with Divi modules and global presets (`divi-apply-global-preset`) rather than flattening a layout into shortcodes.
- **Beaver Builder MCP**: Beaver Builder keeps its layout in postmeta (`_fl_builder_data`), so HTML in `post_content` changes nothing a visitor sees. Pro reads and writes that store; Free recognises the builder and refuses the write.
- **Oxygen MCP**: Oxygen renders from a JSON element tree in postmeta and ignores `post_content`. Pro works against that tree.
- **WPBakery MCP**: WPBakery keeps its layout in `post_content` as nested shortcodes. Pro parses and edits those shortcodes instead of replacing the markup around them.
- **Breakdance, Etch and Mosaic MCP**: each exposes its own element model. Etch has the largest surface of any builder in Pro.

Where each builder keeps its layout, and what that means for an agent: [`docs/page-builder-mcp.md`](docs/page-builder-mcp.md).

## WordPress SEO with an AI agent

- **Free:** read and set one post's SEO title, meta description and robots in Yoast SEO, Rank Math, All in One SEO, SEOPress, The SEO Framework, Slim SEO and SmartCrawl. Each write goes through the plugin's own storage the way its editor does, and can be undone. Where a plugin cannot store something (Slim SEO has no follow flag; SEOPress has no per-post "force index"), the ability says so. The free content audit finds broken internal links, orphan pages, thin content, missing meta descriptions and structured-data problems across the site, `wppilot/list-structured-data` lists the JSON-LD one page serves, and the llms.txt kit serves a generated /llms.txt for AI search.
- **Pro:** `wppilot/structured-data-generate` builds JSON-LD for one post (Organization, LocalBusiness, Article, Product, FAQPage, BreadcrumbList or VacationRental) from the site's own data; while an SEO plugin prints its own, the markup is stored and the answer says so. Focus keywords, canonicals, social previews, schema, redirects and bulk SEO. `wppilot/content-fix-plan` turns audit findings into reviewable fixes (link retargets, redirects, related links for orphans, drafted meta descriptions), and `wppilot/content-fix-apply` applies only the items you choose, each as its own undoable change.
- **Pro, in the editor:** a [headline check](https://gobuildwp.com/wordpress-headline-analyzer) scores a title as you write. The score is a writing aid, not a ranking prediction, and its word lists are in English. Eight [SEO skills](https://gobuildwp.com/wordpress-seo-skills) give an AI app a tested order of work.
- **Cloud, from Care:** an SEO score per site from checks Cloud runs itself, Search Console clicks, impressions and Google AI views, a to-do list (pages losing clicks, pages competing with each other, searches just off page one), [keyword research](https://gobuildwp.com/cloud/keyword-research), daily rankings, indexing status, traffic alerts and a weekly email. Connect your own Google account once, or use each site's Site Kit.
- **Cloud, from Agency:** a [site audit](https://gobuildwp.com/cloud/site-audit) that visits pages the way a search engine does, title and description fixes a person approves, a daily SEO review, Core Web Vitals history, accessibility checks and [AI visibility](https://gobuildwp.com/cloud/ai-visibility) (whether ChatGPT, Claude and Gemini mention your brand).
- **Paid data stays yours:** live positions, difficulty, backlinks and Maps results are bought from a data provider with your own key, and you see the most a lookup can cost before it runs.

[WordPress AI SEO plugin](https://gobuildwp.com/wordpress-ai-seo-plugin) · [WordPress AI SEO automation](https://gobuildwp.com/wordpress-ai-seo-automation) · [Cloud SEO report](https://gobuildwp.com/cloud/seo-report)

## Visitor analytics and sales reports

These are GoBuildWP Pro features, each off until you turn it on where it records anything.

| Report | What it shows | Good to know |
| --- | --- | --- |
| **Insights** | 33 reports on visitors, pages, sources, campaigns, clicks, searches and form entries, with notes, CSV export, an email summary and page figures in the editor | Counted on your own site. No cookie, no stored address or browser name, consent mode included. Chosen pages can be left out |
| **Store** | 12 WooCommerce reports: products, categories, coupons, refunds, returning customers, abandoned carts and checkout steps | Recording carts is off by default. Above 5,000 orders in the period, reports that read each order cover the newest 5,000 and say so |
| **Sales** | Revenue, best sellers, payment methods, refunds, new and returning customers | Easy Digital Downloads, MemberPress, LifterLMS and GiveWP, one plugin or all together |
| **Ad conversions** | Purchases and leads sent to seven ad platforms, to five of them also from the server | Only with consent, once per event. Refunds are not reported |
| **Campaign links** | Tagged links with saved presets | Shows which email, ad or post brought a visitor |

Ask your AI app questions such as "which pages lost visitors this month?" or "which coupon cost us the most?" and it reads the same reports over MCP. On GoBuildWP Cloud (Care and up), [Cloud analytics](https://gobuildwp.com/cloud/analytics) shows visitors, conversions and sales for every site with Pro in one table, and keeps only daily totals.

[Analytics without cookies](https://gobuildwp.com/wordpress-analytics-without-cookies) · [Analytics for AI agents](https://gobuildwp.com/wordpress-analytics-mcp) · [WooCommerce reports](https://gobuildwp.com/woocommerce-reports) · [Sales reports](https://gobuildwp.com/wordpress-sales-reports) · [Conversion tracking](https://gobuildwp.com/wordpress-conversion-tracking)

## PageSpeed and site performance

- **Free:** `wppilot/pagespeed-check` runs Google PageSpeed Insights on any page of the site, mobile, desktop or both, and returns Lighthouse scores for performance, SEO, accessibility and best practices, lab metrics, Core Web Vitals field data and the opportunities that save the most time. No Google key is needed: Site Kit by Google answers when it can, GoBuildWP Cloud's proxy otherwise, and a key of your own is optional. Diagnostics include scoped performance checks.
- **Pro:** abilities for caching and optimization plugins (purge, read and change settings, warm and measure pages) and a PageSpeed fix loop: `wppilot/pagespeed-fix-plan` names the one cache setting that addresses the largest opportunity it can, and `wppilot/pagespeed-fix-step` applies that one setting with confirmation, purges, re-runs PageSpeed, and rolls the change back in the same call if the score dropped or something broke.

[WordPress AI speed optimization](https://gobuildwp.com/wordpress-ai-speed-optimization)

## WordPress security checks

- **Free:** configuration-security checks in Diagnostics, and read-only status from Wordfence and Solid Security: firewall mode, scan schedule and results, open findings by severity, and lockouts. IP addresses are reduced to their network, other people's logins are masked, and licence keys and secrets are never read. The site issues log records the PHP fatal errors behind "There has been a critical error on this website", and warnings, notices and deprecations, with the plugin or theme they came from. `gobuildwp/integrity-quick-check` compares core and WordPress.org plugin files with their published checksums. Email sent during agent work is held until a person sends it.
- **Pro:** `wppilot/security-harden-plan` proposes a hardening profile as current → proposed changes with reasons; `wppilot/security-apply-settings` applies it with confirmation, reads each setting back, runs checks before and after, and rolls everything back if a check regresses. Pro can also block and unblock IPs and start a scan.
- **Cloud Pro:** [Security Guardian](#gobuildwp-cloud-every-site-behind-one-mcp-link) matches every connected site against a daily vulnerability feed, runs scheduled integrity and malware scans on sites with Free 1.19.0 or newer, and applies human-approved, undoable fixes, website protection and virtual patches.

## Safe updates and backups

- **Free:** activate, deactivate and update plugins and themes with explicit confirmation. Activation, deactivation and theme switches can be rolled back; updates are recorded as not reversible, with how to undo them manually. Backup status and history come from UpdraftPlus, Duplicator, BackWPup and All-in-One WP Migration, with no archive paths, download links or storage credentials returned.
- **Pro:** `wppilot/safe-update` updates one plugin or theme at a time: it requires a recent successful backup (24 hours by default), zips a rollback copy, checks the site's pages before and after, and rolls back automatically when a page breaks. A safe update can be undone for 7 days. `wppilot/backup-trigger` starts a backup in UpdraftPlus, BackWPup or All-in-One WP Migration (Duplicator is read only), and `wppilot/backup-restore` asks All-in-One WP Migration's own restore to restore a listed backup, with confirmation. All-in-One WP Migration reserves restore for its Unlimited Extension, and a completed restore with that extension has not been verified yet. For UpdraftPlus, BackWPup and Duplicator the answer names the restore screen instead. An optional setting refuses destructive or critical calls until a fresh backup exists.
- **Pro Backup & Migrate:** its own backups (whole site, database or files) as protected `.gbw.zip` archives with a SHA-256 manifest and an optional encryption password; schedules from hourly to monthly with retention and a failure email; copies to S3-compatible storage, Google Cloud Storage, Dropbox, pCloud, SFTP or FTPS; a weekly test restore; restore with a serialized-safe URL search-replace; and moving a site to another server, directly through GoBuildWP Cloud or with a single-file Migrate Connector. **Staging** (`wppilot/staging-create`, `staging-diff`, `staging-push`) makes a copy, shows what changed and pushes it back. The free **Backups** screen shows what the site's backup plugin reports.
- **Free:** `wppilot/php-compat-check` lists read-only PHP upgrade hints for the active plugins and theme before you change PHP version.
- **Limits:** the free plugin makes no backups of its own. Starting a backup in a third-party backup plugin queues it there; it does not prove the backup completed or that it can be restored.

[WordPress AI safe updates](https://gobuildwp.com/wordpress-ai-safe-updates)

## GoBuildWP for ChatGPT: add it from the ChatGPT plugin directory

GoBuildWP is listed in the ChatGPT plugin directory, so you can add it to ChatGPT without Developer mode or a custom MCP URL. ChatGPT talks to [GoBuildWP Cloud](#gobuildwp-cloud-every-site-behind-one-mcp-link), and Cloud talks to the GoBuildWP plugin on each of your sites.

[![Add GoBuildWP to ChatGPT](https://img.shields.io/badge/Add_to-ChatGPT-6D28D9?style=for-the-badge)](https://chatgpt.com/plugins/plugin_asdk_app_6adbb21b3df48191bc9ee218927faf56)

1. **Add GoBuildWP in ChatGPT** from [the plugin directory](https://chatgpt.com/plugins/plugin_asdk_app_6adbb21b3df48191bc9ee218927faf56). On a business workspace, an admin may need to allow it first.
2. **Sign in to GoBuildWP Cloud** when ChatGPT asks, create a free account if you need one, and allow ChatGPT. Cloud Free covers up to 3 sites for one person.
3. **Connect a WordPress site.** Install the free plugin from this repository, then open **GoBuildWP → Connect → GoBuildWP Cloud** in wp-admin. Pick **Read only** to start, approve, and confirm back in WordPress.
4. **Ask in a chat.** Pick GoBuildWP and start with something small, such as a health check. ChatGPT lists your connected sites and works on the one you name.

The plugin ships with three skills that tell ChatGPT how to work safely on WordPress:

- **Connect your first site:** checks for connected sites, walks you through the wp-admin step and offers a read-only health check as the first job.
- **Review and undo changes:** lists recent changes newest first, explains a change before and after, and undoes the one you name when the site's change record marks it reversible.
- **One task across many sites:** on a Cloud plan that allows bulk work, runs a dry run first and shows which sites it would touch; nothing runs until you confirm, and each site's own approval rules still apply.

ChatGPT can only do what each site's connection allows: Read only stays read-only, and ChatGPT never receives your WordPress password. A custom connection through Developer mode, with the Cloud link or your site's own MCP URL, keeps working where your ChatGPT account allows one. Full guide: <https://gobuildwp.com/chatgpt>

## GoBuildWP Cloud: every site behind one MCP link

The free plugin connects one site directly. **GoBuildWP Cloud** is an optional hosted account at [app.gobuildwp.com](https://app.gobuildwp.com) that puts all your sites behind one MCP link, `https://app.gobuildwp.com/mcp`, so an AI app can list your sites, discover each site's tools (including Pro tools where Pro is installed), run them, review changes and undo them.

1. Install GoBuildWP 1.17 or newer on each site.
2. In wp-admin, open **GoBuildWP → Connect → GoBuildWP Cloud**, sign in or create a free account, and choose what Cloud may do on that site: **Read only** or **Production safe**. The site creates its own access token and sends it to Cloud server to server, so it never passes through a browser.
3. Add `https://app.gobuildwp.com/mcp` to your AI app once. ChatGPT, Claude, Claude Code, Cursor, VS Code Copilot, Codex, Gemini CLI, Antigravity, Devin Desktop, Zed, Kiro, JetBrains Junie, LM Studio and Goose sign in with OAuth; Cline, scripts and CI jobs use a personal access token.

**Each site stays the final authority.** Its safety profile, confirmations, change ledger and undo apply exactly as with a direct connection, and Cloud can never exceed the access the site granted. Disconnect from either side and the token is revoked.

Cloud has a free plan and four paid **Cloud Pro** plans, sold separately from the Pro plugin:

| | Free | Care | Agency | Agency Plus | Enterprise |
| --- | --- | --- | --- | --- | --- |
| Connected sites | 3 | 10 | 50 | 150 | 500 |
| Team seats | 1 | 2 | 5 | 15 | Unlimited |
| Single-site tools, change review and undo | Yes | Yes | Yes | Yes | Yes |
| Pending updates and backup status (sites on Free 1.18.0+) | Yes | Yes | Yes | Yes | Yes |
| Start and schedule updates and backups, bulk actions with a dry run, safety policies pushed to sites | — | Yes | Yes | Yes | Yes |
| Site Rescue: diagnose and recover a broken site | — | Yes | Yes | Yes | Yes |
| SEO score per site, Search Console, to-do list, keyword research, rankings, indexing status | — | Yes | Yes | Yes | Yes |
| Visitors, conversions and sales for every site (needs Pro on the site) | — | Yes | Yes | Yes | Yes |
| Site audit, title and description fixes, daily SEO review, Core Web Vitals history, AI visibility | — | — | Yes | Yes | Yes |
| Security Guardian: vulnerability counts | Yes | Yes | Yes | Yes | Yes |
| Security Guardian: findings, integrity and malware scans, protection, virtual patches, security tools over MCP (read) | — | Yes | Yes | Yes | Yes |
| Scheduled security scans | — | Weekly | Daily | Daily | Hourly |
| Fix actions | — | Quarantine a file | All | All | All |
| Cloud browser checks, 1-minute uptime, Cloudflare edge firewall, AI cleanups | — | — | Yes (5 cleanups/month) | Yes (20/month) | Yes (100/month) |
| Security writes over MCP | — | — | Yes | Yes | Yes |
| Alerts | Dashboard | + Email | + Slack, Teams, webhook | + Slack, Teams, webhook | + priority alerts |
| Client reports | — | Basic | White label | White label, emailed automatically | Client portal |
| Single sign-on (SSO) | — | — | — | — | Yes |

Care has a 14-day trial. Pro plugin licences bought before Cloud Pro launched keep the Cloud features they had (updates, bulk actions, policies, SEO report) until their current term ends; lifetime licences keep them for 12 months. A Pro plugin licence never includes Security Guardian.

**Security Guardian** matches every connected site's plugins, themes and WordPress version against a daily vulnerability feed, so one new advisory shows every affected site without a rescan. Sites on Free 1.19.0 or newer also run background file-integrity and malware scans, and every fix goes through a human approval in Cloud and can be undone. **Site Rescue** finds why a site is down or erroring and walks through a reversible recovery.

**Your AI app can use Cloud's own tools too**, not only each site's: SEO, analytics, security, health and agency operations are listed in the [Cloud tools reference](https://gobuildwp.com/docs/reference/cloud-tools).

[Plans and prices](https://gobuildwp.com/cloud) · [Sign up](https://app.gobuildwp.com/register)

## GoBuildWP Pro integrations

[GoBuildWP Pro](https://gobuildwp.com/pro) adds plugin-aware abilities across 124 integration families: typed operations that understand each plugin's own data model rather than writing generic content. Modules load only when their plugin is detected, and each loads in isolation, so a missing or broken plugin cannot stop the rest from registering. GoBuildWP Pro 1.20.0 can register up to 1,622 abilities of its own on top of the free plugin's 283, though a site sees only those for the plugins it runs.

**Integrations**

- **Page builders** (483 abilities): Elementor, Bricks, Bricksforge, Breakdance, Divi, Oxygen, Beaver Builder, WPBakery, Etch, Mosaic, Avada, Flatsome UX Builder, BeBuilder (Betheme), Thrive Architect, Brizy, Elementor addon packs; builder-to-builder conversion and HTML import
- **Blocks and themes** (179): GenerateBlocks, Kadence Blocks, Spectra, Spectra One, Stackable, GreenShift, Otter Blocks, Astra, GeneratePress, Kadence and its pattern library, OceanWP, Blocksy, Ollie, Uncode, Neve and WoodMart (Customizer settings), Kirki, Voxel and MyListing (read), TablePress, a draft-theme sandbox
- **Commerce and code** (215): WooCommerce with Subscriptions, Bookings and Memberships, WooCommerce and Store reports, sales reports for four more plugins, CartFlows, FunnelKit, FluentCart, SureCart, Easy Digital Downloads, MemberPress, AffiliateWP, Amelia, Code Snippets, Dynamic Shortcodes
- **Forms** (190): WPForms, Gravity Forms, Fluent Forms, Formidable Forms, Contact Form 7, Ninja Forms, Forminator, WS Form, SureForms, MetForm, Everest Forms, Flamingo, Ultimate Member, notification recipients and form tests
- **SEO** (82): Yoast SEO, Rank Math, All in One SEO, SEOPress, The SEO Framework, Slim SEO, SmartCrawl, SureRank, Redirection, Site Kit by Google, bulk SEO meta, Visibility, structured data, content-fix plans, headline check, campaign links
- **Custom data** (157): Advanced Custom Fields, ACPT, Admin and Site Enhancements, JetEngine and Crocoblock, Meta Box, Pods, Custom Post Type UI, bulk field values
- **Multilingual** (43): WPML, Polylang, Weglot, TranslatePress
- **Operations** (213): Insights visitor analytics, ad conversions, Backup & Migrate, staging, safe updates with plugin version rollback, backup plugins (UpdraftPlus, BackWPup, All-in-One WP Migration), security hardening, Wordfence, Sucuri and Jetpack Protect (read), caching and PageSpeed fixes, LiteSpeed Cache, WP Mail SMTP, FluentSMTP, FluentCRM, MailPoet and CRM email sends, The Events Calendar, Events Manager, Paid Memberships Pro, Tutor LMS, LifterLMS, GiveWP, BuddyPress, content mirror and signed sync between paired sites, static export, stock images, reusable ability recipes, brand guard, a client handoff document
- **Core** (52): native websites, the widget and block Code Builder, brand kit, animations, agent memory, Ghost Mode, the approval queue

**Beyond abilities**

- **Design and review**: 300 industry design briefs, Design Studio reviews of the rendered page, page designs, theme templates with display conditions, Site Parts, split tests, working copies of a live page, client preview links without a login with client page notes, element visibility rules, breakpoint review, Word document import, a frontend editor for text, images and links on the live page
- **Static export**: a static copy of the site, deployed to Netlify, Vercel or Cloudflare Pages
- **Control**: approval queue with email notification, guardrails, a fresh-backup gate, per-person Chat token limits, Ghost Mode, white label for Unlimited Sites licences, Site Rescue for GoBuildWP Cloud, MCP Apps cards (approval, diff, before and after, search-replace), integration health reporting (which modules loaded, which were skipped, and why), and 114 plugin-aware skills

How these counts are made: each group lists the distinct `wppilot/` names that Pro 1.20.0's source passes to `wp_register_ability`, assigned to the group its manifest (`includes/wppilot-manifest.php`) gives the integration, leaving out names the free plugin also registers. Design Studio (7) and integration health (1) are outside the manifest groups. Some abilities register only when a feature is present (Elementor Pro, a WooCommerce extension, Elementor 4), so a site usually sees fewer.

> GoBuildWP Pro is a commercial plugin and is not distributed from this repository.

## Safety: permissions, safety profiles, approvals and undo

### Permissions

Every call runs as a WordPress user and is checked against that user's capabilities, read from each post type's and taxonomy's own capability object. On top of that, individual abilities can be switched off, any ability can be set to always require confirmation or a minimum safety profile, and writes are rate-limited per credential.

### Safety profiles

| Profile | What it allows |
| --- | --- |
| **Read Only** | Discovery and inspection. Every state-changing ability is blocked. |
| **Production Safe** (default) | Normal content, design, SEO, forms and commerce work, plus plugin activation and updates with confirmation. Blocks raw PHP, WP-CLI, filesystem, database, plugin and theme installation and deletion, and temporary admin access. |
| **Developer Full Access** | Every enabled ability, including privileged surfaces. Critical calls still require explicit confirmation. Intended for development and staging sites. |

### Confirmation and approval modes

Destructive and critical calls need explicit confirmation. **Settings → Confirmation → Confirmation mode** decides what counts:

- **Agent flag** (default): the model sends `confirm: true`.
- **A person approves**: `confirm` from the model is not enough. The person approves the exact call in their MCP client (form elicitation on the `2026-07-28` revision) or on a one-time wp-admin link that shows the ability, the account and the exact input. Each change records how it was confirmed.

Writes made through other plugins' MCP abilities (Elementor's and WooCommerce's own MCP servers among them) are recorded in GoBuildWP's change log too, and an optional setting asks for approval before they run. Pro adds an **approval queue** that holds an agent's write until a person approves it, with email notification; the agent receives a structured "pending" response, not a false success.

### Change ledger and undo

Every supported write is recorded in a redacted change ledger, attributed to the agent behind it (the OAuth client or application-password credential, plus the client name), not only to the WordPress user. A write made in wp-admin, WP-CLI or cron is recorded as `direct`.

**GoBuildWP → Changes** lists every change, filters by ability, agent, date and status, and undoes one change, one batch, or everything a filter shows. `wppilot/undo-session` takes back everything one agent session did, newest first, verifying each change against its before-image; `wppilot/redo-session` puts it back under the same checks, and `wppilot/list-sessions` shows what undo and redo would do now.

### What undo cannot do

- Only operations with a registered restore strategy can be undone. Others, such as plugin installs, updates and deletions, permanently deleted comments and started backups, are recorded as irreversible, and say why.
- Session undo refuses, without touching anything, when something else changed a target after the agent did, and names the conflict.
- Session undo stops at the first change that fails verification and reports what was undone, what failed and what was not attempted. A change that cannot be undone is listed, never silently skipped.
- Before-images stop after 1 MB per call; later items in that call say plainly that none was kept.
- Cancelling an MCP task does not undo writes it already completed. A Pro safe update can be undone for 7 days.

More: [`docs/SAFETY.md`](docs/SAFETY.md).

## FAQ

**What is a WordPress MCP server, and is this a server or a client?**
A server. Your site exposes typed WordPress abilities over MCP at `https://example.com/wp-json/mcp/wppilot`, and the AI client you already use connects to it. No model is bundled and no AI key is stored; the client brings its own model access.

**Do I need an OpenAI or Anthropic API key?**
No. Claude, ChatGPT, Cursor and the other clients use their own model access. Only the optional in-admin GoBuildWP Chat uses an AI provider configured on your WordPress site.

**Is there a free Elementor MCP server?**
Yes. This plugin registers 24 Elementor abilities as soon as Elementor 3.6 or newer is active, with no licence and no Pro install, including building a whole page in one call and Elementor 4 global variables. Pro adds whole multi-page websites, design specs, templates and theme parts, popups, loops, forms, dynamic tags and global classes.

**Can an agent build a whole Elementor page with the free plugin?**
Yes. `wppilot/elementor-build-page` builds a whole page from one description, checked before anything is written and undoable as one change. You can also work one element at a time with `elementor-add-element`, `elementor-edit-element` and `elementor-set-content`. Building from a design spec (`elementor-build-from-spec`) and whole multi-page sites are Pro.

**What about Bricks, Divi, Beaver Builder, Oxygen, Breakdance, WPBakery, Etch, Mosaic and Flatsome?**
Those are GoBuildWP Pro, on the same endpoint. The builder must be installed on the site.

**Is there a WooCommerce MCP server?**
Yes. Free reads the catalogue, store settings, orders and customers and edits one product's basics with undo. Pro adds product creation, orders, refunds, coupons, bulk changes and reports.

**Can an AI agent read my analytics?**
With GoBuildWP Pro, yes: visitor, WooCommerce and sales reports counted on your own site. With GoBuildWP Cloud from the Care plan, also Search Console figures. The free plugin has no visitor counter.

**Is it safe to point an agent at a production site?**
That is what the safety model is for. Start on Read Only and verify one call before allowing writes. Production Safe blocks raw PHP, WP-CLI, filesystem, database and extension installation; destructive calls need confirmation, optionally from a person; WordPress capabilities still apply; and supported changes can be undone.

**Do I need Pro or Cloud?**
No. The free plugin is a complete WordPress MCP server with 283 abilities and needs no licence, activation key or account. Pro and Cloud are optional.

**How does it relate to the WordPress Abilities API and the MCP Adapter?**
It is built on both. Abilities are registered through the Abilities API, and the MCP Adapter is bundled to serve the legacy protocol revision. GoBuildWP adds authentication, safety profiles, confirmation gates, rate limiting, the change ledger with undo, and the abilities themselves.

**Is it on WordPress.org?**
Not currently. Install `gobuildwp.zip` from [Releases](https://github.com/gobuildwp/wordpress-mcp-ai-gobuildwp/releases). GoBuildWP Pro is sold at gobuildwp.com.

**Why do the CLI, endpoints and ability names still say `wppilot`?**
They are the plugin's internal identifiers (`wppilot/*` abilities, `wp wppilot`, `/wp-json/mcp/wppilot`) and were kept on purpose, so existing client configurations, scripts and installs keep working after the rename.

## Requirements

- WordPress 6.9 or newer, tested up to WordPress 7.2
- PHP 8.0 or newer
- HTTPS for any remotely reachable connection; hosted web clients cannot reach `localhost`
- Elementor abilities: Elementor 3.6 or newer, registered only while it is active. Elementor 4.0 or newer also unlocks the atomic style schema and global classes. Elementor Pro is not required for the free Elementor abilities.
- WooCommerce abilities: WooCommerce 9.0 or newer
- GoBuildWP Pro: GoBuildWP Free 1.18.1 or newer and an active Pro licence or trial
- GoBuildWP Cloud: GoBuildWP 1.17 or newer on each site (1.18.0 or newer for update and backup reporting)
- GoBuildWP Chat (optional): WordPress 7.0 and an AI provider configured through the WordPress AI Client

## Privacy

The MCP endpoint is self-hosted, and a direct connection has no GoBuildWP relay. **GoBuildWP Cloud is optional.** Only if you connect a site does it share its URL, name, versions and status with app.gobuildwp.com; Cloud stores that site's access token encrypted, and AI calls made through Cloud pass through it (Cloud logs the tool name, site, outcome and time, not page content). A site connected by an older version keeps reporting to the service's former domain until it reconnects, as described in `readme.txt`.

The PageSpeed check sends the tested page address and this site's address to GoBuildWP Cloud (or straight to Google PageSpeed Insights) when Site Kit cannot answer, even if the site is not connected to Cloud. The design preview loads chosen fonts from Google Fonts. Update checks go to gobuildwp.com and send only the plugin version. When GoBuildWP Chat is used, WordPress sends the conversation, selected attachments, site instructions, tool definitions and relevant tool results to the AI provider you configured. Every external service is listed in the *External services* section of [`readme.txt`](readme.txt). Suggested policy text is in **Settings → Privacy → Policy Guide**.

## Documentation

| Guide | |
| --- | --- |
| Getting started | <https://gobuildwp.com/docs/getting-started> |
| Connect an AI client | <https://gobuildwp.com/docs/connect-ai-client> |
| OAuth 2.1 setup | <https://gobuildwp.com/docs/oauth-setup> |
| Application Passwords | <https://gobuildwp.com/docs/application-passwords> |
| Safety profiles | <https://gobuildwp.com/docs/safety-profiles> |
| Page builder workflows | <https://gobuildwp.com/docs/page-builder-workflows> |
| Change ledger and rollback | <https://gobuildwp.com/docs/change-ledger-and-rollback> |
| Site analytics in Cloud | <https://gobuildwp.com/docs/cloud-site-analytics> |
| Site audit in Cloud | <https://gobuildwp.com/docs/cloud-site-audit> |
| Keyword research in Cloud | <https://gobuildwp.com/docs/cloud-keyword-research> |
| Cloud tools reference | <https://gobuildwp.com/docs/reference/cloud-tools> |
| Troubleshooting | <https://gobuildwp.com/docs/troubleshooting> |

In this repository:

| Document | What it covers |
| --- | --- |
| [`docs/wordpress-mcp.md`](docs/wordpress-mcp.md) | The WordPress MCP server: endpoints, protocol revisions, discovery, MCP Tasks. |
| [`docs/elementor-mcp.md`](docs/elementor-mcp.md) | The free Elementor MCP surface, the v3 and v4 element models, a read-before-write sequence. |
| [`docs/page-builder-mcp.md`](docs/page-builder-mcp.md) | Where each page builder stores a layout, and why an MCP server has to speak that store. |
| [`docs/woocommerce-mcp.md`](docs/woocommerce-mcp.md) | WooCommerce over MCP: capability checks, destructive classification, order and money handling. |
| [`docs/ai-client-compatibility.md`](docs/ai-client-compatibility.md) | Which AI clients connect how, and what each one needs. |
| [`docs/ARCHITECTURE.md`](docs/ARCHITECTURE.md) | Request lifecycle, ability registration, where the code lives. |
| [`docs/SAFETY.md`](docs/SAFETY.md) | Safety profiles, confirmation gates, rate limits, the change ledger. |

Index: [`docs/README.md`](docs/README.md)

## Support

- Connection problems: **GoBuildWP → Diagnostics** runs the checks a client runs and usually names the fix. See [troubleshooting](https://gobuildwp.com/docs/troubleshooting).
- Bugs, client connection reports and integration requests: [GitHub issues](https://github.com/gobuildwp/wordpress-mcp-ai-gobuildwp/issues).
- Help and Pro or Cloud questions: <https://gobuildwp.com/support>.
- Releases and build demos: [@gobuildwp on X](https://x.com/gobuildwp).

## Contributing

Pull requests are welcome. Read [CONTRIBUTING.md](CONTRIBUTING.md) first: it covers what to check before opening an issue, what is likely to be accepted, and how to run the tests.

## Security

Report suspected vulnerabilities privately; see [SECURITY.md](SECURITY.md). Do not open a public issue for a vulnerability, and never include production credentials or customer data.

## Licence

GPL-2.0-or-later. See [LICENSE](LICENSE) and [`LICENSES/`](LICENSES) for the full SPDX texts.
