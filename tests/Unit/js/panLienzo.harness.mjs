// #1984 — corre el helper REAL helper/panLienzo.js. Uso: node panLienzo.harness.mjs <raíz>
import { registerHooks } from "node:module";
import { readFileSync } from "node:fs";
import { fileURLToPath, pathToFileURL } from "node:url";
import path from "node:path";

const raiz = path.resolve(process.argv[2] ?? ".");
const recursos = pathToFileURL(path.join(raiz, "resources")).href;
registerHooks({
    load(url, context, nextLoad) {
        if (url.startsWith(recursos) && url.endsWith(".js")) {
            return { format: "module", source: readFileSync(fileURLToPath(url), "utf8"), shortCircuit: true };
        }
        return nextLoad(url, context);
    },
});
const C = await import(pathToFileURL(path.join(raiz, "resources/js/components/module/mapared/helper/panLienzo.js")).href);
const s = {};
// lienzo con esquina en (100,50) en pantalla; el rect depende de pan y zoom solo por el pan (translate)
const rectDe = (base, pan) => ({ left: base.x + pan.x, top: base.y + pan.y });
const base = { x: 100, y: 50 };
let pan = { x: 0, y: 0 };
// pan a ±50 000 px en pasos, sin saltos
let maxSalto = 0;
for (let i = 0; i < 500; i++) { const n = C.mover(pan, 100, -100); maxSalto = Math.max(maxSalto, Math.abs(n.x - pan.x - 100), Math.abs(n.y - pan.y + 100)); pan = n; }
s.panLejos = pan; s.maxSalto = maxSalto;
for (let i = 0; i < 1000; i++) pan = C.mover(pan, -100, 100);
s.panVuelta = pan;
// zoom centrado en el cursor: el punto del lienzo bajo el cursor no se mueve
pan = { x: 300, y: -120 };
const cx = 640, cy = 360, z0 = 1, z1 = 2.5;
const r0 = rectDe(base, pan);
const l0 = C.pantallaALienzo(r0, z0, cx, cy);
const pan1 = C.zoomEn(pan, r0, z0, z1, cx, cy);
const l1 = C.pantallaALienzo(rectDe(base, pan1), z1, cx, cy);
s.zoomPunto = [l0, l1];
// zoom a pan enorme
const panG = { x: 50000, y: -50000 };
const rg = rectDe(base, panG);
const pg = C.zoomEn(panG, rg, 1, 0.5, cx, cy);
s.zoomGrande = [C.pantallaALienzo(rg, 1, cx, cy), C.pantallaALienzo(rectDe(base, pg), 0.5, cx, cy)];
// pantalla → lienzo con pan y zoom
s.conversion = C.pantallaALienzo(rectDe(base, { x: 40, y: 10 }), 2, 340, 260);
// encuadre: contenido centrado en la vista
const vista = { left: 10, top: 20, w: 1000, h: 600 };
const panLejos = { x: 70000, y: -70000 };
const enc = C.encuadrar({ vista, base: C.baseDe(rectDe(base, panLejos), panLejos), contenido: { ancho: 2000, alto: 1200 } });
const re = rectDe(base, enc.pan);
s.encuadre = { zoom: enc.zoom, izq: re.left, arr: re.top, der: re.left + 2000 * enc.zoom, aba: re.top + 1200 * enc.zoom };
// centrar un punto
const pc = C.centrarEn({ x: 0, y: 0 }, rectDe(base, { x: 0, y: 0 }), 1.5, 800, 400, vista);
const rc = rectDe(base, pc);
s.centro = [rc.left + 800 * 1.5, rc.top + 400 * 1.5];
// #1993 — ninguno en vistaE → encuadrar; alguno en vistaE → no tocar
const vistaE = { left: 0, top: 0, w: 1000, h: 800 };
const rcE = (l, t) => ({ left: l, top: t, right: l + 50, bottom: t + 50, width: 50, height: 50 });
s.encuadreAuto = [
    C.ningunoEnVista([rcE(5000, 5000), rcE(-900, 10)], vistaE),
    C.ningunoEnVista([rcE(5000, 5000), rcE(100, 100)], vistaE),
    C.ningunoEnVista([], vistaE),
    C.ningunoEnVista([{ left: 10, top: 10, right: 10, bottom: 10, width: 0, height: 0 }], vistaE),
];
// #2027
s.encuadreDucto = [
    C.debeEncuadrarAlAbrir([rcE(100, 100)], [rcE(5000, 100)], vistaE),
    C.debeEncuadrarAlAbrir([rcE(100, 100)], [rcE(200, 200)], vistaE),
    C.debeEncuadrarAlAbrir([rcE(100, 100)], [], vistaE),
    C.debeEncuadrarAlAbrir([rcE(5000, 5000)], [], vistaE),
];
// #2020 — la vista empieza bajo el encabezado del diálogo
s.vistaBajoBarra = C.recortarBajo({ left: 0, top: 0, w: 1000, h: 800 }, 150);
const vb = C.recortarBajo({ left: 0, top: 0, w: 1000, h: 800 }, 150);
const eb = C.encuadrar({ vista: vb, base: { x: 0, y: 0 }, contenido: { ancho: 2000, alto: 1200 } });
s.encuadreBajoBarra = { arr: eb.pan.y, aba: eb.pan.y + 1200 * eb.zoom };
// #2035 — lienzo o vista en 0 (pestaña oculta) → esperar
const cero = { left: 0, top: 0, width: 0, height: 0 }, lleno = { left: 0, top: 0, width: 800, height: 600 };
s.esperarLienzo = [
    C.debeEsperarLienzo(cero, vistaE),
    C.debeEsperarLienzo(lleno, { left: 0, top: 150, w: 1000, h: 0 }),
    C.debeEsperarLienzo(lleno, { left: 0, top: 0, w: 0, h: 800 }),
    C.debeEsperarLienzo(lleno, vistaE),
];
console.log(JSON.stringify(s));
