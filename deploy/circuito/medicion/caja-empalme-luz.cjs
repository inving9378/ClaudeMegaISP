// #2176 — «Banderas»: hormigas de luz (solo con OLT) y banderas recordadas al reabrir la caja. Solo DEV y SIN ESCRIBIR:
// toda escritura se responde vacía aquí. PASOS = JSON de `pasosEnCaja` sacado con el PHP de la rama (el 80 puede no
// tener aún la ruta); para «sin OLT» se sirve la lista vacía.
// Uso: BUNDLE=<app.js de la rama> PASOS=<pasos.json> node deploy/circuito/medicion/caja-empalme-luz.cjs <idCaja>
const { chromium } = require('/var/www/megaisp/node_modules/playwright');
const fs = require('fs');
const SESION = '/home/meganet/circuito/sesion-80/prueba_admin.json';
const OUT = '/home/meganet/circuito/capturas-caja-empalme';
const [caja] = process.argv.slice(2);
if (!caja || !process.env.PASOS) { console.error('Faltan el id de la caja y PASOS'); process.exit(2); }
const reales = JSON.parse(fs.readFileSync(process.env.PASOS));

(async () => {
    const browser = await chromium.launch();
    let fallas = 0;
    const COMBOS = (process.env.COMBOS || '1366:light,1366:dark,1920:light,1920:dark').split(',').map((c) => c.split(':'));
    for (const [w, tema] of COMBOS) {
        const ancho = Number(w);
        const tag = `luz-${caja}-${ancho}-${tema}`;
        const ctx = await browser.newContext({ storageState: SESION, viewport: { width: ancho, height: ancho === 1366 ? 768 : 1000 } });
        await ctx.addInitScript((t) => { try { sessionStorage.setItem('layout-mode', t); } catch (e) {} }, tema);
        const page = await ctx.newPage();
        const errores = []; const escrituras = []; const m = {};
        const ok = (nombre, cond) => { if (!cond) { fallas++; console.log(tag, 'NO PASA:', nombre); } };
        page.on('pageerror', (e) => errores.push(e.message.slice(0, 160)));
        if (process.env.BUNDLE) await page.route(/\/js\/app\.js(\?|$)/, (rt) => rt.fulfill({ path: process.env.BUNDLE, contentType: 'application/javascript' }));
        let conOlt = true, pedidos = 0;
        await page.route('**/mapa-red/**', async (rt) => {
            const rq = rt.request();
            if (/rutas-encendidas\/caja\/\d+\/pasos/.test(rq.url())) { pedidos++; return rt.fulfill({ json: conOlt ? reales : { pasos: [] } }); }
            // La configuración de la caja se LEE por POST.
            if (rq.method() === 'GET' || /layers\/configuration\//.test(rq.url())) return rt.continue();
            escrituras.push(`${rq.method()} ${new URL(rq.url()).pathname}`);
            return rt.fulfill({ json: {} });
        });
        const abrir = async () => {
            await page.goto(`http://192.168.105.11/mapa-red?nodo=caja:${caja}&abrir=configuracion`, { waitUntil: 'domcontentloaded', timeout: 150000 });
            const charola = page.locator('.q-tab', { hasText: 'Charola-1' }).first();
            await charola.waitFor({ state: 'visible', timeout: 150000 });
            await page.evaluate((t) => { document.documentElement.setAttribute('data-layout-mode', t); document.body.setAttribute('data-layout-mode', t); }, tema);
            await charola.click();
            await page.getByText('Banderas (nueva)', { exact: true }).click();
            await page.locator('.mr-ban__tarjeta').first().waitFor({ timeout: 90000 });
            await page.waitForTimeout(2500);
        };
        const contar = () => page.evaluate(() => {
            const h = [...document.querySelectorAll('.mr-lin__svg .mr-cable__hormigas')];
            return { lineas: document.querySelectorAll('.mr-lin__svg [data-linea]').length, conLuz: document.querySelectorAll('.mr-lin__svg [data-luz]').length,
                hormigas: h.length, animacion: h[0] ? getComputedStyle(h[0]).animationName : null, trazo: h[0] ? getComputedStyle(h[0]).stroke : null,
                sentidos: [...new Set([...document.querySelectorAll('[data-luz]')].map((e) => e.dataset.luz))].sort() };
        });
        const desplegadas = () => page.evaluate(() => [...document.querySelectorAll('.mr-ban__entrada')].filter((e) => e.querySelector('.mr-ban__bandera'))
            .map((e) => `${e.dataset.route}:${e.querySelectorAll('.mr-ban__hilo').length}`));
        try {
            await abrir();
            m.cerradas = await contar();
            ok('nada desplegado la primera vez', (await desplegadas()).length === 0);
            ok('con OLT hay hormigas', m.cerradas.hormigas > 0 && m.cerradas.hormigas === m.cerradas.conLuz && m.cerradas.animacion === 'mr-hormigas');
            for (const i of [0, 1]) {
                const e = page.locator('.mr-ban__entrada').nth(i);
                await e.locator('.mr-ban__tarjeta').click();
                await e.locator('.mr-ban__buffer .mr-band__etiqueta').first().click();
                await page.waitForTimeout(800);
            }
            m.abiertas = await desplegadas();
            m.desplegadas = await contar();
            ok('con banderas abiertas siguen las hormigas', m.desplegadas.hormigas > 0);
            await page.screenshot({ path: `${OUT}/${tag}-con-olt.png` });
            await page.emulateMedia({ reducedMotion: 'reduce' });
            m.menosMovimiento = (await contar()).animacion;
            ok('reduced-motion sin animación', m.menosMovimiento === 'none');
            await page.emulateMedia({ reducedMotion: 'no-preference' });
            m.guardado = await page.evaluate(() => Object.entries(localStorage).filter(([k]) => k.startsWith('mapared-banderas:')));
            // Una clave de un cable que ya no existe se ignora al reabrir.
            await page.evaluate(() => Object.keys(localStorage).filter((k) => k.startsWith('mapared-banderas:'))
                .forEach((k) => localStorage.setItem(k, JSON.stringify([...JSON.parse(localStorage.getItem(k)), '999999999', '999999999|-1']))));
            conOlt = false;
            await abrir();
            m.restauradas = await desplegadas();
            ok('reabrir restaura las banderas', m.abiertas.length === 2 && JSON.stringify(m.restauradas) === JSON.stringify(m.abiertas));
            m.sinOlt = await contar();
            ok('sin OLT líneas fijas', m.sinOlt.lineas > 0 && m.sinOlt.hormigas === 0 && m.sinOlt.conLuz === 0);
            await page.screenshot({ path: `${OUT}/${tag}-sin-olt.png` });
            m.pedidos = pedidos;
        } catch (e) { fallas++; console.log(tag, 'FALLA', e.message.slice(0, 1500)); await page.screenshot({ path: `${OUT}/${tag}-falla.png` }).catch(() => {}); }
        console.log(tag, JSON.stringify(m));
        console.log(tag, 'errores de página:', JSON.stringify(errores), 'escrituras simuladas:', JSON.stringify(escrituras));
        ok('sin errores de página', !errores.length);
        await ctx.close();
    }
    await browser.close();
    console.log('fallas', fallas);
    process.exit(fallas ? 1 : 0);
})();
