=== Flexium Elementor Audit ===
Requires at least: 6.0
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPL-2.0-or-later

Read-only check of what depends on Elementor and what would break if Elementor
(and Elementor Pro) were switched off.

Admin: Tools → Elementor-függőség → "Ellenőrzés indítása".

Checks:
* pages and posts edited with Elementor (widgets, Pro widgets, third-party widgets,
  forms, shortcodes only inside Elementor, empty WordPress content, front/blog page),
* pages on an Elementor page template (Canvas, Full width),
* Theme Builder parts and popups with display conditions,
* Elementor Pro Custom Code snippets,
* [elementor-template] shortcodes in content and widgets, Elementor sidebar widgets,
* active plugins and the theme whose code builds on Elementor.

It writes nothing. Remove it when the cutover is done.

Build the zip (from the repository root):
  cd extras && zip -r ../flexium-elementor-audit.zip flexium-elementor-audit
