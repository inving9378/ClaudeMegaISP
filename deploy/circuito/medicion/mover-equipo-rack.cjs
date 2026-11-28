// #2182 — mover un equipo entre racks del site: diálogo «Mover a otro rack», arrastre con recuadro de destino,
// «no cabe» sin escribir, reordenar en el mismo rack y Deshacer.
// Solo DEV y SIN ESCRIBIR: «mover-rack» se SIMULA en el navegador; cualquier otra escritura se aborta.
// BUNDLE=<app.js> es obligatorio (prueba la rama). ANCHOS / TEMAS recortan la matriz.
// Uso: BUNDLE=public/js/app.js node deploy/circuito/medicion/mover-equipo-rack.cjs <site> <rackA> <rackB> <equipoChicoDeA> <equipoDeB>
const { chromium } = require('/var/www/megaisp/node_modules/playwright');
const fs = require('fs');
const [site, rackA, rackB, chico, otro] = process.argv.slice(2).map(Number);
if (!otro || !process.env.BUNDLE) { console.error('Uso: BUNDLE=<app.js> <site> <rackA> <rackB> <equipoChicoDeA> <equipoDeB>'); process.exit(2); }
const OUT = '/home/meganet/circuito/capturas-mover-equipo';
fs.mkdirSync(OUT, { recursive: true });
let fallas = 0;
const punto = (n, ok, det) => { if (!ok) fallas++; console.log(`${ok ? 'PASA ' : 'FALLA'} ${n} — ${det}`); };

(async () => {
  const browser = await chromium.launch();
  for (const w of (process.env.ANCHOS || '1366,1920').split(',').map(Number)) for (const tema of (process.env.TEMAS || 'light,dark').split(',')) {
    const tag = `${w}-${tema}`;
    const P = (n) => `[${tag}] ${n}`;
    const ctx = await browser.newContext({ storageState: '/home/meganet/circuito/sesion-80/prueba_admin.json', viewport: { width: w, height: w === 1366 ? 768 : 1000 } });
    const page = await ctx.newPage();
    const errores = [], movidas = [], abortadas = [];
    const lugares = new Map(); // equipo → {parent_id, rack_u} según la pantalla (para responder «antes»)
    page.on('pageerror', (e) => errores.push(e.message.slice(0, 160)));
    await page.route(/\/js\/app\.js(\?|$)/, (rt) => rt.fulfill({ path: process.env.BUNDLE, contentType: 'application/javascript' }));
    await page.route('**/mapa-red/api/**', async (rt) => {
      const q = rt.request(), u = new URL(q.url()).pathname;
      const m = u.match(/\/equipos\/(\d+)\/mover-rack$/);
      if (m) {
        const b = JSON.parse(q.postData() || '{}'), id = Number(m[1]);
        const antes = lugares.get(id);
        movidas.push({ id, ...b });
        lugares.set(id, { parent_id: b.rack_id, rack_u: b.rack_u });
        return rt.fulfill({ json: { ok: true, equipos: [{ id, parent_id: b.rack_id, rack_u: b.rack_u, alto_u: antes.alto_u }].map((e) => (lugares.get(id).alto_u = antes.alto_u, e)), antes: { rack_id: antes.parent_id, rack_u: antes.rack_u } } });
      }
      if (q.method() === 'GET' || /\/layers\/configuration\/\d+$|preferencias/.test(u)) return rt.continue();
      abortadas.push(`${q.method()} ${u}`);
      return rt.abort();
    });
    const foto = (n) => page.screenshot({ path: `${OUT}/${tag}-${n}.png` });
    const equipo = (id) => page.locator(`[data-mr-equipo="${id}"]`);
    const rack = (id) => page.locator(`[data-mr-caja="rack-${id}"]`);
    const enRack = async (id) => Number((await equipo(id).evaluate((e) => e.closest('[data-mr-caja]').dataset.mrCaja)).split('-')[1]);
    const rango = (id) => equipo(id).locator('.mr-placa-equipo__rango').innerText();
    const anotar = async (id) => {
      const [u, f] = (await rango(id)).replace('U', '').split('–').map((t) => parseInt(t, 10));
      lugares.set(id, { parent_id: await enRack(id), rack_u: u, alto_u: (f || u) - u + 1 });
    };
    /** Arrastra la cabecera de `id` hasta que su orilla de arriba caiga en la de `meta()` (se mide ya con las franjas abiertas). */
    const arrastrar = async (id, rackDestino, meta) => {
      await equipo(id).evaluate((e) => e.scrollIntoView({ block: 'center', inline: 'nearest' }));
      await page.waitForTimeout(600);
      const caja = await equipo(id).boundingBox();
      const asa = await equipo(id).locator('.mr-placa-equipo__nombre').boundingBox();
      const origen = await rack(await enRack(id)).boundingBox();
      const x0 = asa.x + 8, y0 = asa.y + asa.height / 2;
      await page.mouse.move(x0, y0);
      await page.mouse.down();
      await page.mouse.move(x0 + 12, y0 + 8, { steps: 4 });
      await page.waitForTimeout(700);
      const destino = await rack(rackDestino).boundingBox();
      let y = await meta(caja);
      // Cerca de la orilla el lienzo se desplaza solo y el destino se corre: primero se lleva a media pantalla.
      const alto = page.viewportSize().height;
      const sobra = y0 + (y - caja.y) - (alto - 160);
      if (sobra > 0) {
        await rack(rackDestino).evaluate((e, px) => {
          for (let n = e.parentElement; n; n = n.parentElement) {
            if (/auto|scroll/.test(getComputedStyle(n).overflowY) && n.scrollHeight > n.clientHeight) return void (n.scrollTop += px);
          }
          document.scrollingElement.scrollTop += px;
        }, sobra + 100);
        await page.waitForTimeout(500);
        // El componente ya cuenta lo desplazado: el puntero va a donde se ve ahora el destino.
        y = await meta(caja);
      }
      await page.mouse.move(x0 + (destino.x - origen.x), y0 + (y - caja.y), { steps: 20 });
      await page.waitForTimeout(700);
    };
    const recuadro = () => page.evaluate(() => {
      const e = document.querySelector('.mr-destino');
      if (!e) return null;
      const s = getComputedStyle(e);
      return { texto: e.innerText.trim(), borde: `${s.borderTopStyle} ${s.borderTopColor}`, no: e.classList.contains('mr-destino--no') };
    });
    const aviso = async () => ((await page.locator('.mr-aviso').count()) ? (await page.locator('.mr-aviso').innerText()).replace(/\s+/g, ' ') : '');
    try {
      await page.goto(`http://192.168.105.11/mapa-red?nodo=network:${site}&abrir=configuracion`, { waitUntil: 'domcontentloaded', timeout: 150000 });
      const pestana = page.getByText('Dispositivos y conexiones', { exact: true }).first();
      await pestana.waitFor({ state: 'visible', timeout: 150000 });
      await pestana.click();
      await page.evaluate((t) => { document.documentElement.setAttribute('data-layout-mode', t); document.body.setAttribute('data-layout-mode', t); document.body.classList.toggle('body--dark', t === 'dark'); }, tema);
      await equipo(chico).locator('.mr-puerto').first().waitFor({ state: 'attached', timeout: 150000 });
      await page.waitForTimeout(5000);
      await anotar(chico);
      await anotar(otro);
      const inicio = { rack: await enRack(chico), u: await rango(chico) };
      const puertos = await equipo(chico).locator('.mr-puerto').count();

      // 1-3: diálogo y Deshacer
      await equipo(chico).locator('[aria-label="Mover a otro rack"]').dispatchEvent('click');
      const dlg = page.locator('.mr-mover');
      await dlg.waitFor({ timeout: 15000 });
      await dlg.locator('.q-select').nth(0).click();
      await page.locator('.q-menu .q-item').nth(1).click();
      await page.waitForTimeout(500);
      await dlg.locator('.q-select').nth(1).click();
      await page.waitForTimeout(500);
      const opcion = page.locator('.q-menu .q-item').first();
      const textoOpcion = await opcion.innerText();
      await opcion.click();
      await page.waitForTimeout(400);
      await foto('1dialogo');
      await dlg.getByRole('button', { name: 'Mover' }).click();
      await page.waitForTimeout(2000);
      punto(P('1 diálogo: mueve al rack elegido con sus puertos'), movidas.length === 1 && (await enRack(chico)) === movidas[0].rack_id && movidas[0].rack_id !== inicio.rack && (await equipo(chico).locator('.mr-puerto').count()) === puertos, `${textoOpcion} → ${JSON.stringify(movidas[0])}`);
      await foto('2movido');
      punto(P('2 aviso con Deshacer'), /quedó en/.test(await aviso()) && /Deshacer/.test(await aviso()), await aviso());
      await page.locator('.mr-aviso').getByRole('button', { name: 'Deshacer' }).click();
      await page.waitForTimeout(2000);
      punto(P('3 Deshacer regresa a su rack y U'), movidas.length === 2 && (await enRack(chico)) === inicio.rack && (await rango(chico)) === inicio.u, `${await rango(chico)} · ${JSON.stringify(movidas[1])}`);

      // 4: no cabe → recuadro rojo, sin escritura
      const antes = movidas.length;
      await arrastrar(otro, rackA, async () => (await equipo(chico).boundingBox()).y + 2);
      const rojo = await recuadro();
      await foto('3no-cabe');
      await page.mouse.up();
      await page.waitForTimeout(1200);
      punto(P('4 sin lugar: recuadro rojo, avisa y no mueve'), !!rojo?.no && movidas.length === antes && (await enRack(otro)) === rackB && /No se movió/.test(await aviso()), `${JSON.stringify(rojo)} · ${await aviso()}`);

      // 5: arrastre a U libres de otro rack
      const libres = async (id) => (await rack(id).locator('.mr-libres__franja').count());
      const franjas = await libres(rackA);
      let metaTexto = '';
      await arrastrar(otro, rackA, async () => {
        const u = rack(rackA).locator('.mr-libres__u').first();
        metaTexto = await u.innerText();
        return (await u.boundingBox()).y + 1;
      });
      const azul = await recuadro();
      await foto('4arrastre');
      await page.mouse.up();
      await page.waitForTimeout(2000);
      const m5 = movidas[movidas.length - 1];
      punto(P('5 arrastre: recuadro punteado azul y cae en esas U'), !!azul && !azul.no && /dashed rgb\(30, 136, 229\)/.test(azul.borde) && movidas.length === antes + 1 && m5.rack_id === rackA && `U${m5.rack_u}` === metaTexto.trim() && (await enRack(otro)) === rackA, `meta ${metaTexto} · ${JSON.stringify(azul)} · ${JSON.stringify(m5)}`);
      punto(P('6 las franjas vuelven a quedar cerradas'), (await page.locator('.mr-libres__u').count()) === 0, `${franjas} franjas en el rack`);
      await foto('5soltado');
      await page.locator('.mr-herramientas [aria-label="Deshacer"]').click();
      await page.waitForTimeout(2000);
      punto(P('7 Deshacer de la barra regresa el equipo'), (await enRack(otro)) === rackB, await rango(otro));

      // 8: reordenar en el mismo rack (bajar a U libres)
      const n = movidas.length;
      await arrastrar(chico, rackA, async () => (await rack(rackA).locator('.mr-libres__u').nth(1).boundingBox()).y + 1);
      await foto('6mismo-rack');
      await page.mouse.up();
      await page.waitForTimeout(2000);
      const m8 = movidas[movidas.length - 1];
      punto(P('8 reordenar en el mismo rack'), movidas.length === n + 1 && m8.rack_id === rackA && (await rango(chico)).startsWith(`U${m8.rack_u}`) && m8.rack_u > 1, `${await rango(chico)} · ${JSON.stringify(m8)}`);
    } catch (e) {
      punto(P('recorrido'), false, e.message.split('\n')[0]);
      await foto('error').catch(() => {});
    }
    punto(P('sin errores de página ni escrituras ajenas'), errores.length === 0 && abortadas.length === 0, `${errores.join(' | ') || 'sin errores'} · abortadas: ${abortadas.join(', ') || 'ninguna'}`);
    await ctx.close();
  }
  await browser.close();
  console.log(fallas ? `${fallas} FALLA(S)` : 'TODO PASA');
  process.exit(fallas ? 1 : 0);
})();
