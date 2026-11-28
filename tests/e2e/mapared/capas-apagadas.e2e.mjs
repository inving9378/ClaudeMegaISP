// #1808 — regresión de navegador: con una capa apagada NO existe en el mapa ningún elemento de esa capa
// (ni marcador, ni zona de hover, ni tooltip). SOLO LECTURA: toda petición que no sea GET a /mapa-red/api/** se aborta.
// Uso: BASE=http://127.0.0.1:8081 node tests/e2e/mapared/capas-apagadas.e2e.mjs
// Requiere que LeafletMapRed exponga el mapa en window.__maparedMap (solo lectura, ver onMounted).
import { createRequire } from "node:module";
import { execFileSync } from "node:child_process";
const require = createRequire(import.meta.url);
const { chromium } = require("playwright");
const BASE = process.env.BASE ?? "http://127.0.0.1:8081";
const php = (c) => execFileSync("php", ["artisan", "tinker", "--execute=" + c], { encoding: "utf8" }).trim();
const LOGIN = `e2e_mapared_${Date.now()}`;
const CLAVE = `E2e-${Math.random().toString(36).slice(2)}-Aa1`;
php(`$u=new \\App\\Models\\User(); $u->name="E2E Mapa Red"; $u->login_user="${LOGIN}"; $u->email="${LOGIN}@example.invalid"; $u->password=app(\\App\\Services\\Security\\PasswordService::class)->make("${CLAVE}"); $u->save(); $u->assignRole("super-administrator"); echo "ok";`);
let codigo = 0;
const browser = await chromium.launch();
try {
    const page = await browser.newPage();
    await page.route("**/mapa-red/api/**", (r) => (r.request().method() === "GET" ? r.continue() : r.abort()));
    await page.goto(`${BASE}/login`);
    await page.fill('input[name="login_user"]', LOGIN);
    await page.fill('input[name="password"]', CLAVE);
    await page.click('button[type="submit"]');
    await page.goto(`${BASE}/mapa-red`);
    await page.waitForFunction(() => window.__maparedMap, null, { timeout: 120000 });
    await page.waitForTimeout(3000);
    const r = await page.evaluate(() => {
        const m = window.__maparedMap;
        const apagadas = window.__maparedCapasApagadas?.() ?? [];
        return { apagadas, zoom: m.getZoom() };
    });
    console.log(JSON.stringify(r));
    // Por cada capa apagada: ninguna capa de Leaflet con dialog de esa capa sigue en el mapa.
    const malas = await page.evaluate(() => window.__maparedCapasApagadasEnMapa?.() ?? ["sin-hook"]);
    if (malas.length) { console.error("FALLA: capas apagadas aún en el mapa:", malas); codigo = 1; }
    else console.log("OK: cero elementos de capas apagadas en el mapa");
} catch (e) { console.error(e); codigo = 2; }
finally { await browser.close(); php(`\\App\\Models\\User::where("login_user","${LOGIN}")->get()->each->delete(); echo "borrado";`); }
process.exit(codigo);
