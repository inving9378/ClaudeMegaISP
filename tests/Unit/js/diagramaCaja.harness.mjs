// #2014 — corre el helper REAL helper/diagramaCaja.js. Uso: node diagramaCaja.harness.mjs <raíz>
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
const D = await import(pathToFileURL(path.join(raiz, "resources/js/components/module/mapared/helper/diagramaCaja.js")).href);
const spl = { salidas: [8, 2, 1, 5].map((p) => ({ puerto: p, estado: p === 2 ? "suspendido" : "activo", cliente_id: p === 5 ? null : 10 + p, empalme_id: p })) };
const completa = { entradas: [
    { id: 1, lado: "izquierda", troncal_id: 7, troncal: "Troncal A", buffers: [{ buffer: 1, hilos: [{ id: 1, numero: 12, estado: "corte", corte_distancia_m: 35.5 }, { id: 2, numero: 1, estado: "linea" }] }] },
    { id: 2, lado: "derecha", troncal_id: 7, troncal: "Troncal A", buffers: [] },
    { id: 3, lado: "derecha", troncal_id: 8, troncal: "Troncal B", buffers: [] },
] };
const s = {};
s.orden = D.puertosOrdenados(spl).map((p) => [p.puerto, p.estado, p.clase]);
s.cortado = D.puertosOrdenados(spl, new Set([1]))[0].estado;
s.dir = [
    D.direccionHormigas({ conLuz: true, puerto: 1, total: 8 }),
    D.direccionHormigas({ conLuz: true, puerto: 4, total: 8 }),
    D.direccionHormigas({ conLuz: true, puerto: 5, total: 8 }),
    D.direccionHormigas({ conLuz: true, lado: "izquierda" }),
    D.direccionHormigas({ conLuz: false, puerto: 1, total: 8 }),
];
s.luz = [D.hiloConLuz({ estado: "linea" }), D.hiloConLuz({ estado: "corte" }), D.hiloConLuz({ estado: "linea" }, -40)];
s.punto = D.puntoEmpalme({ id: 3, tipo: "fusion", union: "hilo_splitter", perdida_db: 0.1, estimado: true });
s.cables = D.cablesDeCaja(completa).map((c) => [c.nombre, Object.keys(c.extremos).sort().join("")]);
s.lados = [D.entradasPorLado(completa).izquierda.length, D.entradasPorLado(completa).derecha.length];
s.cortes = D.marcasDeHilos(completa.entradas[0]);
console.log(JSON.stringify(s));
