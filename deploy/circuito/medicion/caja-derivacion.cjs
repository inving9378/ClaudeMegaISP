// #2032: el fondo lateral/franja se mide con el color VISIBLE (elementsFromPoint), no el de .q-drawer (daba falso verde).
// #2031 también mide: fondo de columnas laterales/franja inferior (oscuro: luminancia <0.3) y contraste de la pestaña activa (>=3:1).
// Solo lectura: aborta toda escritura del mapa. Mide texto mínimo (>=11px), contraste (>=4.5) y ancho del SVG (>=70% del panel).
// Guardia: pestaña Derivación de la caja de prueba (#2015) en el 80. Solo lectura (aborta escrituras del mapa).
const { chromium } = require(process.env.PLAYWRIGHT_PATH || '/var/www/megaisp/node_modules/playwright');
const OUT = '/home/meganet/circuito/capturas-caja-servicio';
(async () => {
  const browser = await chromium.launch(); const res = [];
  for (const [ancho, alto, tema] of [[1366, 768, 'light'], [1366, 768, 'dark'], [1920, 1000, 'light'], [1920, 1000, 'dark']]) {
    const ctx = await browser.newContext({ viewport: { width: ancho, height: alto }, storageState: '/home/meganet/circuito/sesion-80/prueba_admin.json' });
    await ctx.addInitScript((t) => { try { sessionStorage.setItem('layout-mode', t); } catch (e) {} }, tema);
    const page = await ctx.newPage(); const r = { ancho, tema }; const errores = [];
    page.on('pageerror', (e) => errores.push(e.message.slice(0, 120)));
    await page.route('**/mapa-red/api/**', (rt) => (rt.request().method() === 'GET' || /preferencias/.test(rt.request().url())) ? rt.continue() : rt.abort());
    try {
      await page.goto((process.env.BASE_URL || 'http://192.168.105.11') + '/mapa-red?nodo=network:11293', { waitUntil: 'load', timeout: 240000 });
      await page.locator('.element-side-panel').first().waitFor({ state: 'visible', timeout: 150000 }); await page.waitForTimeout(4000);
      const red = await page.evaluate(() => { const el = [...document.querySelectorAll('span,div')].find((e) => e.childElementCount === 0 && e.textContent.trim() === 'Red' && e.getBoundingClientRect().left < 640); if (!el) return null; const r = el.getBoundingClientRect(); return { x: r.left, y: r.top + r.height / 2 }; });
      if (red) { const marcado = await page.evaluate((p) => { const e = document.elementFromPoint(p.x - 59, p.y); const c = e && (e.closest('.q-checkbox') || e); return c ? (c.getAttribute('aria-checked') || '') : ''; }, red); if (marcado !== 'true') await page.mouse.click(red.x - 59, red.y); }
      r.red = red ? 'marcada' : 'no encontrada';
      let pt = null;
      for (let k = 0; k < 40 && !pt; k++) {
        await page.waitForTimeout(1500);
        pt = await page.evaluate(() => {
          const m = document.querySelector('.leaflet-container').getBoundingClientRect(); const cx = m.left + m.width / 2, cy = m.top + m.height / 2;
          for (let dy = 0; dy >= -45; dy -= 3) for (let dx = -12; dx <= 12; dx += 3) {
            const e = document.elementsFromPoint(cx + dx, cy + dy)[0];
            if (e && e.closest('.leaflet-marker-pane, .leaflet-overlay-pane') && !e.closest('.leaflet-tile-pane')) return { x: cx + dx, y: cy + dy, el: e.tagName + '.' + String(e.className && e.className.baseVal !== undefined ? e.className.baseVal : e.className).slice(0, 40) };
          }
          return null; });
      }
      r.marcador = pt && pt.el;
      if (!pt) throw new Error('sin marcador cerca del centro');
      await page.mouse.click(pt.x, pt.y, { button: 'right' }); await page.waitForTimeout(800);
      const items = page.locator('.leaflet-contextmenu-item');
      const n = await items.count(); let hecho = false;
      for (let k = 0; k < n && !hecho; k++) { const t = (await items.nth(k).innerText()).trim(); if (t === 'Configurar') { await items.nth(k).click(); hecho = true; } }
      if (!hecho) throw new Error('sin «Configurar» en el menú: ' + (await items.allInnerTexts()).join(' | '));
      const tab = page.locator('.q-tab', { hasText: 'Derivación' }).first();
      await tab.waitFor({ state: 'visible', timeout: 150000 });
      await tab.click(); await page.waitForTimeout(4000);
      r.medidas = await page.evaluate(() => {
        const lum = (c) => { const v = c.map((x) => { x /= 255; return x <= 0.03928 ? x / 12.92 : Math.pow((x + 0.055) / 1.055, 2.4); }); return 0.2126 * v[0] + 0.7152 * v[1] + 0.0722 * v[2]; };
        const rgb = (s) => (s.match(/[\d.]+/g) || []).slice(0, 4).map(Number);
        const fondo = (el) => { for (let e = el; e; e = e.parentElement) { const c = rgb(getComputedStyle(e).backgroundColor); if (c.length >= 3 && (c[3] === undefined || c[3] > 0.5)) return c; } return [255, 255, 255]; };
        const ratio = (a, b) => { const l1 = lum(a), l2 = lum(b); return (Math.max(l1, l2) + 0.05) / (Math.min(l1, l2) + 0.05); };
        const raiz = document.querySelector('.mr-caja-der');
        const svg = raiz && raiz.querySelector('svg');
        const sb = svg ? svg.getBoundingClientRect() : null;
        const pb = raiz ? raiz.getBoundingClientRect() : null;
        const txt = document.querySelector('.q-dialog')?.innerText || '';
        const textos = svg ? [...svg.querySelectorAll('text')] : [];
        const px = (t) => parseFloat(getComputedStyle(t).fontSize) * (t.getScreenCTM() ? t.getScreenCTM().a : 1);
        const fs = textos.map(px).filter((h) => h > 0);
        const fondoSvg = raiz ? fondo(raiz) : [255, 255, 255];
        const cSvg = textos.map((t) => ratio(rgb(getComputedStyle(t).fill), fondoSvg));
        const filas = raiz ? [...raiz.querySelectorAll('.mr-caja-der__barra')] : [];
        const cFilas = filas.map((f) => ratio(rgb(getComputedStyle(f).color), fondo(f)));
        const fsFilas = filas.map((f) => parseFloat(getComputedStyle(f).fontSize));
        // #2032: color VISIBLE en cada punto (elementsFromPoint, primer fondo no transparente), no el de .q-drawer.
        const visible = (x, y) => { for (const e of document.elementsFromPoint(x, y)) { const c = rgb(getComputedStyle(e).backgroundColor); if (c.length >= 3 && (c[3] === undefined || c[3] > 0.05)) return lum(c); } return 1; };
        const centro = (el) => { if (!el) return null; const b = el.getBoundingClientRect(); return b.width && b.height ? visible(b.left + b.width / 2, b.top + b.height / 2) : null; };
        const lat = [...document.querySelectorAll('.mr-caja-layout .q-drawer')].map(centro).filter((v) => v !== null);
        const pie = centro(document.querySelector('.mr-caja-layout .q-footer')) ?? centro(document.querySelector('.mr-caja-layout .q-page'));
        const act = document.querySelector('.mr-caja-layout .q-tab--active');
        const cTab = act ? ratio(rgb(getComputedStyle(act).color), fondo(act)) : null;
        const redond = (n) => Math.round(n * 10) / 10;
        const r = { svg: sb ? { w: Math.round(sb.width), h: Math.round(sb.height) } : null, panelW: pb ? Math.round(pb.width) : null,
          usoAncho: sb && pb ? redond(sb.width / pb.width) : null, textoMinPx: fs.length ? redond(Math.min(...fs)) : null,
          textoMinFilasPx: fsFilas.length ? redond(Math.min(...fsFilas)) : null,
          contrasteSvgMin: cSvg.length ? redond(Math.min(...cSvg)) : null, contrasteFilasMin: cFilas.length ? redond(Math.min(...cFilas)) : null,
          lumLateralMax: lat.length ? redond(Math.max(...lat) * 100) / 100 : null, lumPanel: pie === null ? null : redond(pie * 100) / 100,
          contrasteTabActiva: cTab === null ? null : redond(cTab), oscuro: document.documentElement.getAttribute('data-layout-mode') === 'dark' || document.body.getAttribute('data-layout-mode') === 'dark',
          estimado: /estimad/i.test(txt), dbm: (txt.match(/-?\d+(\.\d+)?\s?dBm/g) || []).slice(0, 4) };
        r.ok = r.textoMinPx >= 11 && r.textoMinFilasPx >= 11 && r.contrasteSvgMin >= 4.5 && (r.contrasteFilasMin === null || r.contrasteFilasMin >= 4.5) && r.usoAncho >= 0.7
          && (r.contrasteTabActiva === null || r.contrasteTabActiva >= 3)
          && (!r.oscuro || (r.lumLateralMax !== null && r.lumLateralMax < 0.3 && (r.lumPanel === null || r.lumPanel < 0.3)));
        return r;
      });
      await page.screenshot({ path: `${OUT}/derivacion-80-${ancho}-${tema}.png` });
    } catch (e) { r.error = e.message.slice(0, 160); await page.screenshot({ path: `${OUT}/derivacion-80-${ancho}-${tema}-error.png` }).catch(() => {}); }
    r.errores = errores.slice(0, 3); res.push(r); await ctx.close();
  }
  console.log(JSON.stringify(res)); await browser.close();
})();
