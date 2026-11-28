# cache-clear

One tool that clears every cache on the site: Elementor's generated CSS, each page-cache plugin found, asset optimisers and the persistent object cache.

A host plugin that keeps its own cache settings, drivers and detection can hand its layer list to this kit through the `wppilot_kit_cache_purge_layers` filter.

Nothing is called unless it can be shown to exist first (`has_action`, `function_exists`, class and method checks). A layer whose entry point throws is reported as failed; the others still run.

LiteSpeed Cache: only `LiteSpeed\Purge::purge_all_lscache()` (page cache, LSCWP 7.7+) is called, never `purge_all()` or the `litespeed_purge_all` action, which reset OPcache. Elementor's clear runs with LiteSpeed's purge-all callback unhooked, because LiteSpeed's Elementor integration fires `litespeed_purge_all` from `elementor/core/files/clear_cache`.

| Ability | Kind |
|---|---|
| `wppilot/cache-purge` | Write, not destructive. `scope` all, url or post. Returns `{scope, target, layers_total, layers_purged, results[]}`. |

Tests: `tests/Unit/Kits/CacheClear`.
