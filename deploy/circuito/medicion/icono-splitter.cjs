// #2290 — captura el icono del splitter en cada lugar donde sale (Mapa de red y módulo viejo), 1366/1920, claro y oscuro.
// Solo DEV y SIN ESCRIBIR: cualquier petición que no sea GET (salvo preferencias) se aborta.
// Las capturas muestran el mapa real: NUNCA guardarlas en rutas públicas.
// Uso: PUBLIC=<public/ de la rama> SESION=<storageState.json> OUT=<carpeta> node deploy/circuito/medicion/icono-splitter.cjs
//      [COMBOS=1366:light,…] [LUGARES=mapared-empalme,…]
const fs = require('fs');
const path = require('path');
const { chromium } = require('/var/www/megaisp/node_modules/playwright');
const { PUBLIC, SESION, OUT } = process.env;
const BASE = 'http://192.168.105.11';
// [clave, pantalla, id del elemento, tipo]
const TODOS = [
    ['mapared-empalme', 'mapared', 3869, 'junction_box'], ['mapared-servicio', 'mapared', 8849, 'service_box'],
    ['mapared-rack', 'mapared', 9658, 'cupboard'], ['mapared-site', 'mapared', 9688, 'site'],
    ['mapas-empalme', 'mapas', 3869, 'junction_box'], ['mapas-servicio', 'mapas', 8849, 'service_box'],
    ['mapas-rack', 'mapas', 9658, 'cupboard'], ['mapas-site', 'mapas', 9688, 'site'],
];

(async () => {
    const solo = (process.env.LUGARES || '').split(',').filter(Boolean);
    const lugares = TODOS.filter((l) => !solo.length || solo.includes(l[0]));
    const combos = (process.env.COMBOS || '1366:light,1366:dark,1920:light,1920:dark').split(',').map((c) => c.split(':'));
    const browser = await chromium.launch();
    let fallas = 0;
    const revisar = async ([clave, pantalla, id, tipo]) => {
            const [w, tema] = combos[0];
            const ancho = Number(w), tag = clave;
            const ctx = await browser.newContext({ storageState: SESION, viewport: { width: ancho, height: ancho === 1366 ? 768 : 1000 } });
            await ctx.addInitScript((t) => { try { sessionStorage.setItem('layout-mode', t); } catch (e) {} }, tema);
            const page = await ctx.newPage();
            const errores = [], abortadas = [];
            page.on('pageerror', (e) => errores.push(e.message.slice(0, 160)));
            const t0 = Date.now();
            page.on('response', (r) => { if (r.status() >= 400) console.log(tag, r.status(), new URL(r.url()).pathname); });
            await page.route('**/*', (rt) => {
                const rq = rt.request(), u = new URL(rq.url());
                if (rq.method() !== 'GET' && !/preferencias|all-view-has-permission|layers\/configuration\//.test(u.pathname)) { abortadas.push(`${rq.method()} ${u.pathname}`); return rt.abort(); }
                // El JavaScript sale del build de la rama; lo demás, del 80.
                const local = /^\/js\/.+\.js$/.test(u.pathname) && path.join(PUBLIC, u.pathname);
                if (local && fs.existsSync(local)) return rt.fulfill({ path: local, contentType: 'application/javascript' });
                return rt.continue();
            });
            try {
                const url = pantalla === 'mapared' ? `${BASE}/mapa-red?nodo=caja:${id}&abrir=configuracion&pestana=conexiones` : `${BASE}/mapas`;
                await page.goto(url, { waitUntil: 'domcontentloaded', timeout: 90000 });
                if (pantalla === 'mapas') {
                    // El módulo viejo no abre por enlace: se enciende su diálogo desde el estado del componente.
                    await page.waitForFunction(([i, t]) => {
                        const buscar = (v) => {
                            if (!v) return null;
                            if (v.component) { const s = v.component.setupState; return s?.dialogs && 'junction_box_config' in s.dialogs ? s : buscar(v.component.subTree); }
                            if (v.suspense) return buscar(v.suspense.activeBranch);
                            return Array.isArray(v.children) ? v.children.reduce((a, h) => a || buscar(h), null) : null;
                        };
                        const raiz = [...document.querySelectorAll('*')].find((e) => e.__vue_app__);
                        const s = raiz && buscar(raiz._vnode);
                        if (!s) return false;
                        s.currentObject = { id: i, name: 'de muestra', dialog: t, data: {}, coords: {} };
                        s.dialogs[`${t}_config`] = true;
                        return true;
                    }, [id, tipo], { timeout: 90000, polling: 1000 });
                }
                const dlg = page.locator('.q-dialog').last();
                await page.locator('.q-dialog .q-toolbar').first().waitFor({ timeout: 150000 });
                console.log(tag, 'diálogo', ((Date.now() - t0) / 1000).toFixed(1), 's');
                let icono;
                if (tipo === 'junction_box' || tipo === 'service_box') {
                    await dlg.locator('.q-tab', { hasText: 'Charola-1' }).first().click({ timeout: 90000 });
                    icono = page.locator('.q-dialog .q-toolbar .q-btn .icono-splitter').first();
                } else {
                    const tab = dlg.locator('.q-tab').filter({ hasText: /Dispositivos|Config|Conex|settings|cable|device/i }).first();
                    if (pantalla === 'mapas' || tipo === 'cupboard') await (await tab.count() ? tab : dlg.locator('.q-tab').nth(1)).click({ timeout: 60000 });
                    if (tipo === 'cupboard') icono = page.locator('.q-dialog .q-toolbar .q-btn .icono-splitter').first();
                    else {
                        // Menú «+» de un rack del site: es el que trae el renglón «Splitter».
                        const mas = page.locator('.q-dialog .q-btn:has(.q-menu), .q-dialog .q-item .q-btn:has(i.q-icon:text-is("add"))');
                        await mas.first().waitFor({ timeout: 90000 });
                        icono = page.locator('.q-menu .q-item .icono-splitter').first();
                        for (let n = 0; n < (await mas.count()) && !(await icono.count()); n++) {
                            await mas.nth(n).click({ timeout: 5000 }).catch(() => {});
                            await page.waitForTimeout(700);
                            if (!(await icono.count())) await page.keyboard.press('Escape');
                        }
                    }
                }
                await icono.waitFor({ state: 'visible', timeout: 60000 });
                for (const [an, te] of combos) {
                    await page.setViewportSize({ width: Number(an), height: Number(an) === 1366 ? 768 : 1000 });
                    await page.evaluate((t) => { document.documentElement.setAttribute('data-layout-mode', t); document.body.setAttribute('data-layout-mode', t); }, te);
                    await page.waitForTimeout(900);
                    const m = await icono.evaluate((x) => {
                        const r = x.getBoundingClientRect(), b = x.closest('.q-btn');
                        return { lado: [Math.round(r.width), Math.round(r.height)], color: getComputedStyle(x).color, fondoBoton: b ? getComputedStyle(b).backgroundColor : null };
                    });
                    if (m.lado[0] !== 24 || m.lado[1] !== 24) fallas++;
                    await page.screenshot({ path: `${OUT}/${tag}-${an}-${te}.png` });
                    const marco = icono.locator('xpath=ancestor::*[contains(@class,"q-menu") or contains(@class,"q-toolbar")][1]');
                    await marco.screenshot({ path: `${OUT}/${tag}-${an}-${te}-detalle.png` });
                    console.log(tag, an, te, JSON.stringify(m));
                }
                console.log(tag, 'errores:', JSON.stringify(errores), 'abortadas:', JSON.stringify(abortadas));
                if (errores.length) fallas++;
            } catch (e) {
                fallas++; console.log(tag, 'FALLA', e.message.slice(0, 600), JSON.stringify(errores), page.url(), JSON.stringify(abortadas));
                await page.screenshot({ path: `${OUT}/${tag}-falla.png` }).catch(() => {});
            }
            await ctx.close();
    };
    const paralelo = Number(process.env.PARALELO || 2);
    for (let n = 0; n < lugares.length; n += paralelo) await Promise.all(lugares.slice(n, n + paralelo).map(revisar));
    await browser.close();
    console.log('fallas', fallas);
    process.exit(fallas ? 1 : 0);
})();
