# Design QA (Phase 9)

Mockups (`designs/flexium-kezikonyv-{fooldal-v2,kategoria-v1,cikk-v1}.html`) compared with the plugin on the test site (WordPress 7.1, Twenty Twenty-Five block theme, demo database), 2026-12-02. Tools and how to rerun: `tools/design-qa/README.md`.

## Method

1. **Side by side** at 1440, 768 and 390 px: `docs/screens/phase9/sbs-{landing,category,single}-{1440,768,390}.jpg` (left: mockup, right: plugin with demo content).
   - Landing: mockup "Kézikönyv" vs `/dokumentacio/kezikonyv/`
   - Category: mockup "Cikk törzs" vs `/dokumentacio/kezikonyv/penzugy/`
   - Doc: mockup "Cikkek" vs `/dokumentacio/kezikonyv/beszamolok/altalanos-szuresi-feltetelek/`
2. **Computed styles** of 57 key elements (font family / size / weight / line height / letter spacing, colours, padding, border, radius, shadow, gap), mockup vs plugin at all three widths.
3. **Theme bleed audit:** every element inside `.fx-docs` on 10 plugin pages (all templates, search results, a page with shortcodes) measured with all stylesheets and with only the Flexium Docs ones.
4. **Pixel diff** of 22 screenshots before / after the colour token change (must be identical).

## Result

The mockup CSS and JS are used 1:1, so typography, colours, spacing, radii and shadows match: **no styling difference** on comparable elements. Every remaining difference comes from different content or from settings of the test site:

| # | Where | Difference | Cause | Action |
|---|---|---|---|---|
| 1 | all | Categories, docs, icons, photos, counts | Demo database vs the mockups' real Flexium content | none (real content comes with the import, phase 11b) |
| 2 | landing | Mockup shows 4 groups (Rendszer, Általános, Modulok, Videók) | Demo KB has 2 landing groups | none; groups are a KB setting |
| 3 | landing | Search field text colour: grey in the mockup, ink in the plugin | The mockup prints the placeholder as text (`span`); the plugin has a real input whose placeholder is grey and typed text is ink | none (same look until typing) |
| 4 | category | First sidebar tree link: regular grey vs semibold ink | Mockup page has direct docs (doc links), Pénzügy only sub-categories (group links); both styles come from the mockup CSS | none |
| 5 | category | First doc row: transparent vs white card | Same reason: the mockup's first row is in the direct docs box, ours in a sub-category body; both match their mockup counterparts | none |
| 6 | doc | Body headings h3 (mockup) vs h2/h3/h4 (demo) | BetterDocs content of the live site uses h2 ×380, h3 ×464, h4 ×38 (DISCOVERY.md); the mockup only shows h3 | h2 / h4 keep the mockup's heading styling; TOC indents deeper levels (phase 6) |
| 7 | doc | First list: field rows ("Név:" lists) vs plain bullets | Mockup content has field lists (single.js turns them into rows); demo content a normal list | none |
| 8 | doc | "Updated on 2025.12.18." vs "Frissítve december 2, 2026" | Label translated (phase 5); the date uses the site's date format (test site: English default) | **set the site date format to `Y.m.d.` on the new site** (CUTOVER.md) |
| 9 | doc | "Népszerű dokumentumok" box shows related docs | No view counts yet | phase 11 (analytics) can switch the box to popular docs (`fx_docs_related_doc_ids` / `fx_docs_related_title`) |
| 10 | all | Site header / footer | Mockups have none; the plugin pages run inside the theme | none |

## Fixed in this phase

- **Theme bleed:** the block theme gave headings `letter-spacing:-0.1px` (sub-category titles, toggle buttons) and the core table block a 3 px header border. Reset in the additions block of `fx-docs.css`. After the fix the audit finds only `vertical-align: bottom` on content images from the core image block (no visual effect: the image is a block in its figure).
- **Colour tokens:** the brief asks for brand colours as custom properties on `.fx-docs` only. The mockup CSS had ~200 colour literals. `tools/design-tokens.py` replaces them with `--fxd-*` tokens (16 new colour tokens + 5 `*-rgb` channel tokens for `rgb(var(--fxd-…-rgb) / alpha)` shadows and tints); white, black and their alpha variants stay literal. Pixel diff of 22 screenshots (all templates, search, shortcodes, help dialog, open live search; 1440 and 390 px): identical. `--check` runs in the smoke test.
- **Theme override over HTTP:** `{theme}/flexium-docs/single.php` and `{theme}/flexium-docs/parts/updated.php` are used when present and the plugin templates come back when removed (smoke test). Tested with the active theme of the test site; the production child theme (`tanda-flexium`) is not available here, the lookup is the same (child theme, then parent theme, then plugin).

## Mockup elements the markup cannot support

None. Notes:

- The mockups contain BetterDocs markup that the plugin reproduces (class names, ids, form field names) so the CSS and scripts work unchanged; the BetterDocs help form posts to our REST route (phase 6).
- The mockups' "/" keyboard shortcut and the sticky nav search button focus the real search input (plugin change in `home.js`, phase 5).
- Popular docs: see difference 9.

## New mockup versions

1. Copy the `<style>` blocks into `assets/css/fx-docs*.css` (keep the "plugin additions" block at the end of `fx-docs.css`) and the scripts into `assets/js/` (re-apply the marked "Plugin change" lines).
2. `python3 tools/design-tokens.py` (then `--check`).
3. Run the QA tools and the smoke test; update this file.
