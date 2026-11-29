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
