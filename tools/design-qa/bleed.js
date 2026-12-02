const { chromium } = require('playwright');
const H = process.env.FX_DOCS_QA_URL || 'http://localhost:8890';
const urls = ['/dokumentacio/', '/dokumentacio/kezikonyv/', '/dokumentacio/kezikonyv/panel/', '/dokumentacio/kezikonyv/penzugy/', '/dokumentacio/cimke/nyomtatas/', '/dokumentacio/kezikonyv/beszamolok/altalanos-szuresi-feltetelek/', '/dokumentacio/tudasbazis/altalanos-modulok/crm-altalanosan/', '/dokumentacio/kezikonyv/panel/oktato-videok-panel/panelek-szerkezete/', '/dokumentacio/kezikonyv/kod-definiciok-bank/banki-kodok/', '/dokumentacio/kezikonyv/?fx_docs_s=nyomtat'].concat((process.env.FX_DOCS_QA_EXTRA || '').split(',').filter(Boolean)); // FX_DOCS_QA_EXTRA: more paths, e.g. a page with shortcodes
const props = ['fontFamily', 'fontSize', 'fontWeight', 'fontStyle', 'lineHeight', 'letterSpacing', 'textTransform', 'textDecorationLine', 'color', 'backgroundColor', 'marginTop', 'marginRight', 'marginBottom', 'marginLeft', 'paddingTop', 'paddingRight', 'paddingBottom', 'paddingLeft', 'borderTopWidth', 'borderTopStyle', 'borderBottomWidth', 'borderBottomStyle', 'borderRadius', 'boxShadow', 'outlineStyle', 'listStyleType', 'display', 'width', 'maxWidth', 'minHeight', 'textAlign', 'verticalAlign'];
const collect = (props) => {
  const out = {};
  const els = document.querySelectorAll('.fx-docs, .fx-docs *');
  els.forEach((e, i) => {
    if (e.closest('svg') && e.tagName.toLowerCase() !== 'svg') return;
    const c = getComputedStyle(e);
    const key = i + ' ' + e.tagName.toLowerCase() + (e.className && typeof e.className === 'string' ? '.' + e.className.trim().split(/\s+/).join('.') : '');
    out[key] = Object.fromEntries(props.map(k => [k, c[k]]));
  });
  return out;
};
(async () => {
  const b = await chromium.launch();
  const agg = {};
  for (const u of urls) {
    for (const w of [1440, 390]) {
      const p = await (await b.newContext({ viewport: { width: w, height: 900 } })).newPage();
      await p.goto(H + u, { waitUntil: 'networkidle' });
      await p.addStyleTag({ content: '*,*::before,*::after{transition:none!important;animation:none!important}' });
      const a = await p.evaluate(collect, props);
      await p.evaluate(() => {
        document.querySelectorAll('link[rel="stylesheet"], style').forEach(n => {
          const id = n.id || '';
          if (/^fx-docs/.test(id) || /fonts\.googleapis/.test(n.href || '') || n.textContent.includes('transition:none!important')) return;
          n.remove();
        });
        document.querySelectorAll('[style]').forEach(n => { if (!n.closest('.fx-docs')) n.removeAttribute('style'); });
      });
      await p.waitForTimeout(150);
      const bb = await p.evaluate(collect, props);
      for (const k of Object.keys(a)) {
        if (!bb[k]) continue;
        for (const prop of props) {
          if (a[k][prop] !== bb[k][prop]) {
            const sel = k.replace(/^\d+ /, '');
            const key = sel + ' | ' + prop + ' | theme=' + a[k][prop] + ' own=' + bb[k][prop];
            agg[key] = agg[key] || new Set(); agg[key].add(u + '@' + w);
          }
        }
      }
      await p.context().close();
    }
  }
  const rows = Object.entries(agg).map(([k, v]) => k + '   [' + v.size + ']');
  rows.sort();
  console.log(rows.length + ' differences');
  console.log(rows.join('\n'));
  await b.close();
})();
