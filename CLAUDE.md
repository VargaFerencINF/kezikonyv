# Flexium Docs: working notes for Claude

WordPress plugin replacing BetterDocs on flexium.hu: multiple independent knowledge bases (Kézikönyv, Tudásbázis), own URL structure, own templates, search and admin.

**URL structure (decided 2026-11-30):** three levels, knowledge base → category → doc: `/dokumentacio/{kb}/{category}/{doc}/` (base configurable). No 1:1 parity with the old site in the routing layer; old URLs are the job of the BetterDocs import module (phase 11b).

- **Start here: `docs/PROJECT-MEMORY.md`** (status, live site, decisions, history, pitfalls, test setup, open items). Update it at the end of larger work.
- Brief and phases: `docs/PROJECT-BRIEF.md`. Work **one phase at a time**, then stop and report (built, files, verification, open questions) and wait for "OK, next phase". If a phase shows a later plan is wrong, say so in the report instead of silently changing it.
- Source of truth for the old site: `docs/DISCOVERY.md` (+ `docs/discovery-data/`, `docs/url-inventory.csv`). Never guess old behaviour; if it is not there, ask.
- Structure, boot sequence, settings: `docs/ARCHITECTURE.md`. Every hook/helper: `docs/HOOKS.md` (keep complete, with an example per hook). Log every phase in `docs/CHANGELOG.md`.
- The user writes Hungarian: answer in Hungarian. Code, comments and docs in English.

## Decisions so far

- Phase order and status: `docs/ROADMAP.md`.
- Development runs on a **small demo database** (`wp fx-docs demo seed`: 2 KBs, 10 categories, 11 docs, 1 tag covering edge cases), **not** a copy of the live site. `wp fx-docs parity --demo` checks every demo URL over HTTP.
- Routing (Phase 4): sub-categories use their own slug; docs without category use `egyeb`; categories without KB inherit the parent's KB (default KB last). Details: `docs/ARCHITECTURE.md` › Routing.
- Search (Phase 7): substring (`LIKE`) matching on a normalized index table, not FULLTEXT (Hungarian compounds); results page `/dokumentacio/{kb}/?fx_docs_s=`. Details: `docs/ARCHITECTURE.md` › Search.
- SEO (Phase 10): category / tag indexing are settings (`index_categories` on, `index_tags` off); with Yoast / Rank Math active they own the head output, we only feed their filters. Gutenberg blocks (search, category grid, switchable) since phase 11.
- Admin (Phase 11): Docs → Settings (admins), Docs → Order and Docs → Statistics (editors too); view counter via beacon (`{prefix}fx_docs_views`). Admin JS also vanilla, no build.
- Real content comes in through a **BetterDocs export import** (Phase 11b, done: `wp fx-docs import-betterdocs` / Docs → Import, `.xml` or `.zip` + docs index CSV for dates, dry run, repeatable with conflict detection via `_fx_docs_import_*`). The final import runs later with a fresh export. The real export is personal data: keep it out of the repo; tests use `tests/fixtures/`. Details: `docs/ARCHITECTURE.md` › BetterDocs import. Keep the data model compatible with BetterDocs exports.
- Cutover (Phase 12, done): runbook `docs/CUTOVER.md` (dry-run on a beta copy), `wp fx-docs preflight` / `link-audit`, QA results and before/after numbers in `docs/QA-REPORT.md`. Keep query counts flat: lists of docs go through `View::docs()` / `View::prime()` (smoke `performance`).
- **Parallel mode (Phase 13, decided 2026-12-05):** the plugin is installed on the **live site next to BetterDocs**. Own post type and taxonomies (`fx_doc`, `fx_doc_category`, `fx_doc_tag`, `fx_knowledge_base`; always use `PostTypes::POST_TYPE` / `Taxonomies::*`, never the BetterDocs names). While BetterDocs is active the docs run under `/dokumentacio-teszt/` (setting `parallel_base`), noindex, out of the sitemaps; the switch (`parallel_mode`) is turned off after BetterDocs is removed and the docs take over `/dokumentacio/`. The user runs the import of the BetterDocs export in parallel mode; images stay on the same site (no copying). Nothing may ever read or write BetterDocs objects: importer lookups are restricted to our types (smoke `import`, `parallel_betterdocs`). Backlog: `docs/BACKLOG.md`.
- 1.3.0 (fixes after the first live import): KB home hides categories without a tab while tabs exist (sidebar keeps them), tab chips switch sections; full-width header cover (`header_cover`) and `content_width`; sidebar categories open in place (`sidebar-expand.js`); docs titles replace "{term} Archives" of Yoast / Rank Math. **Updates:** `Update\GitHubUpdater` (WordPress's updater fed with the latest GitHub release zip, setting `update_check`), so every release needs the `flexium-docs-{version}.zip` asset (the release workflow builds it). **Import modes:** `merge` (default: only adds, keeps the structure built here) and `sync`.
- 1.4.0: per-KB home design `layout` (`manual` = Kézikönyv, `hub` = Tudásbázis, `templates/kb-hub.php`), chosen on Docs → Landing page; clean centered hero search; wider doc column from 1600 px; branded print CSS.
- Development plan `docs/DEVELOPMENT-PLAN.md`: D1 (Docs → Search: no-result work list), D2 (synonyms, `Search\Synonyms`, AI export / import), D3 (Docs → Check, `Health\*`) and D5 (PDF export, `Pdf\Exporter`) done in 1.5.0; D4 (online icon set) waits for which set the site uses. The PDF export bundles mPDF in `lib/vendor` (the only runtime Composer packages; update with `tools/prune-pdf-lib.sh`) and fonts in `assets/fonts/pdf`. In test copies never let the PDF export download images of flexium.hu (`fx_docs_pdf_remote_images`).
- 1.6.0: D4 icon set = **Lucide** (what the site pages in `designs/wp ready/` use), bundled in `lib/icons/` (`Front\IconLibrary`, values `lucide:name`, rebuild with `tools/build-icons.py`); picker `assets/js/admin-icon-picker.js` on the category screens and the landing editor; category meta `_fx_docs_icon` wins over the image. Two more KB home designs: `explorer` (manual type, side navigation) and `bento` (knowledge-base type, tiles), CSS in `assets/css/fx-docs-layouts.css`; `designs/wp ready/` is the style reference of the site.
- 1.8.0: more icons: own set `flexium:` (Lucide-style icons for Ft, invoices, stock, cash desk, ledger; sources `tools/icons/flexium/*.svg`) and Tabler Icons outline (`tabler:`, MIT) next to Lucide; picker data `assets/icons/icons.json` with an English -> Hungarian vocabulary (`tools/icons/hu-vocabulary.json`). Rebuild: `python3 tools/build-icons.py lucide/ tabler/`. Details: `docs/ARCHITECTURE.md` › More icon sets.
- 1.8.5: the global `/sitemap.xml` of flexium.hu is **Google XML Sitemaps** (keep it): `Compat\GoogleXmlSitemaps` adds the docs, categories and knowledge bases there in live mode (none in parallel mode), without settings to tick. Details: `docs/ARCHITECTURE.md` › Sitemaps.
- **Live since 2026-12-13** (BetterDocs off, parallel mode off, docs under `/dokumentacio/`). 1.8.6: import no longer rewrites links to the test base again (base regex needs a boundary); Docs → Check "fix all"; fixed docs are purged from the page cache (`fx_docs_doc_fixed`). 1.8.7: the zoom lightbox creates its `<img>` in `single.js` (W3TC lazy load hijacked an `<img>` in the HTML): never leave an `<img>` placeholder in templates that JS fills later.
- `extras/` holds separate helper plugins that are not part of the release zip (export-ignore, own phpcs run): `extras/flexium-elementor-audit/` (read-only report of Elementor dependencies before switching Elementor off).
- 1.7.0: the live site uses **W3 Total Cache**: docs pages must stay cacheable (never print a nonce or per-visitor output into the page; public scripts get the nonce from `GET /token`), `Compat\PageCache` purges all docs URLs after changes. Public routes are rate limited per IP and site-wide (`Support\Visitor`); the PDF engine must never fetch URLs itself (`Pdf\Exporter::cache_remote()`). Security notes: `docs/ARCHITECTURE.md` › Page cache and hardening.
- Landing page editor (Phase 14): Docs → Landing page (`Admin\LandingEditor`, `Rest\LandingController`, `assets/js/admin-landing.js`) is the one place for tabs (landing groups), their categories and the header image; editors may use it. The KB edit screen only links there.
- Design: `designs/` (Claude Design mockups: landing, category, doc). Their CSS/JS live in `assets/` unchanged except the colour token pass (`tools/design-tokens.py`, pixel-identical); templates in `templates/` (theme override `{theme}/flexium-docs/`). Design QA and new mockup versions: `docs/DESIGN-QA.md`.
- Live site flexium.hu is fragile (503 at ~1 req/s): no crawling it from here; test on local copies. The plugin itself will run there (parallel mode).

## Key facts from discovery (details in DISCOVERY.md; old-site reference for the import module)

- Category archive URLs are **flat**: `/dokumentacio/{kb}/{category-slug}/` at any depth. Doc URLs carry the **full category chain**: `/dokumentacio/{kb}/{parent}/{child}/{doc}/`.
- URL category of a doc = first of its categories **by name ASC, then term_id** (no primary category). Freeze it per doc (`_fx_docs_url_category`).
- KB segment of a doc comes from the doc's own `knowledge_base` term. Categories without KB live under `/dokumentacio/non-knowledgebase/`.
- Data model (Phase 3): `src/Content/Meta.php` writes only `_fx_docs_*` keys and reads BetterDocs keys as fallback; tree/relations in `Content\CategoryTree` / `Content\Relations`.
- BetterDocs meta: `doc_category_knowledge_base` (array of KB slugs, may contain `''`), `doc_category_order`, `doc_category_image-id`, `_docs_order` (comma-separated post ids), `kb_order`.

## Conventions (brief §4)

- Slug `flexium-docs`, namespace `Flexium\Docs` (PSR-4 in `src/`, own autoloader, Composer only for dev tools), function/option/hook prefix `fx_docs_`, meta keys `_fx_docs_*`, constants `FX_DOCS_*`, text domain `flexium-docs`, REST namespace `flexium-docs/v1`.
- PHP **8.1+** (no 8.2+ features), WordPress 6.4+. `flexium-docs.php` and `uninstall.php` must stay parseable on old PHP.
- WordPress Coding Standards (long array syntax, tabs, Yoda conditions). Sanitize input, escape output, nonces on state changes, capability checks, `permission_callback` on every REST route.
- Never read, modify or delete BetterDocs data (`docs` posts, `doc_category` / `doc_tag` / `knowledge_base` terms, their meta). Write only our own objects and `fx_docs_*` / `_fx_docs_*` / `{prefix}fx_docs_*`.
- Services implement `Contracts\Service`; constructors add no hooks and run no queries.
- Vanilla JS (ES2019+), no jQuery, no build step, `defer`, respect `prefers-reduced-motion`; assets only when `fx_docs_is_docs_context()` or a docs shortcode is on the page (`Loader::enqueue_embed()`).
- Markup: the templates print the **Claude Design mockups' class names** (`fxd-*`, `fxc-*`, `fxa-*`, `betterdocs-*`) so `designs/*.html` CSS applies 1:1 (decided in Phase 5, replaces the planned `fx-docs__*` BEM). Plugin-own CSS goes into the marked additions block of `assets/css/fx-docs.css`; new JS hooks use `data-fx-docs-*`.
- English UI source strings, shipped `hu_HU` translation; front-end defaults must read like the current Hungarian site.
- Cache trees in transients/object cache; invalidate on `save_post_docs`, term edits and reordering.

## Commands

```bash
composer install                       # dev tools only
vendor/bin/phpcs                       # must be clean
WP_PATH=/path/to/test-wp tests/smoke.sh   # WP-CLI smoke test (local test sites only)
wp fx-docs demo seed && wp fx-docs parity --demo   # demo data + HTTP URL checks
git archive --format=zip --prefix=flexium-docs/ -o flexium-docs.zip HEAD   # release zip
```

GitHub release: bump the version (plugin header + `FX_DOCS_VERSION`), write `docs/releases/v{version}.md` (Hungarian release text), push; the user starts Actions → Release → Run workflow (`.github/workflows/release.yml` creates the tag, the zip and the release). Cloud sessions cannot push tags or create / edit / delete releases (GitHub 403, a session-type limit that cannot be switched on): the user runs the workflows. Old releases: Actions → Cleanup releases (keep the newest N).

**Always** end every report of a new version with the direct link to start the release, and the branch to choose: https://github.com/VargaFerencINF/kezikonyv/actions/workflows/release.yml ("Run workflow" on the development branch).
