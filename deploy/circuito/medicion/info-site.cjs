// #1874 — «Configurar site › Información»: racks, «Tipo de site», muestras de color, descripción y dirección.
// Uso: BUNDLE=<app.js> node deploy/circuito/medicion/info-site.cjs <layerIdDelSite> [baseUrl]
// Requiere la sesión compartida del 80. Solo DEV y solo lectura (se abortan las escrituras de la API).
const { chromium } = require('/var/www/megaisp/node_modules/playwright');
const fs = require('fs');
const path = require('path');
const SESION = '/home/meganet/circuito/sesion-80/prueba_admin.json';
const OUT = '/home/meganet/circuito/capturas-info-site';
const site = process.argv[2];
const base = (process.argv[3] || 'http://192.168.105.11').replace(/\/$/, '');
if (!site) { console.error('Falta el id del site'); process.exit(2); }
fs.mkdirSync(OUT, { recursive: true });
let fallas = 0;
const punto = (n, ok, det) => { if (!ok) fallas++; console.log(`${ok ? 'PASA ' : 'FALLA'} ${n} — ${det}`); };

(async () => {
    const browser = await chromium.launch();
    for (const w of (process.env.ANCHOS || '1366,1920').split(',').map(Number)) for (const tema of (process.env.TEMAS || 'light,dark').split(',')) {
        const tag = `${w}-${tema}`;
        const ctx = await browser.newContext({ storageState: SESION, viewport: { width: w, height: 900 } });
        await ctx.addInitScript((t) => sessionStorage.setItem('layout-mode', t), tema);
        const page = await ctx.newPage();
        page.on('pageerror', (e) => console.log(`Error de página [${tag}] ${e.message}`));
        if (process.env.DEPURA) {
            const t0 = Date.now(), seg = () => ((Date.now() - t0) / 1000).toFixed(0);
            page.on('console', (m) => m.type() === 'error' && console.log(`consola ${seg()}s ${m.text().slice(0, 300)}`));
            page.on('requestfailed', (q) => console.log(`falló ${seg()}s ${q.method()} ${q.url().slice(0, 160)}`));
            page.on('requestfinished', (q) => /\/js\/|mapa-red/.test(q.url()) && console.log(`ok ${seg()}s ${q.method()} ${q.url().slice(0, 160)}`));
        }
        await page.route('**/mapa-red/api/**', (rt) => {
            const q = rt.request();
            return q.method() === 'GET' || /\/layers\/configuration\/\d+$|preferencias/.test(q.url()) ? rt.continue() : rt.abort();
        });
        // El paquete de la rama: app.js y, si los hay, sus fragmentos del mismo directorio.
        if (process.env.BUNDLE) await page.route(/\/js\/[^?]+\.js(\?|$)/, (rt) => {
            const local = path.join(path.dirname(process.env.BUNDLE), new URL(rt.request().url()).pathname.replace(/^.*?\/js\//, ''));
            return fs.existsSync(local) ? rt.fulfill({ path: local, contentType: 'application/javascript' }) : rt.continue();
        });
        try {
            await page.goto(`${base}/mapa-red?nodo=network:${site}&abrir=configuracion`, { waitUntil: 'domcontentloaded', timeout: 200000 });
            await page.waitForSelector('.si-pagina .si-muestra', { state: 'visible', timeout: 200000 });
            await page.waitForTimeout(4000);
            const d = await page.evaluate(() => {
                const raiz = document.querySelector('.si-pagina');
                const tarjeta = [...raiz.querySelectorAll('.q-card')].find((c) => /Ocupación de racks/.test(c.innerText));
                const tipo = raiz.querySelector('.si-tipo');
                const cortados = [...tipo.querySelectorAll('.q-field__label, .q-field__native span, .ellipsis')]
                    .filter((e) => e.scrollWidth > e.clientWidth + 1).map((e) => e.textContent.trim());
                const muestras = [...raiz.querySelectorAll('.si-muestra')];
                const sombra = (e) => (e ? getComputedStyle(e).boxShadow : null);
                const campo = (n) => [...raiz.querySelectorAll('.q-field')].find((f) => f.querySelector('.q-field__label')?.textContent.trim().startsWith(n))
                    ?.querySelector('input, textarea')?.value ?? null;
                return {
                    modo: document.documentElement.getAttribute('data-layout-mode') || document.body.getAttribute('data-layout-mode'),
                    racks: tarjeta?.innerText.replace(/\s*\n\s*/g, ' | '),
                    tipo: tipo.innerText.replace(/\s*\n\s*/g, ' | '), cortados,
                    muestras: muestras.length,
                    sombra: sombra(raiz.querySelector('.si-muestra:not(.si-muestra--elegida)')),
                    elegidas: raiz.querySelectorAll('.si-muestra--elegida').length,
                    sombraElegida: sombra(raiz.querySelector('.si-muestra--elegida')),
                    descripcion: campo('Descripción'), direccion: campo('Dirección'),
                };
            });
            console.log(`[${tag}] ${JSON.stringify(d)}`);
            punto(`[${tag}] tema aplicado`, tema === 'dark' ? d.modo === 'dark' : d.modo !== 'dark', String(d.modo));
            punto(`[${tag}] racks con nombre o número y «N de M U»`, /Rack \d+ \| \d+ de \d+ U|\| .+ \| \d+ de \d+ U/.test(d.racks || ''), d.racks);
            punto(`[${tag}] «Tipo de site» sin recortar`, /Tipo de site/.test(d.tipo) && !d.cortados.length, `${d.tipo} / cortados: ${d.cortados.join(', ') || 'ninguno'}`);
            punto(`[${tag}] muestras ${tema === 'dark' ? 'con anillo claro' : 'sin anillo de oscuro'}`,
                tema === 'dark' ? /255, 255, 255/.test(d.sombra || '') : !/255, 255, 255, 0\.55/.test(d.sombra || ''), `${d.muestras} muestras, ${d.sombra}`);
            await page.screenshot({ path: `${OUT}/${tag}-1-informacion.png` });
            // Nada se guarda: solo se elige en pantalla (las escrituras de la API están abortadas).
            // El tipo con el nombre más largo, para ver que el valor elegido tampoco se recorta.
            await page.locator('.si-tipo .q-field__control').click();
            const opciones = page.locator('.q-menu .q-item');
            await opciones.first().waitFor({ timeout: 10000 });
            const textos = await opciones.allInnerTexts();
            const larga = textos.reduce((m, t, i) => (t.length > textos[m].length ? i : m), 0);
            await opciones.nth(larga).click();
            await page.waitForTimeout(600);
            const valor = await page.evaluate(() => {
                const t = document.querySelector('.si-pagina .si-tipo');
                return { texto: t.innerText.replace(/\s*\n\s*/g, ' | '), cortados: [...t.querySelectorAll('.q-field__label, .q-field__native span, .ellipsis')]
                    .filter((e) => e.scrollWidth > e.clientWidth + 1).length };
            });
            punto(`[${tag}] valor elegido de «Tipo de site» completo`, valor.texto.includes(textos[larga].trim()) && !valor.cortados, valor.texto);
            await page.screenshot({ path: `${OUT}/${tag}-1b-tipo.png` });
            // La muestra más oscura de la paleta de fondo, ya elegida.
            const fondo = page.locator('.si-pagina .si-muestras').first().locator('.si-muestra');
            await fondo.last().click();
            await page.waitForTimeout(500);
            const marca = await page.evaluate(() => {
                const e = document.querySelector('.si-pagina .si-muestra--elegida');
                return e ? { sombra: getComputedStyle(e).boxShadow, icono: !!e.querySelector('.q-icon'), color: getComputedStyle(e).backgroundColor } : null;
            });
            punto(`[${tag}] muestra elegida marcada`, !!marca && marca.icono && /0px 0px 0px 4px/.test(marca.sombra), JSON.stringify(marca));
            await page.locator('.si-pagina .si-muestras').first().evaluate((e) => e.scrollIntoView({ block: 'center' }));
            await page.waitForTimeout(500);
            await page.screenshot({ path: `${OUT}/${tag}-2-colores.png` });
            await page.locator('.si-pagina .q-card', { hasText: 'Ocupación de racks' }).first().scrollIntoViewIfNeeded();
            await page.waitForTimeout(500);
            await page.screenshot({ path: `${OUT}/${tag}-3-racks.png` });
        } catch (e) { punto(`[${tag}] recorrido`, false, e.message.split('\n')[0]); await page.screenshot({ path: `${OUT}/${tag}-error.png` }).catch(() => {}); }
        await ctx.close();
    }
    await browser.close();
    console.log(`fallas: ${fallas} · capturas en ${OUT}`);
    process.exit(fallas ? 1 : 0);
})();
