# Roadmap

Phase plan from `docs/PROJECT-BRIEF.md`, with the changes decided since (reasons in `docs/DISCOVERY.md` §14). One phase at a time; each ends with a report and waits for approval.

| # | Phase | Status | Changes vs. the brief |
|---|---|---|---|
| 1 | Discovery (read-only) | done (public data) | Server-side part (`tools/discovery/server-discovery.sh`) optional; needed before the BetterDocs import at the latest. |
| 2 | Scaffold + BetterDocs guard | done | Guard kept as a safety net; the new site never runs BetterDocs. |
| 3 | Data model | done | Writes only `_fx_docs_*`, reads BetterDocs keys as fallback (import-ready). |
| 3b | Demo seed | done | New. Small demo: 2 KBs, a few categories (3 levels), ~10 doc templates covering the edge cases. Not a copy of the live site. |
| **4** | **Routing** | **next** | Own structure: `/dokumentacio/{kb}/{category}/{doc}/` (decided 2026-11-30). No old-site parity here; the demo's expected URLs are rewritten to the new structure. |
| 5 | Template system and page structure | planned | **Design file (Claude Design mockups) arrives at the start of this phase.** |
| 6 | Single doc components | planned | |
| 7 | Search | planned | |
| 8 | Shortcodes, blocks, BetterDocs compatibility | planned | Compat layer probably unnecessary (0 BetterDocs shortcodes in content). |
| 9 | Design integration | planned | Only ports the CSS if the design came at phase 5. |
| 10 | SEO and structured data | planned | Decide category indexing first (DISCOVERY.md risk 5). |
| 11 | Admin experience and analytics | planned | |
| **11b** | **BetterDocs import** | planned | New. Import a BetterDocs export (`.zip` or plain export files) through an admin screen and WP-CLI; dry-run, idempotent, maps BetterDocs meta 1:1; handles the old URLs (301 map old → new structure, built from `docs/url-inventory.csv`-style data of the export). Can be pulled earlier if needed. |
| 12 | Cutover runbook and QA | planned | Cutover = launching the new site; rollback = pointing the domain back. |

## Open decisions

Phase 4 (proposals, to confirm):
1. Sub-categories in the URL: own slug only, `/dokumentacio/{kb}/{sub-category}/{doc}/` (proposed) or the full chain.
2. Doc without category: fallback segment (configurable) or category required.
3. Category without KB: inherits the parent's KB (proposed); top-level categories must have a KB.

Later:
4. Category archives indexable (recommended) or `noindex`.
5. Front-end strings in Hungarian (recommended; the old site showed some in English).

No longer relevant with the own URL structure (import module decides): `non-knowledgebase` URLs, the old KB pagination pages.
