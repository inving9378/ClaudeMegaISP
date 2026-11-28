// #2065 — barra del site: «Ver conexiones» como interruptor (con teclado y caché) e icono de rutas encendidas.
// Uso: node deploy/circuito/medicion/barra-site.cjs <layerIdDelSite> [baseUrl]
//   CSS=<archivo.css> añade estilos aún sin compilar.
//   ETAPA=antes|despues (nombre de las capturas) · BUNDLE=<app.js> mide una rama sin mezclar · PUENTE=1 atiende
//   «conexiones» y «rutas encendidas» con el PHP de este worktree. ANCHOS / TEMAS recortan la matriz.
// Requiere la sesión compartida del 80. Solo DEV y solo lectura (se abortan las escrituras de la API). Las rutas
// viven en el localStorage del navegador de la prueba: al cerrarlo no queda ninguna encendida.
const { chromium } = require('/var/www/megaisp/node_modules/playwright');
const fs = require('fs');
const { execFile } = require('child_process');
const SESION = '/home/meganet/circuito/sesion-80/prueba_admin.json';
const OUT = '/home/meganet/circuito/capturas-barra-site';
const ETAPA = process.env.ETAPA || 'despues';
const site = process.argv[2];
const base = process.argv[3] || 'http://192.168.105.11';
if (!site) { console.error('Falta el id del site'); process.exit(2); }
fs.mkdirSync(OUT, { recursive: true });
let fallas = 0;
const punto = (n, ok, det) => { if (!ok) fallas++; console.log(`${ok ? 'PASA ' : 'FALLA '} ${n} — ${det}`); };

(async () => {
    const browser = await chromium.launch();
    for (const w of (process.env.ANCHOS || '1366,1920').split(',').map(Number)) for (const tema of (process.env.TEMAS || 'light,dark').split(',')) {
        const tag = `${w}-${tema}`;
        const ctx = await browser.newContext({ storageState: SESION, viewport: { width: w, height: 800 } });
        const page = await ctx.newPage();
        await page.route('**/mapa-red/api/**', (rt) => {
            const q = rt.request();
            return q.method() === 'GET' || /\/layers\/configuration\/\d+$|preferencias/.test(q.url()) ? rt.continue() : rt.abort();
        });
        if (process.env.BUNDLE) await page.route(/\/js\/app\.js(\?|$)/, (rt) => rt.fulfill({ path: process.env.BUNDLE, contentType: 'application/javascript' }));
        if (process.env.PUENTE) await page.route(/\/mapa-red\/api\/(layers\/\d+\/conexiones|rutas-encendidas\/)/, (rt) => {
            const rq = rt.request(), u = new URL(rq.url());
            if (rq.method() !== 'GET') return rt.abort();
            execFile('php', [`${__dirname}/puente-rama.php`], { maxBuffer: 50e6 }, (err, out) => {
                try { const r = JSON.parse(out); rt.fulfill({ status: r.status, contentType: 'application/json', body: r.body }); }
                catch (e) { console.log('puente falló: ' + String(err?.message || out).slice(0, 300)); rt.abort(); }
            }).stdin.end(JSON.stringify({ metodo: 'GET', uri: u.pathname + u.search }));
        });
        const barra = (n) => page.locator('.mr-herramientas').first().screenshot({ path: `${OUT}/${ETAPA}-${tag}-${n}-barra.png` });
        const foto = async (n) => { await page.screenshot({ path: `${OUT}/${ETAPA}-${tag}-${n}.png` }); await barra(n); };
        try {
            await page.goto(`${base}/mapa-red?nodo=network:${site}&abrir=configuracion`, { waitUntil: 'domcontentloaded', timeout: 200000 });
            await page.waitForSelector('.mr-pestanas', { state: 'visible', timeout: 200000 });
            await page.evaluate((t) => { document.documentElement.setAttribute('data-layout-mode', t); document.body.setAttribute('data-layout-mode', t); }, tema);
            await page.locator('.mr-pestanas .q-tab', { hasText: 'Dispositivos y conexiones' }).first().click();
            await page.waitForSelector('.mr-puerto', { state: 'attached', timeout: 200000 });
            await page.waitForTimeout(3000);
            if (process.env.CSS) await page.addStyleTag({ path: process.env.CSS }); // estilo aún sin compilar
            await foto('1-inicial');
            if (ETAPA === 'antes') { await ctx.close(); continue; }

            const ver = page.locator('.mr-btn-ver').first();
            const estado = () => page.evaluate(() => {
                const b = document.querySelector('.mr-btn-ver'), i = b.querySelector('.q-icon'), r = b.getBoundingClientRect();
                return { texto: b.innerText.trim().replace(/\s+/g, ' '), icono: i?.textContent.trim(), px: i ? parseFloat(getComputedStyle(i).fontSize) : 0,
                    alto: Math.round(r.height), cortado: b.scrollWidth > b.clientWidth + 1, pressed: b.getAttribute('aria-pressed'), label: b.getAttribute('aria-label'),
                    lineas: document.querySelectorAll('.map-workspace-container svg path').length };
            });
            const esperar = async (pressed) => {
                await page.waitForFunction((p) => { const b = document.querySelector('.mr-btn-ver'); return b.getAttribute('aria-pressed') === p && !b.querySelector('.q-spinner'); }, pressed, { timeout: 120000 });
                await page.waitForTimeout(2500);
                return estado();
            };
            const e0 = await estado();
            punto(`[${tag}] oculto: texto completo, icono 18 px, 34 px de alto`, e0.texto.endsWith('Ver conexiones') && e0.icono === 'visibility_off' && e0.px === 18 && e0.alto === 34 && !e0.cortado && e0.pressed === 'false', JSON.stringify(e0));
            await ver.click();
            const e1 = await esperar('true');
            punto(`[${tag}] un clic muestra todas`, e1.lineas > e0.lineas && e1.texto.endsWith('Ocultar conexiones') && e1.icono === 'visibility' && !e1.cortado, JSON.stringify(e1));
            await foto('2-visibles');
            await ver.focus(); await page.keyboard.press('Enter');
            const e2 = await esperar('false');
            punto(`[${tag}] Enter las oculta todas`, e2.lineas === e0.lineas, `${e0.lineas} → ${e1.lineas} → ${e2.lineas}`);
            await ver.focus(); await page.keyboard.press('Space');
            const e3 = await esperar('true');
            punto(`[${tag}] Espacio las vuelve a mostrar`, e3.lineas === e1.lineas, `${e3.lineas}`);
            await ver.click(); await esperar('false');
            const cache = await page.evaluate((s) => new Promise((ok) => {
                const q = indexedDB.open('mapared-cache', 1);
                q.onsuccess = () => { const g = q.result.transaction('conexiones').objectStore('conexiones').get(`mapared-conexiones:${s}:v1`); g.onsuccess = () => ok(g.result ? { version: g.result.version, n: g.result.conexiones.length } : null); g.onerror = () => ok(null); };
                q.onerror = () => ok(null);
            }), site);
            punto(`[${tag}] las conexiones quedan guardadas en el navegador`, !!cache?.n, JSON.stringify(cache));

            // Rutas: rojo sin nada, verde con contador al encender, apagar y reencender las últimas.
            const rutas = () => page.evaluate(() => {
                const b = document.querySelector('.mr-btn-rutas'), r = b.getBoundingClientRect();
                return { titulo: b.getAttribute('title'), verde: !!b.querySelector('.mr-icono-rutas--on'), contador: b.querySelector('.q-badge')?.textContent.trim() || '', w: Math.round(r.width), h: Math.round(r.height) };
            });
            const r0 = await rutas();
            punto(`[${tag}] sin rutas: rojo`, !r0.verde && r0.titulo === 'No hay rutas encendidas' && r0.w === 34 && r0.h === 34, JSON.stringify(r0));
            await foto('3-sin-rutas');
            const pon = await page.evaluate(async () => {
                const ids = [...document.querySelectorAll('.mr-puerto')].map((p) => p.id);
                for (const id of ids.filter((i) => i.startsWith('olt-port-out-'))) {
                    const r = await fetch(`/mapa-red/api/rutas-encendidas/puerto/${id.split('-').pop()}?fresco=1`);
                    if (r.ok && ((await r.json()).puertos ?? []).length > 1) return id;
                }
                return null;
            });
            if (!pon) punto(`[${tag}] hay un PON con ruta`, false, 'ninguno');
            else {
                const dot = page.locator(`[id="${pon}"] .mr-puerto__lampara`).first();
                // alejado, el punto apagado no se pinta (nivel de detalle): el doble clic se manda al elemento
                await dot.dispatchEvent('dblclick'); await page.waitForTimeout(5000);
                const r1 = await rutas();
                punto(`[${tag}] encendida: verde con contador`, r1.verde && r1.contador === '1' && r1.titulo === 'Apagar todas las rutas (1 ruta encendida)', JSON.stringify(r1));
                await foto('4-ruta-encendida');
                await page.locator('.mr-btn-rutas').click(); await page.waitForTimeout(2000);
                const r2 = await rutas();
                punto(`[${tag}] un clic las apaga y ofrece reencender`, !r2.verde && !r2.contador && r2.titulo === 'Volver a encender las últimas rutas', JSON.stringify(r2));
                await page.locator('.mr-btn-rutas').click(); await page.waitForTimeout(5000);
                const r3 = await rutas();
                punto(`[${tag}] segundo clic reenciende`, r3.verde && r3.contador === '1', JSON.stringify(r3));
                await page.locator('.mr-btn-rutas').click(); await page.waitForTimeout(1000);
            }
        } catch (e) { punto(`[${tag}] recorrido`, false, e.message.split('\n')[0]); }
        await ctx.close();
    }
    await browser.close();
    console.log(`fallas: ${fallas}`);
    process.exit(fallas ? 1 : 0);
})();
