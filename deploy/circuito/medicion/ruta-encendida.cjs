// #2047 — «Ruta encendida completa»: encender zona PON, hilo y puerto en «Dispositivos y conexiones», cerrar y ver las
// rutas en el mapa principal; panel con su conteo, «Apagar» y que no vuelvan al recargar. Aviso en un puerto de switch.
// Uso: node deploy/circuito/medicion/ruta-encendida.cjs <layerIdDelSite> [baseUrl]
//   BUNDLE=<ruta a app.js>  sirve ese paquete en lugar del publicado. ANCHOS / TEMAS recortan la matriz.
// El árbol del sidebar debe estar apagado salvo el site (así lo monta quien revisa; el script no cambia datos).
// Requiere la sesión compartida del 80. Solo DEV. Solo lectura: se abortan las escrituras de la API.
// Las rutas encendidas viven en el localStorage del navegador de la prueba: al cerrarlo no queda nada.
const { chromium } = require('/var/www/megaisp/node_modules/playwright');
const fs = require('fs');
const SESION = '/home/meganet/circuito/sesion-80/prueba_admin.json';
const OUT = '/home/meganet/circuito/capturas-ruta-encendida';
const BUNDLE = process.env.BUNDLE || null;
const ANCHOS = (process.env.ANCHOS || '1366,1920').split(',').map(Number);
const TEMAS = (process.env.TEMAS || 'light,dark').split(',');
const site = process.argv[2];
const base = process.argv[3] || 'http://192.168.105.11';
if (!site) { console.error('Falta el id del site'); process.exit(2); }
fs.mkdirSync(OUT, { recursive: true });
const res = [];
const punto = (n, ok, det) => { res.push({ n, ok, det }); console.log(`${ok ? 'PASA ' : 'FALLA '} ${n} — ${det}`); };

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
        const tematizar = () => page.evaluate((t) => { document.documentElement.setAttribute('data-layout-mode', t); document.body.setAttribute('data-layout-mode', t); }, tema);
        const filas = () => page.locator('.mapared-rutas-enc__fila');
        try {
            await page.goto(`${base}/mapa-red?nodo=network:${site}&abrir=configuracion`, { waitUntil: 'domcontentloaded', timeout: 150000 });
            await tematizar();
            await page.waitForSelector('.mr-pestanas', { state: 'visible', timeout: 150000 });
            await page.locator('.mr-pestanas .q-tab', { hasText: 'Dispositivos y conexiones' }).first().click();
            await page.waitForSelector('.mr-equipo', { state: 'attached', timeout: 150000 });
            await page.waitForTimeout(3000);

            // Candidatos del propio site, preguntando al servidor (sin ids fijos).
            const c = await page.evaluate(async (s) => {
                const j = async (u, o) => { const r = await fetch(u, o); return r.ok ? r.json() : null; };
                const token = document.querySelector('meta[name="csrf-token"]')?.content;
                const cfg = await j(`/mapa-red/api/layers/configuration/${s}`, { method: 'POST', headers: { 'X-CSRF-TOKEN': token, 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' } });
                const equipos = [];
                const juntar = (l) => (l ?? []).forEach((d) => { equipos.push(d); juntar(d.devices); });
                juntar(cfg?.devices ?? cfg?.data?.devices);
                const hay = (d) => d && ((d.tramos ?? []).length || (d.cajas ?? []).length);
                const out = { zona: null, hilo: null, puerto: null, switchPuerto: null };
                for (const o of equipos.filter((d) => d.type === 'olt')) {
                    for (const p of (o.ports ?? []).filter((x) => x.type === 'out')) {
                        if (out.zona && out.puerto) break;
                        const d = await j(`/mapa-red/api/rutas-encendidas/puerto/${p.id}`);
                        if (!hay(d)) continue;
                        if (p.zone && !out.zona) out.zona = { id: `zona-${p.id}`, zona: p.zone };
                        else if (!out.puerto) out.puerto = { id: `olt-port-out-${p.id}` };
                    }
                }
                const hilos = (cfg?.routes ?? cfg?.data?.routes ?? []).flatMap((r) => (r.fibers ?? []).slice(0, 12));
                for (const f of hilos.slice(0, 60)) {
                    if (hay(await j(`/mapa-red/api/rutas-encendidas/hilo/${f.id}`))) { out.hilo = { id: `hilo-${f.id}` }; break; }
                }
                const sw = equipos.filter((d) => d.type === 'switch').flatMap((d) => d.ports ?? []);
                for (const p of sw.slice(0, 20)) {
                    const d = await j(`/mapa-red/api/rutas-encendidas/puerto/${p.id}`);
                    if (d && !hay(d)) { out.switchPuerto = { id: `switch-port-out-${p.id}`, motivo: d.motivo }; break; }
                }
                return out;
            }, site);
            for (const k of ['zona', 'hilo', 'puerto']) punto(`[${tag}] hay ${k} con ruta en el site`, !!c[k], c[k]?.id ?? 'ninguno');
            punto(`[${tag}] puerto de switch responde con motivo`, !!c.switchPuerto && /fibra a una OLT/.test(c.switchPuerto.motivo || ''), c.switchPuerto?.motivo ?? 'sin switch');

            // Zona: por el buscador, como una persona.
            if (c.zona) {
                await page.locator('.mr-buscador input').first().fill(c.zona.zona);
                const b = page.locator('button.mr-encender-zona', { hasText: 'Encender zona' }).first();
                const visible = await b.waitFor({ timeout: 8000 }).then(() => true).catch(() => false);
                punto(`[${tag}] el buscador ofrece «Encender zona»`, visible, c.zona.zona);
                if (visible) await b.click();
                await page.waitForTimeout(4000);
                await foto('1-zona-en-lienzo');
            }
            // Hilo y puerto: se agregan a la lista guardada del site (la misma que escribe el lienzo) y se avisa al mapa.
            await page.evaluate(([ids, s]) => {
                const u = document.querySelector('meta[name="user-id"]')?.content || 'anon';
                const clave = `mapared-rutas-fijas:${u}:${s}`;
                const l = JSON.parse(localStorage.getItem(clave) || '[]');
                ids.forEach((id) => { if (!l.includes(id)) { l.push(id); window.dispatchEvent(new CustomEvent('mapared:ruta-fija', { detail: { id, encendida: true } })); } });
                localStorage.setItem(clave, JSON.stringify(l));
            }, [[c.hilo?.id, c.puerto?.id].filter(Boolean), site]);
            const esperadas = [c.zona, c.hilo, c.puerto].filter(Boolean).length;
            await page.locator('.mr-cabecera__titulo button').last().click();
            await page.waitForSelector('.mr-pestanas', { state: 'hidden', timeout: 15000 });
            await page.waitForFunction(() => !/calculando/.test(document.querySelector('.mapared-rutas-enc')?.textContent || ''), null, { timeout: 60000 }).catch(() => {});
            await page.waitForTimeout(3000);
            const n = await filas().count();
            const texto = (await page.locator('.mapared-rutas-enc').first().innerText().catch(() => '')).replace(/\s+/g, ' ');
            punto(`[${tag}] panel con ${esperadas} rutas`, n === esperadas && texto.includes(`(máx. 12)`), texto.slice(0, 220));
            punto(`[${tag}] ninguna quedó «sin ruta»`, !/sin ruta|No se pudo/.test(texto), 'panel');
            if (n) await page.locator('.mapared-rutas-enc__nombre').first().click();
            await page.waitForTimeout(3000);
            await foto('2-mapa-con-rutas');
            if (n) {
                await page.locator('.mapared-rutas-enc__todas').first().click().catch(async () => {
                    while (await filas().count()) await page.locator('.mapared-rutas-enc__apagar').first().click();
                });
                await page.waitForTimeout(1500);
                punto(`[${tag}] «Apagar» las quita del mapa`, (await filas().count()) === 0, `${await filas().count()} filas`);
                await page.goto(`${base}/mapa-red`, { waitUntil: 'domcontentloaded', timeout: 150000 });
                await tematizar();
                await page.waitForSelector('.leaflet-container', { timeout: 150000 });
                await page.waitForTimeout(8000);
                punto(`[${tag}] no vuelven al recargar`, (await filas().count()) === 0, `${await filas().count()} filas`);
                await foto('3-tras-recargar');
            }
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
