// #2367 — corre el helper REAL helper/conexionMultiple.js. Uso: node conexionMultiple.harness.mjs <raíz>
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
const M = await import(pathToFileURL(path.join(raiz, "resources/js/components/module/mapared/helper/conexionMultiple.js")).href);

const cable = (routeId, input, base, buffers = 2, porBuffer = 12) => ({
    id: routeId * 10, route_id: routeId, current_input: input, text_node: `Cable ${input}`,
    fibers: Array.from({ length: buffers * porBuffer }, (_, i) => ({
        id: base + i, number: (i % porBuffer) + 1, buffer: Math.floor(i / porBuffer) + 1, parent_buffer: null,
    })),
});
const A = cable(11, 1, 1000);
const B = cable(22, 2, 2000);
const todos = () => true;
const ocupados = (ids) => (f) => !ids.includes(f.id);
const base = { origen: 11, destino: 22, buffer: 1 };

const completo = M.planRango([A, B], { ...base, modo: "completo" }, todos);
const desfase = M.planRango([A, B], { ...base, modo: "rango", desde: 1, hasta: 6, destinoDesde: 7 }, todos);
const noCabe = M.planRango([A, B], { ...base, modo: "rango", desde: 1, hasta: 6, destinoDesde: 10 }, todos);
const omite = M.planRango([A, B], { ...base, modo: "rango", desde: 1, hasta: 4, destinoDesde: 1 }, ocupados([1001, 2003]));
const todoOcupado = M.planRango([A, B], { ...base, modo: "rango", desde: 1, hasta: 1, destinoDesde: 1 }, ocupados([1000]));
const vacioRango = M.planRango([A, B], { ...base, modo: "rango", desde: "", hasta: 3, destinoDesde: 1 }, todos);
const mismo = M.planRango([A, B], { origen: 11, destino: 11, buffer: 1, modo: "completo" }, todos);

console.log(JSON.stringify({
    completo: { n: completo.pares.length, desfase: completo.desfase, boton: M.textoBoton(completo), uno: completo.pares.every((p) => p.n === p.m) },
    desfase: { n: desfase.pares.length, primero: [desfase.pares[0].n, desfase.pares[0].m], ultimo: [desfase.pares[5].n, desfase.pares[5].m], desfase: desfase.desfase, ids: [desfase.pares[0].a.id, desfase.pares[0].b.id] },
    noCabe: { error: noCabe.error, faltan: noCabe.faltan, boton: M.textoBoton(noCabe) },
    omite: { n: omite.pares.length, omitidos: omite.omitidos.map((o) => [o.n, o.m, o.motivo]) },
    todoOcupado: todoOcupado.error,
    vacioRango: vacioRango.error,
    mismo: mismo.error,
}));
