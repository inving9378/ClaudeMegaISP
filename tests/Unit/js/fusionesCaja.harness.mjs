// #2063 — corre el helper REAL helper/fusionesCaja.js. Uso: node fusionesCaja.harness.mjs <raíz>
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
const F = await import(pathToFileURL(path.join(raiz, "resources/js/components/module/mapared/helper/fusionesCaja.js")).href);

// Dos cables de 96 hilos en 4 buffers de 24.
const cable = (routeId, input, base, buffers = 4, porBuffer = 24) => ({
    id: routeId * 10, route_id: routeId, current_input: input, text_node: `Cable ${input}`,
    fibers: Array.from({ length: buffers * porBuffer }, (_, i) => ({
        id: base + i, number: (i % porBuffer) + 1, buffer: Math.floor(i / porBuffer) + 1, parent_buffer: null,
    })),
});
const A = cable(11, 1, 1000);
const B = cable(22, 2, 2000);
let id = 1;
const union = (i, j, extra = {}) => ({
    id: id++, connection_type: "fiber-to-fiber", from_id: B.fibers[j].id, from_route_id: 22, to_id: A.fibers[i].id, to_route_id: 11,
    data: { type: "fusion", loss_insertion_db: 0.1 }, ...extra,
});
// Buffer 1 completo; tres hilos del buffer 2 uno a uno; buffers 3 y 4 sin fusionar.
const conexiones = [...Array.from({ length: 24 }, (_, i) => union(i, i)), union(24, 24), union(25, 25), union(26, 26)];
const filas = F.filasDiagrama([B, A], conexiones);
const cuenta = (fs) => fs.reduce((m, f) => ((m[f.nivel] = (m[f.nivel] ?? 0) + 1), m), {});
// Sin cruces: cada fila une una barra izquierda con una derecha en su propio renglón y ambos lados avanzan en orden.
const orden = (lado) => filas.filter((f) => f.nivel !== "libre").map((f) => f[lado].bufferNumero * 1000 + (f[lado].n ?? 0));
const creciente = (l) => l.every((v, i) => !i || v > l[i - 1]);

const abierto = F.filasDiagrama([A, B], conexiones, new Set(["11|-1"]));
const completo = F.filasDiagrama([A, B], Array.from({ length: 96 }, (_, i) => union(i, i)));
const paso = F.filasDiagrama([A, B], Array.from({ length: 24 }, (_, i) => union(i, i, { id: null })));
const equipo = F.filasDiagrama([A, B], [{ id: 900, connection_type: "fiber-to-port", from_id: 1050, from_route_id: 11, to_id: 5, to_route_id: null }]);

const libre = (conectadas) => {
    const usados = new Set(conectadas.flatMap((c) => [c.from_id, c.to_id]));
    return (f) => !usados.has(f.id);
};
const plan = (modo, origen, destino, c = []) => F.planFusion([A, B], origen, destino, modo, libre(c));
const pCable = plan("cable", { route_id: 11, buffer: "-1" }, { route_id: 22 }, conexiones);
const pBuffer = plan("buffer", { route_id: 11, buffer: "-3" }, { route_id: 22, buffer: "-4" });
const pHilo = plan("hilo", { route_id: 11, buffer: "-3", n: 2 }, { route_id: 22, buffer: "-4", n: 7 });

const nuevo = F.empalmesComoConexiones(
    {
        entradas: [
            { ruta_id: 110, buffers: [{ hilos: [{ id: 1, fiber_id: 1000 }] }] },
            { ruta_id: 220, buffers: [{ hilos: [{ id: 2, fiber_id: 2000 }] }] },
        ],
        empalmes: [{ id: 5, tipo: "fusion", perdida_db: 0.2, extremos: [{ caja_hilo_id: 1 }, { caja_hilo_id: 2 }] }],
    },
    [A, B]
);

console.log(JSON.stringify({
    filas: cuenta(filas),
    izquierda: filas.every((f) => (!f.izq || f.izq.input === 1) && (!f.der || f.der.input === 2)),
    sinCruces: creciente(orden("izq")) && creciente(orden("der")),
    textoBuffer: F.textoEmpalme(filas.find((f) => f.nivel === "buffer")),
    libres: filas.filter((f) => f.nivel === "libre").map((f) => [f.izq.bufferNumero, f.der.bufferNumero]),
    resumen: [...F.resumenCables([A, B], conexiones).values()].map((c) => c.libres),
    abierto: cuenta(abierto),
    completo: cuenta(completo),
    paso: [cuenta(paso), paso[0].paso, F.textoEmpalme(paso[0])],
    equipo: cuenta(equipo),
    pCable: { pares: pCable.pares.length, omitidos: pCable.omitidos, completos: F.soloCompletos(pCable).length },
    pBuffer: { pares: pBuffer.pares.length, destino: [...new Set(pBuffer.pares.map((p) => p.b.buffer))] },
    pHilo: pHilo.pares.map((p) => [p.a.buffer, p.a.number, p.b.buffer, p.b.number]),
    errores: [plan("cable", { route_id: 11 }, { route_id: 11 }).error, plan("hilo", { route_id: 11, buffer: "-1", n: 1 }, { route_id: 22, buffer: "-1" }, conexiones).error],
    nuevo: cuenta(F.filasDiagrama([A, B], nuevo)),
    nuevoSinIds: F.filasDiagrama([A, B], nuevo)[0].ids,
}));
