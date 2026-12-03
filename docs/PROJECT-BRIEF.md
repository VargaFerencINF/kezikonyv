# Flexium Docs: saját dokumentációs WordPress bővítmény (BetterDocs-kiváltás): Claude Code prompt

> **Magyar nyelvű összefoglaló:** Többlépéses Claude Code prompt egy saját, BetterDocs-ihletésű, önálló WordPress bővítményhez (`flexium-docs`), ami legalább két külön tudásbázist kezel (Kézikönyv és Tudásbázis). Egy teljesen új (béta) honlapon indul, BetterDocs nélkül, vele együtt működnie nem kell. A fejlesztés egy kis **demo adatbázison** folyik. Az URL-szerkezet saját, három szintű: **tudásbázis → kategória → dokumentum** (`/dokumentacio/{kb}/{kategoria}/{dokumentum}/`). A valódi tartalom később egy külön **BetterDocs-import modullal** jön át (zip vagy exportfájl), ami a BetterDocs-adatokat egy az egyben átveszi, és a régi URL-eket 301-gyel az újakra irányítja. Fázisokra bontva halad, mindegyik után Claude Code megáll, és jóváhagyást kér.
>
> **Módosítva 2026-11-30:** a tervet a menet közben hozott döntések szerint átírtuk (demo adatbázis, saját URL-struktúra, BetterDocs-import modul). Az aktuális sorrend és állapot: `docs/ROADMAP.md`; az indoklás: `docs/DISCOVERY.md` §14.

> **Prompt for Claude Code:**

---

## 0. How to work through this prompt

You are building a production WordPress plugin in **phases**. Rules for every phase:

1. Do **only** the current phase. At the end, **STOP** and report: what you built, files touched, how you verified it, open questions. Wait for my "OK, next phase" before continuing.
2. Never guess how the old site stores or routes things. Phase 1 discovers it from real data; every later phase uses `docs/DISCOVERY.md` as the source of truth. If something is missing there, ask.
3. The plugin runs on a **new beta site**, not on the current live site. Development uses a **small demo database** (`wp fx-docs demo seed`), not a copy of the live site. The current live site (flexium.hu with BetterDocs) is touched **read-only** and only for discovery and export; it is fragile (503 at ~1 request/s), so never crawl it. Never run destructive commands on any environment without asking first.
4. Keep a running `docs/CHANGELOG.md` and update `docs/ARCHITECTURE.md` when structure changes.
5. If a phase reveals that a later phase's plan is wrong, say so in the report instead of silently changing the plan.

---

## 1. Context

- **Old site (source, read-only):** flexium.hu, WordPress, theme `tanda` / child `tanda-flexium`, Elementor Pro, **BetterDocs (+ Pro)** with **Multiple Knowledge Bases**. Docs live under `/dokumentacio/`.
- **New site (target):** a completely new WordPress site, currently a beta, that will later replace flexium.hu on the same domain. No BetterDocs, no Elementor. Flexium Docs is the only docs solution there. **No coexistence with BetterDocs is needed.**
- **URL structure (decided 2026-11-30):** the new site uses its own three-level structure, **knowledge base → category → doc**, under a configurable base: `/dokumentacio/{kb}/`, `/dokumentacio/{kb}/{category}/`, `/dokumentacio/{kb}/{category}/{doc}/`. Sub-categories use their own slug only; a category without KB inherits its parent's KB; a doc without category uses a configurable fallback segment (`egyeb`). The routing layer does **not** reproduce the old BetterDocs URLs. Old URLs are handled by the **BetterDocs import module** (phase 11b): it imports a BetterDocs export 1:1 and makes every old URL answer with a 301 to its new URL (never a 404).
- **Two knowledge bases (verify in Phase 1):**
  - `kezikonyv` (Kézikönyv, user manual): about 27 top-level categories, nested subcategories up to 3 levels deep, several hundred docs.
  - `tudasbazis` (Tudásbázis, knowledge base): e.g. `/dokumentacio/tudasbazis/aktualis-palyazatok/`.
- **Observed URL patterns of the old site (reference for the import module only):**
  - KB home: `/dokumentacio/kezikonyv/`
  - Category archive: `/dokumentacio/kezikonyv/panel/`
  - Doc: `/dokumentacio/kezikonyv/panel/nyomtatas/`
  - Doc in nested category: `/dokumentacio/kezikonyv/panel/oktato-videok-panel/panelek-szerkezete/`
  - One doc can be linked under a different category path than the card it appears in (e.g. "Beszámolók nyomtatása" under `/beszamolok/` shown in the "Panel" card). Phase 1 must explain why (primary category? multiple categories?).
- **Known BetterDocs data points on the old site (to be confirmed):** post type `docs`; taxonomies `doc_category`, `doc_tag`, `knowledge_base`; category→KB relation in term meta `doc_category_knowledge_base` (array of KB slugs); settings in option `betterdocs_settings`.
- **Why we build our own:** BetterDocs has no documented template override or hook reference. We want full design control without Elementor, a lean feature set and code we own.
- **Design:** the visual layer comes from Claude Design mockups as a scoped CSS foundation `.fx-docs` (shared) + page-level scopes (`.fx-docs-home`, `.fx-docs-category`, `.fx-docs-single`). The plugin must output clean, stable markup that this CSS can target. Until the mockups arrive, ship minimal neutral CSS.

## 2. Goals and non-goals

**Goals**

- Same content, clean URLs: the new site has its own KB → category → doc URLs; after the BetterDocs import every old URL redirects (301) to the new one, so visitors and search engines lose nothing.
- A standalone plugin: no dependency on, and no runtime awareness of, BetterDocs. BetterDocs only matters as the **import source**: a BetterDocs export (`.zip` or plain export files) must import 1:1.
- **N knowledge bases** (at least 2, fully independent): own landing page, own category tree, own sidebar, own search scope, own breadcrumbs, own settings.
- Templates owned by the plugin, **overridable from the theme**, with documented hooks and filters.
- Fast, accessible, vanilla JS, no jQuery, no page builder dependency.

**Non-goals (do not build):** AI writer, AI chatbot, Instant Answer widget, Git sync, glossary/encyclopedia, attachments, email reporting, Elementor widgets, multilingual layer, role-restricted internal KB. Keep the architecture open so some could be added later.

## 3. Feature set (target)

| Area | Feature |
|---|---|
| Data | `docs` CPT, hierarchical `doc_category`, `doc_tag`, `knowledge_base`; category icon; manual ordering of categories and docs per KB |
| Routing | `/dokumentacio/{kb}/{category}/{doc}/`, docs root, KB home, category, tag, KB-scoped search results; canonical 301s for wrong paths and old slugs |
| KB landing | Configurable **category groups** per KB (e.g. Kézikönyv: Rendszer / Általános / Modulok / Videók), category cards with count, doc list, nested subcategories, "Tovább" link |
| Single doc | Breadcrumbs, sidebar tree (current KB, current path expanded), auto TOC (sticky, scroll-spy), reading time, last updated date, prev/next in category, print button + print CSS, "Hasznos volt?" feedback, related docs |
| Search | KB-scoped live search (REST), Hungarian accent-insensitive, title/heading/content weighting, keyboard navigation, no-JS fallback, search term logging |
| Embedding | Shortcodes; a BetterDocs shortcode **compatibility layer** only if imported content needs it (discovery found 0 usages) |
| Import | BetterDocs export import (`.zip` / export files), dry-run, idempotent, old URL → new URL 301 map |
| SEO | Correct titles, canonicals, `TechArticle` + `BreadcrumbList` JSON-LD (integrate with Yoast/Rank Math if present instead of duplicating), sitemaps through public CPT/taxonomies |
| Admin | KB column + filters in doc list, icon field on categories, drag & drop ordering, settings page, light analytics (views, helpful %, top searches, zero-result searches) |

## 4. Technical standards

- Plugin slug `flexium-docs`, namespace `Flexium\Docs`, prefix `fx_docs_` (functions, options, hooks), meta keys `_fx_docs_*`, text domain `flexium-docs`, REST namespace `flexium-docs/v1`.
- PHP 8.1+ (verify server version in Phase 1), WordPress 6.4+. PSR-4 autoloading (Composer optional; include a fallback autoloader so the plugin works without `composer install` on the server).
- WordPress Coding Standards (PHPCS with `WordPress` ruleset). Sanitize input, escape output, nonces on every state-changing request, capability checks, REST `permission_callback` everywhere.
- **Never modify BetterDocs data destructively.** New data goes into new `_fx_docs_*` keys or a new table; BetterDocs keys are only read (fallback), so imported BetterDocs data works without conversion.
- Vanilla JS (ES2019+), one small bundle per context, no build step required (plain files); `defer` loading; respect `prefers-reduced-motion`.
- Assets load **only** on docs contexts (`fx_docs_is_docs_context()` helper).
- Cache expensive trees (category tree per KB, nav tree) in transients / object cache; invalidate on `save_post_docs`, term edits and reordering.
- UI strings in English source with a `hu_HU` translation shipped (`.po` + `.mo`); front-end defaults must read exactly like the current site (e.g. `Tovább`, `Keresés`).
- Stable, documented markup: BEM-style classes under `fx-docs__*`, plus data attributes for JS hooks (`data-fx-docs-*`). Never use JS hooks as styling hooks.

## 5. Proposed structure (adjust in Phase 2 if needed)

```
flexium-docs/
├── flexium-docs.php            # bootstrap, constants, requirements check
├── uninstall.php               # removes only _fx_docs_* data, never BetterDocs data
├── src/
│   ├── Plugin.php              # service container / hook registration
│   ├── Compat/BetterDocsGuard.php
│   ├── Content/PostTypes.php   # docs CPT
│   ├── Content/Taxonomies.php  # doc_category, doc_tag, knowledge_base
│   ├── Content/TermMeta.php    # icon, order, KB relation
│   ├── Routing/Urls.php        # permalink filters (KB / category / doc)
│   ├── Routing/Router.php      # catch-all rule, resolution, canonical 301s
│   ├── Templates/Loader.php    # theme override lookup
│   ├── Front/Breadcrumbs.php
│   ├── Front/NavTree.php
│   ├── Front/Toc.php
│   ├── Front/Feedback.php
│   ├── Front/RelatedDocs.php
│   ├── Search/Indexer.php
│   ├── Search/RestController.php
│   ├── Shortcodes/*.php
│   ├── Shortcodes/BetterDocsCompat.php
│   ├── Seo/Schema.php
│   ├── Admin/*.php             # settings, ordering, columns, analytics
│   └── Support/helpers.php
├── templates/                  # overridable from theme: tanda-flexium/flexium-docs/...
│   ├── archive-docs-root.php
│   ├── kb-home.php
│   ├── category.php
│   ├── single.php
│   ├── search.php
│   └── parts/*.php
├── assets/css/ (fx-docs.css, fx-docs-print.css, admin.css)
├── assets/js/  (toc.js, nav.js, search.js, feedback.js, admin-order.js)
├── languages/
├── tests/
└── docs/ (DISCOVERY.md, ARCHITECTURE.md, HOOKS.md, CHANGELOG.md, CUTOVER.md)
```

---

## PHASE 1: Discovery (read-only) — done

> Done with public data (REST, sitemaps, HTML, BetterDocs source); `docs/DISCOVERY.md`. The server-side part (`tools/discovery/server-discovery.sh`) is optional and only needed for the import module.

**Goal:** know exactly how BetterDocs stores and routes our data before writing any plugin code.

Run on staging with WP-CLI (ask me for SSH/path details if you do not have them; if WP-CLI is unavailable, ask for a DB export and run the same queries in SQL). Produce `docs/DISCOVERY.md` with:

1. Environment: WP version, PHP version, active theme/child theme, active plugins (versions), permalink structure, object cache present or not, SEO plugin (Yoast / Rank Math / none).
2. Registered post types and taxonomies related to docs (`wp post-type list`, `wp taxonomy list`), with their `rewrite` args as registered by BetterDocs.
3. Knowledge bases: all `knowledge_base` terms (id, slug, name, description, term meta).
4. Categories: full `doc_category` tree with id, slug, parent, count, and **all term meta keys and sample values** (find: icon meta key and format, order meta key, KB relation key and format, anything else).
5. Docs: counts per KB and status; **all postmeta keys** used on `docs` posts (`_betterdocs_*`, views, reactions, reading time, etc.) with sample values; how `menu_order` is used; whether docs carry `knowledge_base` terms directly, and whether docs have multiple categories (and how the "primary" one is chosen for the URL).
6. Rewrite rules: dump `wp rewrite list` entries touching docs/KB/categories; capture the exact permalink logic (read the relevant BetterDocs source files and cite file + function).
7. URL inventory: CSV `docs/url-inventory.csv` with every public URL for KB homes, categories (all levels), tags and docs (from `get_permalink` / `get_term_link` while BetterDocs is active). This is the **parity baseline** for later phases.
8. Content usage: every BetterDocs shortcode and block used anywhere in `post_content` (all post types), with counts and example posts.
9. Elementor usage: docs or pages in the docs area with `_elementor_edit_mode = builder`; Elementor Theme Builder templates of type `single-doc` / `doc-archive` and their conditions.
10. BetterDocs features actually in use (from `betterdocs_settings`): TOC settings, breadcrumb, feedback, print, related docs, search settings, docs page slug, per-KB settings. Mark each as "rebuild" / "skip" with a recommendation.
11. Data we may want to import later: reaction/feedback counts, view counts, search logs (table names, row counts).

**Acceptance:** DISCOVERY.md answers every point above with real values; url-inventory.csv exists; a short "risks and surprises" section at the end.

**STOP.**

---

## PHASE 2: Scaffold + BetterDocs guard — done

- Create the plugin skeleton (section 5), bootstrap with requirements check (PHP/WP version, admin notice on failure).
- `BetterDocsGuard`: if BetterDocs (free or Pro) is active, Flexium Docs **must not register** the CPT, taxonomies or rewrites (they would collide). Show an admin notice: plugin is in "standby", with a link to the cutover guide. Add a developer constant `FX_DOCS_FORCE_STANDBY` to keep it in standby.
- Settings storage: one option `fx_docs_settings` (global) + per-KB settings stored as term meta `_fx_docs_kb_settings` on `knowledge_base` terms.
- `docs/ARCHITECTURE.md`, `docs/HOOKS.md` (start the hooks reference now and keep it updated), `CLAUDE.md` for the repo with the conventions from section 4.
- PHPCS config, a minimal test setup (WP-CLI smoke script is enough: `tests/smoke.sh`).

**Acceptance:** plugin activates cleanly next to BetterDocs, stays in standby, no PHP notices, PHPCS clean.

**STOP.**

---

## PHASE 3: Data model (compatible with BetterDocs) — done

- Register `docs`, `doc_category` (hierarchical), `doc_tag`, `knowledge_base` with the **same names, slugs, capabilities and REST visibility** as discovered. Gutenberg editing for docs must work.
- Term meta API (read BetterDocs keys, write both where it is safe, document the decision): category icon, category order, category→KB relation. Helper functions: `fx_docs_get_kb_for_category()`, `fx_docs_get_category_icon()`, `fx_docs_get_kb_tree( $kb )`.
- Doc→KB resolution order (from discovery): direct KB term, else via primary category.
- Admin: KB column + KB filter dropdown in the docs list; KB selector and icon picker (Media Library) on category edit screens; KB column in the category list.
- Category tree builder with caching and invalidation.

**Acceptance:** all docs, categories, icons and KB assignments show correctly in wp-admin (demo or test data); tree for both KBs dumps correctly via a WP-CLI command `wp fx-docs tree --kb=kezikonyv`.

**STOP.**

---

## PHASE 3b: Demo database — done

- `wp fx-docs demo seed [--reset]`, `demo reset`, `demo urls`: 2 knowledge bases, a few categories over 3 levels, ~10 doc templates (short, long with many headings, video, table, image, two categories, deepest category, slug collision, no category, renamed slug, draft) and a tag. Every object carries `_fx_docs_demo`; seeding refuses when a demo slug is used by real content; reset/uninstall remove marked objects only.
- `demo urls` lists the expected URL checks (200 / 301 / 404) of the demo.

**STOP.**

---

## PHASE 4: Routing — done

- URL structure: `/{base}/`, `/{base}/{kb}/`, `/{base}/{kb}/{category}/`, `/{base}/{kb}/{category}/{doc}/`, `/{base}/{tag_base}/{tag}/` (base `dokumentacio`, tag base `cimke`, fallback category segment `egyeb`, all in the settings; changing them flushes the rules).
- `post_type_link` / `term_link` / `post_type_archive_link` filters build these URLs; drafts keep core's preview link; the editor's sample permalink keeps the slug editable.
- One catch-all rewrite rule; a PHP router resolves the path. Canonical 301 when a doc or category is requested under the wrong KB/category, without its KB/category, or under an old BetterDocs-style path; old slugs (`_wp_old_slug`) 301 to the doc; everything else 404. No feeds, no archive pagination.
- WP-CLI `wp fx-docs resolve <path>` and `wp fx-docs parity [--demo|--csv=<file>] [--base-url=<url>]` (HTTP check of status, redirect target and the `X-FX-Docs-Route` debug header).

**Acceptance:** `wp fx-docs parity --demo` passes for every demo URL check (canonical 200s, 301s, 404s).

**STOP.**

---

## PHASE 5: Template system and page structure — done

- `Templates/Loader`: hook `template_include`; lookup order `child-theme/flexium-docs/{file}` → `theme/flexium-docs/{file}` → plugin `templates/{file}`. Filter `fx_docs_template_path`. Document in HOOKS.md.
- **Design file:** the Claude Design mockups arrive at the start of this phase; build the markup for them.
- Templates use the theme header/footer (`get_header()` / `get_footer()`), full-width content area, and expose actions at every structural point (`fx_docs_before_single_content`, `fx_docs_single_sidebar`, `fx_docs_after_single_content`, etc.).
- **Docs root** (`/dokumentacio/`): list of all KBs as cards.
- **KB home:** hero with KB name (H1) and search, then **category groups**. Add a per-KB admin UI "Landing groups": ordered groups, each with a label and an ordered list of top-level categories (drag & drop). Categories not assigned to any group appear in a final ungrouped section. Initial data for Kézikönyv:
  - Rendszer: 346, 342, 320, 310, 328, 448, 325, 327
  - Általános: 330, 350, 317
  - Modulok: 347, 319, 353, 311, 362, 359, 360, 349, 322, 340, 348, 451, 497
  - Videók: 438, 437, 439
  - These are the old site's term IDs; on the new site the groups are set per KB in the admin (the demo seeds its own groups; the import module maps old IDs).
- **Category card** (template part, reused everywhere): icon, title (heading level configurable), count, doc list (limit configurable per KB), nested subcategories rendered recursively as collapsible items, "Tovább" link when there are more docs than the limit.
- **Category archive:** breadcrumbs, H1 category name, description, subcategory cards, docs of the category, sidebar tree.
- **Single:** layout zones (sidebar tree | content | TOC), title H1, meta row (reading time, last updated), content, feedback, prev/next, related docs. Every component toggleable per KB.
- Heading rules: exactly one H1 per template.

**Acceptance:** both KBs of the demo database fully browsable with neutral CSS (or the mockup CSS if it is already there); screenshots of each template at 1440 / 768 / 390 px in `docs/screens/phase5/`.

**STOP.**

---

## PHASE 6: Single doc components — done

- **Breadcrumbs:** Dokumentáció › KB › category path › doc. Semantic `<nav aria-label>` + `<ol>`. If Yoast/Rank Math breadcrumbs exist, feed our trail into their filter instead of outputting a second schema.
- **Sidebar tree:** current KB only, current path expanded, current doc marked with `aria-current="page"`, collapsible branches with `aria-expanded`, keyboard operable, sticky on desktop, off-canvas drawer on mobile.
- **TOC:** server-side: parse `h2`–`h4` (configurable) in the rendered content, add stable unique `id`s (Hungarian-safe slugify, deduplicated) via `the_content` filter on docs only; client-side: sticky TOC with scroll-spy (IntersectionObserver), smooth scroll unless reduced motion, collapsible on mobile. Hide when fewer than N headings (configurable).
- **Reading time** (Hungarian, configurable words per minute) and **last updated** date (`get_the_modified_date`).
- **Prev/next** within the primary category, using the same ordering as the sidebar.
- **Print:** button + `fx-docs-print.css` (hide chrome, expand all, show URLs of links, optional logo).
- **Feedback "Hasznos volt?":** yes/no + optional short text, REST endpoint with nonce, one vote per visitor per doc (cookie + hashed IP, no raw IP stored), counts in `_fx_docs_feedback_*`, details in a custom table `{prefix}fx_docs_feedback`. Importing BetterDocs reaction counts belongs to the import module (phase 11b).
- **Related docs:** same tags first, then same category, excluding current; limit configurable; cached.

**Acceptance:** all components work on 3 representative docs (short, long with many headings, deeply nested category), axe/a11y check without serious issues, no console errors.

**STOP.**

---

## PHASE 7: Search — done

- **Index:** on `save_post_docs` build a normalized search text (lowercase, Hungarian diacritics folded: á→a, é→e, í→i, ó/ö/ő→o, ú/ü/ű→u) for title, headings and content separately; store in a custom table `{prefix}fx_docs_search` (post_id, kb_id, title_norm, headings_norm, content_norm, updated_at) with FULLTEXT where available, LIKE fallback otherwise. WP-CLI `wp fx-docs reindex`.
- **REST:** `GET /flexium-docs/v1/search?q=&kb=&limit=`: KB-scoped by default, optional all-KB mode; ranking: exact title > title prefix > headings > content; returns title, URL, breadcrumb path, highlighted snippet. Public, rate-limited, cached for short periods.
- **UI:** search bar on KB home, category and single templates; live results dropdown (debounced, min 2 chars, arrow keys, Enter, Esc, `aria-activedescendant` combobox pattern); "no results" state; no-JS fallback to a KB-scoped search results template (e.g. `/dokumentacio/{kb}/?fx_docs_s=`; the URL is ours to choose).
- **Logging:** store queries (normalized), result count, KB, date in `{prefix}fx_docs_search_log`; no personal data.

**Acceptance:** "zarolas", "zárolás" and "ZÁROLÁS" return the same results; KB scoping verified for both KBs; p95 REST response under 200 ms on staging for typical queries.

**STOP.**

---

## PHASE 8: Shortcodes, blocks and BetterDocs compatibility — done (blocks: open)

- Native shortcodes: `[fx_docs_search kb="" placeholder=""]`, `[fx_docs_category_grid kb="" terms="" columns="3" show_count="true" show_icon="true" nested="true" limit="" title_tag="h3"]`, `[fx_docs_category_list kb="" terms=""]`, `[fx_docs_popular kb="" limit=""]`, `[fx_docs_feedback]`. All render through the same template parts as the templates.
- **Compatibility layer (only if the import brings content that uses them; discovery found none):** register the BetterDocs shortcodes found in Phase 1 (at least `betterdocs_search_form`, `betterdocs_category_grid`, `betterdocs_category_box`, `betterdocs_category_list`, `betterdocs_popular_articles`, `betterdocs_feedback_form`) as aliases mapping their parameters (`terms`, `column`, `show_count`, `show_icon`, `nested_subcategory`, `posts_per_page`, `multiple_knowledge_base`, `kb_slug`, `title_tag`, `orderby`, `order`, `placeholder`) to ours. Only active when BetterDocs is not. Log unknown parameters once in debug mode.
- Optional (ask first): 2 dynamic Gutenberg blocks (search, category grid) using `render_callback` with the same template parts.

**Acceptance:** native shortcodes render through the template parts; if the compatibility layer is built, BetterDocs shortcodes in imported content render without raw shortcode text.

**STOP.**

---

## PHASE 9: Design integration — done

- Load `assets/css/fx-docs.css` (shared `.fx-docs` base) + context scopes. When I deliver the Claude Design mockups (KB home, category, single), port their CSS here and adapt **only selectors**, not the visual values, to the plugin markup. Report any mockup element the markup cannot support and propose a markup change.
- CSS custom properties for all brand tokens at `.fx-docs` level; no hardcoded colours deeper in the file.
- Theme override test: copy `single.php` into `tanda-flexium/flexium-docs/` and confirm it takes precedence.

**Acceptance:** side-by-side screenshots (mockup vs staging) at 3 breakpoints for each template, with a list of differences.

**STOP.**

---

## PHASE 10: SEO and structured data — done

- Title tags: `{doc} | {KB} | Flexium ERP` pattern by default, filterable; defer to Yoast/Rank Math if active (only supply their variables/filters).
- Canonicals = our KB / category / doc URLs. `noindex,follow` on search results pages. Category archives indexable (to confirm).
- JSON-LD: `TechArticle` on single (headline, dateModified, author/publisher Organization, breadcrumb reference), `BreadcrumbList`, `CollectionPage` on KB home and category. No duplicates when an SEO plugin already outputs schema: integrate via its filters.
- Make sure sitemaps include docs, categories and KB homes with the new URLs (no redirecting URLs in the sitemap).

**Acceptance:** Rich Results Test / Schema validator output for one doc, one category and one KB home pasted into the report; sitemap URL list contains only canonical 200 URLs.

**STOP.**

---

## PHASE 11: Admin experience and analytics — done

- **Ordering screen** per KB: drag & drop tree for categories and docs (vanilla JS, pointer + keyboard support), saved via REST with nonce; writes our order keys only.
- **Settings page** (`Docs → Beállítások`): docs base, tag base and fallback category segment (with a warning that changing them changes URLs), primary (URL) category selector on the doc edit screen, per-KB toggles for components, docs per card limit, TOC heading levels, reading speed, landing groups editor.
- **Analytics dashboard** (`Docs → Statisztika`): views per doc (lightweight counter, bot-filtered, optional), helpful % per doc, top searches, zero-result searches (most useful for writing new docs), date range filter, CSV export.

**Acceptance:** an editor (not admin) can reorder and edit docs; capability checks verified; no N+1 queries on the dashboard (Query Monitor report).

**STOP.**

---

## PHASE 11b: BetterDocs import

- Import a **BetterDocs export** (`.zip` bundle or the plain export files) through an admin screen (`Docs → Import`) and `wp fx-docs import-betterdocs <file> [--dry-run]`. Analyse the export formats first (BetterDocs 4.9.x + Pro: REST `export-docs` / `import-docs` / `parse-xml` / `parse-csv`, `includes/Admin/CSVExporter.php`, `includes/Admin/Importer/Parsers/CSV_Parser.php`, the XML parser, and a real export from the live site).
- 1:1 content: docs, categories (hierarchy, order, icon, KB relation), knowledge bases, tags, attachments, `_docs_order`, `kb_order`; optional views / reactions / search log.
- Idempotent re-import (match by slug / old id), dry-run report first, mapping table old id → new id.
- **Old URLs:** build a 301 map old URL → new URL (from the export or `docs/url-inventory.csv`), plus `_wp_old_slug`; the router's fallback already redirects most old shapes. Run `wp fx-docs parity --csv=<old urls with expected targets>` → 100 % 301 to the right new URL, no 404.

**STOP.**

---

## PHASE 12: Cutover runbook and QA

Write `docs/CUTOVER.md` and dry-run it on the beta site:

1. Full backup of the live site (files + DB).
2. Export the BetterDocs content from the live site; import it on the new site (phase 11b), dry-run first.
3. On the new site: Flexium Docs active, permalinks flushed, `wp fx-docs reindex`, demo removed (`wp fx-docs demo reset --yes`).
4. Run `wp fx-docs parity` with the old URL list: every old URL 301 → its new URL; every new URL 200.
5. Check the pages that link to docs (menus, home page, module pages).
6. Visual check of both KBs at 3 breakpoints.
7. Launch the new site on the domain. Rollback: point the domain back to the old site (it is never modified).

Final QA checklist (report each item as pass/fail):

- □ Both KBs completely separate: landing, tree, breadcrumbs, search scope, settings
- □ Every new URL 200; every old URL 301 to its new URL; no redirects on canonical URLs
- □ Imported content renders without raw BetterDocs shortcodes
- □ Theme override works for every template
- □ One H1 per page, valid heading order
- □ Keyboard-only navigation works for sidebar, TOC, search, feedback
- □ No jQuery, no console errors, assets only on docs pages
- □ PHPCS clean, no PHP notices with `WP_DEBUG` on
- □ Page weight and query count per template documented (before/after vs BetterDocs)
- □ HOOKS.md complete with every action/filter and an example

**STOP** and hand over.
