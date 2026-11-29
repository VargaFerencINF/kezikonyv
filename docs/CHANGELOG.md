# Changelog

All notable changes to Flexium Docs. Phases refer to `docs/PROJECT-BRIEF.md`.

## [Unreleased]

### Phase 1: Discovery (2026-11-29)

- Added `docs/DISCOVERY.md`: environment, data model, routing, templates, features and risks of the BetterDocs setup on flexium.hu (public data + BetterDocs 4.9.7 source).
- Added `docs/url-inventory.csv`: parity baseline, 439 URLs (root, 2 KB homes, 97 categories, 310 docs, 29 KB pagination pages).
- Added `docs/discovery-data/`: snapshot of KBs, categories (with raw term meta), docs index, category tree and live URL-variant probes.
- Added `tools/discovery/`: read-only scripts (public REST snapshot, inventory builder, polite URL prober, server-side WP-CLI/SQL discovery pack).
- Added `docs/PROJECT-BRIEF.md`: the phased project brief.
- Open: server-side discovery (`tools/discovery/server-discovery.sh`) not run yet; see DISCOVERY.md §12.
- Decision: development uses a demo database seeded from the discovery snapshot (new Phase 3b); the real importer moves before Phase 12; design file to be delivered at the start of Phase 5 (DISCOVERY.md §14).

### Phase 2: Scaffold + BetterDocs guard (2026-11-29)

- Plugin bootstrap `flexium-docs.php` (0.1.0): constants, PHP 8.1 / WP 6.4 requirements check with admin notice and activation block; the file stays parseable on old PHP.
- `src/` PSR-4 with fallback autoloader: `Plugin` (service container, standby/active boot), `Lifecycle` (activation, deactivation, version upgrades), `Contracts\Service`.
- `Compat\BetterDocsGuard`: standby while BetterDocs free/Pro is active or `FX_DOCS_FORCE_STANDBY` is true; admin notice (plugins, dashboard, docs screens) linking to `docs/CUTOVER.md`.
- Settings stores: option `fx_docs_settings` (URL segments matching discovery) and per-KB term meta `_fx_docs_kb_settings` (landing groups, card and TOC options, component switches); schema-driven sanitizing.
- `uninstall.php`: removes only `fx_docs_*` / `_fx_docs_*` data and own tables; `FX_DOCS_KEEP_DATA_ON_UNINSTALL`.
- WP-CLI `wp fx-docs status`.
- Hungarian translation (`languages/flexium-docs-hu_HU.po/.mo`) + `.pot`.
- Dev tooling: `composer.json` (PHPCS, WPCS 3, PHPCompatibilityWP), `phpcs.xml.dist`, `tests/smoke.sh` (53 checks), `.gitattributes` release zip rules.
- Docs: `ARCHITECTURE.md`, `HOOKS.md`, `CUTOVER.md` (draft), `CLAUDE.md`.
