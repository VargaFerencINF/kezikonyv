# Architecture

Status: **Phase 2** (scaffold + BetterDocs guard). Update this file whenever the structure changes.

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
  Cli/StatusCommand.php   wp fx-docs status
  Support/helpers.php     public fx_docs_* functions
languages/                flexium-docs.pot, hu_HU .po/.mo
docs/                     ARCHITECTURE, HOOKS, CHANGELOG, CUTOVER (shipped); DISCOVERY + data (dev only)
tests/                    smoke.sh + smoke-assertions.php (dev only)
tools/discovery/          Phase 1 scripts (dev only)
composer.json, phpcs.xml.dist   dev tooling (PHPCS, WPCS, PHPCompatibility)
```

Planned (later phases): `src/Content`, `src/Routing`, `src/Templates`, `src/Front`, `src/Search`, `src/Shortcodes`, `src/Seo`, `src/Admin`, `src/Demo` (Phase 3b seeder), `templates/`, `assets/`.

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
| active | default | all services (none yet in Phase 2) |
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

## Data ownership

- Flexium Docs writes only `fx_docs_*` options/transients, `_fx_docs_*` meta and `{prefix}fx_docs_*` tables.
- It never modifies BetterDocs keys (`betterdocs_*`, `doc_category_*`, `_docs_order`, `kb_order`, …). The `docs` posts and `doc_category` / `doc_tag` / `knowledge_base` terms are shared objects: uninstall never deletes them.
- `FX_DOCS_KEEP_DATA_ON_UNINSTALL` = true keeps even our own data on uninstall.

## Development and tests

- Coding standard: `composer install` then `vendor/bin/phpcs` (WordPress + PHPCompatibilityWP 8.1+). Standards paths are set in `phpcs.xml.dist`, so Composer plugins need not run.
- Smoke test: `WP_PATH=/path/to/test-wp tests/smoke.sh` (needs WP-CLI, WP_DEBUG_LOG on, optionally BetterDocs installed). Refuses non-local sites unless `--force`.
- Release zip: `git archive --format=zip --prefix=flexium-docs/ -o flexium-docs.zip HEAD` (dev files are `export-ignore`d).
- Translations: `wp i18n make-pot . languages/flexium-docs.pot --exclude=vendor,tools,tests,docs`, edit `languages/flexium-docs-hu_HU.po`, `wp i18n make-mo languages/flexium-docs-hu_HU.po languages/`.
