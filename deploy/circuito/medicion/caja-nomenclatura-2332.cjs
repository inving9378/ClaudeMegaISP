// #2332 — sección «Nomenclatura de puertos» de la ficha de la caja de clientes. Solo DEV y SIN ESCRIBIR: la lectura y
// el guardado de la nomenclatura se SIMULAN aquí (ningún dato real) y cualquier otra escritura se aborta. Las capturas
// son solo de la tarjeta, no del resto de la ficha.
// Uso: BUNDLE=<app.js de la rama> [BASE=http://192.168.105.11] node deploy/circuito/medicion/caja-nomenclatura-2332.cjs <idCajaServicio>
const fs = require('fs');
const path = require('path');
const { chromium } = require('/var/www/megaisp/node_modules/playwright');
const SESION = '/home/meganet/circuito/sesion-80/prueba_admin.json';
const OUT = '/home/meganet/circuito/capturas/2332';
const COMBOS = (process.env.COMBOS || '1366:light,1920:dark').split(',').map((c) => c.split(':'));
const BASE = process.env.BASE || 'http://192.168.105.11';
const [caja] = process.argv.slice(2);
if (!caja) { console.error('Falta el id de la caja'); process.exit(2); }

(async () => {
    fs.mkdirSync(OUT, { recursive: true });
    const browser = await chromium.launch();
    let fallas = 0;
    const ok = (t, c) => { console.log(c ? 'OK   ' : 'FALLA', t); if (!c) fallas++; };
    for (const [w, tema] of COMBOS) {
        const tag = `nom2332-${w}-${tema}`;
        const ctx = await browser.newContext({ storageState: SESION, viewport: { width: Number(w), height: w === '1366' ? 768 : 1000 } });
        await ctx.addInitScript((t) => { try { sessionStorage.setItem('layout-mode', t); } catch (e) {} }, tema);
        const page = await ctx.newPage();
        const errores = []; const guardados = [];
        page.on('pageerror', (e) => errores.push(e.message));
        let estado = { guardado: { distrito: null, zona: null, caja: null }, propuesta: { distrito: 7, zona: 31, caja: 3 }, codigo: null,
            puertos: { total: 0, ocupados: 0 }, salidas: 8, avisos: [] };
        await page.route('**/*', (rt) => {
            const rq = rt.request(), u = rq.url(), ruta = new URL(u).pathname;
            // BUNDLE = app.js de la rama; sus fragmentos (N.js) se toman de la misma carpeta.
            const js = /\/js\/(app\.js|\d+\.js)$/.exec(ruta);
            const local = process.env.BUNDLE && js && path.join(path.dirname(process.env.BUNDLE), js[1]);
            if (local && fs.existsSync(local)) return rt.fulfill({ path: local, contentType: 'application/javascript' });
            if (/\/cajas\/\d+\/nomenclatura$/.test(ruta)) {
                if (rq.method() === 'GET') return rt.fulfill({ json: estado });
                const cuerpo = rq.postDataJSON();
                guardados.push(cuerpo);
                estado = { ...estado, guardado: cuerpo, codigo: 'D7Z31C3', puertos: { total: 8, ocupados: 0 } };
                return rt.fulfill({ json: { ...estado, resultado: { estado: 'ok', creadas: 8, ligadas: 0, avisos: [] } } });
            }
            // Los dos POST de la lista son lecturas (permisos y configuración de la caja).
            if (rq.method() === 'GET' || /preferencias|all-view-has-permission|layers\/configuration\//.test(u)) return rt.continue();
            return rt.abort();
        });
        try {
            await page.goto(`${BASE}/mapa-red?nodo=caja:${caja}&abrir=configuracion`, { waitUntil: 'domcontentloaded', timeout: 60000 });
            const tarjeta = page.locator('.q-card', { has: page.locator('.cn-campos') }).last();
            await tarjeta.waitFor({ state: 'attached', timeout: 60000 });
            await page.locator('.q-dialog .q-tab', { hasText: 'Información' }).first().click();
            await tarjeta.waitFor({ state: 'visible', timeout: 10000 });
            await page.evaluate((t) => { document.documentElement.setAttribute('data-layout-mode', t); document.body.setAttribute('data-layout-mode', t); }, tema);
            await tarjeta.scrollIntoViewIfNeeded();
            await page.waitForTimeout(800);
            await tarjeta.screenshot({ path: `${OUT}/${tag}-1-vacia.png` });
            await tarjeta.getByRole('button', { name: /Usar propuesta/ }).click();
            await page.waitForTimeout(500);
            await tarjeta.screenshot({ path: `${OUT}/${tag}-2-propuesta.png` });
            await tarjeta.getByRole('button', { name: 'Guardar nomenclatura' }).click();
            await tarjeta.getByText('8 puerto(s), 0 con cliente').waitFor({ timeout: 10000 });
            ok(`${tag} guarda ${JSON.stringify(guardados)}`, JSON.stringify(guardados) === '[{"distrito":7,"zona":31,"caja":3}]');
            await page.waitForTimeout(500);
            await tarjeta.screenshot({ path: `${OUT}/${tag}-3-guardada.png` });
            estado = { ...estado, salidas: 4, avisos: ['La caja tiene 4 puerto(s) de nomenclatura por encima de las 4 salidas del splitter (1 con cliente); no se borró nada.'], puertos: { total: 8, ocupados: 1 } };
            await tarjeta.getByRole('button', { name: 'Guardar nomenclatura' }).click();
            await tarjeta.locator('.cn-aviso').waitFor({ timeout: 10000 });
            await page.waitForTimeout(500);
            await tarjeta.screenshot({ path: `${OUT}/${tag}-4-aviso.png` });
        } catch (e) { fallas++; console.log(tag, 'FALLA', e.message.slice(0, 1500)); }
        ok(`${tag} sin errores de página ${JSON.stringify(errores)}`, !errores.length);
        await ctx.close();
    }
    await browser.close();
    console.log('fallas:', fallas);
    process.exit(fallas ? 1 : 0);
})();
