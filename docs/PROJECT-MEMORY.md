# Project memory

Long-term memory of the Flexium Docs project for the next sessions: where the project stands, what the live site looks like, what was decided and why, how to work, and what is open. `CLAUDE.md` holds the binding rules and conventions; this file holds the context behind them. Update it at the end of every larger piece of work (newest facts win; keep it true rather than long).

Last update: 2026-12-25, version 1.8.9.

## 1. Status in one paragraph

Flexium Docs replaced BetterDocs on flexium.hu. The plugin ran first in parallel (test) mode under `/dokumentacio-teszt/`; the final BetterDocs export was imported (after "Start over"), the two knowledge bases (Kézikönyv, Tudásbázis) were arranged on Docs → Landing page, BetterDocs was switched off and parallel mode unticked, so the docs now live under **`/dokumentacio/{kb}/{category}/{doc}/`** and are in the main menu (TUDÁSBÁZIS, KÉZIKÖNYV). Released up to **1.8.9** (release notes `docs/releases/`). After the go-live the work moved to clean-up: link fixes (1.8.6), image zoom with W3TC lazy load (1.8.7), and helping the user phase out **Elementor** from the rest of the site (contact page, Elementor audit plugin in `extras/`).

## 2. Repository and release workflow

- Repo `VargaFerencINF/kezikonyv`, **default and working branch `claude/gallant-albattani-adwuew`** (it is the default branch; there is also an old `claude/pensive-shannon-5pv149`). Commit and push only there. No PRs unless asked.
- Release: bump the version in the plugin header **and** `FX_DOCS_VERSION` (`flexium-docs.php`), the `Project-Id-Version` of `languages/flexium-docs-hu_HU.po` (then rebuild the `.mo`), add a `docs/CHANGELOG.md` entry (English) and **`docs/releases/v{version}.md` (Hungarian, user-facing)**, add a row to `docs/ROADMAP.md`, push. The user starts **Actions → Release → Run workflow** on `claude/gallant-albattani-adwuew` (`.github/workflows/release.yml` makes the tag, the `flexium-docs-{version}.zip` via `git archive` and the release). Every report of a new version ends with the link https://github.com/VargaFerencINF/kezikonyv/actions/workflows/release.yml and the branch name.
- **Cloud sessions cannot create, edit or delete GitHub releases or push tags (HTTP 403 "not permitted for this session type")**. This is a restriction of the session type, not of the repo or the account; it cannot be switched on. Workarounds: the Actions workflows (they run with the repo token), the GitHub web UI, or a local Claude Code session with the user's own `gh`.
- Old releases: `.github/workflows/cleanup-releases.yml` (Actions → Cleanup releases → keep the newest N, optionally delete their tags). On 2026-12-14 the user wanted every release before 1.8.4 removed: run it with keep = 4 (if not done yet, releases v1.8.3 … v1.2.1 still exist).
- The plugin updates itself from the latest GitHub release (`Update\GitHubUpdater`, setting `update_check`), so every release must carry the zip asset.
- `git archive` / release zip leaves out dev files via `.gitattributes` export-ignore (`tests`, `tools`, `docs/*` except the user docs, `designs`, `extras`, …). New dev-only folders need an export-ignore line.

## 3. The live site (flexium.hu)

- WordPress 7.1.x, PHP 8.1, theme **`tanda`** with child **`tanda-flexium`** (Bootstrap 4, Font Awesome, own classes like `contact-area`, `site-heading`, `breadcrumb-area`, `blog-area`). Classic Editor plugin is active (Text tab vs Visual tab matters, see §8).
- Plugins that matter for us:
  - **W3 Total Cache**: page cache, minify, **lazy load of images** (rewrites `<img>` to `class="lazy"` + `data-src` + placeholder; caused the 1.8.7 bug). Docs pages must stay cacheable: no nonce or per-visitor output in the HTML (scripts get the nonce from `GET /token`). After content changes the user purges (Performance → Purge All Caches / Purge Current Page); our `Compat\PageCache` purges docs URLs automatically after saves, order / landing changes, base change, and (1.8.6) after link fixes of a doc.
  - **Asset CleanUp Pro**: unloads plugins per page. **Contact Form 7, Flamingo and "Multilingual Contact Form 7 with Polylang" are unloaded site-wide** with exceptions only on the contact pages; a CF7 shortcode on any other page prints as raw text with curly quotes until the page is added to the exceptions (Asset CleanUp → Plugins Manager).
  - **Yoast SEO** (head output, noindex per doc; 90 docs are noindexed), **Google XML Sitemaps 4.1.26** makes the global `/sitemap.xml` (keep it; `Compat\GoogleXmlSitemaps` adds docs, categories and KBs in live mode), **Polylang** (HU + EN; docs are Hungarian only, `fx_doc` not translatable), Contact Form 7 (+ Flamingo, + Multilingual CF7 with Polylang: form strings as `{contact_name}` keys translated per language), Google Site Kit (GTM `GTM-K4VX4SX2`), Independent Analytics, Ally (accessibility widget), Simple Lightbox (blog), **Elementor 4.4.x + Elementor Pro** (being phased out), the user's own **"flexium core"** plugin (Elementor widgets of the theme, e.g. `flexium-contact`, `flexium-quickcontact`, heroes, about, price; plus a meta box), Really Simple SSL.
  - BetterDocs: switched off after the cutover. Never read or write its data (rule in `CLAUDE.md`).
- **Fragile server**: ~1 request/second gives 503. Never crawl or fetch flexium.hu from a session; test on local copies.
- Contact data used on the site: TTC-Soft Kft., 1121 Budapest, Kakukk út 7; info@flexium.hu; +36/30 210-2385; LinkedIn `linkedin.com/company/ttc-soft-kft-`, Facebook `facebook.com/flexium.erp`, YouTube `@FlexiumERP`, X `x.com/flexium`. Brand colours (site pages in `designs/wp ready/`): `#662D91` (primary purple), `#4e2270`, `#471D62`, `#3B1857`, accent pink `#F163A3`.
- The user's address for form tests: weblap@flexium.hu (private; never send it to outside services).

## 4. Plugin architecture (short; details in `docs/ARCHITECTURE.md`)

- `flexium-docs.php` (parseable on old PHP) → `src/Plugin.php` service container; services implement `Contracts\Service` (constructor: no hooks, no queries). PSR-4 `Flexium\Docs\` in `src/`.
- Own types: `fx_doc`, `fx_doc_category`, `fx_doc_tag`, `fx_knowledge_base` (`PostTypes::POST_TYPE`, `Taxonomies::*`). Meta `_fx_docs_*`, options `fx_docs_*`, tables `{prefix}fx_docs_*` (views, feedback, search index / log).
- Routing `Routing\Router` + `Routing\Urls`: `/dokumentacio/{kb}/{category}/{doc}/`, flat category archives, `egyeb` for docs without category, old addresses (BetterDocs paths, `/docs/`, `?p=`, `/dokumentacio-teszt/`) redirect. When the base changes (parallel mode off) `Router::rewrite_content_links()` moves links in the docs content to the new base and fires `fx_docs_base_changed`.
- Front: templates in `templates/` with the Claude Design mockup class names (`fxd-*`, `fxc-*`, `fxa-*`); theme override `{theme}/flexium-docs/`. KB home designs per KB: `manual`, `hub`, `explorer`, `bento`. JS vanilla, no build (`assets/js/single.js` = doc page: fields, zoom lightbox, videos, tables, anchors).
- Admin: Docs → Settings, Order, Statistics, Landing page (tabs, categories, header image), Import (merge / sync, Start over), Search (no-result list, synonyms), Check (`Health\Checker`: links, images, headings, SEO basics; per-doc fix and since 1.8.6 "fix all"), PDF export, icon picker (Lucide, Tabler, own `flexium:` set).
- WP-CLI `wp fx-docs …`: status, demo seed/reset, parity, import-betterdocs, import-redirects, preflight, link-audit, health [--fix], reset-content, …
- Hooks list: `docs/HOOKS.md` (keep complete, one example per hook).

## 5. Decisions and why (most important)

- Own URL structure instead of BetterDocs parity; old URLs are answered by the router fallback (no redirect table).
- Search: LIKE on a normalized index, not FULLTEXT (Hungarian compounds).
- Parallel mode on the live site (instead of a separate staging site), own type names so both plugins can coexist; switch-over by unticking `parallel_mode` after BetterDocs is off.
- Import: merge mode (default) keeps everything arranged here, only adds; repeatable, change detection by hash (`_fx_docs_import_*`); drafts are not in the BetterDocs export (its exporter hard-codes `publish`); drafts can come via WordPress Tools → Export of the docs type, imported in merge mode.
- Page cache friendliness and rate limits (1.7.0) because of W3TC and the weak server.
- Sitemaps through Google XML Sitemaps, not Yoast's (the site uses GXS).
- Icons: Lucide (what the site pages use) + Tabler + own Flexium set, picker with Hungarian search.

## 6. History after the go-live (2026-12-13 … 14)

- 1.8.5: Google XML Sitemaps integration.
- **1.8.6**: root cause of many "Link to an old or test address" findings: `Importer::rewrite_links()` matched the `/dokumentacio` prefix of `/dokumentacio-teszt`, so a **repeated import in parallel mode** turned already rewritten links into `/dokumentacio-teszt/-teszt/…`, which the base switch made `/dokumentacio/-teszt/…` (still redirected to the right doc). Fixed (base must end), plus Docs → Check "Fix links and image addresses in N docs" and page cache purge of fixed docs (`fx_docs_doc_fixed`). The user still has to press the fix-all button once on the live site (if not done).
- **1.8.7**: first image zoom showed only the alt text: W3TC lazy load hijacked the empty `<img src="data:,">` of the lightbox dialog. The dialog has no `<img>` in the HTML now; `single.js` creates it.
- **1.8.8**: Docs → All docs lists the docs kept out of search engines (view, column, row / bulk actions); the switch is the Yoast per-post noindex meta (`Admin\IndexStatus`), so the editor's Yoast box, the docs list, the head and both sitemaps agree. Use case: short or unfinished docs are kept out until a colleague finishes them, then let in from the list.
- **1.8.9**: fixes of a five-agent code review (routing/SEO, import/admin, front end, security, lifecycle/cache). Key points to remember: tree flush and page cache purge only for **published** doc changes (drafts / autosaves / auto-drafts skip it); upgrades purge once (`fx_docs_purge_pending`); rate limits use **fixed 10-minute windows** (window number in the transient key); the results page goes through `Search\Frontend::page_search()`; paths are compared decoded (`Router::same_path()`); print loads W3TC lazy images first; `fx_docs_live_since` stops a re-activated BetterDocs from forcing parallel mode. Not fixed (low impact, ask before doing): tombstones for deleted docs on re-import, KB-scoped synonyms after Start over, Yoast indexable permalinks after the base switch (user to check one canonical), `fx_docs_path` set from the query string, case / accent URL variants answered with 200, `url_to_postid()` / oEmbed for docs, old term slugs / bases after renames, Hungarian compound spelling variants in search.
- Settings answered on 2026-12-15: "Index category pages" off = noindex + out of every sitemap incl. Google XML Sitemaps (cache purge on save, fallback cron ~90 s).
- Elementor audit plugin (below) and contact page rebuild (below).

## 7. Side work outside the plugin (site clean-up)

- **flexium core** (the user's theme plugin, not in this repo): it stopped loading when BetterDocs was deactivated (`did_action('betterdocs_loaded')` guard). Patched to 1.3.2 (guard removed) and sent as zip; the user replaced the PHP via WinSCP. Its Elementor widgets still need Elementor.
- **Contact page without Elementor**: a self-contained "Custom HTML" block (inline `<style>` + markup, classes `fxct-*`, inline SVG icons, small `<script>` that writes the Hungarian / English placeholders and button text) around a **new CF7 form `1ccd976` "Contact form_NEW_withoutelementor"** (duplicate of the old `27738`, field names `fx-name`, `fx-tel`, `fx-email`, `fx-subject`, `fx-message`, ids `fxct*`, classes `fxct-input` / `fxct-submit`, mail tags changed accordingly; recipient weblap@flexium.hu suggested). Generator and final blocks are kept in `extras/contact-block/` (`build.py`, `kapcsolat-blokk-HU.txt`, `kapcsolat-blokk-EN.txt`). Paste in the **Text** tab (Visual tab strips SVG/script/empty `<i>`); CF7 must be allowed on that page in Asset CleanUp. Mail (2) auto-reply body still contained `{contact_message_*}` keys: a bilingual plain text was suggested.
- **Hírek (blog) page** does not depend on Elementor (theme template). It has a leaking `<strong>` from a cut excerpt (post 37903): fix with a manual excerpt.
- **`extras/flexium-elementor-audit/`** (separate helper plugin, 1.0.0, not in the release zip): Tools → Elementor-függőség → read-only report of what breaks without Elementor (builder pages and their widgets / forms / CF7 inside Elementor / empty content / front or blog page, Elementor page templates, Theme Builder parts and popups with conditions, Pro Custom Code snippets, `[elementor-template]` shortcodes, sidebar widgets, active plugins and theme that build on Elementor), with a plain-text copy. Zip: `cd extras && zip -r ../flexium-elementor-audit.zip flexium-elementor-audit`. Waiting for the user's report from the live site to plan the Elementor removal page by page.

## 8. Lessons learned / pitfalls

- Classic Editor: HTML with `<style>`, `<script>`, `<svg>` or empty `<i class="fa…">` must be pasted in the Text tab and saved without switching to Visual; keep blocks on one line to dodge `wpautop`.
- W3TC lazy load touches every `<img>` in the page HTML, including hidden templates: create such images in JS.
- Asset CleanUp unloads plugins per page: a shortcode that "does not work" on a new page is usually an unload rule.
- Regex on URL bases needs a boundary (`/dokumentacio` vs `/dokumentacio-teszt`).
- Content rewrites done with `$wpdb->update` (to keep the modified date) skip `save_post`: purge caches and re-run checks explicitly.
- The local test site URL is `http://localhost:8890` (not 127.0.0.1): HTTP smoke checks with the wrong host fail on canonical / sitemap checks.
- WP-CLI runs as root in the container: always `--allow-root`.
- Elementor stores a plain HTML fallback in `post_content`; switching Elementor off shows that unstyled fallback (or nothing).

## 9. How to test (sessions start with an empty scratchpad)

- `composer install` (dev tools), `vendor/bin/phpcs` must be clean (the `extras/` plugin is checked separately with its own text domain).
- Local WordPress for the smoke test: WordPress + the SQLite Database Integration drop-in (`wp-content/db.php`) works without MySQL; serve it with `php -S 127.0.0.1:8890 -t site router.php` where `router.php` serves real files and sends the rest to `index.php`; site URL `http://localhost:8890`; symlink the repo into `wp-content/plugins/flexium-docs`; `wp fx-docs demo seed`.
- `FX_DOCS_SMOKE_URL=http://localhost:8890 WP_PATH=/path/to/site tests/smoke.sh` → **499 checks** at 1.8.9, all must pass.
- Browser checks: Playwright + Chromium are preinstalled (`require('playwright')`); for W3TC-like behaviour inject a fake lazy loader via `page.route`.
- A copy of the live site (with the real BetterDocs export) was used for import / cutover rehearsals; the export is personal data: never commit it.

## 10. Open items / next steps

1. User: run Cleanup releases with keep = 4 (delete releases before 1.8.4) if not done.
2. User: release 1.8.9 (contains 1.8.7 and 1.8.8); on the live site: update (purges the docs pages by itself), Docs → Check → "Fix links … in N docs", check image zoom and printing; check one doc canonical for `-teszt`.
3. Elementor phase-out: get the Elementor audit report from the live site, then replace page by page (contact page first: new CF7 form + HTML block; then the pages using flexium core widgets), finally deactivate Elementor, Elementor Pro and flexium core.
4. Contact form: Mail (2) body text, recipient, test send on HU and EN pages; Asset CleanUp exception for the page.
5. Blog: manual excerpt for post 37903 (bold leak).
6. Backlog (`docs/BACKLOG.md`): uninstall option to delete content, Polylang check, heading clean-up of 90 docs, migration tool for ≤ 1.0.0 (probably not needed).
7. Possible improvements discussed: none pending in the plugin beyond the backlog.
