# Development plan (next features)

Features the user chose on 2026-12-05 from the idea list after 1.4.0. D1, D2, D3 and D5 were built in 1.5.0 (details: `docs/ARCHITECTURE.md`); each one is worked on as its own step (build → report → wait for OK), like the phases. Smaller, unscheduled requests stay in `docs/BACKLOG.md`.

| # | Feature | Status |
|---|---|---|
| D1 | "No results" search report | done (1.5.0) |
| D2 | Synonym dictionary with export → AI extension → import | done (1.5.0) |
| D3 | Link and content health check ("mini SEO") | done (1.5.0); external link check not built (off by default in the plan) |
| D4 | Online icon set for category and tab icons | waiting for input (which icon set the site uses) |
| D5 | Own PDF export of a doc | done (1.5.0, mPDF); "category as PDF" not built |

---

## D1. "No results" search report

**Why:** the cheapest way to learn which docs are missing: what people search for and do not find.

- **Already there:** Docs → Statistics has a "Searches without results" report (`Search\Log::top( $days, true )`, daily rows in `{prefix}fx_docs_search_log`: normalized query, KB, searches, results; no IP or user id) with CSV export. D1 turns it into a work list.
- Per row: KB, count, first / last searched, trend; period filter (7 / 30 / 90 days); also "searched with results but no result opened" if the click is logged (add a click beacon if needed).
- Actions per row: "handled" (hidden until it shows up again), "add as synonym" (opens D2 with the query filled in), "create doc" (new doc draft with the query as title), "find similar docs" (search with typo tolerance).
- Group near-identical queries (accents, typos, word order) into one row.
- Optional: weekly e-mail digest of the top 10 no-result queries to the editors.

## D2. Synonym dictionary (export → AI → import)

**Why:** users search with their own words ("számla" vs "bizonylat", "termék" vs "cikk"); Hungarian ERP terms need a dictionary.

- **Model:** synonym groups per KB or global; each group is a list of equal terms (`számla, bizonylat, invoice`), optionally one-way (`cikk → termék`). Matching happens on the normalized index (accents folded), so the search expands the query with the group's terms.
- **Admin:** Docs → Search → Synonyms: list, add / edit / delete groups, test box ("what does this query expand to, which docs does it find").
- **Export for AI:** one click downloads a file with:
  - the current dictionary (CSV: `group_id, scope, direction, terms` with `|` between the terms, or JSON);
  - context the AI needs: the category names, the doc titles, the top no-result queries of D1;
  - a ready Hungarian prompt at the top ("bővítsd a szinonimaszótárt az ERP-szakszavakkal, ne változtasd a formátumot, a meglévő csoportokat ne töröld …").
- **Import:** upload the file the AI returned → dry-run diff (new groups, changed groups, removed terms, invalid rows, terms that would collide with another group) → apply selected changes. Repeatable; nothing is applied without the review step. Version history (last 5 imports) with restore.
- Also usable without AI: the same CSV can be edited in Excel.
- Tests: expansion on the index, import validation, round trip export → import = no change.

## D3. Link and content health check ("mini SEO")

**Why:** editors should see what to fix without crawling the site by hand.

- Docs → Health (editors too): a list of findings per doc with severity, a link to edit, "ignore" per finding; counts on the dashboard widget and in the docs list (column / filter "has issues").
- **Checks (no HTTP crawling of the live site; links are resolved by the router as in `wp fx-docs link-audit`):**
  - internal links to docs / categories that do not exist, redirect (old address, test base) or point to drafts;
  - images: missing file in the media library / uploads, images still on another host, missing `alt`;
  - external links: optional, slow check in the background with a polite rate (configurable, off by default);
  - headings: skipped levels (h2 → h4), empty headings, more than one H1 in the content;
  - SEO basics: missing description (Yoast or our own), title too long / duplicate titles, very short docs, docs without category, empty categories, categories without icon;
  - leftover BetterDocs shortcodes or `[link_from_postid]`.
- Runs on save (only that doc) and nightly for everything (WP-Cron, in batches); results stored in an own table.
- "Fix" helpers where safe: rewrite a redirecting internal link to the canonical address (one click, with preview).
- WP-CLI: `wp fx-docs health [--fix] [--format=csv]`.

## D4. Online icon set for category and tab icons

**Why:** pick icons instead of uploading images, consistent with the rest of flexium.hu. Replaces backlog #1 and #6.

- **Waiting for input:** which icon set the site already uses (e.g. Font Awesome, Lucide, Material Symbols, Elementor's icon library, a custom kit) and how it is loaded (CDN kit, theme, plugin). Decide whether we load the same source or ship the used icons as inline SVG (faster, no external request, GDPR-friendly).
- Icon picker (searchable grid with preview, Hungarian keywords) on the category screen and in the landing editor (tabs and categories); the uploaded image stays possible and wins when set.
- Stored as `_fx_docs_icon` = `set:name`; rendered as inline SVG in cards, hub rows, sidebar and print.
- Optional: suggest an icon per category from its name (keyword match), confirm in bulk.

## D5. Own PDF export of a doc

**Why:** the browser print is limited (browser headers, page breaks, no control over images and videos). A "Download PDF" button should give a designed document.

- **Button** next to "Print" on the doc page (component switch per KB); URL `/dokumentacio/{kb}/{cat}/{doc}/pdf/` or a REST endpoint; file name `{doc-slug}.pdf`.
- **Layout:** Flexium logo (setting: image from the media library, default the theme logo) and KB name in the header of every page, page numbers and the doc address in the footer; first page with the title, category path, updated date, reading time and an optional table of contents (from the TOC headings, with page numbers if the engine supports it).
- **Content:** the doc's own typography (headings, lists, tables, field lists, notes, code), images embedded at full quality and scaled to the page, figure captions; **videos** (YouTube / Vimeo embeds) become their thumbnail with a play mark, the title and the link (plus a QR code to open it on a phone); internal links point to the online docs; external links clickable.
- Optional: "Download category as PDF" (all docs of a category in order, one cover, one TOC).
- **Engine (decision needed):** the plugin uses no Composer runtime dependencies so far. Options:
  1. bundle a pure-PHP library (mPDF or Dompdf) in a `lib/` folder: works on any host, larger zip (~10–20 MB with fonts), limited CSS;
  2. a headless browser on the server: best quality, but usually not available on shared hosting;
  3. an external PDF service: easy, but sends content outside and costs money.
  Recommendation: option 1 with mPDF (good Hungarian font support, headers / footers, TOC), fonts limited to Inter + a mono font.
- **Caching:** the PDF is generated once per doc version (`post_modified`) and stored under `uploads/fx-docs-pdf/`; deleted when the doc changes.
- Images are read from the local uploads folder (same site), never downloaded from the old host.
- Tests: generation of the demo docs, Hungarian accents, a doc with tables, images and a video, file size, cache invalidation.
