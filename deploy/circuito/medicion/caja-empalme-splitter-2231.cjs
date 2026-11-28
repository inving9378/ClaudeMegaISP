// #2231 — caja de empalme «Banderas» en navegador real: fusión de entrada en la bandera IN, splitter blanco y pintado,
// salidas con cola + color del hilo y splitter movible. Solo DEV y SIN ESCRIBIR: splitters, uniones, luz y el guardado
// del lugar se SIMULAN aquí; cualquier otra escritura se aborta.
// Uso: BUNDLE=<app.js de la rama> node deploy/circuito/medicion/caja-empalme-splitter-2231.cjs <idCaja>
const { chromium } = require('/var/www/megaisp/node_modules/playwright');
const SESION = '/home/meganet/circuito/sesion-80/prueba_admin.json';
const OUT = '/home/meganet/circuito/capturas-caja-empalme';
const [caja] = process.argv.slice(2);
if (!caja) { console.error('Falta el id de la caja'); process.exit(2); }
const PUERTO = 'App\\Modules\\Addons\\MapaRed\\Models\\MapaRedDevicePort';

(async () => {
    require('fs').mkdirSync(OUT, { recursive: true });
    const browser = await chromium.launch();
    let fallas = 0;
    const COMBOS = (process.env.COMBOS || '1366:dark,1920:light,1366:light,1920:dark').split(',').map((c) => c.split(':'));
    for (const [w, tema] of COMBOS) {
        const ancho = Number(w);
        const tag = `splitter2231-${ancho}-${tema}`;
        const ctx = await browser.newContext({ storageState: SESION, viewport: { width: ancho, height: ancho === 1366 ? 768 : 1000 } });
        await ctx.addInitScript((t) => { try { sessionStorage.setItem('layout-mode', t); } catch (e) {} }, tema);
        const page = await ctx.newPage();
        const errores = []; const abortadas = []; const guardados = []; const lugares = {}; let pasos = [];
        const ok = (nombre, cond) => { if (!cond) { fallas++; console.log(tag, 'NO PASA:', nombre); } };
        page.on('pageerror', (e) => errores.push(e.message.slice(0, 160)));
        if (process.env.BUNDLE) await page.route(/\/js\/app\.js(\?|$)/, (rt) => rt.fulfill({ path: process.env.BUNDLE, contentType: 'application/javascript' }));

        const simular = (config) => {
            const charola = config.devices.find((d) => d.type === 'charole');
            const equipo = (id, name, n, color) => ({
                id, name, type: 'splitter', parent_id: charola.id, layer_id: Number(caja), orientation: 'right', data: { ports: n },
                color_splitter: color, banderas_dx: lugares[id]?.dx ?? null, banderas_dy: lugares[id]?.dy ?? null, position_x: 20, position_y: 20,
                ports: ['IN', ...Array.from({ length: n }, (_, i) => String(i + 1).padStart(2, '0'))].map((name, i) => {
                    const type = i ? 'out' : 'in', pid = id * 100 + i;
                    return { id: pid, name, type, device_id: id, model_type: PUERTO, element_id: `splitter-port-${type}-${pid}`, device_type: 'splitter', selected: false, color_cola: null };
                }),
            });
            const pintado = equipo(990001, 'Splitter pintado de prueba', 8, 'pintado');
            const blanco = equipo(990002, 'Splitter blanco de prueba', 4, 'blanco');
            const cables = [...config.routes].sort((a, b) => a.current_input - b.current_input);
            const [uno, dos] = [cables.find((r) => r.current_input === 1) ?? cables[0], cables.find((r) => r.current_input === 2) ?? cables[1]];
            let id = 760000;
            const union = (puerto, ruta, fibra, db, puertoPrimero) => {
                const h = { type: fibra.model_type, id: fibra.id, route: ruta.route_id, obj: fibra };
                const p = { type: PUERTO, id: puerto.id, route: null, obj: puerto };
                const [a, b] = puertoPrimero ? [p, h] : [h, p];
                return { id: id++, connection_type: 'fiber-to-port', from_type: a.type, from_id: a.id, from_route_id: a.route, from: a.obj, to_type: b.type, to_id: b.id, to_route_id: b.route, to: b.obj, visible: true, data: db === null ? null : { type: 'fusion', loss_insertion_db: db } };
            };
            const f1 = uno.fibers, f2 = dos.fibers;
            const conexiones = [
                union(pintado.ports[0], uno, f1[0], 0.05, false),
                union(blanco.ports[0], uno, f1[1], null, false),
                ...[0.04, 0.22, 0.45, null].map((db, i) => union(pintado.ports[i + 1], dos, f2[[2, 4, 7, 9][i]], db, true)),
                ...[0.08, 0.15].map((db, i) => union(blanco.ports[i + 1], dos, f2[[0, 10][i]], db, true)),
            ];
            // Luz del cable 1 hacia el IN y de cada salida hacia su hilo.
            pasos = conexiones.map((c) => {
                const punta = (l) => (c[`${l}_type`] === PUERTO ? `P${c[`${l}_id`]}` : `F${c[`${l}_id`]}@${config.routes.find((r) => r.route_id === c[`${l}_route_id`]).current_input}`);
                return { de: punta('from'), a: punta('to') };
            });
            config.routes.forEach((r) => (r.fibers ?? []).forEach((f) => { f.current_cut ??= { fiber_id: f.id, current_input: f.current_input, state: 'cut' }; }));
            return { ...config, devices: [...config.devices.filter((d) => d.type === 'charole'), pintado, blanco], connections: conexiones, conexiones_ligeras: undefined };
        };

        await page.route('**/mapa-red/**', async (rt) => {
            const rq = rt.request(), u = rq.url();
            if (/layers\/configuration\//.test(u)) {
                const r = await rt.fetch({ timeout: 120000 });
                return rt.fulfill({ json: simular(await r.json()) });
            }
            if (/rutas-encendidas\/caja\/\d+\/pasos/.test(u)) return rt.fulfill({ json: { pasos } });
            if (rq.method() === 'GET' || /preferencias/.test(u)) return rt.continue();
            const ruta = `${rq.method()} ${new URL(u).pathname}`;
            if (rq.method() === 'PUT' && /layers\/\d+\/disposicion$/.test(u)) {
                const cuerpo = JSON.parse(rq.postData());
                if (cuerpo.splitters_banderas) {
                    cuerpo.splitters_banderas.forEach((s) => { lugares[s.id] = { dx: s.dx, dy: s.dy }; guardados.push(s); });
                    return rt.fulfill({ json: { ok: true } });
                }
            }
            abortadas.push(ruta);
            return rt.abort();
        });

        const abrir = async () => {
            await page.goto(`http://192.168.105.11/mapa-red?nodo=caja:${caja}&abrir=configuracion`, { waitUntil: 'domcontentloaded', timeout: 150000 });
            const charola = page.locator('.q-tab', { hasText: 'Charola-1' }).first();
            await charola.waitFor({ state: 'visible', timeout: 150000 });
            await page.evaluate((t) => { document.documentElement.setAttribute('data-layout-mode', t); document.body.setAttribute('data-layout-mode', t); }, tema);
            await charola.click();
            await page.waitForTimeout(1500);
            await page.getByText('Banderas (nueva)', { exact: true }).click();
            await page.locator('.mr-spl[data-splitter="990001"]').waitFor({ timeout: 60000 });
            // Deja los cables 1 y 2 con su primer buffer abierto (se recuerda por usuario: no se cierra lo ya abierto).
            for (const n of [1, 2]) {
                const e = page.locator('.mr-ban__entrada', { has: page.locator('.mr-ban__entradaNum', { hasText: new RegExp(`^\\s*Entrada ${n}\\s*$`) }) });
                if (!(await e.locator('.mr-ban__bandera').count())) await e.locator('.mr-ban__tarjeta').click();
                if (!(await e.locator('.mr-ban__hilo').count())) await e.locator('.mr-ban__buffer .mr-band__etiqueta').first().click();
            }
            await page.waitForTimeout(2500);
        };
        const lugarDe = (sel) => page.locator(sel).evaluate((e) => { const r = e.getBoundingClientRect(), m = document.querySelector('.mr-ban__columnas').getBoundingClientRect(); return [Math.round(r.left - m.left), Math.round(r.top - m.top)]; });
        const rombos = () => page.locator('button.mr-lin__rombo').evaluateAll((l) => l.map((e) => [parseFloat(e.style.left), parseFloat(e.style.top)]));

        try {
            await abrir();
            const spl = (id) => page.locator(`.mr-spl[data-splitter="${id}"]`);
            const dentroIn = async (id) => (await spl(id).locator('.mr-spl__in .mr-spl__puerto').innerText()).replace(/\s+/g, ' ').trim();
            ok('IN con su fusión', (await dentroIn(990001)) === 'IN 0.05 dB');
            ok('IN sin medir', (await dentroIn(990002)) === 'IN — dB');
            ok('relación arriba del IN', await spl(990001).locator('.mr-spl__in').evaluate((e) => e.firstElementChild.classList.contains('mr-spl__relacion') && e.firstElementChild.getBoundingClientRect().bottom <= e.querySelector('button').getBoundingClientRect().top + 1));
            ok('seis rombos: solo las salidas', (await page.locator('button.mr-lin__rombo').count()) === 6);
            ok('un número de pérdida por salida', (await page.locator('.mr-lin__db').count()) === 6);
            const rotulos = await page.locator('.mr-lin__hilo').allInnerTexts();
            ok('rótulos de hilo', rotulos.length === 6 && rotulos.every((t) => /^hilo \d+$/.test(t)));
            const fondos = (id) => spl(id).locator('.mr-spl__salidas .mr-spl__puerto').evaluateAll((l) => l.map((e) => getComputedStyle(e).backgroundColor));
            ok('blanco: todos los puertos blancos', (await fondos(990002)).every((c) => c === 'rgb(255, 255, 255)'));
            ok('pintado: ocho colores distintos', new Set(await fondos(990001)).size === 8);
            const trazos = await page.locator('[data-parte]').evaluateAll((l) => l.map((g) => [g.dataset.parte, getComputedStyle(g.lastElementChild).stroke, g.lastElementChild.getAttribute('class')]));
            ok('hormigas en cola e hilo', trazos.length === 12 && trazos.every((t) => /mr-cable__hormigas/.test(t[2])));
            ok('cola e hilo de distinto color en alguna salida', trazos.some((t, i) => t[0] === 'cola' && trazos[i + 1] && t[1] !== trazos[i + 1][1]));
            await spl(990001).evaluate((x) => x.scrollIntoView({ block: 'center' }));
            await page.waitForTimeout(500);
            await page.screenshot({ path: `${OUT}/${tag}-antes.png` });

            // Mover el splitter pintado desde su asa.
            const sel = '.mr-spl[data-splitter="990001"]';
            const antes = await lugarDe(sel), otroAntes = await lugarDe('.mr-spl[data-splitter="990002"]'), rAntes = await rombos();
            const asa = await spl(990001).locator('.mr-spl__asa').boundingBox();
            await page.mouse.move(asa.x + asa.width / 2, asa.y + asa.height / 2); await page.mouse.down();
            await page.mouse.move(asa.x + asa.width / 2 - 60, asa.y + asa.height / 2 + 90, { steps: 10 });
            await page.waitForTimeout(300);
            ok('las líneas siguen durante el arrastre', JSON.stringify(await rombos()) !== JSON.stringify(rAntes));
            await page.mouse.up();
            await page.getByText('Splitter movido.').waitFor({ timeout: 15000 });
            await page.waitForTimeout(800);
            const despues = await lugarDe(sel), rDespues = await rombos();
            const delta = [despues[0] - antes[0], despues[1] - antes[1]];
            ok('se movió lo pedido', Math.abs(delta[0] + 60) <= 1 && Math.abs(delta[1] - 90) <= 1);
            const movidos = rDespues.filter((r, i) => Math.abs(r[0] - rAntes[i][0] - delta[0]) <= 1.5 && Math.abs(r[1] - rAntes[i][1] - delta[1]) <= 1.5).length;
            const quietos = rDespues.filter((r, i) => Math.abs(r[0] - rAntes[i][0]) <= 1.5 && Math.abs(r[1] - rAntes[i][1]) <= 1.5).length;
            ok(`sus 4 rombos se mueven igual y los otros 2 no (${movidos}/${quietos})`, movidos === 4 && quietos === 2);
            ok('un solo guardado', guardados.length === 1 && guardados[0].id === 990001);
            ok('el otro splitter no se guarda', !lugares[990002]);
            await page.screenshot({ path: `${OUT}/${tag}-movido.png` });

            // Recargar: queda donde se dejó.
            await abrir();
            const recargado = await lugarDe(sel);
            ok(`persiste tras recargar (${despues} → ${recargado})`, Math.abs(recargado[0] - despues[0]) <= 1 && Math.abs(recargado[1] - despues[1]) <= 1);
            await spl(990001).evaluate((x) => x.scrollIntoView({ block: 'center' }));
            await page.waitForTimeout(500);
            await page.screenshot({ path: `${OUT}/${tag}-recargado.png` });

            // Mover otra vez y Deshacer.
            const asa2 = await spl(990001).locator('.mr-spl__asa').boundingBox();
            await page.mouse.move(asa2.x + 5, asa2.y + 5); await page.mouse.down();
            await page.mouse.move(asa2.x + 45, asa2.y + 35, { steps: 6 }); await page.mouse.up();
            await page.getByText('Splitter movido.').waitFor({ timeout: 15000 });
            await page.locator('.mr-acc__aviso .q-btn', { hasText: 'Deshacer' }).click();
            await page.getByText('Splitter de regreso.').waitFor({ timeout: 15000 });
            await page.waitForTimeout(700);
            const regreso = await lugarDe(sel);
            ok(`Deshacer regresa (${recargado} → ${regreso})`, Math.abs(regreso[0] - recargado[0]) <= 1 && Math.abs(regreso[1] - recargado[1]) <= 1);

            // Menú de la bandera IN.
            await spl(990001).locator('.mr-spl__in .mr-spl__puerto').click();
            ok('menú de la fusión de entrada', await page.getByText('Editar fusión de entrada (dB)').isVisible());
            await page.screenshot({ path: `${OUT}/${tag}-menu-in.png` });
            ok('sin desborde', await page.evaluate(() => { const r = document.querySelector('.mr-ban'); return r.scrollWidth - r.clientWidth <= 1; }));
        } catch (e) { fallas++; console.log(tag, 'FALLA', e.message.slice(0, 2000)); await page.screenshot({ path: `${OUT}/${tag}-falla.png` }).catch(() => {}); }
        console.log(tag, 'errores de página:', JSON.stringify(errores), 'escrituras abortadas:', JSON.stringify(abortadas));
        ok('sin errores de página', !errores.length);
        await ctx.close();
    }
    await browser.close();
    console.log('fallas', fallas);
    process.exit(fallas ? 1 : 0);
})();
