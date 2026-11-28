// #1332 — corre el helper REAL del lienzo (helper/lienzoSite.js) con los casos de
// tests/Unit/DisposicionLienzoTest.php y escribe los resultados en JSON (MapaRedLienzoJsTest).
// Uso: node lienzoSite.harness.mjs <raíz del repo>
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
const L = await import(pathToFileURL(path.join(raiz, "resources/js/components/module/mapared/helper/lienzoSite.js")).href);

const rack = (id, x, y, ancho = 200, alto = 300) => ({ clave: `rack-${id}`, tipo: "rack", nombre: `Rack - ${id}`, x, y, ancho, alto });
const entrada = (id, x, y) => ({ clave: `entrada-${id}`, tipo: "entrada", nombre: `Entrada ${id}`, x, y, ancho: 150, alto: 100 });
const revisar = (cajas, movidas, cuarto = null) => L.conflictos(cajas, movidas, 80, 10, 20, cuarto);

const salida = {
    encima: revisar([rack(1, 20, 20), rack(2, 100, 20)], ["rack-2"]),
    pasillo_79: revisar([rack(1, 20, 20), rack(2, 299, 20)], ["rack-2"]),
    pasillo_80: revisar([rack(1, 20, 20), rack(2, 300, 20)], ["rack-2"]),
    entrada_10: revisar([rack(1, 20, 20), entrada(5, 230, 20)], ["entrada-5"]),
    entrada_5: revisar([rack(1, 20, 20), entrada(5, 225, 20)], ["entrada-5"]),
    orilla: revisar([rack(1, 10, 20)], ["rack-1"]),
    solo_movido: revisar([rack(1, 20, 20), rack(2, 20, 20), rack(3, 600, 20)], ["rack-3"]),
    fuera_cuarto: revisar([rack(1, 400, 20)], ["rack-1"], { ancho: 500, alto: 400 }),
    dentro_cuarto: revisar([rack(1, 280, 20)], ["rack-1"], { ancho: 500, alto: 400 }),
    entrada_fuera_cuarto: revisar([entrada(5, 900, 20)], ["entrada-5"], { ancho: 500, alto: 400 }),
    cuarto_chico: revisar([rack(1, 280, 20)], ["cuarto"], { ancho: 400, alto: 400 }),
    ajustar: [L.ajustar(134), L.ajustar(5), L.ajustar(26)],
    hueco_vacio: L.primerHueco([], 280, 80),
    hueco_al_lado: L.primerHueco([rack(1, 20, 20)], 200, 300),
    hueco_abajo: L.primerHueco([rack(1, 20, 20)], 200, 300, { anchoMax: 400 }),
};
process.stdout.write(JSON.stringify(salida));
