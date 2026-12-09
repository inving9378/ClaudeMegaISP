// #2334 — caja de empalme «Banderas»: nota por puerto, desconectar cliente con motivo e iluminar la ruta a la OLT.
// Solo DEV y SIN ESCRIBIR: equipos, clientes y uniones se SIMULAN aquí (ningún dato real) y las escrituras (nota y
// baja con motivo) se contestan en el navegador; cualquier otra se aborta.
// Uso: BUNDLE=<app.js de la rama> [COMBOS=1366:dark,1920:light] node deploy/circuito/medicion/caja-empalme-nota-2334.cjs <idCaja>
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
        const tag = `nota2334-${ancho}-${tema}`;
        const ctx = await browser.newContext({ storageState: SESION, viewport: { width: ancho, height: ancho === 1366 ? 768 : 1000 } });
        await ctx.addInitScript((t) => { try { sessionStorage.setItem('layout-mode', t); } catch (e) {} }, tema);
        const page = await ctx.newPage();
        const errores = []; let paso = 'inicio'; const abortadas = []; const escrituras = [];
        const ok = (nombre, cond) => { if (!cond) { fallas++; console.log(tag, 'NO PASA:', nombre); } };
        page.on('pageerror', (e) => errores.push(`[${paso}] ${e.message.slice(0, 160)} ${String(e.stack).split('\n').slice(1, 4).join(' ').slice(0, 300)}`));
        page.on('requestfailed', (r) => console.log(tag, `[${paso}] falló`, r.method(), new URL(r.url()).pathname, r.failure()?.errorText));
        page.on('response', (r) => { if (r.status() >= 400) console.log(tag, `[${paso}] ${r.status()}`, new URL(r.url()).pathname); });
        if (process.env.BUNDLE) await page.route(/\/js\/app\.js(\?|$)/, (rt) => rt.fulfill({ path: process.env.BUNDLE, contentType: 'application/javascript' }));

        let estado = null; const lamparas = [];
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
            const otra = ocho.ports[3], p1 = clientes[0].ports[0];
            conexiones.push({ ...conexiones[0], id: 760001, from_id: otra.id, from: otra, to_id: p1.id, to: p1 });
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
            if (/\/api\/lampara\/cliente\//.test(u)) {
                lamparas.push(ruta);
                return rt.fulfill({ json: { completa: true, tramos: [{ coords: [[19, -99], [19.001, -99.001]] }], puntos: [] } });
            }
            if (rq.method() === 'GET' || /preferencias/.test(u)) return rt.continue();
            const cuerpo = rq.postDataJSON() || {};
            const nota = ruta.match(/devices\/save-port\/(\d+)$/);
            if (nota) {
                escrituras.push({ accion: 'nota', id: Number(nota[1]), cuerpo });
                return rt.fulfill({ json: cuerpo });
            }
            const baja = ruta.match(/service-box\/remove-client\/(\d+)$/);
            if (baja) {
                escrituras.push({ accion: 'baja', id: Number(baja[1]), cuerpo });
                const equipo = estado.devices.find((d) => d.type === 'client' && d.ports.some((p) => p.id === Number(baja[1])));
                estado = { ...estado, devices: estado.devices.filter((d) => d !== equipo), connections: estado.connections.filter((c) => c.to_id !== Number(baja[1])) };
                return rt.fulfill({ json: estado });
            }
            abortadas.push(`${rq.method()} ${ruta}`);
            return rt.abort();
        });

        const spl = page.locator('.mr-spl[data-splitter="990001"]');
        const salida = (n) => spl.locator('.mr-spl__salidas .mr-spl__salida').nth(n - 1);
        const nota = (pid) => page.locator(`.mr-spl__notaPuerto[data-nota="${pid}"] .q-btn`);
        const dialogo = (texto) => page.locator('.q-dialog', { hasText: texto });
        const espera = () => page.waitForTimeout(900);
        const aLaVista = () => spl.evaluate((x) => x.scrollIntoView({ block: 'center' }));
        const foto = (n) => (paso = `tras ${n}`) && page.screenshot({ path: `${OUT}/${tag}-${n}.png` });
        const guardarNota = async (boton, texto, titulo) => {
            await boton.click();
            const d = dialogo(titulo);
            await d.waitFor({ timeout: 5000 });
            await d.locator('textarea').fill(texto);
            return d;
        };

        try {
            await page.goto(`http://192.168.105.11/mapa-red?nodo=caja:${caja}&abrir=configuracion`, { waitUntil: 'domcontentloaded', timeout: 150000 });
            const charola = page.locator('.q-tab', { hasText: 'Charola-1' }).first();
            await charola.waitFor({ state: 'visible', timeout: 150000 });
            await page.evaluate((t) => { document.documentElement.setAttribute('data-layout-mode', t); document.body.setAttribute('data-layout-mode', t); }, tema);
            await charola.click();
            await page.waitForTimeout(1500);
            await page.getByText('Banderas (nueva)', { exact: true }).click({ timeout: 5000 }).catch(() => {});
            await spl.waitFor({ timeout: 60000 });
            await page.waitForTimeout(2500);
            await aLaVista();
            await page.waitForTimeout(500);
            ok('nota en los nueve puertos (IN y salidas)', (await spl.locator('.mr-spl__notaPuerto .q-btn').count()) === 9);
            const medidas = await page.evaluate(() => {
                const t = document.querySelector('.mr-spl[data-splitter="990001"]'), c = t.parentElement.getBoundingClientRect(), r = t.getBoundingClientRect(), m = document.querySelector('.mr-ban');
                const cli = t.querySelector('.mr-cli').getBoundingClientRect();
                const botones = [...t.querySelectorAll('.mr-spl__notaPuerto .q-btn')].map((b) => b.getBoundingClientRect());
                const izq = [...new Set(botones.slice(1).map((b) => Math.round(b.left)))];
                return { sobra: m.scrollWidth - m.clientWidth, fuera: Math.round(Math.max(c.left - r.left, cli.right - c.right)), columnas: izq.length, ancho: Math.round(botones[0].width), alto: Math.round(botones[0].height) };
            });
            console.log(tag, 'medidas', JSON.stringify(medidas));
            ok(`sin desborde ni salirse de la columna ${JSON.stringify(medidas)}`, medidas.sobra <= 1 && medidas.fuera <= 1);
            ok(`notas alineadas de 20 px ${JSON.stringify(medidas)}`, medidas.columnas === 1 && medidas.ancho === 20 && medidas.alto === 20);
            await foto('1-inicio');

            // Nota de un puerto libre (salida 2): crear, ver, editar y eliminar.
            const P2 = 99000102;
            let d = await guardarNota(nota(P2), 'Nota de prueba del puerto', /Adicionar\s+nota/);
            await foto('2-nota-puerto');
            await d.getByRole('button', { name: 'Guardar' }).click();
            await espera();
            ok(`guarda por save-port ${JSON.stringify(escrituras.at(-1))}`, escrituras.at(-1)?.accion === 'nota' && escrituras.at(-1).id === P2 && escrituras.at(-1).cuerpo.note === 'Nota de prueba del puerto');
            ok('icono marcado con nota', (await nota(P2).getAttribute('class')).includes('bg-primary'));
            d = await guardarNota(nota(P2), 'Nota editada', /Editar\s+nota/);
            await d.getByRole('button', { name: 'Guardar' }).click();
            await espera();
            ok('edita', escrituras.at(-1).cuerpo.note === 'Nota editada');
            await nota(P2).click();
            ok('al reabrir muestra lo guardado', (await dialogo(/Editar\s+nota/).locator('textarea').inputValue()) === 'Nota editada');
            await dialogo(/Editar\s+nota/).getByRole('button', { name: 'Eliminar' }).click();
            await espera();
            ok('elimina la nota', escrituras.at(-1).cuerpo.note === null && !(await nota(P2).getAttribute('class')).includes('bg-primary'));

            // Bandera del cliente (salida 1): nota, iluminar ruta y baja con motivo.
            const bandera = salida(1).locator('.mr-cli');
            d = await guardarNota(bandera.locator('.q-btn', { hasText: 'sticky_note_2' }), 'Nota de prueba del cliente', /Adicionar\s+nota/);
            await d.getByRole('button', { name: 'Guardar' }).click();
            await espera();
            ok('nota del cliente en su puerto', escrituras.at(-1).accion === 'nota' && escrituras.at(-1).id === 99100300);

            const n = escrituras.length;
            await bandera.getByRole('button', { name: 'Desconectar cliente con motivo' }).click();
            d = dialogo('Configurar motivo');
            await d.waitFor({ timeout: 5000 });
            await d.getByRole('button', { name: 'Guardar' }).click();
            await espera();
            ok('sin motivo no guarda', escrituras.length === n);
            await d.locator('.q-select').first().click();
            await page.locator('.q-menu .q-item').first().waitFor({ timeout: 10000 });
            const motivos = (await page.locator('.q-menu .q-item').allInnerTexts()).map((t) => t.trim());
            ok(`motivos ${JSON.stringify(motivos)}`, motivos.join() === 'Cancelación,Cambio de domicilio,Inactivo');
            await page.locator('.q-menu .q-item', { hasText: 'Inactivo' }).click();
            await page.waitForTimeout(500);
            await foto('3-motivo');
            await d.getByRole('button', { name: 'Guardar' }).click();
            const si = page.locator('.q-dialog').last();
            await si.getByRole('button', { name: 'No' }).click();
            await espera();
            ok('«No» no da de baja', escrituras.length === n);
            await d.getByRole('button', { name: 'Guardar' }).click();
            await page.locator('.q-dialog').last().getByRole('button', { name: 'Si' }).click();
            await page.locator('.mr-spl__lado--libre').nth(6).waitFor({ timeout: 10000 }).catch(() => {});
            await espera();
            const b = escrituras.at(-1);
            ok(`baja con motivo ${JSON.stringify(b)}`, b.accion === 'baja' && b.id === 99100300 && b.cuerpo.reason === 'Inactivo');
            ok('el puerto queda libre', (await page.locator('.mr-cli').count()) === 1 && (await page.locator('.mr-spl__lado--libre').count()) === 7);
            await aLaVista();
            await foto('4-baja');

            paso = 'ruta';
            // Iluminar la ruta cierra la ventana y deja ver el mapa: va al final, con el otro cliente (salida 3).
            await salida(3).locator('.mr-cli .q-btn', { hasText: 'lightbulb' }).click();
            await page.locator('.mapared-lamparas-leyenda').waitFor({ state: 'visible', timeout: 10000 });
            await page.waitForTimeout(1500);
            ok(`ruta pedida ${JSON.stringify(lamparas)}`, lamparas.join() === '/mapa-red/api/lampara/cliente/991000');
            ok('la caja se cierra y deja ver el mapa', await spl.waitFor({ state: 'hidden', timeout: 5000 }).then(() => true, () => false));
            await foto('5-ruta');
        } catch (e) { fallas++; console.log(tag, 'FALLA', e.message.slice(0, 2000)); await page.screenshot({ path: `${OUT}/${tag}-falla.png` }).catch(() => {}); }
        console.log(tag, 'escrituras simuladas:', escrituras.map((e) => e.accion).join(','), 'errores de página:', JSON.stringify(errores), 'abortadas:', JSON.stringify(abortadas));
        // Conocido y anterior a #2334: el diálogo de motivo pide los estados y el servidor responde 422 (ver bitácora).
        ok('sin errores de página nuevos', !errores.filter((e) => !/^\[tras 2-nota-puerto\] AxiosError/.test(e)).length);
        await ctx.close();
    }
    await browser.close();
    console.log('fallas', fallas);
    process.exit(fallas ? 1 : 0);
})();
