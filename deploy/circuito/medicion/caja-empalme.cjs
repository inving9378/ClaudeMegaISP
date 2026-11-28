// #2063 — «Configurar caja de empalme» en navegador real, claro y oscuro a 1366 y 1920. Solo DEV y SIN ESCRIBIR:
// toda escritura del mapa se aborta o se simula aquí (guardar y deshacer una fusión nunca llegan al servidor).
// Uso: node deploy/circuito/medicion/caja-empalme.cjs <idCaja> <antes|despues|prueba>
//   BUNDLE=<app.js> sirve el paquete de la rama. «prueba» sustituye la configuración por dos cables de 96 hilos.
const { chromium } = require('/var/www/megaisp/node_modules/playwright');
const SESION = '/home/meganet/circuito/sesion-80/prueba_admin.json';
const OUT = '/home/meganet/circuito/capturas-caja-empalme';
const [caja, etapa = 'despues'] = process.argv.slice(2);
if (!caja) { console.error('Falta el id de la caja'); process.exit(2); }

const cable = (routeId, input, base) => ({
    id: routeId, route_id: routeId, current_input: input, text_node: `Cable ${input === 1 ? 'A' : 'B'}`, direction: input === 1 ? 'right' : 'left', position_x: input * 300, position_y: 20,
    fibers: Array.from({ length: 96 }, (_, i) => ({ id: base + i, fiber_id: routeId, number: (i % 24) + 1, buffer: Math.floor(i / 24) + 1, parent_buffer: null, current_cut: null,
        current_input: input, element_id: `polyline-port-${base + i}-${routeId}`, model_type: 'App\\Modules\\Addons\\MapaRed\\Models\\MapaRedFiber' })),
});
const configPrueba = () => {
    const A = cable(900001, 1, 800000), B = cable(900002, 2, 810000);
    const connections = [...Array(27).keys()].map((i) => ({ id: 700000 + i, connection_type: 'fiber-to-fiber', from_type: A.fibers[i].model_type, to_type: B.fibers[i].model_type,
        from_id: A.fibers[i].id, from_route_id: A.route_id, from_input: 1, from_element: A.fibers[i].element_id, to_id: B.fibers[i].id, to_route_id: B.route_id, to_input: 2, to_element: B.fibers[i].element_id,
        from: A.fibers[i], to: B.fibers[i], data: { type: 'fusion', loss_insertion_db: 0.05 } }));
    return { inputs: 2, routes: [A, B], connections, devices: [{ id: 600000, name: 'Charola', type: 'charole', parent_id: null, ports: [] }] };
};

(async () => {
    const browser = await chromium.launch();
    let fallas = 0;
    for (const ancho of [1366, 1920]) for (const tema of ['light', 'dark']) {
        const tag = `${etapa}-${etapa === 'prueba' ? 'dos-cables' : caja}-${ancho}-${tema}`;
        const ctx = await browser.newContext({ storageState: SESION, viewport: { width: ancho, height: ancho === 1366 ? 768 : 1000 } });
        await ctx.addInitScript((t) => { try { sessionStorage.setItem('layout-mode', t); } catch (e) {} }, tema);
        const page = await ctx.newPage();
        const errores = []; const escrituras = [];
        page.on('pageerror', (e) => errores.push(e.message.slice(0, 160)));
        if (process.env.BUNDLE) await page.route(/\/js\/app\.js(\?|$)/, (rt) => rt.fulfill({ path: process.env.BUNDLE, contentType: 'application/javascript' }));
        await page.route('**/mapa-red/api/**', async (rt) => {
            const rq = rt.request(), u = rq.url();
            if (etapa === 'prueba' && /layers\/configuration\//.test(u)) return rt.fulfill({ json: configPrueba() });
            if (rq.method() === 'GET' || /preferencias|layers\/configuration\//.test(u)) return rt.continue();
            escrituras.push(`${rq.method()} ${new URL(u).pathname}`);
            if (/connections-multiple/.test(u)) return rt.fulfill({ json: { delta: true, removed: [], cuts: [], ports: [], connections: JSON.parse(rq.postData()).connections.map((c, i) => ({ ...c, id: 750000 + i })) } });
            if (/quitar-varias/.test(u)) return rt.fulfill({ json: configPrueba() });
            return rt.abort();
        });
        try {
            await page.goto(`http://192.168.105.11/mapa-red?nodo=caja:${caja}&abrir=configuracion`, { waitUntil: 'domcontentloaded', timeout: 150000 });
            const charola = page.locator('.q-tab', { hasText: 'Charola-1' }).first();
            await charola.waitFor({ state: 'visible', timeout: 150000 });
            await page.evaluate((t) => { document.documentElement.setAttribute('data-layout-mode', t); document.body.setAttribute('data-layout-mode', t); }, tema);
            await charola.click();
            await page.waitForTimeout(6000);
            await page.screenshot({ path: `${OUT}/${tag}.png` });
            if (etapa !== 'antes') {
                const m = await page.evaluate(() => {
                    const raiz = document.querySelector('.mr-fus');
                    if (!raiz) return null;
                    const n = {};
                    raiz.querySelectorAll('[data-nivel]').forEach((e) => (n[e.dataset.nivel] = (n[e.dataset.nivel] || 0) + 1));
                    const grosor = [...raiz.querySelectorAll('.mr-fus__linea')].map((e) => e.getBoundingClientRect().height);
                    return { niveles: n, grosores: [...new Set(grosor)], rombos: raiz.querySelectorAll('.mr-fus__rombo').length, desborde: raiz.scrollWidth - raiz.clientWidth, sinFusionar: [...raiz.querySelectorAll('.mr-fus__texto--centro')].filter((e) => e.textContent.trim() === 'sin fusionar').length };
                });
                console.log(tag, JSON.stringify(m));
                if (!m || m.desborde > 1) fallas++;
            }
            if (etapa === 'prueba') {
                // Modo «Un buffer»: jalar el buffer 3 de la izquierda sobre el buffer 3 de la derecha → vista previa → fusionar → deshacer.
                const punta = page.locator('.mr-fus__celda--izq .mr-fus__hilo--buffer .mr-fus__punta').first();
                await punta.scrollIntoViewIfNeeded();
                const destino = page.locator('.mr-fus__celda--der .mr-fus__hilo--buffer:has(.mr-fus__punta)').first();
                const a = await punta.boundingBox(), b = await destino.boundingBox();
                await page.mouse.move(a.x + a.width / 2, a.y + a.height / 2); await page.mouse.down();
                await page.mouse.move(b.x + b.width / 2, b.y + b.height / 2, { steps: 12 }); await page.mouse.up();
                await page.getByText('Vas a fusionar 24 hilos').waitFor({ timeout: 10000 });
                await page.waitForTimeout(500);
                await page.screenshot({ path: `${OUT}/${tag}-previa.png` });
                await page.locator('.q-dialog .q-btn', { hasText: 'Fusionar' }).last().click();
                await page.getByText('24 hilos fusionados.').waitFor({ timeout: 10000 });
                await page.waitForTimeout(500);
                await page.screenshot({ path: `${OUT}/${tag}-fusionado.png` });
                const gruesas = await page.locator('.mr-fus__linea--buffer').count();
                await page.locator('.mr-acc__aviso .q-btn', { hasText: 'Deshacer' }).click();
                await page.getByText('Fusión deshecha.').waitFor({ timeout: 10000 });
                const tras = await page.locator('.mr-fus__linea--buffer').count();
                // Abrir un buffer sin fusionar muestra sus hilos; el rombo abre editar y eliminar.
                await page.locator('.mr-fus__hilo--buffer').first().click(); await page.waitForTimeout(500);
                await page.locator('.mr-fus__rombo').first().click(); await page.waitForTimeout(500);
                await page.screenshot({ path: `${OUT}/${tag}-abierto-menu.png` });
                await page.keyboard.press('Escape');
                // La vista anterior sigue disponible.
                await page.getByText('Equipos y puertos', { exact: true }).click(); await page.waitForTimeout(2500);
                await page.screenshot({ path: `${OUT}/${tag}-equipos.png` });
                console.log(tag, JSON.stringify({ gruesasTrasFusionar: gruesas, trasDeshacer: tras, simuladas: escrituras }));
                if (gruesas !== 2 || tras !== 1) fallas++;
            }
        } catch (e) { fallas++; console.log(tag, 'FALLA', e.message.slice(0, 300)); await page.screenshot({ path: `${OUT}/${tag}-falla.png` }).catch(() => {}); }
        console.log(tag, 'errores de página:', JSON.stringify(errores));
        await ctx.close();
    }
    await browser.close();
    process.exit(fallas ? 1 : 0);
})();
