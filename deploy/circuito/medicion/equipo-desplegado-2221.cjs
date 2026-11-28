// #2221 — equipo desplegado dentro del rack: abrir/cerrar, uno a la vez, clic en puerto enciende la ruta, «Ampliar».
// Solo DEV y SIN ESCRIBIR: cualquier escritura (salvo configuración, preferencias y vista previa) se aborta.
// Sin BUNDLE mide lo publicado («antes»: tiempo de doble clic → pantalla de acercamiento).
// Uso: [BUNDLE=<app.js>] [ANCHOS=1366] [TEMAS=light] node deploy/circuito/medicion/equipo-desplegado-2221.cjs <site>
const { chromium } = require('/var/www/megaisp/node_modules/playwright');
const fs = require('fs');
const site = process.argv[2];
if (!site) { console.error('Uso: [BUNDLE=<app.js>] … <site>'); process.exit(2); }
const OUT = '/home/meganet/circuito/capturas-2221';
fs.mkdirSync(OUT, { recursive: true });
const NUEVO = !!process.env.BUNDLE;
let fallas = 0;
const punto = (n, ok, det) => { if (!ok) fallas++; console.log(`${ok ? 'PASA ' : 'FALLA'} ${n} — ${det}`); };
(async () => {
  const browser = await chromium.launch();
  for (const w of (process.env.ANCHOS || '1366,1920').split(',').map(Number)) for (const tema of (process.env.TEMAS || 'light,dark').split(',')) {
    const tag = `${w}-${tema}`, P = (n) => `[${tag}] ${n}`;
    const ctx = await browser.newContext({ storageState: '/home/meganet/circuito/sesion-80/prueba_admin.json', viewport: { width: w, height: w === 1366 ? 768 : 1000 } });
    const page = await ctx.newPage();
    const errores = [], abortadas = [];
    page.on('pageerror', (e) => errores.push(e.message.slice(0, 160)));
    if (NUEVO) await page.route(/\/js\/app\.js(\?|$)/, (rt) => rt.fulfill({ path: process.env.BUNDLE, contentType: 'application/javascript' }));
    await page.route('**/mapa-red/api/**', (rt) => {
      const q = rt.request(), u = new URL(q.url()).pathname;
      if (q.method() === 'GET' || /\/layers\/configuration\/\d+$|preferencias|\/previsualizar$/.test(u)) return rt.continue();
      abortadas.push(`${q.method()} ${u}`);
      return rt.abort();
    });
    const foto = (n) => page.screenshot({ path: `${OUT}/${NUEVO ? 'despues' : 'antes'}-${tag}-${n}.png` });
    try {
      await page.goto(`http://192.168.105.11/mapa-red?nodo=network:${site}&abrir=configuracion`, { waitUntil: 'domcontentloaded', timeout: 150000 });
      const pestana = page.getByText('Dispositivos y conexiones', { exact: true }).first();
      await pestana.waitFor({ state: 'visible', timeout: 150000 });
      await pestana.click();
      await page.evaluate((t) => { document.documentElement.setAttribute('data-layout-mode', t); document.body.setAttribute('data-layout-mode', t); document.body.classList.toggle('body--dark', t === 'dark'); }, tema);
      await page.locator('[data-mr-equipo] .mr-puerto').first().waitFor({ state: 'attached', timeout: 150000 });
      await page.waitForTimeout(5000);
      // Equipos cuyo nombre se ve y recibe el clic.
      const visibles = () => page.evaluate(() => [...document.querySelectorAll('[data-mr-equipo]')].flatMap((e) => {
        const n = e.querySelector('.mr-placa-equipo__nombre'), r = n?.getBoundingClientRect();
        if (!r || !r.width) return [];
        const x = r.left + Math.min(12, r.width / 2), y = r.top + r.height / 2;
        return n.contains(document.elementFromPoint(x, y)) ? [{ id: Number(e.dataset.mrEquipo), x, y, puertos: e.querySelectorAll('[data-puerto]').length }] : [];
      }).sort((a, b) => b.puertos - a.puertos));
      const lista = await visibles();
      if (!lista.length) throw new Error('ningún equipo a la vista');
      const t0 = Date.now();
      if (!NUEVO) {
        await page.mouse.dblclick(lista[0].x, lista[0].y);
        await page.locator('.mr-acerca__puerto').first().waitFor({ timeout: 60000 });
        console.log(P(`abrir equipo (antes, pantalla aparte): ${Date.now() - t0} ms`));
        await foto('1abierto');
        await ctx.close();
        continue;
      }
      await page.mouse.click(lista[0].x, lista[0].y);
      const panel = page.locator('.mr-acerca--rack');
      await panel.locator('.mr-acerca__puerto').first().waitFor({ timeout: 60000 });
      console.log(P(`desplegar equipo: ${Date.now() - t0} ms`));
      await page.waitForTimeout(800);
      const caja = await panel.boundingBox();
      const fila = await page.locator(`[data-mr-equipo="${lista[0].id}"]`).boundingBox();
      punto(P('1 desplegado debajo de su renglón'), caja.y >= fila.y + fila.height - 3 && Math.abs(caja.x - fila.x) < 40 && caja.width >= 480 && caja.width <= 740,
        `panel ${Math.round(caja.x)},${Math.round(caja.y)} ${Math.round(caja.width)}×${Math.round(caja.height)} · renglón ${Math.round(fila.x)},${Math.round(fila.y + fila.height)}`);
      const texto = (await panel.innerText()).replace(/\s+/g, ' ');
      punto(P('2 puertos, conexiones y material, sin «Volver al site»'), /Conexiones de este equipo/.test(texto) && /Material de este equipo:/.test(texto) && !/Volver al site/.test(texto), texto.slice(0, 200));
      await foto('1desplegado');
      // Puerto ocupado (si lo hay) o el primero: enciende y apaga.
      const ocupado = panel.locator('.mr-acerca__puerto--ocupado');
      const puerto = (await ocupado.count()) ? ocupado.first() : panel.locator('.mr-acerca__puerto').first();
      const encendidos = () => panel.locator('.mr-acerca__lampara--on').count();
      const antes = await encendidos();
      await puerto.locator('.mr-acerca__num').click();
      await page.waitForFunction((n) => document.querySelectorAll('.mr-acerca--rack .mr-acerca__lampara--on').length > n, antes, { timeout: 30000 }).catch(() => {});
      const despues = await encendidos();
      await foto('2ruta');
      await puerto.locator('.mr-acerca__num').click();
      await page.waitForTimeout(2500);
      punto(P('3 clic enciende la ruta y otro clic la apaga'), despues > antes && (await encendidos()) === antes, `${antes} → ${despues} → ${await encendidos()}`);
      await panel.locator('.mr-acerca__ampliar').click();
      const grande = page.locator('.mr-acerca:not(.mr-acerca--rack)');
      await grande.locator('.mr-acerca__puerto').first().waitFor({ timeout: 60000 });
      punto(P('4 «Ampliar» abre la pantalla grande'), (await panel.count()) === 0, 'pantalla grande visible');
      await foto('3ampliado');
      await grande.locator('.mr-acerca__barra button', { hasText: 'Cerrar' }).click();
      await panel.locator('.mr-acerca__puerto').first().waitFor({ timeout: 60000 });
      punto(P('5 al cerrar la grande vuelve desplegado'), (await grande.count()) === 0, 'panel de vuelta');
      await panel.locator('.mr-acerca__cerrar').click();
      await page.waitForTimeout(500);
      punto(P('6 «cerrar» lo quita'), (await panel.count()) === 0, `${await panel.count()} paneles`);
      const dos = await visibles();
      if (dos.length > 1) {
        await page.mouse.click(dos[0].x, dos[0].y);
        await panel.waitFor({ timeout: 30000 });
        const otro = (await visibles()).find((e) => e.id !== dos[0].id);
        if (otro) await page.mouse.click(otro.x, otro.y);
        await page.waitForTimeout(2500);
        punto(P('7 uno abierto a la vez'), !!otro && (await panel.count()) === 1, `${await panel.count()} panel · segundo equipo ${otro ? 'tocado' : 'tapado'}`);
        await foto('4otro');
      }
      punto(P('8 sin errores ni escrituras'), !errores.length, `errores ${JSON.stringify(errores)} · escrituras abortadas ${JSON.stringify(abortadas)}`);
    } catch (e) {
      punto(P('recorrido'), false, e.message.split('\n')[0]);
      await foto('error').catch(() => {});
    }
    await ctx.close();
  }
  await browser.close();
  process.exit(fallas ? 1 : 0);
})();
