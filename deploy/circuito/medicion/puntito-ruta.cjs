// #2053 — el puntito del puerto es el control de la ruta: doble clic / Enter en «Información» → «Dispositivos y
// conexiones», mismo estado en todos sus puertos, aviso en un switch y ninguna banderita «Encender».
// Uso: node deploy/circuito/medicion/puntito-ruta.cjs <layerIdDelSite> [baseUrl]
//   BUNDLE=<ruta a app.js>  sirve ese paquete en lugar del publicado. ANCHOS / TEMAS recortan la matriz.
// Requiere la sesión compartida del 80. Solo DEV. Solo lectura: se abortan las escrituras de la API.
// Las rutas viven en el localStorage del navegador de la prueba: al cerrarlo no queda ninguna encendida.
const { chromium } = require('/var/www/megaisp/node_modules/playwright');
const fs = require('fs');
const SESION = '/home/meganet/circuito/sesion-80/prueba_admin.json';
const OUT = '/home/meganet/circuito/capturas-doble-clic';
const BUNDLE = process.env.BUNDLE || null;
const ANCHOS = (process.env.ANCHOS || '1366,1920').split(',').map(Number);
const TEMAS = (process.env.TEMAS || 'light,dark').split(',');
const site = process.argv[2];
const base = process.argv[3] || 'http://192.168.105.11';
if (!site) { console.error('Falta el id del site'); process.exit(2); }
fs.mkdirSync(OUT, { recursive: true });
const res = [];
const punto = (n, ok, det) => { res.push({ n, ok, det }); console.log(`${ok ? 'PASA ' : 'FALLA '} ${n} — ${det}`); };
const PUNTOS = '.mr-puerto__lampara, .mr-puerto__lampara-svg';

(async () => {
    const browser = await chromium.launch();
    for (const w of ANCHOS) for (const tema of TEMAS) {
        const tag = `${w}-${tema}`;
        const ctx = await browser.newContext({ storageState: SESION, viewport: { width: w, height: 800 } });
        const page = await ctx.newPage();
        await page.route('**/mapa-red/api/**', (rt) => {
            const q = rt.request();
            return q.method() === 'GET' || /\/layers\/configuration\/\d+$|preferencias/.test(q.url()) ? rt.continue() : rt.abort();
        });
        if (BUNDLE) await page.route(/\/js\/app\.js(\?|$)/, (rt) => rt.fulfill({ path: BUNDLE, contentType: 'application/javascript' }));
        const foto = (n) => page.screenshot({ path: `${OUT}/${tag}-${n}.png` });
        const encendidos = () => page.$$eval('.mr-puerto', (l) => l.filter((p) => p.querySelector('[aria-pressed="true"]')).map((p) => p.id).sort());
        const dot = (id) => page.locator(`[id="${id}"] .mr-puerto__lampara`).first();
        const doble = async (id) => { await dot(id).scrollIntoViewIfNeeded(); await dot(id).dblclick(); await page.waitForTimeout(4000); };
        try {
            await page.goto(`${base}/mapa-red?nodo=network:${site}&abrir=configuracion`, { waitUntil: 'domcontentloaded', timeout: 150000 });
            await page.evaluate((t) => { document.documentElement.setAttribute('data-layout-mode', t); document.body.setAttribute('data-layout-mode', t); }, tema);
            await page.waitForSelector('.mr-pestanas', { state: 'visible', timeout: 150000 });
            await page.locator('.mr-pestanas .q-tab', { hasText: 'Dispositivos y conexiones' }).first().click();
            await page.waitForSelector('.mr-puerto', { state: 'attached', timeout: 150000 });
            await page.waitForTimeout(3000);
            const n = await page.locator(PUNTOS).count();
            punto(`[${tag}] los puertos tienen puntito y no hay banderita`, n > 0 && (await page.locator('.mr-ruta-btn').count()) === 0, `${n} puntitos`);

            // Candidatos preguntando al servidor (sin ids fijos): un PON cuya ruta toque un ODF u organizador del lienzo.
            const c = await page.evaluate(async () => {
                const ids = [...document.querySelectorAll('.mr-puerto')].map((p) => p.id);
                const num = (id) => Number(id.split('-').pop());
                const j = async (u) => { const r = await fetch(u); return r.ok ? r.json() : null; };
                const out = { pon: null, otro: null, sw: ids.find((i) => i.startsWith('switch-')) || null };
                for (const id of ids.filter((i) => i.startsWith('olt-port-out-'))) {
                    const d = await j(`/mapa-red/api/rutas-encendidas/puerto/${num(id)}?fresco=1`);
                    const otro = ids.find((i) => /^(odf|organizer)-/.test(i) && (d?.puertos ?? []).some((p) => p.id === num(i)));
                    if (otro) { out.pon = id; out.otro = otro; break; }
                }
                return out;
            });
            punto(`[${tag}] hay un PON cuya ruta llega a un ODF u organizador del site`, !!c.pon, `${c.pon} → ${c.otro}`);
            if (c.pon) {
                await doble(c.pon);
                let on = await encendidos();
                punto(`[${tag}] doble clic en el PON enciende el otro extremo`, on.includes(c.pon) && on.includes(c.otro), on.join(', '));
                const color = await dot(c.otro).evaluate((e) => getComputedStyle(e).backgroundColor);
                punto(`[${tag}] encendido en ámbar`, color === 'rgb(255, 179, 0)', color);
                await foto('1-encendida');
                await doble(c.otro);
                on = await encendidos();
                punto(`[${tag}] apagar desde el otro extremo apaga los dos`, on.length === 0, on.join(', ') || 'ninguno');
                await dot(c.pon).focus();
                await page.keyboard.press('Enter');
                await page.waitForTimeout(4000);
                on = await encendidos();
                punto(`[${tag}] Enter con foco en el puntito enciende`, on.includes(c.pon), on.join(', '));
                await foto('2-teclado');
                await page.keyboard.press('Space');
                await page.waitForTimeout(3000);
                punto(`[${tag}] Espacio la apaga`, (await encendidos()).length === 0, 'apagada');
                // Por hilo o buffer: el botón de la cascada, como una persona; si no hay ninguno a la vista se omite.
                const hilo = page.locator('button.mr-casc__enc:visible').first();
                if (await hilo.count()) {
                    await hilo.click();
                    await page.waitForTimeout(4000);
                    on = await encendidos();
                    punto(`[${tag}] encender por hilo/buffer enciende puntitos`, on.length > 0, on.join(', '));
                    await foto('3-por-hilo');
                    await hilo.click();
                } else console.log(`OMITE [${tag}] no hay botón de hilo a la vista`);
            }
            if (c.sw) {
                await doble(c.sw);
                const aviso = await page.locator('.mr-ruta-aviso').innerText().catch(() => '');
                punto(`[${tag}] puerto de switch avisa y no enciende`, /fibra a una OLT/.test(aviso) && !(await encendidos()).includes(c.sw), aviso);
                await foto('4-switch');
            } else console.log(`OMITE [${tag}] el site no tiene switch`);
        } catch (e) {
            punto(`[${tag}] recorrido completo`, false, e.message.split('\n')[0]);
            await foto('error').catch(() => {});
        }
        await ctx.close();
    }
    await browser.close();
    const f = res.filter((r) => !r.ok).length;
    fs.writeFileSync(`${OUT}/resultado.json`, JSON.stringify(res, null, 1));
    console.log(`\n${res.length} puntos: ${res.length - f} pasan, ${f} fallan${BUNDLE ? ' (paquete local)' : ''}`);
    process.exit(f ? 1 : 0);
})();
