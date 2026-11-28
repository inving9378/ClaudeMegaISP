// #2158 — corre el helper real del mapeo hilo ↔ puerto. Uso: node hilosPuerto.harness.mjs <raíz del repo>
import { readFileSync, writeFileSync, mkdtempSync } from "node:fs";
import { tmpdir } from "node:os";
import { pathToFileURL } from "node:url";
import path from "node:path";

const destino = path.join(mkdtempSync(path.join(tmpdir(), "mr-hp-")), "hilosPuerto.mjs");
writeFileSync(destino, readFileSync(path.join(process.argv[2], "resources/js/components/module/mapared/helper/hilosPuerto.js"), "utf8"));
const H = await import(pathToFileURL(destino).href);

const k = (puerto_id, hilo, origen = "lienzo") => ({ puerto_id, tubo: 1, hilo, hilo_id: 100 + hilo, origen });
const mapa = H.mapaHilosPuerto(
    [
        { cable_id: 1, nombre: "FO12 PRUEBA", conexiones: [k(11, 1), k(12, 2), k(null, 3, "mapa")] },
        { cable_id: 2, nombre: "FO6 PRUEBA", conexiones: [k(12, 4, "mapa")] },
    ],
    (n) => `#${n}`
);

console.log(
    JSON.stringify({
        puertos: [...mapa.keys()],
        texto: H.textoHiloPuerto(mapa.get(11)[0]),
        colores: mapa.get(12).map((h) => h.hex),
        desconectables: H.hilosDesconectables(mapa.get(12)),
        delCable2: H.puertosDeCable(mapa, 2),
        vacio: H.mapaHilosPuerto(undefined).size,
        pares: H.lineasPares({ pares: [{ tubo: 1, hilo: 1, puerto: "01" }, { tubo: 1, hilo: 2, puerto: "02" }] }),
        donde: H.puertosDeDonde({ donde: [{ puerto_ids: [5, 6] }, { puerto_ids: [9] }] }),
    })
);
