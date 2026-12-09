// #2331 — selector de nomenclatura de la ficha: caja y «Puerto N» libre. Solo DEV y SIN ESCRIBIR: el buscador se
// SIMULA aquí, toda escritura se aborta y la captura oculta el resto de la pantalla (ningún dato real).
// Uso: JS=<public/js de la rama> node deploy/circuito/medicion/nomenclatura-puerto-2331.cjs <idCliente>
const fs = require('fs');
const path = require('path');
const { chromium } = require('/var/www/megaisp/node_modules/playwright');
const SESION = '/home/meganet/circuito/sesion-80/prueba_admin.json';
const OUT = '/home/meganet/circuito/capturas-nomenclatura';
const [cliente] = process.argv.slice(2);
if (!cliente) { console.error('Falta el id del cliente'); process.exit(2); }

const puertos = [2, 3, 5, 8].map((n) => ({ id: 900 + n, puerto: n, nombre: `CAJA-PRUEBA:${n}`, etiqueta: `Puerto ${n}`, propio: false }));
const caja = (id, codigo, libres, total, lista, aviso) => ({
    layer_id: id, nomenclatura: codigo, ubicacion: 'Ubicación de prueba', libres, total, puertos: lista,
    disabled: !lista.length, aviso, etiqueta: `${codigo} · ${total ? `${libres} de ${total} libres` : aviso}`,
});
const RESPUESTA = {
    actual: null, has_more: false,
    data: [caja(1, 'CAJA-PRUEBA-A', 4, 8, puertos, null), caja(2, 'CAJA-PRUEBA-B', 0, 8, [], 'sin puertos libres'),
        caja(3, 'CAJA-PRUEBA-C', 0, 0, [], 'sin splitter en el mapa')],
};

(async () => {
    fs.mkdirSync(OUT, { recursive: true });
    const browser = await chromium.launch();
    let fallas = 0;
    for (const tema of ['light', 'dark']) {
        const tag = `nomen2331-1366-${tema}`;
        const ctx = await browser.newContext({ storageState: SESION, viewport: { width: 1366, height: 768 } });
        await ctx.addInitScript((t) => { try { sessionStorage.setItem('layout-mode', t); } catch (e) {} }, tema);
        const page = await ctx.newPage();
        const errores = [];
        const ok = (nombre, cond) => { if (!cond) { fallas++; console.log(tag, 'NO PASA:', nombre); } };
        page.on('pageerror', (e) => errores.push(e.message.slice(0, 160)));
        await page.route('**/*', (rt) => {
            const rq = rt.request(), ruta = new URL(rq.url()).pathname;
            if (ruta.endsWith('/nomenclatura-cajas/buscar')) return rt.fulfill({ json: RESPUESTA });
            if (process.env.JS && /^\/js\/.+\.js$/.test(ruta)) {
                const local = path.join(process.env.JS, ruta.slice(4));
                if (fs.existsSync(local)) return rt.fulfill({ path: local, contentType: 'application/javascript' });
            }
            // Las lecturas que van por POST (permisos, preferencias, campos) pasan; PUT, PATCH y DELETE no.
            if (['PUT', 'PATCH', 'DELETE'].includes(rq.method()) || /\/(update|store|add)(\/|$)/.test(ruta)) return rt.abort();
            return rt.continue();
        });
        try {
            await page.goto(`http://192.168.105.11/cliente/editar/${cliente}`, { waitUntil: 'domcontentloaded', timeout: 150000 });
            const selector = page.locator('.row', { has: page.locator('label', { hasText: /^Nomenclatura$/ }) }).last();
            await selector.waitFor({ state: 'visible', timeout: 120000 });
            await page.evaluate((t) => { document.documentElement.setAttribute('data-layout-mode', t); document.body.setAttribute('data-layout-mode', t); }, tema);
            await selector.evaluate((el) => {
                el.id = 'captura-2331';
                el.scrollIntoView({ block: 'center' });
                const s = document.createElement('style');
                s.textContent = 'body *{visibility:hidden!important}#captura-2331,#captura-2331 *,.q-menu,.q-menu *{visibility:visible!important}';
                document.head.appendChild(s);
            });
            await selector.locator('.q-select').first().click();
            await page.locator('.q-menu .q-item').first().waitFor({ timeout: 20000 });
            await page.waitForTimeout(600);
            await page.screenshot({ path: `${OUT}/${tag}-1-cajas.png` });
            await page.locator('.q-menu .q-item', { hasText: 'CAJA-PRUEBA-A' }).click();
            const puerto = selector.locator('.q-select').nth(1);
            await puerto.waitFor({ timeout: 10000 });
            await page.waitForTimeout(600);
            await puerto.click();
            await page.locator('.q-menu .q-item', { hasText: 'Puerto 2' }).waitFor({ timeout: 10000 });
            await page.waitForTimeout(600);
            const lista = (await page.locator('.q-menu .q-item').allInnerTexts()).map((t) => t.trim()).join(', ');
            ok(`solo puertos libres: ${lista}`, lista === 'Puerto 2, Puerto 3, Puerto 5, Puerto 8');
            await page.screenshot({ path: `${OUT}/${tag}-2-puertos.png` });
            await page.locator('.q-menu .q-item', { hasText: 'Puerto 3' }).click();
            await page.waitForTimeout(800);
            await page.screenshot({ path: `${OUT}/${tag}-3-elegido.png` });
        } catch (e) {
            fallas++; console.log(tag, 'ERROR', e.message.slice(0, 300));
        }
        ok(`errores de página: ${errores.join(' | ')}`, !errores.length);
        await ctx.close();
    }
    await browser.close();
    console.log(`fallas: ${fallas}`);
    process.exit(fallas ? 1 : 0);
})();
