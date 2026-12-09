// #2350 (une #2324 y #2337) — el flujo de #2324 (ligar por arrastre o lista, desconectar y Deshacer) más lo de #2337:
// choque 409 con aviso del servidor y pantalla puesta al día, 500 con el texto propio de la pantalla (sin el error
// interno) y Deshacer que el servidor rechaza. Solo DEV y SIN ESCRIBIR: equipos, clientes y uniones se SIMULAN aquí
// (ningún dato real) y las escrituras de conexiones se contestan en el navegador con la forma real de las respuestas
// de #2337 (ConflictoClientePuerto::render y ConnectionsController::restaurarVarias); cualquier otra se aborta.
// Uso: BUNDLE=<app.js de la rama> [COMBOS=1366:dark,1920:light] node deploy/circuito/medicion/caja-empalme-ligar-2350.cjs <idCaja>
const { chromium } = require('/var/www/megaisp/node_modules/playwright');
const SESION = '/home/meganet/circuito/sesion-80/prueba_admin.json';
const OUT = '/home/meganet/circuito/capturas-caja-empalme';
const [caja] = process.argv.slice(2);
if (!caja) { console.error('Falta el id de la caja'); process.exit(2); }
const PUERTO = 'App\\Modules\\Addons\\MapaRed\\Models\\MapaRedDevicePort';
const AZUL = 'rgb(30, 136, 229)';

(async () => {
    require('fs').mkdirSync(OUT, { recursive: true });
    const browser = await chromium.launch();
    let fallas = 0;
    const COMBOS = (process.env.COMBOS || '1366:dark,1920:light,1366:light,1920:dark').split(',').map((c) => c.split(':'));
    for (const [w, tema] of COMBOS) {
        const ancho = Number(w);
        const tag = `ligar2350-${ancho}-${tema}`;
        const ctx = await browser.newContext({ storageState: SESION, viewport: { width: ancho, height: ancho === 1366 ? 768 : 1000 } });
        await ctx.addInitScript((t) => { try { sessionStorage.setItem('layout-mode', t); } catch (e) {} }, tema);
        const page = await ctx.newPage();
        const errores = []; const abortadas = []; const escrituras = [];
        const ok = (nombre, cond) => { if (!cond) { fallas++; console.log(tag, 'NO PASA:', nombre); } };
        page.on('pageerror', (e) => errores.push(e.message.slice(0, 160)));
        if (process.env.BUNDLE) await page.route(/\/js\/app\.js(\?|$)/, (rt) => rt.fulfill({ path: process.env.BUNDLE, contentType: 'application/javascript' }));

        // fallarCon: { status, json } con que el servidor contesta el siguiente guardado. rechazarRestaurar: el siguiente
        // «restaurar-varias» choca con la regla (como #2337 cuando nada se pudo restaurar: 409 con rechazadas y cambio).
        let estado = null; let siguiente = 760100; let fallarCon = null; let rechazarRestaurar = null; const quitadas = new Map();
        const simular = (config) => {
            const charola = config.devices.find((d) => d.type === 'charole');
            const puerto = (devId, i, type, name, tipo) => {
                const pid = devId * 100 + i;
                return { id: pid, name, type, device_id: devId, model_type: PUERTO, element_id: `${tipo}-port-${type}-${pid}`, device_type: tipo, selected: false, color_cola: null };
            };
            const splitter = (id, name, n, orientation) => ({
                id, name, type: 'splitter', parent_id: charola.id, layer_id: Number(caja), orientation, data: { ports: n }, color_splitter: 'blanco', banderas_dx: null, banderas_dy: null, position_x: 20, position_y: 20,
                ports: ['IN', ...Array.from({ length: n }, (_, i) => String(i + 1).padStart(2, '0'))].map((nm, i) => puerto(id, i, i ? 'out' : 'in', nm, 'splitter')),
            });
            const ocho = splitter(990001, 'Splitter A de prueba', 8, 'right');
            const clientes = [0, 1, 2, 3].map((k) => {
                const id = 991000 + k, p = puerto(id, 0, 'in', 'Cliente', 'client');
                p.client_id = id;
                p.client = { id, client_id: 100001 + k, client_name_with_fathers_names: `Cliente Simulado ${k + 1}`, estado: 'Activo', css_state: 'bg-green', address: 'Calle de prueba', plan: 'Plan de prueba 100 Mb' };
                p.potencia = { port_id: p.id, client_id: id, tiene_onu: true, actual_dbm: -20 - k, inicial_dbm: -19, diferencia_db: -1 - k, en_vivo: false, leida_at: '2026-01-15 10:30:00' };
                return { id, name: `Cliente ${k + 1}`, type: 'client', parent_id: charola.id, layer_id: Number(caja), orientation: 'right', data: {}, position_x: 400, position_y: 40 * k, ports: [p] };
            });
            const drop = { id: 992000, name: 'Drop', type: 'drop', parent_id: null, layer_id: Number(caja), data: {}, ports: clientes.map((c, k) => ({ id: 99200000 + k, name: String(k + 1), type: 'out', model_type: PUERTO, element_id: `drop-port-out-${99200000 + k}`, device_type: 'drop', client_id: c.ports[0].client_id, client: c.ports[0].client, data: null })) };
            // El cliente 4 ya está en el puerto 1: es el puerto ocupado.
            const salida = ocho.ports[1], p4 = clientes[3].ports[0];
            const conexiones = [{ id: 760000, connection_type: 'port-to-port', from_type: PUERTO, from_id: salida.id, from_route_id: null, from: salida, to_type: PUERTO, to_id: p4.id, to_route_id: null, to: p4, visible: true, data: null }];
            return { ...config, devices: [...config.devices.filter((d) => d.type === 'charole'), ocho, ...clientes, drop], connections: conexiones, conexiones_ligeras: undefined };
        };
        const delta = (connections) => ({ delta: true, connections, removed: [], cuts: [], ports: [] });

        await page.route('**/mapa-red/**', async (rt) => {
            const rq = rt.request(), u = rq.url(), ruta = new URL(u).pathname;
            if (/layers\/configuration\//.test(u)) {
                const r = await rt.fetch({ timeout: 120000 });
                estado = simular(await r.json());
                return rt.fulfill({ json: estado });
            }
            if (/rutas-encendidas\/caja\/\d+\/pasos/.test(u)) return rt.fulfill({ json: { pasos: [] } });
            if (rq.method() === 'GET' || /preferencias/.test(u)) return rt.continue();
            const cuerpo = rq.postDataJSON() || {};
            if (rq.method() === 'POST' && ruta === '/mapa-red/api/connections') {
                escrituras.push({ accion: 'crear', cuerpo });
                if (fallarCon) { const f = typeof fallarCon === 'function' ? fallarCon() : fallarCon; fallarCon = null; return rt.fulfill(f); }
                const puertos = estado.devices.flatMap((d) => d.ports || []);
                const c = { ...cuerpo, id: siguiente++, visible: true, data: cuerpo.data ?? null, from: puertos.find((p) => p.id === cuerpo.from_id), to: puertos.find((p) => p.id === cuerpo.to_id) };
                estado = { ...estado, connections: [...estado.connections, c] };
                return rt.fulfill({ json: delta([c]) });
            }
            const varias = ruta.match(/connections\/(quitar|restaurar)-varias$/);
            if (varias) {
                escrituras.push({ accion: varias[1], ids: cuerpo.ids });
                if (varias[1] === 'restaurar' && rechazarRestaurar) {
                    const message = rechazarRestaurar; rechazarRestaurar = null;
                    const rechazadas = cuerpo.ids.map((id) => ({ id, error_code: 'puerto_ocupado', message, puerto_id: null, cliente_id: null, conflicto_con: null }));
                    return rt.fulfill({ status: 409, json: { message, rechazadas, cambio: estado } });
                }
                if (varias[1] === 'quitar') {
                    estado.connections.filter((c) => cuerpo.ids.includes(c.id)).forEach((c) => quitadas.set(c.id, c));
                    estado = { ...estado, connections: estado.connections.filter((c) => !cuerpo.ids.includes(c.id)) };
                } else estado = { ...estado, connections: [...estado.connections, ...cuerpo.ids.map((i) => quitadas.get(i)).filter(Boolean)] };
                return rt.fulfill({ json: estado });
            }
            abortadas.push(`${rq.method()} ${ruta}`);
            return rt.abort();
        });

        const salida = (n) => page.locator('.mr-spl[data-splitter="990001"] .mr-spl__salidas .mr-spl__salida').nth(n - 1);
        const libre = (n) => salida(n).locator('.mr-spl__lado--libre');
        const tira = (k) => page.locator(`[data-drop-cliente="${991000 + k}"]`);
        const aviso = page.locator('.mr-acc__aviso:visible');
        const cuenta = async () => [await page.locator('.mr-cli').count(), await page.locator('.mr-spl__lado--libre').count()].join('/');
        const dice = async (texto) => { await aviso.filter({ hasText: texto }).waitFor({ timeout: 10000 }).catch(() => {}); return (await aviso.filter({ hasText: texto }).count()) > 0; };
        const espera = () => page.waitForTimeout(900);
        // Arrastre real con el ratón; `enMedio` mira la pantalla antes de soltar.
        const arrastrar = async (k, destino, enMedio = null) => {
            await destino.scrollIntoViewIfNeeded();
            const a = await tira(k).locator('div.col.text-center').boundingBox(), b = await destino.boundingBox();
            await page.mouse.move(a.x + a.width / 2, a.y + a.height / 2);
            await page.mouse.down();
            await page.mouse.move(a.x + a.width / 2, a.y - 30, { steps: 5 });
            await page.mouse.move(b.x + b.width / 2, b.y + b.height / 2, { steps: 15 });
            await page.mouse.move(b.x + b.width / 2 + 2, b.y + b.height / 2, { steps: 2 });
            await page.waitForTimeout(400);
            if (enMedio) await enMedio();
            await page.mouse.up();
            await espera();
        };
        const aLaVista = () => page.locator('.mr-spl[data-splitter="990001"]').evaluate((x) => x.scrollIntoView({ block: 'start' }));

        try {
            await page.goto(`http://192.168.105.11/mapa-red?nodo=caja:${caja}&abrir=configuracion`, { waitUntil: 'domcontentloaded', timeout: 150000 });
            const charola = page.locator('.q-tab', { hasText: 'Charola-1' }).first();
            await charola.waitFor({ state: 'visible', timeout: 150000 });
            await page.evaluate((t) => { document.documentElement.setAttribute('data-layout-mode', t); document.body.setAttribute('data-layout-mode', t); }, tema);
            await charola.click();
            await page.waitForTimeout(1500);
            await page.getByText('Banderas (nueva)', { exact: true }).click({ timeout: 5000 }).catch(() => {});
            await page.locator('.mr-spl[data-splitter="990001"]').waitFor({ timeout: 60000 });
            await page.waitForTimeout(2500);
            await aLaVista();
            await page.waitForTimeout(500);
            ok(`inicio ${await cuenta()}`, (await cuenta()) === '1/7');
            const arrastrables = await page.locator('[data-drop-cliente]').evaluateAll((l) => l.map((e) => e.getAttribute('draggable')).join(','));
            ok(`arrastrables ${arrastrables}`, arrastrables === 'true,true,true,false');
            await page.screenshot({ path: `${OUT}/${tag}-1-inicio.png` });

            await arrastrar(0, libre(2), async () => {
                ok('siete puertos resaltados', (await page.locator('.mr-spl__salida--destino').count()) === 7);
                const estilo = await libre(3).evaluate((e) => [getComputedStyle(e).borderTopColor, getComputedStyle(e).borderTopWidth].join(' '));
                ok(`borde azul cielo ${estilo}`, estilo === `${AZUL} 2px`);
                const encima = await libre(2).evaluate((e) => [getComputedStyle(e).backgroundColor, getComputedStyle(e).color].join(' '));
                ok(`puerto bajo el cursor ${encima}`, encima === `${AZUL} rgb(255, 255, 255)`);
                ok('el ocupado no se resalta', !(await salida(1).getAttribute('class')).includes('destino'));
                await page.screenshot({ path: `${OUT}/${tag}-2-arrastrando.png` });
            });
            const creada = escrituras.at(-1);
            ok(`un solo guardado al soltar ${escrituras.length}`, escrituras.length === 1 && creada.accion === 'crear');
            ok(`mismos datos que «Equipos y puertos» ${JSON.stringify(creada?.cuerpo)}`, creada?.cuerpo.from_id === 99000102 && creada.cuerpo.to_id === 99100000 && creada.cuerpo.connection_type === 'port-to-port' && !creada.cuerpo.data);
            ok('mensaje ligado', await dice('Cliente ligado al puerto 2'));
            ok(`ligado ${await cuenta()}`, (await cuenta()) === '2/6');
            ok('el ligado ya no se arrastra', (await tira(0).getAttribute('draggable')) === 'false');
            ok('sin resalte tras soltar', (await page.locator('.mr-spl__salida--destino').count()) === 0);
            await aLaVista();
            await page.screenshot({ path: `${OUT}/${tag}-3-ligado.png` });

            await aviso.getByText('Deshacer').click();
            await espera();
            ok(`deshacer quita ${JSON.stringify(escrituras.at(-1))}`, escrituras.at(-1).accion === 'quitar' && escrituras.at(-1).ids.join() === '760100');
            ok(`tras deshacer ${await cuenta()}`, (await cuenta()) === '1/7' && (await tira(0).getAttribute('draggable')) === 'true');

            let n = escrituras.length;
            await arrastrar(1, page.locator('.mr-spl[data-splitter="990001"] .mr-spl__cab'));
            ok('soltar fuera no guarda', escrituras.length === n && (await cuenta()) === '1/7');
            await arrastrar(1, salida(1).locator('button.mr-spl__puerto, > button').last());
            ok('puerto ocupado no acepta', escrituras.length === n && (await cuenta()) === '1/7');

            await libre(4).click();
            const menu = page.locator('.mr-spl__clientes');
            await menu.waitFor({ timeout: 5000 });
            const opciones = (await menu.locator('.q-item[data-cliente]').allInnerTexts()).map((t) => t.trim());
            ok(`lista sin ligar ${JSON.stringify(opciones)}`, opciones.length === 3 && opciones[0] === '100001 - Cliente Simulado 1');
            await page.screenshot({ path: `${OUT}/${tag}-4-lista.png` });
            await menu.locator('.q-item[data-cliente="991002"]').click();
            await espera();
            ok('elegir de la lista liga', (await dice('Cliente ligado al puerto 4')) && (await cuenta()) === '2/6' && escrituras.at(-1).cuerpo.to_id === 99100200);

            // 422 (validación): el texto del servidor tal cual, como en #2324.
            fallarCon = { status: 422, json: { message: 'Mensaje de prueba del servidor' } };
            await libre(5).click();
            await menu.locator('.q-item[data-cliente="991001"]').click();
            await espera();
            ok('422: error del servidor tal cual', await dice('Mensaje de prueba del servidor'));
            ok(`422: dibujo intacto ${await cuenta()}`, (await cuenta()) === '2/6');

            // 409 (#2337): otro usuario ya ligó al Cliente 2 en el puerto 6. Aviso del servidor y la pantalla se pone al día
            // con el `cambio` (la conexión que ocupa el lugar), sin recargar.
            fallarCon = () => {
                const puertos = estado.devices.flatMap((d) => d.ports || []);
                const de = puertos.find((p) => p.id === 99000106), a = puertos.find((p) => p.id === 99100100);
                const c = { id: siguiente++, connection_type: 'port-to-port', from_type: PUERTO, from_id: de.id, from_route_id: null, from: de, to_type: PUERTO, to_id: a.id, to_route_id: null, to: a, visible: true, data: null };
                estado = { ...estado, connections: [...estado.connections, c] };
                return { status: 409, json: { error_code: 'cliente_ocupado', message: 'El cliente ya está en el puerto 6.', puerto_id: de.id, cliente_id: a.id, conflicto_con: c.id, cambio: delta([c]) } };
            };
            await libre(5).click();
            await menu.locator('.q-item[data-cliente="991001"]').click();
            await espera();
            ok('409: aviso del servidor', await dice('El cliente ya está en el puerto 6.'));
            ok(`409: la pantalla se pone al día ${await cuenta()}`, (await cuenta()) === '3/5' && (await tira(1).getAttribute('draggable')) === 'false');
            await aLaVista();
            await page.screenshot({ path: `${OUT}/${tag}-4b-choque-409.png` });

            // 500: la pantalla pone su propio texto; el error interno no se enseña.
            fallarCon = { status: 500, json: { message: 'SQLSTATE[HY000] error interno de prueba' } };
            await libre(5).click();
            await menu.locator('.q-item[data-cliente="991000"]').click();
            await espera();
            ok('500: texto propio de la pantalla', await dice('No se pudo ligar el cliente. No se cambió nada.'));
            ok('500: sin el error interno', (await aviso.filter({ hasText: 'SQLSTATE' }).count()) === 0);
            ok(`500: dibujo intacto ${await cuenta()}`, (await cuenta()) === '3/5');

            const desconectar = salida(4).getByRole('button', { name: 'Desconectar del puerto' });
            n = escrituras.length;
            await desconectar.click();
            const dialogo = page.locator('.q-dialog', { hasText: '¿Desconectar el cliente del puerto 4?' });
            await dialogo.waitFor({ timeout: 5000 });
            await page.waitForTimeout(500);
            await page.screenshot({ path: `${OUT}/${tag}-5-confirmar.png` });
            await dialogo.getByRole('button', { name: 'No' }).click();
            await espera();
            ok('«No» no desconecta', escrituras.length === n && (await cuenta()) === '3/5');
            await desconectar.click();
            await dialogo.getByRole('button', { name: 'Si' }).click();
            await espera();
            ok('mensaje desconectado', await dice('Cliente desconectado del puerto 4'));
            ok(`desconectado ${await cuenta()}`, (await cuenta()) === '2/6' && escrituras.at(-1).accion === 'quitar' && (await tira(2).getAttribute('draggable')) === 'true');
            await page.screenshot({ path: `${OUT}/${tag}-6-desconectado.png` });
            await aviso.getByText('Deshacer').click();
            await espera();
            ok(`deshacer restaura ${await cuenta()}`, escrituras.at(-1).accion === 'restaurar' && (await cuenta()) === '3/5');
            await aLaVista();
            await page.screenshot({ path: `${OUT}/${tag}-7-restaurado.png` });

            // Deshacer que choca (#2337): mientras estaba quitada, otro ocupó el puerto 4; el servidor no la restaura y lo dice.
            await desconectar.click();
            await dialogo.getByRole('button', { name: 'Si' }).click();
            await espera();
            ok(`desconectado otra vez ${await cuenta()}`, (await cuenta()) === '2/6');
            rechazarRestaurar = 'El puerto 4 ya tiene un cliente.';
            await aviso.getByText('Deshacer').click();
            await espera();
            ok('deshacer rechazado: aviso del servidor', escrituras.at(-1).accion === 'restaurar' && (await dice('El puerto 4 ya tiene un cliente.')));
            ok(`deshacer rechazado: no restaura ${await cuenta()}`, (await cuenta()) === '2/6');
            await aLaVista();
            await page.screenshot({ path: `${OUT}/${tag}-8-deshacer-rechazado.png` });
        } catch (e) { fallas++; console.log(tag, 'FALLA', e.message.slice(0, 2000)); await page.screenshot({ path: `${OUT}/${tag}-falla.png` }).catch(() => {}); }
        console.log(tag, 'escrituras simuladas:', escrituras.map((e) => e.accion).join(','), 'errores de página:', JSON.stringify(errores), 'abortadas:', JSON.stringify(abortadas));
        ok('sin errores de página', !errores.length);
        await ctx.close();
    }
    await browser.close();
    console.log('fallas', fallas);
    process.exit(fallas ? 1 : 0);
})();
