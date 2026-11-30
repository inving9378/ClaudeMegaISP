// #2320 — caja de empalme «Banderas»: el cliente de cada puerto del splitter y los puertos «Libre». Solo DEV y SIN
// ESCRIBIR: splitters, clientes, uniones y potencias se SIMULAN aquí (ningún dato real); toda escritura se aborta.
// Uso: BUNDLE=<app.js de la rama> [COMBOS=1366:dark,1920:light] node deploy/circuito/medicion/caja-empalme-clientes-2320.cjs <idCaja>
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
        const tag = `clientes2320-${ancho}-${tema}`;
        const ctx = await browser.newContext({ storageState: SESION, viewport: { width: ancho, height: ancho === 1366 ? 768 : 1000 } });
        await ctx.addInitScript((t) => { try { sessionStorage.setItem('layout-mode', t); } catch (e) {} }, tema);
        const page = await ctx.newPage();
        const errores = []; const abortadas = []; 
        const ok = (nombre, cond) => { if (!cond) { fallas++; console.log(tag, 'NO PASA:', nombre); } };
        page.on('pageerror', (e) => errores.push(e.message.slice(0, 160)));
        if (process.env.BUNDLE) await page.route(/\/js\/app\.js(\?|$)/, (rt) => rt.fulfill({ path: process.env.BUNDLE, contentType: 'application/javascript' }));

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
            const ocho = splitter(990001, 'Splitter A de prueba', 8, 'right'), cuatro = splitter(990002, 'Splitter B de prueba', 4, 'left'), vacio = splitter(990003, 'Splitter sin clientes', 4, 'right');
            const casos = [
                [ocho, 1, 'Activo', -19.4], [ocho, 2, 'Bloqueado', -25.6], [ocho, 3, 'Inactivo', -28.9], [ocho, 5, 'Cancelado', null], [ocho, 6, 'Activo', -24], [cuatro, 2, 'Activo', -21.1],
            ];
            const clientes = casos.map(([s, n, estado, dbm], k) => {
                const id = 991000 + k, p = puerto(id, 0, 'in', 'Cliente', 'client');
                p.client_id = id;
                p.client = { id, client_id: 100001 + k, client_name_with_fathers_names: k === 0 ? 'Cliente Simulado Con Un Nombre Bastante Largo Para Recortar' : `Cliente Simulado ${k + 1}`, estado, css_state: '', address: '', plan: k === 3 ? null : 'Plan de prueba 100 Mb' };
                p.potencia = { port_id: p.id, client_id: id, tiene_onu: dbm !== null, actual_dbm: dbm, inicial_dbm: dbm === null ? null : -19, diferencia_db: dbm === null ? null : Math.round((dbm + 19) * 100) / 100, en_vivo: false, leida_at: dbm === null ? null : '2026-01-15 10:30:00' };
                return { id, name: `Cliente ${k + 1}`, type: 'client', parent_id: charola.id, layer_id: Number(caja), orientation: 'right', data: {}, position_x: 400, position_y: 40 * k, ports: [p], salida: s.ports[n] };
            });
            let id = 760000;
            const conexiones = clientes.map((c, k) => ({ id: id++, connection_type: 'port-to-port', from_type: PUERTO, from_id: c.salida.id, from_route_id: null, from: c.salida, to_type: PUERTO, to_id: c.ports[0].id, to_route_id: null, to: c.ports[0], visible: true, data: k === 3 ? null : { type: 'fusion', loss_insertion_db: 0.05 * (k + 1) } }));
            clientes.forEach((c) => delete c.salida);
            const cable = [...config.routes].sort((a, b) => a.current_input - b.current_input)[0];
            const fibra = cable.fibers[0], entrada = ocho.ports[0];
            conexiones.push({ id: id++, connection_type: 'fiber-to-port', from_type: fibra.model_type, from_id: fibra.id, from_route_id: cable.route_id, from: fibra, to_type: PUERTO, to_id: entrada.id, to_route_id: null, to: entrada, visible: true, data: { type: 'fusion', loss_insertion_db: 0.04 } });
            const splitters = [ocho, cuatro, vacio].slice(0, 3);
            return { ...config, devices: [...config.devices.filter((d) => d.type === 'charole'), ...splitters, ...clientes], connections: conexiones, conexiones_ligeras: undefined };
        };

        await page.route('**/mapa-red/**', async (rt) => {
            const rq = rt.request(), u = rq.url();
            if (/layers\/configuration\//.test(u)) {
                const r = await rt.fetch({ timeout: 120000 });
                return rt.fulfill({ json: simular(await r.json()) });
            }
            if (/rutas-encendidas\/caja\/\d+\/pasos/.test(u)) return rt.fulfill({ json: { pasos: [] } });
            if (rq.method() === 'GET' || /preferencias/.test(u)) return rt.continue();
            abortadas.push(`${rq.method()} ${new URL(u).pathname}`);
            return rt.abort();
        });

        try {
            await page.goto(`http://192.168.105.11/mapa-red?nodo=caja:${caja}&abrir=configuracion`, { waitUntil: 'domcontentloaded', timeout: 150000 });
            const charola = page.locator('.q-tab', { hasText: 'Charola-1' }).first();
            await charola.waitFor({ state: 'visible', timeout: 150000 });
            await page.evaluate((t) => { document.documentElement.setAttribute('data-layout-mode', t); document.body.setAttribute('data-layout-mode', t); }, tema);
            await charola.click();
            await page.waitForTimeout(1500);
            await page.getByText('Banderas (nueva)', { exact: true }).click();
            await page.locator('.mr-spl[data-splitter="990001"]').waitFor({ timeout: 60000 });
            await page.waitForTimeout(3000);
            ok('seis banderas de cliente', (await page.locator('.mr-cli').count()) === 6);
            ok('diez puertos libres', (await page.locator('.mr-spl__lado--libre').count()) === 10);
            const lineas = await page.locator('[data-parte="cliente"]').evaluateAll((l) => l.map((g) => { const h = g.lastElementChild, e = getComputedStyle(h); return [e.stroke, h.getAttribute('class'), e.animationName, getComputedStyle(g.firstElementChild).stroke]; }));
            ok('seis líneas con hormigas', lineas.length === 6 && lineas.every((l) => /mr-cable__hormigas/.test(l[1]) && l[2] !== 'none'));
            const cuenta = lineas.reduce((a, l) => ((a[l[0]] = (a[l[0]] || 0) + 1), a), {});
            ok(`colores por potencia ${JSON.stringify(cuenta)}`, cuenta['rgb(46, 125, 50)'] === 2 && cuenta['rgb(245, 159, 0)'] === 2 && cuenta['rgb(211, 47, 47)'] === 1 && cuenta['rgb(120, 144, 156)'] === 1);
            ok('contorno claro', lineas.every((l) => l[3] === 'rgb(207, 216, 220)'));
            const franjas = await page.locator('.mr-cli').evaluateAll((l) => l.map((e) => (e.className.match(/mr-cli--(verde|rojo|ambar|gris)/) || [])[1]).sort().join(','));
            ok(`franjas ${franjas}`, franjas === 'ambar,gris,rojo,verde,verde,verde');
            const botones = await page.locator('.mr-cli').evaluateAll((l) => l.map((e) => [...e.querySelectorAll('.q-btn .q-icon')].map((i) => i.textContent.trim()).join(' ')));
            console.log(tag, 'botones de la primera bandera:', botones[0]);
            ok('cinco botones en cada bandera', (await page.locator('.mr-cli').evaluateAll((l) => l.every((e) => e.querySelectorAll('.mr-cli__accion .q-btn').length >= 5))));
            ok('estado y plan', (await page.locator('.mr-cli__detalle', { hasText: 'Bloqueado · Plan de prueba 100 Mb' }).count()) === 1);
            const textos = await page.locator('.mr-cli__potencia').allInnerTexts();
            ok(`potencia con fecha ${JSON.stringify(textos[0])}`, textos.some((t) => t.includes('-19.4') && t.includes('01-15 10:30')));
            const choques = await page.evaluate(() => {
                const cajas = [...document.querySelectorAll('.mr-cli, .mr-spl__lado--libre, .mr-spl, .mr-ban__cable, .mr-ban__bandera, button.mr-lin__rombo, .mr-lin__db')].map((e) => ({ n: String(e.className).split(' ').filter((c) => c.startsWith('mr-')).join('.'), r: e.getBoundingClientRect() })).filter((c) => c.r.width);
                const grande = (c) => !/mr-lin/.test(c.n);
                const out = [];
                cajas.forEach((a, i) => cajas.slice(i + 1).forEach((b) => {
                    if (!grande(a) && !grande(b)) return;
                    const x = Math.min(a.r.right, b.r.right) - Math.max(a.r.left, b.r.left), y = Math.min(a.r.bottom, b.r.bottom) - Math.max(a.r.top, b.r.top);
                    if (x > 1 && y > 1 && !(/mr-ban__(cable|bandera)/.test(a.n) && /mr-ban__(cable|bandera)/.test(b.n))) out.push(`${a.n} x ${b.n} ${Math.round(x)}x${Math.round(y)}`);
                }));
                return out;
            });
            ok(`sin encimados ${JSON.stringify(choques.slice(0, 8))}`, !choques.length);
            const medidas = await page.evaluate(() => { const r = document.querySelector('.mr-ban'), m = document.querySelector('.mr-ban__columnas'); return { sobra: r.scrollWidth - r.clientWidth, fuera: [...document.querySelectorAll('.mr-cli')].filter((e) => { const b = e.getBoundingClientRect(), c = m.getBoundingClientRect(); return b.left < c.left - 1 || b.right > c.right + 1 || b.bottom > c.bottom + 1; }).length, alto: Math.round(m.getBoundingClientRect().height) }; });
            ok(`sin desborde y todo dentro del lienzo ${JSON.stringify(medidas)}`, medidas.sobra <= 1 && !medidas.fuera);
            await page.locator('.mr-spl[data-splitter="990001"]').evaluate((x) => x.scrollIntoView({ block: 'start' }));
            await page.waitForTimeout(600);
            await page.screenshot({ path: `${OUT}/${tag}-arriba.png` });
            await page.locator('.mr-spl[data-splitter="990002"]').evaluate((x) => x.scrollIntoView({ block: 'center' }));
            await page.waitForTimeout(600);
            await page.screenshot({ path: `${OUT}/${tag}-izquierda.png` });
            await page.emulateMedia({ reducedMotion: 'reduce' });
            await page.waitForTimeout(500);
            const quietas = await page.locator('[data-parte="cliente"] .mr-cable__hormigas').evaluateAll((l) => l.every((h) => getComputedStyle(h).animationName === 'none'));
            ok('reduced motion: hormigas quietas', quietas);
        } catch (e) { fallas++; console.log(tag, 'FALLA', e.message.slice(0, 2000)); await page.screenshot({ path: `${OUT}/${tag}-falla.png` }).catch(() => {}); }
        console.log(tag, 'errores de página:', JSON.stringify(errores), 'escrituras abortadas:', JSON.stringify(abortadas));
        ok('sin errores de página', !errores.length);
        await ctx.close();
    }
    await browser.close();
    console.log('fallas', fallas);
    process.exit(fallas ? 1 : 0);
})();
