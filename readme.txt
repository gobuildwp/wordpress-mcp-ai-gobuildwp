=== GoBuildWP ===
Contributors: gobuildwp
Tags: mcp, ai, claude, elementor, agent
Requires at least: 6.9
Tested up to: 7.2
Requires PHP: 8.0
Stable tag: 1.29.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Connect Claude, Cursor, Codex and other AI clients to your WordPress site over MCP, with safety profiles you control.

== Description ==

GoBuildWP turns your WordPress site into an MCP (Model Context Protocol) server, so the AI client you already use can build in it directly instead of handing you code to paste. Pages, block-editor content, Elementor layouts, menus, taxonomies, media, SEO metadata: one prompt from you becomes hundreds of typed calls from the agent, each checked against your WordPress capabilities before it runs.

It is built on the WordPress Abilities API and the official MCP Adapter, and it ships a compact tool set for discovery, inspection and execution rather than a sprawl of one-off endpoints.

= Elementor editing, in the free plugin =

If Elementor is active, GoBuildWP registers Elementor abilities alongside the WordPress ones. An agent can read a document's element tree, discover the widgets and atomic style properties this install actually offers, build a whole page from one description, add, edit, move, duplicate, reorder and delete elements, read and write page settings, and manage Elementor 4 global colour, font and size variables.

It works on the element tree in postmeta, which is where an Elementor page actually lives; writing generated HTML into the post content changes nothing a visitor sees, and GoBuildWP refuses that write by name rather than reporting a success. Both element models are supported: v4 atomic elements with the atomic style schema, and classic v3 widgets and containers.

Nothing needs configuring. The abilities appear when Elementor 3.6 or newer is active and stay absent otherwise, so an agent is never offered a tool that cannot work here. Elementor Pro is not required.

Whole multi-page websites, design specs, templates and theme parts, popups, loops, forms, dynamic tags and global classes are GoBuildWP Pro.

A prompt library ships in wp-admin: ten complete landing-page briefs, one per industry, each with its own palette, type pairing, design signature and content facts, so a bakery and a law firm do not come out as the same page. Choose Elementor or the block editor on the screen and the brief is written for it.

Full documentation is at [gobuildwp.com](https://gobuildwp.com/docs).

= You decide what agents may do =

Every remote call is checked against a safety profile before it runs, on the server, for MCP and REST alike:

* **Production Safe**, the default. Content and configuration work, no raw code execution.
* **Read Only**. Agents can look and report, and change nothing.
* **Developer Full Access**: adds PHP execution, WP-CLI, filesystem and database access. Intended for development and staging sites.

Destructive and critical operations require an explicit confirmation flag on top of the profile, and supported changes are recorded in a redacted change ledger you can roll back.

= Three ways to connect =

* **OAuth 2.1** with PKCE, sign in through the browser, no password pasted into a config file. Client ID Metadata Documents are the preferred registration mechanism, with dynamic client registration kept for clients that do not support them.
* **Application passwords**, for clients that do not run an OAuth flow.
* **Access tokens**, a long-lived bearer token for callers that have no browser at all: the Claude Messages API MCP connector, the OpenAI Responses API, cron jobs, automation platforms and scripts. Created with an optional expiry, shown once, stored only as a digest, and revocable one at a time.

Both MCP protocol revisions are served during the migration window: the stateless `2026-07-28` and the session-based `2025-11-25`. Existing clients keep working and do not need to reconnect.

Either way, GoBuildWP generates the exact configuration for your client and shows you where to put it.

= Clients it generates configuration for =

**Editors and CLIs:** Claude Code, Claude Desktop, Codex CLI, the Codex desktop app, Cursor, VS Code, GitHub Copilot, Factory Droid, Antigravity CLI, Antigravity IDE, Devin Desktop (formerly Windsurf), Zed, Cline, Roo Code, Kilo Code, Amazon Q, OpenCode, OpenClaw, Kimi Code CLI, Qwen Code, Gemini CLI and ZCode (GLM).

**Web apps**, each with its own walkthrough: Claude on the web, ChatGPT, Perplexity, Mistral Le Chat and Manus. Every one adds this site from its own settings screen, and GoBuildWP tells you which credential that app accepts — four of the five can take an access token instead of signing in.

**Anything else that speaks HTTP:** the Claude Messages API MCP connector, the OpenAI Responses API, and plain curl.

Every client's snippet is written in the shape that client actually parses. The field names disagree more than they should — VS Code nests servers under "servers", Antigravity and Devin Desktop want "serverUrl", Qwen Code and Gemini CLI want "httpUrl", Cline spells the transport "streamableHttp" where Roo Code spells it "streamable-http" and OpenClaw wants a "transport" field, OpenCode and Kilo Code nest servers under "mcp", Codex uses TOML — and a snippet copied from the wrong client's documentation often parses cleanly and then connects to nothing.

= Or let your AI set it up =

Every connection method also offers its setup as a ready-made prompt for an AI coding agent, carrying the server name, the URL, the exact snippet, the file it belongs in, and the rules that stop an agent inventing a transport that was never mentioned. Paste it into the agent already open next to WordPress.

= See what is connected =

The Dashboard screen names the AI clients actually talking to your site, identified by what each one reported when it connected, not by a label you typed, along with how it authenticated, when it first and last called, and how many requests it has made.

= Also included =

* Per-credential rate limiting on writes, with read-only abilities exempt.
* Typed design-library, Gutenberg staging, diagnostics, skills, change-ledger, file and developer operations, with every ability individually switchable.
* Skills and site-wide instructions, so agents start with your context rather than guessing.
* A sandbox for agent-authored PHP, isolated behind directory guards.
* Two-factor login: authenticator-app codes and one-time backup codes after the password, set up from the user's profile, with an optional policy that requires it for chosen roles.
* A diagnostics screen that probes the connection the way a client does and names what to fix.
* A Home screen that lists what needs attention, and an admin bar switch that turns agent access on or off in one click.
* A Backups screen that shows what your backup plugin reports. GoBuildWP makes no backups itself.
* MCP tool presets that limit what agents see and run to a read-only, SEO, WooCommerce, design, security or backup set.
* White-labeling: rename GoBuildWP in wp-admin and hide its Plugins rows and upgrade links.
* wp-admin in English, Spanish, German, French, Japanese, Brazilian Portuguese and Italian. Agents always read English.

= External services =

The MCP endpoint runs on your own site. An AI client you connect directly talks to it without any GoBuildWP server in between. Requests that WordPress makes without setting its own user agent identify the site the way WordPress always does (`WordPress/<version>; <site address>`).

**AI provider (GoBuildWP Chat).** When you use Chat, WordPress sends the conversation history, selected attachments, the instructions Chat starts with, tool definitions and relevant tool results to the AI provider and model you selected through the WordPress AI Client, which may also ask that provider which models are available. That provider is an external service and its own terms and privacy policy apply. GoBuildWP adds suggested text to WordPress's Privacy Policy Guide and integrates with the personal-data export and erase tools.

**Other Chat providers.** Chat can also use DeepSeek (api.deepseek.com), Moonshot AI (api.moonshot.ai) and Z.ai (api.z.ai), but only once an API key for that provider is configured on the site; the same conversation data is then sent to the provider you pick, under its own terms and privacy policy. Ollama and LM Studio are reached only on this server (127.0.0.1), and GoBuildWP checks them for available models while Chat is in use. When Chat's web-page tool is used, the site fetches the public page the model asked for (private and local addresses are refused) with WordPress's default user agent, and keeps at most 256 KB of it.

**WordPress.org.** Searching for plugins and themes, reading one in detail, installing one and updating one go through WordPress's own plugins_api, themes_api and update functions, which contact api.wordpress.org and download packages from downloads.wordpress.org exactly as the Plugins and Themes screens do. The Connection Doctor (GoBuildWP > Diagnostics, or its ability) sends one HEAD request to api.wordpress.org and reads only the Date header, to check this server's clock. WordPress.org's privacy policy: https://wordpress.org/about/privacy/.

**Openverse.** The stock-image search ability queries Openverse (api.openverse.org), WordPress.org's openly-licensed media search, only when an agent calls it. The search terms and filters are sent, with a user agent naming GoBuildWP but not your site; no account or API key is involved. Openverse is operated by the WordPress.org project and its own terms apply: https://docs.openverse.org/terms_of_service.html.

**Addresses an agent supplies.** Importing media from a URL downloads that file from wherever it is hosted. The rendered-page check can fetch a page an agent names, including one on another site, and up to 12 stylesheets from that page's own host. The content audit's external-link check, off unless an agent asks for it (or a saved scheduled audit includes it), sends a HEAD request (or a GET limited to 2 KB if HEAD is refused) to at most 50 distinct links found in your posts, with a user agent that names your site. Only the status code and redirect target are kept.

**OAuth client metadata.** When an AI client connects with OAuth and identifies itself with an HTTPS client ID, your site fetches that client's metadata document from the client's own address (for example Claude's or ChatGPT's), at most 64 KB, and caches it for an hour. Nothing about your site other than the WordPress user agent is sent.

**GoBuildWP Cloud (app.gobuildwp.com)** is optional and is contacted only after an administrator connects the site under **GoBuildWP > Connect > GoBuildWP Cloud**. Connecting sends your browser to app.gobuildwp.com with this site's address and name; the site then sends a one-time pairing code and verifier, its address, the GoBuildWP, WordPress, PHP and GoBuildWP Pro versions, its public signing key, and an access token that GoBuildWP creates for the Cloud with the access level you confirm. While connected, the site sends a signed heartbeat once an hour and after GoBuildWP is updated (versions, safety profile and site address), a signed check-in within about 30 seconds of a plugin, theme or core update, a plugin or theme being installed, activated, deactivated, deleted or switched, a backup finishing or failing (UpdraftPlus, BackWPup, Duplicator) or a Site Kit connection change (the check-in names only the kind of event), and a signed notice when you disconnect. The Cloud can also read a status summary from this site through that token: the versions and safety profile, plugins, themes and core with pending updates (name, file or folder, current and new version), backup plugin status (which plugin, whether a backup can be started or is running, the newest backup time, with file names and paths removed), the safety settings the Cloud may manage, and a summary of recent site issues: counts and up to ten entries, each with the first line of a PHP fatal error message (likely credentials masked, at most 300 characters), the file path relative to WordPress, the line, the plugin or theme it belongs to, and the request path without its query string. The Cloud can also read and set this site's white-label settings and its MCP tool preset, site-wide or for one access token. If you allow it on the same screen (off by default), the Cloud can push a safety policy that tightens, or with a second opt-in also loosens, the safety profile, approval mode and switched-off abilities; it can never set Developer Full Access. The Cloud calls this site's MCP endpoint with the token on behalf of the AI clients in your workspace, through the same safety profile, confirmations and change log as any other client. These base heartbeat and status messages from the plugin to the Cloud contain no usernames, email addresses, user IDs, or post or page content or titles; posts, users and other content reach the Cloud only when an AI client in your workspace asks for them, within the access you granted, or when you explicitly enable an optional Cloud Pro feature below. Optional Cloud Pro features (off-site WordPress activity log — which transmits event summaries including WordPress login/user ID and post titles for audited actions; on-demand autoload and plugin-hook profiler; frontend visitor AI concierge widget and public published post/page/product sync; and Agentic Commerce `/.well-known/ucp` + WebMCP public catalog sync) stay completely dormant until explicitly enabled from an active paid GoBuildWP Cloud Pro workspace, never transmit passwords, raw IP addresses, option secrets, or customer billing PII, and turn off automatically if Cloud Pro is disabled or the site is unlinked. Disconnecting revokes the token. A site connected by an older version keeps sending to the address it was connected through, the service's former domain app.wppilot.co, which reaches the same service, until it is disconnected and connected again. Terms: https://gobuildwp.com/terms. Privacy policy: https://gobuildwp.com/privacy.

The PageSpeed check ability runs only when an agent calls it, and tests only pages of this site. It first uses Google Site Kit if that plugin's PageSpeed module is connected and readable by the user. Otherwise it sends the page address, the mobile or desktop strategy and this site's home address to GoBuildWP Cloud (app.gobuildwp.com/api/pagespeed/v1/run), which asks Google PageSpeed Insights and returns the result; this happens whether or not the site is connected to the Cloud, and a connected site signs the request (adding its site ID). If the Cloud cannot answer, the page address and strategy are sent to Google PageSpeed Insights (www.googleapis.com) directly, first with your own API key if you saved one, then without a key. Results are kept on the site for 15 minutes. Google's terms (https://developers.google.com/terms) and privacy policy (https://policies.google.com/privacy) apply to that request. No content, usernames or email addresses are sent.

**Google Fonts.** When a design's heading or body font is not installed on your computer, the design preview in the admin offers a "Preview with Google Fonts" button. Only if you press it does your browser load that font from Google Fonts (fonts.googleapis.com and fonts.gstatic.com), sending your IP address and browser details to Google. Google Fonts' privacy information: https://developers.google.com/fonts/faq/privacy.

GoBuildWP is distributed from gobuildwp.com and GitHub releases, not the WordPress.org directory, so it checks gobuildwp.com for plugin updates rather than the directory API. The update check sends the plugin version, and WordPress's default user agent with the WordPress version and site address. We count active installs from it and keep the site address only as a one-way code.

Builds downloaded from gobuildwp.com can send anonymous usage data to gobuildwp.com once a day, but only if you say yes to the question on GoBuildWP's own screens or switch it on under **GoBuildWP > Settings > Anonymous usage reporting**. It is off until then, and no answer means nothing is sent. Switching it back off also asks us to delete what was already collected. When on, it sends a random install ID, this site's URL, the GoBuildWP, GoBuildWP Pro, WordPress and PHP versions, your locale, whether the site is a multisite, your safety profile, whether AI abilities are switched on, and how many connections exist. With the second switch, which the same question covers, it also sends per day the name of each GoBuildWP tool used, the kind of AI app, how often, and the type of error when it failed. It never sends usernames, email addresses, page or post content, error messages, or anything an agent was asked or changed. Reports are kept in detail for 90 days and then reduced to daily totals; an install that stops reporting for 400 days is deleted.

== Installation ==

1. Install and activate GoBuildWP.
2. Open **GoBuildWP → Connect** and turn on AI abilities.
3. Choose a safety profile. Production Safe is the default and is the right choice for a live site.
4. Pick your authentication method and your AI client, then copy the generated configuration into it.
5. Use the client once. **GoBuildWP → Dashboard** will show it connected.

If something does not work, **GoBuildWP → Diagnostics** runs the same checks a client does and tells you what to fix.

== Frequently Asked Questions ==

= Is it safe to run this on a production site? =

On the default Production Safe profile, agents can work with content and configuration but cannot execute code, reach the filesystem, or query the database. Every call is capability-checked against the logged-in user, so an agent can never do more than the account it is connected as.

Developer Full Access is a different matter: it grants PHP execution, WP-CLI and filesystem access. Use it on development and staging sites.

= Do I need an OpenAI or Anthropic API key? =

No. GoBuildWP is the server. Your AI client, Claude, Cursor, Codex or another, connects to it, and that client handles its own model access.

= Which WordPress and PHP versions are required? =

The MCP server requires WordPress 6.9 or newer and PHP 8.0 or newer, and is tested against WordPress 7.2. GoBuildWP Chat additionally requires WordPress 7.0 or newer and a configured AI provider; on WordPress 6.9 the MCP server continues to work while Chat reports that it is unavailable.

= Can I control which abilities are exposed? =

Yes. **GoBuildWP → Abilities** lists every registered ability, grouped by provider, and each one can be switched off individually. Disabled abilities disappear from discovery and cannot be executed.

= Can an agent edit an Elementor page without Pro? =

Yes. Twenty-four Elementor abilities ship in this plugin and register themselves as soon as Elementor 3.6 or newer is active: read the document, inspect the widget and style schemas, build a whole page from one description, add, edit, move, duplicate, reorder and delete elements, read and write page settings, and manage Elementor 4 global variables. The design system is here too, so the agent has a palette, type and spacing ladders and a set of compositions to build against.

What Pro adds is the website layer: whole multi-page sites planned, built and published as one job, pages built from a reproduction spec, templates and theme parts, display conditions, popups, loops, Elementor Pro forms, dynamic tags, interactions and global classes. Free can build and edit an Elementor page; Pro builds the whole website.

= What does GoBuildWP Pro add? =

Pro is for the plugins your site adds on top of WordPress: WooCommerce, page builders, forms, SEO suites, custom fields, themes, LMS, membership and multilingual tools. It also adds its own backups with off-site storage and site moves, staging, safe updates with rollback, static export, persistent memory across conversations, an approval queue, guardrails, client preview links, and white label for Unlimited Sites licences. It is a separate paid plugin from gobuildwp.com and is not required.

WordPress itself is Free. Content, taxonomies, media, comments, revisions, menus, user reads and the allowlisted settings surface are all in this plugin and need no licence, entitlement service or Pro install.

= Which WordPress operations work without Pro? =

* Posts, pages and public custom post types: list, search, read, create, update, trash, restore, and permanently delete with explicit confirmation.
* Categories, tags and other public taxonomies: discover, list, read, create, update, delete with confirmation, and assign to content.
* Media: list, read, import from a URL, update metadata and alt text, set and clear featured images, attach and detach, and delete with confirmation.
* Comments: list, read, reply, edit, approve, hold, spam, unspam, trash, restore, and delete with confirmation.
* Revisions: list with autosaves distinguished, read against the live post, and restore.
* Menus: create, rename, delete, add and remove items, reorder, and assign to the theme's navigation locations.
* Users, privacy-minimized reads.
* Site information and an explicit settings allowlist.
* Plugins and themes: search the WordPress.org directory, read one in detail, activate, deactivate, update, and switch themes. Installing and deleting are Developer Full Access only, because they write executable code to the server.

New content is created as a draft unless you ask for publication explicitly, and publishing is checked against the post type's own capability.

== Screenshots ==

1. Dashboard: the AI clients connected to your site, how they authenticated, and how much they call.
2. Connect, generated configuration for your AI client, for OAuth, an application password, or an access token.
3. Settings, every site-wide switch in one place.
4. Abilities: every ability exposed to agents, grouped by provider, each one switchable.
5. Diagnostics, checks that probe the connection the way a client does.

== Development ==

Most of GoBuildWP is plain PHP, readable as shipped. The one compiled asset is the Chat screen's JavaScript, `includes/assets/chat/index.js`, built from the TypeScript source included in this package at `src/chat/index.tsx`.

To rebuild it from source:

1. Install dependencies: `npm install` (or `bun install`)
2. Build: `npm run build`. This runs `@wordpress/scripts` against `src/chat/index.tsx` and writes the bundle to `includes/assets/chat/`

The PHP dependencies under `vendor/` are installed with `composer install --no-dev` from the included `composer.json`.

== Changelog ==

= 1.29.0 =
* New: a yes or no question on GoBuildWP's own screens asks whether the site may send usage data: which GoBuildWP tools are used, how often, and the type of error when one fails. Nothing is sent without a yes. It never sends your content, your chats, names, emails or passwords, and you can change your answer in Settings.
* Changed: active installs are now counted from the update check. We keep the site address only as a one-way code.

= 1.28.0 =
* New: one approval for a round of page editing. On the approval screen you can approve all page editing for 30 minutes, up to 25 changes, instead of one approval per change. Deleting, users, settings and code still ask every time.
* Improved: when a firewall such as Cloudflare or Wordfence stops the connection to GoBuildWP Cloud, the Connect screen names it and says exactly what to allow.
* Improved: when an AI app tries to change a protected SEO field or a page template, the message says which action to use instead.
* Fixed: the help for firewalls named the wrong GoBuildWP user agent.

= 1.27.2 =
* Fixed: undo and redo could leave a page with the wrong look. The content came back, but Elementor and Beaver Builder kept showing the styles of the other version, or none. The styles now follow the content.
* Fixed: on Elementor 4.4, undoing a GoBuildWP edit put the page back but was reported as failed.
* Fixed: undo was refused after somebody only viewed the page, on pages with Spectra blocks or an embedded video. Undo is still refused when somebody really edited the page since.
* Fixed: redo could be refused on pages with Otter blocks.

= 1.27.1 =
* Fixed: GoBuildWP Pro's own backups are reported to GoBuildWP Cloud on sites without another backup plugin. Cloud took those sites for having no backup.
* Fixed: restore points failed on servers without PHP's sodium extension.
* Fixed: a file check could be stopped by PHP's time limit when several scheduled tasks ran together.
* Changed: a new version is offered within about an hour instead of up to 12 hours.

= 1.27.0 =
* New: errors are recorded in full, with the stack trace, and up to 500 different ones are kept. Failed emails, scheduled tasks, database queries and API requests are recorded too.
* New: a site connected to GoBuildWP Cloud shows all of them there by itself. Passwords, keys, emails and card numbers are hidden on the site first.

= 1.26.0 =
* New: a Growth area in the menu for GoBuildWP Pro 1.20.0's visitor, store, sales, campaign link and ad conversion screens. It appears only when Pro adds them.
* Fixed: on some GoBuildWP tables the heading covered the first row.
* Fixed: undoing an Easy Digital Downloads product or LifterLMS course edit was refused after a sale or enrollment, and a forced undo put the old counts back. Undo now leaves the plugins' own sales, earnings and student counts alone.
* Fixed: beside a plugin that brings a newer MCP Adapter, such as Elementor 4.4, AI apps could not read skills, `wp wppilot mcp serve` answered every message with an error, and confirmed deletes could be refused.
* Fixed: when a person must approve changes, some calls sent without confirm=true still failed after the approval. The AI app is now told about the missing confirm before anyone is asked.

= 1.25.6 =
* Fixed: undoing a menu reorder emptied the links, titles and other settings of the menu items. It now restores only their order and nesting, and changes nothing if an item was deleted since.
* Fixed: undoing a move to the trash left the post's comments hidden. They come back with the post.
* Fixed: undoing the first edit of a site editor template, or a new pattern, deleted it for good along with any later edits. It now goes to the trash, and the undo is refused if someone edited it since.
* Fixed: undoing "revert template to the theme file" overwrote edits made to the template after the revert. It is now refused, with a force option.

= 1.25.5 =
* Fixed: when a PageSpeed test failed everywhere, the message was Google's shared "Queries per day" limit, which hid the real reason. It now gives the first real failure and lists what each PageSpeed source did.
* Changed: image previews for writing alt text are 768 px by default instead of 1024 px, which is about twice as fast on slow hosts. Larger previews can still be asked for.
* Fixed: asking for one Elementor widget's settings failed unless the widget was given as a list. A single widget_type now works too.

= 1.25.4 =
* New: GoBuildWP > Build > Themes lists all 17 free GoBuildWP themes, each with its screenshot, live demo and download link, under the same names as on gobuildwp.com/themes. Before, it showed two themes with no demo or download. Downloading needs a free GoBuildWP account.
* New: every GoBuildWP screen opens with a sentence or two on what it does and what it leaves alone, and a Learn more button to the matching gobuildwp.com docs page.
* Fixed: on WordPress 7.2, opening the old Routines page address ended on "The requested page does not exist." instead of moving to the new page.

= 1.25.3 =
* New: a site connected to GoBuildWP Cloud can use four optional Cloud features: an off-site activity log of wp-admin changes, an on-demand profiler for autoloaded options, scheduled tasks and plugin load (Cloud can switch autoload off for a non-core option, put it back, or clear a stray scheduled task), a visitor chat concierge on the front end, and an agentic commerce catalog at /.well-known/ucp. Each needs a GoBuildWP Cloud account whose plan includes it, does nothing until it is turned on from Cloud, cannot be turned on while MCP access is off, read mode is on, agents are paused or the Cloud token is Read Only, and switches off when the site is disconnected.
* Fixed: the public admin-access link endpoints stored a row for every made-up token sent to them. They now check the token exists before using it, and a made-up one gets an error without anything being written.
* Fixed: the accessibility audit, rendered-page check and site header check failed with "Class DOMDocument not found" on hosts whose PHP has no DOM extension (php-xml). They now say the extension is missing and that nothing was checked.
* Fixed: reading a post's Yoast SEO fields failed when the agent asked for scores, which GoBuildWP Pro offers. Free now accepts the request and returns Yoast's stored SEO, readability and inclusive-language scores.
* Fixed: Elementor renamed some direction options between versions (left/right to start/end, button icon left/right to row/row-reverse), and an agent using the other spelling failed the whole page. GoBuildWP now uses the spelling the installed Elementor expects.

= 1.25.2 =
* New: backups made with GoBuildWP Pro's own Backup & Migrate now count as the site's backups: the backup status and list read them, safe updates that require a recent backup accept them, and GoBuildWP Cloud can back a site up with GoBuildWP before updating it.
* New: GoBuildWP Cloud is told which PHP and WordPress versions a pending update needs, so it skips an update the site cannot run instead of retrying it every week.

= 1.25.1 =
* Fixed: clicking Deactivate on the Plugins screen and confirming GoBuildWP's dialog ended on WordPress's "The link you followed has expired" page and left the plugin active (1.22.0 to 1.25.0). The dialog now hands over to WordPress's own deactivation correctly. Your Designs and Skills choice was saved each time and still applies when the plugin is deleted.

= 1.25.0 =
* New: the wp-admin screens are translated into Spanish, German, French, Japanese, Brazilian Portuguese and Italian. Switch the site or your profile language and GoBuildWP follows it; the chat, Design Studio and skills editor scripts are translated too.
* Changed: everything an AI agent reads stays in English whatever the site language: ability labels, descriptions and schemas are not in the translation files, and MCP, Abilities API and Cloud requests never load the translations. On those requests WordPress core's own messages stay English too, while emails sent from inside them keep the site's language.
* New: wp-admin is reorganised under a top bar of eight areas (Home, Connect, Review, Agent, Build, Backups, Site care, Settings), each with a hub page. The Home screen lists what needs attention, the site's key figures, the week's agent activity and recent changes. Other plugins' notices fold into one line on GoBuildWP screens.
* New: an admin bar item shows whether agents are on, blocked or off, and turns MCP access on or off in one click.
* New: Backups screen showing what the site's own backup plugin reports. GoBuildWP makes no backups itself; scheduled, encrypted and off-site backups are GoBuildWP Pro.
* New: Settings > White-Labeling renames GoBuildWP in wp-admin (brand name, menu label, logo, support link) and can hide its Plugins rows, links and upgrade prompts. Off by default; GoBuildWP Cloud can set it for a connected site.
* New: MCP tool presets (read-only, SEO, WooCommerce, design, security, backup operations) limit what agents see and run, site-wide under Settings > Agent access, or per access token from GoBuildWP Cloud.
* New: six Elementor 4 global variables abilities (list, create, update, delete, restore, batch) for colour, font and size variables. Delete is a soft delete that restore brings back; these writes are not in the change log. The free plugin now has 24 Elementor abilities.
* New: wppilot/harden-site turns off XML-RPC, hides the WordPress version and blocks user enumeration, with a dry run and an undo. wppilot/search-access-log searches the server's access logs (Developer Full Access, read-only). wppilot/list-processes and wppilot/kill-process (Developer Full Access, Linux only) are off until a filter enables them; kill needs confirmation and refuses web servers, PHP-FPM and databases.
* New: edit-file, write-file and delete-file keep a .bak copy of each file up to 10 MB in a protected folder, pruned after 30 days or 250 MB. wppilot/list-fs-backups and wppilot/purge-fs-backups are Developer-only and off unless an option or filter enables them. 283 abilities in total.
* New: Chat opens as a drawer in the block editor and the Elementor editor; it can use Ollama and LM Studio on the same server, and DeepSeek, Moonshot AI and Z.ai with a key set in wp-config.php; it can read a public web page and describe images for models that cannot see them; and each person is limited to 30 tool calls a minute and 500 a day.
* New: a button on the Connect screen's OAuth panel writes the /.well-known OAuth discovery files at the web root for clients that look for them there.
* Fixed: plugins that limit the REST API to logged-in users blocked OAuth sign-in and MCP calls made with a valid GoBuildWP token.
* Fixed: undo failed on post meta holding an object it could not recreate; it now leaves that meta in place and names it "Not restored".
* Fixed: two requests arriving together could both use one one-time upload link.
* Fixed: Drafts only missed a publish sent as post_status and blocked GoBuildWP's own approval records.
* Fixed: wppilot/create-admin-access-link is refused when MCP is off, agents are paused, Read Mode is on or the safety profile is not Developer Full Access.
* Fixed: turning on new-app approval could stop an app that held only a refresh token.
* Fixed: held-email log lines are shown in the reader's language.

= 1.24.0 =
* New: wppilot/bot-access-configure sets which crawler groups (search, AI answer engines, AI training) robots.txt lets in, with a dry run that shows the served file and a verdict per crawler; a real call needs confirm and can be undone.
* New: wppilot/suggest-internal-links lists the published posts that should link to a page, with the sentence and anchor to use.
* New: IndexNow kit, off by default: once switched on, publishing, updating or removing a public post tells IndexNow engines through WP-Cron.
* New: wppilot/redirect-import and wppilot/redirect-export move redirects in and out as CSV, with a dry run that names every invalid row, conflict, loop and long chain.
* New: wppilot/find-keyword-clashes finds published posts that share a focus keyphrase in Yoast SEO, Rank Math, All in One SEO, SEOPress or SmartCrawl.
* New: redirects support 307, 308 and 451, and regex rules with $1-$9 in the target, checked on save.
* New: built-in skill seo-audit-and-fix runs the SEO checks in order and asks before each batch of fixes.
* New: calls GoBuildWP refused are listed as "Refused" rows on the Changes screen, in wppilot/list-changes and in exports, with the reason and a repeat count but never the input.
* Fixed: wppilot/moderate-comment answered "did not succeed" when the comment already had the requested status; it now succeeds with changed: false.
* Fixed: wppilot/remove-featured-image, wppilot/remove-widget, wppilot/restore-post and wppilot/restore-revision now say they are destructive, matching the confirm=true the safety gate already asked for.

= 1.23.2 =
* Security: `wppilot_login_gate()` now requires a live pending flow or registered local OAuth client + PKCE + redirect URI before redirecting signed-out visitors, preventing hidden login URL disclosure.
* Security: `gobuildwp/batch-run` charges write rate-limit tokens per inner write step.
* Fixed: PHP 8 fatal `Unknown named parameter $status_code` on connection levels, IP allowlist and troubleshooting repair guards.
* Fixed: empty `?rest_route=` query parameter is no longer treated as a REST request during Bearer authentication.
* Fixed: Windows drive-letter roots are preserved under `open_basedir` path normalization.

= 1.23.1 =
* Fixed: GoBuildWP Cloud calls that write through a nested REST request (block themes, site header, Site Kit sharing, PageSpeed and the REST bridge) were refused as unsigned, because the inner request carries no signature of its own. A nested request inside a verified Cloud call now goes through; one that presents its own signature is still checked in full, and an unsigned outer request still cannot write.

= 1.23.0 =
* Security: a bearer token sent with ?rest_route= was honoured on any PHP entry point, including wp-comments-post.php and admin-ajax.php, so a token could act outside the REST API. It now counts only on the front index.php.
* Security: comment abilities read, listed and created comments on drafts, private posts and password-protected posts the token's user could not see. They now require that the user can read the parent post; site-wide lists skip comments on posts the user cannot read.
* Security: applying a saved preview checked only the safety profile and confirm, so human confirmation mode, config locks, the design gate and Pro's pre-execute checks did not run on the write. The write now goes through the full gate.
* Security: upload links carried no creator or site, and were signed with salts every site of a multisite network shares, so a link made on one site could write on another and kept working after its creator lost their rights. Links now name their creator, site and a one-time ID, run as their creator, re-check the kill switch, Pause Agents, Read Mode, the safety profile and the creator's rights, and work once. Links issued before 1.23.0 are refused; make a new one.
* Fixed: apps that use a URL as their client ID (Client ID Metadata Documents) were missing from Connected Apps and could not be revoked, because the ID was cut to a key. They are listed by host and can be revoked. The OAuth tables' client_id column widens to 2048 characters on the next page load.
* Fixed: PHP 8.0 sites hit a fatal on array_is_list(), which only exists from PHP 8.1. A fallback is now defined.
* New: kits get an agent-access refusal from the host (kill switch, Pause Agents, Read Mode), which Pro's content sync now honours.

= 1.22.1 =
* Fixed: on hosts with open_basedir, every file ability call logged four "open_basedir restriction in effect" warnings to Site issues while resolving a path. The path checks are unchanged; the probes are silent.

= 1.22.0 =
* New: llms.txt kit (status, preview, switch on or off; never overwrites a physical file or another plugin's).
* New: batch-read and batch-run run up to 20 abilities in one call, each with its own permission and safety checks.
* New: email sent during agent work is held until a person sends it (on by default; wp-admin, cron and visitor mail untouched); list-structured-data, php-compat-check and integrity-quick-check.
* New: chat element picking and bug reports; Site issues records PHP warnings, notices and deprecations.
* Fixed: {success: false} results reach MCP clients as errors; the Elementor editor no longer runs out of memory at 256 MB.
* Fixed: WooCommerce dates carry the site's real timezone offset; Gutenberg write-content accepts code-generator blocks.
* Fixed: no dead-end menus for administrators outside the management list; public URLs in the server card behind a proxy.

= 1.21.0 =
* New: maintenance mode with a 503 page and Retry-After for 1 minute to 7 days, switching itself off, and scheduled windows up to 30 days ahead. Administrators still see the site.
* New: admin IP lock for wp-login.php and wp-admin, with Cloudflare and proxy support. A list that would lock out the address saving it is refused.
* New: redirects (301, 302, 410) with hit counts, a path tracer and suggestions from the 404 log. Loops and long chains are refused; a published page whose URL changes gets a 301.
* New: classic widgets: list widget areas, add, change, move and remove widgets, with undo.
* New: gutenberg-edit-block edits one block by path; markdown-to-blocks turns Markdown into core blocks.
* New: read-pdf returns the text of a Media Library PDF page by page; create-child-theme creates a child theme with undo.
* New: search-replace can change site options as well as posts; bulk-moderate-comments moderates up to 100 comments in one call.
* New: get-rendered-html, bot-access-report (which search and AI crawlers robots.txt lets in) and launch-checklist.
* New: REST bridge (rest-request) to the site's own REST API, one namespace at a time, once an administrator switches it on.
* New: db-insert-row, db-update-rows and db-delete-rows for a plugin's own tables, on Developer Full Access only, with undo.
* New: WP-CLI command rules (db drop, eval, shell and similar are refused), version pins with expect, and in-process reads where proc_open or the wp binary is missing.
* New: Pause agents from the admin bar, Settings or GoBuildWP Cloud, with signed, replay-proof pause and resume and an "Only resume locally" option.
* New: GoBuildWP Cloud bulk writes that need a person are queued for approval on each site, with Approve all and Deny all.
* New: in-chat approval card; new installs start on "A person approves".
* New: write receipts, idempotency_key on writes, and verify-change-log for the SHA-256 hash-chained change ledger.
* New: per-connection access levels, a Drafts only token level, an MCP IP allowlist, approval for new OAuth apps, held new abilities, settings as code, an MCP request log and a connection survival kit.
* Security: WPPILOT_DISABLE_MCP switches off all AI agent access from wp-config.php.
* Security: write-file, edit-file and enable-file refuse PHP that would not parse and write atomically.
* Security: import-media-url checks every redirect hop and IPv6 address and pins the connection to the checked address.
* Security: an approval for a destructive call is bound to the state of what it writes to.
* Fixed: a content write that removes more than half a page's text or media is refused until the user agrees; a write after someone else edited the post, or while it is open in the editor, is refused.
* Fixed: undoing a post change after a newer edit is refused and names what moved (force=true overrides); undo after a visitor commented no longer reports a failed restore.
* Fixed: Read Only connections and narrow tokens get a refusal that names the connection or token, not the safety profile.
* Fixed: moderate-comment undo on an approved comment; stale .well-known OAuth documents in page caches; Diagnostics can repair missing OAuth tables.

= 1.20.2 =
* Fixed: OAuth answered HTTP 500 on every MCP call when WPS Hide Login (or another plugin checking the login state during plugins_loaded) was active with pretty permalinks.

= 1.20.1 =
* Fixed: GoBuildWP and GoBuildWP Pro stay active during native WordPress updates, so GoBuildWP Cloud can reconnect and verify the installed version.
* Fixed: plugin startup requests WordPress's configured higher memory limit, covering front-end requests and update health checks.

= 1.20.0 =
* New: website protection is on from activation: login lockout, user-enumeration blocking and the firewall in log mode work without GoBuildWP Cloud. Define GOBUILDWP_DISABLE_PROTECTION as true in wp-config.php to switch it all off.
* New: a pre-WordPress firewall. GoBuildWP Cloud can install a small PHP file that PHP loads before WordPress and every plugin, so blocked addresses, the reputation blocklist and XML-RPC (when it is off) are refused even while the site is broken. It is removed on deactivation and uninstall.
* New: GoBuildWP Cloud pushes a rule pack and a fleet-wide reputation blocklist, so an address caught attacking another GoBuildWP site is blocked here before its first request.
* New: gobuildwp/protection-feed and gobuildwp/protection-prepend abilities, for signed GoBuildWP Cloud requests only.
* Security: a signed GoBuildWP Cloud request is now bound to the site it was made for. Once a site has seen the site-bound signature, it refuses requests that carry only the older signature, so a request captured on one site cannot be replayed on another.
* Security: a JSON request body can no longer choose the admin-ajax or admin-post action the firewall checks, and the rest_route parameter is read the way WordPress reads it, so a crafted request cannot slip past a firewall rule.
* Security: update-post needs the edit-others-posts capability to change a post's author, and create-post and update-post refuse protected meta keys unless the user may edit them.
* Fixed: deactivating a plugin from one site of a multisite network no longer undoes a network activation; a plugin that is only network-active is refused instead.
* Fixed: signed-in users are no longer blocked by the firewall for naming a sensitive file in a form field.
* Fixed: Elementor atomic widgets are recognised, duplicate element ids are refused in set-content and build-page, and duplicated or inserted elements get fresh ids with their styles carried along.
* Fixed: design checks no longer fail on numeric token names, font scans stop at the end of the style attribute, and page and stylesheet fetches share one size limit and timeout.
* Fixed: an MCP notification is answered with 202 and no body, restore-point index writes no longer race, and uninstall removes the remaining GoBuildWP options.

= 1.19.4 =
* Fixed: some hosts' malware scanners (for example SiteGround's) quarantined a GoBuildWP file because its security scan rules contained malware signature text, and the site then failed with "Failed to open stream: Permission denied". No plugin file carries that text any more.
* Fixed: a security or other feature kit that fails to load is now skipped and logged instead of stopping the site.

= 1.19.3 =
* New: gobuildwp/wporg-status-check reports installed plugins and themes WordPress.org has closed, with the date and reason, and those with no release in over two years. Components WordPress.org cannot vouch for are reported as unknown.
* New: website protection takes a trusted_proxies setting, so a site behind a load balancer or reverse proxy can name it from GoBuildWP Cloud. The protection status shows the address the guard sees, the trusted proxies in effect, and whether protection is switched off.
* New: define GOBUILDWP_DISABLE_PROTECTION as true in wp-config.php to switch all website protection off if it ever locks you out.
* New: an update GoBuildWP Pro held for review shows in the site issues report and in GoBuildWP Cloud.
* Fixed: X-Forwarded-For and CF-Connecting-IP were believed from any visitor. CF-Connecting-IP is now believed only from Cloudflare's addresses, and X-Forwarded-For only from proxies you name.
* Fixed: blocks wider than /16 (IPv4) or /48 (IPv6) and blocks covering your own address are refused.
* Fixed: restore points no longer copy wp-config.php, the zip is encrypted with a key derived from the site's salts, and an expired restore point's files are deleted.
* Fixed: undo refuses when the item changed since, unless you ask it to force.
* Fixed: cleaning an infected setting removes the option only when the injected code is all it holds.

= 1.19.2 =
* New: GoBuildWP Cloud can send the site extra security scan rules and the fingerprints of confirmed malware files. The site accepts them only from a request signed by GoBuildWP Cloud, checks every rule and drops any it cannot use; the built-in rules always run. A file that matches a known malware fingerprint is reported as critical.
* Changed: the file scan now reads PHP files in cache, upgrade and backup folders (UpdraftPlus, All-in-One WP Migration, BackWPup), which it used to skip, and the deep scan checks every folder in wp-content, not just the top level.
* Changed: the database scan reports a run of linked comments held for moderation (25 or more in the last 7 days) as comment spam. Counts only; the comments are not returned.

= 1.19.1 =
* Fixed: a site connected to GoBuildWP Cloud before Cloud had a signing key could wait up to an hour for it, and security scans were refused until then. When Cloud's status check finds no key, the site now asks for it right away, at most once every 15 minutes.
* Fixed: the live security watch reported GoBuildWP Pro's own Site Rescue file (wp-content/mu-plugins/gobuildwp-rescue.php) as a high-severity new code file. When Pro confirms the file is byte for byte its own copy, the event is recorded as information. Any other content at that path is still high.

= 1.19.0 =
* New: GoBuildWP Cloud security scans read the site through the plugin. A file integrity scan compares WordPress core, and plugins and themes from WordPress.org, with their official checksums, and looks for PHP where it does not belong: uploads, image files carrying code, folders beside WordPress and known backdoor patterns. A database scan looks for injected scripts and spam links in posts, comments, options, post meta and cron. Both run in the background in small steps and report progress, so a large site does not hit the PHP time limit.
* New: fixes for what a scan finds, each with an undo: quarantine a file, restore a core, plugin or theme file from its official copy, clean an infected file or setting, demote an unexpected administrator and unpublish an injected post.
* New: website protection: a firewall for common attack requests, login protection with lockouts after repeated failed sign-ins, IP blocks, and virtual patches for known plugin vulnerabilities until an update is installed.
* New: live security watch. The site records security events as they happen (new or promoted administrators, files added or changed, failed sign-ins, changed settings, updates) for GoBuildWP Cloud to show and alert on.
* New: two-factor sign-in for chosen user roles, with authenticator apps and backup codes.
* New: wppilot/db-cleanup-preview and wppilot/db-cleanup remove old spam comments, trashed comments and post revisions. The cleanup needs confirmation and can be undone: each row comes back with its original id.
* New: wppilot/not-found-log records which paths return 404, rolled up per path and capped at 200, keeping only the referrer's host, so GoBuildWP Cloud can report broken links. Return false from wppilot_kit_not_found_log_enabled to stop recording.
* New: gobuildwp/commerce-activity-since counts what changed since a point in time (orders, customers, users, comments, edited posts and form entries) so you can judge what restoring an earlier backup would lose. Counts only, never the rows.
* New: AI change notifications in wp-admin: a Dashboard widget with the latest changes AI agents made through GoBuildWP, a notice when there are changes you have not seen, and a count on the GoBuildWP menu.
* Changed: security writes (fixes, protection settings, IP blocks, two-factor settings) run only for a GoBuildWP Cloud request whose signature the site has verified, never for a local administrator or another MCP client. GoBuildWP Cloud sees what is installed through a new inventory route, which sends a hash with each status check and the full list only when it changes.
* Changed: the change log names GoBuildWP Cloud as the actor instead of its machine user-agent.
* Fixed: a database scan on MariaDB left a shortened query time limit in place for the rest of the request. It is now restored.
* Fixed: wppilot/read-file returned a UTF-8 text file as base64 when a partial read ended inside a multi-byte character. The incomplete character is now left for the next read, and bytes_read says where that read starts.

= 1.18.8 =
* Fixed: tools whose input or output schema root is not an object, such as ACF Pro's native no-input abilities (root "type": "null"), broke tools/list for strict MCP clients, so Cloudflare MCP Portals and others refused the whole server. Both the modern transport and the bundled MCP Adapter's tool list now give a null or nullable root an empty object schema. A tool whose input root cannot be an object (such as a string) is left out, and a non-object output schema is dropped, instead of serving an invalid list.
* Fixed: calling one of those null-input abilities with {} or no arguments failed with "not of type null". Empty input now reaches them as null, over MCP and the REST run route.
* Fixed: modern MCP tool discovery now carries the abilities' safety hints (readOnlyHint, destructiveHint, idempotentHint, openWorldHint), as the legacy adapter already did, so Cloud and ChatGPT can verify read-only tools. A missing or non-boolean classification is left out, which clients treat as unsafe.

= 1.18.7 =
* New: wppilot/elementor-build-page builds a whole Elementor page from one nested description ({type, settings, styles, children}) in a single call, on v3 containers or v4 atomic elements. Composing a page one add-element at a time took a dozen calls, each carrying its own parent id and position, and a widget rejected halfway left a half-built page. The whole page is now validated before anything is written, a rejected widget returns its compact schema inline, and dry_run=true checks a description without touching the page. The default replaces the page's content; replace=false appends. A node's styles take the same flat {color, font-size, ...} map as edit-element, checked against the style schema before anything is written.
* Changed: GoBuildWP Pro can resolve design-spec roles and section grammars inside build-page through two filters, wppilot_elementor_build_page_node and wppilot_elementor_build_page_grammar. Without Pro a node that asks for either is refused by name rather than built without the styling it asked for.
* Fixed: wppilot/elementor-edit-element said styles merge on top of existing ones, but it merged whole style entries, and the flat {color, gap, ...} shorthand always writes the element's own entry. One small edit, such as right-aligning a row, deleted the row's other desktop properties and every tablet, mobile and hover variant, so a page came apart one edit at a time. Styles now merge property by property within the same breakpoint and state, and a new breakpoint or state is added beside the others. Removing a property still needs replace=true or wppilot/elementor-delete-element-style.
* Fixed: the block-note abilities answered "Permission denied" for a note or post ID that does not exist, which sent agents looking for a missing permission. They now say "No note has that ID" or "No post has that ID".
* Fixed: wppilot/import-media-url reported a refused download as just "Bad Request". It now names the host and the real HTTP status, and says that some hosts block downloads from WordPress servers.

= 1.18.6 =
* Changed: WPPilot is now GoBuildWP. On the GitHub edition, update checks and telemetry (when switched on) use gobuildwp.com, and new GoBuildWP Cloud connections use app.gobuildwp.com. Settings, connections, tokens, the change log and Pro licences are kept, and sites already connected to Cloud keep their existing connection.
* Changed: new client setups suggest the server name gobuildwp-<your-site>; existing client configurations keep working.
* Changed: ability descriptions an AI client reads now state what the code does, including which changes can be undone and the limits of safe-update rollback.
* Fixed: a missing bundled vendor directory now stops OAuth from starting with a clear notice instead of a fatal error.
* Security: GoBuildWP's MCP endpoints on the bundled MCP Adapter (/wp-json/mcp/wppilot, the OAuth endpoint and the legacy alias) admitted any signed-in user for the legacy protocol, so a subscriber with an Application Password could open a session, list the tools, run discover-abilities and read every skill resource, built-in and site-authored. Running abilities was already refused. They now require what the modern protocol, OAuth and the REST API already required: AI abilities switched on and GoBuildWP's manage capability. MCP servers other plugins register on the same adapter, such as Elementor's, are not changed.
* Fixed: OAuth clients speaking MCP 2026-07-28 on /wp-json/mcp/wppilot-oauth got "Missing Mcp-Session-Id", although the endpoint's protected-resource metadata advertises the modern protocol. It is now served there, behind the same OAuth route and scope checks.
* Fixed: on the WordPress.org edition wppilot/agent-context did not register (a PHP notice on every request), because its category was code-execution, which that edition does not register. It is now in the mcp-adapter category beside discover-abilities. A token limited to the code-execution category no longer reaches it; one limited to mcp-adapter does.
* Security: the PHP sandbox treated only .php as PHP, so write-file, edit-file and upload links could put .phtml, .phar, .php7, .pht, .phps and similar files outside wp-content/wppilot-sandbox/, where stock Debian and Ubuntu PHP configurations execute them outside WordPress. Every extension a server may run as PHP now has to stay in the sandbox, compared case-insensitively.
* Fixed: abilities public only through WordPress 7.1's core public flag (core/get-site-info, core/get-user-info, core/get-environment-info) were listed and callable on the modern protocol but missing from discover-abilities and refused by execute-ability on the legacy one. Both now publish the same abilities on GoBuildWP's endpoints.


= 1.18.5 =
* New: wppilot/site-issues, a read-only log of what went wrong on the site. WordPress's fatal error handler now records the error behind "There has been a critical error on this website" - type, the message's first line, the file relative to the WordPress root and the line, the plugin or theme it belongs to, the request path without its query string, a count and first/last seen - in a capped, non-autoloaded log of 50 entries. Out-of-memory and timeout fatals are not blamed on the file PHP happened to stop in. The ability reads that log with the plugins and themes WordPress paused in recovery mode, failed backups and the updates GoBuildWP Pro's safe update rolled back. Query strings, cookies, stack traces and server paths are never stored.
* New: GoBuildWP Cloud hears about changes within seconds instead of at the next hourly check-in: a finished or failed backup (UpdraftPlus, BackWPup, Duplicator), a core, plugin or theme update (safe updates included), a plugin or theme installed, activated, deactivated, deleted or switched, and a Site Kit connection change each send the same signed check-in from WordPress cron, at most once every 30 seconds and never during a visitor's page load.
* Changed: cloud/status sends a compact issues summary - counts, when the newest fatal was, and the newest ten issues with relative file paths only - so GoBuildWP Cloud can show an Issues log per site.
* Fixed: wppilot/pagespeed-check offered Site Kit dashboard sharing to a module owner whose Google sign-in was gone, which Site Kit refuses. It now skips Site Kit with site_kit_owner_signed_out and returns a sign-in fix that links to Site Kit > Dashboard.

= 1.18.4 =
* New: wppilot/pagespeed-check runs Google PageSpeed Insights on any page of the site and returns the Lighthouse scores, lab metrics, Core Web Vitals field data when Google has it, the opportunities ordered by the time they save, and failing diagnostics. No Google key is needed from anyone: Site Kit by Google answers when its PageSpeed module is connected and readable, otherwise GoBuildWP Cloud runs the check with GoBuildWP's own key (signed by a paired site, plain otherwise), and Google's keyless API is the last resort. A key of your own on Settings > PageSpeed is optional and not needed. refresh: true measures again instead of reusing a recent result, on the site and, for a paired site, at GoBuildWP Cloud too.
* New: wppilot/site-kit-enable-sharing turns on Site Kit's read-only dashboard sharing for Administrators for Search Console, Analytics and PageSpeed Insights, through Site Kit's own sharing route so its owner rules apply, and can be undone. PageSpeed checks say when this sharing is all that keeps Site Kit from answering.
* Changed: whether an All-in-One WP Migration backup can be started is now decided by what the install has - the same check GoBuildWP Pro 1.12.2's export runner makes - and never by its version. backup-status's trigger.reason names what is missing when it can't.
* Changed: GoBuildWP Cloud is told why a backup is stuck. cloud/status now reports, per backup plugin, whether it is running, the site's own reason it can't be started, and the export GoBuildWP Pro started (running, stalled, failed or finished, with a plain reason), so Cloud shows it on the run page and stops waiting for an export that failed. File names, folders, job ids and keys are never sent.

Earlier versions are listed in CHANGELOG.txt, included with the plugin.

== Upgrade Notice ==

= 1.29.0 =
Asks once whether the site may send usage data (tools used and types of error). Nothing is sent without a yes.

= 1.28.0 =
Approve a round of page editing once instead of change by change, and see which firewall blocks GoBuildWP Cloud and what to allow.

= 1.27.2 =
Undo and redo bring back a page's styles as well as its content in Elementor and Beaver Builder, and work on Elementor 4.4.

= 1.27.1 =
GoBuildWP Pro's own backups show in Cloud, and restore points work without the sodium extension.

= 1.27.0 =
Every error in full, and all of them in GoBuildWP Cloud.

= 1.26.0 =
Adds the Growth menu area for GoBuildWP Pro 1.20.0 and fixes table headings that covered the first row.

= 1.25.6 =
Safer undo: menu reorders, trashed posts, templates and patterns can be undone without losing links, comments or later edits.

= 1.25.5 =
Clearer PageSpeed error messages, faster image previews and an easier Elementor widget lookup.

= 1.25.4 =
All 17 free GoBuildWP themes on the Themes screen, with demos and downloads, a short explanation with a docs link on every screen, and a fix for an old page address on WordPress 7.2.

= 1.25.3 =
Optional GoBuildWP Cloud features (activity log, profiler, concierge, agentic commerce catalog), fixes for hosts without PHP's DOM extension, and Elementor direction spellings.

= 1.25.2 =
GoBuildWP's own backups now count for safe updates and GoBuildWP Cloud; Cloud skips updates that need a newer PHP than the site has.

= 1.25.1 =
Fixes the Deactivate button, which showed "The link you followed has expired" after the confirmation dialog.

= 1.25.0 =
A redesigned wp-admin in six languages, Elementor 4 global variables, site hardening, MCP tool presets, white-labeling and Chat in the editors. AI agents keep reading English.

= 1.24.0 =
SEO release: crawler access rules, internal link suggestions, IndexNow, keyword clash check, redirect CSV import and export, 307/308/451 and regex redirects, and a log of refused agent calls.

= 1.23.2 =
Security and bugfix release: stops hidden login URL disclosure on bare unauthenticated requests, enforces per-step batch write rate limits, fixes PHP 8 `wp_die` fatals, ignores empty `?rest_route=`, and preserves Windows `open_basedir` drive roots.

= 1.23.1 =
Fixes Cloud writes that run through a nested REST request being refused as unsigned.

= 1.23.0 =
Security release: tokens on ?rest_route=, comment visibility, preview apply gating and upload links bound to their creator and site. Existing upload links stop working.

= 1.22.1 =
Stops file abilities from logging open_basedir warnings to Site issues.

= 1.22.0 =
llms.txt, batch runs, held email and PHP warning tracking, plus MCP error reporting, Elementor editor memory and WooCommerce timezone fixes.

= 1.21.0 =
Maintenance mode, admin IP lock, redirects, widgets, single-block edits, Markdown import, PDF reading, child themes, a REST bridge and Pause agents, plus content-loss, stale-read and editor-lock guards, write receipts and a hash-chained audit log.

= 1.20.2 =
Fixes HTTP 500 on every MCP call when WPS Hide Login is active.

= 1.20.1 =
Keeps GoBuildWP active during native updates and requests the higher memory limit at startup.

= 1.20.0 =
Protection is on by default (login lockout, enumeration block, firewall in log mode). Adds a pre-WordPress firewall and a fleet-wide reputation blocklist from GoBuildWP Cloud, binds Cloud requests to each site, and fixes several permission checks.

= 1.19.4 =
Fixes sites going down when a host's malware scanner quarantined a GoBuildWP file.

= 1.19.3 =
Security fix: the firewall no longer trusts forwarded IP headers from any visitor. Adds a closed-plugin check, trusted proxies and encrypted restore points.

= 1.19.2 =
Security scans read PHP in cache and backup folders, catch comment spam waiting for moderation, and can use rules and malware fingerprints sent by GoBuildWP Cloud.

= 1.19.1 =
Security scans start working sooner on sites connected before GoBuildWP Cloud had a signing key, and Pro's own Site Rescue file is no longer reported as a high-severity alert.

= 1.19.0 =
Adds what GoBuildWP Cloud's Security Guardian needs on the site: integrity and database scans with undoable fixes, a firewall, login protection, virtual patches, live security events and two-factor sign-in. Update together with GoBuildWP Pro 1.14.0.

= 1.18.8 =
Fixes tool discovery for strict MCP clients such as Cloudflare MCP Portals when ACF Pro or another plugin registers abilities without an object input schema.

= 1.18.7 =
Adds wppilot/elementor-build-page: a whole Elementor page in one validated call. Update together with GoBuildWP Pro 1.13.0, which builds whole websites on top of it.

= 1.18.6 =
WPPilot is now GoBuildWP: same plugin, settings and connections. Also closes subscriber access to the MCP tool list and tightens the PHP sandbox. Update together with GoBuildWP Pro 1.12.4.

= 1.18.5 =
Records the PHP error behind "There has been a critical error" so you and GoBuildWP Cloud can see what broke, and keeps Cloud current within seconds. Update together with GoBuildWP Pro 1.12.3, whose safe updates no longer roll back on LiteSpeed servers for an error they caused themselves.

= 1.18.4 =
Adds PageSpeed checks with no Google key needed and Site Kit dashboard sharing, and lets GoBuildWP Cloud show why a backup is stuck. Update together with GoBuildWP Pro 1.12.2 for All-in-One WP Migration backups on any host.
