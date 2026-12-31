// #3277 — corre el helper REAL de entradas fijas con datos sintéticos. Uso: node … <raíz>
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
const E = await import(pathToFileURL(path.join(raiz, "resources/js/components/module/mapared/helper/entradasFijas.js")).href);

const color = (n) => ({ nombre: ["Azul", "Naranja", "Verde"][n - 1], hex: ["#1e88e5", "#fb8c00", "#43a047"][n - 1] });
const cable = (routeId, input, extra = {}) => ({
    route_id: routeId, current_input: input, ...extra,
    fibers: [{ id: routeId * 10 + 1, number: 1, buffer: 1 }, { id: routeId * 10 + 2, number: 1, buffer: 2 }],
});
const routes = [cable(1, 1), cable(2, 2), cable(3, 3), cable(4, 5)];
const fusion = (id, a, fa, b, fb) => ({ id, connection_type: "fiber-to-fiber", from_id: a * 10 + fa, from_route_id: a, to_id: b * 10 + fb, to_route_id: b });
const connections = [
    fusion("caja-1", 3, 1, 2, 1), // charola 100
    fusion("caja-2", 3, 2, 2, 2), // charola 100
    { id: 9, connection_type: "fiber-to-port", from_id: 11, from_route_id: 1, to_id: 500, to_route_id: null }, // splitter en charola 200
    fusion(null, 4, 1, 1, 1), // cable de paso: no cuenta
];
const devices = [{ id: 7, type: "splitter", parent_id: 200, ports: [{ id: 500 }] }];
const completa = { empalmes: [{ id: 1, charola_id: 100 }, { id: 2, charola_id: 100 }] };
const uso = E.usoPorEntrada(routes, connections, devices, completa);
const estados = (charola) => routes.map((r) => E.estadoEntrada(uso.get(r.route_id), charola, [100, 200], color));
const vista = (cables, total, lado) =>
    E.columnaConLibres(cables.map((c) => ({ route_id: c.route_id, input: c.current_input, cable: c })), E.entradasLibres(cables, total), lado)
        .map((f) => (f.libre ? `libre ${f.libre}` : `E${f.cable.input}`));

console.log(JSON.stringify({
    libres: E.entradasLibres(routes, 8),
    nones: vista([routes[0], routes[2], routes[3]], 8, "izq"),
    pares: vista([routes[1]], 8, "der"),
    // Entrada 2 movida a la izquierda y con orden guardado: los libres se acomodan alrededor sin moverla.
    movida: vista([cable(2, 2, { orden: 1 })], 6, "izq"),
    charola100: estados(100),
    charola200: estados(200),
    // #3311: la charola 100 ya existía (marcada), la 200 es nueva y la 300 aún no trae el dato.
    fijas: [100, 200, 300].map((id) => E.usaEntradasFijas([{ id: 100, sin_entradas_fijas: 1 }, { id: 200, sin_entradas_fijas: 0 }, { id: 300 }], id)),
    lineas100: E.fusionesDeCharola(connections, completa, 100).length,
    lineas200: E.fusionesDeCharola(connections, completa, 200).map((c) => c.id),
    colores: [
        E.coloresDeLinea([{ a: { fibra: { buffer: 1 } }, b: { fibra: { buffer: 2 } } }], color),
        E.coloresDeLinea([{ a: { fibra: { buffer: 1 } }, b: { fibra: { buffer: 1 } } }, { a: { fibra: { buffer: 2 } }, b: { fibra: { buffer: 1 } } }], color),
    ],
}));
