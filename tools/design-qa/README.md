# Design QA (phase 9)

Compares the Claude Design mockups (`designs/*.html`) with the plugin pages
of a test site that runs the demo database (`wp fx-docs demo seed`).
Needs Node with Playwright (Chromium) and Python 3 with Pillow.

```bash
export FX_DOCS_QA_URL=http://localhost:8890     # test site, never the live site
node tools/design-qa/compare.js /tmp/qa         # screenshots (mockup + plugin, 1440 / 768 / 390) and style-diff.json
python3 tools/design-qa/compose.py /tmp/qa      # side-by-side JPEGs: sbs-{landing,category,single}-{width}.jpg
node tools/design-qa/bleed.js > /tmp/qa/bleed.txt   # theme CSS that changes the docs markup (page with vs without theme styles)
python3 tools/design-tokens.py --check          # colour literals left in the design CSS
```

- `compare.js`: computed styles of the same elements (font, colour, spacing,
  radius, shadow) in mockup vs plugin. Differences on elements that hold
  different content (demo vs the mockup's real categories) are expected;
  read them together with the screenshots.
- `bleed.js`: every element inside `.fx-docs` measured twice: with all
  stylesheets, and with only the Flexium Docs ones. Any difference is theme
  or core CSS reaching into the docs markup; fix it in the additions block
  of `assets/css/fx-docs.css`.
- Results of phase 9: `docs/DESIGN-QA.md`.
