// #2063 — dibuja con el helper REAL una configuración de caja (JSON del servidor). Uso: node … <raíz> <config.json>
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
const { routes, connections } = JSON.parse(readFileSync(process.argv[3], "utf8"));
const filas = F.filasDiagrama(routes, connections);
const unidas = filas.filter((f) => f.uniones.length);
const pos = (f, lado) => f[lado].input * 1e6 + (f[lado].bufferNumero ?? 0) * 1000 + Number(f[lado].n ?? 0);
// Un cruce = dos líneas cuyo orden a la izquierda es el contrario al de la derecha.
let cruces = 0;
unidas.forEach((a, i) => unidas.slice(i + 1).forEach((b) => (pos(a, "izq") - pos(b, "izq")) * (pos(a, "der") - pos(b, "der")) < 0 && cruces++));
console.log(JSON.stringify({ niveles: filas.reduce((m, f) => ((m[f.nivel] = (m[f.nivel] ?? 0) + 1), m), {}), cruces }));
