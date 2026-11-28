// #2054 — el número del puerto nunca queda tapado en «Configurar site › Dispositivos y conexiones».
// Por cada puerto con cable: elementFromPoint en el centro del número debe caer en el puerto; ni el trazo, ni el
// punto de llegada, ni la pestaña, ni la lámpara cruzan el número. Capturas de la ODF y la OLT.
// Uso: node deploy/circuito/medicion/numero-puerto.cjs <layerIdDelSite> [baseUrl]
//   JS_DIR=<ruta a public/js compilado>  sirve ese paquete en lugar del publicado (sin JS_DIR = «antes»).
//   OUT=<carpeta>  PREFIJO=antes|despues  ANCHOS / TEMAS recortan la matriz.
// Requiere la sesión compartida del 80. Solo DEV. Solo lectura: se abortan las escrituras de la API.
const { chromium } = require('/var/www/megaisp/node_modules/playwright');
const fs = require('fs');
const path = require('path');
const SESION = '/home/meganet/circuito/sesion-80/prueba_admin.json';
const OUT = process.env.OUT || '/home/meganet/circuito/capturas-numero-puerto';
const JS_DIR = process.env.JS_DIR || null;
const PREFIJO = process.env.PREFIJO || (JS_DIR ? 'despues' : 'antes');
const ANCHOS = (process.env.ANCHOS || '1366,1920').split(',').map(Number);
const TEMAS = (process.env.TEMAS || 'light,dark').split(',');
const site = process.argv[2];
const base = process.argv[3] || 'http://192.168.105.11';
if (!site) { console.error('Falta el id del site'); process.exit(2); }
fs.mkdirSync(OUT, { recursive: true });
const res = [];
const punto = (n, ok, det) => { res.push({ n, ok, det }); console.log(`${ok ? 'PASA ' : 'FALLA '} ${n} — ${det}`); };

// Corre dentro de la página: todo en píxeles de pantalla.
const medir = () => {
    const cruza = (a, b) => a.left < b.right && a.right > b.left && a.top < b.bottom && a.bottom > b.top;
    // Caja de la «tinta» del número: el alto de la línea sin los márgenes de la fuente (≈74 %).
    const tinta = (el) => {
        const g = document.createRange();
        g.selectNodeContents(el);
        const r = g.getBoundingClientRect();
        const m = r.height * 0.13;
        return { left: r.left + 0.5, right: r.right - 0.5, top: r.top + m, bottom: r.bottom - m, h: r.height };
    };
    const puertos = [...document.querySelectorAll('.mr-puerto')].filter((p) => p.getBoundingClientRect().width > 0);
    const nums = puertos.map((p) => ({ p, num: p.querySelector('.mr-puerto__num') })).filter((x) => x.num && getComputedStyle(x.num).display !== 'none')
        .map((x) => ({ ...x, r: x.p.getBoundingClientRect(), t: tinta(x.num) }));
    // Obstáculos dibujados: tramos del trazo, puntos de llegada y pestañas.
    const obst = [];
    const agrega = (sel, fn) => document.querySelectorAll(sel).forEach((path) => {
        const m = path.getScreenCTM();
        if (!m) return;
        const aPant = (x, y) => ({ x: m.a * x + m.c * y + m.e, y: m.b * x + m.d * y + m.f });
        fn(path.getAttribute('d') || '', aPant, m.a);
    });
    const caja = (a, b, r) => ({ left: Math.min(a.x, b.x) - r, right: Math.max(a.x, b.x) + r, top: Math.min(a.y, b.y) - r, bottom: Math.max(a.y, b.y) + r });
    // El trazo son solo tramos rectos en ángulo («M x,y L x,y …»).
    agrega('.mr-cable:not(.mr-cable--sel):not(.mr-cable--fija) .mr-cable__contorno', (d, aPant, k) => {
        d.split('M').filter(Boolean).forEach((sub) => {
            const pts = sub.split('L').map((s) => s.trim().split(/[ ,]+/).map(Number));
            for (let i = 1; i < pts.length; i++) obst.push({ tipo: 'trazo', ...caja(aPant(...pts[i - 1]), aPant(...pts[i]), 1.25 * k) });
        });
    });
    agrega('.mr-cable:not(.mr-cable--sel) .mr-cable__puntos-borde', (d, aPant, k) => {
        for (const g of d.matchAll(/M\s*(-?[\d.]+)[ ,]+(-?[\d.]+)\s*h0/g)) obst.push({ tipo: 'punto', ...caja(aPant(+g[1], +g[2]), aPant(+g[1], +g[2]), 4.5 * k) });
    });
    agrega('.mr-cable__pestana', (d, aPant) => {
        d.split(/[Zz]/).filter((s) => s.trim()).forEach((sub) => {
            const n = (sub.match(/-?[\d.]+/g) || []).map(Number);
            const ps = [];
            for (let i = 0; i + 1 < n.length; i += 2) ps.push(aPant(n[i], n[i + 1]));
            if (ps.length) obst.push({ tipo: 'pestaña', left: Math.min(...ps.map((p) => p.x)), right: Math.max(...ps.map((p) => p.x)), top: Math.min(...ps.map((p) => p.y)), bottom: Math.max(...ps.map((p) => p.y)) });
        });
    });
    const out = { puertos: nums.length, ocupados: 0, tapados: [], recortados: [], enVista: 0, ocultosAlPuntero: [], lampara: [], fuera: [], minFraccion: 9, maxFraccion: 0, obstaculos: {} };
    obst.forEach((o) => (out.obstaculos[o.tipo] = (out.obstaculos[o.tipo] || 0) + 1));
    for (const x of nums) {
        const nombre = `${x.p.id} «${x.num.textContent.trim()}»`;
        const ocupado = x.p.classList.contains('mr-puerto--ocupado');
        if (ocupado) out.ocupados++;
        const frac = parseFloat(getComputedStyle(x.num).fontSize) / x.p.offsetHeight;
        out.minFraccion = Math.min(out.minFraccion, frac);
        out.maxFraccion = Math.max(out.maxFraccion, frac);
        // Solo la parte del número a la vista: lo recortado por el cuerpo del equipo no se lee ni se «tapa».
        const marco = x.p.closest('.mr-placa-equipo__cuerpo')?.getBoundingClientRect();
        const visto = marco ? { left: Math.max(x.t.left, marco.left), right: Math.min(x.t.right, marco.right), top: Math.max(x.t.top, marco.top), bottom: Math.min(x.t.bottom, marco.bottom) } : x.t;
        if (marco && (x.t.left < marco.left - 0.5 || x.t.right > marco.right + 0.5)) out.recortados.push(nombre);
        const enc = visto.left < visto.right && visto.top < visto.bottom ? obst.filter((o) => cruza(o, visto)) : [];
        if (enc.length) out.tapados.push(`${nombre}: ${[...new Set(enc.map((o) => o.tipo))].join('+')}`);
        const l = x.p.querySelector('.mr-puerto__lampara');
        if (l && getComputedStyle(l).display !== 'none' && cruza(l.getBoundingClientRect(), x.t)) out.lampara.push(nombre);
        const w = x.num.getBoundingClientRect();
        if (w.left < x.r.left - 0.5 || w.right > x.r.right + 0.5 || x.t.top < x.r.top - 0.5 || x.t.bottom > x.r.bottom + 0.5) out.fuera.push(nombre);
        const hit = document.elementFromPoint((x.t.left + x.t.right) / 2, (x.t.top + x.t.bottom) / 2);
        const cuerpo = x.p.closest('.mr-placa-equipo__cuerpo')?.getBoundingClientRect();
        const caja2 = document.querySelector('.mr-zoom-caja').getBoundingClientRect();
        const cx = (x.t.left + x.t.right) / 2, cy = (x.t.top + x.t.bottom) / 2;
        const dentro = (r) => r && cx > r.left && cx < r.right && cy > r.top && cy < r.bottom;
        // Solo cuenta lo que está a la vista y lo que tapa es el dibujo de cables (no barras ni minimapa flotantes).
        if (hit && dentro(cuerpo) && dentro(caja2) && cx < innerWidth && cy < innerHeight) {
            if (x.p.contains(hit)) out.enVista++;
            else if (hit.closest('.map-connections-overlay, .mr-rej__capa')) { out.enVista++; out.ocultosAlPuntero.push(`${nombre}: ${hit.getAttribute('class')}`); }
        }
    }
    return out;
};

(async () => {
    const browser = await chromium.launch();
    for (const w of ANCHOS) for (const tema of TEMAS) {
        const tag = `${w}-${tema}`;
        const ctx = await browser.newContext({ storageState: SESION, viewport: { width: w, height: w > 1600 ? 1080 : 768 }, deviceScaleFactor: 2 });
        const page = await ctx.newPage();
        const errores = [];
        page.on('pageerror', (e) => errores.push(e.message.slice(0, 160)));
        await page.route('**/mapa-red/api/**', (rt) => {
            const q = rt.request();
            return q.method() === 'GET' || /\/layers\/configuration\/\d+$|preferencias/.test(q.url()) ? rt.continue() : rt.abort();
        });
        if (JS_DIR) await page.route(/\/js\/[^?]+\.js(\?|$)/, (rt) => {
            const f = path.join(JS_DIR, new URL(rt.request().url()).pathname.replace(/^\/js\//, ''));
            return fs.existsSync(f) ? rt.fulfill({ path: f, contentType: 'application/javascript' }) : rt.continue();
        });
        try {
            await page.goto(`${base}/mapa-red?nodo=network:${site}&abrir=configuracion`, { waitUntil: 'domcontentloaded', timeout: 200000 });
            await page.evaluate((t) => { document.documentElement.setAttribute('data-layout-mode', t); document.body.setAttribute('data-layout-mode', t); }, tema);
            await page.waitForSelector('.mr-pestanas', { state: 'visible', timeout: 200000 });
            await page.locator('.mr-pestanas .q-tab', { hasText: 'Dispositivos y conexiones' }).first().click();
            await page.waitForSelector('.mr-puerto', { state: 'attached', timeout: 200000 });
            await page.waitForTimeout(3000);
            await page.locator('.mr-btn-ver').click();
            await page.waitForSelector('.mr-cable__trazo[d^="M"]', { state: 'attached', timeout: 200000 });
            await page.locator('.mr-zoom-pct').dblclick();
            await page.waitForTimeout(4000);
            // Centra un equipo en la parte visible del lienzo (solo mueve el dibujo, no guarda nada).
            const centrar = (tipo) => page.evaluate((t) => {
                const ws = document.querySelector('.map-workspace-container');
                ws.style.translate = '0px 0px';
                const eqs = [...document.querySelectorAll(`.mr-placa-equipo[id^="${t}-"]`)];
                const cables = (e) => e.querySelectorAll('.mr-puerto--ocupado').length;
                const eq = eqs.sort((a, b) => cables(b) - cables(a))[0];
                if (!eq) return null;
                const c = document.querySelector('.mr-zoom-caja').getBoundingClientRect();
                const r = eq.getBoundingClientRect();
                const visTop = Math.max(0, c.top), visBottom = Math.min(innerHeight, c.bottom);
                // La ODF alta se encuadra en sus últimas filas (donde está el buffer 6 y siguientes).
                const alto = Math.min(r.height, visBottom - visTop - 40);
                ws.style.translate = `${Math.round((c.left + c.right) / 2 - (r.left + r.width / 2))}px ${Math.round((visTop + visBottom) / 2 - (r.top + alto / 2))}px`;
                return { id: eq.id, ocupados: cables(eq) };
            }, tipo);
            for (const tipo of ['organizer', 'olt', 'switch', 'router']) {
                const eq = await centrar(tipo);
                if (!eq) { punto(`[${tag}] ${tipo}`, true, 'el site no tiene este tipo en un rack (no medido)'); continue; }
                await page.mouse.move(2, 2);
                await page.waitForTimeout(1500);
                const m = await page.evaluate(medir);
                if (tipo === 'organizer') {
                    punto(`[${tag}] sin trazo, punto ni pestaña sobre números (${m.puertos} puertos, ${m.ocupados} ocupados)`, !m.tapados.length, m.tapados.length ? `${m.tapados.length}: ${m.tapados.slice(0, 5).join(' | ')}` : JSON.stringify(m.obstaculos));
                    punto(`[${tag}] números recortados por el ancho de su equipo (informativo)`, true, `${m.recortados.length} ${m.recortados.slice(0, 4).join(' | ')}`);
                    punto(`[${tag}] la lámpara no pisa el número`, !m.lampara.length, `${m.lampara.length} ${m.lampara.slice(0, 4).join(' | ')}`);
                    punto(`[${tag}] el número cabe en su puerto`, !m.fuera.length, `${m.fuera.length} ${m.fuera.slice(0, 4).join(' | ')}`);
                    punto(`[${tag}] tamaño del número / alto del puerto`, true, `${m.minFraccion.toFixed(2)} a ${m.maxFraccion.toFixed(2)}`);
                }
                punto(`[${tag}] ${tipo}: en el centro del número responde el puerto`, !m.ocultosAlPuntero.length, `${m.enVista} a la vista; tapados ${m.ocultosAlPuntero.length} ${m.ocultosAlPuntero.slice(0, 3).join(' | ')}`);
                const clip = await page.evaluate((id) => {
                    const r = document.getElementById(id).getBoundingClientRect();
                    const x = Math.max(0, r.left - 12), y = Math.max(0, r.top - 8);
                    return { x, y, width: Math.min(innerWidth - x, r.width + 24), height: Math.min(innerHeight - y, r.height + 28) };
                }, eq.id);
                await page.screenshot({ path: `${OUT}/${PREFIJO}-${tag}-${tipo}.png`, clip, timeout: 60000 });
            }
            punto(`[${tag}] sin errores de página`, !errores.length, errores.slice(0, 3).join(' | ') || 'ninguno');
        } catch (e) {
            punto(`[${tag}] recorrido completo`, false, e.message.split('\n')[0]);
            await page.screenshot({ path: `${OUT}/${PREFIJO}-${tag}-error.png` }).catch(() => {});
        }
        await ctx.close();
    }
    await browser.close();
    const f = res.filter((r) => !r.ok).length;
    fs.writeFileSync(`${OUT}/resultado-${PREFIJO}.json`, JSON.stringify(res, null, 1));
    console.log(`\n${res.length} puntos: ${res.length - f} pasan, ${f} fallan (${PREFIJO})`);
    process.exit(f ? 1 : 0);
})();
