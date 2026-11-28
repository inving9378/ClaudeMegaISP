// #1704 (S9 de #1694) — prueba de navegador de la «Caja de servicio»: abre una caja con datos EN MEMORIA
// (la fixture ficticia tests/Unit/js/cajaServicio.fixture.json), recorre las pestañas en su orden
// (Diagrama predeterminada) y verifica que el plano de cada charola se dibuja. SOLO LECTURA: toda petición
// que no sea GET a /mapa-red/api/** se aborta; el modelo de la caja se entrega por el estado del componente
// (el mapa es canvas). Anchos: escritorio (1400) y teléfono (390). Ver README.md.
// Uso: BASE=http://127.0.0.1:8081 node tests/e2e/mapared/caja-servicio.e2e.mjs
import { createRequire } from "node:module";
import { execFileSync } from "node:child_process";
import { readFileSync, writeFileSync } from "node:fs";
import path from "node:path";

const require = createRequire(import.meta.url);
const { chromium } = require("playwright");
const BASE = process.env.BASE ?? "http://127.0.0.1:8081";
const SALIDA = process.env.SALIDA ?? "/tmp/mapared-caja-e2e-resultados.json";
const php = (codigo) => execFileSync("php", ["artisan", "tinker", "--execute=" + codigo], { encoding: "utf8" }).trim();

const LOGIN = `e2e_mapared_${Date.now()}`;
const CLAVE = `E2e-${Math.random().toString(36).slice(2)}-Aa1`;
const crearUsuario = () =>
    php(
        `$u=new \\App\\Models\\User(); $u->name="E2E Mapa Red"; $u->login_user="${LOGIN}"; $u->email="${LOGIN}@example.invalid"; ` +
            `$u->password=app(\\App\\Services\\Security\\PasswordService::class)->make("${CLAVE}"); $u->save(); $u->assignRole("super-administrator"); echo "ok";`
    );
const borrarUsuario = () => php(`\\App\\Models\\User::where("login_user","${LOGIN}")->get()->each->delete(); echo "borrado";`);

const fixture = JSON.parse(readFileSync(path.resolve("tests/Unit/js/cajaServicio.fixture.json"), "utf8"));
const objeto = { id: fixture.caja.id, dialog: "service_box", name: "Caja de prueba", data: {} };

// Orden esperado: fijas (Diagrama primero) y luego una pestaña por charola.
const ESPERADAS = ["Diagrama", "Información", "Zona y clientes", ...fixture.charolas.map((c) => `Charola ${c.numero}`)];

const abrirCaja = (args) => {
    const buscar = (vn, pred, prof = 0) => {
        if (!vn || prof > 60) return null;
        const st = vn.component?.setupState;
        if (st && pred(st)) return vn.component;
        const hijos = [vn.component?.subTree, ...(Array.isArray(vn.children) ? vn.children : []), ...(vn.dynamicChildren ?? [])];
        for (const h of hijos) { if (h && typeof h === "object") { const r = buscar(h, pred, prof + 1); if (r) return r; } }
        return null;
    };
    const raiz = document.querySelector("#init-vue")?.__vue_app__?._instance?.vnode;
    const inst = buscar(raiz, (st) => st.dialogs && "caja_servicio" in st.dialogs && "cajaServicio" in st);
    if (!inst) return false;
    Object.assign(inst.setupState.cajaServicio, { objeto: args.objeto, modelo: args.modelo, clienteId: null, volverUrl: null });
    inst.setupState.dialogs.caja_servicio = true;
    return true;
};

const main = async () => {
    php(`\\App\\Models\\User::where("login_user","like","e2e_mapared_%")->get()->each->delete(); echo "limpio";`);
    crearUsuario();
    for (const sig of ["SIGTERM", "SIGINT", "SIGHUP"]) process.on(sig, () => { try { borrarUsuario(); } catch {} process.exit(130); });
    const resultados = { anchos: [], peticionesBloqueadas: [] };
    const nav = await chromium.launch();
    try {
        const ctx = await nav.newContext({ viewport: { width: 1400, height: 900 } });
        const pagina = await ctx.newPage();
        pagina.setDefaultTimeout(180000);
        await pagina.route("**/mapa-red/api/**", (ruta) => {
            if (ruta.request().method() !== "GET") { resultados.peticionesBloqueadas.push(`${ruta.request().method()} ${ruta.request().url()}`); return ruta.abort(); }
            return ruta.continue();
        });
        await pagina.goto(`${BASE}/login`, { waitUntil: "domcontentloaded" });
        await pagina.fill('input[name="email"]', LOGIN);
        await pagina.fill('input[name="password"]', CLAVE);
        await Promise.all([pagina.waitForNavigation({ waitUntil: "domcontentloaded" }), pagina.keyboard.press("Enter")]);
        await pagina.goto(`${BASE}/mapa-red`, { waitUntil: "domcontentloaded" });
        // Se abre UNA vez con ancho de escritorio (a 390 px el mapa monta otra disposición); luego se mide a cada ancho.
        let abierta = false;
        for (let k = 0; k < 90 && !abierta; k++) {
            abierta = await pagina.evaluate(abrirCaja, { objeto, modelo: fixture });
            if (!abierta) await pagina.waitForTimeout(2000);
        }
        if (abierta) await pagina.waitForSelector(".caja-servicio .q-tab", { timeout: 60000 }).catch(() => { abierta = false; });
        for (const ancho of [1400, 390]) {
            const fallas = [];
            if (!abierta) fallas.push("no se pudo abrir la ventana de la caja");
            else {
                await pagina.setViewportSize({ width: ancho, height: 900 });
                await pagina.waitForTimeout(500);
                await pagina.locator(".caja-pestanas .q-tab", { hasText: /^\s*Diagrama\s*$/ }).first().click();
                await pagina.waitForTimeout(300);
                const etiquetas = (await pagina.locator(".caja-pestanas .q-tab").allInnerTexts()).map((t) => t.trim()).filter((t) => !/^presupuesto$/i.test(t));
                if (JSON.stringify(etiquetas) !== JSON.stringify(ESPERADAS)) fallas.push(`pestañas ${JSON.stringify(etiquetas)} ≠ ${JSON.stringify(ESPERADAS)}`);
                const titulo = (await pagina.locator(".caja-titulo").first().innerText()).trim();
                if (!titulo.includes(fixture.caja.codigo)) fallas.push(`el título «${titulo}» no trae el código ${fixture.caja.codigo}`);
                const chip = (await pagina.locator(".caja-chip-potencia").first().innerText()).trim();
                if (!/dBm entrada/.test(chip)) fallas.push(`chip de potencia inesperado: «${chip}»`);
                for (const e of ESPERADAS) {
                    await pagina.locator(".caja-pestanas .q-tab", { hasText: new RegExp(`^\\s*${e}\\s*$`) }).first().click();
                    await pagina.waitForTimeout(400);
                    if ((await pagina.locator(".q-tab-panel:visible").count()) < 1) fallas.push(`la pestaña «${e}» no muestra contenido`);
                }
                await pagina.locator(".caja-pestanas .q-tab", { hasText: /^\s*Diagrama\s*$/ }).first().click();
                await pagina.waitForTimeout(400);
                const planos = await pagina.locator(".plano-charola svg").count();
                if (planos !== fixture.charolas.length) fallas.push(`planos dibujados ${planos} ≠ ${fixture.charolas.length} charolas`);
                await pagina.screenshot({ path: `/tmp/mapared-caja-${ancho}.png` }).catch(() => {});
            }
            resultados.anchos.push({ ancho, ok: fallas.length === 0, fallas });
        }
        await ctx.close();
    } finally {
        await nav.close();
        borrarUsuario();
    }
    writeFileSync(SALIDA, JSON.stringify(resultados, null, 2));
    console.log("| ancho | resultado |\n|---|---|");
    for (const r of resultados.anchos) console.log(`| ${r.ancho} px | ${r.ok ? "ok" : "FALLA: " + r.fallas.join("; ")} |`);
    if (resultados.peticionesBloqueadas.length) console.log("\nPeticiones bloqueadas:", resultados.peticionesBloqueadas.length);
    process.exit(resultados.anchos.every((r) => r.ok) ? 0 : 1);
};
if (import.meta.url === `file://${path.resolve(process.argv[1])}`) main().catch((e) => { try { borrarUsuario(); } catch {} console.error(e); process.exit(2); });
