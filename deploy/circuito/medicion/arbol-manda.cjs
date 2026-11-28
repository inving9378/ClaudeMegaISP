// #2048 — «El árbol manda»: mapa limpio con el árbol vacío (Capas toda marcada, con y sin «mapared-zona»), marcar y
// desmarcar el site, ruta encendida que marca el árbol y lo desmarca al apagar, etiquetas y «Encender toda la rama».
// Uso: node deploy/circuito/medicion/arbol-manda.cjs <layerIdDelSite> <puertoPonId[,otroPuerto]> [baseUrl]
//   JS_DIR=<ruta a public/js compilado>  sirve ese paquete en lugar del publicado. ANCHOS / TEMAS / ZONAS recortan la matriz.
//   ARBOL=0|1  interruptor del árbol ligero (#2227); sin definir no se toca.
//   CONCURRENCIA=<n>  combinaciones a la vez (4 por defecto: en serie la matriz completa pasa de 600 s).
// Requiere la sesión compartida del 80. Solo DEV. Solo lectura: se abortan las escrituras de la API.
// Las marcas y rutas viven en el localStorage del navegador de la prueba: al cerrarlo no queda nada.
const { chromium } = require('/var/www/megaisp/node_modules/playwright');
const fs = require('fs');
const path = require('path');
const SESION = '/home/meganet/circuito/sesion-80/prueba_admin.json';
const OUT = process.env.OUT || '/home/meganet/circuito/capturas-arbol-manda';
const JS_DIR = process.env.JS_DIR || null;
const ANCHOS = (process.env.ANCHOS || '1366,1920').split(',').map(Number);
const TEMAS = (process.env.TEMAS || 'light,dark').split(',');
const ZONAS = (process.env.ZONAS || '0,1').split(',');
const CONCURRENCIA = Math.max(1, Number(process.env.CONCURRENCIA) || 4);
const [site, puerto] = process.argv.slice(2, 4);
const base = process.argv[4] || 'http://192.168.105.11';
if (!site || !puerto) { console.error('Faltan el id del site y el del puerto PON'); process.exit(2); }
fs.mkdirSync(OUT, { recursive: true });
const res = [];
const punto = (n, ok, det) => { res.push({ n, ok, det }); console.log(`${ok ? 'PASA ' : 'FALLA '} ${n} — ${det}`); };
const S = `layer-${site}`;

(async () => {
    const inicio = Date.now();
    const browser = await chromium.launch();
    const recorrer = async ({ w, tema, zona }) => {
        const tag = `${w}-${tema}-zona${zona}`;
        const ctx = await browser.newContext({ storageState: SESION, viewport: { width: w, height: 800 } });
        await ctx.addInitScript(([z, arbol]) => {
            if (sessionStorage.getItem('m2048')) return;
            sessionStorage.setItem('m2048', '1');
            Object.keys(localStorage).filter((k) => /^mapared-rutas-fijas|ruta|ticked|tocadas|ramas|dialog-config|layer-config/.test(k)).forEach((k) => localStorage.removeItem(k));
            localStorage.setItem('tickeds-nodes', '__q_objt|[]');
            localStorage.setItem('mapared-zona', z);
            if (arbol !== null) localStorage.setItem('mapared-arbol-ligero', arbol);
        }, [zona, process.env.ARBOL ?? null]);
        const page = await ctx.newPage();
        const errores = [];
        const arbolPedido = new Set();
        page.on('request', (q) => { const u = new URL(q.url()).pathname; if (/\/mapa-red\/api\/projects\/(esqueleto|detalle)$/.test(u)) arbolPedido.add(u.split('/').pop()); });
        page.on('pageerror', (e) => errores.push(e.message.slice(0, 160)));
        await page.route('**/mapa-red/api/**', (rt) => {
            const q = rt.request();
            return q.method() === 'GET' || /\/layers\/configuration\/\d+$|preferencias|trazabilidad|ocupacion|salud/.test(q.url()) ? rt.continue() : rt.abort();
        });
        if (JS_DIR) await page.route(/\/js\/[^?]+\.js(\?|$)/, (rt) => {
            const f = path.join(JS_DIR, new URL(rt.request().url()).pathname.replace(/^\/js\//, ''));
            return fs.existsSync(f) ? rt.fulfill({ path: f, contentType: 'application/javascript' }) : rt.continue();
        });
        const foto = (n) => page.screenshot({ path: `${OUT}/${tag}-${n}.png`, timeout: 60000 }).catch(() => {});
        const tematizar = () => page.evaluate((t) => { document.documentElement.setAttribute('data-layout-mode', t); document.body.setAttribute('data-layout-mode', t); }, tema);
        // El árbol guarda con Quasar LocalStorage («__q_objt|…»).
        const guardado = (k) => page.evaluate((c) => JSON.parse((localStorage.getItem(c) || '[]').replace(/^__q_objt\|/, '')), k);
        const abrir = async () => {
            const t0 = Date.now();
            await page.goto(`${base}/mapa-red`, { waitUntil: 'domcontentloaded', timeout: 200000 });
            await page.waitForFunction(() => window.__maparedMap && document.querySelector('.capas-panel'), null, { timeout: 200000 });
            const ms = Date.now() - t0;
            await tematizar();
            await page.waitForTimeout(12000);
            return ms;
        };
        // Lo que hay en el mapa principal, contado por capa de Leaflet (los trazos pueden ir en canvas).
        const medir = () => page.evaluate(() => {
            const map = window.__maparedMap;
            const m = { zoom: map.getZoom(), marcadores: [], agrupados: [], trazos: 0, cobertura: 0, celdas: map.getContainer().querySelectorAll('.zona-celda-conteo').length, clusters: map.getContainer().querySelectorAll('.marker-cluster').length };
            map.eachLayer((l) => {
                if (l.getAllChildMarkers) m.agrupados.push(...l.getAllChildMarkers().map((h) => h.properties?.key || 'sin-clave'));
                else if (l.feature?.properties?.nap_id) m.cobertura++;
                else if (l.options?.className?.includes('ruta-encendida') || l.options?.className?.includes('ultima-caja')) return;
                else if (l.properties?.key) m.marcadores.push(l.properties.key);
                else if (l.getLatLngs && !l.options?.className) m.trazos++;
            });
            return m;
        });
        const mover = async () => {
            await page.evaluate(() => { const m = window.__maparedMap; m.panBy([140, 70], { animate: false }); m.setZoom(m.getZoom() + 1, { animate: false }); });
            await page.waitForTimeout(5000);
        };
        const marcarTodasLasCapas = async () => {
            await page.evaluate(() => document.querySelectorAll('.capas-panel input[type=checkbox]').forEach((c) => { if (!c.checked) c.click(); }));
            await page.waitForTimeout(5000);
        };
        // Etiquetas a la vista sin pasar el cursor.
        const fijas = async () => {
            await page.mouse.move(2, 2);
            await page.waitForTimeout(800);
            return page.evaluate(() => [...window.__maparedMap.getContainer().querySelectorAll('.leaflet-tooltip')].filter((e) => getComputedStyle(e).visibility !== 'hidden' && getComputedStyle(e).opacity !== '0').length);
        };
        const desmarcarTodasLasCapas = async () => {
            await page.evaluate(() => document.querySelectorAll('.capas-panel input[type=checkbox]').forEach((c) => { if (c.checked) c.click(); }));
            await page.waitForTimeout(5000);
        };
        const resumen = (m) => `elementos ${m.marcadores.length}, trazos ${m.trazos}, cobertura ${m.cobertura}, celdas ${m.celdas}, clusters ${m.clusters}`;
        const limpio = (m) => !m.marcadores.length && !m.cobertura && !m.celdas && !m.clusters;
        try {
            const ms = await abrir();
            punto(`[${tag}] apertura de /mapa-red con el árbol vacío`, true, `${ms} ms`);
            // Centrar en el site, a un zoom en el que «Clientes» y «Drops» ya se verían.
            await page.evaluate(async (id) => {
                const nodos = await (await fetch('/mapa-red/api/projects')).json();
                const s = nodos.find((n) => n.key === `layer-${id}`);
                window.__maparedMap.setView([s.coords.lat, s.coords.lng], 17, { animate: false });
            }, site);
            await marcarTodasLasCapas();
            let m = await medir();
            punto(`[${tag}] árbol vacío + Capas toda marcada = mapa limpio`, limpio(m), resumen(m));
            await mover();
            m = await medir();
            punto(`[${tag}] sigue limpio tras zoom y paneo`, limpio(m), resumen(m));
            await foto('1-vacio');
            await desmarcarTodasLasCapas();
            await page.evaluate(() => window.__maparedMap.setZoom(13, { animate: false }));
            await mover();
            m = await medir();
            let nf = await fijas();
            punto(`[${tag}] CASO NUEVO: árbol vacío y Capas desmarcada = 0 círculos, 0 celdas, 0 etiquetas fijas`, !m.clusters && !m.celdas && !nf, `${resumen(m)}, fijas ${nf}`);
            await foto('1b-vacio-sin-capas');

            // Marcar solo el site (como lo deja el árbol guardado) y recargar.
            await page.evaluate((k) => localStorage.setItem('tickeds-nodes', `__q_objt|${JSON.stringify([k])}`), S);
            const ms2 = await abrir();
            punto(`[${tag}] apertura con el site marcado`, true, `${ms2} ms`);
            await marcarTodasLasCapas();
            await mover();
            m = await medir();
            punto(`[${tag}] solo el site: el mapa muestra únicamente el site`, m.marcadores.length === 1 && m.marcadores[0] === S && !m.celdas && !m.clusters, `${resumen(m)}; marcas ${(await guardado('tickeds-nodes')).length}`);
            await foto('2-solo-site');

            // Encender los puertos PON (la misma lista que escribe el lienzo).
            const puertos = puerto.split(',');
            const rutas = await page.evaluate(async (ps) => Promise.all(ps.map(async (p) => (await fetch(`/mapa-red/api/rutas-encendidas/puerto/${p}`)).json())), puertos);
            const ruta = { cajas: rutas.flatMap((r) => r.cajas), tramos: rutas.flatMap((r) => r.tramos) };
            const ids = puertos.map((p) => `olt-port-out-${p}`);
            await page.evaluate(([es, s]) => {
                const u = document.querySelector('meta[name="user-id"]')?.content || 'anon';
                localStorage.setItem(`mapared-rutas-fijas:${u}:${s}`, JSON.stringify(es));
                es.forEach((id) => window.dispatchEvent(new CustomEvent('mapared:ruta-fija', { detail: { id, encendida: true } })));
            }, [ids, site]);
            await page.waitForFunction(() => !/calculando/.test(document.querySelector('.mapared-rutas-enc')?.textContent || ''), null, { timeout: 90000 });
            await page.waitForTimeout(5000);
            const porRuta = await guardado('tickeds-por-ruta');
            const cajas = [...new Set(ruta.cajas.map((c) => `layer-${c.id}`))];
            const marcadasCajas = porRuta.filter((k) => cajas.includes(k)).length;
            const esperadas = cajas.filter((k) => k !== S).length;
            punto(`[${tag}] el árbol marca las cajas de la ruta`, marcadasCajas === esperadas, `${marcadasCajas} de ${esperadas} cajas (${porRuta.length} marcas por ruta)`);
            m = await medir();
            const permitidas = new Set([...(await guardado('tickeds-nodes')), ...cajas, ...ruta.tramos.map((t) => `layer-${t.layer_id}`), S]);
            // Bajo zoom 17 el mapa agrupa lo cercano: un círculo con número vale si todo lo que junta es de la ruta o está marcado.
            const intrusos = [...m.marcadores, ...m.agrupados].filter((k) => !permitidas.has(k));
            punto(`[${tag}] CASO DOS: solo el site y la ruta, con Capas toda marcada`, !intrusos.length && !m.celdas && (!m.clusters || m.zoom < 17), `zoom ${m.zoom}, ${resumen(m)}, agrupados ${m.agrupados.length}; fuera de la ruta ${intrusos.length}`);

            // CASO NUEVO con ruta: Capas desmarcada deja solo la línea y los íconos de la ruta.
            await desmarcarTodasLasCapas();
            // Etiquetas: ninguna fija a ningún zoom; al pasar el cursor sale y queda dentro del mapa.
            const ultima = ruta.cajas.find((c) => c.ultima);
            const zoomEn = async (z) => { await page.evaluate(([p, zz]) => { window.__maparedMap.setView(p, zz, { animate: false }); }, [[ultima.posicion.lat, ultima.posicion.lng], z]); await page.waitForTimeout(3500); };
            for (const [z, n] of [[14, '3-ruta-lejos'], [18, '4-ruta-cerca']]) {
                await zoomEn(z);
                m = await medir();
                nf = await fijas();
                punto(`[${tag}] zoom ${z} con ${puertos.length} ruta(s) y Capas desmarcada: 0 círculos y 0 etiquetas fijas`, !m.clusters && !m.celdas && !nf, `${resumen(m)}, fijas ${nf}`);
                await foto(n);
            }
            // La caja queda a 30 px del borde izquierdo y se le pasa el cursor, a una altura sin botones del mapa encima.
            const libre = await page.evaluate(([p]) => {
                const mp = window.__maparedMap; const c = mp.getContainer().getBoundingClientRect(); const t = mp.getSize();
                const y = [0.5, 0.65, 0.8, 0.35, 0.2].map((f) => Math.round(t.y * f))
                    .find((v) => { const e = document.elementFromPoint(c.left + 30, c.top + v); return e && mp.getContainer().contains(e) && !e.closest('.leaflet-control'); });
                if (y === undefined) return false;
                mp.setView(p, 18, { animate: false });
                mp.panBy([t.x / 2 - 30, t.y / 2 - y], { animate: false });
                return true;
            }, [[ultima.posicion.lat, ultima.posicion.lng]]);
            await page.waitForTimeout(3500);
            const en = await page.evaluate(([p]) => { const mp = window.__maparedMap; const c = mp.getContainer().getBoundingClientRect(); const q = mp.latLngToContainerPoint(p); return { x: c.left + q.x, y: c.top + q.y }; }, [[ultima.posicion.lat, ultima.posicion.lng]]);
            await page.mouse.move(en.x, en.y);
            await page.waitForTimeout(1500);
            const tip = await page.evaluate(() => {
                const c = window.__maparedMap.getContainer().getBoundingClientRect();
                const r = [...document.querySelectorAll('.mapared-ultima-caja__tip')].map((x) => x.getBoundingClientRect());
                return { n: r.length, fuera: r.filter((a) => a.left < c.left - 1 || a.right > c.right + 1).length };
            });
            punto(`[${tag}] al pasar el cursor junto al borde: sale la leyenda y no se corta`, libre && tip.n > 0 && !tip.fuera, `${libre ? '' : 'borde izquierdo tapado por botones; '}${tip.n} visibles, cortadas ${tip.fuera}`);
            await foto('4b-cursor-borde');

            // Apagar todas las rutas encendidas (con una sola no hay «Apagar todas»): se desmarca solo lo de ellas.
            await page.locator(puertos.length > 1 ? '.mapared-rutas-enc__todas' : '.mapared-rutas-enc__apagar').first().click();
            await page.waitForTimeout(4000);
            const tras = await guardado('tickeds-nodes');
            punto(`[${tag}] apagar desmarca solo lo de la ruta`, (await guardado('tickeds-por-ruta')).length === 0 && tras.length === 1 && tras[0] === S, `marcas ${tras.length}`);
            await mover();
            m = await medir();
            punto(`[${tag}] queda como antes y no reaparece nada`, m.marcadores.every((k) => k === S) && !m.celdas && !m.cobertura, resumen(m));
            await foto('5-apagada');

            // Menú del árbol: «Encender toda la rama» y apagarla.
            await page.evaluate(async (id) => {
                const nodos = await (await fetch('/mapa-red/api/projects')).json();
                const por = new Map(nodos.map((n) => [n.key, n]));
                const abiertas = ['root-node'];
                for (let n = por.get(`layer-${id}`); n?.parent_key; n = por.get(n.parent_key)) abiertas.push(n.parent_key);
                localStorage.setItem('expanded-nodes', `__q_objt|${JSON.stringify(abiertas)}`);
            }, site);
            await abrir();
            const boton = page.locator(`[id="node-${S}"] .menu-rama`).first();
            // Con varias combinaciones a la vez el árbol tarda más: se espera al nodo y a las marcas, no un tiempo fijo.
            await boton.waitFor({ state: 'attached', timeout: 60000 }).catch(() => {});
            const marcas = (cond) => page.waitForFunction((c) => { const n = JSON.parse((localStorage.getItem('tickeds-nodes') || '[]').replace(/^__q_objt\|/, '')).length; return c === 'rama' ? n > 1 : n <= 1; }, cond, { timeout: 45000 }).catch(() => {});
            if (await boton.count()) {
                await boton.scrollIntoViewIfNeeded().catch(() => {});
                await boton.click({ force: true });
                await page.locator('.q-menu .q-item', { hasText: 'Encender toda la rama' }).click();
                await marcas('rama');
                await page.waitForTimeout(8000);
                const on = (await guardado('tickeds-nodes')).length;
                punto(`[${tag}] «Encender toda la rama» desde el site`, on > 1, `marcar el site = 1; toda la rama = ${on}`);
                await foto('6-rama');
                await boton.click({ force: true });
                await page.locator('.q-menu .q-item', { hasText: 'Apagar toda la rama' }).click();
                await marcas('mano');
                await page.waitForTimeout(3000);
                const off = await guardado('tickeds-nodes');
                punto(`[${tag}] «Apagar toda la rama» conserva lo marcado a mano`, off.length === 1 && off[0] === S, `quedan ${off.length}`);
            } else punto(`[${tag}] menú de rama en el árbol`, false, 'no se encontró el nodo del site en el árbol');
            if (process.env.ARBOL !== undefined) punto(`[${tag}] el árbol cargado es el pedido`, arbolPedido.has('esqueleto') === (process.env.ARBOL === '1'), [...arbolPedido].join('+') || 'árbol completo');
            punto(`[${tag}] sin errores de JavaScript`, !errores.length, errores.slice(0, 3).join(' | ') || '0');
        } catch (e) {
            punto(`[${tag}] recorrido completo`, false, e.message.split('\n')[0]);
            await foto('error');
        }
        fs.writeFileSync(`${OUT}/resultado.json`, JSON.stringify(res, null, 1));
        await ctx.close();
    };
    const cola = ANCHOS.flatMap((w) => TEMAS.flatMap((tema) => ZONAS.map((zona) => ({ w, tema, zona }))));
    await Promise.all(Array.from({ length: CONCURRENCIA }, async () => { while (cola.length) await recorrer(cola.shift()); }));
    await browser.close();
    const f = res.filter((r) => !r.ok).length;
    console.log(`\n${res.length} puntos: ${res.length - f} pasan, ${f} fallan${JS_DIR ? ' (paquete local)' : ''} en ${Math.round((Date.now() - inicio) / 1000)} s`);
    process.exit(f ? 1 : 0);
})();
