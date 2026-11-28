// #1679 — corre el helper REAL helper/entradasOdf.js y escribe JSON (MapaRedEntradasOdfJsTest).
// Uso: node entradasOdf.harness.mjs <raíz del repo>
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
const E = await import(pathToFileURL(path.join(raiz, "resources/js/components/module/mapared/helper/entradasOdf.js")).href);

const A = { id: "A", etiqueta: "Troncal A", hilos: 48, desfase: 0 };
const B = { id: "B", etiqueta: "Troncal B", hilos: 24, desfase: 48 };
const C = { id: "C", etiqueta: "Troncal C", hilos: 24, desfase: 6 };
const D = { id: "D", etiqueta: "Troncal D", hilos: 12, desfase: 40 };
const Ex = { id: "E", etiqueta: "Troncal E", hilos: 24, desfase: 60 };
const filasY = Array.from({ length: 6 }, (_, i) => ({ top: i * 20, bottom: i * 20 + 18 }));
const colores = Array.from({ length: 12 }, (_, i) => ({ nombre: `c${i + 1}` }));
const op = { columnas: 12, filas: 6 };

console.log(JSON.stringify({
    rangoA: E.rangoDeTroncal(A), rangoB: E.rangoDeTroncal(B), rangoC: E.rangoDeTroncal(C),
    etiquetaA: E.etiquetaTroncal(A), etiquetaB: E.etiquetaTroncal(B), etiquetaSinBuffer: E.etiquetaTroncal(A, { columnas: 8, buffer: false }),
    hilo1: E.detalleHilos(B, { colores })[0], hilo13: E.detalleHilos(A, { colores })[12], nHilosB: E.detalleHilos(B).length,
    confirma: [E.desfaseNecesitaConfirmacion(0), E.desfaseNecesitaConfirmacion(48), E.desfaseNecesitaConfirmacion(6)],
    avisosBase: E.avisosDePlan([A, B], op), avisosAmbar: E.avisosDePlan([C], op),
    avisosChoque: E.avisosDePlan([A, D], op), avisosExcede: E.avisosDePlan([Ex], op),
    llaveA: E.geometriaLlave(A, filasY), llaveB: E.geometriaLlave(B, filasY), llaveExcede: E.geometriaLlave(Ex, filasY),
    filaDe: [E.troncalDeFila([A, B], 4), E.troncalDeFila([A, B], 5), E.troncalDeFila([A, B], 7)],
    plan: E.troncalesDePlan({ entradas_odf: [{ entrada_id: 7, hilos: 48, desfase: 0 }, { hilos: 0 }, { hilos: 24, desfase: -1 }, { etiqueta: 'X', hilos: 12, desfase: 48 }] }, [{ id: 7, nombre: 'Entrada N' }]),
    planVacio: [E.troncalesDePlan({}).length, E.troncalesDePlan(null).length, E.troncalesDePlan({ entradas_odf: 'x' }).length],
    tintes: (() => { const t = E.troncalesConColor([A, B]); return { colores: t.map((x) => x.color), p1: E.tinteDePuerto(t, 1), p48: E.tinteDePuerto(t, 48), p49: E.tinteDePuerto(t, 49, 'A'), p72: E.tinteDePuerto(t, 72, 'B'), p73: E.tinteDePuerto(t, 73), p0: E.tinteDePuerto(t, 0), cel: [E.numeroDeCelda({ fila: 5, columna: 3 }, 12), E.numeroDeCelda(null, 12)] }; })(),
    avisosEntrada: { ok: E.avisosDeEntrada({ cable_id: 1, nombre: 'N', hilos: 12, tubos: [{ tubo: 1, hilos: 12 }] }, 12), incompleto: E.avisosDeEntrada({ cable_id: 1, nombre: 'N', hilos: 13, tubos: [{ tubo: 1, hilos: 12 }, { tubo: 2, hilos: 1 }] }, 12), sinHilos: E.avisosDeEntrada({ cable_id: 1, nombre: 'N', hilos: 0, tubos: [] }, 12), sinCable: E.avisosDeEntrada({ nombre: 'N' }, 12) },
    trazo: E.trazoCable({ entrada: { x: 0, y: 100 }, trasera: { x: 200, y: 0 }, llave: E.geometriaLlave(A, filasY) }),
}));
