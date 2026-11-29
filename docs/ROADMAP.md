# Roadmap

Phase plan from `docs/PROJECT-BRIEF.md`, with the changes decided since (reasons in `docs/DISCOVERY.md` §14). One phase at a time; each ends with a report and waits for approval.

| # | Phase | Status | Changes vs. the brief |
|---|---|---|---|
| 1 | Discovery (read-only) | done (public data) | Server-side part (`tools/discovery/server-discovery.sh`) optional; needed before the BetterDocs import at the latest. |
| 2 | Scaffold + BetterDocs guard | done | Guard kept as a safety net; the new site never runs BetterDocs. |
| 3 | Data model | done | Writes only `_fx_docs_*`, reads BetterDocs keys as fallback (import-ready). |
| **3b** | **Demo seed** | **next, not started** | New. Small demo: 2 KBs, a few categories (3 levels), ~10 doc templates covering the edge cases. Not a copy of the live site. |
| 4 | Routing and URL parity | planned | Acceptance on demo data = one URL per pattern; the full 439-URL parity run moves after phase 11b. |
| 5 | Template system and page structure | planned | **Design file (Claude Design mockups) arrives at the start of this phase.** |
| 6 | Single doc components | planned | |
| 7 | Search | planned | |
| 8 | Shortcodes, blocks, BetterDocs compatibility | planned | Compat layer probably unnecessary (0 BetterDocs shortcodes in content). |
| 9 | Design integration | planned | Only ports the CSS if the design came at phase 5. |
| 10 | SEO and structured data | planned | Decide category indexing first (DISCOVERY.md risk 5). |
| 11 | Admin experience and analytics | planned | |
| **11b** | **BetterDocs import** | planned | New. Import a BetterDocs export (`.zip` or plain export files) through an admin screen and WP-CLI; dry-run, idempotent, maps BetterDocs meta; then the full URL parity run against `docs/url-inventory.csv`. Can be pulled earlier if needed. |
| 12 | Cutover runbook and QA | planned | Cutover = launching the new site; rollback = pointing the domain back. |

## Open decisions (from DISCOVERY.md §13)

1. `non-knowledgebase` URLs: keep (exact parity) or assign to Kézikönyv with 301s.
2. KB pagination pages (`/page/2/`–`/page/26/`): keep 200 with canonical to the KB home (recommended) or 301.
3. Category archives: keep `noindex` or make them indexable.
4. English front-end strings of the old site ("Updated on", "Share This Article", "260 docs"): Hungarian on the new site?
