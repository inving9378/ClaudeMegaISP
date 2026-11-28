// #2161 — conexiones por vista y «los cables de entrada se conectan por Atrás».
// SOLO LECTURA: toda petición que escriba se corta (solo pasan configuration, preferencias y la vista previa).
// BUNDLE=<app.js> prueba una rama sin mezclar. Requiere la sesión compartida del 80 (prueba_admin). Solo DEV.
// Uso: node deploy/circuito/medicion/vista-conexiones.cjs <site> <organizador> [url]
const { chromium } = require('/var/www/megaisp/node_modules/playwright');
const fs = require('fs');
const [site, equipo, url] = process.argv.slice(2);
const base = (url || 'http://192.168.105.11').replace(/\/$/, '');
if (!site || !equipo) { console.error('Uso: <site> <organizador> [url]'); process.exit(2); }
const OUT = '/home/meganet/circuito/capturas-vista-conexiones';
fs.mkdirSync(OUT, { recursive: true });
const AVISO = 'Los cables de entrada se conectan por Atrás';
let fallas = 0;
const punto = (n, ok, det) => { if (!ok) fallas++; console.log(`${ok ? 'PASA ' : 'FALLA'} ${n} — ${det}`); };

(async () => {
  const browser = await chromium.launch();
  for (const tema of (process.env.TEMAS || 'light,dark').split(',')) {
    const w = Number(process.env.ANCHO || 1366);
    const P = (n) => `[${w}-${tema}] ${n}`;
    const ctx = await browser.newContext({ storageState: '/home/meganet/circuito/sesion-80/prueba_admin.json', viewport: { width: w, height: 900 } });
    const page = await ctx.newPage();
    const errores = [], escrituras = [];
    page.on('pageerror', (e) => errores.push(e.message));
    await page.route('**/mapa-red/api/**', (rt) => {
      const q = rt.request();
      if (q.method() === 'GET' || /\/layers\/configuration\/\d+$|preferencias|\/conexion-trasera\/previsualizar$/.test(q.url())) return rt.continue();
      escrituras.push(`${q.method()} ${new URL(q.url()).pathname}`);
      return rt.abort();
    });
    if (process.env.BUNDLE) await page.route(/\/js\/app\.js(\?|$)/, (rt) => rt.fulfill({ path: process.env.BUNDLE, contentType: 'application/javascript' }));
    const foto = (n) => page.screenshot({ path: `${OUT}/${w}-${tema}-${n}.png` });
    const trazos = () => page.$$eval('.map-connections-overlay path', (x) => x.map((p) => p.getAttribute('d') || '').filter((d) => d.length > 5));
    const repetidos = (a, b) => a.filter((d) => b.includes(d)).length;
    const vista = async (c) => {
      await page.locator('.mr-herramientas .q-btn-toggle button', { hasText: c }).first().click();
      await page.waitForTimeout(3000);
    };
    try {
      await page.goto(`${base}/mapa-red?nodo=network:${site}&abrir=configuracion`, { waitUntil: 'domcontentloaded', timeout: 200000 });
      const pestana = page.getByText('Dispositivos y conexiones', { exact: true }).first();
      await pestana.waitFor({ state: 'visible', timeout: 200000 });
      await pestana.click();
      await page.evaluate((t) => { document.documentElement.setAttribute('data-layout-mode', t); document.body.setAttribute('data-layout-mode', t); document.body.classList.toggle('body--dark', t === 'dark'); }, tema);
      const caja = page.locator(`[data-mr-equipo="${equipo}"]`);
      await caja.locator('.mr-puerto').first().waitFor({ state: 'attached', timeout: 200000 });
      await page.waitForTimeout(5000);
      // 1-3. Líneas por vista.
      await vista('Frente');
      const boton = page.locator('button[aria-label="Ver conexiones"]').first();
      if (await boton.count()) await boton.click();
      await page.waitForTimeout(8000);
      const frente = await trazos();
      await foto('1frente-lineas');
      await vista('Atrás');
      const atras = await trazos();
      await foto('2atras-lineas');
      punto(P('1 Frente → Atrás sin líneas de Frente'), frente.length > 0 && repetidos(atras, frente) === 0, `frente ${frente.length} trazos · atrás ${atras.length} · repetidos ${repetidos(atras, frente)}`);
      await vista('Frente');
      const otra = await trazos();
      punto(P('2 Atrás → Frente sin líneas de Atrás'), otra.length > 0 && repetidos(otra, atras) === 0, `frente ${otra.length} trazos · repetidos de atrás ${repetidos(otra, atras)}`);
      await vista('Atrás');
      await caja.evaluate((e) => e.scrollIntoView({ block: 'end', inline: 'end' }));
      await page.waitForTimeout(1500);
      const movido = await trazos();
      punto(P('3 al mover el lienzo en Atrás no vuelven las de Frente'), repetidos(movido, frente) === 0, `${movido.length} trazos`);
      // 4. Frente: «Conectar cable completo» avisa y «Ir a Atrás» conserva el cable.
      await vista('Frente');
      const completo = page.locator('button[aria-label="Conectar cable completo"]');
      // El primer cable del ducto que todavía tenga hilos libres.
      let toque = null;
      for (const t of await page.locator('.mr-ducto__toque').all()) {
        await t.dispatchEvent('click');
        await page.waitForTimeout(1500);
        if ((await completo.count()) && (await completo.isEnabled())) { toque = t; break; }
      }
      if (!toque) throw new Error('ningún cable del site tiene hilos libres');
      await completo.dispatchEvent('click');
      await page.getByText(AVISO).first().waitFor({ timeout: 10000 });
      punto(P('4 Conectar cable completo en Frente: aviso, sin panel'), (await page.locator('.mr-pcc').count()) === 0, AVISO);
      await foto('3aviso');
      await page.getByRole('button', { name: /Ir a Atrás/ }).click();
      await page.waitForTimeout(2500);
      const pie = await page.locator('.mr-bastidor__pie').first().innerText();
      punto(P('5 «Ir a Atrás» cambia la vista y conserva el cable'), pie.includes('trasera') && (await completo.count()) === 1, `${pie.trim().slice(0, 60)} · bandera ${await completo.count()}`);
      await foto('4tras-ir-atras');
      await vista('Frente');
      if (!(await completo.count())) await toque.dispatchEvent('click');
      await page.waitForTimeout(1500);
      // 6. Frente: arrastrar el cable sobre un organizador.
      await caja.evaluate((e) => e.scrollIntoView({ block: 'center', inline: 'center' }));
      await page.waitForTimeout(1000);
      // Se jala la punta del primer buffer o hilo de la bandera que todavía se pueda jalar.
      let linea = null;
      for (const pt of await page.locator('.mr-band__punto').all()) {
        const antes = await pt.boundingBox();
        if (!antes) continue;
        await page.mouse.move(antes.x + antes.width / 2, antes.y + antes.height / 2);
        await page.mouse.down();
        await page.mouse.move(antes.x + 60, antes.y + 60, { steps: 4 });
        const jala = await page.locator('.mr-casc__linea').count();
        await page.keyboard.press('Escape');
        await page.mouse.up();
        await page.waitForTimeout(300);
        if (jala) { linea = antes; break; }
      }
      if (!linea) throw new Error('la bandera no tiene ninguna punta que se pueda jalar');
      const hasta = await caja.boundingBox();
      await page.mouse.move(linea.x + linea.width / 2, linea.y + linea.height / 2);
      await page.mouse.down();
      await page.mouse.move(hasta.x + hasta.width / 2, hasta.y + hasta.height / 2, { steps: 15 });
      await page.waitForTimeout(800);
      const cursor = await page.evaluate(() => ({ prohibido: document.body.classList.contains('mr-punta-prohibida'), cursor: getComputedStyle(document.body).cursor, ok: document.querySelectorAll('.mr-equipo--punta-ok, .mr-puerto--punta-ok').length }));
      await foto('5arrastre');
      await page.mouse.up();
      await page.waitForTimeout(1200);
      punto(P('6 arrastre en Frente: cursor no permitido y nada válido'), cursor.prohibido && cursor.cursor === 'not-allowed' && cursor.ok === 0, JSON.stringify(cursor));
      punto(P('7 al soltar: aviso con «Ir a Atrás»'), (await page.getByText(AVISO).count()) > 0 && (await page.getByRole('button', { name: /Ir a Atrás/ }).count()) === 1 && (await page.locator('.mr-pcc').count()) === 0, `${await page.getByText(AVISO).count()} aviso(s)`);
      await foto('6soltar');
      punto(P('8 ninguna escritura pedida'), escrituras.length === 0, escrituras.join(', ') || 'ninguna');
      punto(P('sin errores de página'), errores.length === 0, errores.slice(0, 3).join(' | ') || 'ninguno');
    } catch (e) {
      punto(P('recorrido'), false, e.message.split('\n').slice(0, 3).join(' '));
      await foto('error').catch(() => {});
    }
    await ctx.close();
  }
  await browser.close();
  console.log(`${fallas} falla(s) · capturas en ${OUT}`);
  process.exit(fallas ? 1 : 0);
})();
