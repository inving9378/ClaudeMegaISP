// #2313 — caja de empalme: al soltar el splitter abajo/derecha, la vista se desplaza hasta verlo completo.
// Solo DEV y SIN ESCRIBIR: el splitter 1:16 y su guardado se SIMULAN; cualquier otra escritura se aborta.
// Uso: SESION=<storageState.json> [BUNDLE=<app.js de la rama>] [DEMORA=<ms>] [COMBOS=1366:dark,1366:light:reducido] node deploy/circuito/medicion/caja-empalme-vista-2313.cjs <idCaja>
const fs = require('fs');
const path = require('path');
const { chromium } = require('/var/www/megaisp/node_modules/playwright');
const SESION = process.env.SESION || '/home/meganet/circuito/sesion-80/prueba_admin.json';
const OUT = '/home/meganet/circuito/capturas-caja-empalme';
const [caja] = process.argv.slice(2);
if (!caja) { console.error('Falta el id de la caja'); process.exit(2); }
const PUERTO = 'App\\Modules\\Addons\\MapaRed\\Models\\MapaRedDevicePort';
const ID = 990001;
const DEMORA = Number(process.env.DEMORA || 4000);

(async () => {
    fs.mkdirSync(OUT, { recursive: true });
    const browser = await chromium.launch();
    let fallas = 0;
    const COMBOS = (process.env.COMBOS || '1366:dark,1920:light,1366:light,1920:dark').split(',').map((c) => c.split(':'));
    for (const [w, tema, reducido] of COMBOS) {
        const ancho = Number(w);
        const tag = `vista2313-${ancho}-${tema}${reducido ? '-reducido' : ''}`;
        const ctx = await browser.newContext({ storageState: SESION, viewport: { width: ancho, height: ancho === 1366 ? 768 : 950 }, reducedMotion: reducido ? 'reduce' : 'no-preference' });
        await ctx.addInitScript((t) => { try { sessionStorage.setItem('layout-mode', t); } catch (e) {} }, tema);
        await ctx.addInitScript(() => {
            window.__scrolls = [];
            for (const metodo of ['scrollIntoView', 'scrollTo', 'scrollBy']) {
                const original = Element.prototype[metodo];
                Element.prototype[metodo] = function (...a) {
                    if (this.matches('.mr-spl, .mr-spl *') || this.querySelector?.('.mr-spl')) window.__scrolls.push({ metodo, ...(typeof a[0] === 'object' ? a[0] : {}) });
                    return original.apply(this, a);
                };
            }
        });
        const page = await ctx.newPage();
        const errores = []; const abortadas = []; let lugar = null;
        const ok = (nombre, cond) => { if (!cond) { fallas++; console.log(tag, 'NO PASA:', nombre); } };
        page.on('pageerror', (e) => errores.push(e.message.slice(0, 160)));
        if (process.env.BUNDLE) {
            const dir = path.dirname(process.env.BUNDLE);
            await page.route(/\/js\/[^?]+\.js(\?|$)/, (rt) => {
                const f = path.join(dir, new URL(rt.request().url()).pathname.replace(/^\/js\//, ''));
                return fs.existsSync(f) ? rt.fulfill({ path: f, contentType: 'application/javascript' }) : rt.continue();
            });
        }
        const simular = (config) => {
            const charola = config.devices.find((d) => d.type === 'charole');
            const nombres = ['IN', ...Array.from({ length: 16 }, (_, i) => String(i + 1).padStart(2, '0'))];
            const splitter = {
                id: ID, name: 'Splitter de prueba', type: 'splitter', parent_id: charola.id, layer_id: Number(caja), orientation: 'right', data: { ports: 16 },
                color_splitter: 'blanco', banderas_dx: lugar?.dx ?? null, banderas_dy: lugar?.dy ?? null, position_x: 20, position_y: 20,
                ports: nombres.map((name, i) => {
                    const type = i ? 'out' : 'in', pid = ID * 100 + i;
                    return { id: pid, name, type, device_id: ID, model_type: PUERTO, element_id: `splitter-port-${type}-${pid}`, device_type: 'splitter', selected: false, color_cola: null };
                }),
            };
            return { ...config, devices: [charola, splitter], connections: [], conexiones_ligeras: undefined };
        };
        await page.route('**/mapa-red/**', async (rt) => {
            const rq = rt.request(), u = rq.url();
            if (/layers\/configuration\//.test(u)) {
                const r = await rt.fetch({ timeout: 120000 });
                return rt.fulfill({ json: simular(await r.json()) });
            }
            if (rq.method() === 'GET' || /preferencias/.test(u)) return rt.continue();
            if (rq.method() === 'PUT' && /layers\/\d+\/disposicion$/.test(u)) {
                const s = JSON.parse(rq.postData()).splitters_banderas?.[0];
                // El guardado tarda a propósito: la vista no debe esperar la respuesta.
                if (s) { await new Promise((r) => setTimeout(r, DEMORA)); lugar = { dx: s.dx, dy: s.dy }; return rt.fulfill({ json: { ok: true } }); }
            }
            abortadas.push(`${rq.method()} ${new URL(u).pathname}`);
            return rt.abort();
        });

        /** Cuánto del splitter queda fuera del área que se desplaza y qué piezas suyas quedan tapadas. */
        const medir = () => page.evaluate((id) => {
            const s = document.querySelector(`.mr-spl[data-splitter="${id}"]`);
            const cadena = [];
            for (let c = s.parentElement; c; c = c.parentElement) {
                const o = getComputedStyle(c).overflowY;
                if (o !== 'visible') cadena.push({ clase: String(c.className).slice(0, 60), o, top: Math.round(c.scrollTop), alto: c.clientHeight, total: c.scrollHeight });
            }
            const r = s.getBoundingClientRect();
            const tapados = [...s.querySelectorAll('.mr-spl__cab, .mr-spl__puerto')].filter((p) => {
                const b = p.getBoundingClientRect();
                const en = document.elementFromPoint(b.left + b.width / 2, b.top + b.height / 2);
                return !(en && s.contains(en));
            }).map((p) => p.textContent.trim().slice(0, 12));
            return { caja: [Math.round(r.left), Math.round(r.top), Math.round(r.right), Math.round(r.bottom)], ventana: [innerWidth, innerHeight], tapados, cadena, scrolls: window.__scrolls };
        }, ID);
        const desplazado = (m) => m.cadena.map((c) => c.top).join();

        try {
            await page.goto(`http://192.168.105.11/mapa-red?nodo=caja:${caja}&abrir=configuracion`, { waitUntil: 'domcontentloaded', timeout: 150000 });
            const charola = page.locator('.q-tab', { hasText: 'Charola-1' }).first();
            await charola.waitFor({ state: 'visible', timeout: 150000 });
            await page.evaluate((t) => { document.documentElement.setAttribute('data-layout-mode', t); document.body.setAttribute('data-layout-mode', t); }, tema);
            await charola.click();
            await page.waitForTimeout(1500);
            await page.getByText('Banderas (nueva)', { exact: true }).click();
            const spl = page.locator(`.mr-spl[data-splitter="${ID}"]`);
            await spl.waitFor({ timeout: 60000 });
            await page.waitForTimeout(2000);
            console.log(tag, 'inicial', JSON.stringify(await medir()));
            const arrastrar = async (dx, hastaY) => {
                const a = await spl.locator('.mr-spl__asa').boundingBox();
                const x = a.x + a.width / 2, y = a.y + a.height / 2;
                await page.mouse.move(x, y); await page.mouse.down();
                await page.mouse.move(x + dx, hastaY ?? y, { steps: 12 });
                await page.waitForTimeout(250);
                await page.mouse.up();
                await page.waitForTimeout(1500);
                const sinRespuesta = await medir();
                await page.getByText('Splitter movido.').first().waitFor({ timeout: 15000 });
                await page.waitForTimeout(1500);
                return sinRespuesta;
            };
            const completo = (m) => m.caja[1] >= 0 && m.caja[3] <= m.ventana[1] && !m.tapados.length;
            // Abajo y a la derecha, hasta el borde de la pantalla.
            const antesDeGuardar = await arrastrar(120, page.viewportSize().height - 15);
            ok('completo a la vista sin esperar el guardado', completo(antesDeGuardar));
            const abajo = await medir();
            console.log(tag, 'abajo', JSON.stringify(abajo), 'guardado', JSON.stringify(lugar));
            await page.screenshot({ path: `${OUT}/${tag}-abajo.png` });
            ok('completo a la vista tras soltar abajo', completo(abajo));
            const comportamiento = abajo.scrolls.at(-1)?.behavior;
            ok(`movimiento según la preferencia (${comportamiento})`, !comportamiento || comportamiento === (reducido ? 'instant' : 'smooth'));
            // Un movimiento corto con todo a la vista no desplaza nada.
            await arrastrar(-30, null);
            const quieto = await medir();
            console.log(tag, 'quieto', JSON.stringify(quieto));
            ok(`sin salto si ya se ve completo (${desplazado(abajo)} → ${desplazado(quieto)})`, !completo(abajo) || desplazado(abajo) === desplazado(quieto));
        } catch (e) { fallas++; console.log(tag, 'FALLA', e.message.slice(0, 1500)); await page.screenshot({ path: `${OUT}/${tag}-falla.png` }).catch(() => {}); }
        console.log(tag, 'errores de página:', JSON.stringify(errores), 'escrituras abortadas:', JSON.stringify(abortadas));
        ok('sin errores de página', !errores.length);
        await ctx.close();
    }
    await browser.close();
    console.log('fallas', fallas);
    process.exit(fallas ? 1 : 0);
})();
