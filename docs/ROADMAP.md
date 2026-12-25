# Roadmap

Phase plan from `docs/PROJECT-BRIEF.md`, with the changes decided since (reasons in `docs/DISCOVERY.md` §14). One phase at a time; each ends with a report and waits for approval.

| # | Phase | Status | Changes vs. the brief |
|---|---|---|---|
| 1 | Discovery (read-only) | done (public data) | Server-side part (`tools/discovery/server-discovery.sh`) optional; needed before the BetterDocs import at the latest. |
| 2 | Scaffold + BetterDocs guard | done | Guard kept as a safety net; the new site never runs BetterDocs. |
| 3 | Data model | done | Writes only `_fx_docs_*`, reads BetterDocs keys as fallback (import-ready). |
| 3b | Demo seed | done | New. Small demo: 2 KBs, a few categories (3 levels), ~10 doc templates covering the edge cases. Not a copy of the live site. |
| 4 | Routing | done | Own structure: `/dokumentacio/{kb}/{category}/{doc}/` (decided 2026-11-30). No old-site parity here; the demo's expected URLs are rewritten to the new structure. |
| 5 | Template system and page structure | done | **Design file (Claude Design mockups) arrives at the start of this phase.** |
| 6 | Single doc components | done | Both feedback forms (vote + help e-mail form), each switchable. The mockup's "popular docs" box shows related docs until Phase 11 brings view counts. |
| 7 | Search | done | LIKE (substring) matching instead of FULLTEXT, because of Hungarian compounds; results page `/dokumentacio/{kb}/?fx_docs_s=`. |
| 8 | Shortcodes, blocks, BetterDocs compatibility | done (blocks open) | Native shortcodes + BetterDocs aliases (safety net, switchable). Gutenberg blocks: waiting for a decision. |
| 9 | Design integration | done | The mockups' CSS/JS are in; phase 9 = side-by-side comparison and fixes, new mockup versions. |
| 10 | SEO and structured data | done | Category / tag indexing are settings (decided 2026-12-02: switchable; default categories indexed, tags not). |
| 11 | Admin experience and analytics | done | Settings, ordering (incl. landing groups), URL category box, view counter + statistics, 2 Gutenberg blocks (switchable). |
| 11b | BetterDocs import | done | Docs → Import + `wp fx-docs import-betterdocs` (`.xml` / `.zip`, dry run, repeatable with conflict detection). No redirect table: the router fallback answers every old address (410 / 410 checked); `wp fx-docs import-redirects` builds the checks. The export has no media, dates, reactions: dates from a docs index CSV, images stay on / are pointed to the copied uploads. |
| 12 | Cutover runbook and QA | done | Cutover = launching the new site; rollback = pointing the domain back. Runbook dry-run on a beta copy with the real export; `wp fx-docs preflight` and `link-audit`; QA checklist and before / after numbers in `docs/QA-REPORT.md`. Fixed on the way: old-address gaps (`/docs/…`, `?p=`, pagination, feeds) and query counts that grew with the KB size. Next: the launch itself (final export, `docs/CUTOVER.md`). |
| 13 | Parallel mode on the live site | done | New (2026-12-05): install on the live site next to BetterDocs. Own post type and taxonomies (`fx_doc`, …); while BetterDocs is active the docs run under `/dokumentacio-teszt/`, noindex; the user imports the BetterDocs export there; after BetterDocs is removed the switch is turned off and the docs take over `/dokumentacio/`. Icons and KB header images taken over (same media library). Runbook rewritten for this (`docs/CUTOVER.md`). Requests not done: `docs/BACKLOG.md`. |
| 14 | Landing page editor | done | New (2026-12-05): Docs → Landing page, per KB: tabs (add, rename, icon, order, delete), categories created straight into a tab and moved between tabs by drag & drop or buttons, header image; one save. Tab bar of the home page stays responsive with many / long tabs (scrolls inside its pill, faded edge + arrow). |
| 1.3.0 | Fixes after the first live import | done | fixek.docx: home page tabs without the automatic "Categories" tab and real tab switching, lower hero, full-width header cover, content width, sidebar opens categories in place, titles without "Archives". New: updates from GitHub releases in the WordPress updater; import mode "merge" (default) that only extends and keeps the structure built here. |
| 1.4.0 | Fixes 2, knowledge base design | done | fixek2.docx: wider doc column on 16:9, nicer sidebar and rail, branded print / PDF, clean centered search on the KB home without card, fade and glass. New per-KB design `hub` (Tudásbázis: category rows + popular docs) next to `manual` (Kézikönyv), chosen on the landing page editor. |
| 1.5.0 | Development plan D1, D2, D3, D5 | done | No-result search work list, synonym dictionary with AI export / import, link and content check, own PDF export (mPDF). D4 (online icon set) waits for the icon set. |
| 1.6.0 | D4 icon set, two new home designs | done | The Lucide icon set of the website (read from the uploaded site pages) with an icon picker for categories and tabs; KB home designs "manual with side navigation" and "knowledge base with tiles" in the style of the site pages. |
| 1.7.0 | Page cache and hardening | done | Docs pages fully cacheable by W3 Total Cache (no nonce in the HTML, token route), purge of all docs URLs after changes; per-IP and site-wide rate limits, safe PDF image download, path and updater checks. |
| 1.8.0 | More icons | done | Own icon set "Flexium" (63 icons for Forint, invoices, stock, cash desk, ledger) in the style of Lucide, Tabler Icons bundled next to Lucide, Hungarian search for all 5789 icons. |
| 1.8.1 | Editor walkthrough | done | Whole plugin tried with the editor role; fixed "Preview changes" of published docs, new check for a category of another knowledge base, "doc" in the notices, order screen feedback at the list ends. |
| 1.8.2 | Bulletproof test round | done | Fresh install from the zip, update on the live copy with full data comparison, all real PDFs, browser checks on real pages, roles, XSS and malformed requests, uninstall / reinstall. Fixed: uninstall kept content but dropped its structure, `&` in names, relative images (new check with fix), preflight false alarm. |
| 1.8.3 | Repeated import on real data | done | Merge import of a changed export checked on the live copy (structure built here kept, news added, edited docs protected); fixed the change detection that marked every doc as changed when the docs index was used only once. |
| 1.8.4 | Start over | done | Docs → Import "Start over" and `wp fx-docs reset-content`: removes all docs content of the plugin (BetterDocs untouched) for a clean final import. |
| 1.8.5 | Google XML Sitemaps | done | The docs, categories and knowledge bases go into the global /sitemap.xml of flexium.hu (Google XML Sitemaps) after the switch, as BetterDocs now; nothing in test mode. |
| go-live | Switch to /dokumentacio/ | done | 2026-12-13: final import, BetterDocs off, parallel mode off, menu items; W3TC purge. |
| 1.8.6 | Link fixes after the go-live | done | Repeated import in parallel mode no longer breaks links to the test base; Docs → Check fixes all docs at once; fixed docs purged from the page cache. |
| 1.8.7 | Image zoom with W3TC lazy load | done | Lightbox image created by JS so W3TC lazy load cannot hijack it on the first open. |
| 1.8.8 | Docs kept out of search engines | done | Docs list view, column, row and bulk actions to keep docs out of search engines or let them in (Yoast noindex setting), cache purge after. |
| 1.8.9 | Review fixes | done | Five code reviews: page cache purges only for published changes and after upgrades, fixed-window rate limits, rate limited results page, encoded-slug redirect loop, print with lazy images, order keeps drafts, import and PDF hardening. |

## Open decisions

Decided for Phase 4 (2026-11-30): sub-categories use their own slug only; docs without category use the `egyeb` segment; categories without KB inherit the parent's KB (default KB as last resort).

Later:
1. ~~Category archives indexable or `noindex`~~: decided 2026-12-02, a setting (default indexable).
2. Front-end strings in Hungarian (recommended; the old site showed some in English) (phase 5/6).

No longer relevant with the own URL structure (import module decides): `non-knowledgebase` URLs, the old KB pagination pages.
