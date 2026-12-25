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

### Phase 3: Data model (2026-11-29)

- Version 0.2.0.
- `docs` post type and `doc_category` / `doc_tag` / `knowledge_base` taxonomies with the BetterDocs names, REST bases, hierarchy, capabilities and supports; block editor works for docs.
- Capabilities and role defaults copied from BetterDocs 4.9.7, granted on activation / upgrade.
- `Content\Meta`: own keys `_fx_docs_kb`, `_fx_docs_order`, `_fx_docs_icon_id`, `_fx_docs_docs_order`, `_fx_docs_url_category`; BetterDocs keys read as fallback, never written. Registered with types, sanitizing and REST visibility for editors.
- `Content\Relations`: doc → KB, doc → URL category (name ASC, ties by term id, frozen meta wins), category → KB (explicit or inherited).
- `Content\CategoryTree`: cached forest, per-KB trees, unique subtree counts, doc order, invalidation hooks.
- Admin: KB selector, order and Media Library icon picker on category screens, KB/icon/order columns; KB order field/column; KB and category filters in the docs list.
- `wp fx-docs tree` (markdown matching the discovery snapshot, or JSON).
- Helpers: `fx_docs_get_knowledge_bases()`, `fx_docs_get_kb_for_category()`, `fx_docs_get_doc_kb()`, `fx_docs_get_doc_url_category()`, `fx_docs_get_category_icon_id()`, `fx_docs_get_category_icon()`, `fx_docs_get_kb_tree()`, `fx_docs_get_category_node()`.
- Hooks: `fx_docs_post_type_args`, `fx_docs_taxonomy_args`, `fx_docs_default_capabilities`, `fx_docs_doc_url_category`, `fx_docs_category_forest`, `fx_docs_tree_flushed`.
- Smoke test: 98 checks (data model fixture with the old site's edge cases); browser check of the admin screens.
- Fixed during testing: a native `intval` sanitize callback fataled under PHP 8 (sanitize_meta passes 4 arguments).

### Plan update (2026-11-29)

- Phase 3b changed: a small demo database (2 KBs, a few categories, ~10 doc templates), not a copy of the live site.
- New phase 11b: import of a BetterDocs export (`.zip` or plain export files) via admin screen and WP-CLI; the full URL parity run moves after it.
- Added `docs/ROADMAP.md` (phase order, status, open decisions). Details in `docs/DISCOVERY.md` §14.

### Phase 3b: Demo database (2026-11-30)

- `wp fx-docs demo seed [--reset]`, `demo reset [--yes]`, `demo urls`: small fixed demo set (2 KBs, 10 categories over 3 levels, 10 published docs + 1 draft, 6 SVG files) with block content and the expected old-site URL of every object.
- Every doc is a test case for later phases (TOC, video, table, image, multi-category URL rule, category without KB, deepest category, slug collision, uncategorized, old-slug redirect, draft).
- Safety: objects marked `_fx_docs_demo`; seeding refuses when a demo slug is used by real content; reset touches marked objects only.
- Fix: uninstall now removes the demo objects before deleting `_fx_docs_*` meta (previously they would have stayed as unmarked "real" content).
- Hooks: `fx_docs_demo_seeded`, `fx_docs_demo_reset`.
- Smoke test: 114 checks (demo seed, idempotency, expected URLs vs. data model for all 20 objects, conflict protection, reset, uninstall). All demo docs open without invalid blocks in the block editor.

### Plan update (2026-11-30)

- URL structure decided: knowledge base → category → doc, `/dokumentacio/{kb}/{category}/{doc}/`. No 1:1 old-site parity in the routing layer; old URLs move to the BetterDocs import module (phase 11b). Open Phase 4 details in `docs/ROADMAP.md`.

### Phase 4: Routing (2026-11-30)

- Own URL structure: `/dokumentacio/{kb}/{category}/{doc}/` (+ root, KB home, category, `/dokumentacio/cimke/{tag}/`). Sub-categories use their own slug; categories without KB inherit the parent's KB; docs without category use `egyeb`; default (first) KB as last resort.
- `Routing\Urls`: permalink filters for docs, KBs, categories, tags and the docs root; drafts keep core's preview link; editor sample permalink keeps the slug editable.
- `Routing\Router`: one catch-all rewrite rule, PHP resolution, canonical 301s (wrong KB/category, missing segments, old BetterDocs-style paths, old slugs), 404 otherwise; no feeds/pagination, feed links hidden; `X-FX-Docs-Route` debug header; rules flushed after activation and base changes, deleted on deactivation.
- Settings: `uncategorized_segment` default `egyeb`, `tag_base` default `cimke`, `non_kb_segment` removed.
- `fx_docs_is_docs_context()` now detects docs pages.
- WP-CLI: `wp fx-docs resolve <path>`, `wp fx-docs parity [--demo|--csv] [--base-url]`.
- Hooks: `fx_docs_doc_url`, `fx_docs_term_url`, `fx_docs_resolve`, `fx_docs_redirect_status`.
- Demo: new expected URLs, 1 tag, 40 URL checks (24 × 200, 9 × 301, 7 × 404).
- `docs/PROJECT-BRIEF.md` rewritten to the decisions so far (demo database, own URLs, BetterDocs import module 11b, cutover).
- Verified: smoke test 118 checks; `wp fx-docs parity --demo` 40/40 over HTTP; base change flushes rules.

### Phase 5: Templates and design (2026-12-01)

- Version 0.3.0.
- Claude Design mockups (`designs/`) integrated: shared base, landing, category and doc CSS + scripts copied 1:1 into `assets/`; plugin additions in a marked block (real search form, optional header image, docs root cards, empty states).
- `Templates\Loader`: template selection with theme override (`{theme}/flexium-docs/`), `fx_docs_template_path`, body classes, assets only on docs pages, optional Inter font (`load_font`). `Templates\Theme`: classic and block theme wrappers (block template parts rendered before `wp_head`).
- Templates: docs root, KB home (hero, group nav, folders with category cards), category (header, sidebar, docs, recursive sub-category folders), tag, single doc (header, sidebar, content, updated, share, prev/next, rail action). One H1 per page.
- `Front\View` (breadcrumbs, landing groups, sidebar, adjacent docs, share links), `Front\Icons` (design icon set).
- Admin: KB edit screen with header image picker and an accessible landing groups editor (label, icon, ordered categories).
- KB settings: `hero_image_id`, group `icon`, `card_title_tag` default `h3`; global `load_font`.
- Demo: header image, group icons. Hungarian strings for the front end (Kezdőlap, Keresés, Tovább, Frissítve, …).
- Fixed during testing: block themes got the theme-compat header (deprecation notices, duplicate H1) and missed the navigation block's script module.
- Verified: smoke test 137 checks (incl. HTTP: one H1 per page, assets only on docs pages, parity 40/40); browser test of the landing groups editor; screenshots of all templates at 1440 / 768 / 390 px in `docs/screens/phase5/` (no horizontal overflow, no JS errors).

### Phase 6: Single doc components (2026-12-01)

- Version 0.4.0 (creates table `{prefix}fx_docs_feedback` on upgrade, `Data\Schema`).
- `Front\Toc`: stable, unique, Hungarian-safe heading ids (`Árvíztűrő` → `arvizturo`, `-2`, `-3` on duplicates, existing ids kept) and `#` copy links on `h{toc_levels}`; TOC box in the rail with level indent, hidden under `toc_min_headings`.
- `Front\SingleComponents`: reading time (UTF-8 word count, `reading_wpm`), print button + `fx-docs-print.css`, related docs (tags → URL category, same KB, `related_limit`, cached), "Hasznos volt ez a cikk?" vote with optional message, "Szükséged van még segítségre?" help form (design markup). Each switchable per KB (`components`: `toc`, `reading_time`, `print`, `related`, `feedback`, new `help_form`).
- REST `flexium-docs/v1`: `POST /feedback`, `POST /feedback/{id}/message`, `POST /help` (nonce, one vote per visitor and doc via salted hash, rate limits, honeypot).
- Settings: global `help_email`; KB `related_limit` (0–20).
- `assets/js/doc-extras.js`; new icons clock, printer, thumbs-up, thumbs-down; template action `fx_docs_header_after_meta`.
- Hooks: `fx_docs_toc_headings`, `fx_docs_reading_time`, `fx_docs_related_doc_ids`, `fx_docs_related_title`, `fx_docs_feedback_require_nonce`, `fx_docs_rate_limit`, `fx_docs_visitor_ip`, `fx_docs_help_recipient`, `fx_docs_help_mail`, `fx_docs_doc_script_config`, actions `fx_docs_feedback_vote`, `fx_docs_feedback_message`, `fx_docs_help_request_sent`.
- Block themes: header/footer template parts wrapped in `<header>` / `<footer>` like core (needed by print and theme styles).
- Verified: smoke test 177 checks (TOC ids, reading time, related order and cache invalidation, REST vote/duplicate/message/rate limit/help mail, HTTP markup); browser test on 3 docs (short, long, deeply nested): vote + message, help form validation and sending, TOC jump, print view, axe-core WCAG 2.1 AA 0 violations, no horizontal overflow at 1440 / 390 px, no JS errors. Screenshots in `docs/screens/phase6/`.

### Phase 7: Search (2026-12-01)

- Version 0.5.0 (new tables `{prefix}fx_docs_search`, `{prefix}fx_docs_search_log`; index rebuilt after upgrades).
- `Search\Normalizer` (Hungarian accent folding, length-preserving), `Search\Index` (sync on save / terms / trash / delete, KB re-sync on category changes, rebuild), `Search\Engine` (all terms as substrings, SQL ranking exact title > title prefix > title > headings > body, cached by index version), `Search\Highlighter` (`<mark>` on the original text, snippets), `Search\Log` (anonymous daily aggregates).
- REST: `GET /flexium-docs/v1/search`, `POST /flexium-docs/v1/search/log`; shared `Support\Visitor` (visitor hash, rate limits, page nonce) used by the feedback routes too.
- Live search dropdown on every search bar (`assets/js/search.js`, ARIA combobox, keyboard, screen-reader status, "all results" link); results page `/dokumentacio/{kb}/?fx_docs_s=` and `/dokumentacio/?fx_docs_s=` (no-JS fallback, noindex, "search every KB" link).
- WP-CLI: `wp fx-docs reindex`, `wp fx-docs search`, `wp fx-docs search-log`.
- Helpers `fx_docs_search()`, `fx_docs_search_url()`, `fx_docs_log_search()`; hooks `fx_docs_search_indexable`, `fx_docs_search_index_fields`, `fx_docs_search_results`, `fx_docs_search_item`, `fx_docs_search_cache_ttl`, `fx_docs_search_log_enabled`, `fx_docs_search_script_config`, `fx_docs_search_reindexed`.
- Demo: "zárolás" text in one doc of each KB (accent and KB scope tests).
- Fixed: the landing mockup script put `aria-expanded` on the nested category title `<span>` (axe `aria-allowed-attr`); now only on its toggle link. The hero no longer clips the open results dropdown.
- Decision: LIKE (substring) matching instead of MySQL FULLTEXT, for Hungarian compounds (ARCHITECTURE.md › Search).
- Verified: smoke test 213 checks ("zarolas" = "zárolás" = "ZÁROLÁS", KB scope in both KBs, ranking, index sync on edit / tag / trash / password / category KB change, REST, log aggregation without personal data, results page over HTTP); browser test of the live search (keyboard, ARIA, Esc, Enter, click outside, no-results, logging after 2 s, mobile, no-JS form), axe WCAG 2.1 AA 0 violations on the KB home with the dropdown open and on the results page; p95 78 ms uncached with 410 docs. Screenshots in `docs/screens/phase7/`.

### Phase 8: Shortcodes and BetterDocs compatibility (2026-12-02)

- Native shortcodes `[fx_docs_search]`, `[fx_docs_category_grid]`, `[fx_docs_category_list]`, `[fx_docs_popular]`, `[fx_docs_feedback]` (`Front\Shortcodes`), rendered through the template parts; new parts `category-grid`, `category-list`; `category-card` got `show_icon`, `show_count`, `nested`, `show_docs`; `related` got `id` / `slot`.
- Popular docs (`View::popular()`): views (phase 11) > helpful votes > last modified.
- BetterDocs shortcode aliases with attribute mapping (`Compat\BetterDocsShortcodes`), setting `betterdocs_shortcodes`.
- Embedded assets: `Templates\Loader::enqueue_embed()`, head detection for the queried post, `assets/js/embed.js`; embeds respect the block theme content width; grid `columns` is a maximum.
- Hooks: `fx_docs_shortcode_html`, `fx_docs_popular_doc_ids`, `fx_docs_betterdocs_shortcode_atts`, `fx_docs_enqueue_embed_assets`.
- Gutenberg blocks (optional in the brief) not built: waiting for a decision.
- Verified: smoke test 248 checks (every shortcode and attribute, aliases and their mapping, setting off, foreign tag left alone, assets in the head of a normal page, no raw shortcode text); browser test of both test pages (live search, grid columns, nested toggle, vote and help dialog on a normal page, mobile), axe WCAG 2.1 AA 0 violations on every embed, no JS errors; earlier browser suites unchanged. Screenshots in `docs/screens/phase8/`.

### Phase 9: Design integration and QA (2026-12-02)

- Version 0.5.1 (CSS changes; asset cache busting).

- Design QA against the three mockups at 1440 / 768 / 390 px: side-by-side screenshots (`docs/screens/phase9/`), computed-style comparison of 57 key elements, theme bleed audit of every element on 10 pages. Result and difference list: `docs/DESIGN-QA.md` (no styling difference on comparable elements; the rest is demo content and site settings).
- Fixed theme bleed: heading `letter-spacing` from the block theme, 3 px table header border from the core table block.
- Brand colours as `--fxd-*` tokens on `.fx-docs` (`tools/design-tokens.py`, 21 new tokens, ~200 literals replaced), pixel-identical before / after on 22 screenshots.
- Tools: `tools/design-tokens.py` (`--check`), `tools/design-qa/` (compare, bleed audit, side-by-side composer).
- Smoke test: colour token check, theme override of `single.php` and a template part over HTTP (251 checks).
- CUTOVER.md: set the site date format to `Y.m.d.` on the new site.

### Phase 10: SEO and structured data (2026-12-02)

- Version 0.6.0.

- Settings: `index_categories` (default on), `index_tags` (default off), `seo_output`, `title_separator` ("|").
- `Seo\Context`, `Seo\Head` (robots, title "{page} | {KB} | {site}", meta description, archive canonical, Open Graph / Twitter, JSON-LD), `Seo\Schema` (Organization, WebSite, BreadcrumbList, WebPage + TechArticle, CollectionPage + ItemList), `Seo\Sitemaps` + `Seo\RootSitemapProvider`, `Seo\Integrations` (Yoast SEO, Rank Math).
- Hooks: `fx_docs_seo_title_parts`, `fx_docs_seo_description`, `fx_docs_seo_canonical`, `fx_docs_seo_indexable`, `fx_docs_seo_output`, `fx_docs_seo_open_graph`, `fx_docs_schema_graph`, `fx_docs_schema_organization`, `fx_docs_schema_article_type`, `fx_docs_sitemap_excluded_taxonomies`.
- `tools/schema-validate.py`: offline JSON-LD validation against the schema.org vocabulary and Google's rules.
- Verified: smoke test 266 checks (titles, descriptions, canonical, robots per setting, JSON-LD, sitemaps: 23 docs URLs all 200 without redirect, category toggle); JSON-LD 0 errors on doc, category, KB home and docs root with own output, Yoast SEO 29.0 and Rank Math 1.0.283; Yoast sitemap 0 bad URLs; no duplicate output with an SEO plugin.
- Plan: Gutenberg blocks (search, category grid, switchable) moved to phase 11 (decided 2026-12-02).

### Phase 11: Admin experience, analytics, blocks (2026-12-03)

- Version 0.7.0 (new table `{prefix}fx_docs_views`).
- Docs → Settings (`Admin\SettingsPage`): general tab + one tab per KB. New settings `track_views`, `track_editor_views`, `blocks`.
- Docs → Order (`Admin\OrderPage`, `assets/js/admin-order.js`, REST `POST /order`): KBs, landing groups, categories, docs; pointer + keyboard; editors allowed.
- Doc edit screen: URL category box (`Admin\UrlCategoryBox`).
- Analytics: view counter (`Analytics\ViewCounter`, REST `POST /view`, beacon in doc-extras.js), Docs → Statistics (`Admin\StatsPage`, `Analytics\Stats`) with date range, KB filter, chart, five reports and CSV export.
- Gutenberg blocks `flexium-docs/search` and `flexium-docs/category-grid` (`Blocks\Blocks`, `blocks/*/block.json`, `assets/js/blocks.js`), switchable.
- Fixed: `Relations` bypassed the term cache (N+1 in every doc list); shortcode / block grids follow the landing group order.
- Hooks: `fx_docs_settings_capability`, `fx_docs_order_capability`, `fx_docs_stats_capability`, `fx_docs_settings_fields`, `fx_docs_count_view`, `fx_docs_is_bot`, `fx_docs_view_counted`, `fx_docs_order_saved`.
- Verified: smoke test 290 checks (capabilities: editor orders and sees statistics, author / visitor refused; foreign ids ignored; landing group order; view counting and bots; statistics, CSV injection; URL category box with nonce; blocks); browser test as editor (drag, buttons, Alt + arrows, save, front end follows; statistics; CSV download; settings refused) and admin (settings and KB tab saved), block editor (URL category box, both blocks inserted with live preview); axe WCAG 2.1 AA 0 violations on the order, statistics and settings screens; queries: statistics 10 for 30 or 365 days with no repeated query, order screen 0 with a cached tree. Query Monitor could not run on the test site (it stops with its own fatal error there), so SAVEQUERIES was used. Screenshots in `docs/screens/phase11/`.

### Phase 11b: BetterDocs import (2026-12-05)

- Version 0.8.0.
- `src/Import/`: `WxrReader` (streaming WXR 1.1 / 1.2 reader), `Source` (`.xml` or `.zip` with a docs index CSV), `Importer` (dry run + stepwise, repeatable import with conflict detection), `Job` (uploads of Docs → Import).
- WP-CLI `wp fx-docs import-betterdocs <file> [--docs-index] [--dry-run] [--force] [--media=keep|local] [--author] [--batch]` and `wp fx-docs import-redirects` (old → new URL checks for `wp fx-docs parity --csv`).
- Docs → Import (`Admin\ImportPage`, `assets/js/admin-import.js`, REST `POST /import/step`): upload → dry-run report → stepwise run with progress; files removed afterwards, on cancel, after a day and on uninstall.
- Content: `[link_from_postid id=N]` links and absolute links to old addresses rewritten to the new permalinks; `Compat\LinkFromPostId` as a safety net on `the_content`.
- Router: for 2-segment old paths a category with that slug wins over a doc with the same slug (old `/non-knowledgebase/{category}/` URLs).
- SEO: the own output honours the imported Yoast per-doc noindex (also left out of the core sitemap) and meta description.
- Hooks: `fx_docs_import_copy_meta`, `fx_docs_import_step`, `fx_docs_link_from_postid`. Meta: `_fx_docs_import_id`, `_fx_docs_import_hash`, `_fx_docs_import_modified`.
- Tests: synthetic export in `tests/fixtures/` (the real export holds personal data and stays out of the repo); smoke scenarios `import` (dry run, steps, mapping, URL categories, doc order, links, dates, meta, search, SEO, idempotency, conflict / force, media, REST permissions, cleanup) and `import_guard` (refuses next to demo content).
- Verified with the real export of 2026-11-30 on a test clone: 310 docs, 97 categories, 2 KBs in 22 s; category tree identical to discovery; 480 links rewritten, 0 missing; all 410 old addresses of `docs/url-inventory.csv` answer as expected (220 × 200, 190 × 301); re-import 310 unchanged in 2.7 s; changed export: updates applied, the locally edited doc kept, `--force` overwrites; admin flow (too large `.xml` refused with a message, `.zip` upload, report, run, cancel) in the browser, axe 0 violations; core sitemap 220 docs (90 Yoast noindex left out). Smoke test 331 checks. Screenshots in `docs/screens/phase11b/`.
- Not in a BetterDocs export: media (keep the old addresses or copy the uploads and use `media=local`; category icons must be set again), modification dates (docs index CSV), reactions, FAQ (skipped).

### Phase 12: Cutover runbook and QA (2026-12-05)

- Version 1.0.0.
- `docs/CUTOVER.md`: the full runbook (backup, export + docs index from the old site, preparing the new site, import, old addresses, links on the rest of the site, visual check, launch checklist, switch, after the launch, rollback), dry-run on a fresh copy of the beta site with the real export: demo reset, import of 310 docs in 15 s, 439 / 439 old addresses, 343 / 343 links in the docs canonical, preflight without failures.
- WP-CLI `wp fx-docs preflight [--launch]` (launch checklist) and `wp fx-docs link-audit` (docs links in posts, menus, widgets that redirect or lead nowhere). The docs index also accepts the columns of `wp post list --fields=ID,post_modified_gmt,url` run on the old site.
- Router: old addresses the new site answered with 404 now redirect like on the old site: the old `/docs/…` base (filter `fx_docs_legacy_bases`), `?p={old id}` of imported docs (`Compat\OldPostIds`), KB and category pagination, numeric page suffixes, feeds, BetterDocs author archives; for paths longer than two segments a renamed doc's old slug wins over a category with that slug. `import-redirects` now checks the 29 KB pagination URLs too. Rewrite rules are rebuilt after every plugin update.
- Performance: lists of docs and their permalinks loaded terms and meta per doc (real content: KB home 950, docs 140–200 queries). `View::prime()` loads the docs and category terms of the KB at once; every docs page now runs 36–40 queries (a non-docs page of the site: 27–32). Same content on BetterDocs 4.9.7: 844–847 queries on category and doc pages.
- Inline colours of links in the content win over the doc CSS (white text on purple buttons was invisible in two imported docs).
- `docs/QA-REPORT.md`: the final QA checklist (10 / 10 pass) with evidence, page weight and query count per template against BetterDocs on the same site and the old live site. Screenshots of both KBs at 375 / 768 / 1440 px in `docs/screens/phase12/`.
- Tests: smoke scenario `performance`; demo URL checks now include the old-address variants (46 rows); new checks for the old id lookup and inline link styles.

### Phase 13: Parallel mode on the live site (2026-12-05)

- Version 1.1.0. **Breaking:** own post type and taxonomies `fx_doc`, `fx_doc_category`, `fx_doc_tag`, `fx_knowledge_base` instead of the BetterDocs names (content of a 1.0.0 site must be imported again). Capabilities keep the BetterDocs names.
- Parallel (test) mode (`Compat\ParallelMode`, settings `parallel_mode`, `parallel_base`): on while BetterDocs is active (no more standby), docs under `/dokumentacio-teszt/`, noindex, out of the core / Yoast / Rank Math sitemaps, no rules on the BetterDocs bases, no `?p=` redirects, `[link_from_postid]` rewritten only in our docs. Admin: switch and test base on Settings › URLs (locked while BetterDocs is active), menu "Flexium Docs (test)", notice with the test address (`Admin\ParallelNotice`), `preflight` row. Turning it off moves the docs to `docs_base`: rewrite rules rebuilt whenever the base in use changes (`fx_docs_rules_base`), links in the docs content follow (`Router::rewrite_content_links()`, action `fx_docs_base_changed`), the test base redirects (301).
- Import: BetterDocs names in the export mapped to ours (`WxrReader::NAMES`, Yoast primary term keys too); category icons and KB header images taken over when the attachment exists on the site (kept when changed here since). Lookups by import id, slug and old id match only our post type and taxonomies, and only our docs are updated: found on the rehearsal copy, where BetterDocs docs carried import ids of an earlier version and were converted; now covered by a smoke check.
- Hooks: `fx_docs_parallel_mode`, `fx_docs_base_changed`; `fx_docs_legacy_bases` default adds the test base (when parallel mode is off).
- Verified on a copy with BetterDocs 4.9.7 active (its archive on `/dokumentacio/`): activation and import via Docs → Import (`.zip`, 310 docs, 17 s) left 59 BetterDocs pages (archive, docs, categories, sitemaps) byte-identical, no `_fx_docs_*` key on any BetterDocs object; 410 / 410 test pages 200, noindex, none in the sitemap; the parallel switch stayed on when unticked; after uninstalling BetterDocs and turning the switch off: docs on `/dokumentacio/`, indexable, all 439 old addresses of `docs/url-inventory.csv` as expected, 343 / 343 links in the docs canonical, test addresses 301. Smoke test 347 checks (BetterDocs coexistence instead of standby).
- `docs/CUTOVER.md` rewritten for the live-site installation (install, import, test, switch, rollback). `docs/BACKLOG.md`: development requests not scheduled (icons from the built-in icon set, uninstall content option, 1.0.0 migration, Polylang check).

### Phase 14: Landing page editor (2026-12-05)

- Version 1.2.0.
- Docs → Landing page (`Admin\LandingEditor`, `assets/js/admin-landing.js`, REST `POST /landing/{kb}` and `POST /landing/{kb}/category` in `Rest\LandingController`): one board per knowledge base that mirrors its home page. Header image; tabs (landing groups) added, renamed, given an icon, reordered and deleted (their categories move to "Without tab"); new top-level categories created straight into a tab; category cards moved between tabs and inside them by drag (mouse, pen, touch), up / down buttons, a "tab" select or Alt + arrows; one save. Editors may use it (`manage_knowledge_base_terms`, filter `fx_docs_landing_capability`); action `fx_docs_landing_saved`.
- The groups editor of the KB edit screen is replaced by a summary of the tabs and a link to the new editor (`assets/js/admin-landing-groups.js` removed).
- Home page tab bar with many or long tabs: it already scrolled inside its pill without page overflow; now a faded edge and an arrow button show hidden tabs on either side (`assets/js/nav-overflow.js`, plugin CSS additions). Checked with 8 tabs at 375 / 768 / 1440 px: no horizontal page scroll, the last tab reachable by keyboard and scrolled into view.
- Verified: browser test as an editor (new tab with icon, new category into it, drag of a card from another tab, move by select, tab moved with Alt + ArrowUp, save; the home page shows the new tab and card), axe WCAG 2.1 AA 0 violations on the editor, no horizontal scroll at 390 px; smoke scenario `landing` (permissions, foreign / unknown ids dropped, unnamed tabs dropped, header image only attachments, category creation, restore). Screenshots in `docs/screens/phase14/`.

### Live-site check (2026-12-05, 1.2.1)

- Fixed: in parallel mode the BetterDocs shortcode aliases are never registered. Without BetterDocs Pro, `[betterdocs_popular_articles]` was taken over by our alias on a page of the site (our output and CSS appeared there).
- Checked on a copy set up like the live site (BetterDocs active on `/dokumentacio/`, Yoast SEO with sitemaps off, Polylang hu + en with `/en/`), Flexium Docs installed from the release zip: 74 site URLs (BetterDocs archive, docs, categories, home, `/en/`, pages, posts, robots.txt, feed, searches, BetterDocs REST) byte-identical before and after activation, import and use of every admin screen, except the new `/dokumentacio-teszt/` and a page with our own `[fx_docs_*]` shortcodes; rewrite rules: one rule added (the test base); after deactivation all 74 URLs and all rewrite rules identical to the baseline; 0 `_fx_docs_*` keys on BetterDocs objects; no PHP notice from Flexium Docs. Admin (dashboard, plugins, import of the real export, docs, categories, KBs, KB / category / doc edit screens with the block editor, settings, landing editor, order, statistics) and the BetterDocs, Yoast and Polylang screens: 200, no PHP error; editor role: landing editor, order, statistics allowed, settings and import 403. Front end at 375 / 768 / 1440 px: 200, `noindex, follow`, one H1, no horizontal scroll, live search and vote work; `/en/dokumentacio-teszt/…` 404 (docs are not translated, as on the old site). Console errors: only blocked live-site images (test setup), the intended 403 / 404 pages and a WordPress core "unload" policy warning that BetterDocs' own term screen shows too.
- Not testable here (paid or not installed): BetterDocs Pro, Elementor Pro Theme Builder (our template filter runs at priority 99, after Elementor Pro's), the live theme, the security plugins (if they block the REST API for visitors, the live search, vote and help form of the docs need `flexium-docs/v1` allowed). The imported docs contain "Advanced Editor Tools" (`tadv/…`) blocks: editable when that plugin is active, as on the live site.

### Fixes from the first live import (2026-12-05, 1.3.0)

Requests after the import on the live site (fixek.docx) and two new features.

- KB home: while a knowledge base has tabs, categories without a tab are no longer shown there (no automatic "Categories" tab); the sidebar keeps them. The tab chips are real tabs: only the chosen tab's section is shown, no jump down the page (`assets/js/landing-tabs.js`, `#tab-…` hash kept). Lower hero. `fx_docs_view_groups` gets a third argument `bool $landing`.
- Category and doc pages: the KB header image fills the whole header (setting `header_cover`, default on) instead of the small framed photo; a tint keeps the text readable.
- Less empty space on wide screens: setting `content_width` (default 1440 px instead of the mockups' 1240, 0 = full width).
- Sidebar: every top-level category opens its sub-categories and docs in place, without loading the category page (`assets/js/sidebar-expand.js`; the tree starts with a link to the category page).
- Page titles: with Yoast SEO / Rank Math the KB home, category, tag, root and search pages get the docs title instead of "{term} Archives" (unless the term has its own SEO title); the KB home title is just "{KB} | {site}". Filter `fx_docs_seo_replace_plugin_title`.
- **Updates without deleting the plugin:** `Update\GitHubUpdater` offers new GitHub releases in Plugins and Dashboard → Updates (one-click update, auto-update toggle, release notes in "View details", "Check for updates" row link). Setting `update_check`, filters `fx_docs_update_check`, `fx_docs_update_repository`. Checked end to end on a copy (1.2.0 → the real 1.2.1 release; settings and content kept).
- **Repeatable import that only extends:** import mode `merge` (default, "Extend" on Docs → Import, `--mode=merge`): new KBs, categories and docs are added; existing terms keep name, parent, order, KB and icon; existing docs keep categories, slug, status, order and URL category and only get the new text of the old site (unless edited here); new docs enter their category's order after the doc they follow on the old site; new top-level categories are reported (put them on a tab). `sync` ("Full sync") sets the structure from the export again. Checked with the real export on a copy with local changes: 407 existing objects unchanged, 3 missing docs added at their places.
- Tests: 378 smoke checks (merge / sync import, updater with a mocked GitHub API, tabs on the home page, sidebar trees, KB title).

### Review fixes (2026-12-25, 1.8.9)

Five parallel code reviews (routing / SEO, import / admin, front end, public endpoints / security, lifecycle / cache); the verified findings fixed:

- **Page cache load:** saving a draft, an autosave or opening "Add new" no longer flushes the category tree and purges every docs page (`CategoryTree`: only published docs, `transition_post_status` for publish / unpublish / trash). An upgrade drops the cached tree and purges the docs pages once (`PageCache::PENDING_OPTION`). Tag edits and deletions purge too.
- **Rate limits:** fixed 10-minute windows (the window number is part of the key; `set_transient()` renewed the expiry on every request, so a busy office network never got its quota back). IPv6 counted per /64.
- **Results page** (`?fx_docs_s=`): rate limited like the live search (`Search\Frontend::page_search()`), logged only for people within the log limits.
- **Redirect loop** for slugs with percent-encoded characters (CJK letters, some symbols): paths compared in one encoding (`Router::same_path()`).
- **Search index:** one rebuild at a time (`Index::LOCK_OPTION`), cached results invalidated after the rebuild, tag renames re-index their docs.
- **Front end:** the live search list is no longer clipped by a cover header; the print button and `beforeprint` load lazy (W3TC) images first and the print logo is excluded from lazy load; drawers sit above Bootstrap fixed headers (z-index 1045); a11y: lightbox keeps its name with empty alt, Hungarian name of the video play button, stale `aria-activedescendant` / `aria-busy` cleared, focus after a sent help form.
- **Docs → Order:** saving keeps the place of unpublished docs (`OrderController::keep_unlisted()`).
- **Docs → Check:** the fix leaves ignored findings alone, keeps the `?query` of a link and also matches `&amp;` in the HTML.
- **Import:** the view counter of the old site is not a change (`VOLATILE_META`; older hashes still accepted); merge mode keeps the same text without an update (no new "Updated on" date) and never overwrites the per-doc noindex set here; a doc written here that only shares a slug is a conflict; the CLI removes the extracted export from the temp folder.
- **PDF:** visitors who are not logged in may start 10 builds per 10 minutes; built under a temporary name and moved into place; more memory and time; mPDF's own tags that load files are dropped.
- **Parallel mode:** after the go-live (`fx_docs_live_since`, set in wp-admin when parallel mode is off and BetterDocs is gone) a re-activated BetterDocs no longer moves the docs back to the test base.
- Smaller: `[link_from_postid]` falls back only to our own docs, deactivation clears the re-index event, uninstall without `GLOB_BRACE`, breadcrumbs never cast a `WP_Error`, the five bulk notices of the docs list are translated.
- Tests: 499 smoke checks (scenario `fixes_189`).

### Docs kept out of search engines (2026-12-15, 1.8.8)

- New: Docs → All docs shows the docs kept out of search engines: view "Kept out of search engines (N)" next to All / Published / Draft, column "Search engines" (badge "Kept out"), row action and bulk actions "Keep out of search engines" / "Let search engines index" (`Admin\IndexStatus`). The switch is the per-post Yoast SEO setting `_yoast_wpseo_meta-robots-noindex` ("1" keep out, "2" index), the same one the Yoast box sets in the editor and the head, the core sitemap and the Google XML Sitemaps integration already read; it works without Yoast too. Only docs the user may edit are changed. Afterwards the docs pages and sitemaps are purged from the page cache (new action `fx_docs_index_changed`).
- Smoke: scenario `index_status` (487 checks).

### Image zoom with W3 Total Cache lazy load (2026-12-14, 1.8.7)

- Fixed: the first zoom of a doc image showed only the alt text on flexium.hu. W3 Total Cache lazy load turned the empty `<img>` of the lightbox dialog into a lazy image and, when the dialog opened, replaced the src set by `single.js` with its placeholder; afterwards it marked the image loaded, so the second open worked. The dialog no longer has an `<img>` in the HTML: `single.js` creates it (and replaces a lazy-marked one left by an older theme override of `single.php`).
- Checked in Chromium with a lazy loader that overwrites visible lazy images like W3 Total Cache: before the fix the first open showed `data:,`, after it the image.
- Smoke: lightbox markup check (480 checks).

### Link fixes after the go-live (2026-12-13, 1.8.6)

- Fixed: a repeated import in parallel mode turned links already pointing to the test base (`/dokumentacio-teszt/{kb}/…`) into `/dokumentacio-teszt/-teszt/{kb}/…`, which became `/dokumentacio/-teszt/{kb}/…` at the switch: the old-address pattern of `Importer::rewrite_links()` also matched the `/dokumentacio` prefix of `/dokumentacio-teszt`. The base must now end there. The links still reached the right doc through a redirect; Docs → Check lists them as "Link to an old or test address".
- New: Docs → Check "Fix links and image addresses in N docs" fixes every listed doc at once (only docs the user may edit; dates kept), like `wp fx-docs health --fix`.
- Fixing the links of a doc (one or all) now purges that doc from the page cache (W3 Total Cache and the others of `Compat\PageCache`): new action `fx_docs_doc_fixed`.
- Smoke: import (links to the test base are left alone) and health (purge action) checks.

### Google XML Sitemaps (2026-12-13, 1.8.5)

- The global `/sitemap.xml` of flexium.hu is made by Google XML Sitemaps 4.1.26 (not Yoast). New `Compat\GoogleXmlSitemaps` puts the docs there the way BetterDocs is listed now, with nothing to tick: live mode adds `fx_doc-sitemap.xml`, `fx_doc_category-sitemap.xml` and `fx_knowledge_base-sitemap.xml` (tags only when indexable), the docs root and the categories with docs only in sub-categories go into `sitemap-misc.xml`; parallel mode lists nothing of the docs even when ticked; Yoast noindex docs stay out (the doc ids Google XML Sitemaps saves into its own exclude list are dropped again, so removing a noindex brings a doc back); its sitemaps join the page cache purge.
- Fixed: term links built from raw database rows (Google XML Sitemaps) were `?fx_doc_category=slug`; `Urls::filter_term_link()` now accepts them.
- `wp fx-docs preflight` no longer fails on an active Google XML Sitemaps; CUTOVER.md says to keep it.
- Checked on the copy of the live site with Google XML Sitemaps 4.1.26 set up like flexium.hu: parallel mode: index unchanged, no test page even when ticked; after the switch (BetterDocs off): the BetterDocs entries replaced by ours, 304 URLs (221 docs, 81 + 4 categories, 2 knowledge bases, docs root), all `/dokumentacio/...` and 200; 91 docs left out as noindexed in Yoast (90 BetterDocs docs are noindexed on the old site, its sitemap listed them anyway).
- Smoke: scenario `gxs` (477 checks).

### Start over before the final import (2026-12-13, 1.8.4)

- New: Docs → Import "Start over" (administrators; type the confirmation word) and `wp fx-docs reset-content [--dry-run] [--yes]` (`Import\ContentReset`): removes every doc of this plugin (all statuses, trash and revisions), every category, tag and knowledge base with their settings (home page tabs, icons, order), the statistics, the search log and index and the import state, so the next import starts from nothing. Kept: settings, synonym dictionary, media library, all BetterDocs data. Hook `fx_docs_content_reset`.
- Checked on the copy of the live site: 312 docs, 99 categories and 2 knowledge bases removed in 17 s; BetterDocs posts, terms, meta and options identical; no orphan meta; settings and synonyms unchanged; a fresh import of the real export then created 310 docs, 97 categories and 2 knowledge bases as a first import.
- Smoke: scenario `content_reset` (471 checks).

### Repeated import checked on real data (2026-12-11, 1.8.3)

Merge import of a changed export onto the copy of the live site (310 imported docs, tabs, local renames, icons, reordered docs, a doc edited here): exactly 1 new category, 2 new docs, 1 updated doc, 1 conflict (the doc edited here kept), 308 unchanged; local category names, icons, doc order and home page tabs unchanged; the new doc took its source position inside the reordered list.

- Fixed: the change detection hash included the date of the docs index, so an import without the index after one with it (or the other way round) marked every doc as changed and set every "Updated on" date. The hash now covers the source data only; older hashes are recognised and moved over (no mass update after the upgrade).
- An updated doc without a docs index date gets the import date as "Updated on" instead of its old publish date.
- Smoke: re-import without the index and with new dates changes nothing (467 checks).

### Bulletproof test round (2026-12-08, 1.8.2)

Tested from outside the development setup: the release zip installed on an empty WordPress (Hungarian, no content) and used from zero by an editor; update 1.6.1 -> current on the copy of the live site (310 docs, BetterDocs active) with a before / after comparison of all data and all 410 docs addresses (identical, BetterDocs data untouched, no PHP notice); PDF of all 310 real docs (all valid); 60 real pages in the browser on desktop and phone (no script error, no overflow, axe clean on our markup); every write endpoint with every role (anonymous, subscriber, contributor, author, editor, admin); XSS payloads through search, vote message and help form viewed in the admin (none ran); 123 malformed or extreme requests (no server error); deactivate, reactivate, uninstall, reinstall.

- Fixed: uninstall removed the structure of the kept content (KB of categories, order, icons, home page tabs, URL category), so deleting and uploading the plugin again brought the docs back under the wrong knowledge base and without tabs. Uninstall now keeps the content with its structure and removes only settings, caches, user meta, statistics and the search index.
- Fixed: names with `&` or quotes showed as `&amp;` in the landing editor and in the path of live search results, and reached the JSON-LD of search engines as HTML entities (`Schema::plain()`).
- New check `image_relative` (error): images with a relative address (`../pictures/x.png`, left over from the old site: 38 in 13 real docs) never load; "Fix links and image addresses" points them to the media library file of the same name when there is exactly one.
- Fixed: `wp fx-docs preflight` reported missing rewrite rules in parallel mode (escaped `-` in the stored rule).
- The release zip no longer ships the test folders of two bundled libraries (`lib/vendor/*/tests`).
- Smoke: 465 checks.

### Editor walkthrough fixes (2026-12-08, 1.8.1)

Walkthrough of the whole plugin with the editor role (all docs screens, new doc in the block editor, category with icon, landing editor, order, quick edit, trash, synonyms, check, statistics CSV, front end: vote, help form, PDF, live search, phone).

- Fixed: "Preview changes" of a published doc showed the published version. The router replaced the query vars and dropped `preview`, so WordPress did not swap in the autosave; the flag is now kept on doc addresses.
- New check `kb_mismatch` (warning): the doc's own knowledge base differs from the knowledge base of its category (the doc was listed on that category page but opened under the other knowledge base).
- Save notices of the classic editor and the notices of the docs list (trash, restore, delete) say "doc" instead of WordPress's "post".
- Order screen: up / down on the first / last item says that it is already there instead of doing nothing.
- Smoke: scenario `editor_qa` (3 checks); 461 checks.

### More icons: own Flexium set and Tabler (2026-12-08, 1.8.0)

- Own icon set `flexium:` (63 icons) for the topics of the knowledge base (read from the BetterDocs export): Forint (`forint`, banknote, coins, wallet, receipt), invoices (incoming / outgoing, storno, credit note, advance, online invoice reporting), VAT, bank, exchange rate and revaluation, price history, payment terms, price tag, quote, commission, ledger, T account, balance sheet, income statement, year-end closing, period lock, tax number check, stock value, batch and serial numbers, shelf life, returns, asset tag, VTSZ, goods receipt / issue, warehouse transfer, stock count, stock card, pallet, high-bay rack, hand truck, delivery note, EKÁER, courier, EPR, PDA, cash register (open / closed), data ownership, migration export / import, user rights, drill-down, API, project phase, forecast, rounding. Drawn on the Lucide grid (24 px, stroke 2, round caps); sources in `tools/icons/flexium/*.svg`, keywords in `tools/icons/flexium-keywords.json`.
- Tabler Icons outline 3.52.0 (MIT) bundled as `tabler:` (3545 icons: without brand logos, "-off" variants, letters, numbers and the icons Lucide has under the same name), e.g. `currency-forint`, `file-invoice`, `receipt-tax`, `building-warehouse`, `cash-register`.
- Picker: sets "used on the website" / "Flexium icons" / "all icons" (5789); Hungarian search for every icon through an English -> Hungarian vocabulary of the icon names and tags (`tools/icons/hu-vocabulary.json`) next to the curated keywords; ranking: name or own keyword match first, then the icons of the website, own icons, Lucide, Tabler.
- `Front\IconLibrary`: the sets `flexium`, `lucide`, `tabler` (`IconLibrary::SETS`, shards `lib/icons/{set}/{x}.php`); stored values stay `set:name`, existing `lucide:` values unchanged. Picker data moved to `assets/icons/icons.json` (≈ 2 MB, ≈ 415 KB gzip, loaded on the first open of the picker, admin only).
- `tools/build-icons.py` builds all three sets (`python3 tools/build-icons.py lucide/ tabler/`).
- Smoke: 4 new checks (sets, Tabler filter, rendering and kses of own and Tabler icons, own icons contain only drawing elements); 458 checks.

### Classic editor check (2026-12-06, 1.7.1)

- Checked both editors on a test site: with the Classic Editor plugin (edit screen, URL category box, category and KB boxes, save) and with the block editor (our blocks with live preview, save); docs written in the classic editor get the TOC, heading anchors, embeds, PDF sections, field tables and video cards like block docs.
- Fixed: the video icon of doc lists now also recognises classic-editor videos (a YouTube / Vimeo link alone on its line, an `[embed]` shortcode or an iframe), not only embed blocks.
- Tests: 455 smoke checks (scenario classic, HTTP check of a classic-editor doc).

### Page cache and hardening (2026-12-06, 1.7.0)

- **W3 Total Cache / page caches:** the docs pages print no nonce any more; vote, help form and search log fetch one from the new `GET /flexium-docs/v1/token` (never cached) and retry once with a fresh one when it expired. Before, a page kept longer than 12–24 h in the cache made these fail with "The page has expired". (Logged-in editors also got that error, since the REST request runs without their login; the token fixes it.)
- **Purge after changes:** new `Compat\PageCache`: a saved doc, category, order, landing page or setting purges every docs URL from W3 Total Cache (and WP Super Cache, WP Rocket, LiteSpeed Cache), at most once a minute; filter `fx_docs_purge_urls`, action `fx_docs_purge_cache`. Checked with W3 Total Cache 2.11.
- **Hardening:** rate limits per IP address and site-wide hourly caps (filter `fx_docs_global_rate_limit`); the PDF engine never loads URLs itself (safe download with size and type checks, frames / objects / external SVG / CSS `url()` removed); no path traversal from link and image URLs into files outside the uploads folder; the updater installs only our repository's release asset; synonym words without spreadsheet formula characters; PDF response with `nosniff` / `noindex`.
- Tests: 451 smoke checks (scenario security, HTTP: no nonce in the pages, token route not cacheable).

### Fix (2026-12-06, 1.6.1)

- Docs → Check, the docs list and the dashboard failed with a fatal error (TypeError) while a doc had never been checked (no `_fx_docs_health` meta yet, e.g. right after installing 1.5.0 before the nightly run). Stored findings are now read through `Checker::stored()` / `Checker::ignored()`, which accept missing or malformed meta. Smoke check added.
- Synonyms: when a query word matches several groups, only the closest (longest) group word counts, so a compound with its own group ("termékdíj") is not widened by the group of its first part ("termék" + suffix). Smoke check added.

### Icon set of the website and two new home page designs (2026-12-06, 1.6.0)

- **D4 Icon set of the website:** the site pages of flexium.hu (`designs/wp ready/`) use Lucide icons (143 different ones). The whole Lucide set (2181 icons, ISC) is bundled (`lib/icons/`, `Front\IconLibrary`, rebuilt with `tools/build-icons.py`); nothing is loaded from outside.
- Icon picker (`assets/js/admin-icon-picker.js`): search in Hungarian and English, "used on the website" first, keyboard navigation. On the category screens ("Choose from the icon set" next to "Upload image") and in the landing editor (tab icons, category icons). Categories store `_fx_docs_icon` (`lucide:name`; wins over the image and clears it); tab icons may be `lucide:name`. Icon-set icons are inline SVG in the brand colour on cards, hub rows and the new designs; the health check counts them as icons.
- **Two new KB home designs** (Docs → Landing page, now four in two rows with previews): `explorer` "Manual with side navigation" (split hero with the recently updated docs, sticky side menu with the category icons, one card per category with docs and sub-categories) and `bento` "Knowledge base with tiles" (hero with an icon mosaic, overview with every category, bento grid of category tiles, popular and recent docs). Own CSS `assets/css/fx-docs-layouts.css`, scroll-spy `assets/js/kb-explorer.js`. Demo: two categories and a tab with icon-set icons.
- Helpers: `fx_docs_category_icon()`, `fx_docs_icon( 'lucide:…' )`; `View::category_icon()`, `View::recent()`, `View::kb_doc_ids()`.
- Tests: 437 smoke checks (scenario icons, HTTP checks of the two designs).

### Development plan D1, D2, D3, D5 (2026-12-06, 1.5.0)

- **D1 No results work list** (Docs → Search → No results): searches that found nothing, merged by word order, what the search finds now, actions handled / add as synonym / new doc.
- **D2 Synonym dictionary** (Docs → Search → Synonyms): two-way and one-way groups, global or per KB; the search finds the synonyms of a word, also with Hungarian suffixes; test box; CSV and AI package export; import with a preview of every change; last 5 versions restorable.
- **D3 Link and content check** (Docs → Check): broken / redirecting / unpublished docs links, missing images, missing alt, leftover BetterDocs shortcodes, heading problems, SEO basics; on save, nightly and after imports; fix for redirecting links, ignore per finding; docs list column, dashboard widget, `wp fx-docs health`.
- **D5 PDF export**: "PDF" button on doc pages; designed A4 PDF with logo, KB, title block, contents, bookmarks, field tables, images, video cards with QR code, online address; cached per doc version. Bundles mPDF (lib/) and fonts (Inter, DejaVu). New setting `pdf_logo_id`, component `pdf`.
- D4 (online icon set) waits for the choice of the icon set.
- Tests: 417 smoke checks (scenarios health and pdf, synonym and work list checks in search, HTTP PDF download).

### Fixes 2 and the knowledge base design (2026-12-05, 1.4.0)

- **Per-KB design of the home page** (setting `layout`, Docs → Landing page "Design of the home page" or Settings › KB tab): `manual` (Kézikönyv, as before) or the new `hub` (`templates/kb-hub.php`, Tudásbázis): large category rows with icon, name, description and doc count that lead to the category pages (no docs listed in them), the tab names as headings, and a sticky "Popular docs" card (`popular_limit`, default 8). REST `POST /landing/{kb}` takes `layout`.
- KB home and docs root hero: no folder card, no zoom / fade on the photo; a clean search box in the middle (H1 kept for screen readers). Tab bar without the glass effect.
- Doc page: the article fills its column (was max 700 px); from 1600 px the layout grows beyond `content_width` (up to 92vw / 1880 px) and the side columns scale. Sidebar and right rail redesigned as cards (label-style group titles, calmer counters, card for the related docs).
- Print / PDF: branded A4 output (logo or site name, KB, title with date and reading time, print typography, tables and field lists, source line with address and print date, page numbers).
- Tests: 384 smoke checks (design switch over REST, sanitizing, hub page, clean hero, print parts).
