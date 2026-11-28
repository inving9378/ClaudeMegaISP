// #2183 — unidades libres marcadas en un rack: marcar, redimensionar, quitar + Deshacer y un equipo que entra en ellas.
// Solo DEV y SIN ESCRIBIR: «unidades-libres» y «mover-rack» se SIMULAN en el navegador; otra escritura se aborta.
// BUNDLE=<app.js> es obligatorio (prueba la rama). ANCHOS / TEMAS recortan la matriz.
// Uso: BUNDLE=public/js/app.js node deploy/circuito/medicion/unidades-libres-rack.cjs <site> <rackA> <rackB> <equipoDeB>
const { chromium } = require('/var/www/megaisp/node_modules/playwright');
const fs = require('fs');
const [site, rackA, rackB, otro] = process.argv.slice(2).map(Number);
if (!otro || !process.env.BUNDLE) { console.error('Uso: BUNDLE=<app.js> <site> <rackA> <rackB> <equipoDeB>'); process.exit(2); }
const OUT = '/home/meganet/circuito/capturas-unidades-libres';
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
    const errores = [], escrituras = [], abortadas = [];
    let bloques = [], serie = 0, altoOtro = 1;
    page.on('pageerror', (e) => errores.push(e.message.slice(0, 160)));
    await page.route(/\/js\/app\.js(\?|$)/, (rt) => rt.fulfill({ path: process.env.BUNDLE, contentType: 'application/javascript' }));
    await page.route('**/mapa-red/api/**', async (rt) => {
      const q = rt.request(), u = new URL(q.url()).pathname, metodo = q.method(), b = JSON.parse(q.postData() || '{}');
      const l = u.match(/\/unidades-libres(?:\/(\d+))?$/);
      if (l) {
        if (metodo !== 'GET') escrituras.push({ metodo, ...b });
        if (metodo === 'POST') bloques.push({ id: ++serie, ...b });
        if (metodo === 'PUT') bloques = bloques.map((x) => (x.id === Number(l[1]) ? { ...x, ...b } : x));
        if (metodo === 'DELETE') bloques = bloques.filter((x) => x.id !== Number(l[1]));
        return rt.fulfill({ json: { ok: true, unidades: bloques } });
      }
      const m = u.match(/\/equipos\/(\d+)\/mover-rack$/);
      if (m) {
        escrituras.push({ metodo: 'MOVER', ...b });
        let recortadas = [];
        if (b.restaurar_libres) bloques = b.restaurar_libres.map((x) => ({ id: ++serie, ...x }));
        else {
          // Igual que el servidor: el equipo que entra se come esas U del bloque.
          const fin = b.rack_u + altoOtro - 1;
          bloques = bloques.flatMap((x) => {
            const f = x.unidad_inicial + x.cantidad - 1;
            if (x.rack_id !== b.rack_id || fin < x.unidad_inicial || b.rack_u > f) return [x];
            recortadas.push({ rack_id: x.rack_id, unidad_inicial: x.unidad_inicial, cantidad: x.cantidad, etiqueta: x.etiqueta });
            return [[x.unidad_inicial, b.rack_u - 1], [fin + 1, f]].filter(([i, z]) => z >= i).map(([i, z]) => ({ ...x, id: ++serie, unidad_inicial: i, cantidad: z - i + 1 }));
          });
        }
        return rt.fulfill({ json: { ok: true, equipos: [{ id: Number(m[1]), parent_id: b.rack_id, rack_u: b.rack_u, alto_u: altoOtro }], antes: { rack_id: rackB, rack_u: 1 }, libres_recortadas: recortadas, unidades_libres: bloques } });
      }
      if (metodo === 'GET' || /\/layers\/configuration\/\d+$|preferencias/.test(u)) return rt.continue();
      abortadas.push(`${metodo} ${u}`);
      return rt.abort();
    });
    const foto = (n) => page.screenshot({ path: `${OUT}/${tag}-${n}.png` });
    const equipo = (id) => page.locator(`[data-mr-equipo="${id}"]`);
    const rack = (id) => page.locator(`[data-mr-caja="rack-${id}"]`);
    const marcadas = () => rack(rackA).locator('.mr-marcada');
    const textos = async () => (await marcadas().allInnerTexts()).map((t) => t.trim()).join(' | ');
    const pie = () => rack(rackA).locator('.mr-bastidor__pie').innerText();
    const dlg = page.locator('.mr-unidades');
    // El lienzo tiene zoom: la altura de una U se mide en pantalla sobre el propio bloque.
    const segundaU = async () => { const b = marcadas().first(), r = await b.boundingBox(); return r.y + r.height / parseInt(await b.innerText(), 10) + 1; };
    const aviso = page.locator('.mr-aviso');
    try {
      await page.goto(`http://192.168.105.11/mapa-red?nodo=network:${site}&abrir=configuracion`, { waitUntil: 'domcontentloaded', timeout: 150000 });
      const pestana = page.getByText('Dispositivos y conexiones', { exact: true }).first();
      await pestana.waitFor({ state: 'visible', timeout: 150000 });
      await pestana.click();
      await page.evaluate((t) => { document.documentElement.setAttribute('data-layout-mode', t); document.body.setAttribute('data-layout-mode', t); document.body.classList.toggle('body--dark', t === 'dark'); }, tema);
      await equipo(otro).locator('.mr-puerto').first().waitFor({ state: 'attached', timeout: 150000 });
      await page.waitForTimeout(5000);
      const [a, z] = (await equipo(otro).locator('.mr-placa-equipo__rango').innerText()).replace('U', '').split('–').map((t) => parseInt(t, 10));
      altoOtro = (z || a) - a + 1;
      const pieAntes = await pie();

      // 1: marcar desde la franja de U libres
      const n = altoOtro + 2;
      await rack(rackA).locator('.mr-libres__marcar').last().dispatchEvent('click');
      await dlg.waitFor({ timeout: 15000 });
      await dlg.getByLabel('Cuántas U').fill(String(n));
      await dlg.getByText('Ventilación', { exact: true }).click();
      await foto('1dialogo');
      await dlg.getByRole('button', { name: 'Guardar' }).click();
      await page.waitForTimeout(1500);
      punto(P('1 marcar: bloque rayado con etiqueta y cuenta en el pie'), (await textos()) === `${n} U libres · Ventilación` && (await pie()).includes(`${n} U marcadas`), `${await textos()} · ${pieAntes} → ${await pie()}`);
      const estilo = await marcadas().first().evaluate((e) => `${getComputedStyle(e).borderTopStyle} ${getComputedStyle(e).backgroundImage.slice(0, 25)}`);
      punto(P('2 rayado y borde punteado'), /dashed repeating-linear/.test(estilo), estilo);
      await marcadas().first().evaluate((e) => e.scrollIntoView({ block: 'center' }));
      await foto('2marcado');

      // 3: redimensionar (y un valor que no cabe no deja guardar)
      await marcadas().first().dispatchEvent('click');
      await dlg.waitFor({ timeout: 15000 });
      await dlg.getByLabel('Cuántas U').fill('99');
      const bloqueado = await dlg.getByRole('button', { name: 'Guardar' }).isDisabled();
      await foto('3no-cabe');
      await dlg.getByLabel('Cuántas U').fill(String(n + 1));
      await dlg.getByRole('button', { name: 'Guardar' }).click();
      await page.waitForTimeout(1500);
      punto(P('3 redimensionar; lo que no cabe no se guarda'), bloqueado && (await textos()) === `${n + 1} U libres · Ventilación`, await textos());

      // 4: quitar y Deshacer
      await marcadas().first().dispatchEvent('click');
      await dlg.getByRole('button', { name: 'Quitar' }).click();
      await page.waitForTimeout(1200);
      const sin = await marcadas().count();
      await aviso.getByRole('button', { name: 'Deshacer' }).click();
      await page.waitForTimeout(1200);
      punto(P('4 quitar y Deshacer'), sin === 0 && (await textos()) === `${n + 1} U libres · Ventilación`, `sin bloques: ${sin} · ${await textos()}`);

      // 5: un equipo entra en las unidades libres
      await equipo(otro).evaluate((e) => e.scrollIntoView({ block: 'center', inline: 'nearest' }));
      await page.waitForTimeout(600);
      const caja = await equipo(otro).boundingBox();
      const asa = await equipo(otro).locator('.mr-placa-equipo__nombre').boundingBox();
      const origen = await rack(rackB).boundingBox();
      const x0 = asa.x + 8, y0 = asa.y + asa.height / 2;
      await page.mouse.move(x0, y0);
      await page.mouse.down();
      await page.mouse.move(x0 + 12, y0 + 8, { steps: 4 });
      await page.waitForTimeout(700);
      let destino = await rack(rackA).boundingBox();
      let meta = await segundaU();
      const sobra = y0 + (meta - caja.y) - (page.viewportSize().height - 160);
      if (sobra > 0) {
        await rack(rackA).evaluate((e, px) => {
          for (let p = e.parentElement; p; p = p.parentElement) {
            if (/auto|scroll/.test(getComputedStyle(p).overflowY) && p.scrollHeight > p.clientHeight) return void (p.scrollTop += px);
          }
          document.scrollingElement.scrollTop += px;
        }, sobra + 100);
        await page.waitForTimeout(500);
        meta = await segundaU();
      }
      await page.mouse.move(x0 + (destino.x - origen.x), y0 + (meta - caja.y), { steps: 20 });
      await page.waitForTimeout(700);
      const rec = await page.evaluate(() => { const e = document.querySelector('.mr-destino'); return e && { texto: e.innerText.trim(), no: e.classList.contains('mr-destino--no') }; });
      await foto('4arrastre');
      await page.mouse.up();
      await page.waitForTimeout(2000);
      const m = escrituras.filter((e) => e.metodo === 'MOVER').pop();
      const suma = (await marcadas().allInnerTexts()).reduce((t, x) => t + parseInt(x, 10), 0);
      punto(P('5 el equipo entra en el hueco y éste se reduce'), !!rec && !rec.no && !!m && m.rack_id === rackA && suma === n + 1 - altoOtro, `${JSON.stringify(rec)} · ${JSON.stringify(m)} · quedan ${await textos()}`);
      await foto('5dentro');
      await aviso.getByRole('button', { name: 'Deshacer' }).click();
      await page.waitForTimeout(2000);
      const d = escrituras.filter((e) => e.metodo === 'MOVER').pop();
      punto(P('6 Deshacer devuelve equipo y hueco'), d.restaurar_libres?.length === 1 && (await textos()) === `${n + 1} U libres · Ventilación`, `${JSON.stringify(d)} · ${await textos()}`);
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
