// #2227 — Paridad del árbol del mapa: la misma pantalla con el árbol completo y con el ligero.
// Recorre marcas guardadas, filtro, casilla, arrastre (el POST se captura y se aborta), ?nodo= con configuración
// y la recarga con el diálogo abierto (se reabre desde lo guardado en el navegador).
// Uso: JS_DIR=<public/js compilado> node deploy/circuito/medicion/arbol-ligero-paridad.cjs [baseUrl]
//   MODOS=completo,ligero · PASOS=marcas,casilla,arrastre,filtro,enlace,recarga  recortan (recarga necesita enlace antes) la corrida
//   VISTAS=1366:light,1920:dark   OUT=<carpeta de capturas, fuera del repo>
// Requiere la sesión compartida del 80. Solo DEV. Solo lectura. No imprime nombres ni datos: solo conteos e igualdades.
const fs = require('fs');
const path = require('path');
const crypto = require('crypto');
const { chromium } = require('/var/www/megaisp/node_modules/playwright');
const SESION = '/home/meganet/circuito/sesion-80/prueba_admin.json';
const base = process.argv[2] || 'http://192.168.105.11';
const JS_DIR = process.env.JS_DIR || null;
const OUT = process.env.OUT || '/home/meganet/circuito/capturas-2227/paridad';
const VISTAS = (process.env.VISTAS || '1366:light,1920:dark').split(',').map((v) => v.split(':'));
const MODOS = (process.env.MODOS || 'completo,ligero').split(',');
const PASOS = (process.env.PASOS || 'marcas,casilla,arrastre,filtro,enlace,recarga').split(',');
const POST_OK = ['/all-view-has-permission'];
const huella = (v) => crypto.createHash('sha1').update(JSON.stringify(v)).digest('hex').slice(0, 10);
const q = (v) => `__q_objt|${JSON.stringify(v)}`; // formato de Quasar LocalStorage

(async () => {
    fs.mkdirSync(OUT, { recursive: true });
    const browser = await chromium.launch();
    const api = await browser.newContext({ storageState: SESION });
    const nodos = await (await api.request.get(`${base}/mapa-red/api/projects`, { timeout: 180000 })).json();
    await api.close();
    const por = new Map(nodos.map((n) => [n.key, n]));
    const ancestros = (n) => { const a = ['root-node']; for (let x = n; x?.parent_key; x = por.get(x.parent_key)) a.push(x.parent_key); return a; };
    const hijos = new Map();
    nodos.forEach((n) => hijos.set(n.parent_key, [...(hijos.get(n.parent_key) ?? []), n]));
    // Un nodo con coordenadas vacías ([]) corta la tanda de dibujo en ambos modos: queda fuera de la comparación.
    const capas = nodos.filter((n) => n.is_layer && n.coords && !(Array.isArray(n.coords) && !n.coords.length));
    const cajas = capas.filter((n) => n.dialog === 'service_box');
    const marcas = [...cajas.slice(0, 30), ...capas.filter((n) => n.dialog === 'route').slice(0, 20)].map((n) => n.key);
    // Carpeta pequeña con al menos tres elementos hermanos, para la casilla y el arrastre.
    const carpeta = [...hijos].filter(([k, h]) => por.get(k)?.classification === 'project' && h.length >= 3 && h.length <= 25 && h.filter((n) => n.coords).length >= 3)[0];
    const [origen, destino, tercero] = carpeta[1].filter((n) => n.coords);
    const caja = cajas[50];
    const texto = String(caja.name).slice(0, 6);
    const resultados = {};

    for (const [ancho, tema] of VISTAS) {
        for (const modo of MODOS) {
            const tag = `${ancho}-${tema}-${modo}`;
            const ctx = await browser.newContext({ storageState: SESION, viewport: { width: Number(ancho), height: 800 } });
            await ctx.addInitScript(([m, ab, ligero]) => {
                if (sessionStorage.getItem('p2227')) return;
                sessionStorage.setItem('p2227', '1');
                Object.keys(localStorage).filter((k) => /^mapared-|ticked|tocadas|ramas|expanded|dialog-config|layer-config|filter-tree/.test(k)).forEach((k) => localStorage.removeItem(k));
                localStorage.setItem('tickeds-nodes', m);
                localStorage.setItem('expanded-nodes', ab);
                localStorage.setItem('mapared-arbol-ligero', ligero);
            }, [q(marcas), q(ancestros(origen)), modo === 'ligero' ? '1' : '0']);
            const page = await ctx.newPage();
            const errores = [], pedidas = {}, escrituras = [];
            let enPaso = '';
            page.on('pageerror', (e) => {
                errores.push(`${e.message.slice(0, 120)} (paso ${enPaso})`);
                if (process.env.PILA) console.log(`PILA ${tag} ${enPaso}\n${(e.stack || '').split('\n').slice(0, 14).join('\n')}`);
            });
            await page.route('**/*', (rt) => {
                const r = rt.request(); const u = new URL(r.url());
                if (r.method() !== 'GET' && !(r.method() === 'POST' && POST_OK.includes(u.pathname))) {
                    if (u.pathname.includes('/projects/move-')) escrituras.push({ ruta: u.pathname, cuerpo: r.postData() });
                    return rt.abort();
                }
                if (u.pathname.startsWith('/mapa-red/api/projects')) pedidas[u.pathname] = (pedidas[u.pathname] || 0) + 1;
                if (JS_DIR && /^\/js\/.+\.js$/.test(u.pathname)) {
                    const f = path.join(JS_DIR, u.pathname.replace(/^\/js\//, ''));
                    if (fs.existsSync(f)) return rt.fulfill({ path: f, contentType: 'application/javascript' });
                }
                return rt.continue();
            });
            const r = {};
            const tematizar = () => page.evaluate((t) => { document.documentElement.setAttribute('data-layout-mode', t); document.body.setAttribute('data-layout-mode', t); }, tema);
            const foto = (n) => page.screenshot({ path: `${OUT}/${tag}-${n}.png`, timeout: 30000 }).catch(() => {});
            const abrir = async (url) => {
                await page.goto(`${base}${url}`, { waitUntil: 'domcontentloaded', timeout: 150000 });
                await page.waitForFunction(() => window.__maparedMap && document.getElementById('node-network-root'), null, { timeout: 150000 });
                await tematizar();
                await page.waitForTimeout(9000);
            };
            const dibujado = () => page.evaluate(() => {
                const claves = []; let trazos = 0;
                window.__maparedMap.eachLayer((l) => {
                    if (l.getAllChildMarkers) claves.push(...l.getAllChildMarkers().map((h) => h.properties?.key));
                    else if (l.properties?.key) claves.push(l.properties.key);
                    if (l.getLatLngs && l.properties?.key) trazos++;
                });
                return { claves: [...new Set(claves.filter(Boolean))].sort(), trazos };
            });
            // Un elemento marcado solo se ve si su tipo está encendido en «Capas».
            const capasEncendidas = async () => {
                await page.evaluate(() => document.querySelectorAll('.capas-panel input[type=checkbox]').forEach((c) => { if (!c.checked) c.click(); }));
                await page.waitForTimeout(5000);
            };
            // El mapa solo conserva lo que está a la vista: se centra en lo que se va a medir.
            const centrar = async (n, zoom) => {
                await page.evaluate(([c, z]) => window.__maparedMap.setView(c, z, { animate: false }), [n.coords, zoom]);
                await page.waitForTimeout(4000);
            };
            const paso = async (nombre, fn) => { if (!PASOS.includes(nombre)) return; enPaso = nombre; try { await fn(); } catch (e) { r[`${nombre}Error`] = e.message.split('\n')[0].slice(0, 160); await foto(`${nombre}-error`); } };

            await paso('marcas', async () => {
                await abrir('/mapa-red');
                await capasEncendidas();
                await centrar(cajas[0], 15);
                const d = await dibujado();
                r.marcas = { dibujados: d.claves.length, trazos: d.trazos, huella: huella(d.claves) };
                await foto('1-marcas');
            });
            await paso('casilla', async () => {
                const casilla = page.locator(`.q-tree__node-header:has([id="node-${origen.key}"]) .q-checkbox`).first();
                await casilla.waitFor({ state: 'attached', timeout: 30000 });
                const esta = async () => (await dibujado()).claves.includes(origen.key);
                await centrar(origen, 18);
                const antes = await esta();
                await casilla.evaluate((el) => el.click()); await page.waitForTimeout(5000);
                const prendida = await esta();
                await casilla.evaluate((el) => el.click()); await page.waitForTimeout(3000);
                r.casilla = { antes, prendida, apagada: !(await esta()) };
            });
            await paso('arrastre', async () => {
                await page.evaluate(([o, d]) => {
                    const de = document.getElementById(`node-${o}`), a = document.getElementById(`node-${d}`);
                    const dt = new DataTransfer(); const c = a.getBoundingClientRect();
                    const ev = (el, t) => el.dispatchEvent(new DragEvent(t, { bubbles: true, cancelable: true, dataTransfer: dt, clientX: c.left + 10, clientY: c.bottom - 2 }));
                    ev(de, 'dragstart'); ev(a, 'dragover'); ev(a, 'drop'); ev(de, 'dragend');
                }, [origen.key, (tercero || destino).key]);
                await page.waitForTimeout(3000);
                const e = escrituras[0];
                const p = e ? JSON.parse(e.cuerpo).positions : null;
                r.arrastre = e ? { elementos: p.layers.length, carpetas: p.folders.length, huella: huella([e.ruta, p]) } : 'sin petición';
            });
            await paso('filtro', async () => {
                await abrir('/mapa-red');
                const filas = () => page.locator('.q-tree__node-header').count();
                const antes = await filas();
                await page.locator('.mapared-buscador-arbol input').first().fill(texto);
                await page.locator('.mapared-filtro-resumen').waitFor({ timeout: 30000 });
                await page.waitForTimeout(3000);
                const resumen = await page.locator('.mapared-filtro-resumen').textContent();
                const ramas = await page.locator('.mapared-coincidencias-rama').allTextContents();
                const con = await filas();
                await foto('2-filtro');
                await page.locator('.mapared-buscador-arbol input').first().fill('');
                await page.waitForTimeout(3000);
                r.filtro = { filas: con, ramas: ramas.length, huella: huella([resumen.trim(), ramas]), vuelve: (await filas()) === antes };
            });
            const dialogo = async () => {
                const e = await page.evaluate(() => ({
                    ficha: !!document.querySelector('.element-side-panel'),
                    dialogos: document.querySelectorAll('.q-dialog').length,
                    campos: [...document.querySelectorAll('.q-dialog input, .q-dialog textarea')].map((i) => i.value),
                    coords: document.querySelector('.element-side-panel__coords')?.textContent.trim() || '',
                }));
                return { ficha: e.ficha, dialogos: e.dialogos, campos: e.campos.length, huella: huella([e.campos, e.coords]), coords: e.coords.length > 0 };
            };
            await paso('enlace', async () => {
                await abrir(`/mapa-red?nodo=caja:${caja.id}&abrir=configuracion`);
                await page.waitForTimeout(10000);
                r.enlace = await dialogo();
                await foto('3-enlace');
            });
            await paso('recarga', async () => {
                await abrir('/mapa-red');
                await page.waitForTimeout(10000);
                r.recarga = await dialogo();
                await foto('4-recarga');
            });
            r.pedidas = pedidas;
            r.errores = [...new Set(errores)];
            resultados[tag] = r;
            console.log(JSON.stringify({ tag, ...r }));
            await ctx.close();
        }
        const a = resultados[`${ancho}-${tema}-completo`], b = resultados[`${ancho}-${tema}-ligero`];
        for (const k of a && b ? PASOS : []) {
            const igual = a[k] !== undefined && JSON.stringify(a[k]) === JSON.stringify(b[k]);
            console.log(`${igual ? 'IGUAL    ' : 'DISTINTO '} ${ancho}-${tema} ${k}`);
        }
    }
    fs.writeFileSync(`${OUT}/resultado.json`, JSON.stringify(resultados, null, 1));
    await browser.close();
})().catch((e) => { console.error(e.message); process.exit(1); });
