# DISCOVERY: how BetterDocs stores and routes the flexium.hu docs

Phase 1 output. **Source of truth for every later phase.**

- Snapshot date: **2026-11-29**, live site `https://flexium.hu` (read-only).
- Method so far: **public data only.** REST API (`/wp-json/wp/v2/*`, public `betterdocs/v1` routes), sitemaps, rendered HTML of each template type, ~50 hand-picked live URL probes, and the **BetterDocs 4.9.7 free source** (the exact version running; from wordpress.org). No SSH, WP-CLI or DB access was available.
- Every statement is tagged:
  - ✅ **verified**: seen in real data from the live site.
  - 🔶 **inferred**: follows from the source code or from consistent observations, not yet confirmed server-side.
  - ⏳ **needs server access**: run `tools/discovery/server-discovery.sh` (read-only) and send back the output folder. See [§12](#12-what-still-needs-server-access).

Committed raw data: `docs/discovery-data/` (categories, KBs, docs index, category tree, live probe samples) and `docs/url-inventory.csv`. Scripts that produced them: `tools/discovery/`.

---

## 1. Environment

| Item | Value | Status |
|---|---|---|
| WordPress version | hidden (no generator tag, REST does not expose it) | ⏳ |
| PHP version | hidden (`server: Apache`, no `X-Powered-By`) | ⏳ |
| Theme | `tanda` parent + `tanda-flexium` child (body classes `wp-theme-tanda wp-child-theme-tanda-flexium`), Redux 4.5.19 options framework | ✅ |
| Permalink structure (posts) | pretty permalinks on (exact string ⏳) | ✅ / ⏳ |
| BetterDocs | **4.9.7** (asset `?v=4.9.7`), **BetterDocs Pro** active (REST `betterdocs-pro/v1`, MKB markup `betterdocs-mkb-wrapper`, Pro version ⏳) | ✅ |
| Page builder | Elementor + Elementor Pro (Theme Builder templates for docs, see §9), Elementor kit 5 | ✅ |
| SEO plugin | **Yoast SEO 28.9** (`yoast_head` in REST): titles, canonicals, robots, schema. **Yoast XML sitemaps are off**: `sitemap_index.xml` is 404 | ✅ |
| XML sitemaps | **Google XML Sitemaps 4.1.25** (`google-sitemap-generator`) at `/sitemap.xml` with `docs-sitemap.xml`, `doc_category-sitemap.xml`, `knowledge_base-sitemap.xml`. WP core `wp-sitemap.xml` is also 200 | ✅ |
| Page cache | **W3 Total Cache** (lazyload, minify; `last-modified`, `vary: Accept-Encoding,Cookie`) | ✅ |
| Object cache | unknown | ⏳ |
| Multilingual | **Polylang** active with `hu` (default) and `en` (`/en/`). Docs and doc terms are **not** translated (`lang: ""` everywhere) | ✅ |
| Other plugins seen (REST namespaces / assets) | Redirection, Independent Analytics (`iawp`), Contact Form 7, Safe SVG, Site Kit, All-In-One Security, Really Simple Security (2FA), Ally (`pojo-accessibility`), All-in-One WP Migration, WPMU DEV Hub Connector + Broken Link Checker, Elementor One / Image Optimizer / MCP Composer, EWWW (`eio-default`), WordPress MCP adapter. Versions ⏳ | ✅ |

## 2. Registered post types and taxonomies

From `/wp-json/wp/v2/types` and `/taxonomies` (✅) plus BetterDocs 4.9.7 `includes/Core/PostType.php` (🔶 for args REST does not show).

| Object | Name | Hierarchical | REST | Notes |
|---|---|---|---|---|
| Post type | `docs` (label "Dokumentáció") | no | `wp/v2/docs` | `has_archive: "dokumentacio"`. `capability_type => ['doc','docs']`, `map_meta_cap => true` (PostType.php `register_post_type()` L1539-1593), i.e. **custom capabilities** (`edit_docs`, `publish_docs`, ...) 🔶 |
| Taxonomy | `doc_category` | yes | `wp/v2/doc_category` | registered with rewrite slug = setting `category_slug` (default `docs-category`); Pro's MKB `term_link` filter produces the `/dokumentacio/{kb}/{slug}/` URLs actually used 🔶 |
| Taxonomy | `doc_tag` | **yes** (BetterDocs registers it hierarchical) | `wp/v2/doc_tag` | **0 terms**. Rewrite slug setting `tag_slug`, default `docs-tag` 🔶 |
| Taxonomy | `knowledge_base` | yes | `wp/v2/knowledge_base` | registered by **Pro** (source not public) |
| Post type | `betterdocs_faq` + taxonomies `betterdocs_faq_category`, `betterdocs_product_faq_category` | | | FAQ module, out of scope (non-goal) |

Exact registered `rewrite` arrays, `query_var`s and capability maps: ⏳ `registered.json` from the server script.

## 3. Knowledge bases ✅

| id | slug | name | docs | term meta | URL |
|---|---|---|---|---|---|
| 375 | `kezikonyv` | Kézikönyv | 260 | `kb_order=1`, `knowledge_base_image-id=""` | `/dokumentacio/kezikonyv/` |
| 376 | `tudasbazis` | Tudásbázis | 49 | `kb_order=2`, `knowledge_base_image-id=""` | `/dokumentacio/tudasbazis/` |

Descriptions (used on the docs root cards):
- Kézikönyv: "Ismerd meg a Flexium ERP kézikönyv tartalmát, és használj ki minden funkciót a rendszer hatékony kezeléséhez."
- Tudásbázis: "Fedezd fel a Flexium ERP tudásbázis oldalát, ahol hasznos információkat találhatsz a rendszer jellemzőiről."

Full data: `docs/discovery-data/knowledge-bases.json`.

## 4. Categories (`doc_category`) ✅

- **97 categories**: 73 Kézikönyv, 7 Tudásbázis, **17 with no KB at all**.
- Depth: 36 top-level, 52 at level 2, 9 at level 3 (max depth = 3 levels, as expected).
- Kézikönyv has 29 top-level categories; 27 appear on the landing page (318 `bizonylatok-hu` and 341 `licenc` are empty and not placed in a group).
- 9 category **names** are reused in different branches ("Kód-definíciók" ×12 (+1 lower-case "kód-definíciók"), "Oktató videók" ×11, "Beszámolók" ×8, "Bizonylatok" ×5, "Napló kezelés" ×3, ...). **Slugs are unique**, disambiguated by suffix (`kod-definiciok-logisztika`, `oktato-videok-panel`, ...).
- No category has a description.
- Full tree: `docs/discovery-data/category-tree.md`; every field: `docs/discovery-data/categories.json`.

### 4.1 Term meta keys (as exposed by REST; complete list ⏳)

| Key | Format | Meaning | Values seen |
|---|---|---|---|
| `doc_category_knowledge_base` | serialized **array of KB slugs** | category→KB relation | `["", "kezikonyv"]` (35 terms have a leading empty string!), `["tudasbazis"]`, `[]` (17 terms). Never more than one real KB |
| `doc_category_order` | int (string) | manual order of categories (ASC) | 1…~300, a few duplicates (4, 21, 45, 191) |
| `doc_category_image-id` | attachment ID (string), `""` if none | **category icon** | 20 categories have one, all **SVG** in `/wp-content/uploads/` (e.g. 36131 → `customers.svg`). Others show the default `betterdocs-cat-icon.svg` |
| `doc_category_thumb-id` | attachment ID | thumbnail (handbook layouts) | always empty |
| `_docs_order` | comma-separated post IDs | **order of docs inside the category** (`Query::get_docs_order_by_terms()`) | not public ⏳ |
| `_docs_order_hu`, `doc_category_order_hu` | same, language-suffixed | written when a multilingual plugin is active (`Helper::get_meta_key_with_fallback()`); Polylang **is** active here | ⏳ whether they exist |
| `kb_order`, `knowledge_base_image-id` | int / attachment ID | on `knowledge_base` terms | see §3 |

### 4.2 Categories without a KB 🔶 important

17 categories have an empty `doc_category_knowledge_base`. They are all **children of Kézikönyv categories** (Pénzügy → Bank, Pénztár, Összepontozás, ...; Könyvelés → Évzárás, Mérleg, ...; Értékesítés → Előleg kezelése; Logisztika → Készletérték kezelése; Projekt → Projekt ajánlott felhasználása). BetterDocs does **not** inherit the KB from the parent, so:

- their archive link is **`/dokumentacio/non-knowledgebase/{slug}/`** (✅ 17 URLs, 200, 13 of them in the sitemap),
- they still show up as nested sub-categories inside Kézikönyv cards (Pénzügy, Könyvelés),
- the **45 docs** in them still get `/dokumentacio/kezikonyv/...` URLs, because the doc URL takes the KB from the **doc's own `knowledge_base` term** (§5.3).

## 5. Docs ✅

- **310 published docs** visible publicly: 260 Kézikönyv, 49 Tudásbázis, **1 with neither KB nor category** (26363 `tetelsorok`, URL `/dokumentacio/non-knowledgebase/uncategorized/tetelsorok/`). Draft/private/pending counts ⏳.
- **Every doc carries a `knowledge_base` term directly** (except 26363). The KB is not derived from the category.
- **31 docs have more than one category** (16 with 2, 15 with 3); all of them within one KB.
- Doc slugs are unique. 16 doc slugs equal a category slug (e.g. `penztar`, `merleg`, `projekt`, `cikk-torzs`). Not a URL clash today because doc URLs always contain a category segment (§6).
- Content: 0 docs with an `<h1>`, h2 ×380, h3 ×464, h4 ×38; only 5 docs have `id`s on headings; 202 docs with images, 27 with video embeds; word count 12 / 213 / 5548 (min / median / max). **36 docs contain pasted Elementor markup** (`elementor-element` classes) inside normal post content; none are edited with the Elementor builder per content (confirm ⏳ `_elementor_edit_mode`).
- Authors: Administrator 206, Müller Réka 68, Varga Ferenc 36. Modified 2024-05-11 … 2026-09-22.
- Index of all docs with their categories, URL category, views and reactions: `docs/discovery-data/docs-index.csv`.

### 5.1 Post meta (public part; full list ⏳)

| Key | Seen | Notes |
|---|---|---|
| `iawp_total_views` | all docs | Independent Analytics counter, sum **13,733** |
| BetterDocs `total_views` (REST field, from `_betterdocs_meta_views` 🔶) | all docs | sum **159,316**; Pro also logs per-day rows in `{prefix}betterdocs_analytics` |
| reactions `happy / normal / sad` (REST field, from `betterdocs_analytics` 🔶) | all docs | sum **2 / 0 / 5**: practically unused |
| `_betterdocs_est_reading_text`, `_betterdocs_article_summary`, `_betterdocs_reusable_block_ids`, AI quality keys | in source | ⏳ |
| `_wp_old_slug` | at least 1 (crm → crm-altalanosan) | ⏳ full list. Drives WP's automatic 301 for renamed docs |
| Yoast `_yoast_wpseo_*` | ⏳ | incl. a possible `_yoast_wpseo_primary_doc_category`. BetterDocs does **not** read it (§5.4) |

`menu_order` usage ⏳. BetterDocs orders docs inside a category by `_docs_order` term meta, not `menu_order`.

### 5.2 Why "Beszámolók nyomtatása" appears in the "Panel" card under a `/beszamolok/` URL ✅

Doc 22339 belongs to **two** categories: 448 "Beszámolók" and 346 "Panel általános működése". A category card lists all docs of the category (from `_docs_order`), and every link uses the doc's **single canonical permalink**. That permalink is built from the category that sorts **first by name** (§5.4): "Beszámolók" < "Panel…", so the link is `/dokumentacio/kezikonyv/beszamolok/beszamolok-nyomtatasa/`, even inside the Panel card. There is no "primary category" concept.

`/dokumentacio/kezikonyv/panel/beszamolok-nyomtatasa/` also returns **200** (same doc, canonical → `/beszamolok/` path). That path is never linked anywhere, so it does not belong in the parity baseline.

### 5.3 Doc → KB resolution ✅

URL KB segment = the doc's own `knowledge_base` term (all 309 docs with a KB agree). Docs whose category has no KB still get `/dokumentacio/kezikonyv/...`. A doc without a KB term gets `non-knowledgebase`.

### 5.4 Which category builds the doc URL ✅ + source

`PostType::post_link()` (BetterDocs 4.9.7 `includes/Core/PostType.php` L265-307):

1. `wp_get_object_terms( $post->ID, 'doc_category' )` with **default args → `orderby=name, order=ASC`** (ties: DB order, observed = lowest `term_id`).
2. If MKB is on **and** the doc has >1 category, it may pick the category matching the **`last_knowledge_base` cookie** (or the `knowledge_base` query var) instead. So BetterDocs URLs are *visitor-dependent* in theory. **Here it never changes anything**: all 31 multi-category docs stay within one KB.
3. `build_category_path( $cat_terms[0] )` (L318-349): full parent chain `parent/child/...` when the setting `enable_category_hierarchy_slugs` is on (it is, per observed URLs), else just the slug.
4. No category → `uncategorized`.

Verified on all 31 multi-category docs: rule "name ASC, then term_id ASC" predicts **31/31** URLs; "lowest term_id" predicts only 16/31.

⚠️ The name sort runs in **MySQL collation** (accent and case rules). Python's sort happened to agree on all current docs, but a new doc could differ. **Recommendation:** do not re-implement the sort for existing docs. Store the URL category per doc at import time (from the old permalink) in `_fx_docs_url_category` and use that, falling back to the rule above for new docs (see §13).

## 6. Routing and rewrite rules

Observed URL shapes (✅; all 439 inventory URLs follow them):

| Object | Shape | Example |
|---|---|---|
| Docs root | `/dokumentacio/` | post type archive |
| KB home | `/dokumentacio/{kb}/` | `/dokumentacio/kezikonyv/` |
| KB home pagination | `/dokumentacio/{kb}/page/{n}/` | 200 up to **26** (Kézikönyv) and **5** (Tudásbázis), see §6.2 |
| Category (any depth) | **`/dokumentacio/{kb}/{category-slug}/`: flat, no parent segments** | `/dokumentacio/kezikonyv/oktato-videok-panel/` |
| Category without KB | `/dokumentacio/non-knowledgebase/{category-slug}/` | `/dokumentacio/non-knowledgebase/bank/` |
| Doc | **`/dokumentacio/{kb}/{full/category/chain}/{doc-slug}/`** | `/dokumentacio/kezikonyv/panel/oktato-videok-panel/panelek-szerkezete/` |
| Doc depth stats | 138 docs at `{kb}/{cat}/{doc}`, 145 at `{kb}/{cat}/{sub}/{doc}`, 27 at `{kb}/{cat}/{sub}/{subsub}/{doc}` | |
| Doc without category | `/dokumentacio/{kb or non-knowledgebase}/uncategorized/{doc}/` | 1 doc |
| Tag | `/docs-tag/{slug}/` 🔶 (no tags exist) | |
| Search | `/?s={q}&post_type=docs` (theme search template, noindex); live search via REST `GET /wp-json/betterdocs/v1/search?s=` | |
| Feeds | none in practice: `/dokumentacio/feed/` → 301 root, KB/category/doc feeds 404 | |

**Important correction for Phase 4:** the brief listed "nested category paths" for category archives. On the live site **category archives are flat**, and `/dokumentacio/kezikonyv/panel/oktato-videok-panel/` is a **404**. Only *doc* URLs carry the category chain.

BetterDocs rule generation (`includes/Core/Rewrite.php::rules()`, L273-338): base slug from `docs_slug` (`dokumentacio`); permalink structure setting (🔶 `dokumentacio/%knowledge_base%/%doc_category%`, exact string ⏳ `betterdocs_settings.permalink_structure`); with `enable_category_hierarchy_slugs` on it adds the top rule `^dokumentacio/(.+?)/([^/]+)(?:/([0-9]+))?/?$ → doc_category=$1&docs=$2`; plus `^dokumentacio/page/N` (forced 404 by `handle_pagination_redirect()`), feed and `authors/N` rules. The KB-prefixed category rules come from Pro ⏳ (`wp rewrite list`).

### 6.1 Behaviour of non-canonical variants ✅ (`docs/discovery-data/live-probe-samples.tsv`)

- **301 to canonical** (WP `redirect_canonical` / `redirect_guess_404_permalink`, maybe Redirection rules ⏳): missing trailing slash; doc with partial or missing category chain (`/kezikonyv/panelek-szerkezete/`); doc under the wrong KB; `/docs/{slug}/` (old base); `?p=ID`; `/{doc}/2/`; renamed slugs (`_wp_old_slug`); **old `/docs/kezikonyv/...` paths** (still linked from 2 docs' content).
- **200 without redirect** (duplicates, all canonical/noindex-protected): doc via its *other* category; category under the *wrong* KB (`/tudasbazis/panel/`); non-KB category under a KB (`/kezikonyv/penztar/` renders category 484); category `/page/2/`; `?docs=slug`.
- **404**: nested category path; doc directly under the base; root pagination; feeds below root.
- **Bad existing redirect:** `/docs-category/panel/` → 301 to an unrelated doc (`menu-struktura/panel-menuk/`) via WP's 404 guessing.

### 6.2 Indexing state per template ✅ (affects SEO parity)

| Template | robots | canonical | in sitemap |
|---|---|---|---|
| Docs root | index | self | no (`/dokumentacio/` missing from all sitemaps) |
| KB home | index | self | yes |
| KB home `/page/N/` | **index** | **self** | no, but Yoast emits `rel=next` from the KB home, so Google can find 29 near-duplicate pages |
| Category archive | **`noindex, follow`** (Yoast setting for `doc_category`) | **none** | **yes** (80 of 97: Google XML Sitemaps lists noindexed URLs, a contradiction) |
| Doc | index | self (pretty URL) | yes (310/310) |
| Search | noindex, follow | none | no |

Also: Yoast/Polylang emit `hreflang="en-GB"` → `/en/dokumentacio/kezikonyv/` (**404**) on KB homes, and on docs `hreflang` points to the home pages. Do not reproduce.

## 7. URL inventory: `docs/url-inventory.csv` ✅

**439 rows**: 1 docs root, 2 KB homes, 97 categories (incl. 17 `non-knowledgebase` and 17 empty ones not in the sitemap, which are still linked from cards and the sidebar), 310 docs, 0 tags, 29 KB pagination pages.

- Source: the REST `link` field = `get_permalink()` / `get_term_link()` as BetterDocs computes them for a cookie-less visitor. Cross-check: **sitemap URLs = REST links, 100% match** (310 docs, 2 KBs, 80 categories; the 17 missing are exactly the empty categories).
- Columns: `url, path, type, object_id, kb, parent_id, depth, count, in_sitemap, note`.
- Not yet included: drafts/private docs (not public), status codes of every row (the full live crawl was stopped, see risks). `server-discovery.php` writes a server-side `url-inventory-server.csv` to diff against.
- Not part of the parity baseline but needed as **redirect sources** (Phase 4/12): `_wp_old_slug` URLs, Redirection rules, old `/docs/...` paths. ⏳

## 8. Content usage of BetterDocs shortcodes and blocks

✅ (public, rendered content only): **0** raw `[betterdocs…]` shortcodes, **0** `wp-block-betterdocs` blocks and **0** BetterDocs widget markup in the content of 310 docs, 27 pages and 61 posts. All BetterDocs output on the site comes from **Elementor Theme Builder widgets** (§9) and the docs root template.

⏳ Server check (`content_betterdocs_shortcodes.tsv`, `elementor_betterdocs_widgets.tsv`) to cover drafts, private posts, Elementor `_elementor_data` of normal pages, widgets and menus.

→ Phase 8's compatibility layer is probably **not needed** for content parity. Keep a tiny alias set only if the server check finds usages.

## 9. Elementor usage ✅ (IDs) / ⏳ (conditions)

| Template (`elementor_library`) | id | Type | Used on | BetterDocs widgets inside |
|---|---|---|---|---|
| Kézikönyv KB home | **29671** | doc-archive | `/dokumentacio/kezikonyv/` (+ /page/N/) | `betterdocs-search-form`, **Nested Tabs** with 4 tabs (Rendszer / Általános / Modulok / Videók), each a `betterdocs-category-grid` |
| Tudásbázis KB home | **24109** | doc-archive | `/dokumentacio/tudasbazis/` | search form, 2 × `betterdocs-category-box` (1: Aktuális pályázatok; 2: the other 6), `betterdocs-popular-view` |
| Category archive | **24343** | doc-archive | all `doc_category` archives, both KBs | `theme-archive-title`, `betterdocs-breadcrumb`, `betterdocs-category-archive-list`, `betterdocs-sidebar`, search form |
| Single doc | **24882** | docs (single) | all docs | title, breadcrumb, content (with print button), TOC (×3 instances), doc-date, navigation (prev/next), feedback, doc-share, popular-view, sidebar, search form |

Not Elementor: docs root `/dokumentacio/` (BetterDocs built-in MKB "box" layout) and search results.

Display conditions ⏳ (`elementor_doc_templates.tsv`). Docs edited with the Elementor builder ⏳ (`elementor_builder_docs.tsv`).

### 9.1 Landing groups on the Kézikönyv home ✅: identical to the brief

| Tab | Category IDs (in order) |
|---|---|
| Rendszer | 346, 342, 320, 310, 328, 448, 325, 327 |
| Általános | 330, 350, 317 |
| Modulok | 347, 319, 353, 311, 362, 359, 360, 349, 322, 340, 348, 451, 497 |
| Videók | 438, 437, 439 |

Read from the `data-id` of each card in each grid. Cards: icon, H2 title (not a link), count = docs **including sub-categories** (e.g. Logisztika 30), doc list, nested sub-categories collapsible (`data-bd-term-id`), footer link **"Tovább"** → category archive. Default icon for 13 cards; custom SVG icons for the Modulok group. The docs root shows 2 KB cards with the count text "**260 docs**" (English).

## 10. BetterDocs features in use (from markup; settings values ⏳ `betterdocs_settings.json`)

| Feature | Seen on the live site | Recommendation |
|---|---|---|
| Multiple KB + docs root KB cards | yes | **rebuild** |
| Category grid with nested sub-categories, "Tovább" | yes (KB home) | **rebuild** (landing groups) |
| Category box (Tudásbázis) | yes | **rebuild** as a card variant (no doc list) |
| Sidebar category tree (single + category) | yes | **rebuild** |
| Breadcrumbs "Kezdőlap › Dokumentáció › KB › category chain › doc" | yes | **rebuild** (note the "Kezdőlap" first item) |
| TOC "Tartalom jegyzék", numbered, hierarchical, h2 anchors like `#0-toc-title` | yes | **rebuild** (heading levels ⏳). New stable IDs are fine: no deep links to `#…-toc-title` found in content |
| Updated date "Updated on 2024.05.11." | yes, **English text** | **rebuild** in Hungarian (ask) |
| Prev/next navigation (category order) | yes | **rebuild** |
| Print button | yes | **rebuild** |
| Feedback = "email us" modal form (`feedback-form`) | yes | **rebuild** as "Hasznos volt?" per brief. Ask whether the e-mail form must stay |
| Reactions (happy/normal/sad) | data exists, totals 2/0/5 | **skip** (import counts only if wanted) |
| Social share "Share This Article :" (FB, X, LinkedIn…) | yes, English text | **ask** (not in the brief's feature set) |
| Popular docs ("Népszerű dokumentumok") | yes (single + Tudásbázis home), not KB-scoped | **rebuild** (KB-scoped) |
| Live search modal (docs + FAQ) | yes | **rebuild** (docs only) |
| Popular search keywords | REST: `banki, cikk, számla, kimenő, cikkek` | optional |
| Reading time | **not shown** | build per brief (toggle) |
| FAQ module, AI features, MCP, glossary | registered | **skip** (non-goals) |

## 11. Data we may want to import later

| Data | Where | Size |
|---|---|---|
| Views | `_betterdocs_meta_views` 🔶 (sum 159,316) + daily rows in `{prefix}betterdocs_analytics`; Independent Analytics `iawp_total_views` (13,733) | ⏳ row counts |
| Reactions | `{prefix}betterdocs_analytics.happy/normal/sad` | 2/0/5 total: **not worth importing** |
| Search log | `{prefix}betterdocs_search_keyword` + `{prefix}betterdocs_search_log` (count, not_found_count per day) | ⏳ valuable for "zero-result" analytics seeding |
| Redirects | Redirection plugin tables + `_wp_old_slug` | ⏳ needed for SEO parity |

## 12. What still needs server access ⏳

Run once on the live server or a staging copy (read-only, no DB writes, secrets redacted):

```bash
bash tools/discovery/server-discovery.sh /path/to/wordpress
```

Without WP-CLI: run `tools/discovery/server-discovery.sql` against a DB export (replace `{P}` with the table prefix). It answers: WP/PHP/MySQL versions and collation, plugin versions, object cache, exact registered rewrite/capability args, `wp rewrite list`, `betterdocs_settings` (TOC levels, slugs, hierarchy switch, docs per card…), all term meta and post meta keys, `_docs_order` per category, Yoast settings and primary-category meta, Polylang settings, draft/private counts, `_wp_old_slug`, Redirection rules and 404 log for the docs area, BetterDocs analytics/search tables, Elementor template conditions, shortcode usage in all content, role capabilities for docs.

Also helpful: the **BetterDocs Pro plugin folder** (zip) from the server, to cite the exact MKB `term_link` / rewrite code that produces `/dokumentacio/{kb}/{cat}/` and `non-knowledgebase`.

## 13. Risks and surprises

1. **Category archives are flat, docs are nested** (§6). Contradicts the brief's "nested category paths". Phase 4 must reproduce *flat* category URLs.
2. **No primary category.** URL category = first by name in DB collation, overridable by a cookie in theory. Freeze it per doc at import (`_fx_docs_url_category`), or parity breaks on collation edge cases.
3. **`non-knowledgebase` URLs**: 17 categories plus 1 doc live under `/dokumentacio/non-knowledgebase/`. Reproducing them keeps parity. Fixing them (assigning Kézikönyv) means 17 + 1 URL changes, which need 301s. **Decision needed.**
4. **Indexed KB pagination duplicates** (`/page/2/`–`/page/26/`, self-canonical, index): 29 URLs. **Decision needed:** keep 200 with canonical to the KB home (recommended), or 301 to the KB home.
5. **Category archives are `noindex`** but listed in the sitemap. **Decision needed:** keep noindex (exact parity) or make them indexable (likely an SEO win: they are real landing pages).
6. **Live server fragility:** pages weigh **1.2–2.0 MB**, almost all of it **inline CSS in `<head>`** (body is 16–235 KB). The server returned **503** and **connection resets** at ~1 request/s, so the full live crawl was stopped after 13 URLs to protect production. Use the beta site for parity crawls; run any live crawl off-peak at ≥3 s/request.
7. **Content import changes IDs.** The brief's landing group IDs (346…), `_docs_order` (post IDs) and `doc_category_image-id` (attachment IDs) are all IDs. The WordPress importer keeps post IDs only when free and **always creates new term IDs**. The importer must remap by slug / old ID, and the landing-group seed must map old term IDs → new.
8. **The brief has no explicit import phase**, but the project summary relies on a custom importer (WXR + BetterDocs meta mapping). Phases 2/3/12 also assume BetterDocs on the *same* site (standby guard, "deactivate BetterDocs on staging", rollback by reactivating BetterDocs). On a fresh beta site these become: no guard needed at runtime (keep a simple "BetterDocs active → standby" check as a safety net), and an **import phase** is required before Phase 4 can pass. See §14.
9. **Custom capabilities** (`capability_type doc/docs`, `map_meta_cap`). The new site's roles need `edit_docs` etc., or editors lose access. Phase 3 must register the same caps and grant them.
10. **Polylang (hu + en)** is active but docs are untranslated, and hreflang on docs pages is wrong. The new site should not emit hreflang for docs unless docs get translations.
11. **English UI strings on the Hungarian front end** ("Updated on", "Share This Article :", "260 docs", modal "Search"). The brief says "defaults must read exactly like the current site". Assume the intent is Hungarian? **Confirm.**
12. **Legacy links in content**: 4 links to `/docs/kezikonyv/...` (301 today) and the home/module pages link to the renamed `/crm/` doc. The redirect list must cover them, or better, rewrite them during import.
13. **36 docs contain pasted Elementor markup** in plain content; harmless, but the new CSS must not depend on it. Optional cleanup during import.
14. Doc URL KB segment comes from the **doc's** KB term, category KB comes from **term meta**. Both relations must be imported.
15. The "Népszerű dokumentumok" list is **not** KB-scoped today (Tudásbázis home lists Kézikönyv docs). Building it KB-scoped is a visible change (fine, but intentional).

## 14. Proposed plan adjustments (for approval, not applied)

Status of each phase and the current order: `docs/ROADMAP.md`.

- **Decided 2026-11-30: own URL structure, no 1:1 parity with the old site.** URLs have three levels: **knowledge base → category → doc**, under a configurable base (default `/dokumentacio/`): `/dokumentacio/{kb}/`, `/dokumentacio/{kb}/{category}/`, `/dokumentacio/{kb}/{category}/{doc}/`. Old-site URLs are not reproduced by the routing layer; the separate BetterDocs import module (phase 11b) imports the BetterDocs export 1:1 and takes care of the old URLs (e.g. a 301 map old → new). The old-site rules below (flat category / full chain doc URLs, `non-knowledgebase`, `uncategorized`, the 439-URL parity run) are kept as reference for that module only. Open details (to confirm at the start of Phase 4): sub-categories use their own slug only (proposed) vs. the full chain; doc without category; category without KB inherits its parent's KB (proposed).

- **Phase 4:** flat category archive rules + hierarchical doc rules + `non-knowledgebase` (if decided) + `uncategorized`. Reproduce the 301 behaviour of WP for doc variants (partial chain, wrong KB, `/docs/` base). On the demo data the acceptance is **one URL per pattern**: every row of `wp fx-docs demo urls` (24 URLs incl. the old-slug redirect) and the variants in `docs/discovery-data/live-probe-samples.tsv` that the demo can reproduce. The full 439-URL parity run (`wp fx-docs parity`) happens after the BetterDocs import, against real content (decision 4 on the 29 pagination rows still open).
- **Decided 2026-11-29 (revised the same day): small demo database, not a copy of the live site.** New phase **"3b: Demo seed"** (before Phase 4): `wp fx-docs demo seed [--reset]` (+ `demo reset`, `demo urls`) creates **2 knowledge bases**, a **few categories** (incl. 3 levels of nesting) and **~10 doc templates** with placeholder content. Each template is a test case for later phases: short doc, long doc with many h2-h4 headings (TOC), doc in a 3rd-level category, doc in 2 categories (URL category rule), doc in a category without KB (`non-knowledgebase`), doc without category (`uncategorized`), doc with images + table, doc with a video embed, a draft, a doc whose slug equals a category slug. Icons, order and landing groups set on a few items. Idempotent; `--reset` removes only seeded objects (marked with `_fx_docs_demo` meta). The discovery snapshot (`docs/discovery-data/`) stays the reference for URL shapes only.
- **Design file:** deliver it **at the start of Phase 5** (template structure), so the markup is built for the mockups from the start; Phase 9 then only ports the CSS. Latest possible: start of Phase 9.
- **Decided 2026-11-29: BetterDocs import (new phase "11b", before the Phase 12 cutover; can be pulled earlier).** Real content comes in through a **BetterDocs export**: the user exports BetterDocs content and uploads the file(s) — a `.zip` bundle or the plain export file(s) — in a Flexium Docs admin screen (and `wp fx-docs import-betterdocs <file> [--dry-run]`). Requirements: accept the formats BetterDocs 4.9.x (+ Pro) exports (to be analysed at the start of the phase from the source: REST routes `betterdocs/v1/export-docs`, `import-docs`, `parse-xml`, `parse-csv`, files `includes/Admin/CSVExporter.php`, `includes/Admin/Importer/Parsers/CSV_Parser.php`, the XML parser, and a real export from the live site); idempotent re-import (match by slug / old id); dry-run report first; nothing written outside our keys except the shared objects themselves (`docs` posts, doc terms, attachments). Because Phase 3 already reads BetterDocs meta keys as fallback, imported terms and docs work without conversion; the importer additionally freezes `_fx_docs_url_category` from the old permalink. Same mapping scope as the former WXR plan: `doc_category_knowledge_base` → `_fx_docs_kb`, `doc_category_order` → `_fx_docs_order`, `doc_category_image-id` → `_fx_docs_icon_id` (remapped), `_docs_order` → per-category order (remapped), `kb_order`, URL category per doc (from the old permalink), `_wp_old_slug`, Redirection rules (docs area), optional views/search log. Output a mapping table old_id → new_id for later commands (landing group seed).
- **Former plan (superseded by the BetterDocs import above):** WXR import of docs + terms + attachments (icons), then a `wp fx-docs import-betterdocs` command mapping `doc_category_knowledge_base` → `_fx_docs_kb`, `doc_category_order` → `_fx_docs_order`, `doc_category_image-id` → `_fx_docs_icon_id` (remapped), `_docs_order` → per-category order (remapped), `kb_order`, URL category per doc (from the old permalink), `_wp_old_slug`, Redirection rules (docs area), optional views/search log. Dry-run first. Output a mapping table old_id → new_id for later commands (landing group seed).
- **Phase 2:** keep `BetterDocsGuard` (cheap safety net), drop the cutover/rollback-on-same-site assumptions from the acceptance text.
- **Phase 8:** compat layer likely unnecessary (0 shortcode usages). Decide after the server check.
- **Phase 10:** decide indexing of categories (risk 5) before implementing robots/sitemaps.
