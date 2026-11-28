// #2177 — «Banderas»: lado y orden de las entradas (criterio i de #2150). Solo DEV y SIN ESCRIBIR: la caja se sirve vacía y
// «agregar cable», «mover» y «capacidad» se SIMULAN aquí (con las entradas 1, 2 y 3 reales, para que traigan sus fusiones);
// cualquier otra escritura se aborta. Recargar vuelve a pedir la caja a esa simulación. La persistencia real la cubre
// tests/Feature/MapaRed/CajaEntradasColocacionTest.php.
// Uso: BUNDLE=<app.js de la rama> node deploy/circuito/medicion/caja-empalme-colocacion.cjs <idCaja>
const { chromium } = require('/var/www/megaisp/node_modules/playwright');
const SESION = '/home/meganet/circuito/sesion-80/prueba_admin.json';
const OUT = '/home/meganet/circuito/capturas-caja-empalme';
const [caja] = process.argv.slice(2);
if (!caja) { console.error('Falta el id de la caja'); process.exit(2); }

(async () => {
    const browser = await chromium.launch();
    let fallas = 0;
    const COMBOS = (process.env.COMBOS || '1366:light,1366:dark,1920:light,1920:dark').split(',').map((c) => c.split(':'));
    for (const [w, tema] of COMBOS) {
        const ancho = Number(w);
        const tag = `colocacion-${caja}-${ancho}-${tema}`;
        const ctx = await browser.newContext({ storageState: SESION, viewport: { width: ancho, height: ancho === 1366 ? 768 : 1000 } });
        await ctx.addInitScript((t) => { try { sessionStorage.setItem('layout-mode', t); } catch (e) {} }, tema);
        const page = await ctx.newPage();
        const errores = [], abortadas = [], simuladas = [], m = {};
        const ok = (nombre, cond) => { if (!cond) { fallas++; console.log(tag, 'NO PASA:', nombre); } };
        page.on('pageerror', (e) => errores.push(e.message.slice(0, 160)));
        if (process.env.BUNDLE) await page.route(/\/js\/app\.js(\?|$)/, (rt) => rt.fulfill({ path: process.env.BUNDLE, contentType: 'application/javascript' }));
        let real = null, capacidad = null;
        const puestas = []; // lo «guardado»: entradas agregadas con su lado y orden
        // Como el servidor: una conexión solo viaja si sus dos extremos están en la caja (equipo o entrada ya puesta).
        const presente = (p) => !!p && ((real.devices ?? []).some((d) => d.id === p.device_id) || puestas.some((r) => r.id === p.fiber_id));
        const vista = () => ({ ...real, routes: puestas, connections: (real.connections ?? []).filter((c) => presente(c.from) && presente(c.to)), ...(capacidad ? { capacidad_entradas: capacidad } : {}) });
        await page.route('**/mapa-red/**', async (rt) => {
            const rq = rt.request(), u = rq.url(), ruta = `${rq.method()} ${new URL(u).pathname}`;
            if (/layers\/configuration\//.test(u)) {
                try { real ??= await (await rt.fetch({ timeout: 120000 })).json(); } catch (e) { console.log(tag, 'la caja no respondió:', e.message.slice(0, 120)); return rt.abort().catch(() => {}); }
                return rt.fulfill({ json: vista() });
            }
            if (rq.method() === 'GET' || /preferencias|avaiables-routes/.test(u)) return rt.continue();
            if (/create-input\//.test(u)) {
                simuladas.push(ruta);
                const d = JSON.parse(rq.postData());
                const base = real.routes.find((r) => r.current_input === d.inputs);
                const orden = 1 + Math.max(0, ...puestas.filter((r) => r.lado === d.lado).map((r) => r.orden));
                puestas.push({ ...base, lado: d.lado, orden });
                m.altas = [...(m.altas ?? []), [d.inputs, d.lado]];
                return rt.fulfill({ json: vista() });
            }
            if (/entradas-colocacion/.test(u)) {
                simuladas.push(ruta);
                const d = JSON.parse(rq.postData());
                if ('capacidad_entradas' in d) capacidad = d.capacidad_entradas;
                for (const lado of ['izq', 'der']) (d[lado] ?? []).forEach((id, i) => Object.assign(puestas.find((r) => r.route_id === id), { lado, orden: i + 1 }));
                return rt.fulfill({ json: vista() });
            }
            abortadas.push(ruta);
            return rt.abort();
        });
        const entrada = (n) => page.locator('.mr-ban__entrada', { has: page.locator('.mr-ban__entradaNum', { hasText: new RegExp(`^\\s*Entrada ${n}\\s*$`) }) });
        const columnas = () => page.evaluate(() => ['izq', 'der'].map((l) => [...document.querySelectorAll(`.mr-ban [data-lado="${l}"] .mr-ban__entradaNum`)].map((e) => Number(e.textContent.replace(/\D/g, '')))));
        const lineas = () => page.evaluate(() => document.querySelectorAll('.mr-lin__svg [data-linea]').length);
        const esperar = (esperado) => page.waitForFunction((e) => JSON.stringify(['izq', 'der'].map((l) => [...document.querySelectorAll(`.mr-ban [data-lado="${l}"] .mr-ban__entradaNum`)].map((x) => Number(x.textContent.replace(/\D/g, ''))))) === e, JSON.stringify(esperado), { timeout: 20000 })
            .then(() => true, async () => { console.log(tag, 'columnas:', JSON.stringify(await columnas())); return false; });
        const haciaElCentro = () => page.evaluate(() => [...document.querySelectorAll('.mr-ban__entrada')].filter((e) => e.querySelector('.mr-ban__bandera')).every((e) => {
            const c = e.querySelector('.mr-ban__cable').getBoundingClientRect(), b = e.querySelector('.mr-ban__bandera').getBoundingClientRect();
            return e.closest('[data-lado]').dataset.lado === 'izq' ? b.left >= c.right : b.right <= c.left;
        }));
        const desborde = () => page.evaluate(() => { const r = document.querySelector('.mr-ban'); return r.scrollWidth - r.clientWidth; });
        const abrir = async () => {
            await page.goto(`http://192.168.105.11/mapa-red?nodo=caja:${caja}&abrir=configuracion`, { waitUntil: 'domcontentloaded', timeout: 150000 });
            const charola = page.locator('.q-tab', { hasText: 'Charola-1' }).first();
            await charola.waitFor({ state: 'visible', timeout: 150000 });
            await page.evaluate((t) => { document.documentElement.setAttribute('data-layout-mode', t); document.body.setAttribute('data-layout-mode', t); }, tema);
            await charola.click();
            await page.getByText('Banderas (nueva)', { exact: true }).click();
            await page.locator('.mr-ban__agregar').waitFor({ timeout: 90000 });
            await page.waitForTimeout(2000);
        };
        const agregar = async (lado) => {
            const antes = puestas.length;
            await page.locator('.mr-ban__agregar').click();
            const menu = page.locator('.q-menu', { has: page.locator('.mr-lado') });
            await menu.locator('.mr-lado .q-btn', { hasText: lado === 'izq' ? 'Izquierda' : 'Derecha' }).click();
            await menu.locator('.q-select').first().click();
            await page.locator('.q-menu .q-item').first().click({ timeout: 90000 });
            const distancia = menu.locator('input[type="number"]').last();
            await distancia.fill('10');
            await menu.locator('.q-btn', { hasText: 'Guardar' }).click();
            await entrada(antes + 1).waitFor({ timeout: 30000 });
            await page.waitForTimeout(700);
        };
        try {
            await abrir();
            ok('caja vacía al empezar', (await columnas()).flat().length === 0);
            await agregar('izq'); await agregar('izq'); await agregar('der');
            ok('dos a la izquierda y una a la derecha', await esperar([[1, 2], [3]]));
            for (const n of [1, 3]) {
                await entrada(n).locator('.mr-ban__tarjeta').click();
                await entrada(n).locator('.mr-ban__buffer .mr-band__etiqueta').first().click();
                await page.waitForTimeout(800);
            }
            m.lineas = await lineas();
            ok('hay fusiones dibujadas', m.lineas > 0);

            await entrada(2).locator('[aria-label="Subir la entrada 2"]').click();
            ok('la 2 sube', await esperar([[2, 1], [3]]));
            await entrada(2).locator('[aria-label="Mover la entrada 2 al lado derecho"]').click();
            ok('la 2 pasa a la derecha', await esperar([[1], [3, 2]]));
            await entrada(2).locator('.mr-ban__asa').dragTo(entrada(3).locator('.mr-ban__tarjeta'), { targetPosition: { x: 20, y: 5 } });
            ok('arrastrar la sube sobre la 3', await esperar([[1], [2, 3]]));
            // Mover un cable con su bandera abierta: se abre hacia el centro desde su nuevo lado y las líneas siguen.
            await entrada(1).locator('.mr-ban__asa').dragTo(page.locator('.mr-ban [data-lado="der"]'), { targetPosition: { x: 40, y: 5 } });
            ok('arrastrar entre columnas', await esperar([[], [1, 2, 3]]));
            await page.waitForTimeout(500);
            ok('banderas hacia el centro (derecha)', await haciaElCentro());
            await entrada(1).locator('[aria-label="Mover la entrada 1 al lado izquierdo"]').click();
            ok('la 1 regresa', await esperar([[1], [2, 3]]));
            await page.waitForTimeout(800);
            m.banderas = await page.locator('.mr-ban__bandera').count();
            ok('banderas siguen abiertas y hacia el centro', m.banderas === 2 && (await haciaElCentro()));
            m.lineasTrasMover = await lineas();
            ok('las fusiones siguen', m.lineasTrasMover > 0);
            ok('subir deshabilitado en la primera', await entrada(1).locator('[aria-label="Subir la entrada 1"]').isDisabled());

            await page.locator('.mr-ban__capacidad').click();
            await page.locator('.q-popup-edit input').fill('2');
            await page.locator('.q-popup-edit .q-btn', { hasText: 'Guardar' }).click();
            await page.locator('.mr-ban__aviso').waitFor({ timeout: 15000 });
            m.aviso = (await page.locator('.mr-ban__aviso').innerText()).trim();
            m.desborde = await desborde();
            ok('sin desborde', m.desborde <= 1);
            await page.screenshot({ path: `${OUT}/${tag}-movida.png` });

            await abrir();
            ok('al recargar se conserva', await esperar([[1], [2, 3]]));
            ok('al recargar vuelven las banderas', (await page.locator('.mr-ban__bandera').count()) === 2);
            ok('al recargar sigue el aviso de capacidad', (await page.locator('.mr-ban__aviso').count()) === 1);
            await page.getByText('Fusiones', { exact: true }).first().click();
            await page.locator('.mr-fus__cable').first().waitFor({ timeout: 60000 });
            await page.screenshot({ path: `${OUT}/${tag}-fusiones.png` });
        } catch (e) { fallas++; console.log(tag, 'FALLA', e.message.slice(0, 1500)); await page.screenshot({ path: `${OUT}/${tag}-falla.png` }).catch(() => {}); }
        console.log(tag, JSON.stringify(m));
        console.log(tag, 'errores de página:', JSON.stringify(errores), 'simuladas:', simuladas.length, 'abortadas:', JSON.stringify(abortadas));
        ok('sin errores de página', !errores.length);
        await ctx.close();
    }
    await browser.close();
    console.log('fallas', fallas);
    process.exit(fallas ? 1 : 0);
})();
