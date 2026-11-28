// #2224 — Línea base del árbol del Mapa de Red (etapa 0 de «árbol más ligero»). Las etapas 1–3 corren esto
// mismo para comparar contra los mismos números.
//   1) API: tamaño (sin comprimir y en la red) y tiempo del árbol, en frío (caché vencida) y en caliente.
//   2) Navegador: tiempo hasta árbol usable, hasta que el hilo queda libre, tareas largas, memoria y DOM.
// Uso: node deploy/circuito/medicion/arbol-linea-base.cjs [baseUrl]
//   API_RUTA=<ruta>     endpoint a medir en la parte 1 (por defecto /mapa-red/api/projects)
//   AJUSTES='{"k":"v"}' claves de localStorage antes de abrir (p. ej. el interruptor de una etapa)
//   JS_DIR=<public/js>  sirve ese paquete compilado en lugar del publicado
//   ANCHOS=1366,1920  REPETICIONES=3  PARTES=api,navegador  OUT=<carpeta>
// Requiere la sesión compartida del 80. Solo DEV. Solo lectura: el navegador solo deja pasar GET y los POST de consulta.
// No imprime nombres ni datos de los nodos: solo conteos, pesos y tiempos.
const fs = require('fs');
const os = require('os');
const path = require('path');
const http = require('http');
const zlib = require('zlib');

const SESION = process.env.SESION || '/home/meganet/circuito/sesion-80/prueba_admin.json';
const base = process.argv[2] || 'http://192.168.105.11';
const RUTA = process.env.API_RUTA || '/mapa-red/api/projects';
const OUT = process.env.OUT || '/home/meganet/circuito/medicion-arbol';
const ANCHOS = (process.env.ANCHOS || '1366,1920').split(',').map(Number);
const REPETICIONES = Math.max(1, Number(process.env.REPETICIONES) || 3);
const PARTES = (process.env.PARTES || 'api,navegador').split(',');
const AJUSTES = JSON.parse(process.env.AJUSTES || '{}');
const JS_DIR = process.env.JS_DIR || null;
const VENCE_CACHE_MS = 50000; // la caché del árbol dura 45 s (NODES_CACHE_TTL)
// POST que solo consultan y sin los que la pantalla no arranca; cualquier otra escritura se aborta.
const POST_DE_LECTURA = ['/all-view-has-permission'];

const dormir = (ms) => new Promise((r) => setTimeout(r, ms));
const carga = () => os.loadavg().map((v) => Number(v.toFixed(2)));
const kb = (b) => Number((b / 1024).toFixed(1));
const mediana = (v) => { const o = [...v].sort((a, b) => a - b); const m = o.length >> 1; return o.length % 2 ? o[m] : Math.round((o[m - 1] + o[m]) / 2); };

const cookies = () => {
    const host = new URL(base).hostname;
    return JSON.parse(fs.readFileSync(SESION, 'utf8')).cookies
        .filter((c) => c.domain.replace(/^\./, '') === host)
        .map((c) => `${c.name}=${c.value}`).join('; ');
};

const pedir = (ruta) => new Promise((resolve, reject) => {
    const t0 = Date.now();
    const antes = carga();
    const req = http.get(new URL(ruta, base), { headers: { Cookie: cookies(), Accept: 'application/json', 'Accept-Encoding': 'gzip' } }, (res) => {
        const ttfb = Date.now() - t0;
        const trozos = [];
        res.on('data', (d) => trozos.push(d));
        res.on('end', () => {
            const total = Date.now() - t0;
            const crudo = Buffer.concat(trozos);
            if (res.statusCode !== 200) return reject(new Error(`${ruta} respondió ${res.statusCode} (¿sesión vencida?)`));
            const cuerpo = res.headers['content-encoding'] === 'gzip' ? zlib.gunzipSync(crudo) : crudo;
            const json = JSON.parse(cuerpo.toString('utf8'));
            resolve({ ttfb, total, kbRed: kb(crudo.length), kb: kb(cuerpo.length), nodos: Array.isArray(json) ? json.length : null, carga: antes });
        });
    });
    req.setTimeout(180000, () => req.destroy(new Error(`${ruta}: sin respuesta en 180 s`)));
    req.on('error', reject);
});

const medirApi = async () => {
    const filas = [];
    for (let i = 1; i <= REPETICIONES; i++) {
        await dormir(VENCE_CACHE_MS);
        filas.push({ estado: 'frío', ...(await pedir(RUTA)) });
        filas.push({ estado: 'caliente', ...(await pedir(RUTA)) });
        console.log(`api ${i}/${REPETICIONES}: frío ${filas.at(-2).total} ms, caliente ${filas.at(-1).total} ms, carga ${filas.at(-2).carga[0]}`);
    }
    return filas;
};

const abrirUnaVez = async (browser, ancho, estado) => {
    const ctx = await browser.newContext({ storageState: SESION, viewport: { width: ancho, height: 800 } });
    await ctx.addInitScript((ajustes) => {
        // Mismo punto de partida en cada corrida: árbol sin marcas, sin ramas abiertas y sin rutas.
        if (!sessionStorage.getItem('m2224')) {
            sessionStorage.setItem('m2224', '1');
            Object.keys(localStorage).filter((k) => /^mapared-|ticked|tocadas|ramas|expanded|dialog-config|layer-config|filter-tree/.test(k)).forEach((k) => localStorage.removeItem(k));
            Object.entries(ajustes).forEach(([k, v]) => localStorage.setItem(k, v));
        }
        window.__largas = [];
        new PerformanceObserver((l) => l.getEntries().forEach((e) => window.__largas.push([e.startTime, e.duration]))).observe({ type: 'longtask', buffered: true });
        // «Árbol usable»: el primer nivel ya está pintado en el árbol.
        const mirar = () => {
            if (document.getElementById('node-network-root')) requestAnimationFrame(() => setTimeout(() => { window.__arbol = performance.now(); }, 0));
            else requestAnimationFrame(mirar);
        };
        requestAnimationFrame(mirar);
    }, AJUSTES);
    const page = await ctx.newPage();
    const errores = [];
    const abortadas = [];
    page.on('pageerror', (e) => errores.push(e.message.slice(0, 160)));
    await page.route('**/*', (rt) => {
        const q = rt.request();
        const u = new URL(q.url());
        if (q.method() !== 'GET' && !(q.method() === 'POST' && POST_DE_LECTURA.includes(u.pathname))) {
            abortadas.push(`${q.method()} ${u.pathname.replace(/\d+/g, 'N')}`);
            return rt.abort();
        }
        if (JS_DIR && /^\/js\/.+\.js$/.test(u.pathname)) {
            const f = path.join(JS_DIR, u.pathname.replace(/^\/js\//, ''));
            if (fs.existsSync(f)) return rt.fulfill({ path: f, contentType: 'application/javascript' });
        }
        return rt.continue();
    });
    const antes = carga();
    try {
        await page.goto(`${base}/mapa-red`, { waitUntil: 'domcontentloaded', timeout: 240000 });
        await page.waitForFunction(() => window.__arbol, null, { timeout: 240000, polling: 100 });
        // «Hilo libre»: 3 s seguidos sin tareas largas (fin de la última).
        await page.waitForFunction(() => {
            const fin = window.__largas.reduce((m, [i, d]) => Math.max(m, i + d), window.__arbol);
            return performance.now() - fin > 3000;
        }, null, { timeout: 120000, polling: 250 }).catch(() => {});
        const m = await page.evaluate(() => {
            const largas = window.__largas;
            return {
                arbolMs: Math.round(window.__arbol),
                libreMs: Math.round(largas.reduce((x, [i, d]) => Math.max(x, i + d), window.__arbol)),
                tareasLargas: largas.length,
                bloqueoMs: Math.round(largas.reduce((s, [, d]) => s + Math.max(0, d - 50), 0)),
                peorTareaMs: Math.round(largas.reduce((x, [, d]) => Math.max(x, d), 0)),
                dom: document.getElementsByTagName('*').length,
                api: performance.getEntriesByType('resource').filter((e) => e.name.includes('/mapa-red/api/projects')).map((e) => ({
                    ruta: new URL(e.name).pathname, ms: Math.round(e.duration), finMs: Math.round(e.responseEnd),
                    kbRed: Number((e.encodedBodySize / 1024).toFixed(1)), kb: Number((e.decodedBodySize / 1024).toFixed(1)),
                })),
            };
        });
        const cdp = await ctx.newCDPSession(page);
        await cdp.send('HeapProfiler.collectGarbage');
        const heap = await cdp.send('Runtime.getHeapUsage');
        return { ancho, estado, ...m, memoriaMB: Number((heap.usedSize / 1048576).toFixed(1)), carga: antes, abortadas: [...new Set(abortadas)], errores };
    } finally {
        await ctx.close();
    }
};

const medirNavegador = async () => {
    const { chromium } = require('/var/www/megaisp/node_modules/playwright');
    const browser = await chromium.launch();
    const filas = [];
    try {
        for (const ancho of ANCHOS) {
            for (let i = 1; i <= REPETICIONES; i++) {
                await dormir(VENCE_CACHE_MS);
                for (const estado of ['frío', 'caliente']) {
                    try {
                        const f = await abrirUnaVez(browser, ancho, estado);
                        filas.push(f);
                        console.log(`navegador ${ancho} ${estado} ${i}/${REPETICIONES}: árbol ${f.arbolMs} ms, libre ${f.libreMs} ms, ${f.memoriaMB} MB, carga ${f.carga[0]}`);
                    } catch (e) {
                        filas.push({ ancho, estado, error: e.message.split('\n')[0], carga: carga() });
                        console.log(`navegador ${ancho} ${estado} ${i}/${REPETICIONES}: FALLA ${e.message.split('\n')[0]}`);
                    }
                }
            }
        }
    } finally {
        await browser.close();
    }
    return filas;
};

const resumir = (filas, grupo, campos) => {
    const grupos = new Map();
    filas.filter((f) => !f.error).forEach((f) => grupos.set(grupo(f), [...(grupos.get(grupo(f)) ?? []), f]));
    return [...grupos].map(([g, fs_]) => ({
        caso: g, n: fs_.length,
        ...Object.fromEntries(campos.map((c) => [c, mediana(fs_.map((f) => f[c]))])),
        carga: `${Math.min(...fs_.map((f) => f.carga[0]))}–${Math.max(...fs_.map((f) => f.carga[0]))}`,
    }));
};

(async () => {
    fs.mkdirSync(OUT, { recursive: true });
    const r = { fecha: new Date().toISOString(), base, ruta: RUTA, ajustes: AJUSTES, jsLocal: !!JS_DIR, nucleos: os.cpus().length };
    if (PARTES.includes('api')) r.api = await medirApi();
    if (PARTES.includes('navegador')) r.navegador = await medirNavegador();
    const archivo = `${OUT}/linea-base-${r.fecha.replace(/[:.]/g, '-')}.json`;
    fs.writeFileSync(archivo, JSON.stringify(r, null, 1));
    if (r.api) {
        console.log(`\nAPI ${RUTA} (medianas; ${r.nucleos} núcleos)`);
        console.table(resumir(r.api, (f) => f.estado, ['ttfb', 'total', 'kb', 'kbRed', 'nodos']));
    }
    if (r.navegador) {
        console.log('\nNavegador (medianas)');
        console.table(resumir(r.navegador, (f) => `${f.ancho} ${f.estado}`, ['arbolMs', 'libreMs', 'bloqueoMs', 'peorTareaMs', 'memoriaMB', 'dom']));
        console.log('Escrituras abortadas:', [...new Set(r.navegador.flatMap((f) => f.abortadas ?? []))].join(', ') || 'ninguna');
        console.log('Errores de JavaScript:', [...new Set(r.navegador.flatMap((f) => f.errores ?? []))].join(' | ') || 'ninguno');
    }
    console.log(`\nDetalle: ${archivo}`);
    process.exit([...(r.navegador ?? [])].some((f) => f.error) ? 1 : 0);
})().catch((e) => { console.error(e.message); process.exit(1); });
