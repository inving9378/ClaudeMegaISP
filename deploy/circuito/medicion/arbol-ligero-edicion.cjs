// #2241 — Paridad al editar desde el árbol: clic en el nodo → ficha → Editar → Guardar, con el árbol completo y con
// el ligero. La petición de guardado se captura y se ABORTA (no se escribe nada) y se compara entre los dos modos.
// Uso: JS_DIR=<public/js compilado> node deploy/circuito/medicion/arbol-ligero-edicion.cjs [baseUrl]
//   MODOS=completo,ligero · CASOS=caja,ruta,poste,carpeta recortan la corrida · VISTA=1366:light
//   OUT=<carpeta, fuera del repo>
// Requiere la sesión compartida del 80. Solo DEV. No imprime nombres ni datos: solo conteos, nombres de campo e igualdades.
const fs = require('fs');
const path = require('path');
const crypto = require('crypto');
const { chromium } = require('/var/www/megaisp/node_modules/playwright');
const SESION = '/home/meganet/circuito/sesion-80/prueba_admin.json';
const base = process.argv[2] || 'http://192.168.105.11';
const JS_DIR = process.env.JS_DIR || null;
const OUT = process.env.OUT || '/home/meganet/circuito/capturas-2241/edicion';
const MODOS = (process.env.MODOS || 'completo,ligero').split(',');
const CASOS = (process.env.CASOS || 'caja,ruta,poste,carpeta').split(',');
const [ANCHO, TEMA] = (process.env.VISTA || '1366:light').split(':');
// POST que solo consultan; cualquier otra petición que no sea GET se aborta.
const POST_DE_LECTURA = [/^\/all-view-has-permission$/, /^\/mapa-red\/api\/layers\/configuration\/\d+$/, /^\/mapa-red\/api\/layers\/avaiables-routes(\/\d+)?$/];
const GUARDADO = /^\/mapa-red\/api\/(layers|projects)(\/(coords\/)?\d+)?$/;
// Orden de claves estable: el árbol ligero completa los nodos en otro orden.
const estable = (v) => (Array.isArray(v) ? v.map(estable) : v && typeof v === 'object'
    ? Object.fromEntries(Object.keys(v).sort().map((k) => [k, estable(v[k])])) : v);
const huella = (v) => crypto.createHash('sha1').update(JSON.stringify(estable(v)) ?? '').digest('hex').slice(0, 10);

(async () => {
    fs.mkdirSync(OUT, { recursive: true });
    const browser = await chromium.launch();
    const api = await browser.newContext({ storageState: SESION });
    const nodos = await (await api.request.get(`${base}/mapa-red/api/projects`, { timeout: 180000 })).json();
    await api.close();
    const por = new Map(nodos.map((n) => [n.key, n]));
    const ancestros = (n) => { const a = ['root-node']; for (let x = n; x?.parent_key; x = por.get(x.parent_key)) a.push(x.parent_key); return a; };
    const hermanos = new Map();
    nodos.forEach((n) => hermanos.set(n.parent_key, (hermanos.get(n.parent_key) ?? 0) + 1));
    // Se prefiere un nodo de una carpeta pequeña: el árbol lo pinta sin desplazarse.
    const elegir = (cond) => nodos.filter((n) => n.id != null && n.classification && cond(n)).sort((a, b) => hermanos.get(a.parent_key) - hermanos.get(b.parent_key) || a.id - b.id)[0];
    const conPosicion = (n) => n.is_layer && n.coords && !(Array.isArray(n.coords) && !n.coords.length);
    const objetivos = {
        caja: elegir((n) => conPosicion(n) && n.dialog === 'service_box'),
        ruta: elegir((n) => conPosicion(n) && n.dialog === 'route'),
        poste: elegir((n) => conPosicion(n) && n.dialog === 'pole'),
        carpeta: elegir((n) => !n.coords && !n.is_layer && n.classification === 'project' && n.parent_key),
    };
    const resultados = {};

    for (const modo of MODOS) {
        for (const caso of CASOS) {
            const nodo = objetivos[caso];
            const tag = `${modo}-${caso}`;
            if (!nodo) { console.log(JSON.stringify({ tag, error: 'no hay un nodo de ese tipo' })); continue; }
            const ctx = await browser.newContext({ storageState: SESION, viewport: { width: Number(ANCHO), height: 800 } });
            await ctx.addInitScript(([ab, ligero]) => {
                if (sessionStorage.getItem('e2241')) return;
                sessionStorage.setItem('e2241', '1');
                Object.keys(localStorage).filter((k) => /^mapared-|ticked|tocadas|ramas|expanded|dialog-config|layer-config|filter-tree/.test(k)).forEach((k) => localStorage.removeItem(k));
                localStorage.setItem('tickeds-nodes', '__q_objt|[]');
                localStorage.setItem('expanded-nodes', ab);
                localStorage.setItem('mapared-arbol-ligero', ligero);
            }, [`__q_objt|${JSON.stringify(ancestros(nodo))}`, modo === 'ligero' ? '1' : '0']);
            const page = await ctx.newPage();
            const errores = [], guardados = [], abortadas = [], pedidas = new Set();
            let guardando = false;
            page.on('pageerror', (e) => errores.push(e.message.slice(0, 140)));
            await page.route('**/*', (rt) => {
                const q = rt.request(); const u = new URL(q.url());
                if (q.method() !== 'GET' && !(q.method() === 'POST' && !guardando && POST_DE_LECTURA.some((x) => x.test(u.pathname)))) {
                    if (guardando && GUARDADO.test(u.pathname)) guardados.push({ metodo: q.method(), ruta: u.pathname, cuerpo: q.postData() });
                    else abortadas.push(`${q.method()} ${u.pathname.replace(/\d+/g, 'N')}`);
                    return rt.abort();
                }
                if (u.pathname.startsWith('/mapa-red/api/projects')) pedidas.add(u.pathname);
                if (JS_DIR && /^\/js\/.+\.js$/.test(u.pathname)) {
                    const f = path.join(JS_DIR, u.pathname.replace(/^\/js\//, ''));
                    if (fs.existsSync(f)) return rt.fulfill({ path: f, contentType: 'application/javascript' });
                }
                return rt.continue();
            });
            const r = {};
            let en = 'apertura';
            try {
                await page.goto(`${base}/mapa-red`, { waitUntil: 'domcontentloaded', timeout: 180000 });
                await page.waitForFunction(() => window.__maparedMap && document.getElementById('node-network-root'), null, { timeout: 180000 });
                await page.evaluate((t) => { document.documentElement.setAttribute('data-layout-mode', t); document.body.setAttribute('data-layout-mode', t); }, TEMA);
                await page.waitForTimeout(8000);
                en = 'ficha';
                const fila = page.locator(`[id="node-${nodo.key}"]`).first();
                await fila.waitFor({ state: 'attached', timeout: 45000 });
                await fila.evaluate((el) => el.click());
                const editar = page.locator('.element-side-panel .mr-fn-editar').first();
                await editar.waitFor({ timeout: 45000 });
                en = 'dialogo';
                await editar.click();
                const guardar = page.locator('.q-dialog .q-btn:visible', { hasText: 'Guardar' }).first();
                await guardar.waitFor({ timeout: 45000 });
                await page.waitForTimeout(8000);
                const campos = await page.evaluate(() => [...document.querySelectorAll('.q-dialog input, .q-dialog textarea')].map((i) => i.value));
                r.dialogo = { campos: campos.length, huella: huella(campos) };
                await page.screenshot({ path: `${OUT}/${tag}-dialogo.png`, timeout: 30000 }).catch(() => {});
                en = 'guardar';
                guardando = true;
                await guardar.click();
                await page.waitForTimeout(6000);
                const g = guardados[0];
                if (g) {
                    let cuerpo = g.cuerpo;
                    try { cuerpo = JSON.parse(g.cuerpo); } catch (e) { /* se compara como texto */ }
                    r.guardado = { metodo: g.metodo, ruta: huella(g.ruta), peticiones: guardados.length, huella: huella(cuerpo) };
                    // Huella por campo: dice cuál difiere sin mostrar su valor.
                    r.campos = typeof cuerpo === 'object' && cuerpo ? Object.fromEntries(Object.keys(cuerpo).sort().map((k) => [k, huella(cuerpo[k])])) : null;
                } else {
                    r.guardado = 'sin petición';
                    await page.screenshot({ path: `${OUT}/${tag}-sin-peticion.png`, timeout: 30000 }).catch(() => {});
                }
            } catch (e) {
                r.error = `${en}: ${e.message.split('\n')[0].slice(0, 160)}`;
                await page.screenshot({ path: `${OUT}/${tag}-error.png`, timeout: 30000 }).catch(() => {});
            }
            r.arbol = pedidas.has('/mapa-red/api/projects/esqueleto') ? 'ligero' : 'completo';
            r.abortadas = [...new Set(abortadas)];
            r.errores = [...new Set(errores)];
            resultados[tag] = r;
            console.log(JSON.stringify({ tag, ...r, campos: r.campos ? Object.keys(r.campos).length : r.campos }));
            fs.writeFileSync(`${OUT}/resultado-${MODOS.join('-')}.json`, JSON.stringify(resultados, null, 1));
            await ctx.close();
        }
    }
    for (const caso of CASOS) {
        const a = resultados[`completo-${caso}`], b = resultados[`ligero-${caso}`];
        if (!a || !b) continue;
        const igual = !a.error && !b.error && JSON.stringify([a.dialogo, a.guardado]) === JSON.stringify([b.dialogo, b.guardado]);
        const distintos = [...new Set([...Object.keys(a.campos ?? {}), ...Object.keys(b.campos ?? {})])].filter((k) => a.campos?.[k] !== b.campos?.[k]);
        console.log(`${igual ? 'IGUAL    ' : 'DISTINTO '} ${caso}${distintos.length ? ` — campos que difieren: ${distintos.join(', ')}` : ''}`);
    }
    await browser.close();
})().catch((e) => { console.error(e.message); process.exit(1); });
