# Cutover guide (draft)

> Draft from Phase 2. The full runbook is written and dry-run in **Phase 12**.

Flexium Docs replaces BetterDocs. The two must never be active at the same time: they register the same post type (`docs`), taxonomies (`doc_category`, `doc_tag`, `knowledge_base`) and URLs. While BetterDocs (free or Pro) is active, Flexium Docs stays in **standby** and registers nothing.

## Plan

The new flexium.hu is built as a separate (beta) site that never runs BetterDocs. During development it uses a small demo database (`wp fx-docs demo seed`) and its own URL structure (`/dokumentacio/{kb}/{category}/{doc}/`). Real content arrives through the BetterDocs import module (phase 11b), which also redirects every old URL (301) to its new URL. Cutover = launching the new site on the flexium.hu domain.

## Outline (to be completed in Phase 12)

1. Full backup of the live site (files + DB).
2. Import the real docs content into the new site (importer, before Phase 12), including the redirect list (old slugs, Redirection rules).
3. On the new site: date format `Y.m.d.` (Settings › General, as on the old site: "2025.12.18."), site language Hungarian. Flexium Docs active, demo removed (`wp fx-docs demo reset --yes`), permalinks flushed, `wp fx-docs reindex`, `wp fx-docs parity --csv=<old URLs with expected targets>`: every old URL 301 → new URL, every new URL 200.
4. Switch the domain to the new site.
5. Post-launch checks: sitemaps (core `wp-sitemap.xml` or Yoast; **do not** activate Google XML Sitemaps, which listed noindexed category URLs on the old site), submit the sitemap in Search Console, 404 log. With Yoast, optionally set the docs title template to `%%title%% %%sep%% %%fx_docs_kb%% %%sep%% %%sitename%%`.
6. Rollback: point the domain back to the old site (it is never modified).

## If you see the standby notice

- **"BetterDocs is active"**: deactivate BetterDocs Pro, then BetterDocs. Flexium Docs switches on by itself on the next page load.
- **"FX_DOCS_FORCE_STANDBY is set"**: remove `define( 'FX_DOCS_FORCE_STANDBY', true );` from `wp-config.php`.
- Check the mode with `wp fx-docs status`.
