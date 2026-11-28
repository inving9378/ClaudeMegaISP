// #1671 — corre el helper REAL helper/cabeceraEquipo.js y escribe JSON. Lo usa MapaRedCabeceraEquipoJsTest.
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
const h = await import(pathToFileURL(path.join(raiz, "resources/js/components/module/mapared/helper/cabeceraEquipo.js")).href);

const salida = {};
for (const tipo of ["organizer", "router", "switch", "olt", "splitter", "panel"]) {
    salida[tipo] = {
        edita: h.accionesCabecera({ tipo, hasEdit: true }),
        editaConAviso: h.accionesCabecera({ tipo, hasEdit: true, avisoU: true }),
        lectura: h.accionesCabecera({ tipo, hasEdit: false }),
        lecturaConAviso: h.accionesCabecera({ tipo, hasEdit: false, avisoU: true }),
        listaEdita: h.accionesCabecera({ tipo, hasEdit: true, variante: "lista" }),
        listaLectura: h.accionesCabecera({ tipo, hasEdit: false, variante: "lista" }),
    };
}
salida.sinArgumentos = h.accionesCabecera();
console.log(JSON.stringify(salida));
