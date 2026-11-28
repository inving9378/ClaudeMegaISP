// #1986 — corre helper/dibujoRejilla.js real. Uso: node dibujoRejilla.harness.mjs <raíz>
import { registerHooks } from "node:module";
import { readFileSync } from "node:fs";
import { fileURLToPath, pathToFileURL } from "node:url";
import path from "node:path";
const raiz = path.resolve(process.argv[2] ?? ".");
const recursos = pathToFileURL(path.join(raiz, "resources")).href;
registerHooks({ load(url, context, nextLoad) {
    if (url.startsWith(recursos) && url.endsWith(".js")) return { format: "module", source: readFileSync(fileURLToPath(url), "utf8"), shortCircuit: true };
    return nextLoad(url, context);
} });
const D = await import(pathToFileURL(path.join(raiz, "resources/js/components/module/mapared/helper/dibujoRejilla.js")).href);
const s = {};
s.libres = [D.textoULibres(5, 42), D.textoULibres(0, null), D.textoULibres(50, 42)];
console.log(JSON.stringify(s));
