// #2136 — /mapa-red: mide el arrastre del separador árbol/mapa (350 → 600 → 350 px).
// Uso: node deploy/circuito/medicion/arrastre-separador-2136.cjs [baseUrl]
//   BUNDLE=<app.js>  sirve ese paquete en lugar del publicado.   ETQ=antes|despues  carpeta de capturas.
//   CPU=4            frena la CPU del navegador (equipo lento).  TEMAS=light,dark
//   SESION=<storageState.json>  otra sesión (la compartida caduca; ver sesion-navegador.php).
// Requiere la sesión compartida del 80. Solo DEV. Solo lectura: se abortan las escrituras de la API.
const { chromium } = require('/var/www/megaisp/node_modules/playwright');
const fs = require('fs');
const SESION = process.env.SESION || '/home/meganet/circuito/sesion-80/prueba_admin.json';
const OUT = `/home/meganet/circuito/capturas-2136/${process.env.ETQ || 'antes'}`;
const base = process.argv[2] || 'http://192.168.105.11';
const CPU = Number(process.env.CPU || 1);
fs.mkdirSync(OUT, { recursive: true });

(async () => {
    const browser = await chromium.launch();
    for (const tema of (process.env.TEMAS || 'light,dark').split(',')) {
        const ctx = await browser.newContext({ storageState: SESION, viewport: { width: 1366, height: 800 } });
        const page = await ctx.newPage();
        await page.route('**/mapa-red/api/**', (rt) => {
            const q = rt.request();
            return q.method() === 'GET' || /\/layers\/configuration\/\d+$|preferencias|\/zona/.test(q.url()) ? rt.continue() : rt.abort();
        });
        if (process.env.BUNDLE) await page.route(/\/js\/app\.js(\?|$)/, (rt) => rt.fulfill({ path: process.env.BUNDLE, contentType: 'application/javascript' }));
        await page.goto(`${base}/mapa-red`, { waitUntil: 'domcontentloaded', timeout: 150000 });
        await page.evaluate((t) => { document.documentElement.setAttribute('data-layout-mode', t); document.body.setAttribute('data-layout-mode', t); }, tema);
        await page.waitForSelector('.leaflet-container', { timeout: 150000 });
        await page.waitForSelector('#fullscreen-map .q-splitter__before .q-tree__node', { timeout: 90000 });
        await page.waitForTimeout(8000);
        const cdp = await ctx.newCDPSession(page);
        await cdp.send('Performance.enable');
        if (CPU > 1) await cdp.send('Emulation.setCPUThrottlingRate', { rate: CPU });
        await page.evaluate(() => {
            const w = window;
            w.__m = { inv: 0, tareas: [], cuadros: [], mut: 0 };
            const proto = w.L?.Map?.prototype;
            if (proto) { const o = proto.invalidateSize; proto.invalidateSize = function (...a) { w.__m.inv++; return o.apply(this, a); }; }
            else w.__m.inv = null;
            new PerformanceObserver((l) => l.getEntries().forEach((e) => w.__m.tareas.push(Math.round(e.duration)))).observe({ type: 'longtask' });
            // Un re-render deja un subTree nuevo en la instancia: se compara contra la foto previa.
            w.__instancias = () => {
                const mapa = new Map();
                // Vue de producción no expone la instancia en cada elemento: se baja desde la raíz de la app.
                // La pantalla tiene varias apps (barra, flotantes, contenido): se recorren todas.
                const raices = [...document.querySelectorAll('body, body *')].filter((e) => e.__vue_app__ && e._vnode?.component);
                const visita = (vn) => {
                    if (!vn || typeof vn !== 'object') return;
                    if (Array.isArray(vn)) return vn.forEach(visita);
                    if (vn.component) { const c = vn.component; mapa.set(c, c.subTree); return visita(c.subTree); }
                    if (vn.suspense) return visita(vn.suspense.activeBranch);
                    visita(vn.children);
                };
                raices.forEach((e) => visita(e._vnode));
                return mapa;
            };
            w.__renders = (previa) => {
                const r = {};
                for (const [c, arbol] of w.__instancias()) {
                    if (previa.has(c) && previa.get(c) === arbol) continue;
                    const n = c.type.name || c.type.__name || c.type.__file?.split('/').pop() || 'anon';
                    r[n] = (r[n] || 0) + 1;
                }
                return r;
            };
        });
        const sep = await page.locator('#fullscreen-map > .q-splitter > .q-splitter__separator').boundingBox();
        const x0 = sep.x + sep.width / 2, y = sep.y + sep.height / 2;
        const estado = () => page.evaluate(() => {
            const w = (s) => Math.round(document.querySelector(s).getBoundingClientRect().width);
            const mapa = document.querySelector('#map');
            const teselas = [...mapa.querySelectorAll('.leaflet-tile')].map((t) => t.getBoundingClientRect().right);
            return { arbol: w('#fullscreen-map .q-splitter__before'), mapa: w('#map'),
                nodosDom: document.getElementsByTagName('*').length,
                sinTesela: Math.max(0, Math.round(mapa.getBoundingClientRect().right - Math.max(0, ...teselas))) };
        });
        const inicio = await estado();
        await page.screenshot({ path: `${OUT}/${tema}-350.png` });
        const metricas = async () => Object.fromEntries((await cdp.send('Performance.getMetrics')).metrics.map((m) => [m.name, m.value]));
        await page.mouse.move(x0, y);
        await page.mouse.down();
        await page.evaluate(() => {
            const w = window;
            w.__previa = w.__instancias();
            w.__m.tareas.length = 0; w.__m.inv = w.__m.inv === null ? null : 0; w.__m.cuadros.length = 0;
            w.__mo = new MutationObserver((l) => (w.__m.mut += l.length));
            w.__mo.observe(document.querySelector('#fullscreen-map'), { subtree: true, childList: true, attributes: true, characterData: true });
            let ant = performance.now(); w.__vivo = true;
            const paso = (t) => { w.__m.cuadros.push(t - ant); ant = t; if (w.__vivo) requestAnimationFrame(paso); };
            requestAnimationFrame(paso);
        });
        const m0 = await metricas();
        const t0 = Date.now();
        const mover = async (de, a) => {
            for (let i = 1; i <= 50; i++) { await page.mouse.move(de + ((a - de) * i) / 50, y); await page.waitForTimeout(16); }
        };
        await mover(x0, x0 + 250);
        await mover(x0 + 250, x0);
        await mover(x0, x0 + 250);
        const durante = await page.evaluate(() => { window.__vivo = false; window.__mo.disconnect(); return { ...window.__m, renders: window.__renders(window.__previa) }; });
        const ms = Date.now() - t0;
        const m1 = await metricas();
        await page.evaluate(() => { window.__previa = window.__instancias(); window.__m.tareas.length = 0; if (window.__m.inv !== null) window.__m.inv = 0; });
        await page.mouse.up();
        await page.waitForTimeout(2500);
        const soltar = await page.evaluate(() => ({ inv: window.__m.inv, tareas: [...window.__m.tareas], renders: window.__renders(window.__previa) }));
        const fin = await estado();
        await page.screenshot({ path: `${OUT}/${tema}-600.png` });
        const d = (k) => Math.round((m1[k] - m0[k]) * 1000);
        const c = durante.cuadros.slice(1).sort((a, b) => a - b);
        console.log(JSON.stringify({ tema, cpu: CPU, inicio, fin,
            arrastre: { movimientos: 150, ms, cuadros: c.length, fps: +(c.length / (c.reduce((s, v) => s + v, 0) / 1000)).toFixed(1),
                p95ms: Math.round(c[Math.floor(c.length * 0.95)]), maxms: Math.round(c[c.length - 1]),
                tareasLargas: durante.tareas.length, tareasMs: durante.tareas.reduce((s, v) => s + v, 0),
                layouts: m1.LayoutCount - m0.LayoutCount, layoutMs: d('LayoutDuration'), estiloMs: d('RecalcStyleDuration'),
                scriptMs: d('ScriptDuration'), tareaMs: d('TaskDuration'),
                mutaciones: durante.mut, invalidateSize: durante.inv, renders: durante.renders },
            alSoltar: soltar }));
        await ctx.close();
    }
    await browser.close();
})();
