// #2151 — vista «Banderas (nueva)» de la caja de empalme en navegador real, claro y oscuro a 1366 y 1920.
// Solo DEV y SIN ESCRIBIR: fusionar, editar y deshacer se SIMULAN aquí; cualquier otra escritura se aborta.
// #2169: la caja se sirve sin conexiones y con los hilos cortados para tener hilos libres que jalar (un hilo, su calidad en dB, un buffer, Deshacer).
// #2174: agrega un splitter desde la barra (alta SIMULADA), conecta su IN y una salida a hilos y deshace.
// Uso: BUNDLE=<app.js de la rama> node deploy/circuito/medicion/caja-empalme-banderas.cjs <idCaja>
const { chromium } = require('/var/www/megaisp/node_modules/playwright');
const SESION = '/home/meganet/circuito/sesion-80/prueba_admin.json';
const OUT = '/home/meganet/circuito/capturas-caja-empalme';
const [caja] = process.argv.slice(2);
if (!caja) { console.error('Falta el id de la caja'); process.exit(2); }

(async () => {
    const browser = await chromium.launch();
    let fallas = 0;
    const COMBOS = (process.env.COMBOS || "1366:light,1366:dark,1920:light,1920:dark").split(",").map((c) => c.split(":"));
    for (const [w, tema] of COMBOS) {
        const ancho = Number(w);
        const tag = `banderas-${caja}-${ancho}-${tema}`;
        const ctx = await browser.newContext({ storageState: SESION, viewport: { width: ancho, height: ancho === 1366 ? 768 : 1000 } });
        await ctx.addInitScript((t) => { try { sessionStorage.setItem('layout-mode', t); } catch (e) {} }, tema);
        const page = await ctx.newPage();
        const errores = []; const abortadas = []; const m = {};
        const ok = (nombre, cond) => { if (!cond) { fallas++; console.log(tag, 'NO PASA:', nombre); } };
        page.on('pageerror', (e) => errores.push(e.message.slice(0, 160)));
        if (process.env.BUNDLE) await page.route(/\/js\/app\.js(\?|$)/, (rt) => rt.fulfill({ path: process.env.BUNDLE, contentType: 'application/javascript' }));
        let config = null, siguiente = 750000;
        const simuladas = [];
        // Lo «guardado» en la simulación: splitters dados de alta y conexiones vivas.
        const creados = []; let guardadas = [];
        const PUERTO = 'App\\Modules\\Addons\\MapaRed\\Models\\MapaRedDevicePort';
        await page.route('**/mapa-red/**', async (rt) => {
            const rq = rt.request(), u = rq.url();
            if (/layers\/configuration\//.test(u)) {
                const r = await rt.fetch({ timeout: 120000 });
                config = { ...(await r.json()), connections: [] };
                // Un cable que pasa sin cortar no deja hilos libres (entra dos veces): se sirve como cortado, solo en el navegador.
                (config.routes ?? []).forEach((ruta) => (ruta.fibers ?? []).forEach((f) => { f.current_cut ??= { fiber_id: f.id, current_input: f.current_input, state: 'cut' }; }));
                return rt.fulfill({ json: config });
            }
            // El 80 sirve el PHP de main: la pérdida típica por relación (config mapared) se completa aquí si aún no viaja.
            if (/api\/cajas\/\d+\/completa/.test(u)) {
                const r = await rt.fetch({ timeout: 120000 });
                if (!r.ok()) return rt.fulfill({ response: r });
                return rt.fulfill({ json: { perdida_splitter_db: { '1:2': 3.7, '1:4': 7.2, '1:8': 10.5, '1:16': 13.8, '1:32': 17.2 }, ...(await r.json()) } });
            }
            if (rq.method() === 'GET' || /preferencias/.test(u)) return rt.continue();
            const ruta = `${rq.method()} ${new URL(u).pathname}`;
            if (rq.method() === 'POST' && /mapa-red\/api\/devices$/.test(u)) {
                simuladas.push(ruta);
                const d = { ...JSON.parse(rq.postData()), id: 990001 };
                d.ports = ['IN', ...Array.from({ length: d.data.ports }, (_, i) => `0${i + 1}`)].map((name, i) => {
                    const type = i ? 'out' : 'in', id = 9900010 + i;
                    return { id, name, type, device_id: d.id, model_type: PUERTO, element_id: `splitter-port-${type}-${id}`, device_type: 'splitter', selected: false };
                });
                creados.push(d);
                return rt.fulfill({ json: d });
            }
            if (/connections-multiple/.test(u)) {
                simuladas.push(ruta);
                // Como el servidor (respuestaDelta), cada conexión viaja con sus extremos `from`/`to` cargados.
                const extremo = (id, tipo) => (tipo === PUERTO ? [...config.devices, ...creados].flatMap((d) => d.ports ?? []) : (config.routes ?? []).flatMap((r) => r.fibers ?? [])).find((x) => x.id === id);
                const nuevas = JSON.parse(rq.postData()).connections.map((c) => ({ ...c, id: siguiente++, from: extremo(c.from_id, c.from_type), to: extremo(c.to_id, c.to_type) })); guardadas.push(...nuevas); return rt.fulfill({ json: { delta: true, removed: [], cuts: [], ports: [], connections: nuevas } });
            }
            if (/quitar-varias/.test(u)) { simuladas.push(ruta); const ids = JSON.parse(rq.postData()).ids; guardadas = guardadas.filter((c) => !ids.includes(c.id)); return rt.fulfill({ json: { ...config, devices: [...config.devices, ...creados], connections: guardadas } }); }
            if (rq.method() === 'PUT' && /api\/connections\/\d+$/.test(u)) { simuladas.push(ruta); return rt.fulfill({ json: JSON.parse(rq.postData()) }); }
            abortadas.push(ruta);
            return rt.abort();
        });
        const nodos = (sel) => page.evaluate((s) => document.querySelector(s)?.getElementsByTagName('*').length ?? 0, sel);
        // Milisegundos desde el clic hasta que aparece lo esperado y se pinta.
        const medir = async (nombre, clic, listo) => {
            const t0 = Date.now();
            await clic();
            await listo();
            await page.evaluate(() => new Promise((r) => requestAnimationFrame(() => requestAnimationFrame(r))));
            m[nombre] = { ms: Date.now() - t0, nodos: await nodos(nombre === 'fusiones' ? '.mr-fus' : '.mr-ban') };
        };
        const entrada = (n) => page.locator('.mr-ban__entrada', { has: page.locator('.mr-ban__entradaNum', { hasText: new RegExp(`^\\s*Entrada ${n}\\s*$`) }) });
        const medidas = () => page.evaluate(() => {
            const r = document.querySelector('.mr-ban'), caja = r.getBoundingClientRect();
            const fuera = [...r.querySelectorAll('.mr-ban__cable, .mr-ban__bandera')].filter((e) => { const b = e.getBoundingClientRect(); return b.left < caja.left - 1 || b.right > caja.right + 1; }).length;
            const col = (l) => r.querySelector(`[data-lado="${l}"]`).getBoundingClientRect();
            const centro = [...r.querySelectorAll('.mr-ban__entrada')].filter((e) => e.querySelector('.mr-ban__bandera')).every((e) => {
                const c = e.querySelector('.mr-ban__cable').getBoundingClientRect(), b = e.querySelector('.mr-ban__bandera').getBoundingClientRect();
                return e.classList.contains('mr-ban__entrada--izq') ? b.left >= c.right : b.right <= c.left;
            });
            return { desborde: r.scrollWidth - r.clientWidth, fuera, haciaElCentro: centro, columnas: col('izq').right <= col('der').left,
                entradas: ['izq', 'der'].map((l) => [...r.querySelectorAll(`[data-lado="${l}"] .mr-ban__entradaNum`)].map((e) => Number(e.textContent.replace(/\D/g, '')))) };
        });
        try {
            await page.goto(`http://192.168.105.11/mapa-red?nodo=caja:${caja}&abrir=configuracion`, { waitUntil: 'domcontentloaded', timeout: 150000 });
            const charola = page.locator('.q-tab', { hasText: 'Charola-1' }).first();
            await charola.waitFor({ state: 'visible', timeout: 150000 });
            await page.evaluate((t) => { document.documentElement.setAttribute('data-layout-mode', t); document.body.setAttribute('data-layout-mode', t); }, tema);
            await medir('fusiones', () => charola.click(), () => page.locator('.mr-fus__cable').first().waitFor({ timeout: 90000 }));
            await page.waitForTimeout(5000);
            m.fusiones.nodos = await nodos('.mr-fus');

            await medir('cerradas', () => page.getByText('Banderas (nueva)', { exact: true }).click(), () => page.locator('.mr-ban__tarjeta').first().waitFor({ timeout: 60000 }));
            ok('nada desplegado al entrar', (await page.locator('.mr-ban__bandera').count()) === 0);
            const buffer = (n, i) => entrada(n).locator('.mr-ban__buffer').nth(i);
            const hilo = (n, i) => entrada(n).locator('.mr-ban__hilo').nth(i);
            const jalar = async (origen, destino) => {
                for (const e of [destino, origen]) await e.evaluate((x) => x.scrollIntoView({ block: 'nearest' }));
                const a = await origen.locator('.mr-band__punto').boundingBox(), b = await destino.locator('.mr-band__etiqueta').boundingBox();
                await page.mouse.move(a.x + a.width / 2, a.y + a.height / 2); await page.mouse.down();
                await page.mouse.move(b.x + b.width / 2, b.y + b.height / 2, { steps: 12 }); await page.mouse.up();
            };
            const fusionar = async (titulo, hecho) => {
                await page.getByText(titulo).waitFor({ timeout: 15000 });
                await page.screenshot({ path: `${OUT}/${tag}-previa.png` });
                await page.locator('.q-dialog .q-btn', { hasText: 'Fusionar' }).last().click();
                await page.getByText(hecho).waitFor({ timeout: 15000 });
                await page.waitForTimeout(700);
            };
            await medir('cableAbierto', () => entrada(1).locator('.mr-ban__tarjeta').click(), () => buffer(1, 0).waitFor({ timeout: 60000 }));
            await medir('bufferAbierto', () => buffer(1, 0).locator('.mr-band__etiqueta').click(), () => hilo(1, 11).waitFor({ timeout: 60000 }));
            ok('doce hilos', (await entrada(1).locator('.mr-ban__hilo').count()) === 12);
            await entrada(2).locator('.mr-ban__tarjeta').click();
            await buffer(2, 0).locator('.mr-band__etiqueta').click();
            await page.waitForTimeout(1500);
            m.medidas = await medidas();
            ok('sin desborde', m.medidas.desborde <= 1 && !m.medidas.fuera);
            ok('banderas hacia el centro', m.medidas.haciaElCentro && m.medidas.columnas);
            ok('lados por paridad', m.medidas.entradas[0].every((n) => n % 2 === 1) && m.medidas.entradas[1].every((n) => n % 2 === 0));
            m.sinBarraHorizontal = await page.evaluate(() => [...document.querySelectorAll('.mr-ban .mr-band, .mr-ban .mr-band__lista')].every((e) => e.scrollWidth - e.clientWidth <= 1));
            ok('banderas sin barra horizontal', m.sinBarraHorizontal);

            // Un hilo: jalar, vista previa, fusionar y editar su calidad desde el rombo.
            await page.locator('.mr-ban__modos .q-btn', { hasText: /hilo/i }).click();
            await jalar(hilo(1, 0), hilo(2, 0));
            await fusionar('Vas a fusionar 1 hilo', '1 hilo fusionado.');
            const rombo = page.locator('button.mr-lin__rombo');
            ok('un rombo sin medir', (await rombo.count()) === 1 && (await rombo.getAttribute('data-calidad')) === 'sin-dato');
            await rombo.click();
            await page.getByText('Editar empalme y calidad (dB)').click();
            await page.locator('#object-loss_insertion_db, input[for="object-loss_insertion_db"], .q-dialog input[type="number"]').first().fill('0.5');
            await page.locator('.q-dialog .q-btn', { hasText: 'Aceptar' }).click();
            await page.getByText('Empalme guardado.').waitFor({ timeout: 15000 });
            await page.waitForTimeout(700);
            m.calidadEditada = await rombo.getAttribute('data-calidad');
            ok('rombo en rojo tras editar', m.calidadEditada === 'mala');
            await page.screenshot({ path: `${OUT}/${tag}-hilo-editado.png` });

            // Un buffer: jalar sobre el buffer del otro cable y Deshacer, sin dejar huérfanas.
            await page.locator('.mr-ban__modos .q-btn', { hasText: /buffer/i }).click();
            await jalar(buffer(1, 2), buffer(2, 2));
            await fusionar('Vas a fusionar 12 hilos', '12 hilos fusionados.');
            m.lineasBuffer = await page.locator('[data-linea="buffer"]').count();
            ok('línea de buffer', m.lineasBuffer === 1 && (await rombo.count()) === 2);
            await page.screenshot({ path: `${OUT}/${tag}-buffer-fusionado.png` });
            await page.locator('.mr-acc__aviso .q-btn', { hasText: 'Deshacer' }).click();
            await page.getByText('Fusión deshecha.').waitFor({ timeout: 15000 });
            await page.waitForTimeout(700);
            m.rombosTrasDeshacer = await rombo.count();
            ok('deshecho', (await page.locator('[data-linea="buffer"]').count()) === 0);

            // Cambiar de vista y volver conserva lo abierto; cerrar una bandera deja la otra.
            await page.getByText('Fusiones', { exact: true }).first().click(); await page.waitForTimeout(1500);
            await page.getByText('Banderas (nueva)', { exact: true }).click(); await page.waitForTimeout(1500);
            ok('sigue abierto al volver', (await page.locator('.mr-ban__bandera').count()) === 2);
            await entrada(2).locator('.mr-band__cerrar').click(); await page.waitForTimeout(500);
            ok('cerrar solo cierra esa', (await page.locator('.mr-ban__bandera').count()) === 1);

            // #2174 — splitter: alta desde la barra, IN a un hilo (toma su color), una salida a otro hilo y Deshacer.
            await entrada(2).locator('.mr-ban__tarjeta').click();
            await buffer(2, 1).locator('.mr-band__etiqueta').click();
            await page.locator('.q-toolbar .q-btn', { hasText: 'call_split' }).click();
            const alta = page.locator('.q-dialog .q-card').filter({ has: page.locator('h6', { hasText: /Adicionar\s+splitter/ }) });
            await alta.locator('input').first().fill('Splitter de prueba');
            await alta.locator('.q-field', { has: page.locator('input[role="combobox"], .q-field__native') }).nth(1).click();
            await page.locator('.q-menu .q-item', { hasText: /^\s*8\s*$/ }).click();
            await alta.locator('.q-btn', { hasText: 'Guardar' }).click();
            const spl = page.locator('.mr-spl[data-splitter="990001"]');
            await spl.waitFor({ timeout: 15000 });
            m.splitter = (await spl.innerText()).replace(/\s+/g, ' ').trim();
            ok('nombre, relación y pérdida', /Splitter de prueba/.test(m.splitter) && /1:8/.test(m.splitter) && /10\.5 dB/.test(m.splitter));
            const entradaSpl = spl.locator('.mr-spl__in .mr-spl__puerto');
            const salidas = spl.locator('.mr-spl__salidas .mr-spl__puerto');
            ok('IN y ocho salidas numeradas', (await entradaSpl.innerText()) === 'IN' && (await salidas.allInnerTexts()).join() === '1,2,3,4,5,6,7,8');
            const fondo = (l) => l.evaluate((x) => getComputedStyle(x).backgroundColor);
            const colorHilo = (l) => l.locator('.mr-band__punto').evaluate((x) => getComputedStyle(x, '::after').backgroundColor);
            const jalarEntre = async (origen, destino) => {
                for (const e of [destino, origen]) await e.evaluate((x) => x.scrollIntoView({ block: 'nearest' }));
                const a = await origen.boundingBox(), b = await destino.boundingBox();
                await page.mouse.move(a.x + a.width / 2, a.y + a.height / 2); await page.mouse.down();
                await page.mouse.move(b.x + b.width / 2, b.y + b.height / 2, { steps: 12 }); await page.mouse.up();
            };
            const antesSpl = await rombo.count();
            const fondoLibre = await fondo(entradaSpl);
            await page.locator('.mr-ban__modos .q-btn', { hasText: /hilo/i }).click();
            const h3 = hilo(1, 2);
            await jalarEntre(h3.locator('.mr-band__punto'), entradaSpl);
            await fusionar('Vas a conectar el splitter', 'Splitter conectado.');
            m.colorIn = [fondoLibre, await fondo(entradaSpl), await colorHilo(h3)];
            ok('el IN toma el color del hilo', m.colorIn[1] === m.colorIn[2] && m.colorIn[1] !== m.colorIn[0]);
            ok('rombo del IN', (await rombo.count()) === antesSpl + 1);
            // Desde una salida hacia un hilo de la derecha (arrastre desde el puerto).
            const h4 = hilo(2, 3);
            await jalarEntre(salidas.nth(0), h4.locator('.mr-band__etiqueta'));
            await fusionar('Vas a conectar el splitter', 'Splitter conectado.');
            ok('la salida toma el color de su hilo', (await fondo(salidas.nth(0))) === (await colorHilo(h4)));
            ok('rombo de la salida', (await rombo.count()) === antesSpl + 2);
            m.estadoHilo = (await h3.locator('.mr-band__fin').innerText()).trim();
            ok('el hilo dice a qué splitter va', /Splitter de prueba · IN/.test(m.estadoHilo));
            m.splitterMedidas = await page.evaluate(() => {
                const r = document.querySelector('.mr-ban'), col = (l) => r.querySelector(`[data-lado="${l}"]`).getBoundingClientRect();
                const c = r.querySelector('.mr-ban__splitters').getBoundingClientRect();
                const fuera = [...r.querySelectorAll('.mr-spl')].filter((e) => e.scrollWidth - e.clientWidth > 1).length;
                return { desborde: r.scrollWidth - r.clientWidth, alCentro: col('izq').right <= c.left && c.right <= col('der').left, fuera };
            });
            ok('splitter al centro y sin desborde', m.splitterMedidas.desborde <= 1 && m.splitterMedidas.alCentro && !m.splitterMedidas.fuera);
            ok('banderas sin barra horizontal con splitter', await page.evaluate(() => [...document.querySelectorAll('.mr-ban .mr-band, .mr-ban .mr-band__lista')].every((e) => e.scrollWidth - e.clientWidth <= 1)));
            await page.evaluate(() => document.querySelector('.mr-ban').closest('.q-page-container')?.scrollIntoView());
            await spl.evaluate((x) => x.scrollIntoView({ block: 'center' }));
            await page.waitForTimeout(700);
            await page.screenshot({ path: `${OUT}/${tag}-splitter.png` });
            await page.locator('.mr-acc__aviso .q-btn', { hasText: 'Deshacer' }).click();
            await page.getByText('Fusión deshecha.').waitFor({ timeout: 15000 });
            await page.waitForTimeout(700);
            ok('Deshacer quita solo la salida', (await rombo.count()) === antesSpl + 1 && (await fondo(entradaSpl)) === m.colorIn[2]);
            m.simuladas = simuladas.length;
        } catch (e) { fallas++; console.log(tag, 'FALLA', e.message.slice(0, 2500)); await page.screenshot({ path: `${OUT}/${tag}-falla.png` }).catch(() => {}); }
        console.log(tag, JSON.stringify(m));
        console.log(tag, 'errores de página:', JSON.stringify(errores), 'escrituras abortadas:', JSON.stringify(abortadas));
        ok('sin errores de página', !errores.length);
        await ctx.close();
    }
    await browser.close();
    console.log('fallas', fallas);
    process.exit(fallas ? 1 : 0);
})();
