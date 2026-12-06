# Architecture

Status: **Phase 5** (templates, design integrated). Update this file whenever the structure changes.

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
  Content/PostTypes.php   fx_doc post type (own name; caps shared with BetterDocs)
  Content/Taxonomies.php  fx_doc_category, fx_doc_tag, fx_knowledge_base (all hierarchical)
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
  Routing/Urls.php        canonical URLs + post_type_link / term_link / archive link filters
  Routing/Router.php      catch-all rewrite rule, path resolution, canonical 301s, flush handling
  Routing/Resolution.php  value object: what a path points to
  Templates/Loader.php    template_include, theme override lookup, body classes, assets (docs pages only)
  Templates/Theme.php     theme header/footer for classic and block themes
  Front/View.php          data for the templates (breadcrumbs, groups, sidebar, adjacent docs, share links)
  Front/Icons.php         line icons of the design (inline SVG + kses rules)
  Admin/KbLanding.php     KB edit screen: header image, landing groups editor
  Cli/ResolveCommand.php  wp fx-docs resolve
  Cli/ParityCommand.php   wp fx-docs parity
  Support/helpers.php     public fx_docs_* functions
assets/js/admin-term-icon.js   icon picker (vanilla JS + wp.media)
assets/css/admin.css
assets/demo/                   demo icons, diagram and header image (SVG), copied to uploads by the seeder
assets/css/fx-docs*.css        design CSS (shared base + home / category / single) + plugin additions
assets/js/home.js, category.js, single.js   design scripts; admin-landing-groups.js
templates/                     page templates + parts/ (overridable from the theme)
designs/                       the Claude Design mockups (source of the CSS/JS/markup; not shipped)
languages/                flexium-docs.pot, hu_HU .po/.mo
docs/                     ARCHITECTURE, HOOKS, CHANGELOG, CUTOVER (shipped); DISCOVERY + data (dev only)
tests/                    smoke.sh + smoke-assertions.php (dev only)
tools/discovery/          Phase 1 scripts (dev only)
composer.json, phpcs.xml.dist   dev tooling (PHPCS, WPCS, PHPCompatibility)
```

Since phase 11b: `src/Import` (BetterDocs import: `WxrReader`, `Source`, `Importer`, `Job`), `tests/fixtures/` (synthetic BetterDocs export for the smoke test). Since 1.3.0: `src/Update` (plugin updates from GitHub releases). Since 1.5.0: `src/Health` (link and content check), `src/Pdf` (PDF export), `lib/` (runtime libraries of the PDF export: mPDF + mpdf/qrcode, installed `--no-dev` and pruned by `tools/prune-pdf-lib.sh`, committed; the only runtime Composer packages), `assets/fonts/pdf/` (Inter + DejaVu for the PDF).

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
| active | default | data model (own post type and taxonomies, meta, category tree), routing, front end, admin screens, CLI |
| active, **parallel** | setting `parallel_mode`, or BetterDocs free / Pro detected (constants `BETTERDOCS_PLUGIN_FILE` / `BETTERDOCS_VERSION` / `BETTERDOCS_PRO_*`, their main classes, or their basename in the active plugin lists) | the same, under the test base (`parallel_base`, `/dokumentacio-teszt/`), noindex, no sitemaps, no old-address redirects (see Parallel mode) |
| standby `forced` | `define( 'FX_DOCS_FORCE_STANDBY', true );` | notice + CLI status |

The `fx_docs_standby_reason` filter can override the standby decision. Up to 1.0.0 an active BetterDocs meant standby (both plugins used the same post type); since 1.1.0 the objects are separate, so both run side by side.

## Services

A service implements `Flexium\Docs\Contracts\Service` (`register(): void`). Its constructor must not add hooks or query the database. Services are keyed by id, added via the `fx_docs_services` filter (core services will be added in `Plugin::service_definitions()`), and reachable with `fx_docs()->service( 'id' )`.

## Settings storage

| Store | Where | API |
|---|---|---|
| Global | option `fx_docs_settings` (autoload) | `fx_docs()->settings()` → `all()`, `get()`, `update()`, `sanitize()`, `schema()`; helpers `fx_docs_get_settings()`, `fx_docs_get_setting()` |
| Per KB | term meta `_fx_docs_kb_settings` on `knowledge_base` terms | `fx_docs()->kb_settings()` → `get( $kb )`, `update( $kb, $values )`, `resolve()`; helper `fx_docs_get_kb_settings()` |

Both stores are **schema-driven**: `key => [type, default]`, filterable (`fx_docs_settings_schema`, `fx_docs_kb_settings_schema`). Reads merge stored values over defaults and never write. Writes keep unknown keys out and coerce types. Capability checks and nonces belong to the caller (settings page, REST).

Global keys: `docs_base` (`dokumentacio`), `uncategorized_segment` (`egyeb`, category segment of docs without a category), `tag_base` (`cimke`). Changing `docs_base` or `tag_base` flushes the rewrite rules on the next request.

Per-KB keys: `layout` (`manual` / `hub`, design of the KB home), `popular_limit` (8, hub design), `landing_groups`, `docs_per_card` (0 = all), `card_title_tag` (`h2`), `toc_levels` (`[2,3,4]`), `toc_min_headings` (2), `reading_wpm` (200), `components` (search, breadcrumbs, sidebar, toc, reading_time, last_updated, prev_next, print, feedback, related; all on).

## Data model (Phase 3)

- **Objects** (own names since 1.1.0, Phase 13): post type `fx_doc` (capability_type `doc`/`docs`, `map_meta_cap`), taxonomies `fx_doc_category`, `fx_doc_tag`, `fx_knowledge_base` (`Content\PostTypes::POST_TYPE`, `Content\Taxonomies::*`), REST bases equal to their names, rewrites off (the router owns the URLs). BetterDocs keeps `docs`, `doc_category`, `doc_tag`, `knowledge_base`: the two never share an object. Up to 1.0.0 the plugin used the BetterDocs names; content of such a site must be imported again.
- **Capabilities:** same names and role defaults as BetterDocs (`Content\Capabilities`: `edit_docs`, `manage_doc_terms`, …), granted on activation and on every version change; never removed (shared names: editors keep the same rights in both).
- **Meta:** written to `_fx_docs_*` only; BetterDocs keys are read when ours do not exist (`metadata_exists`, so an explicit 0 = "none" wins). Table in HOOKS.md.
- **One KB per category**, explicit. Sub-categories without KB keep `kb = 0` (old-site URLs use `non-knowledgebase`), but are shown inside their parent's KB tree; `inherit = true` resolves the parent's KB for display.
- **Doc → KB:** own KB term (lowest KB order), else the URL category's inherited KB.
- **Doc → URL category:** frozen `_fx_docs_url_category` when still assigned, else `wp_get_object_terms( orderby=name )` (DB collation, like BetterDocs), ties by term id. Filter `fx_docs_doc_url_category`.
- **Tree:** one transient `fx_docs_category_forest` (object cache when present) with every category node; flushed on `save_post_fx_doc`, `clean_post_cache` (docs), `set_object_terms`, `clean_term_cache`, `edited_term_taxonomy` (counts) and term meta changes of tree keys (ours and BetterDocs'). Sibling order: order, name, id. Doc order: saved order, unlisted docs first by id (BetterDocs behaviour). `total` = unique published docs in the subtree (matches all 27 old-site card counts).

## Demo database (Phase 3b)

`wp fx-docs demo seed` builds a small, fixed data set (`Demo\DemoData`): KBs `kezikonyv` and `tudasbazis`, 10 categories over 3 levels (two without KB → `non-knowledgebase`), 10 published docs + 1 draft. Each doc is a test case (short, long with 12 h2-h4 headings incl. duplicate and accented ones, video embed, table, image, two categories, category without KB, deepest category, slug equal to a category slug, no category/KB, renamed slug). Each object stores its `expected_path` (old-site rules); `wp fx-docs demo urls` prints them for the routing checks.

Safety: every demo object carries `_fx_docs_demo`; seeding stops before writing if a demo slug belongs to unmarked content; reset and uninstall delete only marked objects. Demo data uses our `_fx_docs_*` keys (the BetterDocs fallback is covered by the smoke fixture).

## Routing (Phase 4)

URL structure (decided 2026-11-30): **knowledge base → category → doc**.

| Page | URL | Main query |
|---|---|---|
| Docs root | `/dokumentacio/` | post type archive `fx_doc` (`has_archive` = base) |
| KB home | `/dokumentacio/{kb}/` | `fx_knowledge_base` archive |
| Category | `/dokumentacio/{kb}/{category}/` | `fx_doc_category` archive, all docs (no pagination) |
| Doc | `/dokumentacio/{kb}/{category}/{doc}/` | singular `fx_doc` |
| Tag | `/dokumentacio/cimke/{tag}/` | `doc_tag` archive, all docs |

- **URL building** (`Routing\Urls`): category KB = own → inherited → default (first) KB; doc KB = own KB term → URL category's → default; doc category = frozen `_fx_docs_url_category` → first by name → `egyeb`; sub-categories use their own slug only. Drafts keep core's `?post_type=docs&p=ID` link; the editor sample permalink uses `%postname%`.
- **Resolution** (`Routing\Router`): one rule `^{base}(?:/(.*?))?/?$ → fx_docs_path`; the `request` filter replaces it with the resolved query vars. Wrong KB/category, missing segments and old BetterDocs-style paths → 301 to the canonical URL (the last segment is looked up as: for 2 segments category, then doc; for longer paths doc, then old doc slug, then category); otherwise 404. The trailing-slash redirect is WordPress' `redirect_canonical`.
- **Old-site variants** (Phase 12): a path that does not resolve is retried without `…/page/N`, a trailing number or `…/feed/…` and redirected to the result (old KB / category pagination, `{doc}/2/`, feeds); `authors/…` → home page. Old docs bases (`fx_docs_legacy_bases`, default `docs`) have their own rule (`fx_docs_legacy` var): `/docs/{path}` → the same path under the current base, or wherever that redirects (a published page at the old address wins). `Compat\OldPostIds`: a 404 with `?p={id}` whose id is an imported doc's old id (`_fx_docs_import_id`) → 301 to the doc. `Router::resolve_path()` resolves a full site path (CLI).
- **Reserved slugs:** no KB may use the tag base (`cimke`); a category may use `egyeb` (the doc URL then still resolves, the `egyeb` archive becomes that category).
- No feeds and no archive pagination (their old addresses redirect, see above); feed links are hidden on docs pages.
- Debug: with `WP_DEBUG`, responses carry `X-FX-Docs-Route: <type>`; `wp fx-docs resolve <path>`; `wp fx-docs parity --demo` checks all demo URLs over HTTP.
- Rewrite rules are flushed once after activation and after a base/tag-base change (`fx_docs_flush_rewrite_rules` flag); deactivation deletes the stored rules.

## Front end (Phase 5)

**Design source:** `designs/flexium-kezikonyv-{fooldal-v2,kategoria-v1,cikk-v1}.html` (Claude Design). Their CSS and JS are copied **1:1** into `assets/`:

| Asset | From | Loaded on |
|---|---|---|
| `css/fx-docs.css` | shared `.fx-docs` base (identical in all three mockups) + **plugin additions block** at the end | every docs page |
| `css/fx-docs-home.css` + `js/home.js` | landing mockup | docs root, KB home |
| `css/fx-docs-category.css` + `js/category.js` | category mockup | category, tag |
| `css/fx-docs-single.css` + `js/single.js` | doc mockup | single doc |
| Inter (Google Fonts) | the mockups' `@import` | when setting `load_font` is on |

**Colour tokens (Phase 9):** after copying, `tools/design-tokens.py` replaces the mockup CSS's brand colour literals with `--fxd-*` custom properties defined once on `.fx-docs` (white / black stay literal); the output is pixel-identical (`--check` in the smoke test). Change the brand in that one rule. Design QA (mockup vs plugin, theme bleed audit): `docs/DESIGN-QA.md`, tools in `tools/design-qa/`.

Changes against the mockups (all small, all documented): the BetterDocs search trigger is a real `<form role="search">` with an `<input>` (home.js focuses it instead of clicking a modal trigger); optional header image (`--nophoto` modifiers); dynamic first/last group spacing instead of `#s03-rendszer` / `#s06-videok`; previous-doc arrow; docs-root KB cards; screen-reader text; empty states.

**Markup contract:** the templates print the **mockups' class names** (`fxd-*`, `fxc-*`, `fxa-*` and the `betterdocs-*` classes the design CSS targets), not the `fx-docs__*` BEM names planned in the brief: that way the design CSS applies unchanged and a new mockup version can be dropped in. JS hooks stay on the mockups' classes / `data-*` attributes as in the design scripts.

**Templates** (`templates/`, override in `{child or parent theme}/flexium-docs/`, filter `fx_docs_template_path`):

| Page | Template | Main parts |
|---|---|---|
| Docs root | `archive-docs-root.php` | hero, KB cards |
| KB home | `kb-home.php` (design `manual`) or `kb-hub.php` (design `hub`) | hero, group-nav, group-folder → category-card → card-items; hub: hero, category rows, popular docs |
| Category | `category.php` | header (breadcrumbs, search, image), sidebar → sidebar-tree, doc-list, subcategory (recursive) |
| Tag | `tag.php` | header, doc-list |
| Single doc | `single.php` | header, sidebar, content, updated, share, doc-nav, rail (`fx_docs_single_rail`) |

- One H1 per page; landing groups H2, cards H3 (`card_title_tag`); sub-categories H2/H3/H4.
- Classic themes: `get_header()` / `get_footer()`. Block themes without `header.php`: the page is wrapped like core's block template canvas (template parts rendered **before** `wp_head()` so their styles and script modules are registered).
- Data comes from `Front\View` (all builders filterable); parts get `$args` via `fx_docs_get_template_part()`.
- Per-KB settings used: `landing_groups` (label, icon, ordered top-level categories), `hero_image_id`, `docs_per_card`, `card_title_tag`, `components` (search, sidebar, prev_next, last_updated, …).
- Sidebar: top-level categories in landing groups; the one holding the page is open: on its own page with in-page links to the sub-category sections (scroll-spy), on a doc page with collapsible sub-categories and the current doc marked, on a sub-category page with links. Since 1.3.0 every other top-level category carries its tree too (closed, its docs + links to its sub-categories, first item "open the category page"): the toggle and, with `assets/js/sidebar-expand.js`, a click on the name open it in place (one at a time, the mockups' accordion) instead of loading the category page; modified clicks and no-JS keep the link.
- KB home (1.3.0): while the KB has tabs, categories without a tab are not shown there (`View::groups( $kb, true )`); the sidebar keeps them. `assets/js/landing-tabs.js` turns the tab chips into real tabs: only the chosen tab's section is visible (`#tab-…` hash kept, no jump). The hero is lower than in the mockup (plugin CSS).
- KB home designs (1.4.0, per-KB setting `layout`, chosen on Docs → Landing page or Settings › KB tab): `manual` (Kézikönyv: tabs with category cards that list their docs) and `hub` (Tudásbázis: `templates/kb-hub.php`, large category rows leading to the category pages, grouped under the tab names as headings, and the popular docs (`popular_limit`) in a sticky card; styles in the additions block of `fx-docs.css`). `Templates\Loader::template_include()` picks the file; category and doc pages are the same for both. A new design = a value in `KbSettings::LAYOUTS`, a template and the select options.
- Hero of the KB home and the docs root (1.4.0, fixek2): the header photo as it is (no card, zoom or fade) with a clean centered search box; the H1 is visually hidden. The tab bar is a plain white pill (no backdrop blur).
- Doc page width (1.4.0): the article fills its grid column; from 1600 px the three-column grid grows beyond `content_width` (up to 92vw / 1880 px; inline CSS variable `--fx-docs-content-w`) and the side columns scale (`clamp`). Sidebar and right rail are cards with a soft shadow and label-style group titles.
- Print (1.4.0, `assets/css/fx-docs-print.css`): A4, brand line with the site logo (theme custom logo) or name and the KB, title with updated date and reading time, print typography for headings, tables, field lists, notes and code, images kept whole, a source line with the address and the print date (`.fx-docs-print-brand` / `.fx-docs-print-foot` in `single.php`, hidden on screen), page numbers via `@page` margin boxes where supported.
- Layout settings (1.3.0): `content_width` (max width of `.fxd-in`, default 1440, 0 = full width, inline CSS) and `header_cover` (category / doc header: the KB header image as a full-width cover with a tint under the text instead of the framed photo).
- Page titles (1.3.0): with Yoast / Rank Math the archive-like docs pages (KB home, category, tag, root, search) get the docs title instead of "{term} Archives", unless the term has its own SEO title (`Seo\Integrations`, filter `fx_docs_seo_replace_plugin_title`); the KB home title is "{KB} | {site}".
- Card "Tovább" link: when the card hides docs (limit) or has sub-categories (nested lists open with JS only, as in the mockup).

## Single doc components (Phase 6)

| Component | Where | KB switch (`components`) | Settings |
|---|---|---|---|
| Heading ids + `#` copy links | `Front\Toc` (`the_content`, main doc only, priority 20) | `toc` controls only the box | `toc_levels` |
| Table of contents | rail (`parts/toc.php`, mockup `nav.fxa-toc`; folds above the article ≤ 999 px) | `toc` | `toc_min_headings` |
| Reading time + print button | header (`fx_docs_header_after_meta`, `parts/doc-tools.php`) | `reading_time`, `print` | `reading_wpm` |
| Related docs | rail (`parts/related.php`, mockup's popular docs box `.fxa-pop`) | `related` | `related_limit` |
| "Hasznos volt ez a cikk?" vote | after the doc footer (`parts/helpful.php`, hidden without JS) | `feedback` | |
| "Szükséged van még segítségre?" form | after the vote (`parts/help-form.php`, mockup's BetterDocs help dialog) | `help_form` | global `help_email` |

- Hooked by `Front\SingleComponents` on the template actions; data logic (reading time, related docs) lives there too.
- Related docs: same KB; docs sharing the most tags first, then the other docs of the URL category in sidebar order. Cached per doc in a transient; option `fx_docs_related_cache_version` is bumped on any tree flush and on tag changes.
- Popular docs (the mockup's box) need view counts: Phase 11 (analytics) can feed them through `fx_docs_related_doc_ids` / `fx_docs_related_title` or a new rail part.
- Votes: `{prefix}fx_docs_feedback` (`id, post_id, kb_id, vote, message, visitor_hash, created_at`; created by `Data\Schema` via `dbDelta` on upgrade) + counters `_fx_docs_feedback_yes/_no`. `visitor_hash` = HMAC-SHA256(IP + user agent, `wp_salt`), no raw IP stored. The browser remembers its votes in `localStorage` (`fxDocsVotes`) to show the result after reload.
- Help form: REST → `wp_mail()` to `help_email` (or admin e-mail) with `Reply-To` the visitor; honeypot `website`; not stored.
- Scripts: `assets/js/doc-extras.js` (print, vote, help form; config `window.fxDocsConfig`) next to the mockup's `single.js` (TOC scroll-spy, anchors, dialog). Print: `assets/css/fx-docs-print.css` (`media="print"`): title, dates, page URL and article only; external link URLs printed.
- Block themes: header/footer template parts are wrapped in `<header>` / `<footer class="wp-block-template-part">` like core does.

## Search (Phase 7)

- **Index** `{prefix}fx_docs_search` (`Search\Index`): one row per published, password-free doc: `kb_id` (the doc's URL KB), `title_norm`, `headings_norm` (h1–h6 + tag names), `content_norm` (plain text + excerpt). Normalization (`Search\Normalizer`): lowercase, accents folded (á→a, ő→o, ű→u …), punctuation → space. Kept in sync on `wp_after_insert_post`, term changes, trash/delete; a category / KB term change re-syncs the KB ids at the end of the request. Full rebuild after every plugin upgrade (flag `fx_docs_search_needs_reindex`, run in admin / cron / CLI) and with `wp fx-docs reindex`.
- **Matching** (`Search\Engine`): every query term must occur as a substring (`LIKE %term%`) in title, headings or body. **Decision: no MySQL FULLTEXT** (deviation from the brief): FULLTEXT matches whole words / word prefixes only, so Hungarian compounds would be missed (`számla` → *Bankszámlák*, `zárol` → *zárolás*), it ignores words under 3 (InnoDB) characters and is not available on every host. With a few hundred docs the LIKE scan of one small table is fast (measured: 410 docs, p95 78 ms for the whole REST request uncached, on SQLite and PHP's built-in server). Reconsider above ~5 000 docs.
- **Ranking** in SQL: exact title (1000) > title starts with the query (300) > phrase in title (120) > per term: in title (40, +20 at a word start) > headings (12) > body (4); phrase in headings / body adds 40 / 15. Ties: shorter title, then alphabetical.
- **Cache:** ranked ids in transients for 10 minutes, keyed by query, KB, limit, locale and the index version (bumped on every index write), so edits show up immediately.
- **Result data:** title and snippet highlighted with `<mark>` on the original text (`Search\Highlighter`, positions from the length-preserving fold), path = KB › category chain, URL.
- **REST** `GET /flexium-docs/v1/search` (public, read-only, rate-limited 300 / 10 min / visitor) and `POST /search/log` (nonce).
- **Live search UI** (`assets/js/search.js`, every docs page): ARIA 1.2 combobox on the existing search bars (hero, category / doc header): 200 ms debounce, 2+ characters, ↑/↓ with `aria-activedescendant`, Enter opens the active result or submits, Esc closes / clears, status line for screen readers, "Az összes találat (N)" link. Options contain no links (axe `nested-interactive`); a click navigates (Ctrl/⌘ opens a new tab).
- **Results page** (no-JS fallback and "all results"): `/dokumentacio/{kb}/?fx_docs_s=` (that KB) and `/dokumentacio/?fx_docs_s=` (every KB), `templates/search.php` + `parts/search-results.php`, up to 50 results, `noindex, follow`, link to search every KB.
- **Log** `{prefix}fx_docs_search_log`: one row per day, KB and normalized query with the number of searches and the result count; no IP, user or raw query. Live searches count when a result is opened or the results stay on screen for 2 s (so "zar", "zaro" … are not logged); the results page always counts. `wp fx-docs search-log --zero-results` lists missing content; the admin report comes in Phase 11.

## Shortcodes and BetterDocs compatibility (Phase 8)

- `Front\Shortcodes`: `[fx_docs_search]`, `[fx_docs_category_grid]`, `[fx_docs_category_list]`, `[fx_docs_popular]`, `[fx_docs_feedback]` (attributes in `docs/HOOKS.md` › Shortcodes). Each renders the existing template parts (`search`, `category-grid` → `category-card`, `category-list` → `sidebar-tree`, `related`, `helpful` + `help-form`) in `.fx-docs.fx-docs-embed` (+ `fx-docs-cat` / `fx-docs-doc` where the part's CSS is scoped to those), so the design CSS applies unchanged.
- **Assets outside docs pages:** `Templates\Loader::enqueue_embed( $kind )`: base CSS (+ category / single CSS), `search.js`, `embed.js` (collapsible sub-categories of cards, ARIA button pattern), `single.js` + `doc-extras.js` for the feedback (no print stylesheet: it hides the theme chrome). Called on `wp_enqueue_scripts` for the shortcodes found in the queried post (head, no unstyled flash) and again while a shortcode renders (footer; widgets, templates). This extends the "assets only in docs context" rule: assets also load where a docs shortcode is used.
- **Layout:** an embed keeps the theme's content column (`max-width: var(--wp--style--global--content-size)`, auto margins), the base `.fx-docs` full-width rules are undone for embeds; the grid's `columns` is a maximum (cards ≥ 220 px).
- **Popular docs:** `View::popular()`: `_fx_docs_views` (phase 11) > "helpful" yes votes > last modified, KB by URL KB, current doc left out; cached an hour (key includes the search index version).
- `Compat\BetterDocsShortcodes`: the six BetterDocs shortcodes as aliases with attribute mapping (HOOKS.md), only in active mode (BetterDocs never active then), switchable (`betterdocs_shortcodes`), never overriding a tag registered by other code; unknown attributes logged once in debug mode. Discovery found no BetterDocs shortcodes in public content: this is a safety net for drafts, private content and widgets brought by the import.

## SEO (Phase 10)

- `Seo\Context`: page type, object, KB, name, canonical URL, description, title parts, indexability, breadcrumbs, listed items. One source for the head output, the JSON-LD and the SEO plugin integrations.
- **Indexing (settings):** `index_categories` (default on; the old site had them noindex while listing them in its sitemap), `index_tags` (default off), search results always `noindex, follow`. Robots go through core `wp_robots`, Yoast `wpseo_robots`, Rank Math `rank_math/frontend/robots`.
- **Own output** (`Seo\Head`, only when no SEO plugin is active and `seo_output` is on): title `{page} | {KB} | {site}` (separator setting `title_separator`), meta description, canonical of the archives (core prints the doc canonical), Open Graph + Twitter card, JSON-LD (`Seo\Schema`): Organization, WebSite, BreadcrumbList on every indexable page; WebPage + TechArticle on docs; CollectionPage with an ItemList of categories / docs on the docs root, KB homes, categories and tags. No graph on noindex pages.
- **Yoast SEO / Rank Math** (`Seo\Integrations`): they keep titles, descriptions, canonicals (already ours: they read get_permalink / get_term_link), Open Graph and schema. We add: robots, the docs breadcrumb trail (their BreadcrumbList), TechArticle for docs (Yoast article type; Rank Math: added through `rank_math/json_ld` with BreadcrumbList / WebPage / WebSite when Rank Math has none, its default for custom post types), the article image fallback, the search results title, and a title variable `%%fx_docs_kb%%` / `%fx_docs_kb%`. Tested with Yoast SEO 29.0 and Rank Math 1.0.283.
- **Sitemaps** (`Seo\Sitemaps`): core `wp-sitemap.xml` already lists our URLs; we drop noindexed taxonomies, list categories by subtree (core / Yoast would drop categories whose docs are only in sub-categories), leave out categories without any doc, and add the docs root (`wp-sitemap-fxdocs-1.xml`, `Seo\RootSitemapProvider`). The same exclusions for Yoast and Rank Math sitemaps. The old site's Google XML Sitemaps plugin should not be used on the new site (it would list noindexed URLs again).
- **Validation:** `tools/schema-validate.py` (offline: schema.org vocabulary + Google's rules for Article, BreadcrumbList, ItemList).

## Admin and analytics (Phase 11)

| Screen | Class | Capability | What |
|---|---|---|---|
| Docs → Settings | `Admin\SettingsPage` | `manage_options` | General tab (URL segments with a warning, display, SEO, help form, statistics, blocks, BetterDocs shortcodes) and one tab per KB (components, cards, TOC levels / minimum, reading speed, related docs). Landing groups and header image stay on the KB edit screen (linked). admin-post + nonce. |
| Docs → Landing page (Phase 14) | `Admin\LandingEditor` + `Rest\LandingController`, `assets/js/admin-landing.js` | `manage_knowledge_base_terms` (editors, admins; filter `fx_docs_landing_capability`) | One board per KB that mirrors its home page: header image (media library), tabs (landing groups: name, icon from `Front\Icons`, order, delete: categories move to "Without tab"), category cards per tab (create a top-level category straight into a tab, move cards between tabs and inside them), the "Without tab" list (shown last as "Categories"). Pointer drag on handles (mouse, pen, touch), up / down buttons, a "tab" select per card, Alt + arrows; polite live region; one REST save. Replaces the groups editor of the KB edit screen (which now shows the tabs and links here). |
| Docs → Order | `Admin\OrderPage` + `Rest\OrderController` | `manage_doc_terms` (+ `manage_knowledge_base_terms` for KBs and landing groups) | KB order, top-level categories per landing group (saved into the group's order; KBs without groups: category order), sub-categories, docs per category. Pointer drag on a handle, up / down buttons, Alt + arrows; live region; one REST request (`wp_rest` nonce). Items never change parent (no URL changes). Writes `_fx_docs_order`, `_fx_docs_docs_order`, KB `landing_groups`. |
| Doc edit: "URL category" box | `Admin\UrlCategoryBox` | `edit_post` | For docs in several categories: automatic (first by name) or a chosen category (`_fx_docs_url_category`); old address redirects. Block and classic editor. |
| Docs → Statistics | `Admin\StatsPage` + `Analytics\Stats` | `edit_others_docs` | Date range (presets 7 / 30 / 90 / 365 days) and KB filter; cards (views, helpful %, searches, zero-result searches), daily views chart (SVG + data table), most viewed docs with helpful %, docs rated "not helpful", zero-result and top searches, vote messages; CSV export per table (`;`, UTF-8 BOM, formula injection neutralized). Every table is one grouped query; docs primed in one go (10 queries for 30 or 365 days). |

- **View counter** (`Analytics\ViewCounter`): doc-extras.js sends one beacon per doc and tab session after the page loaded (`POST /view`, no nonce so cached pages count; rate limit; bot user agents ignored; editors not counted unless `track_editor_views`). Daily rows in `{prefix}fx_docs_views` (doc, day, KB, views) and the total in `_fx_docs_views` (popular docs). No visitor data. Setting `track_views`.
- **Performance fix found by the dashboard check:** `Relations` read doc terms with `wp_get_object_terms()`, which skips the term cache (2 queries per doc in every list). It now uses the primed term cache and only queries the database order for docs in several categories.
- **Gutenberg blocks** (`Blocks\Blocks`): see HOOKS.md › Gutenberg blocks. Editor preview = server-side render with the docs CSS as editor style; translations of the editor script in `languages/*.json` (`wp i18n make-json`).
- Shortcode / block category grids without `terms` follow the landing page order (landing groups one after the other).

## BetterDocs import (Phase 11b)

Real content comes from a **BetterDocs export** (WXR 1.2 `.xml`, what BetterDocs exports; or a `.zip` with the `.xml` and a docs index `.csv`). The import is repeatable: the final import runs later with a fresh export, and running it again in between only updates what changed.

| Part | What |
|---|---|
| `Import\WxrReader` | Streaming XMLReader (no network, no entity expansion, `LIBXML_NONET`); site, terms (with term meta), items (with post meta and terms). 3.4 MB / 310 docs in 0.1 s. |
| `Import\Source` | Opens `.xml` or `.zip` (only `.xml` / `.csv` entries, fixed names, 64 MB cap); the docs index CSV (`id`, `modified` or `modified_gmt`, `link`; `docs/discovery-data/docs-index.csv` has this shape) brings what the export lacks: modification dates and old addresses. |
| `Import\Importer` | `plan()` = dry run; `run()` = one step, cursor `terms` → `docs:{offset}` (25 docs) → `finalize` → `done`. |
| `Import\Job` | The upload of Docs → Import between steps: `uploads/fx-docs-import/{token}/` (random names, deny rules), option `fx_docs_import_job`, removed at the end, on cancel, after a day and on uninstall. |
| `Admin\ImportPage`, `Rest\ImportController`, `assets/js/admin-import.js` | Docs → Import (`manage_options`): upload → dry-run report → stepwise run with progress (REST `POST /import/step`, one step at a time, lock). |
| `Cli\ImportCommand` | `wp fx-docs import-betterdocs`, `wp fx-docs import-redirects`. |
| `Compat\LinkFromPostId` | Safety net for `[link_from_postid id=N]` links left in content (see below). |

- **Modes (1.3.0):** `merge` (default; "Extend" on Docs → Import, `--mode=merge`) for repeated imports while the old site is still edited: new KBs, categories, tags and docs are created; existing terms keep name, slug, parent, order, KB and icon (only the import id is added); existing docs get the source's title, content and excerpt (unless edited here: conflict) but keep categories, tags, slug, status, author, order and URL category; a new category goes after its siblings, a new top-level category is reported (put it on a tab); a new doc enters the category's doc order right after the doc it follows in the source order (`Importer::insert_after_neighbours()`); a URL category is only set where none is. `sync` ("Full sync", `--mode=sync`): the export sets the structure again, unchanged docs included. Nothing is deleted in either mode. Checked on a copy with the real export: 407 existing objects identical after a merge with local renames, a reversed doc order and tabs; 3 docs missing here were added at their source positions.
- **Identity and idempotency:** every imported term and doc stores `_fx_docs_import_id` = `{source host}:{old id}`; a doc also stores a hash of its source data (`_fx_docs_import_hash`, line endings normalized) and its modification date after the import (`_fx_docs_import_modified`). Re-import: same hash → unchanged; changed source → updated; changed source **and** edited here since the import → skipped as conflict (`--force` / the checkbox overwrites). Objects without an import id are adopted by slug (no duplicates).
- **Mapping:** KBs (`kb_order`), categories (parents first, `doc_category_order`, KB from `doc_category_knowledge_base`: an empty list inherits the parent's KB), tags; docs with status, dates, author (by login, else the chosen user, else the first administrator), terms; meta `_betterdocs_*`, `_yoast_wpseo_*` (primary term ids remapped), `flexium_*`, `_wp_old_slug`, `_wp_old_date`, `footnotes` (filter `fx_docs_import_copy_meta`); BetterDocs views → `_fx_docs_views`. Finalize: per-category doc order (`_docs_order` old ids → new), frozen URL category (the category of the old URL when known, else the old rule: first by name, accent folded, then id), links, tree cache, search index. BetterDocs-compatible keys (`kb_order`, `doc_category_order`, `doc_category_knowledge_base`, `_docs_order`) are written next to ours on the imported objects, so the data stays readable by BetterDocs exports.
- **Links:** `href="https://[link_from_postid id=N withHttp=true]"` (474 in the real export, also with `id= N`) and absolute links to old doc / category / KB addresses of the source host are rewritten to the new permalinks. `Compat\LinkFromPostId` does the same on `the_content` for content that still has them (old id → `_fx_docs_import_id`; unknown → `#`).
- **Old addresses:** no redirect table. The router's fallback already answers every old shape (category chain, `non-knowledgebase`, old slugs) with a 301 to the new address; for 2-segment paths a category with that slug wins over a doc with the same slug (4 such old URLs). `wp fx-docs import-redirects --inventory=docs/url-inventory.csv --source=https://flexium.hu/` writes the expected old → new rows, `wp fx-docs parity --csv=…` checks them over HTTP.
- **Media:** BetterDocs exports have no attachments. `media=keep` (default) leaves the image addresses of the old site; `media=local` points `https://{source}/wp-content/uploads/…` to this site's uploads when the file exists here (copy the uploads folder first). Nothing is downloaded from the old site (fragile at ~1 req/s). Category icons refer to old attachment ids and are not imported (warning in the report).
- **Not in the export:** reactions (BetterDocs "feelings"), search log, FAQ (`betterdocs_faq*`: skipped and reported), modification dates (docs index CSV).
- **SEO meta of the old site:** the own head output honours `_yoast_wpseo_meta-robots-noindex` = 1 (doc noindex, left out of the core sitemap) and `_yoast_wpseo_metadesc` (without Yoast variables) as the doc description. With Yoast active, Yoast reads them itself.
- **Safety:** refuses while demo content is on the site; only runs in active mode (never next to BetterDocs); kses and revisions off during the import like the WordPress importer (administrators only).
- **Real export (2026-11-30, 310 docs) on a test clone:** 22 s; 2 KBs, 97 categories, 310 docs, 480 links, 0 missing; category tree identical to `docs/discovery-data/category-tree.md`; all 410 old addresses of `docs/url-inventory.csv` (220 × 200, 190 × 301) as expected; re-import 310 unchanged in 2.7 s.

## Cutover tooling and performance (Phase 12)

- `wp fx-docs preflight [--launch]` (`Cli\PreflightCommand`): read-only launch checklist (mode, BetterDocs, demo, content, last import, permalinks, rewrite rules, docs base, search index, language, date format, search engines, HTTPS, debug output, sitemaps plugin, old shortcodes, images on the old host, missing local images, category icons) with the fixing command; exit code 1 on failures.
- `wp fx-docs link-audit [--source=<hosts>] [--all]` (`Cli\LinkAuditCommand`): links to docs addresses in public posts, custom menu links and text / HTML / block widgets, resolved by the router without HTTP: canonical, redirect (with target) or nowhere.
- Docs index CSV (`Import\Source`): also accepts the columns of `wp post list --fields=ID,post_modified_gmt,url --format=csv` run on the old site.
- **Query count** (`Front\View::prime()`): the first list of docs in a request loads every doc of the current KB with its terms and meta, and every category term of the KB with its meta, in a few queries; later lists and permalinks cost nothing. `Relations::doc_url_category()` returns a frozen URL category straight from the term cache. Real content: 36–40 queries on every docs page (a page of the site without docs: 27–32); before the fix 140–950. Details: `docs/QA-REPORT.md`.
- **Inline link styles** (`SingleComponents::important_link_styles()`, `the_content` 21 on docs): inline `color` / `text-decoration` of links in the content get `!important`, so button-like links of imported docs keep their colours against the doc CSS of the mockups.

## Parallel mode next to BetterDocs (Phase 13)

The plugin is installed on the live site while BetterDocs still serves the docs. `Compat\ParallelMode`:

- **On** while BetterDocs is active (stored as on, so removing BetterDocs never moves the docs by itself), or by the `parallel_mode` setting (Docs → Settings › URLs; locked while BetterDocs is active). Filter `fx_docs_parallel_mode`.
- **Base:** `parallel_base` (default `dokumentacio-teszt`) instead of `docs_base`: `/dokumentacio-teszt/{kb}/{category}/{doc}/`. `Router::maybe_flush()` rebuilds the rewrite rules whenever the base in use changes (option `fx_docs_rules_base`).
- **Hands off BetterDocs:** own objects only; no rules on the BetterDocs bases (`fx_docs_legacy_bases` empty), no `?p={old id}` redirects (`Compat\OldPostIds`), `[link_from_postid]` rewritten only in our docs, BetterDocs shortcodes stay BetterDocs'. Importer lookups (`_fx_docs_import_id`, slugs, old ids) match only our post type and taxonomies, and only our docs are ever updated. Checked on a copy with BetterDocs 4.9.7 active: 59 BetterDocs pages (archive, docs, categories, sitemaps) byte-identical before and after activation and import; no `_fx_docs_*` key on a BetterDocs object.
- **Not indexed:** `Seo\Context::indexable()` false on every docs page (robots `noindex, follow`, no JSON-LD graph); docs post type, taxonomies and the docs root left out of the core, Yoast and Rank Math sitemaps.
- **Admin:** menu "Flexium Docs (test)", notice with the test address on the docs screens, dashboard and plugins screen (`Admin\ParallelNotice`); `wp fx-docs preflight` warns (fails with `--launch`).
- **Switching off** (after BetterDocs is removed): the docs move to `docs_base`; the rules are rebuilt, links between docs in the content follow (`Router::rewrite_content_links()`, our docs only, modification dates kept, action `fx_docs_base_changed`), and the test base redirects (301) to the real one (legacy base).
- **Import in parallel mode:** the BetterDocs export is read with BetterDocs names and mapped to ours (`Import\WxrReader::NAMES`, including Yoast primary term keys). Category icons (`doc_category_image-id`) and KB header images (`knowledge_base_image-id`) are taken over when the attachment exists on the site (same site: always), unless one was set here since.

## Search work list and synonyms (1.5.0, D1 + D2)

Docs → Search (`Admin\SearchPage`, editors: capability of the statistics):

- **No results:** `Analytics\Stats::missing()` reads the daily search log (`{prefix}fx_docs_search_log`: normalized query, KB, searches, result count; no visitor data) and lists the queries that never found anything in the period, merged when only the word order differs. Each row shows what the search finds now (the doc may exist since), and actions: "handled" (option `fx_docs_search_handled`, "kb|query" → day; the row comes back when the query is searched again later), "add as synonym" (prefills the synonym editor), "new doc" (`post-new.php?post_title=`).
- **Synonyms:** `Search\Synonyms`, option `fx_docs_synonyms` (groups: id, KB term id or 0, one-way flag, words), last 5 versions in `fx_docs_synonyms_history` (restore). `Engine::query()` accepts a query word or any synonym of it (a word matches a group word when equal or the group word of 4+ letters plus a suffix of at most 4 letters: "számlát" → "számla", whose base form is searched too), and multi-word group words as phrases; synonym hits score a bit lower than the word itself. The search cache key includes `Synonyms::version()`.
- **Exchange:** CSV `id;kb;direction;terms` (UTF-8 BOM, `;`, Excel-friendly; kb = slug or `*`, direction `=` / `>`, words separated by `|`) and an AI package (Hungarian task, KBs, categories, doc titles, no-result searches of 90 days, the CSV in a ```csv block). Import takes a file or pasted text (the ```csv block of an AI answer, `#` lines skipped, delimiter detected), shows a diff (new, changed, deleted with "replace", unchanged, invalid rows, words in two groups) and applies only the ticked changes.

## Link and content check (1.5.0, D3)

- `Health\Checker::check()` per doc, no HTTP requests: links to docs addresses resolved by the router (`link_broken`, `link_redirect` with a fix, `link_unpublished`), images (`image_missing` in the uploads folder, `image_external`, `image_alt`), `shortcode_left`, headings (`heading_h1`, `heading_skip`, `heading_empty`), `no_category`, `title_duplicate` (same KB), `title_long` (> 70), `no_description` (Yoast / Rank Math / excerpt), `short_doc` (< 50 words). Findings in `_fx_docs_health` (+ `_fx_docs_health_time`), ignored keys in `_fx_docs_health_ignored`, last full run in `fx_docs_health_last`. Category findings (empty, top-level without icon) are computed live.
- `Health\Monitor`: checks a doc on save (not during an import step: `Importer::running()`), a full run daily (`fx_docs_health_daily`, scheduled from the admin, cleared on deactivation) and a minute after an import finished.
- `Admin\HealthPage` (Docs → Check, editors): counts, filters, "fix the redirecting links" (rewrites hrefs to the canonical address, modification date kept), "ignore", "check now"; column in the docs list, dashboard widget. `wp fx-docs health [--fix] [--severity=] [--format=]`. 310 real docs: 7.5 s.

## PDF export (1.5.0, D5)

- `Pdf\Exporter` serves `{doc URL}?fx_docs_pdf=1` at `template_redirect` (component `pdf` per KB; published docs, or unpublished ones for users who may read them; password-protected docs never). Button "PDF" next to "Print" (`parts/doc-tools.php`).
- Built with mPDF from `lib/vendor` (loaded only when a PDF is built; an mPDF already loaded by another plugin is used as is): A4, fonts Inter (text) and DejaVu Sans (fallback glyphs) / Sans Mono (code) from `assets/fonts/pdf`; header with the logo (setting `pdf_logo_id`, media picker on Settings, else the theme logo, else the site name) and the KB; footer with the address and "page / pages"; title block (KB › category chain, title, updated date, reading time), contents list for 3+ sections and PDF bookmarks for H2 / H3; content from `the_content` with scripts, forms, spacers and heading anchors removed, "Name: text" paragraphs / lists as field tables (same rule as the doc page script), images from the uploads folder by file path (others downloaded unless `fx_docs_pdf_remote_images` says no), YouTube / Vimeo embeds as a card with thumbnail (YouTube, cached), title, link and QR code; a closing box with the online address and its QR code.
- Published docs are cached in `uploads/fx-docs-pdf/{id}-{hash}.pdf` (hash: modification date, version, logo, locale, address), removed on save / delete and on uninstall; unpublished docs are built under a random name and deleted after sending. Typical doc: 0.2–0.5 s, 60–100 KB.
- Release zip: about 6.3 MB (mPDF ≈ 6 MB, QR tables ≈ 7 MB, fonts ≈ 5 MB uncompressed).

## Plugin updates (1.3.0)

`Update\GitHubUpdater` feeds WordPress's own updater: the latest GitHub release of `VargaFerencINF/kezikonyv` (public API, no token; drafts and pre-releases excluded; cached 12 h in the site transient `fx_docs_update_release`, 1 h after an error) with its `flexium-docs-{version}.zip` asset (built by `.github/workflows/release.yml`) is offered in Plugins and Dashboard → Updates ("View details" shows the release notes; the auto-update toggle works). "Check again" on Dashboard → Updates and the "Check for updates" row link read GitHub again. An update replaces the plugin folder only: settings, docs and statistics stay. The folder name is kept when a package unpacks elsewhere. Setting `update_check` / filter `fx_docs_update_check` turn it off. Checked end to end on a copy: 1.2.0 → 1.2.1 from the real GitHub release, settings and 98 categories unchanged.

## Data ownership

- Flexium Docs writes only `fx_docs_*` options/transients, `_fx_docs_*` meta and `{prefix}fx_docs_*` tables (plus the demo objects it creates on request).
- Uninstall removes the demo objects first (they are our data), then our options/meta/tables.
- It never reads or writes BetterDocs objects (`docs` posts, `doc_category` / `doc_tag` / `knowledge_base` terms) or their keys; it has its own objects since 1.1.0. The importer copies BetterDocs-compatible keys (`kb_order`, `doc_category_order`, `doc_category_knowledge_base`, `_docs_order`) onto the objects it creates, so our data keeps the BetterDocs export shape.
- Uninstall keeps the imported docs and terms (`fx_doc`, `fx_doc_category`, …): content is never deleted automatically.
- `FX_DOCS_KEEP_DATA_ON_UNINSTALL` = true keeps even our own data on uninstall.

## Development and tests

- Coding standard: `composer install` then `vendor/bin/phpcs` (WordPress + PHPCompatibilityWP 8.1+). Standards paths are set in `phpcs.xml.dist`, so Composer plugins need not run.
- Smoke test: `WP_PATH=/path/to/test-wp tests/smoke.sh` (needs WP-CLI, WP_DEBUG_LOG on, optionally BetterDocs installed). Refuses non-local sites unless `--force`.
- Release zip: `git archive --format=zip --prefix=flexium-docs/ -o flexium-docs.zip HEAD` (dev files are `export-ignore`d).
- Translations: `wp i18n make-pot . languages/flexium-docs.pot --exclude=vendor,tools,tests,docs`, edit `languages/flexium-docs-hu_HU.po`, `wp i18n make-mo languages/flexium-docs-hu_HU.po languages/`.
