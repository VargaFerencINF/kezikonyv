const { chromium } = require('playwright');
const fs = require('fs');
const OUT = process.argv[2] || '.', H = process.env.FX_DOCS_QA_URL || 'http://localhost:8890', D = 'file://' + require('path').resolve(__dirname, '../../designs') + '/';
const pages = {
  landing: { mock: D + 'flexium-kezikonyv-fooldal-v2.html', live: H + '/dokumentacio/kezikonyv/',
    sel: ['.fxd-hero', '.fxd-hero .fxd-h1', '.fxd-hero .search-bar', '.fxd-hero .search-input', '.fxd-nav-pill', '.fxd-nav-list a', '.fxd-tab', '.fxd-h2', '.fxd-folder-body', '.betterdocs-single-category-inner', '.betterdocs-category-icon', '.betterdocs-category-title', '.betterdocs-category-items-counts', '.betterdocs-articles-list li a', '.betterdocs-nested-category-title', '.docs-cat-link-btn'] },
  category: { mock: D + 'flexium-kezikonyv-kategoria-v1.html', live: H + '/dokumentacio/kezikonyv/penzugy/',
    sel: ['.fxc-head', '.fxc-bc', '.fxc-bc a', '.fxc-title-ic', '.fxc-h1', '.fxc-count', '.fxc-desc', '.fxc-search .search-bar', '.fxc-photo', '.fxc-side-in', '.fxc-ngrp-t', '.fxc-cat-a', '.fxc-pill', '.fxc-tree a', '.fxc-grp-tab', '.fxc-h2', '.fxc-grp-body', '.fxc-doc', '.fxc-sub-head', '.fxc-h3', '.fxc-fab'] },
  single: { mock: D + 'flexium-kezikonyv-cikk-v1.html', live: H + '/dokumentacio/kezikonyv/beszamolok/altalanos-szuresi-feltetelek/',
    sel: ['.fxc-head', '.fxc-h1', '.fxc-bc', '.fxa-meta', '.fxc-search .search-bar', '.fxc-side-in', '.fxa-body', '.fxa-body h3', '.fxa-body p', '.fxa-body ul li', '.fxa-toc', '.fxa-toc .toc-title', '.fxa-toc .toc-list a', '.fxa-pop .fxa-rail-t', '.fxa-pop .betterdocs-articles-list a', '.fxa-foot', '.betterdocs-social-share-links a', '.docs-navigation a', '.feedback-form-link', '.feedback-form-icon'] },
};
const props = ['fontFamily', 'fontSize', 'fontWeight', 'lineHeight', 'letterSpacing', 'color', 'backgroundColor', 'paddingTop', 'paddingRight', 'paddingBottom', 'paddingLeft', 'borderTopWidth', 'borderTopColor', 'borderRadius', 'boxShadow', 'gap', 'height', 'width'];
(async () => {
  const b = await chromium.launch();
  const report = {};
  for (const [name, cfg] of Object.entries(pages)) {
    for (const w of [1440, 768, 390]) {
      const styles = {};
      for (const side of ['mock', 'live']) {
        const ctx = await b.newContext({ viewport: { width: w, height: 900 }, deviceScaleFactor: 1 });
        const p = await ctx.newPage();
        await p.goto(cfg[side], { waitUntil: 'networkidle' });
        await p.evaluate(() => document.fonts && document.fonts.ready);
        await p.waitForTimeout(600);
        styles[side] = await p.evaluate(([sel, props]) => {
          const o = {};
          for (const s of sel) {
            const e = document.querySelector(s);
            if (!e) { o[s] = null; continue; }
            const c = getComputedStyle(e), r = e.getBoundingClientRect();
            const v = {};
            for (const k of props) v[k] = k === 'width' ? Math.round(r.width) + 'px' : k === 'height' ? Math.round(r.height) + 'px' : k === 'fontFamily' ? c[k].split(',')[0].replace(/"/g, '') : k === 'boxShadow' ? (c[k] === 'none' ? 'none' : 'shadow') : c[k];
            o[s] = v;
          }
          return o;
        }, [cfg.sel, props]);
        await p.screenshot({ path: `${OUT}/${name}-${w}-${side}.png`, fullPage: true });
        await ctx.close();
      }
      const diffs = [];
      for (const s of cfg.sel) {
        const m = styles.mock[s], l = styles.live[s];
        if (!m || !l) { diffs.push([s, m ? 'missing in plugin' : (l ? 'missing in mockup' : 'missing in both')]); continue; }
        for (const k of props) {
          if (k === 'width' || k === 'height') continue;
          if (m[k] !== l[k]) diffs.push([s, k, m[k], l[k]]);
        }
      }
      report[`${name}@${w}`] = diffs;
    }
  }
  fs.writeFileSync(OUT + '/style-diff.json', JSON.stringify(report, null, 1));
  await b.close();
})();
