// #2318 — corre los helpers REALES: lo que queda sin fusionar por cable y por buffer. Uso: node … <raíz>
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
const helper = (f) => import(pathToFileURL(path.join(raiz, "resources/js/components/module/mapared/helper", f)).href);
const B = await helper("banderasCaja.js");
const F = await helper("fusionesCaja.js");

// Cable de 36 hilos (tres buffers de 12) por entrada.
const cable = (routeId, input, base) => ({
    route_id: routeId, current_input: input, text_node: `Cable ${input}`,
    fibers: Array.from({ length: 36 }, (_, i) => ({ id: base + i, number: (i % 12) + 1, buffer: Math.floor(i / 12) + 1, parent_buffer: null, current_input: input })),
});
const routes = [cable(10, 1, 100), cable(20, 2, 200)];
const union = (id, a, b, tipo = "fiber-to-fiber") => ({ id, connection_type: tipo, from_id: a, from_route_id: 10, to_id: b, to_route_id: 20 });
// Buffer 1 de ambos: 11 fusionados (el 12.º del cable 1 va a un equipo, el del cable 2 queda libre). Buffer 2 completo. Buffer 3 sin usar.
const connections = [
    ...Array.from({ length: 11 }, (_, i) => union(i + 1, 100 + i, 200 + i)),
    { ...union(50, 111, 999, "fiber-to-port"), to_route_id: null },
    ...Array.from({ length: 12 }, (_, i) => union(60 + i, 112 + i, 212 + i)),
];
const ver = (con) => [...F.resumenCables(routes, con).values()].map((c) => {
    const p = B.pendientesDeCable(c);
    return { libres: p.libres, buffers: p.buffers.map((b) => [b.nombre, b.libres, b.total, b.medias]) };
});

console.log(JSON.stringify({ conUniones: ver(connections), vacia: ver([]), sinCable: B.pendientesDeCable(undefined) }));
