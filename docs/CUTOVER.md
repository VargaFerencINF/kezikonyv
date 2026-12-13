# Cutover runbook

Flexium Docs replaces BetterDocs on flexium.hu. It is installed **on the live site, next to BetterDocs**: since 1.1.0 it has its own post type and taxonomies (`fx_doc`, `fx_doc_category`, `fx_doc_tag`, `fx_knowledge_base`), so the two never share or overwrite anything. While BetterDocs is active, Flexium Docs runs in **parallel (test) mode**: every docs page lives under `/dokumentacio-teszt/`, is not indexed and is left out of the sitemaps. When the new docs are approved, BetterDocs is removed and the switch is turned off: the docs take over `/dokumentacio/`.

Rehearsed on a copy of a site with BetterDocs 4.9.7 active and the real export of 2026-11-30 (results in `docs/CHANGELOG.md` › Phase 13). Commands are WP-CLI on the live site; every step also has an admin screen.

## Overview

| Step | What | Visitors see |
|---|---|---|
| 1 | Backup | BetterDocs |
| 2 | Install and activate Flexium Docs | BetterDocs (new docs only under `/dokumentacio-teszt/`, noindex) |
| 3 | Import the BetterDocs export | BetterDocs |
| 4 | Test and fine-tune under `/dokumentacio-teszt/` (as long as needed; import again for newer docs) | BetterDocs |
| 5 | Switch: remove BetterDocs, turn parallel mode off | Flexium Docs on `/dokumentacio/` |
| 6 | After the switch | Flexium Docs |

## 1. Backup

Full backup of files and database (host panel or `wp db export`). Keep it until T+30 days.

## 2. Install

1. Plugins → Add New → Upload Plugin: `flexium-docs.zip` (or copy the folder to `wp-content/plugins/flexium-docs/`), activate.
2. Flexium Docs sees BetterDocs and switches to parallel mode by itself; the admin menu is called **Flexium Docs (teszt)**, a notice shows the test address. Check: `wp fx-docs status` (mode `active`, betterdocs detected) and `wp fx-docs preflight` (warns: parallel mode).
3. Nothing changes for visitors: BetterDocs keeps `/dokumentacio/…`, its content and its sitemap entries.

The global `/sitemap.xml` of flexium.hu is made by **Google XML Sitemaps**; keep it. Flexium Docs adds itself there (`Compat\GoogleXmlSitemaps`, nothing to tick in its settings): in parallel mode nothing of the docs is listed, after the switch the index gets `fx_doc-sitemap.xml`, `fx_doc_category-sitemap.xml` and `fx_knowledge_base-sitemap.xml` in place of the BetterDocs ones (`docs-`, `doc_category-`, `knowledge_base-sitemap.xml`, gone with BetterDocs), and the docs root plus the categories with docs only in sub-categories go into `sitemap-misc.xml`. Docs marked noindex in Yoast stay out (90 docs on the old site; the old sitemap listed them anyway). After the switch: open `/sitemap.xml` and check the three new entries. Yoast SEO may stay too (Flexium Docs feeds its sitemaps the same way).

## 3. Import

1. Export from BetterDocs (the same `.xml` export as `betterdocs.2026-11-30.xml`). It holds author e-mails: keep it out of shared folders, delete it after the switch.
2. Modification dates: BetterDocs exports have none. Optional, but recommended (otherwise every "Frissítve" date is the publish date):

   ```bash
   wp post list --post_type=docs --post_status=publish --fields=ID,post_modified_gmt,url --format=csv > docs-index.csv
   ```

3. Import:
   - **Admin:** Flexium Docs (teszt) → Import → upload the `.xml`, or a `.zip` of the `.xml` and `docs-index.csv` (smaller, under the upload limit) → check the report → Start import.
   - **WP-CLI:** `wp fx-docs import-betterdocs betterdocs.xml --docs-index=docs-index.csv --dry-run`, then without `--dry-run`.
4. What it takes over: knowledge bases, the category tree with order and KB, tags, docs with dates and authors, doc order per category, Yoast data, view counts; the category icons and the KB header images (same media library: same images); links between docs are rewritten to the new addresses. Images inside the docs keep their addresses (same site). FAQ (`betterdocs_faq`) is not imported.
5. Real export: 2 KBs, 97 categories, 310 docs in about 17 seconds.

The import can be repeated at any time with a newer export: changed docs are updated, new ones added; docs edited in Flexium Docs since their import are kept and reported (overwrite only on purpose: the checkbox / `--force`).

## 4. Test under `/dokumentacio-teszt/`

- Both KBs: `/dokumentacio-teszt/kezikonyv/`, `/dokumentacio-teszt/tudasbazis/`; categories, long docs (table of contents), docs with images and tables, search, "Hasznos volt?", help form; phone, tablet, desktop.
- The live theme and plugins (header, footer, menus, Polylang) around the docs pages.
- Settings: Flexium Docs (teszt) → Settings (KB tabs: cards, TOC, related docs), Order, landing groups on the KB screens; icons can be changed on the category screens.
- `wp fx-docs preflight` lists what is still open.
- The test pages are `noindex` and not in any sitemap; they can be shared with testers.

## 5. Switch

1. Last import with a fresh export (step 3), if docs were written in BetterDocs since. For a clean start instead (nothing kept from earlier imports, tabs and icons set again): Flexium Docs (teszt) → Import → "Start over" (or `wp fx-docs reset-content --yes`), then the import of the fresh export.
2. Plugins: deactivate **BetterDocs Pro**, then **BetterDocs**, then delete them (their data may stay in the database; Flexium Docs never uses it).
3. Flexium Docs (teszt) → Settings → URLs: untick **Parallel (test) mode** → Save. (While BetterDocs is active the box cannot be unticked.) Between steps 2 and 3 the docs addresses answer 404: do them one right after the other.
4. What happens: the docs move to `/dokumentacio/`, the rewrite rules are rebuilt, the links in the docs follow the new base, the pages become indexable and enter the sitemaps, the old BetterDocs addresses (full category chains, `non-knowledgebase`, renamed docs, `/docs/…`, `?p={old id}`, pagination) answer with 301 to the new ones, and `/dokumentacio-teszt/…` redirects too.
5. Checks:

   ```bash
   wp fx-docs preflight --launch
   wp fx-docs import-redirects --inventory=docs/url-inventory.csv --source=https://flexium.hu/ > old-urls.csv
   wp fx-docs parity --csv=old-urls.csv --failures-only
   wp fx-docs link-audit
   ```

   Expected: no failures; `All 439 URLs as expected.`; menus / pages / widgets with links to redirected docs addresses listed by `link-audit` (update them).

## 6. After the switch

- W3 Total Cache: Performance → "Empty all caches" right after the switch (pages cached while BetterDocs answered on `/dokumentacio/` must not be served).
- Sitemap: `/sitemap.xml` (Google XML Sitemaps) now lists `fx_doc-sitemap.xml`, `fx_doc_category-sitemap.xml`, `fx_knowledge_base-sitemap.xml` instead of the BetterDocs entries; nothing to tick or resubmit (same address). Search Console: watch coverage and 404s for a week.
- A few searches, a "Hasznos volt?" vote and a help form message (the e-mail arrives).
- Docs → Statistics: views and searches count from the switch.
- After 30 days: delete the export and the docs index CSV.

## Rollback

- **Before the switch:** deactivate Flexium Docs; BetterDocs was never touched. To remove the imported copy too: delete the plugin (its settings and tables go; the imported `fx_doc` posts and terms stay in the database unless deleted by hand).
- **After the switch:** reinstall and activate BetterDocs Pro + BetterDocs (their data is still in the database). Flexium Docs goes back to parallel mode by itself (its docs move to `/dokumentacio-teszt/`). Docs written in Flexium Docs in the meantime are not in BetterDocs.

## Standby

`define( 'FX_DOCS_FORCE_STANDBY', true );` in `wp-config.php` makes Flexium Docs register nothing (emergency switch). Check the mode with `wp fx-docs status`.
