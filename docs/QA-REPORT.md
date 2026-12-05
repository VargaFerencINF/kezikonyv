# Final QA report (Phase 12)

Date: 2026-12-05, version 1.0.0. Site under test: a fresh copy of the beta site after the cutover dry run (`docs/CUTOVER.md` steps 3–6) with the real BetterDocs export of 2026-11-30: 2 knowledge bases, 97 categories, 310 docs, theme Twenty Twenty-Five, PHP 8.3, SQLite. Requests to the live site (flexium.hu, where the imported images still point) were blocked in the browser runs.

## Checklist

| # | Item | Result | Evidence |
|---|---|---|---|
| 1 | Both KBs completely separate: landing, tree, breadcrumbs, search scope, settings | **pass** | 409 docs pages crawled: no KB home, category or doc page links into the other KB's categories or docs; breadcrumbs of all 407 category and doc pages lead through their own KB (visible trail and BreadcrumbList); search with `kb=` returned only docs of that KB (4 queries, 51 results, 0 outside); settings are per KB (Docs → Settings, one tab per KB; smoke `kb_settings`). |
| 2 | Every new URL 200; every old URL 301 to its new URL; no redirects on canonical URLs | **pass** | 410 / 410 new URLs (root, 2 KB homes, 97 categories, 310 docs) answer 200 without redirect. `wp fx-docs parity`: all 439 old URLs of `docs/url-inventory.csv` as expected (220 × 200, 219 × 301, incl. the 29 KB pagination pages). Of the 47 old-site URL variants of `docs/discovery-data/live-probe-samples.tsv`, 32 behave exactly like on the old site (after the fixes of this phase: old `/docs/…` base, `?p={old id}`, `…/N/`, `docs feed`, `authors/…`, renamed doc vs. category slug) and 15 now redirect (301) to the canonical page where the old site served a duplicate under a non-canonical address (200: pagination, wrong KB, full category chain) or a 404 (feeds, doc directly under the base). |
| 3 | Imported content renders without raw BetterDocs shortcodes | **pass** | 0 shortcode-like texts (`[betterdocs_…]`, `[link_from_postid …]`, `[tag attr=…]`) in the visible text of the 410 pages; 0 docs keep `[link_from_postid]` after the import (474 rewritten); `Compat\LinkFromPostId` and the BetterDocs shortcode aliases stay as safety nets. |
| 4 | Theme override works for every template | **pass** | Every file of `templates/` (6 page templates, 23 parts) copied to `{theme}/flexium-docs/` with a marker: all 29 rendered from the theme (docs root, both KB homes, categories, a long doc, search, tag archive, shortcode page). |
| 5 | One H1 per page, valid heading order | **pass** (templates) | 410 / 410 pages have exactly one H1; 0 level jumps outside the doc content. Note: 90 imported docs skip levels inside their own text (e.g. h2 → h4, written that way on the old site); not changed automatically. |
| 6 | Keyboard-only navigation: sidebar, TOC, search, feedback | **pass** | Browser test on real content: sidebar toggle (Enter / Space switch `aria-expanded`), tree links reachable; TOC link + Enter scrolls to the heading and moves focus to it; search combobox (type, ArrowDown sets `aria-activedescendant`, Enter opens the doc, Escape closes the list); helpful vote with Enter (status message, also for a repeated vote); mobile drawer opens with focus inside and closes with Escape. axe WCAG 2.1 AA: 0 violations on 9 sample pages (one found and fixed, see below). |
| 7 | No jQuery, no console errors, assets only on docs pages | **pass** | `window.jQuery` undefined on all docs pages; no JavaScript errors (the only console lines are the intended 404 status of the 404 page and the 409 status of a repeated vote); home page and a blog post load no Flexium Docs asset, a doc page loads 6. |
| 8 | PHPCS clean, no PHP notices with WP_DEBUG on | **pass** | `vendor/bin/phpcs` clean; debug.log has no line from Flexium Docs after the crawl of 410 pages, the browser runs and the smoke test (334 checks). |
| 9 | Page weight and query count per template documented (before / after vs BetterDocs) | **pass** | Table below. |
| 10 | HOOKS.md complete with every action / filter and an example | **pass** | All 91 `fx_docs_*` hooks of `src/` and `templates/` are in HOOKS.md (checked by script); each section has an example (related hooks share a section). |

## Page weight and queries

Medians per template. "BetterDocs (same site)" = BetterDocs 4.9.7 free, default settings, on a copy of the same site (same content, theme and server); "old live site" = flexium.hu as measured in discovery (BetterDocs Pro + Elementor theme; not measured again to protect the server).

| Template | | Flexium Docs 1.0.0 | BetterDocs (same site) | Old live site |
|---|---|---|---|---|
| Docs root | HTML (gzip) | 72 KB (13 KB) | 84 KB (15 KB) | 1.2–2.0 MB per page (mostly inline CSS) |
| | CSS + JS (gzip) | 69 KB (18 KB) | 828 KB (183 KB), incl. jQuery | |
| | DB queries / server time | 26 / 49 ms | 150 / 143 ms | not measured |
| KB home | HTML (gzip) | 138 KB (18 KB) | (no KB homes in the free version) | |
| | CSS + JS (gzip) | 69 KB (18 KB) | | |
| | DB queries / server time | 36 / 77 ms | | |
| Category | HTML (gzip) | 82 KB (14 KB) | 284 KB (26 KB) | |
| | CSS + JS (gzip) | 83 KB (20 KB) | 938 KB (189 KB) | |
| | DB queries / server time | 37 / 82 ms | 844 / 663 ms | |
| Doc | HTML (gzip) | 100 KB (18 KB) | 313 KB (35 KB) | |
| | CSS + JS (gzip) | 118 KB (29 KB) | 1032 KB (201 KB) | |
| | DB queries / server time | 37 / 87 ms | 847 / 661 ms | |

A page of the site without docs content costs 27–32 queries with this theme: Flexium Docs adds about 10, independent of the size of the knowledge base. Images of the content are not included (they are the same).

## Found and fixed in this phase

- **Query count grew with the size of the KB** (real content: KB home 950, doc 140–200 queries): every permalink loaded the doc's terms and meta one by one. `Front\View::prime()` now loads every doc of the current KB with its terms and meta, and the category terms with their meta, in a few queries; a frozen URL category skips the name-order query. Smoke `performance` guards it.
- **Old addresses that 404ed** although the old site redirected them: old `/docs/…` base, `?p={old id}` (ids change on import), KB and category pagination, numeric page suffix, feeds, BetterDocs author archives; a renamed doc whose old slug equals a category slug went to the category.
- **Invisible text**: button-like links styled inline in two imported docs (white text on purple) were recoloured by the doc CSS (`!important`); the inline colour now wins (`SingleComponents::important_link_styles()`).

## Not covered

- Real image files: the copied uploads folder was not available; `--media=local` is covered by the smoke test only. The screenshots in `docs/screens/phase12/` show empty image areas for the same reason (requests to the live site were blocked).
- Category icons and KB header images: old attachment ids are not imported; they must be set again after the import (`wp fx-docs preflight` lists categories without icon).
- The old live site was not measured again (fragile server); its numbers come from discovery.

## Addendum: parallel mode next to BetterDocs (Phase 13, 1.1.0)

Copy of the site with BetterDocs 4.9.7 active (archive on `/dokumentacio/`, docs on `/docs/…`), Flexium Docs never installed before (no `_fx_docs_*` data), then:

| Check | Result |
|---|---|
| BetterDocs untouched by activation and import | **pass**: 59 BetterDocs URLs (archive, 40 docs, 15 categories, home, sitemaps) byte-identical before / after; 0 `_fx_docs_*` keys on BetterDocs posts and terms; 311 BetterDocs docs unchanged. |
| Test copy works | **pass**: 410 / 410 pages under `/dokumentacio-teszt/` answer 200, one H1, no raw shortcodes, no jQuery; `noindex, follow`; not in any sitemap. Queries 54–57 per docs page (BetterDocs adds about 7 on every page of the site). |
| Switch locked while BetterDocs is active | **pass**: unticking and saving keeps it on. |
| Switch after BetterDocs is removed | **pass**: `/dokumentacio/` serves the docs, indexable; 439 / 439 old addresses as expected; 343 / 343 doc links canonical after the automatic rewrite; `/dokumentacio-teszt/…` 301 to the real address. |
| Importer never touches BetterDocs objects | **pass** after a fix found in this rehearsal (smoke check with a BetterDocs doc carrying our import id). |
