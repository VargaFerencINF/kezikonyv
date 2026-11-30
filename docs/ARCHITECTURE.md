# Architecture

Status: **Phase 3b** (demo database). Update this file whenever the structure changes.

## Repository layout

The repository root **is** the plugin folder (`wp-content/plugins/flexium-docs/`). Development-only files are excluded from the release zip through `.gitattributes` (`export-ignore`).

```
flexium-docs.php          bootstrap: header, constants, requirements check (old-PHP safe), autoloader, boot
uninstall.php             removes only fx_docs_* / _fx_docs_* data and {prefix}fx_docs_* tables
src/                      PSR-4, namespace Flexium\Docs (own autoloader, Composer not needed at runtime)
  Autoloader.php
  Plugin.php              service container + standby/active decision
  Lifecycle.php           activate / deactivate / version upgrades
  Contracts/Service.php   interface: register(): void
  Compat/BetterDocsGuard.php
  Settings/Settings.php   global option fx_docs_settings
  Settings/KbSettings.php per-KB term meta _fx_docs_kb_settings
  Settings/Sanitizer.php  type-based sanitizing
  Content/PostTypes.php   docs post type (BetterDocs-identical name, REST base, caps, supports)
  Content/Taxonomies.php  doc_category, doc_tag, knowledge_base (all hierarchical)
  Content/Capabilities.php  doc/doc-term/KB-term caps + role defaults (as BetterDocs)
  Content/Meta.php        our _fx_docs_* keys, BetterDocs keys as read fallback
  Content/Relations.php   doc → KB, doc → URL category, category → KB, chains
  Content/CategoryTree.php  cached forest, per-KB trees, invalidation
  Admin/TermFields.php    category: KB select, order, icon (Media Library) + columns; KB: order
  Admin/DocsList.php      KB / category filter dropdowns in the docs list
  Cli/StatusCommand.php   wp fx-docs status
  Cli/TreeCommand.php     wp fx-docs tree
  Cli/DemoCommand.php     wp fx-docs demo seed|reset|urls
  Demo/DemoData.php       demo definition: KBs, categories, docs, expected URLs, block content
  Demo/Seeder.php         idempotent seed / reset (objects marked _fx_docs_demo)
  Support/helpers.php     public fx_docs_* functions
assets/js/admin-term-icon.js   icon picker (vanilla JS + wp.media)
assets/css/admin.css
assets/demo/                   demo icons + diagram (SVG), copied to uploads by the seeder
languages/                flexium-docs.pot, hu_HU .po/.mo
docs/                     ARCHITECTURE, HOOKS, CHANGELOG, CUTOVER (shipped); DISCOVERY + data (dev only)
tests/                    smoke.sh + smoke-assertions.php (dev only)
tools/discovery/          Phase 1 scripts (dev only)
composer.json, phpcs.xml.dist   dev tooling (PHPCS, WPCS, PHPCompatibility)
```

Planned (later phases): `src/Routing`, `src/Templates`, `src/Front`, `src/Search`, `src/Shortcodes`, `src/Seo`, `src/Admin` (settings, ordering, analytics), `src/Import` (BetterDocs import, phase 11b), `templates/`, `assets/`.

## Boot sequence

1. `flexium-docs.php` defines constants, checks PHP ≥ 8.1 and WP ≥ 6.4 **without** translation calls. On failure it shows an admin notice (and blocks activation) and loads nothing else.
2. `Plugin::instance()->init()` hooks `plugins_loaded` (priority 1). If `plugins_loaded` already fired (activation request, some CLI flows) it boots immediately.
3. `boot()`:
   1. `Lifecycle::maybe_upgrade()` stores `fx_docs_version` and runs migrations once per version.
   2. `BetterDocsGuard::evaluate()` decides the mode.
   3. Registers `wp fx-docs status` under WP-CLI (both modes).
   4. **Standby:** registers the standby admin notice only, fires `fx_docs_standby`. Nothing else: no post type, taxonomies, rewrites, assets.
   5. **Active:** registers every service from the `fx_docs_services` filter, fires `fx_docs_loaded`.
4. Translations load on `init` (priority 0) from `languages/`.

## Modes

| Mode | When | Registers |
|---|---|---|
| active | default | data model (taxonomies, post type, meta, category tree), admin screens in wp-admin, `wp fx-docs tree`, extra services |
| standby `betterdocs` | BetterDocs free or Pro detected (constants `BETTERDOCS_PLUGIN_FILE` / `BETTERDOCS_VERSION` / `BETTERDOCS_PRO_*`, their main classes, or their basename in the active plugin lists) | notice + CLI status |
| standby `forced` | `define( 'FX_DOCS_FORCE_STANDBY', true );` | notice + CLI status |

The `fx_docs_standby_reason` filter can override the decision (tests only).

The new site will never run BetterDocs. The guard is a safety net for staging copies or accidental activation: BetterDocs and Flexium Docs register the same post type, taxonomies and URLs.

## Services

A service implements `Flexium\Docs\Contracts\Service` (`register(): void`). Its constructor must not add hooks or query the database. Services are keyed by id, added via the `fx_docs_services` filter (core services will be added in `Plugin::service_definitions()`), and reachable with `fx_docs()->service( 'id' )`.

## Settings storage

| Store | Where | API |
|---|---|---|
| Global | option `fx_docs_settings` (autoload) | `fx_docs()->settings()` → `all()`, `get()`, `update()`, `sanitize()`, `schema()`; helpers `fx_docs_get_settings()`, `fx_docs_get_setting()` |
| Per KB | term meta `_fx_docs_kb_settings` on `knowledge_base` terms | `fx_docs()->kb_settings()` → `get( $kb )`, `update( $kb, $values )`, `resolve()`; helper `fx_docs_get_kb_settings()` |

Both stores are **schema-driven**: `key => [type, default]`, filterable (`fx_docs_settings_schema`, `fx_docs_kb_settings_schema`). Reads merge stored values over defaults and never write. Writes keep unknown keys out and coerce types. Capability checks and nonces belong to the caller (settings page, REST).

Global keys (Phase 2): `docs_base` (`dokumentacio`), `non_kb_segment` (`non-knowledgebase`), `uncategorized_segment` (`uncategorized`), `tag_base` (`docs-tag`). Defaults reproduce the URLs in DISCOVERY.md §6.

Per-KB keys: `landing_groups`, `docs_per_card` (0 = all), `card_title_tag` (`h2`), `toc_levels` (`[2,3,4]`), `toc_min_headings` (2), `reading_wpm` (200), `components` (search, breadcrumbs, sidebar, toc, reading_time, last_updated, prev_next, print, feedback, related; all on).

## Data model (Phase 3)

- **Objects:** `docs` (capability_type `doc`/`docs`, `map_meta_cap`), `doc_category`, `doc_tag`, `knowledge_base`, all with REST bases equal to their names. Rewrites are off until Phase 4 (query vars work: `?docs=slug`).
- **Capabilities:** same names and role defaults as BetterDocs (`Content\Capabilities`), granted on activation and on every version change; never removed (shared names).
- **Meta:** written to `_fx_docs_*` only; BetterDocs keys are read when ours do not exist (`metadata_exists`, so an explicit 0 = "none" wins). Table in HOOKS.md.
- **One KB per category**, explicit. Sub-categories without KB keep `kb = 0` (old-site URLs use `non-knowledgebase`), but are shown inside their parent's KB tree; `inherit = true` resolves the parent's KB for display.
- **Doc → KB:** own `knowledge_base` term (lowest KB order), else the URL category's inherited KB.
- **Doc → URL category:** frozen `_fx_docs_url_category` when still assigned, else `wp_get_object_terms( orderby=name )` (DB collation, like BetterDocs), ties by term id. Filter `fx_docs_doc_url_category`.
- **Tree:** one transient `fx_docs_category_forest` (object cache when present) with every category node; flushed on `save_post_docs`, `clean_post_cache` (docs), `set_object_terms`, `clean_term_cache`, `edited_term_taxonomy` (counts) and term meta changes of tree keys (ours and BetterDocs'). Sibling order: order, name, id. Doc order: saved order, unlisted docs first by id (BetterDocs behaviour). `total` = unique published docs in the subtree (matches all 27 old-site card counts).

## Demo database (Phase 3b)

`wp fx-docs demo seed` builds a small, fixed data set (`Demo\DemoData`): KBs `kezikonyv` and `tudasbazis`, 10 categories over 3 levels (two without KB → `non-knowledgebase`), 10 published docs + 1 draft. Each doc is a test case (short, long with 12 h2-h4 headings incl. duplicate and accented ones, video embed, table, image, two categories, category without KB, deepest category, slug equal to a category slug, no category/KB, renamed slug). Each object stores its `expected_path` (old-site rules); `wp fx-docs demo urls` prints them for the routing checks.

Safety: every demo object carries `_fx_docs_demo`; seeding stops before writing if a demo slug belongs to unmarked content; reset and uninstall delete only marked objects. Demo data uses our `_fx_docs_*` keys (the BetterDocs fallback is covered by the smoke fixture).

## Data ownership

- Flexium Docs writes only `fx_docs_*` options/transients, `_fx_docs_*` meta and `{prefix}fx_docs_*` tables (plus the demo objects it creates on request).
- Uninstall removes the demo objects first (they are our data), then our options/meta/tables.
- It never modifies BetterDocs keys (`betterdocs_*`, `doc_category_*`, `_docs_order`, `kb_order`, …). The `docs` posts and `doc_category` / `doc_tag` / `knowledge_base` terms are shared objects: uninstall never deletes them.
- `FX_DOCS_KEEP_DATA_ON_UNINSTALL` = true keeps even our own data on uninstall.

## Development and tests

- Coding standard: `composer install` then `vendor/bin/phpcs` (WordPress + PHPCompatibilityWP 8.1+). Standards paths are set in `phpcs.xml.dist`, so Composer plugins need not run.
- Smoke test: `WP_PATH=/path/to/test-wp tests/smoke.sh` (needs WP-CLI, WP_DEBUG_LOG on, optionally BetterDocs installed). Refuses non-local sites unless `--force`.
- Release zip: `git archive --format=zip --prefix=flexium-docs/ -o flexium-docs.zip HEAD` (dev files are `export-ignore`d).
- Translations: `wp i18n make-pot . languages/flexium-docs.pot --exclude=vendor,tools,tests,docs`, edit `languages/flexium-docs-hu_HU.po`, `wp i18n make-mo languages/flexium-docs-hu_HU.po languages/`.
