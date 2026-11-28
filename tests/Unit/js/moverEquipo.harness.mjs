// #2182 — corre el helper REAL helper/moverEquipo.js y escribe JSON. Lo usa MapaRedMoverEquipoJsTest.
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
const m = await import(pathToFileURL(path.join(raiz, "resources/js/components/module/mapared/helper/moverEquipo.js")).href);

const otros = [{ nombre: "A", rack_u: 1, alto_u: 1 }, { nombre: "B", rack_u: 5, alto_u: 2 }];
// Rack de 8U como se ve: A (U1, 56 px), libres U2-4 (20 px c/u), B (U5-6), libres U7-8.
const segmentos = [
    { y: 0, h: 56, u: 1, n: 1, equipo: true },
    { y: 56, h: 60, u: 2, n: 3 },
    { y: 116, h: 112, u: 5, n: 2, equipo: true },
    { y: 228, h: 40, u: 7, n: 2 },
];
// El mismo rack visto por B: su hueco cuenta como libre.
const propios = segmentos.map((s) => (s.u === 5 ? { ...s, equipo: false } : s));
const u = (segs, y, h, alto) => m.uDeArrastre(segs, { y, h }, alto);

console.log(JSON.stringify({
    motivos: [[3, 2], [4, 2], [0, 1], [8, 2], [7, 2]].map(([a, b]) => m.motivoNoCabe(otros, a, b, 8)),
    posiciones: m.posicionesDestino(otros, 2, 8),
    sinLugar: m.posicionesDestino(otros, 4, 8),
    arrastre: {
        arribaDeB: u(segmentos, 120, 40, 2),
        debajoDeB: u(segmentos, 180, 40, 2),
        debajoDeA: u(segmentos, 20, 40, 2),
        enLibres: u(segmentos, 76, 20, 1),
        enLibresSinSalirse: u(segmentos, 90, 40, 2),
        propioQuieto: u(propios, 116, 112, 2),
        propioSubeUno: u(propios, 96, 112, 2),
    },
    franja: m.franjaDeU(segmentos, 3, 2),
    rack: [
        m.rackBajo([{ id: 1, x: 0, y: 0, w: 100, h: 200 }, { id: 2, x: 180, y: 0, w: 100, h: 200 }], { x: 185, y: 20, w: 90, h: 40 })?.id ?? null,
        m.rackBajo([{ id: 1, x: 0, y: 0, w: 100, h: 200 }], { x: 400, y: 20, w: 90, h: 40 }),
    ],
    apilado: [m.apiladoSinHuecos([{ rack_u: 2, alto_u: 2 }, { rack_u: 1, alto_u: 1 }]), m.apiladoSinHuecos([{ rack_u: 1, alto_u: 1 }, { rack_u: 3, alto_u: 1 }])],
}));
