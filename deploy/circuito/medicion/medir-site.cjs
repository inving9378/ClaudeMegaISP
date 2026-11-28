// #2050 — tiempos al abrir «Configurar site», pasar a «Dispositivos y conexiones», volver y «Ver conexiones».
// BUNDLE=<app.js> mide una rama sin mezclar; PUENTE=1 atiende «conexiones» con el PHP de este worktree.
// Solo lectura. Uso: node deploy/circuito/medicion/medir-site.cjs <layerIdDelSite> [url base, p. ej. la del 8081]
const { chromium } = require('/var/www/megaisp/node_modules/playwright');
const SITE = process.argv[2];
const BASE = (process.argv[3] || 'http://192.168.105.11').replace(/\/$/, '');
if (!SITE) { console.error('Falta el id del site'); process.exit(1); }
(async () => {
  const browser = await chromium.launch();
  const ctx = await browser.newContext({ viewport: { width: 1920, height: 1000 }, storageState: '/home/meganet/circuito/sesion-80/prueba_admin.json' });
  const page = await ctx.newPage();
  await page.route('**/mapa-red/api/**', (rt) => (rt.request().method() === 'GET' || /\/layers\/configuration\/\d+$/.test(rt.request().url()) || /preferencias/.test(rt.request().url())) ? rt.continue() : rt.abort());
  if (process.env.BUNDLE) await page.route(/\/js\/app\.js(\?|$)/, (rt) => rt.fulfill({ path: process.env.BUNDLE, contentType: 'application/javascript' }));
  if (process.env.PUENTE) await page.route(/\/mapa-red\/api\/layers\/\d+\/conexiones(\?|$)/, (rt) => {
    const rq = rt.request(), u = new URL(rq.url());
    require('child_process').execFile('php', [`${__dirname}/puente-rama.php`], { maxBuffer: 50e6 }, (err, out) => {
      try { const r = JSON.parse(out); rt.fulfill({ status: r.status, contentType: 'application/json', body: r.body }); } catch (e) { rt.abort(); }
    }).stdin.end(JSON.stringify({ metodo: rq.method(), uri: u.pathname + u.search }));
  });
  const reqs = []; const t0 = Date.now(); const ini = new Map();
  page.on('request', (q) => { if (/\/(mapa-red|api)\//.test(q.url()) && !/\.(js|css|png|svg|woff)/.test(q.url())) ini.set(q, Date.now()); });
  page.on('requestfinished', async (q) => { if (!ini.has(q)) return; const s = ini.get(q); let kb = null; try { const r = await q.response(); const b = await r.body(); kb = Math.round(b.length / 102.4) / 10; } catch (e) {} reqs.push({ m: q.method(), url: q.url().replace(/^https?:\/\/[^/]+/, '').replace(/\?.*$/, ''), ini: s - t0, ms: Date.now() - s, kb }); });
  await page.addInitScript(() => { window.__lt = []; try { new PerformanceObserver((l) => l.getEntries().forEach((e) => window.__lt.push([Math.round(e.startTime), Math.round(e.duration)]))).observe({ type: 'longtask', buffered: true }); } catch (e) {} });
  const marca = {}; const t = () => Date.now() - t0;
  await page.goto(`${BASE}/mapa-red?nodo=network:${SITE}&abrir=configuracion`, { waitUntil: 'load', timeout: 300000 });
  marca.load = t();
  await page.waitForSelector('.mr-pestanas', { timeout: 300000 }); marca.dialogo = t();
  // «Información» lista: tarjetas de info con datos (sin overlay de carga)
  await page.waitForFunction(() => !document.querySelector('.q-loading, .q-inner-loading:not([style*="display: none"])'), null, { timeout: 300000 }).catch(() => {});
  marca.infoSinCarga = t();
  await page.waitForTimeout(1500);
  const enInfo = reqs.length;
  marca.clicDispositivos = t();
  await page.locator('.mr-pestanas .q-tab', { hasText: 'Dispositivos y conexiones' }).first().click();
  await page.waitForFunction(() => { const c = document.querySelector('.mr-cuarto'); return c && c.getBoundingClientRect().width > 0 && document.querySelectorAll('.mr-equipo').length > 0; }, null, { timeout: 300000 });
  marca.lienzoVisible = t();
  await page.waitForTimeout(4000);
  marca.clicInfo = t();
  await page.locator('.mr-pestanas .q-tab', { hasText: 'Información' }).first().click(); await page.waitForTimeout(1500); marca.infoOtraVez = t();
  await page.locator('.mr-pestanas .q-tab', { hasText: 'Dispositivos y conexiones' }).first().click();
  await page.waitForFunction(() => document.querySelector('.mr-cuarto')?.getBoundingClientRect().width > 0, null, { timeout: 120000 }); marca.lienzoOtraVez = t();
  await page.waitForTimeout(2000);
  const antesDeLineas = reqs.length;
  // «Ver conexiones» no existe antes de #2050: ahí las líneas ya venían pintadas.
  const ver = page.locator('.mr-btn-ver').first();
  if (await ver.count()) {
    marca.clicVerConexiones = t();
    await ver.click();
    await page.waitForFunction(() => document.querySelectorAll('.map-workspace-container svg path').length > 0 && !document.querySelector('.mr-btn-ver .q-spinner'), null, { timeout: 120000 }).catch(() => {});
    marca.conexionesVisibles = t();
    await page.waitForTimeout(2000);
  }
  // #2065 — segunda apertura (misma sesión del navegador): con las conexiones ya guardadas.
  await page.goto(`${BASE}/mapa-red?nodo=network:${SITE}&abrir=configuracion`, { waitUntil: 'load', timeout: 300000 });
  await page.locator('.mr-pestanas .q-tab', { hasText: 'Dispositivos y conexiones' }).first().click({ timeout: 300000 });
  await page.waitForFunction(() => document.querySelector('.mr-cuarto')?.getBoundingClientRect().width > 0 && document.querySelectorAll('.mr-equipo').length > 0, null, { timeout: 300000 });
  await page.waitForTimeout(3000);
  if (await ver.count()) {
    marca.clicVerConCache = t();
    await ver.click();
    await page.waitForFunction(() => document.querySelectorAll('.map-workspace-container svg path').length > 0 && !document.querySelector('.mr-btn-ver .q-spinner'), null, { timeout: 120000 }).catch(() => {});
    marca.conexionesConCache = t();
  }
  const load = require('os').loadavg().map((n) => Math.round(n * 100) / 100);
  const perf = await page.evaluate(() => ({
    medidas: performance.getEntriesByType('measure').filter((m) => /mapared/.test(m.name)).map((m) => [m.name, Math.round(m.startTime), Math.round(m.duration)]),
    marcas: performance.getEntriesByType('mark').filter((m) => /mapared/.test(m.name)).map((m) => [m.name, Math.round(m.startTime)]),
    largas: window.__lt.filter((x) => x[1] >= 200),
    nav: Math.round(performance.timeOrigin),
    dom: { equipos: document.querySelectorAll('.mr-equipo').length, puertos: document.querySelectorAll('.mr-puerto').length, paths: document.querySelectorAll('.map-workspace-container svg path').length, nodos: document.querySelectorAll('.map-workspace-container *').length },
  }));
  const kbAbrir = Math.round(reqs.slice(0, enInfo).reduce((n, r) => n + (r.kb || 0), 0) * 10) / 10;
  console.log(JSON.stringify({ load, marca, enInfo, kbAbrir, antesDeLineas, perf, reqs: reqs.sort((a, b) => a.ini - b.ini) }, null, 0));
  await browser.close();
})();
