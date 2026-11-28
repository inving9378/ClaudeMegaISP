// #1669 (S3 de #1666) — regresión de navegador: disposición de puertos y anclaje de líneas en la
// configuración de un site, a 100/75/50 % de zoom. SOLO LECTURA: los equipos de prueba se inyectan en la
// respuesta (en memoria) de POST /mapa-red/api/layers/configuration/{id} y toda petición que no sea GET a
// /mapa-red/api/** se aborta (la única POST permitida es esa lectura). Ver README.md.
// Uso: BASE=http://127.0.0.1:8081 node tests/e2e/mapared/disposiciones.e2e.mjs
import { createRequire } from "node:module";
import { execFileSync } from "node:child_process";
import { writeFileSync } from "node:fs";
import path from "node:path";

const require = createRequire(import.meta.url);
const { chromium } = require("playwright");
const BASE = process.env.BASE ?? "http://127.0.0.1:8081";
const SALIDA = process.env.SALIDA ?? "/tmp/mapared-e2e-resultados.json";
const ZOOMS = [1, 0.75, 0.5];
const TOL = 2; // px
const php = (codigo) => execFileSync("php", ["artisan", "tinker", "--execute=" + codigo], { encoding: "utf8" }).trim();

// ── Usuario temporal (nunca se toca una contraseña real) ─────────────────────────────────────────────
const LOGIN = `e2e_mapared_${Date.now()}`;
const CLAVE = `E2e-${Math.random().toString(36).slice(2)}-Aa1`;
const crearUsuario = () =>
    php(
        `$u=new \\App\\Models\\User(); $u->name="E2E Mapa Red"; $u->login_user="${LOGIN}"; $u->email="${LOGIN}@example.invalid"; ` +
            `$u->password=app(\\App\\Services\\Security\\PasswordService::class)->make("${CLAVE}"); $u->save(); $u->assignRole("super-administrator"); echo "ok";`
    );
const borrarUsuario = () => php(`\\App\\Models\\User::where("login_user","${LOGIN}")->get()->each->delete(); echo "borrado";`);
const sitioDePrueba = () =>
    process.env.SITE_ID ??
    php(`echo \\App\\Modules\\Addons\\MapaRed\\Models\\MapaRedLayer::where("dialog","site")->orderBy("id")->value("id");`).split("\n").pop();

// ── Equipos sintéticos (datos genéricos) ─────────────────────────────────────────────────────────────
let secuencia = 900000000;
const puertos = (dev, n, tipo = "in", extra = {}) =>
    Array.from({ length: n }, (_, i) => {
        const id = ++secuencia;
        return { id, name: String(i + 1).padStart(2, "0"), type: tipo, orientation: "left", device_id: dev, client_id: null, connected: false, card: null, zone: null, data: null, selected: false, encendido: false, element_id: `${dev}-p-${id}`, device_type: "x", model_type: "App\\Modules\\Addons\\MapaRed\\Models\\MapaRedDevicePort", ...extra };
    });
const extremosPorCaso = {};
const equipo = (nombre, tipo, n, data, rackId, u) => {
    const id = ++secuencia;
    const ports = puertos(id, n);
    extremosPorCaso[nombre] = [ports[0].element_id, ports[1].element_id];
    return { id, name: nombre, type: tipo, position_x: 20, position_y: 20, orientation: "right", layer_id: 0, parent_id: rackId, rack_u: u, alto_u: null, data, ports, devices: [], active: "in" };
};
export const CASOS = [
    { clave: "1fila-izq", tipo: "switch", n: 24, data: { disposicion: { filas: 1, origen: "izq" } }, uno: { col: "izq", fila: "unica" } },
    { clave: "1fila-der", tipo: "switch", n: 24, data: { disposicion: { filas: 1, origen: "der" } }, uno: { col: "der", fila: "unica" } },
    { clave: "2filas-impares", tipo: "switch", n: 24, data: { disposicion: { filas: 2, orden: "impares_arriba" } }, uno: { col: "izq", fila: "arriba" } },
    { clave: "2filas-pares", tipo: "switch", n: 24, data: { disposicion: { filas: 2, orden: "pares_arriba" } }, uno: { col: "izq", fila: "abajo" } },
    { clave: "2filas-porfilas", tipo: "switch", n: 24, data: { disposicion: { filas: 2, orden: "por_filas" } }, uno: { col: "izq", fila: "arriba" } },
    { clave: "switch-sfp", tipo: "switch", n: 28, data: { disposicion: { filas: 1, origen: "izq" } }, uno: { col: "izq", fila: "unica" } },
    { clave: "odf-12x8-buffer", tipo: "organizer", n: 96, data: { rows: 8, columns: 12, cuadricula: true, buffer12: true, colores_hilo: "tia598_12" }, uno: { col: "izq", fila: "arriba", sinMarca: true }, fibras: 12 },
];

// ── Medición dentro de la página ─────────────────────────────────────────────────────────────────────
const medir = (nombre) => {
    const r = (el) => { const b = el.getBoundingClientRect(); return { x: b.left, y: b.top, w: b.width, h: b.height, r: b.right, b: b.bottom }; };
    const placa = [...document.querySelectorAll(".mr-placa-equipo")].find((e) => e.querySelector(".mr-placa-equipo__nombre")?.textContent.startsWith(nombre));
    if (!placa) return { error: "placa no encontrada" };
    const cuerpo = placa.querySelector(".mr-placa-equipo__cuerpo") ?? placa;
    const area = r(cuerpo);
    const pts = [...placa.querySelectorAll(".mr-puerto")].map((p) => ({ el: p, ...r(p) }));
    const choques = [];
    for (let i = 0; i < pts.length; i++) for (let j = i + 1; j < pts.length; j++) {
        const a = pts[i], b = pts[j];
        const ox = Math.min(a.r, b.r) - Math.max(a.x, b.x), oy = Math.min(a.b, b.b) - Math.max(a.y, b.y);
        if (ox > 0.5 && oy > 0.5) choques.push([i + 1, j + 1, +ox.toFixed(1), +oy.toFixed(1)]);
    }
    const fuera = pts.filter((p) => p.x < area.x - 0.5 || p.r > area.r + 0.5 || p.y < area.y - 0.5 || p.b > area.b + 0.5).length;
    const primero = placa.querySelector(".mr-puerto__primero")?.closest(".mr-puerto");
    // El puerto 1 se localiza por su marca «1º»; donde la marca no aplica por diseño (ODF) es el primero en el DOM.
    const p1 = primero ? r(primero) : pts[0] ? r(pts[0].el) : null;
    const aviso = !!placa.querySelector(".mr-placa-equipo__avisoU");
    const xs = pts.map((p) => p.x), ys = pts.map((p) => p.y);
    const fibras = [...placa.querySelectorAll(".mr-fibras:not(.mr-fibras--abajo) .mr-fibra")].map(r);
    // Columnas = puertos de la primera fila visual, ordenados por x (agrupar con Math.round partía una columna en dos).
    const y0 = Math.min(...ys);
    const colsX = pts.filter((p) => p.y < y0 + 2).map((p) => p.x + p.w / 2).sort((a, b) => a - b);
    return { area, n: pts.length, choques, fuera, aviso, marca: !!primero, p1, minX: Math.min(...xs), maxX: Math.max(...pts.map((p) => p.r)), minY: Math.min(...ys), maxY: Math.max(...pts.map((p) => p.b)), fibras, colsX };
};

const evaluar = (caso, m) => {
    const fallas = [];
    if (m.error) return [m.error];
    if (m.n !== caso.n) fallas.push(`puertos dibujados ${m.n} ≠ ${caso.n}`);
    if (m.choques.length) fallas.push(`${m.choques.length} puertos encimados (p. ej. ${m.choques[0].join("/")} px)`);
    // Por diseño: si el equipo no cabe con el puerto mínimo, la app recorta y lo avisa con el icono ámbar de la
    // cabecera. Solo es falla el recorte SIN aviso.
    if (m.fuera && !m.aviso) fallas.push(`${m.fuera} puertos fuera del equipo sin aviso de recorte`);
    if (!caso.uno.sinMarca && !m.marca) fallas.push("sin marca «1º»");
    if (caso.uno.sinMarca && m.marca) fallas.push("marca «1º» donde no aplica (ODF en modo buffer)");
    if (m.p1) {
        const mitadX = (m.minX + m.maxX) / 2, mitadY = (m.minY + m.maxY) / 2;
        const cx = m.p1.x + m.p1.w / 2, cy = m.p1.y + m.p1.h / 2;
        if (caso.uno.col === "izq" && !(cx < mitadX)) fallas.push(`puerto 1 no está a la izquierda (x=${cx.toFixed(1)}, mitad=${mitadX.toFixed(1)})`);
        if (caso.uno.col === "der" && !(cx > mitadX)) fallas.push(`puerto 1 no está a la derecha (x=${cx.toFixed(1)}, mitad=${mitadX.toFixed(1)})`);
        if (caso.uno.fila === "arriba" && !(cy < mitadY)) fallas.push(`puerto 1 no está en la fila de arriba (y=${cy.toFixed(1)}, mitad=${mitadY.toFixed(1)})`);
        if (caso.uno.fila === "abajo" && !(cy > mitadY)) fallas.push(`puerto 1 no está en la fila de abajo (y=${cy.toFixed(1)}, mitad=${mitadY.toFixed(1)})`);
    }
    if (caso.fibras) {
        if (m.fibras.length !== caso.fibras) fallas.push(`encabezado con ${m.fibras.length} fibras ≠ ${caso.fibras}`);
        else {
            const peor = Math.max(...m.fibras.map((f, i) => { const c = m.colsX[i]; return c === undefined ? 99 : Math.abs(f.x + f.w / 2 - c); }));
            if (peor > 6) fallas.push(`encabezado desalineado con sus columnas hasta ${peor.toFixed(1)} px`);
        }
    }
    return fallas;
};
const notas = (m) => (m.fuera && m.aviso ? [`${m.fuera} puertos recortados con aviso (por diseño)`] : []);

// Extremo de cada línea dibujada vs rectángulo de su puerto (tolerancia TOL px). Los trazos del site son
// subtrazados «M x,y … x,y» dentro de .mr-cable; se pasan a coordenadas de pantalla con la matriz del <svg>.
const medirLineas = ({ ids, tol }) => {
    const svg = document.querySelector("svg.map-connections-overlay");
    const trazo = svg?.querySelector(".mr-cable__trazo, .mr-cable__contorno");
    if (!svg || !trazo) return { error: "sin líneas dibujadas" };
    const m = svg.getScreenCTM();
    const aPantalla = (x, y) => ({ x: m.a * x + m.c * y + m.e, y: m.b * x + m.d * y + m.f });
    const d = [...svg.querySelectorAll(".mr-cable__contorno")].map((p) => p.getAttribute("d") ?? "").join(" ");
    const subs = d.split(/(?=M)/).map((t) => (t.match(/-?\d+(?:\.\d+)?/g) ?? []).map(Number)).filter((n) => n.length >= 4);
    const extremos = subs.flatMap((n) => [aPantalla(n[0], n[1]), aPantalla(n[n.length - 2], n[n.length - 1])]);
    const rects = ids.map((id) => { const e = document.getElementById(id); return e ? { id, ...e.getBoundingClientRect().toJSON() } : null; });
    // Un puerto sin caja (cara del ODF que no se dibuja) no puede anclar una línea: se informa aparte, no es defecto.
    const ocultos = rects.filter((r) => r && (r.width === 0 || r.height === 0)).map((r) => r.id);
    const sueltos = [];
    for (const r of rects.filter((x) => x && x.width > 0 && x.height > 0)) {
        const dentro = extremos.some((p) => p.x >= r.left - tol && p.x <= r.right + tol && p.y >= r.top - tol && p.y <= r.bottom + tol);
        if (!dentro) {
            const cerca = Math.min(...extremos.map((p) => Math.hypot(Math.max(r.left - p.x, 0, p.x - r.right), Math.max(r.top - p.y, 0, p.y - r.bottom))));
            const cu = document.getElementById(r.id)?.closest(".mr-placa-equipo")?.querySelector(".mr-placa-equipo__cuerpo")?.getBoundingClientRect();
            // «recortado»: el puerto queda fuera del cuerpo del equipo (la línea ancla donde el puerto está, no donde se ve)
            const recortado = !!cu && (r.right > cu.right + 0.5 || r.left < cu.left - 0.5 || r.bottom > cu.bottom + 0.5 || r.top < cu.top - 0.5);
            sueltos.push({ puerto: r.id, distancia_px: +cerca.toFixed(1), recortado });
        }
    }
    return { subtrazos: subs.length, puertosSinExtremo: sueltos, ocultos, faltantes: rects.filter((r) => !r).length };
};

const main = async () => {
    const sitio = sitioDePrueba();
    // Limpia restos de una corrida cortada y garantiza el borrado del usuario aunque se mate el proceso.
    php(`\\App\\Models\\User::where("login_user","like","e2e_mapared_%")->get()->each->delete(); echo "limpio";`);
    crearUsuario();
    for (const sig of ["SIGTERM", "SIGINT", "SIGHUP"]) process.on(sig, () => { try { borrarUsuario(); } catch {} process.exit(130); });
    const log = (t) => console.error(`[${new Date().toISOString().slice(11, 19)}] ${t}`);
    log("usuario temporal creado; abriendo el site " + sitio);
    const resultados = { sitio: "dev", casos: [], lineas: [] };
    const nav = await chromium.launch();
    try {
        const ctx = await nav.newContext({ viewport: { width: 1800, height: 1100 } });
        const pagina = await ctx.newPage();
        const bloqueadas = [];
        await pagina.route("**/mapa-red/api/**", async (ruta) => {
            const req = ruta.request();
            const esConfig = req.method() === "POST" && /\/mapa-red\/api\/layers\/configuration\/\d+$/.test(req.url());
            if (req.method() !== "GET" && !esConfig) { bloqueadas.push(`${req.method()} ${req.url()}`); return ruta.abort(); }
            if (!esConfig) return ruta.continue();
            const resp = await ruta.fetch();
            const cuerpo = await resp.json();
            const rack = (cuerpo.devices ?? []).find((d) => d.type === "rack");
            let u = 1;
            const nuevos = CASOS.map((c, i) => { const e = equipo(`Prueba ${c.clave}`, c.tipo, c.n, c.data, rack?.id ?? null, u); u += 3; return e; });
            cuerpo.devices = [...(cuerpo.devices ?? []), ...nuevos];
            // Una línea por equipo de prueba: del puerto 1 al puerto 2 (mismas coordenadas que dibuja el lienzo).
            const MODELO = "App\\Modules\\Addons\\MapaRed\\Models\\MapaRedDevicePort";
            cuerpo.connections = nuevos.map((e) => {
                const [a, b] = [e.ports[0], e.ports[1]].map((p) => ({ ...p, model_type: MODELO }));
                return { id: ++secuencia, from_type: MODELO, from_id: a.id, from_input: 0, to_type: MODELO, to_id: b.id, to_input: 0, from_element: a.element_id, to_element: b.element_id, from_route_id: null, to_route_id: null, connection_type: "port-to-port", type: "default", color: null, width: 4, animate: "default", from: a, to: b };
            });
            cuerpo.conexiones_ligeras = undefined;
            await ruta.fulfill({ response: resp, json: cuerpo });
        });
        // Sesión
        pagina.setDefaultTimeout(180000);
        await pagina.goto(`${BASE}/login`, { waitUntil: "domcontentloaded", timeout: 180000 });
        await pagina.fill('input[name="email"]', LOGIN);
        await pagina.fill('input[name="password"]', CLAVE);
        await Promise.all([pagina.waitForNavigation({ waitUntil: "domcontentloaded", timeout: 180000 }), pagina.keyboard.press("Enter")]);
        // Una sola carga del site
        await pagina.goto(`${BASE}/mapa-red?nodo=site:${sitio}`, { waitUntil: "domcontentloaded" });
        // ?nodo= centra el mapa en el site; la configuración se abre con doble clic sobre su marcador
        // (el más cercano al centro del mapa), reintentando hasta que el mapa termine de cargar.
        const abrirConfig = async () => {
            // Método de la guardia M-S0 (solo build de DESARROLLO, puerto 8081): los marcadores son canvas, así que se
            // abre la configuración fijando el estado del componente del mapa con la fila de la capa del site.
            const capa = php(`echo json_encode(\\App\\Modules\\Addons\\MapaRed\\Models\\MapaRedLayer::find(${sitio})->toArray());`).split("\n").pop();
            for (let k = 0; k < 60; k++) {
                if (await pagina.locator(".mr-placa-equipo").count()) return;
                const hecho = await pagina.evaluate((json) => {
                    const buscar = (vn, pred, prof = 0) => {
                        if (!vn || prof > 60) return null;
                        const st = vn.component?.setupState;
                        if (st && pred(st)) return vn.component;
                        const hijos = [vn.component?.subTree, ...(Array.isArray(vn.children) ? vn.children : []), ...(vn.dynamicChildren ?? [])];
                        for (const h of hijos) { if (h && typeof h === "object") { const r = buscar(h, pred, prof + 1); if (r) return r; } }
                        return null;
                    };
                    const raiz = document.querySelector("#init-vue")?.__vue_app__?._instance?.vnode;
                    const inst = buscar(raiz, (st) => st.dialogs && "site_config" in st.dialogs && "currentObject" in st);
                    if (!inst) return false;
                    inst.setupState.currentObject = JSON.parse(json);
                    inst.setupState.dialogs.site_config = true;
                    return true;
                }, capa);
                if (hecho) {
                    await pagina.locator(".q-loading").first().waitFor({ state: "detached", timeout: 120000 }).catch(() => {});
                    const tab = pagina.locator(".q-dialog .q-tab").nth(1);
                    if (await tab.count()) await tab.click().catch(() => {});
                    await pagina.waitForTimeout(5000);
                    if (await pagina.locator(".mr-placa-equipo").count()) return;
                }
                await pagina.waitForTimeout(2000);
            }
        };
        await abrirConfig();
        // Diagnóstico si no abrió: captura y conteos para ajustar el gesto (sin datos de clientes en la salida).
        if (!(await pagina.locator(".mr-placa-equipo").count())) {
            const diag = await pagina.evaluate(() => ({ marcadores: document.querySelectorAll(".leaflet-marker-icon").length, contenedor: !!document.querySelector(".leaflet-container"), dialogos: [...document.querySelectorAll(".q-dialog")].length, url: location.pathname + location.search }));
            console.error("DIAGNÓSTICO", JSON.stringify(diag));
            await pagina.screenshot({ path: "/tmp/mapared-e2e-diagnostico.png" }).catch(() => {});
        }
        await pagina.waitForSelector(".mr-placa-equipo", { timeout: 240000 });
        log("site cargado");
        await pagina.click("text=Mostrar todos");
        await pagina.waitForTimeout(1500);
        const todosIds = Object.values(extremosPorCaso).flat();
        const lineas = async (z, etapa) => {
            const l = await pagina.evaluate(medirLineas, { ids: todosIds, tol: TOL });
            // Un puerto recortado (fuera del cuerpo del equipo, con su aviso ámbar) no es falla de anclaje: se anota aparte.
            // #1691: con el puerto 1 a la derecha el recorte cae en los números altos: las líneas a los puertos 1 y 2 SIEMPRE llegan.
            const unoYdos = new Set(extremosPorCaso["Prueba 1fila-der"] ?? []);
            const perdidosUnoDos = (l.puertosSinExtremo ?? []).filter((x) => unoYdos.has(x.puerto));
            const ok = !l.error && !l.puertosSinExtremo.some((x) => !x.recortado) && !l.faltantes && !perdidosUnoDos.length;
            if (perdidosUnoDos.length) l.error = `puertos 1 y 2 del equipo con origen der sin línea visible (${perdidosUnoDos.length})`;
            resultados.lineas.push({ zoom: Math.round(z * 100), etapa, ok, ...l });
            if (!ok && z === 1 && etapa === "zoom") await pagina.screenshot({ path: "/tmp/mapared-e2e-lineas.png" }).catch(() => {});
        };
        for (const z of ZOOMS) {
            await pagina.evaluate((zz) => { const b = [...document.querySelectorAll(".mr-zoom-pct")][0]; b?.dispatchEvent(new MouseEvent("dblclick", { bubbles: true })); window.__zoomPedido = zz; }, z);
            // el zoom del lienzo se fija con los botones −/+ (pasos de 0,1) hasta llegar al pedido
            for (let k = 0; k < 20; k++) {
                const actual = await pagina.evaluate(() => parseInt(document.querySelector(".mr-zoom-pct")?.textContent ?? "100", 10) / 100);
                if (Math.abs(actual - z) < 0.02) break;
                await pagina.click(actual > z ? '.mr-zoom-barra button[title="Alejar"]' : '.mr-zoom-barra button[title="Acercar"]');
                await pagina.waitForTimeout(120);
            }
            await pagina.waitForTimeout(600);
            for (const c of CASOS) {
                const m = await pagina.evaluate(medir, `Prueba ${c.clave}`);
                const fallas = evaluar(c, m);
                resultados.casos.push({ caso: c.clave, zoom: Math.round(z * 100), ok: fallas.length === 0, fallas, notas: notas(m) });
            }
            await lineas(z, "zoom");
            // plegar y desplegar el primer equipo de prueba, y volver a medir las líneas
            const boton = pagina.locator(".mr-placa-equipo", { hasText: "Prueba " + CASOS[0].clave }).locator('button:has(i:text("unfold_less"))').first();
            if (await boton.count()) { await boton.click(); await pagina.waitForTimeout(400); await pagina.locator(".mr-placa-equipo", { hasText: "Prueba " + CASOS[0].clave }).locator('button:has(i:text("unfold_more"))').first().click(); await pagina.waitForTimeout(600); await lineas(z, "plegar/desplegar"); }
        }
        resultados.peticionesBloqueadas = bloqueadas;
    } finally {
        await nav.close();
        borrarUsuario();
    }
    writeFileSync(SALIDA, JSON.stringify(resultados, null, 2));
    console.log("| disposición | zoom | resultado |\n|---|---|---|");
    for (const r of resultados.casos) console.log(`| ${r.caso} | ${r.zoom} % | ${r.ok ? "ok" : "FALLA: " + r.fallas.join("; ")}${r.notas?.length ? " (" + r.notas.join("; ") + ")" : ""} |`);
    console.log("\n| líneas | zoom | resultado |\n|---|---|---|");
    for (const r of resultados.lineas) console.log(`| ${r.etapa} | ${r.zoom} % | ${r.ok ? "ok" : "FALLA: " + JSON.stringify(r.error ?? r.puertosSinExtremo)}${r.puertosSinExtremo?.length && r.ok ? ` (${r.puertosSinExtremo.length} puertos recortados sin línea visible: por diseño, con aviso)` : ""}${r.ocultos?.length ? ` (${r.ocultos.length} puertos sin caja: cara no dibujada)` : ""} |`);
    if (resultados.peticionesBloqueadas?.length) console.log("\nPeticiones bloqueadas:", resultados.peticionesBloqueadas.length);
    process.exit(resultados.casos.every((r) => r.ok) && resultados.lineas.every((r) => r.ok) ? 0 : 1);
};
if (import.meta.url === `file://${path.resolve(process.argv[1])}`) main().catch((e) => { try { borrarUsuario(); } catch {} console.error(e); process.exit(2); });
