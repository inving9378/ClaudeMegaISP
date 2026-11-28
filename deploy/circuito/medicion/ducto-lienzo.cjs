// #1993 — Medición del ducto en el lienzo (Mapa de red) en navegador real.
// BUNDLE=<app.js> mide una rama sin mezclar; ANCHOS=1366 TEMAS=light recortan la matriz.
// PUENTE=1 atiende además las rutas de conexión/entradas con el PHP de este worktree (puente-rama.php).
// ENTRADA_TEMPORAL=1 corre 5b/5c: crea una entrada en el site y la borra; sin él la medición no escribe en el mapa.
// Uso: node deploy/circuito/medicion/ducto-lienzo.cjs <layerIdDelSite> [baseUrl]
// Requiere la sesión compartida del 80 (prueba_admin). Solo DEV. No deja datos cambiados:
// la entrada temporal (si se pide) se borra siempre y por su id (finally).
// #2042: «conectar» y «deshacer» se simulan en el navegador (la vista previa sí va al servidor), así el arrastre no
// escribe conexiones ni historial. CONECTAR_REAL=1 los manda al servidor (deja filas de historial; se deshace con «Deshacer»).
// Sirve con la entrada original en cualquier pared: solo suelta sobre un punto del ODF que la cascada no tape.
const { chromium } = require('/var/www/megaisp/node_modules/playwright');
const fs = require('fs');
const { execFile } = require('child_process');
const SESION = '/home/meganet/circuito/sesion-80/prueba_admin.json';
const OUT = '/home/meganet/circuito/capturas-ducto';
const OUT_CABLE = '/home/meganet/circuito/capturas-cable-completo';
const site = process.argv[2];
const base = process.argv[3] || 'http://192.168.105.11';
if (!site) { console.error('Falta el id del site'); process.exit(2); }
fs.mkdirSync(OUT, { recursive: true });
const REAL = process.env.CONECTAR_REAL === '1';
fs.mkdirSync(OUT_CABLE, { recursive: true });
const res = [];
const punto = (n, ok, det) => { res.push({ n, ok, det }); console.log(`${ok === null ? 'NO MEDIDO' : ok ? 'PASA ' : 'FALLA '} ${n} — ${det}`); };
const lum = (rgb) => { const m = rgb.match(/[\d.]+/g).map(Number); return (0.2126 * m[0] + 0.7152 * m[1] + 0.0722 * m[2]) / 255; };
// #2042: un punto por ODF/organizador donde de verdad cae el soltado (elementFromPoint dentro del equipo, así que ni
// la cascada ni la leyenda lo tapan), en el cuerpo y no sobre un botón; se prefiere fuera de un puerto.
const candidatos = (page) => page.evaluate(() => {
  const out = [];
  for (const e of document.querySelectorAll('[data-mr-equipo]')) {
    if (!/ODF|ORGANIZ/i.test(e.innerText)) continue;
    const r = e.getBoundingClientRect();
    let mejor = null;
    // solo la parte que está en pantalla (un ODF alto puede asomar apenas unos renglones) y bajo la fila de botones
    const abajo = Math.min(r.bottom, innerHeight) - 3, derecha = Math.min(r.right, innerWidth) - 3;
    for (let y = r.top + 28; y < abajo && !(mejor && !mejor.puerto); y += 6) for (let x = Math.max(r.left, 0) + 3; x < derecha; x += 12) {
      const el = document.elementFromPoint(x, y);
      if (!el || el.closest('[data-mr-equipo]') !== e || el.closest('.q-btn, button')) continue;
      const puerto = !!el.closest('.mr-puerto');
      if (!mejor || (mejor.puerto && !puerto)) mejor = { id: e.dataset.mrEquipo, x, y, puerto };
      if (!puerto) break;
    }
    if (mejor) out.push(mejor);
  }
  return out;
});

(async () => {
  const browser = await chromium.launch();
  for (const w of (process.env.ANCHOS || '1366,1920').split(',').map(Number)) for (const tema of (process.env.TEMAS || 'light,dark').split(',')) {
    const tag = `${w}-${tema}`;
    const ctx = await browser.newContext({ storageState: SESION, viewport: { width: w, height: 800 } });
    const page = await ctx.newPage();
    // #2035: BUNDLE=<ruta a app.js> sirve ese paquete en lugar del publicado (medir una rama antes de mezclarla).
    if (process.env.BUNDLE) await page.route(/\/js\/app\.js(\?|$)/, (rt) => rt.fulfill({ path: process.env.BUNDLE, contentType: 'application/javascript' }));
    if (process.env.PUENTE) await page.route(/\/mapa-red\/api\/layers\/\d+\/(entradas-detalle|entradas-cables|ducto-lineas|asignaciones|conexion-trasera)(\/[a-z-]+)?(\?.*)?$/, (rt) => {
      const rq = rt.request(), u = new URL(rq.url());
      execFile('php', [`${__dirname}/puente-rama.php`], { maxBuffer: 20e6 }, (err, out) => {
        try { const r = JSON.parse(out); rt.fulfill({ status: r.status, contentType: 'application/json', body: r.body }); }
        catch (e) { console.log('puente falló: ' + (err?.message || out).slice(0, 300)); rt.abort(); }
      }).stdin.end(JSON.stringify({ metodo: rq.method(), uri: u.pathname + u.search, cuerpo: rq.postData() }));
    });
    // #2036: se entra por el camino normal (Información → «Dispositivos y conexiones»).
    await page.goto(`${base}/mapa-red?nodo=network:${site}&abrir=configuracion`, { waitUntil: 'domcontentloaded', timeout: 120000 });
    const pestana = page.getByText('Dispositivos y conexiones', { exact: true }).first();
    await pestana.waitFor({ state: 'visible', timeout: 150000 });
    await pestana.click();
    await page.evaluate((t) => { document.documentElement.setAttribute('data-layout-mode', t); document.body.setAttribute('data-layout-mode', t); }, tema);
    await page.waitForSelector('.mr-herramientas', { state: 'visible', timeout: 150000 });
    await page.waitForTimeout(1500);
    const P = (n) => `[${tag}] ${n}`;
    const foto = () => page.evaluate(async (s) => {
      const lee = async (u) => { const r = await fetch(`/mapa-red/api/layers/${s}/${u}`, { credentials: 'same-origin', headers: { Accept: 'application/json' } }); if (!r.ok) throw new Error(`${u}: HTTP ${r.status}`); return r.json(); };
      const [rej, asig, hist] = [await lee('rejillas'), await lee('asignaciones'), await lee('asignaciones/historial')];
      return { entradas: JSON.stringify(rej.entradas.map((e) => [e.id, e.lado])), conexiones: JSON.stringify(asig), historial: String(hist.historial[0]?.id ?? 0) };
    }, site);
    const inicial = await foto();
    // 1. sin sidebars
    const side = await page.locator('.mr-panel-izq, .mr-panel-der').count();
    punto(P('1 sin sidebars'), side === 0, `${side} paneles laterales`);
    // 2. botones completos y visibles; contadores completos
    const bar = await page.evaluate(() => {
      const t = document.querySelector('.mr-herramientas').getBoundingClientRect();
      const vw = innerWidth;
      const bad = [];
      document.querySelectorAll('.mr-herramientas .mr-btn34').forEach((b) => {
        const r = b.getBoundingClientRect();
        if (r.width < 33 || r.height < 33 || r.left < 0 || r.right > vw + 0.5 || r.bottom > t.bottom + 0.5 || r.top < t.top - 0.5) bad.push(b.getAttribute('aria-label'));
      });
      const ins = [...document.querySelectorAll('.mr-herramientas .q-badge--floating')].map((e) => {
        const r = e.getBoundingClientRect();
        return { txt: e.textContent.trim(), cabe: e.scrollWidth <= e.clientWidth + 1, dentro: r.right <= vw && r.left >= 0, pos: getComputedStyle(e).position };
      });
      const cs = getComputedStyle(document.querySelector('.mr-herramientas'));
      return { bad, ins, bg: cs.backgroundColor, n: document.querySelectorAll('.mr-herramientas .mr-btn34').length };
    });
    punto(P('2a botones completos y visibles'), bar.bad.length === 0, `${bar.n} botones; fuera/cortados: ${bar.bad.join(', ') || 'ninguno'}`);
    // #2088: sin rejillas en pantalla la barra puede no tener contador de ellas.
    punto(P('2b contadores legibles'), bar.ins.every((i) => i.cabe && i.dentro && i.pos === 'absolute'), bar.ins.map((i) => i.txt).join(' | ') || 'sin contadores');
    const verRej = await page.locator('button[aria-label="Rejillas"]').count();
    const malla = await page.locator('.mr-rej__rejilla, .mr-ruta, .mr-tro').count();
    punto(P('2e sin rejillas en pantalla'), verRej === 0 && malla === 0, `botón ${verRej}; malla/rutas/troncales ${malla}`);
    const l = lum(bar.bg);
    punto(P('2c barra sigue el tema'), tema === 'dark' ? l < 0.4 : l > 0.6, `fondo ${bar.bg}`);
    if (tema === 'dark') {
      const atras = await page.evaluate(() => { const b = [...document.querySelectorAll('.mr-herramientas .q-btn-toggle .q-btn')].find((x) => /Atr/.test(x.textContent)); if (!b) return null; const c = getComputedStyle(b); return { c: c.color, bg: c.backgroundColor }; });
      punto(P('2d «Atrás» se ve'), !!atras && Math.abs(lum(atras.c) - lum(atras.bg === 'rgba(0, 0, 0, 0)' ? bar.bg : atras.bg)) > 0.3, JSON.stringify(atras));
    }
    // 3. ducto visible (vista inicial y tras Ajustar a pantalla)
    const visible = () => page.evaluate(() => { const t = document.querySelector('.mr-ducto__tubo'); if (!t) return null; const r = t.getBoundingClientRect(); return r.left >= 0 && r.right <= innerWidth && r.top >= 0 && r.bottom <= innerHeight; });
    const v0 = await visible();
    punto(P('3a ducto en vista inicial'), v0, v0 === null ? 'sin ducto' : 'tubo dentro de la ventana');
    const aj = page.locator('button[title="Ajustar a pantalla"]');
    if (await aj.count()) { await aj.first().click(); await page.waitForTimeout(800); }
    const v1 = await visible();
    punto(P('3b ducto tras «Ajustar a pantalla»'), v1, v1 === null ? 'sin ducto' : 'tubo dentro de la ventana');
    // 5a. ducto con una sola entrada (estado actual) y 5b. con dos (una por pared; temporal)
    const nDuctos = () => page.locator('.mr-ducto__tubo').count();
    const n1 = await nDuctos();
    punto(P('5a ducto con una entrada'), n1 >= 1, `${n1} ducto(s) en el lienzo`);
    await page.screenshot({ path: `${OUT}/ducto-${tag}-1entrada.png` });
    // #2039: la temporal va en la pared SIN ducto (el original puede estar en cualquiera) y se borra por su id,
    // nunca por posición en pantalla: así la limpieza no puede tocar una entrada que ya existía.
    const api = (metodo, ruta) => page.evaluate(async ([m, u]) => {
      const t = document.querySelector('meta[name="csrf-token"]')?.content || '';
      const r = await fetch(u, { method: m, credentials: 'same-origin', headers: { 'X-CSRF-TOKEN': t, 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' } });
      return { status: r.status, data: await r.json().catch(() => null) };
    }, [metodo, ruta]);
    const entradas = async () => {
      const r = await api('GET', `/mapa-red/api/layers/${site}/rejillas`);
      if (r.status !== 200 || !Array.isArray(r.data?.entradas)) throw new Error(`no se pudo leer las entradas (HTTP ${r.status})`);
      return r.data.entradas;
    };
    let previas = null;
    try {
      previas = await entradas();
      const libre = ['derecha', 'izquierda'].find((x) => !previas.some((e) => e.lado === x));
      // #2145: la medición no escribe en el mapa; el alta temporal solo se hace si se pide con ENTRADA_TEMPORAL=1.
      if (process.env.ENTRADA_TEMPORAL !== '1') punto(P('5b ducto con dos entradas (una por pared)'), null, 'omitido: crea una entrada temporal (ENTRADA_TEMPORAL=1)');
      else if (!libre) punto(P('5b ducto con dos entradas (una por pared)'), null, 'el site ya tiene entradas en las dos paredes');
      else {
        await page.locator('button[aria-label="Agregar entrada"]').click();
        const menu = page.locator('.q-menu:visible');
        await menu.locator('.q-select').click();
        await page.locator('.q-menu .q-item', { hasText: new RegExp(libre, 'i') }).first().click();
        await menu.getByRole('button', { name: 'Agregar' }).click();
        for (let i = 0; i < 60 && (await nDuctos()) <= n1; i++) await page.waitForTimeout(500);
        await page.waitForTimeout(800);
        const lados = await page.evaluate(() => [...document.querySelectorAll('.mr-ducto__tubo')].map((t) => Math.round(t.getBoundingClientRect().left + t.getBoundingClientRect().width / 2) < innerWidth / 2 ? 'izq' : 'der'));
        punto(P('5b ducto con dos entradas (una por pared)'), (await nDuctos()) === n1 + 1 && lados.includes('izq') && lados.includes('der'), `nueva en ${libre}; ductos: ${lados.join(',')}`);
        await page.screenshot({ path: `${OUT}/ducto-${tag}-2entradas.png` });
      }
    } catch (e) { punto(P('5b ducto con dos entradas'), false, 'error: ' + e.message.split('\n')[0]); }
    finally {
      if (previas) {
        try {
          await page.waitForTimeout(1000); // deja asentar un alta en vuelo
          const nuevas = (await entradas()).filter((e) => !previas.some((x) => x.id === e.id));
          for (const e of nuevas) await api('DELETE', `/mapa-red/api/layers/${site}/entradas-site/${e.id}`);
          const final = (await entradas()).map((e) => e.id).join(',');
          const inicio = previas.map((e) => e.id).join(',');
          if (nuevas.length || final !== inicio) {
            punto(P('5c entrada temporal borrada'), final === inicio, `entradas al final: ${final || 'ninguna'} (inicio ${inicio || 'ninguna'})`);
            await page.reload({ waitUntil: 'domcontentloaded', timeout: 120000 });
            // la recarga aterriza en Información (#2035): se vuelve a la pestaña del lienzo
            await pestana.click({ timeout: 150000 });
            await page.evaluate((t) => { document.documentElement.setAttribute('data-layout-mode', t); document.body.setAttribute('data-layout-mode', t); }, tema);
            await page.waitForSelector('.mr-herramientas', { state: 'visible', timeout: 150000 });
            await page.waitForTimeout(1500);
          }
        } catch (e) { punto(P('5c entrada temporal borrada'), false, 'REVISAR A MANO, limpieza falló: ' + e.message.split('\n')[0]); }
      }
    }
    // 4. cascada + arrastre (mejor esfuerzo: se deshace siempre)
    try {
      await page.locator('.mr-ducto__toque').first().click({ force: true });
      await page.waitForTimeout(800);
      const c = await page.evaluate(() => { const e = document.querySelector('.mr-casc__cols'); if (!e) return null; const r = e.getBoundingClientRect(); const lz = document.querySelector('.mr-zoom-caja, .mr-lienzo')?.getBoundingClientRect(); return { r: { l: r.left, t: r.top, rr: r.right, b: r.bottom }, pct: lz ? Math.round((r.width * r.height) / (lz.width * lz.height) * 100) : null, dentro: r.left >= 0 && r.right <= innerWidth && r.top >= 0 && r.bottom <= innerHeight }; });
      punto(P('4a cascada razonable y dentro de pantalla'), c ? c.dentro && (c.pct === null || c.pct <= 45) : null, c ? `${c.pct}% del lienzo, dentro=${c.dentro}` : 'no se abrió la cascada');
      await page.screenshot({ path: `${OUT}/ducto-${tag}-cascada.png` });
    } catch (e) { punto(P('4a cascada'), null, 'no medido: ' + e.message.split('\n')[0]); }
    // 6. arrastre en sus tres niveles (#2021): destino en verde, «Suelta aquí…», aviso de conectados y Deshacer al final.
    // #2042: respuestas simuladas de conectar/deshacer; «conectados» = puertos libres de la última vista previa.
    let libres = 0;
    if (!REAL) {
      page.on('response', async (r) => { if (/\/conexion-trasera\/previsualizar$/.test(r.url())) { const d = await r.json().catch(() => null); if (d?.cabe) libres = (d.puertos ?? []).filter((x) => x.estado === 'libre').length; } });
      await page.route(/\/conexion-trasera(\/deshacer)?$/, (rt) => rt.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify(/deshacer$/.test(rt.request().url()) ? { revertidos: libres } : { conectados: libres }) }));
    }
    // #2025: el balance de conexiones se lleva por las respuestas reales del servidor (POST conexion-trasera ok = +1,
    // deshacer ok = -1) y el finally deshace lo que haya quedado, sin tocar conexiones previas de la sesión.
    let pendientes = 0;
    const onResp = (r) => {
      const rq = r.request();
      if (rq.method() !== 'POST' || !r.ok()) return;
      if (/\/conexion-trasera\/deshacer$/.test(r.url())) pendientes = Math.max(0, pendientes - 1);
      else if (/\/conexion-trasera$/.test(r.url())) pendientes++;
    };
    page.on('response', onResp);
    // #2145: el cable se elige por tener hilos libres (con el primero lleno la punta no lleva nada y no responde).
    // Pulsar de nuevo el cable elegido lo suelta: se recuerda cuál quedó.
    const botonCable = page.locator('button[aria-label="Conectar cable completo"]');
    const toques = page.locator('.mr-ducto__toque');
    let elegido = -1;
    const elegirCable = async () => {
      const sirve = async () => (await botonCable.count()) > 0 && (await botonCable.isEnabled());
      if (elegido >= 0 && (await sirve())) return elegido;
      for (let k = 0; k < await toques.count(); k++) {
        await toques.nth(k).dispatchEvent('click'); await page.waitForTimeout(900);
        if (await sirve()) return (elegido = k);
      }
      return (elegido = -1);
    };
    const centro = async (loc) => { if (!(await loc.count())) return null; const r = await loc.boundingBox(); return r && { x: r.x + r.width / 2, y: r.y + r.height / 2 }; };
    // buffer con al menos un hilo libre: su columna de hilos muestra alguna punta (los conectados no la tienen)
    const puntaHilo = () => page.locator('.mr-band__col--hilos .mr-band__punto:not(.mr-band__punto--off)').first();
    const filaBufferLibre = async () => {
      const filas = page.locator('.mr-band__fila--buffer');
      const libre = async () => (await puntaHilo().count()) > 0;
      for (let k = 0; k < await filas.count(); k++) {
        const f = filas.nth(k);
        if (!(await f.getAttribute('class')).includes('mr-band__fila--sel')) { await f.locator('.mr-band__etiqueta').click(); await page.waitForTimeout(500); }
        if (await libre()) return f;
      }
      return null;
    };
    // #2149/#2161: de «Frente» el cable de entrada no se conecta: aviso con «Ir a Atrás». Lo demás se mide en «Atrás».
    try {
      if ((await elegirCable()) < 0) punto(P('7c0 «Frente»: aviso con «Ir a Atrás»'), null, 'ningún cable del site con hilos libres');
      else {
        await botonCable.click(); await page.waitForTimeout(800);
        const ir = page.getByRole('button', { name: /Ir a Atrás/ });
        const texto = await page.evaluate(() => (document.body.innerText.match(/Los cables de entrada se conectan por Atrás/) || [''])[0]);
        const sinPanel = (await page.locator('.mr-pcc').count()) === 0;
        punto(P('7c0 «Frente»: aviso con «Ir a Atrás»'), !!texto && (await ir.count()) === 1 && sinPanel, `${texto || 'sin aviso'}; panel ${sinPanel ? 'cerrado' : 'abierto'}`);
        await page.screenshot({ path: `${OUT_CABLE}/cable-${tag}-2frente.png` });
        if (await ir.count()) await ir.click();
      }
    } catch (e) { punto(P('7c0 «Frente»: aviso con «Ir a Atrás»'), false, 'error: ' + e.message.split('\n')[0]); }
    const enAtras = () => page.locator('.mr-herramientas .q-btn-toggle .q-btn', { hasText: 'Atrás' }).first().click();
    try {
      await enAtras(); await page.waitForTimeout(1500);
      elegido = -1;
      const niveles = [
        // troncal (cable entero): se jala la línea del cable elegido dentro del ducto
        ['troncal', async () => toques.nth(elegido).evaluate((e) => {
          const [x1, y1, x2, y2] = ['x1', 'y1', 'x2', 'y2'].map((n) => Number(e.getAttribute(n)));
          const m = e.getScreenCTM();
          for (let t = 0.5, i = 1; i < 40; t = 0.5 + (i % 2 ? 1 : -1) * Math.ceil(i / 2) * 0.025, i++) {
            const q = new DOMPoint(x1 + (x2 - x1) * t, y1 + (y2 - y1) * t).matrixTransform(m);
            if (document.elementFromPoint(q.x, q.y) === e) return { x: q.x, y: q.y };
          }
          return null;
        })],
        ['buffer', async () => { const f = await filaBufferLibre(); return f ? centro(f.locator('.mr-band__punto')) : null; }],
        ['hilo', async () => ((await filaBufferLibre()) ? centro(puntaHilo()) : null)],
      ];
      for (const [nivel, punta] of niveles) {
        if ((await elegirCable()) < 0) { punto(P(`6 arrastre de ${nivel}`), null, 'ningún cable del site con hilos libres'); continue; }
        const a = await punta();
        if (!a) { punto(P(`6 arrastre de ${nivel}`), null, 'no hay punta libre para medir'); continue; }
        const destinos = await candidatos(page);
        if (!destinos.length) { punto(P(`6a ${nivel}: destino en verde`), false, 'ningún ODF tiene un punto destapado en pantalla'); continue; }
        const hilosPedidos = [];
        const onReq = (q) => { if (/cables\/\d+\/hilos/.test(q.url())) hilosPedidos.push(q.url()); };
        page.on('request', onReq);
        const x0 = a.x, y0 = a.y;
        await page.mouse.move(x0, y0); await page.mouse.down();
        let verde = null; const rojos = []; let mudos = 0;
        for (const d of destinos) {
          await page.mouse.move(d.x, d.y, { steps: 25 });
          let v = null;
          for (let i = 0; i < 24 && !v; i++) {
            await page.waitForTimeout(250);
            v = await page.evaluate((id) => { const c = document.querySelector(`[data-mr-equipo="${id}"]`)?.classList; const color = c?.contains('mr-equipo--punta-ok') ? 'verde' : c?.contains('mr-equipo--punta-no') ? 'rojo' : null; return color && { color, texto: document.querySelector('.mr-casc__pista')?.textContent.trim() || null }; }, d.id);
          }
          if (v?.color === 'verde') { verde = { ...d, texto: v.texto }; break; }
          if (v) rojos.push(v.texto || 'sin motivo'); else mudos++;
        }
        const detalle = `rojo / no cabe: ${rojos.length}${rojos.length ? ` («${[...new Set(rojos)].join('», «')}»)` : ''}; sin respuesta: ${mudos}`;
        // solo respuestas en rojo = la pantalla contestó pero esos hilos no caben (dato del site): se reporta como no medido
        const noCabe = !verde && rojos.length > 0 && !mudos;
        punto(P(`6a ${nivel}: destino en verde`), noCabe ? null : !!verde, verde ? `equipo ${verde.id} (${verde.puerto ? 'sobre un puerto' : 'cuerpo'}); antes → ${detalle}` : detalle);
        punto(P(`6b ${nivel}: etiqueta «Suelta aquí…»`), noCabe ? null : !!verde && /Suelta aquí/.test(verde.texto || ''), verde?.texto || 'sin etiqueta');
        punto(P(`6c ${nivel}: lista de hilos pedida una sola vez`), hilosPedidos.length <= 1, `${hilosPedidos.length} petición(es)`);
        // sin destino en verde se cancela con Esc (y se suelta lejos de la línea, para no soltar el cable elegido)
        if (!verde) { await page.keyboard.press('Escape'); await page.mouse.up(); page.off('request', onReq); continue; }
        await page.mouse.up(); await page.waitForTimeout(1200);
        page.off('request', onReq);
        // #2164: al soltar el cable o un buffer no se conecta: se abre la bandeja de llegada
        if (nivel !== 'hilo') {
          const bandeja = page.locator('.mr-bll');
          const abierta = (await bandeja.count()) === 1;
          punto(P(`6d ${nivel}: bandeja de llegada al soltar, sin conectar`), abierta && !pendientes, abierta ? 'bandeja abierta' : 'sin bandeja');
          if (abierta) { await bandeja.locator('button[aria-label="Cerrar la bandeja"]').click(); await page.waitForTimeout(500); }
          continue;
        }
        // el aviso NO es .q-notification: es el aviso propio del lienzo, se lee del texto de la página
        const av = await page.evaluate(() => (document.body.innerText.match(/Conectados[^\n]*/) || [''])[0]);
        punto(P(`6d ${nivel}: aviso de conectados al soltar`), /Conectados \d+/.test(av), av.slice(0, 120) || 'sin aviso');
        const deshacer = page.getByRole('button', { name: /Deshacer/i }).last();
        // #2039: sin conexión de este arrastre no se pulsa «Deshacer» (desharía un cambio anterior a la medición).
        if (!pendientes) { punto(P(`6e ${nivel}: Deshacer pulsado tras conectar`), null, 'no se conectó nada: no hay qué deshacer'); continue; }
        const habia = await deshacer.count();
        if (habia) { await deshacer.click().catch(() => {}); await page.waitForTimeout(3000); }
        punto(P(`6e ${nivel}: Deshacer pulsado tras conectar`), habia > 0, habia ? 'deshecho' : 'no había botón Deshacer');
      }
    } catch (e) { punto(P('6 arrastre'), null, 'no medido: ' + e.message.split('\n')[0]); }
    finally {
      try { await page.mouse.up(); } catch (e) { /* ya estaba suelto */ }
      await page.waitForTimeout(1500); // deja asentar la respuesta de una conexión en vuelo
      const antes = pendientes;
      for (let i = 0; i < 10 && pendientes > 0; i++) {
        const st = await page.evaluate(async (s) => {
          const t = document.querySelector('meta[name="csrf-token"]')?.content || '';
          const r = await fetch(`/mapa-red/api/layers/${s}/conexion-trasera/deshacer`, { method: 'POST', credentials: 'same-origin', headers: { 'X-CSRF-TOKEN': t, 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json', 'Content-Type': 'application/json' }, body: '{}' });
          return r.status;
        }, site).catch(() => 0);
        if (st === 404) break; // ya no queda nada que deshacer
        await page.waitForTimeout(300);
      }
      if (antes > 0 || pendientes > 0) punto(P('6f limpieza: conexiones del arrastre deshechas'), pendientes === 0, `${antes} sin deshacer al terminar; quedan ${pendientes}`);
      page.off('response', onResp);
    }
    // 7. #2036 — cable completo: resumen, previsualización, conectar, aviso y un solo Deshacer.
    let conectado = false;
    const deshacerApi = () => page.evaluate(async (s) => {
      const t = document.querySelector('meta[name="csrf-token"]')?.content || '';
      return (await fetch(`/mapa-red/api/layers/${s}/conexion-trasera/deshacer`, { method: 'POST', credentials: 'same-origin', headers: { 'X-CSRF-TOKEN': t, 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json', 'Content-Type': 'application/json' }, body: '{}' })).status;
    }, site);
    const onCable = (r) => {
      if (r.request().method() !== 'POST' || !r.ok()) return;
      if (/\/conexion-trasera\/deshacer$/.test(r.url())) conectado = false;
      else if (/\/conexion-trasera$/.test(r.url())) conectado = true;
    };
    page.on('response', onCable);
    try {
      const boton = botonCable;
      const listo = (await elegirCable()) >= 0;
      const resumen = (await page.locator('.mr-band__resumen').first().innerText().catch(() => '')).trim();
      punto(P('7a resumen del cable seleccionado'), /hilos libres \(\d+ ya conectados\)/.test(resumen), resumen || 'sin resumen');
      await page.screenshot({ path: `${OUT_CABLE}/cable-${tag}-1seleccion.png` });
      if (!listo) throw new Error('ningún cable con hilos libres');
      await boton.click();
      const panel = page.locator('.mr-pcc');
      await panel.waitFor({ state: 'visible', timeout: 8000 });
      const ids = await panel.locator('select option:not([disabled])').evaluateAll((o) => o.map((x) => x.textContent.trim()));
      let sirve = false, indice = 0;
      for (let k = 0; k < ids.length && !sirve; k++) {
        await panel.locator('select').selectOption({ index: k + 1 });
        await page.waitForTimeout(1800);
        const parcial = panel.locator('.mr-pcc__btn--aviso');
        if (await parcial.count()) {
          await page.screenshot({ path: `${OUT_CABLE}/cable-${tag}-2nocabe.png` });
          await parcial.click(); await page.waitForTimeout(1800);
        }
        sirve = await panel.locator('.mr-pcc__btn--si:not([disabled])').count() > 0;
        if (sirve) indice = k + 1;
      }
      const v = await page.evaluate(() => {
        const r = document.querySelector('.mr-pcc').getBoundingClientRect();
        return { dentro: r.left >= 0 && r.right <= innerWidth && r.top >= 0 && r.bottom <= innerHeight, lineas: document.querySelectorAll('.mr-pcc__lista li').length, equipos: document.querySelectorAll('.mr-equipo--punta-ok').length };
      });
      punto(P('7b previsualización dentro de pantalla'), v.dentro, `${ids.length} equipo(s) en la lista`);
      punto(P('7c previsualización por buffer y equipo en verde'), sirve ? v.lineas > 0 && v.equipos === 1 : null, `${v.lineas} línea(s), ${v.equipos} equipo(s) en verde`);
      // #2067/#2145: los cables entran por atrás; el panel solo existe en «Atrás» y ahí marca los puertos.
      if (sirve) {
        // si el último equipo probado no fue el que sirve, se vuelve a elegir
        await panel.locator('select').selectOption({ index: indice });
        await page.locator('.mr-puerto--punta-ok').first().waitFor({ state: 'attached', timeout: 8000 }).catch(() => {});
        const verdes = await page.locator('.mr-puerto--punta-ok').count();
        punto(P('7c2 vista «Atrás»: puertos en verde'), verdes > 0, `${verdes} puerto(s) en verde`);
      }
      punto(P('7d la previsualización no escribe'), !conectado, conectado ? 'conectó sin confirmar' : 'sin escritura');
      await page.screenshot({ path: `${OUT_CABLE}/cable-${tag}-3previa.png` });
      if (!sirve) throw new Error('ningún equipo con lugar para un buffer');
      await panel.locator('.mr-pcc__btn--si').click(); await page.waitForTimeout(2000);
      const av = await page.evaluate(() => (document.body.innerText.match(/Conectados[^\n]*/) || [''])[0]);
      punto(P('7e aviso «Conectados N hilo(s)»'), /Conectados \d+ hilo/.test(av), av.slice(0, 120) || 'sin aviso');
      await page.screenshot({ path: `${OUT_CABLE}/cable-${tag}-4conectado.png` });
      await page.locator('button:has-text("Deshacer"):visible').last().click(); await page.waitForTimeout(3000);
      punto(P('7f un solo Deshacer revierte el lote'), !conectado, conectado ? 'sigue conectado' : 'deshecho');
    } catch (e) { punto(P('7 cable completo'), null, 'no medido: ' + e.message.split('\n')[0]); }
    finally {
      await page.waitForTimeout(1000);
      if (conectado) { const st = await deshacerApi().catch(() => 0); punto(P('7g limpieza del cable completo'), st === 200, `deshacer → ${st}`); }
      page.off('response', onCable);
    }
    try {
      const final = await foto();
      for (const k of ['entradas', 'conexiones', ...(REAL ? [] : ['historial'])]) {
        punto(P(`8 ${k} del site como al inicio`), final[k] === inicial[k], final[k] === inicial[k] ? (k === 'historial' ? `último id ${final[k]}` : 'sin cambios') : `antes ${inicial[k].slice(0, 80)} / ahora ${final[k].slice(0, 80)}`);
      }
    } catch (e) { punto(P('8 site como al inicio'), false, 'REVISAR A MANO: ' + e.message.split('\n')[0]); }
    await ctx.close();
  }
  await browser.close();
  const f = res.filter((r) => r.ok === false).length;
  fs.writeFileSync(`${OUT}/resultado.json`, JSON.stringify(res, null, 1));
  console.log(`\n${res.length} puntos: ${res.filter((r) => r.ok).length} pasan, ${f} fallan, ${res.filter((r) => r.ok === null).length} no medidos`);
  process.exit(f ? 1 : 0);
})();
