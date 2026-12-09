// #2333 — caja de empalme «Banderas»: agregar, editar, invertir (con Deshacer) y eliminar un splitter desde la vista.
// Solo DEV y SIN ESCRIBIR: equipos, clientes y uniones se SIMULAN aquí (ningún dato real) y las escrituras de
// equipos se contestan en el navegador; cualquier otra se aborta.
// Uso: BUNDLE=<app.js de la rama> [COMBOS=1366:dark,1920:light] node deploy/circuito/medicion/caja-empalme-admin-splitter-2333.cjs <idCaja>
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
        const tag = `admin2333-${ancho}-${tema}`;
        const ctx = await browser.newContext({ storageState: SESION, viewport: { width: ancho, height: ancho === 1366 ? 768 : 1000 } });
        await ctx.addInitScript((t) => { try { sessionStorage.setItem('layout-mode', t); } catch (e) {} }, tema);
        const page = await ctx.newPage();
        const errores = []; const abortadas = []; const escrituras = [];
        const ok = (nombre, cond) => { if (!cond) { fallas++; console.log(tag, 'NO PASA:', nombre); } };
        page.on('pageerror', (e) => errores.push(e.message.slice(0, 160)));
        if (process.env.BUNDLE) await page.route(/\/js\/app\.js(\?|$)/, (rt) => rt.fulfill({ path: process.env.BUNDLE, contentType: 'application/javascript' }));

        let estado = null;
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
        await page.route('**/mapa-red/**', async (rt) => {
            const rq = rt.request(), u = rq.url(), ruta = new URL(u).pathname;
            if (/layers\/configuration\//.test(u)) {
                const r = await rt.fetch({ timeout: 120000 });
                estado = simular(await r.json());
                return rt.fulfill({ json: estado });
            }
            if (/rutas-encendidas\/caja\/\d+\/pasos/.test(u)) return rt.fulfill({ json: { pasos: [] } });
            if (rq.method() === 'GET' || /preferencias/.test(u)) return rt.continue();
            const cuerpo = rq.method() === 'DELETE' ? {} : rq.postDataJSON() || {};
            const uno = ruta.match(/^\/mapa-red\/api\/devices(?:\/(\d+))?$/);
            if (uno) {
                const id = uno[1] ? Number(uno[1]) : null;
                escrituras.push({ metodo: rq.method(), id, cuerpo });
                if (rq.method() === 'POST' && !id) {
                    const nuevo = 990002, n = cuerpo.data.ports;
                    const ports = ['IN', ...Array.from({ length: n }, (_, i) => String(i + 1).padStart(2, '0'))].map((name, i) => {
                        const pid = nuevo * 100 + i, type = i ? 'out' : 'in';
                        return { id: pid, name, type, device_id: nuevo, model_type: PUERTO, element_id: `splitter-port-${type}-${pid}`, device_type: 'splitter', selected: false, color_cola: null };
                    });
                    const d = { ...cuerpo, id: nuevo, ports };
                    estado = { ...estado, devices: [...estado.devices, d] };
                    return rt.fulfill({ json: d });
                }
                if (rq.method() === 'PUT') {
                    const { ports, colores_cola, tipo_conector, ...cambios } = cuerpo;
                    estado = { ...estado, devices: estado.devices.map((d) => (d.id === id ? { ...d, ...cambios, ports: d.ports } : d)) };
                    return rt.fulfill({ json: estado });
                }
                if (rq.method() === 'DELETE') {
                    const puertos = estado.devices.find((d) => d.id === id).ports.map((p) => p.id);
                    estado = { ...estado, devices: estado.devices.filter((d) => d.id !== id), connections: estado.connections.filter((c) => !puertos.includes(c.from_id) && !puertos.includes(c.to_id)) };
                    return rt.fulfill({ json: estado });
                }
            }
            abortadas.push(`${rq.method()} ${ruta}`);
            return rt.abort();
        });

        const tarjeta = (id) => page.locator(`.mr-spl[data-splitter="${id}"]`);
        const aviso = page.locator('.mr-acc__aviso:visible');
        const dice = async (texto) => { await aviso.filter({ hasText: texto }).waitFor({ timeout: 10000 }).catch(() => {}); return (await aviso.filter({ hasText: texto }).count()) > 0; };
        const espera = () => page.waitForTimeout(900);
        const aLaVista = (id = 990001) => tarjeta(id).evaluate((x) => x.scrollIntoView({ block: 'center' }));
        const foto = (n) => page.screenshot({ path: `${OUT}/${tag}-${n}.png` });
        const lado = () => tarjeta(990001).getAttribute('class');
        const elegir = async (texto) => {
            await aLaVista();
            await tarjeta(990001).locator('.mr-spl__menu').click();
            await page.locator('.q-menu .q-item', { hasText: texto }).click({ timeout: 15000 });
        };
        const formulario = page.locator('.q-dialog .q-card', { hasText: /(Editar|Adicionar)\s+splitter/ }).last();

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
            await foto('1-inicio');

            // Agregar: el icono de bifurcación de la barra de la caja.
            await page.locator('.q-dialog button:has(svg.icono-splitter)').first().click({ timeout: 10000 });
            await formulario.waitFor({ timeout: 10000 });
            await formulario.getByRole('textbox').first().fill('Splitter B de prueba');
            await formulario.locator('label.q-select').first().click();
            await page.locator('.q-menu .q-item', { hasText: /^4$/ }).click();
            await page.waitForTimeout(500);
            await foto('2-agregar');
            await formulario.getByRole('button', { name: 'Guardar' }).click();
            await tarjeta(990002).waitFor({ timeout: 10000 });
            ok(`agregar guarda ${JSON.stringify(escrituras.at(-1))}`, escrituras.length === 1 && escrituras[0].metodo === 'POST' && escrituras[0].cuerpo.data.ports === 4 && escrituras[0].cuerpo.type === 'splitter');
            await espera();

            await aLaVista();
            await tarjeta(990001).locator('.mr-spl__menu').click();
            await page.locator('.q-menu .q-item').first().waitFor({ timeout: 5000 });
            const opciones = (await page.locator('.q-menu .q-item').allInnerTexts()).map((t) => t.split('\n').pop().trim()).join('|');
            ok(`menú ${opciones}`, opciones === 'Editar splitter|Invertir|Eliminar');
            ok('abrir el menú no mueve ni guarda', escrituras.length === 1);
            await page.waitForTimeout(400);
            await foto('3-menu');
            await page.keyboard.press('Escape');
            await espera();

            // Editar: cancelar no cambia ni guarda.
            await elegir('Editar splitter');
            await formulario.waitFor({ timeout: 10000 });
            ok('el formulario trae el nombre actual', (await formulario.getByRole('textbox').first().inputValue()) === 'Splitter A de prueba');
            await formulario.getByRole('textbox').first().fill('No debe quedar');
            await formulario.getByRole('button', { name: 'Cancelar' }).click();
            await espera();
            ok('cancelar no guarda', escrituras.length === 1 && (await tarjeta(990001).locator('.mr-spl__nombre').innerText()).includes('Splitter A'));
            await elegir('Editar splitter');
            await formulario.waitFor({ timeout: 10000 });
            ok('tras cancelar vuelve el nombre', (await formulario.getByRole('textbox').first().inputValue()) === 'Splitter A de prueba');
            await formulario.getByRole('textbox').first().fill('Splitter A editado');
            await formulario.getByRole('button', { name: 'Pintado' }).click();
            await page.waitForTimeout(500);
            await foto('4-editar');
            await formulario.getByRole('button', { name: 'Guardar' }).click();
            await espera();
            const ed = escrituras.at(-1);
            ok(`editar guarda ${JSON.stringify([ed.metodo, ed.id, ed.cuerpo.name, ed.cuerpo.color_splitter])}`, escrituras.length === 2 && ed.metodo === 'PUT' && ed.id === 990001 && ed.cuerpo.name === 'Splitter A editado' && ed.cuerpo.color_splitter === 'pintado' && ed.cuerpo.data.ports === 8);
            ok('nombre nuevo en la cabecera', (await tarjeta(990001).locator('.mr-spl__nombre').innerText()).includes('editado'));

            // Invertir y Deshacer.
            const antes = await lado();
            await elegir('Invertir');
            ok('mensaje invertido', await dice('Splitter invertido'));
            await espera();
            ok(`invertir guarda ${JSON.stringify(escrituras.at(-1))}`, escrituras.length === 3 && JSON.stringify(escrituras.at(-1).cuerpo) === '{"id":990001,"orientation":"left"}');
            ok(`cambió de lado ${antes} → ${await lado()}`, (await lado()) !== antes);
            await aLaVista();
            await foto('5-invertido');
            await aviso.getByText('Deshacer').click();
            ok('mensaje deshecho', await dice('Splitter como estaba'));
            await espera();
            ok(`deshacer regresa ${JSON.stringify(escrituras.at(-1))}`, escrituras.length === 4 && escrituras.at(-1).cuerpo.orientation === 'right' && (await lado()) === antes);

            // Eliminar: confirmación con la cuenta de clientes; «No» no toca nada.
            const dialogo = page.locator('.q-dialog', { hasText: '¿Eliminar el splitter' }).last();
            await elegir('Eliminar');
            await dialogo.waitFor({ timeout: 5000 });
            await page.waitForTimeout(500);
            const texto = await dialogo.innerText();
            ok(`confirmación ${texto}`, texto.includes('1 cliente ligado, que vuelve a la bandeja') && texto.includes('No se puede deshacer'));
            await foto('6-confirmar');
            await dialogo.getByRole('button', { name: 'No' }).click();
            await espera();
            ok('«No» no elimina', escrituras.length === 4 && (await tarjeta(990001).count()) === 1);
            await elegir('Eliminar');
            await dialogo.waitFor({ timeout: 5000 });
            await dialogo.getByRole('button', { name: 'Si' }).click();
            ok('mensaje eliminado', await dice('Splitter eliminado'));
            await espera();
            ok('eliminar llama una vez', escrituras.length === 5 && escrituras.at(-1).metodo === 'DELETE' && escrituras.at(-1).id === 990001);
            ok('desaparece y queda el nuevo', (await tarjeta(990001).count()) === 0 && (await tarjeta(990002).count()) === 1);
            const arrastrables = await page.locator('[data-drop-cliente]').evaluateAll((l) => l.map((e) => e.getAttribute('draggable')).join(','));
            ok(`el cliente vuelve a la bandeja ${arrastrables}`, arrastrables === 'true,true,true,true');
            await aLaVista(990002);
            await foto('7-eliminado');
        } catch (e) { fallas++; console.log(tag, 'FALLA', e.message.slice(0, 2000)); await page.screenshot({ path: `${OUT}/${tag}-falla.png` }).catch(() => {}); }
        console.log(tag, 'escrituras simuladas:', escrituras.map((e) => e.metodo).join(','), 'errores de página:', JSON.stringify(errores), 'abortadas:', JSON.stringify(abortadas));
        ok('sin errores de página', !errores.length);
        await ctx.close();
    }
    await browser.close();
    console.log('fallas', fallas);
    process.exit(fallas ? 1 : 0);
})();
