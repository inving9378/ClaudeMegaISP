// #2158 — hilo ↔ puerto en el site: marcas, recuadro, «ya conectado completo», parejas y tiempo de la vista trasera.
// SOLO LECTURA: toda petición que escriba se corta (solo pasan configuration, preferencias y la vista previa).
// BUNDLE=<app.js> mide una rama sin mezclar; PUENTE=1 atiende ducto-lineas y la vista previa con el PHP del worktree.
// Sin BUNDLE mide lo publicado («antes»): solo tiempos y marcas. VUELTAS=3 repite el cambio a «Atrás».
// Uso: node deploy/circuito/medicion/hilos-puerto.cjs <site> <equipo> <cableEnElEquipo> [url]
// Requiere la sesión compartida del 80 (prueba_admin). Solo DEV.
const { chromium } = require('/var/www/megaisp/node_modules/playwright');
const fs = require('fs');
const { execFile } = require('child_process');
const [site, equipo, cable, url] = process.argv.slice(2);
const base = (url || 'http://192.168.105.11').replace(/\/$/, '');
if (!site || !equipo || !cable) { console.error('Uso: <site> <equipo> <cableId> [url]'); process.exit(2); }
const OUT = '/home/meganet/circuito/capturas-hilos-puerto';
fs.mkdirSync(OUT, { recursive: true });
const NUEVO = !!process.env.BUNDLE;
let fallas = 0;
const punto = (n, ok, det) => { if (!ok) fallas++; console.log(`${ok ? 'PASA ' : 'FALLA'} ${n} — ${det}`); };

(async () => {
  const browser = await chromium.launch();
  for (const w of (process.env.ANCHOS || '1366,1920').split(',').map(Number)) for (const tema of (process.env.TEMAS || 'light,dark').split(',')) {
    const tag = `${w}-${tema}`;
    const P = (n) => `[${tag}] ${n}`;
    const ctx = await browser.newContext({ storageState: '/home/meganet/circuito/sesion-80/prueba_admin.json', viewport: { width: w, height: 900 } });
    const page = await ctx.newPage();
    const errores = [];
    page.on('pageerror', (e) => errores.push(e.message));
    await page.route('**/mapa-red/api/**', (rt) => (rt.request().method() === 'GET' || /\/layers\/configuration\/\d+$|preferencias|\/conexion-trasera\/previsualizar$/.test(rt.request().url())) ? rt.continue() : rt.abort());
    if (NUEVO) await page.route(/\/js\/app\.js(\?|$)/, (rt) => rt.fulfill({ path: process.env.BUNDLE, contentType: 'application/javascript' }));
    const pedidas = [];
    page.on('request', (q) => { if (q.url().includes('/ducto-lineas')) pedidas.push(q.url()); });
    if (process.env.PUENTE) await page.route(/\/mapa-red\/api\/layers\/\d+\/(ducto-lineas|conexion-trasera\/previsualizar)(\?.*)?$/, (rt) => {
      const rq = rt.request(), u = new URL(rq.url());
      execFile('php', [`${__dirname}/puente-rama.php`], { maxBuffer: 20e6 }, (err, out) => {
        try { const r = JSON.parse(out); rt.fulfill({ status: r.status, contentType: 'application/json', body: r.body }); }
        catch (e) { console.log('puente falló: ' + (err?.message || out).slice(0, 300)); rt.abort(); }
      }).stdin.end(JSON.stringify({ metodo: rq.method(), uri: u.pathname + u.search, cuerpo: rq.postData() }));
    });
    try {
      await page.goto(`${base}/mapa-red?nodo=network:${site}&abrir=configuracion`, { waitUntil: 'domcontentloaded', timeout: 200000 });
      const pestana = page.getByText('Dispositivos y conexiones', { exact: true }).first();
      await pestana.waitFor({ state: 'visible', timeout: 200000 });
      await pestana.click();
      await page.evaluate((t) => { document.documentElement.setAttribute('data-layout-mode', t); document.body.setAttribute('data-layout-mode', t); document.body.classList.toggle('body--dark', t === 'dark'); }, tema);
      const caja = page.locator(`[data-mr-equipo="${equipo}"]`);
      await caja.locator('.mr-puerto').first().waitFor({ state: 'attached', timeout: 200000 });
      await page.waitForTimeout(6000);
      // Tiempo de abrir la vista trasera: del clic a dos cuadros pintados con los puertos ya cambiados.
      const tiempos = [];
      for (let v = 0; v < Number(process.env.VUELTAS || 3); v++) {
        for (const cara of ['Atrás', 'Frente']) {
          const ms = await page.evaluate((c) => new Promise((ok) => {
            const b = [...document.querySelectorAll('.mr-herramientas .q-btn-toggle button')].find((x) => x.textContent.trim() === c);
            const t = performance.now();
            b.click();
            requestAnimationFrame(() => requestAnimationFrame(() => setTimeout(() => ok(Math.round(performance.now() - t)), 0)));
          }), cara);
          if (cara === 'Atrás') tiempos.push(ms);
          await page.waitForTimeout(1500);
        }
      }
      console.log(P(`vista trasera (ms por vuelta): ${tiempos.join(', ')} · ducto-lineas pedida ${pedidas.length} veces`));
      await page.locator('.mr-herramientas .q-btn-toggle button', { hasText: 'Atrás' }).first().click();
      await page.waitForTimeout(2500);
      await caja.evaluate((e) => e.scrollIntoView({ block: 'center', inline: 'center' }));
      await page.waitForTimeout(800);
      const marcas = await caja.evaluate((e) => ({ marcas: e.querySelectorAll('.mr-puerto__hilo').length, ocupados: e.querySelectorAll('.mr-puerto--ocupado').length, puertos: e.querySelectorAll('.mr-puerto').length, colores: [...e.querySelectorAll('.mr-puerto__hilo')].slice(0, 3).map((m) => getComputedStyle(m).backgroundColor) }));
      punto(P('1 doce puertos con marca de color'), marcas.marcas === 12 && marcas.ocupados === 12, JSON.stringify(marcas));
      await page.screenshot({ path: `${OUT}/${NUEVO ? 'despues' : 'antes'}-${tag}-1atras.png` });
      if (NUEVO) {
        const ocupado = caja.locator('.mr-puerto--con-hilo').nth(2);
        await ocupado.hover({ force: true });
        const titulo = await ocupado.getAttribute('title');
        punto(P('2 recuadro con cable, buffer e hilo'), /· buffer 1 · hilo 3/.test(titulo || ''), titulo);
        await ocupado.dispatchEvent('click');
        await page.waitForTimeout(800);
        const detalle = (await page.locator('.mr-bastidor__detalle').first().innerText().catch(() => '')).replace(/\s+/g, ' ');
        punto(P('3 tocar un puerto ocupado: origen y Desconectar'), /buffer 1 · hilo 3/.test(detalle) && /Desconectar/.test(detalle), detalle);
        await page.screenshot({ path: `${OUT}/despues-${tag}-2detalle.png` });
        await caja.screenshot({ path: `${OUT}/despues-${tag}-2equipo.png` });
        await page.locator('.mr-bastidor__detalle button').last().dispatchEvent('click');
        // 4. Cable ya conectado completo: se elige en el ducto y se abre su previsualización.
        await page.locator(`.mr-ducto [data-cable="${cable}"] .mr-ducto__toque`).first().dispatchEvent('click');
        await page.waitForTimeout(1500);
        const resaltados = await caja.locator('.mr-puerto--resaltado').count();
        punto(P('4 cable elegido en el ducto resalta sus puertos'), resaltados === 12, `${resaltados} resaltados`);
        await page.screenshot({ path: `${OUT}/despues-${tag}-3ducto.png` });
        await page.locator('button[aria-label="Conectar cable completo"]').dispatchEvent('click');
        const panel = page.locator('.mr-pcc');
        await panel.waitFor({ state: 'visible', timeout: 10000 });
        await panel.locator('select').selectOption(String(equipo)).catch(async () => { await panel.locator('select').selectOption({ index: 1 }); });
        await panel.locator('.mr-pcc__liga').waitFor({ timeout: 30000 });
        const texto = (await panel.innerText()).replace(/\s+/g, ' ');
        const apagado = await panel.locator('.mr-pcc__btn--si').isDisabled();
        punto(P('5 ya conectado completo: mensaje, razón y botón apagado'), /ya está conectado completo \(12 de 12 hilos\)/.test(texto) && /No queda ningún hilo/.test(texto) && !/no existen|Se saltan/.test(texto) && apagado, texto);
        await page.screenshot({ path: `${OUT}/despues-${tag}-4completo.png` });
        // Desde #2161 los cables de entrada solo se conectan por Atrás: el panel ya no se ofrece en Frente,
        // así que «Ver dónde» se pulsa sin salir de Atrás (antes el guion cambiaba a Frente primero).
        await panel.locator('.mr-pcc__liga').click();
        await page.waitForTimeout(2000);
        const vista = await caja.locator('.mr-puerto--resaltado').count();
        punto(P('6 «Ver dónde» lleva atrás y resalta'), vista === 12 && (await page.locator('.mr-bastidor__pie').first().innerText()).includes('trasera'), `${vista} resaltados`);
        await page.screenshot({ path: `${OUT}/despues-${tag}-5verdonde.png` });
        // 7. Previsualización con hilos libres: lista de parejas (el primer cable del ducto que tenga libres).
        let parejas = 0;
        for (const toque of await page.locator('.mr-ducto__toque').all()) {
          await panel.locator('button[aria-label="Cerrar"]').click().catch(() => {});
          await toque.dispatchEvent('click'); await page.waitForTimeout(1200);
          const boton = page.locator('button[aria-label="Conectar cable completo"]');
          if (!(await boton.count()) || !(await boton.isEnabled())) continue;
          await boton.dispatchEvent('click');
          await panel.waitFor({ state: 'visible', timeout: 10000 });
          for (const o of await panel.locator('select option:not([disabled])').evaluateAll((x) => x.map((e, i) => i + 1))) {
            await panel.locator('select').selectOption({ index: o }); await page.waitForTimeout(3500);
            parejas = await panel.locator('.mr-pcc__lista--pares li').count();
            if (parejas) break;
          }
          if (parejas) break;
        }
        const primera = parejas ? await panel.locator('.mr-pcc__lista--pares li').first().innerText() : 'ningún cable con hilos libres que quepa';
        punto(P('7 previsualización lista las parejas hilo → puerto'), parejas > 0, `${parejas} parejas · ${primera}`);
        await page.screenshot({ path: `${OUT}/despues-${tag}-6parejas.png` });
        await panel.locator('button[aria-label="Cerrar"]').click().catch(() => {});
        // 8. Vista de detalle del equipo.
        // #2221: el equipo se despliega en el rack; la vista de detalle es «Ampliar».
        await page.locator(`[data-mr-equipo="${equipo}"] .mr-placa-equipo__nombre`).dispatchEvent('click');
        await page.locator('.mr-acerca--rack .mr-acerca__ampliar').click({ timeout: 60000 });
        await page.locator('.mr-acerca__conectado').first().waitFor({ timeout: 60000 });
        const enDetalle = await page.locator('.mr-acerca__conectado').count();
        punto(P('8 vista de detalle con las marcas'), enDetalle === 12, `${enDetalle} marcas`);
        await page.locator('.mr-acerca__puerto--ocupado').first().click();
        await page.waitForTimeout(800);
        const lado = (await page.locator('.mr-acerca__lado').innerText()).replace(/\s+/g, ' ').slice(0, 260);
        punto(P('8b origen y Desconectar en el detalle'), /Conectado a: .*buffer 1 · hilo 1/.test(lado) && /Desconectar hilo/i.test(lado), lado);
        await page.screenshot({ path: `${OUT}/despues-${tag}-7acercamiento.png` });
      }
      punto(P('sin errores de página'), errores.length === 0, errores.slice(0, 3).join(' | ') || 'ninguno');
    } catch (e) {
      punto(P('recorrido'), false, e.message.split('\n').slice(0, 3).join(' '));
      await page.screenshot({ path: `${OUT}/error-${tag}.png` }).catch(() => {});
    }
    await ctx.close();
  }
  await browser.close();
  console.log(`${fallas} falla(s) · capturas en ${OUT}`);
  process.exit(fallas ? 1 : 0);
})();
