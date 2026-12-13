# Contact page block (without Elementor)

Self-contained "Custom HTML" blocks for the flexium.hu contact pages (HU / EN):
inline CSS (classes `fxct-*`), inline SVG icons, the Contact Form 7 form
`[contact-form-7 id="1ccd976"]` and a small script that writes the Hungarian /
English placeholders and button text over the `{contact_*}` keys of the form.

- `kapcsolat-blokk-HU.txt`, `kapcsolat-blokk-EN.txt`: paste into the page in the
  Classic Editor **Text** tab (never switch to Visual: it strips the SVG, style
  and script), one line each.
- `build.py`: generator (texts, colours, icons, form id). `python3 build.py`
  writes `block-hu.html` / `block-en.html` and preview pages.
- CF7 form template of `1ccd976` (field names `fx-*`), mail tag changes and the
  Asset CleanUp exception: `docs/PROJECT-MEMORY.md` §7.
