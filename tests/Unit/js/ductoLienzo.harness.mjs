// #1989 — corre el helper REAL helper/rejillasSite.js (geometría del ducto). Uso: node ductoLienzo.harness.mjs <raíz>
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
const C = await import(pathToFileURL(path.join(raiz, "resources/js/components/module/mapared/helper/rejillasSite.js")).href);
const cuarto = { ancho: 1000, alto: 600 };
const cab = (n) => Array.from({ length: n }, (_, i) => ({ cable_id: i + 1, nombre: `Troncal ${String.fromCharCode(65 + i)}` }));
const s = {};
s.izq = C.geometriaDucto({ lado: "izquierda", posicion: 200, cables: cab(2) }, cuarto);
s.der = C.geometriaDucto({ lado: "derecha", posicion: 200, cables: cab(2) }, cuarto);
s.vacio = C.geometriaDucto({ lado: "izquierda", posicion: 50, cables: [] }, cuarto);
s.pared = C.puntoDeEntrada({ lado: "derecha", posicion: 200 }, cuarto);
s.etiquetas = [C.etiquetaDucto(1, 1), C.etiquetaDucto(2, 3)];
s.avisos = [C.avisoSinDucto(2, null), C.avisoSinDucto(2, 5), C.avisoSinDucto(1, null)];
console.log(JSON.stringify(s));
