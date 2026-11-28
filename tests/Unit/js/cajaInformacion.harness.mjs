// #1698 — corre helper/cajaInformacion.js real en Node con la fixture ficticia. Uso: node cajaInformacion.harness.mjs <raíz>
import { readFileSync } from "node:fs";
import path from "node:path";
import { pathToFileURL } from "node:url";
const raiz = path.resolve(process.argv[2] ?? ".");
const h = await import(pathToFileURL(path.join(raiz, "resources/js/components/module/mapared/helper/cajaInformacion.js")).href);
const f = JSON.parse(readFileSync(path.join(raiz, "tests/Unit/js/cajaServicio.fixture.json"), "utf8"));
const sin = structuredClone(f);
sin.buffers[0].charolas = [];
console.log(JSON.stringify({
    ficha: h.filasFicha(f, { etiqueta: "segundo nivel" }).map((x) => x.valor),
    entradas: h.filasEntradas(f),
    barras: h.barrasHilosPorEntrada(f),
    charolas: h.resumenCharolas(f),
    charolas_sin: h.resumenCharolas(sin).aviso,
    distancias: [h.textoDistancia(850), h.textoDistancia(1500), h.textoDistancia(null)],
}));
