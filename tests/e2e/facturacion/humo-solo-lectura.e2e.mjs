// #1774 — humo de navegador SOLO LECTURA para Facturación (finanzas), solo contra dev.
// Crea dos usuarios temporales (e2e_fact_*): uno super-administrator (los listados cargan 200) y otro sin
// roles (las mismas rutas dan 403 en llamadas AJAX/JSON). Solo hace GET; toda otra petición se aborta.
// Los usuarios se borran al terminar. Uso: BASE=http://127.0.0.1:8081 node tests/e2e/facturacion/humo-solo-lectura.e2e.mjs
import { createRequire } from "node:module";
import { execFileSync } from "node:child_process";

const require = createRequire(import.meta.url);
const { chromium } = require("playwright");
const BASE = process.env.BASE ?? "http://127.0.0.1:8081";
const RUTAS = ["/finanzas/facturas", "/finanzas/pagos", "/finanzas/transacciones", "/finanzas/invoices", "/finanzas/correcciones-pendientes"];
const php = (c) => execFileSync("php", ["artisan", "tinker", "--execute=" + c], { encoding: "utf8" }).trim();
const sufijo = Date.now();
const CLAVE = `E2e-${Math.random().toString(36).slice(2)}-Aa1`;
const usuarios = { admin: `e2e_fact_admin_${sufijo}`, sinPermiso: `e2e_fact_sin_${sufijo}` };

const crear = (login, rol) =>
    php(
        `$u=new \\App\\Models\\User(); $u->name="E2E Facturacion"; $u->login_user="${login}"; $u->email="${login}@example.invalid"; ` +
            `$u->password=app(\\App\\Services\\Security\\PasswordService::class)->make("${CLAVE}"); $u->save(); ` +
            (rol ? `$u->assignRole("${rol}"); ` : "") + `echo "ok";`
    );
const limpiar = () => php(`\\App\\Models\\User::where("login_user","like","e2e_fact_%")->get()->each->delete(); echo "limpio";`);

const fallas = [];
const check = (ok, msg) => { console.log((ok ? "OK    " : "FALLA ") + msg); if (!ok) fallas.push(msg); };

const sesion = async (nav, login) => {
    const ctx = await nav.newContext();
    const p = await ctx.newPage();
    await ctx.route("**/*", (r) => (r.request().method() === "GET" || r.request().url().endsWith("/login") ? r.continue() : r.abort()));
    await p.goto(`${BASE}/login`, { waitUntil: "domcontentloaded", timeout: 180000 });
    await p.fill('input[name="email"]', login);
    await p.fill('input[name="password"]', CLAVE);
    await p.keyboard.press("Enter");
    await p.waitForURL((u) => !u.pathname.endsWith("/login"), { waitUntil: "commit", timeout: 180000 });
    return { ctx, p };
};

let codigo = 0;
const nav = await chromium.launch();
try {
    limpiar();
    crear(usuarios.admin, "super-administrator");
    crear(usuarios.sinPermiso, "Almacen"); // rol staff sin permisos de finanzas (sin rol no puede entrar al login admin)
    const cab = { Accept: "application/json", "X-Requested-With": "XMLHttpRequest" };

    const a = await sesion(nav, usuarios.admin);
    for (const ruta of RUTAS) {
        const r = await a.ctx.request.get(BASE + ruta, { headers: cab, timeout: 180000 });
        check(r.status() === 200, `admin GET ${ruta} → ${r.status()} (esperado 200)`);
    }
    await a.ctx.close();

    const s = await sesion(nav, usuarios.sinPermiso);
    for (const ruta of RUTAS) {
        const r = await s.ctx.request.get(BASE + ruta, { headers: cab, timeout: 180000, maxRedirects: 0 });
        check(r.status() === 403, `sin permiso GET ${ruta} → ${r.status()} (esperado 403)`);
    }
    await s.ctx.close();
    codigo = fallas.length ? 1 : 0;
} catch (e) {
    console.error("El script falló:", e);
    codigo = 2;
} finally {
    await nav.close();
    try { limpiar(); } catch {}
}
process.exit(codigo);
