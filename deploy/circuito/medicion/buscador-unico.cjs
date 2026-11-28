// #2057 — «Un solo buscador»: capturas antes/después y recorrido (resultados, flechas y Enter, árbol abierto y marcado,
// mapa centrado, sin resultados, sidebar angosto y plegado con lupa).
// Uso: node deploy/circuito/medicion/buscador-unico.cjs [baseUrl]
//   ANTES=1             solo captura lo publicado en el 80.
//   BUNDLE=<app.js>     sirve ese paquete; PUENTE=1 responde /api/buscar con el PHP de este worktree.
//   ANCHOS / TEMAS      recortan la matriz. CONSULTA cambia el texto buscado.
//   SOLO_REALES=1       solo el cuadro (ancho, lupa) y las búsquedas reales de carpeta, troncal, caja y site (#2096).
// Requiere la sesión compartida del 80. Solo DEV. Solo lectura: se abortan las escrituras de la API.
const { chromium } = require('/var/www/megaisp/node_modules/playwright');
const { execFile } = require('child_process');
const fs = require('fs');
const SESION = '/home/meganet/circuito/sesion-80/prueba_admin.json';
const OUT = process.env.OUT || '/home/meganet/circuito/capturas-buscador';
const ANTES = !!process.env.ANTES;
const CONSULTA = process.env.CONSULTA || 'olt';
const base = process.argv[2] || 'http://192.168.105.11';
fs.mkdirSync(OUT, { recursive: true });
const res = [];
const punto = (n, ok, det) => { res.push({ n, ok, det }); console.log(`${ok ? 'PASA ' : 'FALLA '} ${n} — ${det}`); };

// #2096: el cuadro se ve y se pulsa; buscar un nombre real de cada tipo abre sus ramas, las cuenta, y limpiar
// devuelve el árbol como estaba. Los nombres salen del propio árbol y no se imprimen.
async function reales(page, tag, foto) {
    const caja = page.locator('.mapared-buscador-arbol input').first();
    const ancho = await caja.evaluate((e) => Math.round(e.getBoundingClientRect().width));
    punto(`[${tag}] texto del cuadro visible`, ancho > 150, `input de ${ancho} px`);
    await page.locator('.leaflet-container').first().click({ position: { x: 500, y: 500 } }).catch(() => {});
    const pulsada = await page.locator('.mapared-buscador-arbol .q-field__prepend .q-icon').first().click({ timeout: 5000 }).then(() => true).catch(() => false);
    const enfocado = await caja.evaluate((e) => document.activeElement === e);
    punto(`[${tag}] la lupa del cuadro enfoca la búsqueda`, pulsada && enfocado, `pulsada=${pulsada}, foco=${enfocado}`);
    const nombres = await page.evaluate(async () => {
        const nodos = (await window.axios.get('/mapa-red/api/projects')).data;
        const es = { carpeta: (n) => n.dialog === 'folder' && !n.is_layer, troncal: (n) => n.dialog === 'route', caja: (n) => n.dialog === 'service_box', site: (n) => n.dialog === 'site' };
        return Object.fromEntries(Object.entries(es).map(([tipo, f]) => {
            const c = nodos.filter((n) => f(n) && String(n.name ?? '').trim().length >= 5).slice(0, 60)
                .map((n) => ({ n: String(n.name).trim().slice(0, 80), veces: nodos.filter((o) => String(o.name ?? '').toLowerCase().includes(String(n.name).trim().toLowerCase())).length }))
                .sort((a, b) => a.veces - b.veces);
            return [tipo, c[0]?.n ?? null];
        }));
    });
    const arbol = () => page.evaluate(() => [...document.querySelectorAll('.q-tree [id^="node-"]')].filter((e) => e.getBoundingClientRect().height > 0).map((e) => e.id).join());
    await caja.fill('', { force: ANTES });
    await page.waitForTimeout(1500);
    const antes = await arbol();
    for (const [tipo, nombre] of Object.entries(nombres)) {
        if (!nombre) { punto(`[${tag}] ${tipo}`, false, 'sin ejemplo en el árbol'); continue; }
        await caja.fill(nombre, { force: ANTES });
        await page.locator('.buscador-mapa-red__item').first().waitFor({ timeout: 30000 }).catch(() => {});
        await page.waitForTimeout(2500);
        const resumen = await page.locator('.mapared-filtro-resumen').innerText({ timeout: 5000 }).catch(() => '');
        const marcadas = await page.locator('.q-tree .mapared-coincidencia').count();
        const filas = await page.locator('.buscador-mapa-red__item').count();
        punto(`[${tag}] ${tipo}: ramas abiertas y contadas`, marcadas > 0 && /coincidencia/.test(resumen), `${filas} en la lista; ${marcadas} marcadas en el árbol; «${resumen}»`);
        if (marcadas) await page.locator('.q-tree .mapared-coincidencia').first().evaluate((e) => e.scrollIntoView({ block: 'nearest' }));
        await foto(`busca-${tipo}`);
        await caja.fill('', { force: ANTES });
        await page.waitForTimeout(1500);
        const despues = await arbol();
        punto(`[${tag}] ${tipo}: limpiar deja el árbol como estaba`, despues === antes, `${antes.split(',').length} nodos antes, ${despues.split(',').length} después`);
    }
    await foto('limpio');
}

(async () => {
    const browser = await chromium.launch();
    for (const w of (process.env.ANCHOS || '1366,1920').split(',').map(Number)) for (const tema of (process.env.TEMAS || 'light,dark').split(',')) {
        const tag = `${ANTES ? 'antes' : 'despues'}-${w}-${tema}`;
        const ctx = await browser.newContext({ storageState: SESION, viewport: { width: w, height: 800 } });
        const page = await ctx.newPage();
        await page.route('**/mapa-red/api/**', (rt) => {
            const q = rt.request();
            return q.method() === 'GET' || /\/layers\/configuration\/\d+$|preferencias|\/zona/.test(q.url()) ? rt.continue() : rt.abort();
        });
        if (process.env.BUNDLE) await page.route(/\/js\/app\.js(\?|$)/, (rt) => rt.fulfill({ path: process.env.BUNDLE, contentType: 'application/javascript' }));
        if (process.env.PUENTE) await page.route(/\/mapa-red\/api\/buscar(\?.*)?$/, (rt) => {
            const rq = rt.request(), u = new URL(rq.url());
            execFile('php', [`${__dirname}/puente-rama.php`], { maxBuffer: 20e6 }, (err, out) => {
                try { const r = JSON.parse(out); rt.fulfill({ status: r.status, contentType: 'application/json', body: r.body }).catch(() => {}); }
                catch (e) { console.log('puente falló: ' + (err?.message || out).slice(0, 300)); rt.abort().catch(() => {}); }
            }).stdin.end(JSON.stringify({ metodo: rq.method(), uri: u.pathname + u.search, cuerpo: null }));
        });
        const foto = (n) => page.screenshot({ path: `${OUT}/${tag}-${n}.png` });
        // El ancho del árbol se cambia como una persona: arrastrando el separador.
        const anchoArbol = async (px) => {
            const s = await page.locator('#fullscreen-map .q-splitter__separator').first().boundingBox();
            const p = await page.locator('#fullscreen-map .q-splitter__before').first().boundingBox();
            await page.mouse.move(s.x + s.width / 2, s.y + 300);
            await page.mouse.down();
            await page.mouse.move(p.x + px, s.y + 300, { steps: 8 });
            await page.mouse.up();
            await page.waitForTimeout(1200);
        };
        try {
            await page.goto(`${base}/mapa-red`, { waitUntil: 'domcontentloaded', timeout: 150000 });
            await page.waitForSelector('.leaflet-container', { timeout: 150000 });
            await page.evaluate((t) => { document.documentElement.setAttribute('data-layout-mode', t); document.body.setAttribute('data-layout-mode', t); }, tema);
            await page.waitForTimeout(8000);
            await page.waitForSelector('.mapared-buscador-arbol input', { state: 'attached', timeout: 150000 });
            if (ANTES || process.env.SOLO_REALES) {
                await foto('1-normal');
                await reales(page, tag, foto);
                await ctx.close();
                continue;
            }
            await reales(page, tag, foto);
            const caja = page.locator('.mapared-buscador-arbol input').first();
            punto(`[${tag}] un solo cuadro`, (await page.locator('.buscador-mapa-red input').count()) === 1 && (await page.locator('.mapared-buscador-overlay, input[placeholder="Filtrar..."]').count()) === 0, 'cuadro en el árbol; sin filtro ni buscador del mapa');
            await foto('1-normal');
            const filas = page.locator('.buscador-mapa-red__item');
            const activo = () => page.evaluate(() => [...document.querySelectorAll('.buscador-mapa-red__item')].findIndex((e) => e.classList.contains('buscador-mapa-red__item--activo')));
            await caja.fill(CONSULTA);
            await filas.first().waitFor({ timeout: 20000 });
            const grupos = await page.locator('.buscador-mapa-red__grupo').allInnerTexts();
            punto(`[${tag}] resultados agrupados`, grupos.length > 0, `${await filas.count()} filas; ${grupos.join(', ')}`);
            punto(`[${tag}] primero resaltado`, (await activo()) === 0, `índice ${await activo()}`);
            await foto('2-resultados');
            await caja.press('ArrowDown');
            const abajo = await activo();
            await caja.press('ArrowUp');
            punto(`[${tag}] flechas`, abajo === 1 && (await activo()) === 0, `abajo=${abajo}, arriba=${await activo()}`);
            const nombre = (await filas.first().locator('.buscador-mapa-red__nombre').innerText()).trim();
            const centro = () => page.evaluate(() => document.querySelector('.leaflet-map-pane')?.style.transform + '|' + [...document.querySelectorAll('.leaflet-tile')].slice(0, 3).map((t) => t.getAttribute('src')).join());
            const antesCentro = await centro();
            await caja.press('Enter');
            await page.waitForTimeout(6000);
            const enArbol = await page.evaluate((n) => [...document.querySelectorAll('[id^="node-"]')].some((e) => e.textContent.includes(n.split(' · ').pop()) && e.getBoundingClientRect().height > 0), nombre);
            punto(`[${tag}] el árbol se abre hasta el nodo`, enArbol, nombre);
            punto(`[${tag}] el nodo queda marcado`, (await page.locator('.q-tree .q-checkbox__inner--truthy, .q-tree .q-checkbox__inner--indet').count()) > 0, `${await page.locator('.q-tree .q-checkbox__inner--truthy').count()} casillas marcadas`);
            punto(`[${tag}] el mapa se centra`, (await centro()) !== antesCentro, 'cambió la vista');
            punto(`[${tag}] sin globo fijo`, (await page.locator('.leaflet-popup').count()) === 0, `${await page.locator('.leaflet-popup').count()} globos`);
            await foto('3-elegido');
            await caja.fill('zzqxw-nada');
            const aviso = page.locator('.buscador-mapa-red__aviso', { hasText: 'Sin resultados' });
            const hay = await aviso.waitFor({ timeout: 20000 }).then(() => true).catch(() => false);
            punto(`[${tag}] sin resultados`, hay, hay ? await aviso.innerText() : 'no apareció');
            await foto('4-sin-resultados');
            await anchoArbol(220);
            await caja.click();
            await caja.fill(CONSULTA);
            await filas.first().waitFor({ timeout: 20000 });
            const medidas = await page.evaluate(() => {
                const p = document.querySelector('#fullscreen-map .q-splitter__before').getBoundingClientRect();
                const l = document.querySelector('.buscador-mapa-red__lista').getBoundingClientRect();
                const c = [...document.querySelectorAll('.buscador-mapa-red__camino')];
                return { panel: Math.round(p.width), lista: Math.round(l.width), cabe: l.right <= p.right + 1 && l.left >= p.left - 1, titulos: c.every((e) => e.title) };
            });
            punto(`[${tag}] angosto: no se sale`, medidas.cabe && medidas.titulos, JSON.stringify(medidas));
            await foto('5-angosto');
            await caja.fill('');
            await anchoArbol(0);
            const lupa = page.locator('.mapared-lupa-btn');
            punto(`[${tag}] plegado: aparece la lupa`, await lupa.isVisible(), 'lupa');
            await foto('6-plegado-lupa');
            await lupa.click();
            const enLupa = page.locator('.mapared-lupa-panel input').first();
            await enLupa.fill(CONSULTA);
            await page.locator('.mapared-lupa-panel .buscador-mapa-red__item').first().waitFor({ timeout: 20000 });
            punto(`[${tag}] la lupa abre el mismo cuadro`, (await page.locator('.mapared-lupa-panel .buscador-mapa-red__item--activo').count()) === 1, 'mismo componente, primero resaltado');
            await foto('7-plegado-resultados');
            await enLupa.press('Enter');
            await page.waitForTimeout(4000);
            punto(`[${tag}] al elegir se cierra la lupa`, (await page.locator('.mapared-lupa-panel').count()) === 0, 'panel cerrado');
            await foto('8-plegado-elegido');
        } catch (e) {
            punto(`[${tag}] recorrido completo`, false, e.message.split('\n')[0]);
            await foto('error').catch(() => {});
        }
        await ctx.close();
    }
    await browser.close();
    const f = res.filter((r) => !r.ok).length;
    fs.writeFileSync(`${OUT}/resultado-${ANTES ? 'antes' : 'despues'}.json`, JSON.stringify(res, null, 1));
    console.log(`\n${res.length} puntos: ${res.length - f} pasan, ${f} fallan${process.env.BUNDLE ? ' (paquete local)' : ''}`);
    process.exit(f ? 1 : 0);
})();
