// #2067 — Medición del tramo ducto → puerto trasero en navegador real, en Frente y en Atrás.
// ANTES=1 → solo capturas del 80 tal como está. Sin ANTES: BUNDLE=<app.js de la rama> y las rutas de la API nuevas
// se atienden con el PHP de este worktree (puente-rama.php). ANCHOS y TEMAS recortan la matriz.
// Uso: node deploy/circuito/medicion/ducto-trasero.cjs <layerIdDelSite> [baseUrl]
// Solo DEV, sesión compartida del 80. NO escribe: arrastra la punta hasta la previsualización y cualquier
// «conectar»/«deshacer» queda bloqueado en el navegador.
const { chromium } = require('/var/www/megaisp/node_modules/playwright');
const fs = require('fs');
const { execFile } = require('child_process');
const SESION = '/home/meganet/circuito/sesion-80/prueba_admin.json';
const OUT = '/home/meganet/circuito/capturas-ducto-trasero';
const site = process.argv[2];
const base = process.argv[3] || 'http://192.168.105.11';
const ANTES = process.env.ANTES === '1';
if (!site) { console.error('Falta el id del site'); process.exit(2); }
fs.mkdirSync(OUT, { recursive: true });
let fallas = 0;
const punto = (n, ok, det) => { if (ok === false) fallas++; console.log(`${ok === null ? 'NO MEDIDO' : ok ? 'PASA ' : 'FALLA'} ${n} — ${det}`); };

(async () => {
  const browser = await chromium.launch();
  for (const w of (process.env.ANCHOS || '1366,1920').split(',').map(Number)) for (const tema of (process.env.TEMAS || 'light,dark').split(',')) {
    const tag = `${ANTES ? 'antes' : 'despues'}-${w}-${tema}`;
    const ctx = await browser.newContext({ storageState: SESION, viewport: { width: w, height: w > 1500 ? 1000 : 800 } });
    const page = await ctx.newPage();
    const errores = [];
    page.on('pageerror', (e) => errores.push(e.message));
    await page.route(/\/conexion-trasera(\/deshacer)?$/, (rt) => rt.abort());
    if (!ANTES) {
      if (process.env.BUNDLE) await page.route(/\/js\/app\.js(\?|$)/, (rt) => rt.fulfill({ path: process.env.BUNDLE, contentType: 'application/javascript' }));
      await page.route(/\/mapa-red\/api\/layers\/\d+\/(entradas-detalle|entradas-cables|ducto-lineas|conexion-trasera\/previsualizar)(\?.*)?$/, (rt) => {
        const rq = rt.request(), u = new URL(rq.url());
        execFile('php', [`${__dirname}/puente-rama.php`], { maxBuffer: 20e6 }, (err, out) => {
          try { const r = JSON.parse(out); rt.fulfill({ status: r.status, contentType: 'application/json', body: r.body }); }
          catch (e) { console.log('puente falló: ' + (err?.message || out).slice(0, 300)); rt.abort(); }
        }).stdin.end(JSON.stringify({ metodo: rq.method(), uri: u.pathname + u.search, cuerpo: rq.postData() }));
      });
    }
    try {
      await page.goto(`${base}/mapa-red?nodo=network:${site}&abrir=configuracion`, { waitUntil: 'domcontentloaded', timeout: 180000 });
      const pestana = page.getByText('Dispositivos y conexiones', { exact: true }).first();
      await pestana.waitFor({ state: 'visible', timeout: 180000 });
      await pestana.click();
      await page.evaluate((t) => { document.documentElement.setAttribute('data-layout-mode', t); document.body.setAttribute('data-layout-mode', t); }, tema);
      await page.waitForSelector('.mr-herramientas', { state: 'visible', timeout: 180000 });
      await page.waitForSelector('.mr-placa-equipo', { timeout: 180000 });
      if (!ANTES) await page.waitForSelector('.mr-dp__linea', { state: 'attached', timeout: 120000 });
      for (const cara of ['frente', 'atras']) {
        if (cara === 'atras') await page.locator('.mr-herramientas .q-btn-toggle .q-btn', { hasText: /Atr/ }).click();
        await page.waitForTimeout(2500);
        const aj = page.locator('button[title="Ajustar a pantalla"]');
        if (await aj.count()) await aj.first().click();
        await page.waitForTimeout(2500);
        await page.screenshot({ path: `${OUT}/${tag}-${cara}.png` });
        if (ANTES) continue;
        const m = await page.evaluate(() => {
          const lineas = [...document.querySelectorAll('.mr-dp__linea polyline:not(.mr-dp__funda)')];
          const orto = lineas.every((l) => { const p = l.getAttribute('points').trim().split(/\s+/).map((x) => x.split(',').map(Number)); return p.every((q, i) => !i || Math.abs(q[0] - p[i - 1][0]) < 0.2 || Math.abs(q[1] - p[i - 1][1]) < 0.2); });
          // Un punto de llegada nunca cae sobre el número de un puerto.
          const nums = [...document.querySelectorAll('.mr-puerto__num')].map((n) => n.getBoundingClientRect()).filter((r) => r.width);
          const tapados = [...document.querySelectorAll('.mr-dp__punto')].filter((c) => { const r = c.getBoundingClientRect(); const x = r.left + r.width / 2, y = r.top + r.height / 2; return nums.some((n) => x > n.left && x < n.right && y > n.top && y < n.bottom); }).length;
          return {
            lineas: lineas.length, orto, tapados,
            rombos: document.querySelectorAll('.mr-dp__rombo').length,
            llenos: document.querySelectorAll('.mr-dp__punto--lleno').length,
            vacios: document.querySelectorAll('.mr-dp__punto--vacio').length,
            sueltas: [...document.querySelectorAll('.mr-dp__suelta')].map((g) => g.dataset.suelta),
            etiquetas: [...document.querySelectorAll('.mr-dp__etiqueta')].map((t) => t.textContent.trim()),
            puertos: document.querySelectorAll('.mr-puerto[id*="organizer-port-out"]').length,
          };
        });
        punto(`[${tag} ${cara}] tramos`, m.lineas > 0 && m.orto, `${m.lineas} líneas, ortogonales=${m.orto}, ${m.rombos} rombos`);
        punto(`[${tag} ${cara}] puntos`, m.tapados === 0 && (cara !== 'atras' || m.llenos > 0), `${m.llenos} llenos, ${m.vacios} vacíos, ${m.tapados} sobre un número; puertos out visibles ${m.puertos}`);
        punto(`[${tag} ${cara}] punta «sin ligar»`, m.sueltas.length > 0, `cables ${m.sueltas.join(',')}`);
        console.log(`    etiquetas: ${m.etiquetas.join(' | ')}`);
        if (cara !== 'atras') continue;
        // Arrastre de la punta hasta un puerto trasero libre que esté en pantalla: debe salir la previsualización.
        const destino = await page.evaluate(() => {
          for (const c of document.querySelectorAll('.mr-dp__punto--vacio')) {
            const el = document.querySelector(`.mr-puerto[id$="-${c.dataset.puerto}"]`);
            const r = el?.getBoundingClientRect();
            if (!r) continue;
            const x = r.left + r.width / 2, y = r.top + r.height / 2;
            if (document.elementFromPoint(x, y)?.closest('.mr-puerto') === el) return { x, y, id: c.dataset.puerto };
          }
          return null;
        });
        const punta = page.locator('.mr-dp__suelta circle').first();
        const caja = await punta.boundingBox();
        if (!destino || !caja) { punto(`[${tag}] arrastre`, null, `destino=${!!destino} punta=${!!caja}`); continue; }
        await page.mouse.move(caja.x + caja.width / 2, caja.y + caja.height / 2);
        await page.mouse.down();
        await page.mouse.move(destino.x, destino.y, { steps: 12 });
        await page.waitForTimeout(3000);
        await page.screenshot({ path: `${OUT}/${tag}-arrastre.png` });
        const pista = await page.locator('.mr-casc__pista').allInnerTexts();
        await page.mouse.up();
        await page.waitForTimeout(4000);
        await page.screenshot({ path: `${OUT}/${tag}-previsualizacion.png` });
        const verdes = await page.locator('.mr-puerto--punta-ok').count();
        punto(`[${tag}] arrastre de la punta a un puerto trasero`, pista.join('').includes('Suelta aquí') && verdes > 0, `pista «${pista.join(' ')}», ${verdes} puertos en verde (puerto ${destino.id})`);
      }
      punto(`[${tag}] sin errores de página`, errores.length === 0, errores.slice(0, 3).join(' | ') || 'ninguno');
    } catch (e) { punto(`[${tag}] medición`, false, e.message.split('\n')[0]); }
    await ctx.close();
  }
  await browser.close();
  process.exit(fallas ? 1 : 0);
})();
