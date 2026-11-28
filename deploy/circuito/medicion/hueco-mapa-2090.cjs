// #2090 — /mapa-red: el árbol monta sin hueco, los botones no tapan el zoom, el mapa llega al pie, el crédito libra
// los botones flotantes y el menú marca Mapas (no Desarrollador).
// Uso: node deploy/circuito/medicion/hueco-mapa-2090.cjs [baseUrl]
//   BUNDLE=<app.js>   sirve ese paquete en lugar del publicado.
//   RAMA=1            aplica en la página los cambios de Blade de este árbol (rama sin mezclar).
//   RUTA=<id>         enciende esa ruta (p. ej. olt-port-out-4086) y captura el cuadro «Rutas encendidas».
//   SITE=<layerId>    site de la ruta de RUTA. ANCHOS / TEMAS recortan la matriz.
// Requiere la sesión compartida del 80. Solo DEV. Solo lectura: se abortan las escrituras de la API.
const { chromium } = require('/var/www/megaisp/node_modules/playwright');
const fs = require('fs');
const SESION = process.env.SESION || '/home/meganet/circuito/sesion-80/prueba_admin.json';
const OUT = '/home/meganet/circuito/capturas-hueco-mapa/despues';
const base = process.argv[2] || 'http://192.168.105.11';
fs.mkdirSync(OUT, { recursive: true });
const res = [];
const punto = (n, ok, det) => { res.push({ n, ok, det }); console.log(`${ok ? 'PASA ' : 'FALLA '} ${n} — ${det}`); };
const leer = (f) => fs.readFileSync(`${__dirname}/../../../${f}`, 'utf8');

// Los tres cambios de Blade, puestos sobre el HTML que sirve el 80.
const conBlade = (html) => {
    const css = /<style>[\s\S]*?<\/style>/.exec(leer('app/Modules/Core/Layout/views/sidebar.blade.php'))[0];
    const js = /var ruta = new URL[\s\S]*?\$\(this\)\.addClass\('active'\); /.exec(leer('app/Modules/Core/Layout/views/vendor-scripts.blade.php'))[0];
    return html
        .replace(/(<a href="[^"]*\/mapas\/?")>/, '$1 class="link-mapas" data-activo-en="/mapa-red">')
        .replace(/\$\('#sidebar-menu a'\)\.each\(function \(\) \{\s*if \(this\.href === cur\) \{\s*\$\(this\)\.addClass\('active'\); /,
            () => js)
        .replace('</body>', () => `${css}</body>`);
};

(async () => {
    const browser = await chromium.launch();
    for (const w of (process.env.ANCHOS || '1366,1920').split(',').map(Number)) for (const tema of (process.env.TEMAS || 'light,dark').split(',')) {
        const tag = `${w}-${tema}`;
        const alto = w === 1920 ? 1080 : 800;
        const ctx = await browser.newContext({ storageState: SESION, viewport: { width: w, height: alto } });
        const page = await ctx.newPage();
        await page.route('**/mapa-red/api/**', (rt) => {
            const q = rt.request();
            return q.method() === 'GET' || /\/layers\/configuration\/\d+$|preferencias|\/zona/.test(q.url()) ? rt.continue() : rt.abort();
        });
        if (process.env.BUNDLE) await page.route(/\/js\/app\.js(\?|$)/, (rt) => rt.fulfill({ path: process.env.BUNDLE, contentType: 'application/javascript' }));
        if (process.env.RAMA) await page.route(/\/mapa-red(\?.*)?$/, async (rt) => {
            const r = await rt.fetch({ timeout: 150000 });
            await rt.fulfill({ response: r, body: conBlade(await r.text()) });
        });
        if (process.env.RUTA) await page.addInitScript(([id, s]) => {
            document.addEventListener('DOMContentLoaded', () => {
                const u = document.querySelector('meta[name="user-id"]')?.content || 'anon';
                localStorage.setItem(`mapared-rutas-fijas:${u}:${s}`, JSON.stringify([id]));
            });
        }, [process.env.RUTA, process.env.SITE || '0']);
        try {
            await page.goto(`${base}/mapa-red`, { waitUntil: 'domcontentloaded', timeout: 150000 });
            await page.evaluate((t) => { document.documentElement.setAttribute('data-layout-mode', t); document.body.setAttribute('data-layout-mode', t); }, tema);
            await page.waitForSelector('.leaflet-container', { timeout: 150000 });
            await page.waitForSelector('#fullscreen-map .q-splitter__before .q-tree__node', { timeout: 90000 }).catch(() => {});
            await page.waitForTimeout(6000);
            const m = await page.evaluate(() => {
                const caja = (e) => e?.getBoundingClientRect();
                const cruza = (a, b) => a.left < b.right && b.left < a.right && a.top < b.bottom && b.top < a.bottom;
                const panel = document.querySelector('#fullscreen-map .q-splitter__before');
                const zoom = caja(document.querySelector('#map .leaflet-control-zoom'));
                const botones = ['.arbol-grupos > .q-btn, .arbol-grupos > button', '.mapared-recientes-btn', '.mapared-lupa-btn']
                    .map((s) => document.querySelector(s)).filter(Boolean);
                const barra = [...document.querySelectorAll('#map .leaflet-top a, #map .leaflet-top button')].filter((e) => e.offsetParent);
                const tapados = botones.filter((b) => barra.some((x) => !b.contains(x) && cruza(caja(b), caja(x)))).map((b) => b.className.slice(0, 40));
                const credito = document.querySelector('.footer .text-sm-end');
                let tapado = [];
                if (credito) {
                    const rg = document.createRange();
                    rg.selectNodeContents(credito);
                    const r = rg.getBoundingClientRect();
                    tapado = [0.05, 0.5, 0.95].map((f) => document.elementFromPoint(r.left + r.width * f, r.top + r.height / 2))
                        .filter((e) => e && !e.closest('.footer')).map((e) => e.className?.toString().slice(0, 40) || e.tagName);
                }
                const activo = (s) => {
                    const a = document.querySelector(s);
                    if (!a) return null;
                    const c = getComputedStyle(a);
                    return { activo: a.classList.contains('active'), fondo: c.backgroundColor, borde: c.borderLeftColor };
                };
                return {
                    nodos: panel?.querySelectorAll('.q-tree__node').length ?? 0,
                    panel: Math.round(caja(panel)?.width ?? 0),
                    zoom: !!zoom, tapados,
                    mapa: Math.round(caja(document.querySelector('#map'))?.bottom ?? 0),
                    pie: Math.round(caja(document.querySelector('.footer'))?.top ?? 0),
                    credito: tapado,
                    mapas: activo('#side-menu a.link-mapas'),
                    dev: activo('#side-menu a.link-desarrollador'),
                    rutas: document.querySelector('.mapared-rutas-enc')?.innerText.replace(/\s+/g, ' ') ?? null,
                };
            });
            punto(`[${tag}] el árbol monta`, m.nodos > 0, `${m.nodos} nodos, panel de ${m.panel} px`);
            punto(`[${tag}] los botones no tapan el zoom ni la barra`, m.zoom && !m.tapados.length, m.tapados.join(' | ') || 'libres');
            punto(`[${tag}] el mapa llega al pie`, Math.abs(m.pie - m.mapa) <= 4, `mapa ${m.mapa}, pie ${m.pie}`);
            punto(`[${tag}] el crédito libra los flotantes`, !m.credito.length, m.credito.join(' | ') || 'visible');
            punto(`[${tag}] Mapas marcado`, !!m.mapas?.activo, JSON.stringify(m.mapas));
            punto(`[${tag}] Desarrollador sin marca`, !m.dev || (!m.dev.activo && /, 0\)$/.test(m.dev.borde)), JSON.stringify(m.dev));
            if (process.env.RUTA) punto(`[${tag}] cuadro de rutas`, !!m.rutas, m.rutas ?? 'sin cuadro');
        } catch (e) {
            punto(`[${tag}] recorrido completo`, false, e.message.split('\n')[0]);
        }
        await page.screenshot({ path: `${OUT}/${tag}.png` }).catch(() => {});
        await ctx.close();
    }
    await browser.close();
    const f = res.filter((r) => !r.ok).length;
    console.log(`\n${res.length} puntos: ${res.length - f} pasan, ${f} fallan`);
    process.exit(f ? 1 : 0);
})();
