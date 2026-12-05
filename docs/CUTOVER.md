# Cutover guide (draft)

> Draft from Phase 2. The full runbook is written and dry-run in **Phase 12**.

Flexium Docs replaces BetterDocs. The two must never be active at the same time: they register the same post type (`docs`), taxonomies (`doc_category`, `doc_tag`, `knowledge_base`) and URLs. While BetterDocs (free or Pro) is active, Flexium Docs stays in **standby** and registers nothing.

## Plan

The new flexium.hu is built as a separate (beta) site that never runs BetterDocs. During development it uses a small demo database (`wp fx-docs demo seed`) and its own URL structure (`/dokumentacio/{kb}/{category}/{doc}/`). Real content arrives through the BetterDocs import module (phase 11b), which also redirects every old URL (301) to its new URL. Cutover = launching the new site on the flexium.hu domain.

## Outline (to be completed in Phase 12)

1. Full backup of the live site (files + DB).
2. Import the real docs content into the new site (phase 11b), as late as possible (docs are still being written; the import can be repeated):
   - On the old site: BetterDocs export (`.xml`) and a fresh docs index CSV with `id,modified,link` (`tools/discovery` on the beta / a copy; the export has no modification dates). Copy `wp-content/uploads` to the new site (the export has no media).
   - On the new site: `wp fx-docs demo reset --yes`, then `wp fx-docs import-betterdocs export.xml --docs-index=docs-index.csv --dry-run`, then without `--dry-run` (add `--media=local` when the uploads were copied and the domain changes). Or Docs → Import with a `.zip` of both files (server upload limit!).
   - Re-running it later updates only changed docs; docs edited on the new site in between are reported as conflicts and kept unless `--force`.
   - `wp fx-docs import-redirects --inventory=docs/url-inventory.csv --source=https://flexium.hu/ > checks.csv` and `wp fx-docs parity --csv=checks.csv`: every old address 200 or 301 to its new address.
   - Set the 20 category icons again (old attachment ids are not imported).
   - Open: rules of the Redirection plugin on the old site (if any) are not in the export.
3. On the new site: date format `Y.m.d.` (Settings › General, as on the old site: "2025.12.18."), site language Hungarian. Flexium Docs active, demo removed (`wp fx-docs demo reset --yes`), permalinks flushed, `wp fx-docs reindex`, `wp fx-docs parity --csv=<old URLs with expected targets>`: every old URL 301 → new URL, every new URL 200.
4. Switch the domain to the new site.
5. Post-launch checks: sitemaps (core `wp-sitemap.xml` or Yoast; **do not** activate Google XML Sitemaps, which listed noindexed category URLs on the old site), submit the sitemap in Search Console, 404 log. With Yoast, optionally set the docs title template to `%%title%% %%sep%% %%fx_docs_kb%% %%sep%% %%sitename%%`.
6. Rollback: point the domain back to the old site (it is never modified).

## If you see the standby notice

- **"BetterDocs is active"**: deactivate BetterDocs Pro, then BetterDocs. Flexium Docs switches on by itself on the next page load.
- **"FX_DOCS_FORCE_STANDBY is set"**: remove `define( 'FX_DOCS_FORCE_STANDBY', true );` from `wp-config.php`.
- Check the mode with `wp fx-docs status`.
