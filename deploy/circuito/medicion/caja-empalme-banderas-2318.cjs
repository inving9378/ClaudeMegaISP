// #2318 — caja de empalme: abre en «Banderas», «Fusiones» y actualizar ocultos (o visibles con la clave) e indicadores de
// hilos sin fusionar con la caja cerrada. Solo DEV y SIN ESCRIBIR: toda escritura se aborta.
// Uso: BUNDLE=<app.js de la rama> [COMBOS=1366:dark,1920:light] node deploy/circuito/medicion/caja-empalme-banderas-2318.cjs <idCaja>…
const { chromium } = require('/var/www/megaisp/node_modules/playwright');
const SESION = '/home/meganet/circuito/sesion-80/prueba_admin.json';
const OUT = '/home/meganet/circuito/capturas-caja-empalme';
const cajas = process.argv.slice(2);
if (!cajas.length) { console.error('Falta el id de la caja'); process.exit(2); }

(async () => {
    require('fs').mkdirSync(OUT, { recursive: true });
    const browser = await chromium.launch();
    let fallas = 0;
    const COMBOS = (process.env.COMBOS || '1366:light,1366:dark,1920:light,1920:dark').split(',').map((c) => c.split(':'));
    for (const caja of cajas) for (const [w, tema] of COMBOS) for (const visible of [false, true]) {
        if (visible && !(w === '1366' && tema === 'light')) continue; // la clave encendida se comprueba una vez por caja
        const ancho = Number(w);
        const tag = `item2318-${caja}-${ancho}-${tema}${visible ? '-clave' : ''}`;
        const ctx = await browser.newContext({ storageState: SESION, viewport: { width: ancho, height: ancho === 1366 ? 768 : 1000 } });
        await ctx.addInitScript((t) => { try { sessionStorage.setItem('layout-mode', t); } catch (e) {} }, tema);
        const page = await ctx.newPage();
        const errores = []; const abortadas = [];
        const ok = (nombre, cond) => { if (!cond) { fallas++; console.log(tag, 'NO PASA:', nombre); } };
        const t0 = Date.now(); page.on('response', (r) => { if (/layers\/configuration|\/completa|js\/app\.js/.test(r.url())) console.log(tag, r.status(), new URL(r.url()).pathname, Date.now() - t0, 'ms'); });
        page.on('pageerror', (e) => errores.push(e.message.slice(0, 160)));
        if (process.env.BUNDLE) await page.route(/\/js\/app\.js(\?|$)/, (rt) => rt.fulfill({ path: process.env.BUNDLE, contentType: 'application/javascript' }));
        await page.route('**/mapa-red/**', async (rt) => {
            const rq = rt.request(), u = rq.url();
            // El servidor del 80 corre `main`: la clave encendida se simula en la lectura `completa`.
            if (visible && /cajas\/\d+\/completa/.test(u)) {
                const r = await rt.fetch({ timeout: 120000 });
                return rt.fulfill({ response: r, json: { ...(await r.json()), caja_empalme: { mostrar_fusiones: true, mostrar_sincronizar: true } } });
            }
            // La configuración de la caja se LEE por POST.
            if (rq.method() === 'GET' || /preferencias|layers\/configuration\//.test(u)) return rt.continue();
            abortadas.push(`${rq.method()} ${new URL(u).pathname}`);
            return rt.abort();
        });
        try {
            await page.goto(`http://192.168.105.11/mapa-red?nodo=caja:${caja}&abrir=configuracion`, { waitUntil: 'domcontentloaded', timeout: 150000 });
            const charola = page.locator('.q-tab', { hasText: 'Charola-1' }).first();
            await charola.waitFor({ state: 'visible', timeout: 150000 });
            await page.evaluate((t) => { document.documentElement.setAttribute('data-layout-mode', t); document.body.setAttribute('data-layout-mode', t); }, tema);
            await charola.click();
            await page.locator('.mr-ban__cable').first().waitFor({ timeout: 90000 });
            await page.waitForTimeout(3000);
            const barra = () => page.evaluate(() => {
                const vistas = document.querySelector('.mr-vistas'), t = vistas.closest('.q-toolbar');
                return {
                    vistas: [...vistas.querySelectorAll('.q-btn')].map((b) => b.textContent.trim()),
                    elegida: vistas.querySelector('.q-btn.bg-primary')?.textContent.trim(),
                    sync: !!t.querySelector('.mdi-sync'),
                    multiple: !!t.querySelector('.mdi-format-list-checkbox'),
                    botones: t.querySelectorAll(':scope > *').length,
                    paneles: [...document.querySelectorAll('.q-dialog .q-drawer')].map((d) => Math.round(d.getBoundingClientRect().right) > 0 && Math.round(d.getBoundingClientRect().left) < innerWidth),
                };
            });
            const alAbrir = await barra();
            console.log(tag, 'al abrir', JSON.stringify(alAbrir));
            ok('abre en Banderas', alAbrir.elegida === 'Banderas (nueva)');
            ok('vistas', alAbrir.vistas.join('|') === (visible ? 'Fusiones|' : '') + 'Banderas (nueva)|Equipos y puertos');
            ok('actualizar', alAbrir.sync === visible);
            const datos = await page.evaluate(() => ({
                tarjetas: document.querySelectorAll('.mr-ban__cable').length,
                libres: [...document.querySelectorAll('.mr-ban__cable')].map((c) => `${c.querySelector('.mr-ban__entradaNum').textContent.trim()}: ${c.querySelector('.mr-ban__libres')?.textContent.trim()}`),
                medias: [...document.querySelectorAll('.mr-ban__chip--medias')].map((c) => c.title),
                sinUsar: document.querySelectorAll('.mr-ban__chip:not(.mr-ban__chip--medias)').length,
                recortados: [...document.querySelectorAll('.mr-ban__chip, .mr-ban__libres')].filter((e) => { const a = e.getBoundingClientRect(), b = e.closest('.mr-ban__cable').getBoundingClientRect(); return a.right > b.right + 1 || a.left < b.left - 1; }).length,
                sobra: document.querySelector('.mr-ban').scrollWidth - document.querySelector('.mr-ban').clientWidth,
            }));
            console.log(tag, 'indicadores', JSON.stringify(datos));
            ok('conteo en cada tarjeta', datos.libres.length === datos.tarjetas && !datos.libres.some((l) => /undefined/.test(l)));
            ok('indicadores dentro de la tarjeta y sin desborde', !datos.recortados && datos.sobra <= 1);
            await page.screenshot({ path: `${OUT}/${tag}-cerrada.png` });
            // Abrir el primer cable con un buffer a medias: su renglón dice cuántos quedan libres.
            const conMedias = page.locator('.mr-ban__cable', { has: page.locator('.mr-ban__chip--medias') }).first();
            if (await conMedias.count()) {
                await conMedias.locator('.mr-ban__tarjeta').click();
                const fila = page.locator('.mr-ban__buffer--medias').first();
                await fila.waitFor({ timeout: 30000 });
                await fila.scrollIntoViewIfNeeded();
                const texto = (await fila.locator('.mr-band__fin').innerText()).trim();
                ok(`renglón del buffer a medias: ${texto}`, /\d+ libres?$/.test(texto));
                await fila.click();
                await page.waitForTimeout(1200);
                await page.screenshot({ path: `${OUT}/${tag}-abierta.png` });
                await page.getByRole('button', { name: 'Cerrar todo' }).click();
            }
            // Cambiar de vista a mano deja los paneles igual que al abrir; «Equipos y puertos» conserva sus botones.
            await page.getByText('Equipos y puertos', { exact: true }).click();
            await page.waitForTimeout(2500);
            const equipos = await barra();
            console.log(tag, 'equipos', JSON.stringify(equipos));
            ok('conexión múltiple en Equipos', equipos.multiple);
            ok('splitter y clientes se conservan', equipos.botones === alAbrir.botones + 1);
            await page.screenshot({ path: `${OUT}/${tag}-equipos.png` });
            await page.getByText('Banderas (nueva)', { exact: true }).click();
            await page.waitForTimeout(2000);
            const deVuelta = await barra();
            ok(`paneles como al abrir ${JSON.stringify([alAbrir.paneles, deVuelta.paneles])}`, JSON.stringify(alAbrir.paneles) === JSON.stringify(deVuelta.paneles));
            if (visible) {
                await page.getByText('Fusiones', { exact: true }).click();
                await page.locator('.mr-fus').first().waitFor({ timeout: 30000 });
                await page.screenshot({ path: `${OUT}/${tag}-fusiones.png` });
            }
        } catch (e) { fallas++; console.log(tag, 'FALLA', e.message.slice(0, 1500)); await page.screenshot({ path: `${OUT}/${tag}-falla.png` }).catch(() => {}); }
        console.log(tag, 'errores de página:', JSON.stringify(errores), 'escrituras abortadas:', JSON.stringify(abortadas));
        ok('sin errores de página', !errores.length);
        await ctx.close();
    }
    await browser.close();
    console.log('fallas', fallas);
    process.exit(fallas ? 1 : 0);
})();
