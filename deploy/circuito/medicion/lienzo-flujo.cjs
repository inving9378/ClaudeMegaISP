// #2035 — Medición del flujo normal de «Configurar site»: abrir (aterriza en Información) → «Dispositivos y
// conexiones» → Información → Dispositivos → cerrar y reabrir. Exige cuarto visible, equipos en vista y cero errores de Vue.
// Uso: node deploy/circuito/medicion/lienzo-flujo.cjs <layerIdDelSite> [baseUrl]
//   BUNDLE=<ruta a app.js>  sirve ese paquete en lugar del publicado (medir una rama antes de mezclarla).
//   ANCHOS=1366  TEMAS=light  recortan la matriz (por omisión, los dos anchos y los dos temas).
// Requiere la sesión compartida del 80 (prueba_admin). Solo DEV. Solo lectura: se abortan las escrituras de la API
// (salvo la carga de configuración y las preferencias).
const { chromium } = require('/var/www/megaisp/node_modules/playwright');
const fs = require('fs');
const SESION = '/home/meganet/circuito/sesion-80/prueba_admin.json';
const OUT = '/home/meganet/circuito/capturas-lienzo-flujo';
const BUNDLE = process.env.BUNDLE || null;
const ANCHOS = (process.env.ANCHOS || '1366,1920').split(',').map(Number);
const TEMAS = (process.env.TEMAS || 'light,dark').split(',');
const site = process.argv[2];
const base = process.argv[3] || 'http://192.168.105.11';
if (!site) { console.error('Falta el id del site'); process.exit(2); }
fs.mkdirSync(OUT, { recursive: true });
const res = [];
const punto = (n, ok, det) => { res.push({ n, ok, det }); console.log(`${ok ? 'PASA ' : 'FALLA '} ${n} — ${det}`); };

// El build del 80 borra console.*: los errores de Vue se capturan con errorHandler en todas las apps.
const capturarErrores = () => {
    window.__vueErr = [];
    window.__apps = 0;
    const vistas = new WeakSet();
    setInterval(() => document.querySelectorAll('[data-v-app]').forEach((el) => {
        const app = el.__vue_app__;
        if (!app || vistas.has(app)) return;
        vistas.add(app);
        window.__apps++;
        app.config.errorHandler = (err, inst, info) => window.__vueErr.push(`${(err && err.message) || err} [${info}]`.slice(0, 200));
        app.config.warnHandler = (msg) => { if (/Teleport|Unhandled error/i.test(msg)) window.__vueErr.push(msg.slice(0, 200)); };
    }), 20);
};

const medir = () => {
    const caja = document.querySelector('.mr-zoom-caja')?.getBoundingClientRect();
    const enVista = (e) => {
        const r = e.getBoundingClientRect();
        return !!caja && r.width > 0 && r.height > 0 && r.right > Math.max(0, caja.left) && r.left < Math.min(innerWidth, caja.right)
            && r.bottom > Math.max(0, caja.top) && r.top < Math.min(innerHeight, caja.bottom);
    };
    const cuarto = document.querySelector('.mr-cuarto');
    const equipos = [...document.querySelectorAll('.mr-equipo')];
    const ws = document.querySelector('.map-workspace-container');
    return { cuarto: !!cuarto && enVista(cuarto), equipos: equipos.length, enVista: equipos.filter(enVista).length, transform: ws?.style?.transform || '' };
};

(async () => {
    const browser = await chromium.launch();
    for (const w of ANCHOS) for (const tema of TEMAS) {
        const tag = `${w}-${tema}`;
        const ctx = await browser.newContext({ storageState: SESION, viewport: { width: w, height: 800 } });
        await ctx.addInitScript(capturarErrores);
        const page = await ctx.newPage();
        const errores = [];
        page.on('pageerror', (e) => errores.push(e.message.slice(0, 200)));
        await page.route('**/mapa-red/api/**', (rt) => {
            const q = rt.request();
            return q.method() === 'GET' || /\/layers\/configuration\/\d+$|preferencias/.test(q.url()) ? rt.continue() : rt.abort();
        });
        if (BUNDLE) await page.route(/\/js\/app\.js(\?|$)/, (rt) => rt.fulfill({ path: BUNDLE, contentType: 'application/javascript' }));
        let vistos = 0;
        const paso = async (nombre) => {
            // espera a que el lienzo se vea (o se agote el plazo) y deja asentar el encuadre
            // #2050: el lienzo se monta hasta la primera entrada a «Dispositivos y conexiones»
            await page.waitForSelector('.mr-equipo', { state: 'attached', timeout: 150000 });
            await page.locator('.mr-cuarto').first().waitFor({ state: 'visible', timeout: 15000 }).catch(() => {});
            await page.waitForTimeout(2000);
            const m = await page.evaluate(medir);
            const todos = [...(await page.evaluate(() => window.__vueErr)), ...errores];
            const nuevos = todos.slice(vistos);
            vistos = todos.length;
            punto(`[${tag}] ${nombre}: cuarto visible`, m.cuarto, m.transform || 'sin transform');
            punto(`[${tag}] ${nombre}: equipos en vista`, m.enVista > 0, `${m.enVista} de ${m.equipos}`);
            punto(`[${tag}] ${nombre}: cero errores de Vue`, nuevos.length === 0, nuevos.length ? `${nuevos.length}: ${[...new Set(nuevos)].slice(0, 3).join(' | ')}` : 'ninguno');
            await page.screenshot({ path: `${OUT}/${tag}-${nombre.replace(/\W+/g, '_')}.png` });
        };
        const pestana = (texto) => page.locator('.mr-pestanas .q-tab', { hasText: texto }).first().click();
        const cargado = async () => {
            await page.waitForSelector('.mr-pestanas', { state: 'visible', timeout: 150000 });
            await page.waitForTimeout(2000);
        };
        // Reabre como lo hace una persona: «Mostrar en el mapa» en la ficha → clic derecho en el marcador → «Configurar».
        const reabrir = async () => {
            await page.locator('.element-side-panel .mr-fn-mostrar').click({ timeout: 30000 });
            await page.waitForTimeout(4000);
            // El marcador se pinta en canvas: el site queda centrado y la punta del icono en el centro; se prueba sobre él.
            const puntos = await page.evaluate(() => {
                const r = [...document.querySelectorAll('.leaflet-container')].map((e) => e.getBoundingClientRect())
                    .sort((a, b) => b.width * b.height - a.width * a.height)[0];
                const cx = r.left + r.width / 2, cy = r.top + r.height / 2;
                return [[-10, -18], [0, -18], [0, -8], [-8, -28], [0, 0]].map(([dx, dy]) => ({ x: cx + dx, y: cy + dy }));
            });
            for (const p of puntos) {
                await page.mouse.click(p.x, p.y, { button: 'right' });
                const item = page.locator('.leaflet-contextmenu-item:visible', { hasText: 'Configurar' }).first();
                if (!(await item.waitFor({ timeout: 3000 }).then(() => true).catch(() => false))) continue;
                await item.click();
                const titulo = await page.locator('.mr-cabecera__titulo', { hasText: 'Configurar site' })
                    .waitFor({ timeout: 10000 }).then(() => true).catch(() => false);
                if (titulo) return;
                await page.keyboard.press('Escape');
            }
            throw new Error(`no se pudo reabrir desde el marcador del mapa`);
        };
        try {
            await page.goto(`${base}/mapa-red?nodo=network:${site}&abrir=configuracion`, { waitUntil: 'domcontentloaded', timeout: 150000 });
            await page.evaluate((t) => { document.documentElement.setAttribute('data-layout-mode', t); document.body.setAttribute('data-layout-mode', t); }, tema);
            await cargado();
            const activa = (await page.locator('.mr-pestanas .q-tab--active').innerText()).trim();
            punto(`[${tag}] aterriza en Información`, /Informaci/i.test(activa), activa);
            punto(`[${tag}] la barra no se ve en Información`, !(await page.locator('.mr-herramientas').isVisible()), 'mr-herramientas');
            await pestana('Dispositivos y conexiones');
            await paso('1 Dispositivos');
            await pestana('Información');
            await page.waitForTimeout(1000);
            await pestana('Dispositivos y conexiones');
            await paso('2 Dispositivos otra vez');
            await page.locator('.mr-cabecera__titulo button').last().click();
            await page.waitForSelector('.mr-pestanas', { state: 'hidden', timeout: 15000 });
            await page.waitForTimeout(1000);
            await reabrir();
            await cargado();
            await pestana('Dispositivos y conexiones');
            await paso('3 reabierto');
        } catch (e) {
            punto(`[${tag}] recorrido completo`, false, e.message.split('\n')[0]);
        }
        await ctx.close();
    }
    await browser.close();
    const f = res.filter((r) => !r.ok).length;
    fs.writeFileSync(`${OUT}/resultado.json`, JSON.stringify(res, null, 1));
    console.log(`\n${res.length} puntos: ${res.length - f} pasan, ${f} fallan${BUNDLE ? ' (paquete local)' : ''}`);
    process.exit(f ? 1 : 0);
})();
