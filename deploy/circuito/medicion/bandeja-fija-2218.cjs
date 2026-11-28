// #2218 — bandeja de llegada fija en Atrás, líneas hilo → puerto y ruta encendida con color por conector.
// Solo DEV y SIN ESCRIBIR: conectar y desasignar se SIMULAN en el navegador; cualquier otra escritura se aborta.
// El cable <cableLibre> se sirve sin conexiones. UPC=1 sirve los puertos de organizador como SC/UPC (solo en el navegador).
// SOLO_OLT=1 salta los pasos 3–8 (para correr el tramo de la OLT dentro del límite de tiempo).
// Uso: BUNDLE=<app.js> [ANCHOS=1366] [TEMAS=light] node deploy/circuito/medicion/bandeja-fija-2218.cjs <site> <cableLibre>
const { chromium } = require('/var/www/megaisp/node_modules/playwright');
const [site, libre] = process.argv.slice(2);
if (!site || !libre || !process.env.BUNDLE) { console.error('Uso: BUNDLE=<app.js> … <site> <cableLibre>'); process.exit(2); }
const OUT = '/home/meganet/circuito/capturas-2218';
const VERDE = 'rgb(46, 158, 68)', AZUL = 'rgb(30, 136, 229)';
let fallas = 0;
const punto = (n, ok, det) => { if (!ok) fallas++; console.log(`${ok ? 'PASA ' : 'FALLA'} ${n} — ${det}`); };
(async () => {
  const browser = await chromium.launch();
  for (const w of (process.env.ANCHOS || '1366,1920').split(',').map(Number)) for (const tema of (process.env.TEMAS || 'light,dark').split(',')) {
    const upc = !!process.env.UPC, tag = `${w}-${tema}${upc ? '-upc' : ''}`, P = (n) => `[${tag}] ${n}`;
    const ctx = await browser.newContext({ storageState: '/home/meganet/circuito/sesion-80/prueba_admin.json', viewport: { width: w, height: w === 1366 ? 768 : 1000 } });
    const page = await ctx.newPage();
    const errores = [], simuladas = [], abortadas = [], puestos = new Map(), hilos = new Map();
    let ducto = null;
    page.on('pageerror', (e) => errores.push(e.message.slice(0, 160)));
    await page.route(/\/js\/app\.js(\?|$)/, (rt) => rt.fulfill({ path: process.env.BUNDLE, contentType: 'application/javascript' }));
    await page.route('**/mapa-red/api/**', async (rt) => {
      const q = rt.request(), u = new URL(q.url()).pathname;
      if (/\/ducto-lineas$/.test(u)) {
        const j = await (await rt.fetch({ timeout: 120000 })).json();
        const c = j.cables.find((x) => x.cable_id === Number(libre));
        const sueltos = new Set(c.conexiones.map((k) => k.puerto_id));
        c.conexiones = [...puestos.values()];
        const usados = new Set(c.conexiones.map((x) => x.puerto_id));
        j.traseros = j.traseros.map((t) => (usados.has(t.id) ? { ...t, ocupado: true } : sueltos.has(t.id) ? { ...t, ocupado: false } : t));
        ducto = j;
        return rt.fulfill({ json: j });
      }
      if (u.endsWith(`/cables/${libre}/hilos`)) {
        const res = await rt.fetch({ timeout: 120000 });
        const j = await res.json();
        Object.values(j.buffers).flat().forEach((h) => hilos.set(h.id, h));
        return rt.fulfill({ response: res, json: j });
      }
      if (upc && /\/layers\/configuration\/\d+$/.test(u)) {
        const res = await rt.fetch({ timeout: 120000 });
        return rt.fulfill({ response: res, body: (await res.text()).replace(/"conector_tipo":(null|"[a-z_]*")/g, '"conector_tipo":"sc_upc"') });
      }
      if (q.method() === 'GET' || /\/layers\/configuration\/\d+$|preferencias|\/previsualizar$/.test(u)) return rt.continue();
      const b = JSON.parse(q.postData() || '{}');
      if (/\/conexion-trasera$/.test(u)) {
        simuladas.push({ ruta: 'conectar', ...b });
        const h = hilos.get(b.hilo_id);
        const par = { hilo_id: h.id, tubo: h.buffer, hilo: h.numero, puerto_id: b.puerto_inicial_id, puerto: '1' };
        puestos.set(h.id, { ...par, origen: 'lienzo', equipo_id: b.equipo_id, equipo: 'Organizador', aviso: null, fusion_db: 0.1, fusion_estimada: true });
        return rt.fulfill({ json: { conectados: 1, pares: [par] } });
      }
      if (/\/asignaciones\/desasignar$/.test(u)) {
        simuladas.push({ ruta: 'desasignar', ...b });
        b.hilo_ids.forEach((id) => puestos.delete(id));
        return rt.fulfill({ json: { desasignados: b.hilo_ids.length } });
      }
      abortadas.push(`${q.method()} ${u}`);
      return rt.abort();
    });
    const foto = (n) => page.screenshot({ path: `${OUT}/${tag}-${n}.png` });
    try {
      await page.goto(`http://192.168.105.11/mapa-red?nodo=network:${site}&abrir=configuracion`, { waitUntil: 'domcontentloaded', timeout: 150000 });
      const pestana = page.getByText('Dispositivos y conexiones', { exact: true }).first();
      await pestana.waitFor({ state: 'visible', timeout: 150000 });
      await pestana.click();
      await page.evaluate((t) => { document.documentElement.setAttribute('data-layout-mode', t); document.body.setAttribute('data-layout-mode', t); document.body.classList.toggle('body--dark', t === 'dark'); }, tema);
      await page.locator('[data-mr-equipo] .mr-puerto').first().waitFor({ state: 'attached', timeout: 150000 });
      await page.waitForTimeout(4000);
      const t0 = Date.now();
      await page.locator('.mr-herramientas .q-btn-toggle button', { hasText: 'Atrás' }).first().click();
      const bandeja = page.locator('.mr-bll');
      await bandeja.waitFor({ state: 'visible', timeout: 30000 });
      console.log(P(`Atrás → bandeja visible: ${Date.now() - t0} ms`));
      await bandeja.locator('.mr-bll__buffer').first().waitFor({ timeout: 60000 });
      punto(P('1 bandeja fija sin arrastrar y sin formulario viejo'), simuladas.length === 0 && (await page.locator('.leo').count()) === 0, (await bandeja.locator('.mr-bll__cab').innerText()).replace(/\n/g, ' · '));
      // Cable libre: se elige en la bandeja.
      const selector = bandeja.locator('select[aria-label="Cable que llega"]');
      if (await selector.count()) await selector.selectOption(libre);
      await page.waitForTimeout(2000);
      const buffer = bandeja.locator('.mr-bll__buffer').first();
      if ((await buffer.getAttribute('aria-pressed')) !== 'true') await buffer.click();
      const filas = bandeja.locator('.mr-bll__hilo');
      punto(P('2 hilos libres y título una vez'), (await filas.count()) === 12 && /libre/.test(await filas.first().innerText()) && (await bandeja.locator('.mr-bll__rotulo').count()) === 1, `${await filas.count()} hilos`);
      // Un puerto trasero libre que se vea y reciba el clic (sin desplazar el lienzo: movería el diálogo).
      const caja = await page.evaluate((libres) => {
        for (const e of document.querySelectorAll('[data-mr-equipo]')) {
          for (const n of e.querySelectorAll('.mr-puerto[id]')) {
            const id = Number(n.id.split('-').pop()), r = n.getBoundingClientRect();
            if (libres.includes(id) && r.width && n.contains(document.elementFromPoint(r.left + r.width * 0.25, r.top + r.height * 0.75))) return { equipo: Number(e.dataset.mrEquipo), puerto: id };
          }
        }
        return null;
      }, ducto.traseros.filter((t) => !t.ocupado).map((t) => t.id));
      if (!caja) throw new Error('ningún puerto trasero libre a la vista');
      const puerto = page.locator(`[data-mr-equipo="${caja.equipo}"] .mr-puerto[id$="-${caja.puerto}"]`);
      const tocar = async (loc) => { const r = await loc.boundingBox(); await page.mouse.click(r.x + r.width * 0.25, r.y + r.height * 0.75); };
      const arrastrar = async (fila) => {
        const a = await fila.boundingBox(), z = await puerto.boundingBox();
        await page.mouse.move(a.x + 20, a.y + a.height / 2); await page.mouse.down();
        await page.mouse.move(z.x + z.width * 0.25, z.y + z.height * 0.75, { steps: 12 }); await page.mouse.up();
        await page.waitForTimeout(3000);
      };
      const boton = page.locator('.mr-encender-ruta').first();
      if (!process.env.SOLO_OLT) {
      await arrastrar(filas.nth(0));
      punto(P('3 arrastrar un hilo lo coloca'), simuladas.length === 1 && simuladas[0].puerto_inicial_id === caja.puerto && !!simuladas[0].hilo_id, JSON.stringify(simuladas[0] || await bandeja.locator('.mr-bll__guia').innerText()));
      const linea = page.locator('[data-linea-bandeja^="h"]').first();
      await linea.waitFor({ state: 'attached', timeout: 15000 }).catch(() => {});
      const borde = (await linea.count()) ? await linea.locator('.mr-bll-lineas__borde').evaluate((e) => getComputedStyle(e).stroke) : null;
      punto(P(`4 línea hilo → puerto en ${upc ? 'azul' : 'verde'}`), borde === (upc ? AZUL : VERDE), String(borde));
      await foto('1colocado');
      await arrastrar(filas.nth(1));
      const aviso = await bandeja.locator('.mr-bll__guia').innerText();
      punto(P('5 puerto ocupado avisa y no escribe'), /ocupado/i.test(aviso) && simuladas.length === 1, aviso);
      // Encender desde el puerto trasero.
      await tocar(puerto);
      await boton.waitFor({ timeout: 10000 });
      const rotulo = (await boton.innerText()).trim();
      await boton.click();
      await page.waitForTimeout(6000);
      const on = await page.evaluate(() => ({ ducto: [...document.querySelectorAll('.mr-dp__ruta')].map((e) => getComputedStyle(e).stroke), texto: [...document.querySelectorAll('.mr-dp__conector')].map((e) => e.textContent), bandeja: document.querySelectorAll('.mr-bll-lineas__on').length }));
      punto(P('6 encender puerto trasero: ducto → puerto y bandeja'), on.ducto.includes(upc ? AZUL : VERDE) && on.texto.includes(upc ? 'UPC' : 'APC') && on.bandeja > 0, `${rotulo} · ${JSON.stringify({ n: on.ducto.length, ...on, ducto: [...new Set(on.ducto)], texto: [...new Set(on.texto)] })}`);
      await foto('2encendido');
      await boton.click();
      await page.waitForTimeout(1500);
      punto(P('7 apagar quita el mismo trazo'), (await page.locator('.mr-dp__ruta').count()) === 0 && (await page.locator('.mr-bll-lineas__on').count()) === 0, `${await page.locator('.mr-dp__ruta').count()} tramos encendidos`);
      await bandeja.locator('.mr-bll__liga').first().click();
      await page.waitForTimeout(2500);
      punto(P('8 Deshacer por hilo'), simuladas.length === 2 && simuladas[1].ruta === 'desasignar', JSON.stringify(simuladas[1]));
      }
      // Puerto de OLT cuya ruta llegue a un puerto con hilo.
      const olt = await page.evaluate(async ([ids, conHilo]) => {
        for (let i = 0; i < Math.min(ids.length, 60); i += 10) {
          const r = await Promise.all(ids.slice(i, i + 10).map(async (id) => [id, await (await fetch(`/mapa-red/api/rutas-encendidas/puerto/${id}`, { headers: { Accept: 'application/json' } })).json()]));
          const hay = r.find(([, j]) => (j.puertos || []).some((p) => conHilo.includes(p.id)));
          if (hay) return hay[0];
        }
        return null;
      }, [await page.evaluate(() => [...document.querySelectorAll('.mr-puerto[id^="olt-"], [data-mr-equipo] .mr-puerto[id*="olt"]')].map((n) => Number(n.id.split('-').pop()))), ducto.cables.flatMap((c) => c.conexiones.map((k) => k.puerto_id)).filter(Boolean)]);
      console.log(P(`9 puerto de OLT elegido: ${olt}`));
      if (!olt) console.log(P('9 OMITIDO: ningún puerto de OLT visible en Atrás llega a un puerto con hilo'));
      else {
        const po = page.locator(`.mr-puerto[id$="-${olt}"]`).first();
        await po.dispatchEvent('click'); // la bandeja puede tapar la boca de la OLT a este zoom
        await boton.waitFor({ state: 'attached', timeout: 10000 });
        await boton.dispatchEvent('click');
        await page.waitForTimeout(8000);
        const n = await page.locator('.mr-dp__ruta').count();
        punto(P('9 encender puerto de OLT llega a la salida del ducto'), n > 0, `puerto ${olt}: ${n} tramos ducto → puerto, ${await page.locator('.mr-cable--fija').count()} trazos de salto`);
        await foto('3olt');
        // El salto frontal solo se dibuja en Frente: se mira allí y se regresa a Atrás.
        const cara = (t) => page.locator('.mr-herramientas .q-btn-toggle button', { hasText: t }).first().click();
        await cara('Frente');
        await page.waitForTimeout(5000);
        // Las conexiones nacen ocultas y una oculta no se dibuja (tampoco encendida): se muestran y se vuelven a ocultar.
        const ver = page.getByRole('button', { name: /Ver conexiones/ }).first();
        const mostradas = await ver.count();
        if (mostradas) { await ver.click(); await page.waitForTimeout(7000); }
        const saltos = await page.locator('.mr-cable--fija').count();
        punto(P('9b en Frente, con las conexiones a la vista, se ilumina el salto de la OLT'), saltos > 0, `${saltos} trazos de salto`);
        await foto('4frente');
        if (mostradas) { await page.getByRole('button', { name: /Ocultar conexiones/ }).first().click(); await page.waitForTimeout(2000); }
        await cara('Atrás');
        await bandeja.waitFor({ state: 'visible', timeout: 30000 });
        await page.waitForTimeout(3000);
        if (!(await boton.count())) await po.dispatchEvent('click');
        await boton.waitFor({ state: 'attached', timeout: 10000 });
        await boton.dispatchEvent('click');
        await page.waitForTimeout(1500);
        punto(P('10 apagar OLT'), (await page.locator('.mr-dp__ruta').count()) === 0, 'sin trazo');
      }
      await bandeja.locator('.mr-bll__btn:not(.mr-bll__colocar-btn)').click();
      await page.locator('.mr-pcc').waitFor({ state: 'visible', timeout: 15000 });
      punto(P('11 «Conectar cable completo» sigue'), (await bandeja.count()) === 0 && simuladas.length === (process.env.SOLO_OLT ? 0 : 2), 'panel abierto sin escribir');
      punto(P('ninguna otra escritura'), abortadas.length === 0, abortadas.join(', ') || 'ninguna');
      punto(P('sin errores de página'), errores.length === 0, errores.slice(0, 3).join(' | ') || 'ninguno');
    } catch (e) {
      punto(P('recorrido'), false, e.message.split('\n').slice(0, 3).join(' '));
      await foto('error').catch(() => {});
    }
    await page.unrouteAll({ behavior: 'ignoreErrors' });
    await ctx.close();
  }
  await browser.close();
  console.log(`${fallas} falla(s) · capturas en ${OUT}`);
  process.exit(fallas ? 1 : 0);
})();
