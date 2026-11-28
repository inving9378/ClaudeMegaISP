// #2164 — bandeja de llegada en Atrás: soltar un cable no conecta, se coloca hilo por hilo y se deshace.
// #2175 — además: «fila N» coloca el buffer completo (fila libre, fila ocupada, buffer ya colocado) con un Deshacer por lote.
// Solo DEV y SIN ESCRIBIR: el cable se sirve libre (solo en el navegador); conectar y desasignar se SIMULAN; cualquier otra escritura se aborta.
// #2178 — además: fusión por hilo (0.10 estimada en verde; capturarla cambia color de campo y puerto y la suma del cable).
// #2179 — punto 18: campo y borde del puerto cambian a la vez. SOLO_FUSION=1 termina tras la fusión.
// BUNDLE=<app.js> prueba la rama. Sin BUNDLE solo mide el cambio a «Atrás» (lo publicado). ANCHOS / TEMAS recortan la matriz.
// Uso: node deploy/circuito/medicion/bandeja-llegada.cjs <site> <organizadorLibre> <cable12>
const { chromium } = require('/var/www/megaisp/node_modules/playwright');
const fs = require('fs');
const [site, equipo, cable] = process.argv.slice(2);
if (!site || !equipo || !cable) { console.error('Uso: <site> <organizador> <cableId>'); process.exit(2); }
const OUT = '/home/meganet/circuito/capturas-bandeja-llegada';
fs.mkdirSync(OUT, { recursive: true });
const NUEVO = !!process.env.BUNDLE;
let fallas = 0;
const punto = (n, ok, det) => { if (!ok) fallas++; console.log(`${ok ? 'PASA ' : 'FALLA'} ${n} — ${det}`); };

(async () => {
  const browser = await chromium.launch();
  for (const w of (process.env.ANCHOS || '1366,1920').split(',').map(Number)) for (const tema of (process.env.TEMAS || 'light,dark').split(',')) {
    const tag = `${w}-${tema}`;
    const P = (n) => `[${tag}] ${n}`;
    const ctx = await browser.newContext({ storageState: '/home/meganet/circuito/sesion-80/prueba_admin.json', viewport: { width: w, height: w === 1366 ? 768 : 1000 } });
    const page = await ctx.newPage();
    const errores = [], simuladas = [], abortadas = [], fusiones = [], puestos = new Map();
    const hilos = new Map(), ajenos = new Set(); // hilo_id → {buffer, numero} · puertos que la prueba da por ocupados por otro cable
    let traseros = []; // puertos del organizador en orden de id (el orden de las filas)
    page.on('pageerror', (e) => errores.push(e.message.slice(0, 160)));
    if (NUEVO) await page.route(/\/js\/app\.js(\?|$)/, (rt) => rt.fulfill({ path: process.env.BUNDLE, contentType: 'application/javascript' }));
    await page.route('**/mapa-red/api/**', async (rt) => {
      const q = rt.request(), u = new URL(q.url()).pathname;
      if (NUEVO && /\/ducto-lineas$/.test(u)) {
        const j = await (await rt.fetch({ timeout: 120000 })).json();
        const c = j.cables.find((x) => x.cable_id === Number(cable));
        c.conexiones = [...puestos.values()];
        c.ligado = puestos.size > 0;
        j.calidad_empalme_db = { buena_max: 0.1, regular_max: 0.3 };
        const usados = new Set(c.conexiones.map((x) => x.puerto_id));
        j.traseros = j.traseros.map((t) => (usados.has(t.id) || ajenos.has(t.id) ? { ...t, ocupado: true } : t));
        return rt.fulfill({ json: j });
      }
      if (NUEVO && u.endsWith(`/cables/${cable}/hilos`)) {
        const res = await rt.fetch({ timeout: 120000 });
        const j = await res.json();
        Object.values(j.buffers).flat().forEach((h) => hilos.set(h.id, h));
        return rt.fulfill({ response: res, json: j });
      }
      if (q.method() === 'GET' || /\/layers\/configuration\/\d+$|preferencias|\/conexion-trasera\/previsualizar$/.test(u)) return rt.continue();
      const b = JSON.parse(q.postData() || '{}');
      if (/\/conexion-trasera$/.test(u)) {
        simuladas.push({ ruta: 'conectar', ...b });
        const lista = b.hilo_id ? [hilos.get(b.hilo_id)] : [...hilos.values()].filter((h) => h.buffer === b.tubo).sort((x, y) => x.numero - y.numero);
        const desde = traseros.indexOf(b.puerto_inicial_id);
        const pares = lista.map((h, i) => ({ hilo_id: h.id, tubo: h.buffer, hilo: h.numero, puerto_id: traseros[desde + i], puerto: `P${String(desde + i + 1).padStart(2, '0')}` }));
        pares.forEach((p) => puestos.set(p.hilo_id, { ...p, origen: 'lienzo', equipo_id: b.equipo_id, equipo: 'Organizador', aviso: null, fusion_db: 0.1, fusion_estimada: true }));
        return rt.fulfill({ json: { conectados: pares.length, pares } });
      }
      if (/\/asignaciones\/fusion$/.test(u)) {
        fusiones.push(b);
        const p = puestos.get(b.hilo_id);
        puestos.set(b.hilo_id, { ...p, fusion_db: b.perdida_db ?? 0.1, fusion_estimada: b.perdida_db === null });
        return rt.fulfill({ json: b });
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
      const caja = page.locator(`[data-mr-equipo="${equipo}"]`);
      await caja.locator('.mr-puerto').first().waitFor({ state: 'attached', timeout: 150000 });
      await page.waitForTimeout(5000);
      const tiempos = [];
      for (let v = 0; v < Number(process.env.VUELTAS || 3); v++) for (const cara of ['Atrás', 'Frente']) {
        const ms = await page.evaluate((c) => new Promise((ok) => {
          const b = [...document.querySelectorAll('.mr-herramientas .q-btn-toggle button')].find((x) => x.textContent.trim() === c);
          const t = performance.now(); b.click();
          requestAnimationFrame(() => requestAnimationFrame(() => setTimeout(() => ok(Math.round(performance.now() - t)), 0)));
        }), cara);
        if (cara === 'Atrás') tiempos.push(ms);
        await page.waitForTimeout(1200);
      }
      console.log(P(`vista trasera (ms por vuelta, ${NUEVO ? 'rama' : 'publicado'}): ${tiempos.join(', ')}`));
      if (NUEVO) {
        await page.locator('.mr-herramientas .q-btn-toggle button', { hasText: 'Atrás' }).first().click();
        const suelta = page.locator(`[data-suelta="${cable}"]`).first();
        await suelta.waitFor({ state: 'attached', timeout: 30000 });
        await caja.evaluate((e) => e.scrollIntoView({ block: 'center', inline: 'center' }));
        await page.waitForTimeout(2000);
        // La punta es un <g> de SVG: el pointerdown se manda al elemento (su centro puede caer en un hueco) y se sigue con el ratón.
        const d = await caja.boundingBox();
        const x = d.x + d.width / 2, y = d.y + d.height / 2;
        await page.mouse.move(x + 40, y + 40);
        await page.mouse.down();
        await suelta.dispatchEvent('pointerdown', { button: 0, buttons: 1, pointerId: 1, isPrimary: true, pointerType: 'mouse', clientX: x + 40, clientY: y + 40 });
        await page.mouse.move(x, y, { steps: 15 });
        await page.waitForTimeout(800);
        console.log(P(`arrastre: equipo ${JSON.stringify(d)} · ${await page.evaluate(([px, py]) => { const e = document.elementFromPoint(px, py); return `bajo el puntero: ${e?.closest('[data-mr-equipo]')?.dataset.mrEquipo} · línea ${document.querySelectorAll('.mr-casc__linea').length}`; }, [x, y])}`));
        await foto('0arrastre');
        await page.mouse.up();
        const bandeja = page.locator('.mr-bll');
        await bandeja.waitFor({ state: 'visible', timeout: 15000 });
        await page.waitForTimeout(1500);
        punto(P('1 soltar abre la bandeja y no conecta'), simuladas.length === 0 && (await page.locator('.mr-pcc').count()) === 0, `${simuladas.length} escrituras`);
        const buffer = bandeja.locator('.mr-bll__buffer').first();
        if ((await buffer.getAttribute('aria-pressed')) !== 'true') await buffer.click();
        const filas = bandeja.locator('.mr-bll__hilo');
        const rotulo = (await bandeja.locator('.mr-bll__rotulo').allInnerTexts()).join('|');
        punto(P('2 doce hilos y el título una sola vez'), (await filas.count()) === 12 && /^Hilos · Buffer \d+$/i.test(rotulo), `${await filas.count()} hilos · ${rotulo}`);
        await foto('1bandeja');
        traseros = (await caja.locator('.mr-puerto').evaluateAll((l) => l.map((e) => Number(e.id.split('-').pop())))).sort((x, y) => x - y);
        const puerto = caja.locator(`.mr-puerto[id$="-${traseros[0]}"]`);
        await filas.nth(0).click();
        await puerto.click();
        await bandeja.locator('.mr-bll__hilo--puesto').first().waitFor({ timeout: 15000 });
        await page.waitForTimeout(1500);
        punto(P('3 colocar un hilo: una escritura con su hilo y puerto'), simuladas.length === 1 && !!simuladas[0].hilo_id && !!simuladas[0].puerto_inicial_id, JSON.stringify(simuladas[0]));
        await foto('2colocado');
        await filas.nth(1).click();
        await puerto.click();
        await page.waitForTimeout(800);
        const aviso = await bandeja.locator('.mr-bll__guia').innerText();
        punto(P('4 puerto ocupado avisa y no hace nada'), /ocupado/i.test(aviso) && simuladas.length === 1, aviso);
        await foto('3ocupado');
        // ── #2178: fusión del hilo colocado ──
        const campo = bandeja.locator('.mr-bll__db').first();
        const estado = async () => ({
          valor: await campo.inputValue(),
          campo: (await campo.getAttribute('class')).split('--').pop(),
          puerto: ((await puerto.getAttribute('class')) || '').match(/mr-puerto--fusion-(\w+)/)?.[1],
          borde: await puerto.evaluate((e) => getComputedStyle(e).borderTopColor),
          estimada: await bandeja.locator('.mr-bll__est').count(),
          suma: await bandeja.locator('.mr-bll__suma').innerText(),
        });
        const capturar = async (v) => { await campo.fill(v); await campo.press('Enter'); await page.waitForTimeout(3000); return estado(); };
        const inicial = await estado();
        punto(P('13 recién colocado: 0.10 estimada en verde'), inicial.valor === '0.10' && inicial.campo === 'buena' && inicial.puerto === 'buena' && inicial.estimada === 1 && /0\.10 dB \(1 de 1 estimadas\)/.test(inicial.suma), JSON.stringify(inicial));
        for (const [v, cal, rgb] of [['0.25', 'regular', 'rgb(249, 168, 37)'], ['0.45', 'mala', 'rgb(198, 40, 40)']]) {
          const e = await capturar(v);
          punto(P(`14 capturar ${v}: color, suma y sin «estimada»`), e.valor === v && e.campo === cal && e.puerto === cal && e.borde === rgb && e.estimada === 0 && e.suma.includes(`${v} dB`) && !/estimadas/.test(e.suma) && fusiones.at(-1)?.perdida_db === Number(v), JSON.stringify(e));
        }
        await foto('2fusion');
        // #2179: ms desde Enter hasta que cambian el color del campo y el borde del puerto (muestreo por cuadro).
        const alColor = async (v, cal) => {
          await campo.fill(v);
          const espera = puerto.evaluate((p, c) => new Promise((ok) => {
            let t = null, a = null, b = null;
            const mirar = () => {
              const i = document.querySelector('.mr-bll__db');
              if (t !== null && i) {
                const ms = Math.round(performance.now() - t);
                if (a === null && i.classList.contains(`mr-bll__db--${c}`)) a = ms;
                if (b === null && p.classList.contains(`mr-puerto--fusion-${c}`)) b = ms;
                if ((a !== null && b !== null) || ms > 40000) return ok({ campo: a, puerto: b });
              }
              requestAnimationFrame(mirar);
            };
            document.querySelector('.mr-bll__db').addEventListener('keydown', () => (t = performance.now()), { once: true, capture: true });
            window.__escuchaEnter = true;
            mirar();
            // Tope duro: si el campo desaparece o no llega el Enter, se reporta en vez de esperar sin fin.
            setTimeout(() => ok({ campo: a, puerto: b, enter: t !== null, hayCampo: !!document.querySelector('.mr-bll__db') }), 20000);
          }), cal);
          await page.waitForFunction(() => window.__escuchaEnter === true, null, { timeout: 20000 });
          await campo.press('Enter');
          await page.evaluate(() => (window.__escuchaEnter = false));
          const r = await espera;
          await page.waitForTimeout(3000);
          return r;
        };
        for (const [v, cal] of [['0.25', 'regular'], ['0.45', 'mala'], ['0.05', 'buena'], ['', 'buena'], ['0.45', 'mala']]) {
          if (v === '') await capturar('0.45');
          const r = await alColor(v, cal);
          // Vacío desde «mala»: vuelve a la estimada (verde) cuando llega la lectura; ambos a la vez.
          punto(P(`18 «${v || 'vacío'}»: campo y puerto a la vez`), r.campo !== null && r.puerto !== null && Math.abs(r.campo - r.puerto) <= 100 && (v === '' || r.puerto <= 1000), `campo ${r.campo} ms · puerto ${r.puerto} ms${r.enter === undefined ? '' : ` · sin respuesta (enter ${r.enter}, campo en pantalla ${r.hayCampo}) ${errores.join(' | ')}`}`);
        }
        punto(P('17 tras Enter el foco sigue en el campo y la ventana abierta'), await campo.evaluate((e) => document.activeElement === e), 'activeElement = campo');
        const n = fusiones.length;
        const malo = await capturar('-1');
        punto(P('15 negativo: avisa, no escribe y conserva el valor'), fusiones.length === n && malo.valor === '0.45' && /va de 0 a/.test(await bandeja.locator('.mr-bll__guia').innerText()), JSON.stringify(malo));
        const vacio = await capturar('');
        punto(P('16 vacío vuelve a estimada'), fusiones.at(-1)?.perdida_db === null && vacio.estimada === 1 && vacio.valor === '0.10', JSON.stringify(vacio));
        if (process.env.SOLO_FUSION) { punto(P('ninguna otra escritura'), abortadas.length === 0, abortadas.join(', ') || 'ninguna'); punto(P('sin errores de página'), errores.length === 0, errores.slice(0, 3).join(' | ') || 'ninguno'); await page.unrouteAll({ behavior: 'ignoreErrors' }); await ctx.close(); continue; }
        await bandeja.locator('.mr-bll__liga').first().click();
        await page.waitForTimeout(2500);
        punto(P('5 Deshacer por hilo'), simuladas.length === 2 && simuladas[1].ruta === 'desasignar' && (await bandeja.locator('.mr-bll__hilo--puesto').count()) === 0, JSON.stringify(simuladas[1]));
        const desborde = await bandeja.evaluate((e) => { const r = e.getBoundingClientRect(); return { fuera: r.left < 0 || r.right > innerWidth || r.bottom > innerHeight, x: document.documentElement.scrollWidth - innerWidth, fondo: getComputedStyle(e).backgroundColor }; });
        punto(P('6 dentro de la pantalla y sin barra horizontal'), !desborde.fuera && desborde.x <= 0, JSON.stringify(desborde));
        // ── #2175: fila completa ──
        const etiquetas = page.locator('.mr-bll-fila');
        await etiquetas.first().waitFor({ state: 'visible', timeout: 15000 });
        const medidas = await page.evaluate((ids) => {
          const cajas = [...document.querySelectorAll('.mr-bll-fila')].map((e) => ({ n: Number(e.dataset.fila), r: e.getBoundingClientRect() }));
          const puerto = (id) => document.querySelector(`.mr-puerto[id$="-${id}"]`).getBoundingClientRect();
          return {
            filas: cajas.map((c) => c.n),
            alto: Math.min(...cajas.map((c) => c.r.height)),
            paso: Math.round(puerto(ids[12] ?? ids[0]).top - puerto(ids[0]).top),
            encimadas: cajas.some((a, i) => cajas.some((b, k) => k > i && a.r.left < b.r.right && b.r.left < a.r.right && a.r.top < b.r.bottom - 0.5 && b.r.top < a.r.bottom - 0.5)),
            aLaIzquierda: cajas.every((c) => c.r.right <= puerto(ids[(c.n - 1) * 12]).left && Math.abs((c.r.top + c.r.bottom) / 2 - (puerto(ids[(c.n - 1) * 12]).top + puerto(ids[(c.n - 1) * 12]).bottom) / 2) < 2),
          };
        }, traseros);
        punto(P('8 «fila N» a la izquierda de cada fila, 20 px y sin encimarse'), medidas.filas.length >= 2 && medidas.alto >= 20 && !medidas.encimadas && medidas.aLaIzquierda, JSON.stringify(medidas));
        await foto('5filas');
        const fila = (n) => page.locator(`.mr-bll-fila[data-fila="${n}"]`);
        const guia = () => bandeja.locator('.mr-bll__guia').innerText();
        const total = traseros.length >= 24 ? 2 : 1;
        // Buffer ya colocado: con un hilo puesto, la fila avisa y no coloca.
        await filas.nth(0).click();
        await puerto.click();
        await bandeja.locator('.mr-bll__liga').first().waitFor({ timeout: 15000 });
        await page.waitForTimeout(1500);
        let antes = simuladas.length;
        await fila(total).click();
        await page.waitForTimeout(800);
        punto(P('9 buffer ya colocado: avisa y no coloca'), /ya tiene hilos colocados/i.test(await guia()) && simuladas.length === antes, await guia());
        await foto('6yacolocado');
        await bandeja.locator('.mr-bll__liga').first().click();
        await page.waitForTimeout(2500);
        // Fila ocupada por otro cable (simulado): se relee al reabrir la bandeja desde los datos del siguiente cambio.
        ajenos.add(traseros[5]);
        await filas.nth(0).click();
        await caja.locator(`.mr-puerto[id$="-${traseros[13]}"]`).click();
        await bandeja.locator('.mr-bll__liga').first().waitFor({ timeout: 15000 });
        await page.waitForTimeout(1500);
        await bandeja.locator('.mr-bll__liga').first().click();
        await page.waitForTimeout(2500);
        antes = simuladas.length;
        await fila(1).click();
        await page.waitForTimeout(800);
        punto(P('10 fila ocupada: avisa y no coloca'), /no tiene doce puertos libres/i.test(await guia()) && simuladas.length === antes, await guia());
        await foto('7filaocupada');
        ajenos.clear();
        await filas.nth(0).click();
        await caja.locator(`.mr-puerto[id$="-${traseros[13]}"]`).click();
        await bandeja.locator('.mr-bll__liga').first().waitFor({ timeout: 15000 });
        await page.waitForTimeout(1500);
        await bandeja.locator('.mr-bll__liga').first().click();
        await page.waitForTimeout(2500);
        antes = simuladas.length;
        await fila(1).click();
        await bandeja.locator('.mr-bll__lote').waitFor({ timeout: 15000 });
        await page.waitForTimeout(2500);
        const envio = simuladas[antes];
        const enOrden = traseros.slice(0, 12).every((id, i) => [...puestos.values()].some((p) => p.puerto_id === id && p.hilo === i + 1));
        const puestas = await bandeja.locator('.mr-bll__hilo--puesto').count();
        const conColor = await caja.locator('.mr-puerto--con-hilo').count();
        punto(P('11 fila libre: una escritura, doce hilos en orden'), simuladas.length === antes + 1 && envio.fila_completa === true && envio.puerto_inicial_id === traseros[0] && !!envio.tubo && !envio.hilo_id && enOrden && puestas === 12 && conColor === 12, `${JSON.stringify(envio)} · ${puestas} en bandeja · ${conColor} puertos con color`);
        await foto('8filacolocada');
        antes = simuladas.length;
        await bandeja.locator('.mr-bll__lote button').click();
        await page.waitForTimeout(3000);
        punto(P('12 un Deshacer por lote de fila'), simuladas.length === antes + 1 && simuladas[antes].ruta === 'desasignar' && simuladas[antes].hilo_ids.length === 12 && (await bandeja.locator('.mr-bll__hilo--puesto').count()) === 0 && (await bandeja.locator('.mr-bll__lote').count()) === 0, `${simuladas[antes]?.hilo_ids?.length} hilos`);
        const total2 = simuladas.length;
        await bandeja.locator('.mr-bll__btn').click();
        await page.locator('.mr-pcc').waitFor({ state: 'visible', timeout: 15000 });
        punto(P('7 «Conectar cable completo» sigue como atajo'), (await bandeja.count()) === 0 && simuladas.length === total2 && (await etiquetas.count()) === 0, 'panel abierto sin escribir ni etiquetas');
        await foto('4completo');
      }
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
