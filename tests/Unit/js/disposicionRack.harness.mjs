// #1331 — corre el helper REAL de la pantalla (resources/js/components/module/mapared/helper/
// disposicionRack.js) con los mismos casos que tests/Unit/DisposicionRackTest.php (la copia PHP)
// y escribe los resultados en JSON. Lo usa tests/Unit/MapaRedDisposicionJsTest.php.
// Uso: node disposicionRack.harness.mjs <raíz del repo>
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

const d = await import(
    pathToFileURL(path.join(raiz, "resources/js/components/module/mapared/helper/disposicionRack.js")).href
);
const cfg = d.CONFIG_POR_DEFECTO;

const salida = {
    altos: {
        router: d.altoPorDefecto("router", null, cfg),
        olt: d.altoPorDefecto("olt", null, cfg),
        splitter: d.altoPorDefecto("splitter", { ports: 16 }, cfg),
        odf_1x12: d.altoPorDefecto("organizer", { rows: 1, columns: 12 }, cfg),
        odf_1x24: d.altoPorDefecto("organizer", { rows: 1, columns: 24 }, cfg),
        odf_4x12: d.altoPorDefecto("organizer", { rows: 4, columns: 12 }, cfg),
        odf_8x12: d.altoPorDefecto("organizer", { rows: 8, columns: 12 }, cfg),
        odf_12x12: d.altoPorDefecto("organizer", { rows: 12, columns: 12 }, cfg),
        odf_sin_datos: d.altoPorDefecto("organizer", null, cfg),
        // #1657: con la cuadrícula pedida las U salen de las filas (8 × 12 → 5U; sin la marca sigue en 4U).
        odf_8x12_cuadricula: d.altoPorDefecto("organizer", { rows: 8, columns: 12, cuadricula: true }, cfg),
        odf_2x12_cuadricula: d.altoPorDefecto("organizer", { rows: 2, columns: 12, cuadricula: true }, cfg),
        odf_1x12_cuadricula: d.altoPorDefecto("organizer", { rows: 1, columns: 12, cuadricula: true }, cfg),
        odf_12x12_cuadricula: d.altoPorDefecto("organizer", { rows: 12, columns: 12, cuadricula: true }, cfg),
        // #1663: los dos encabezados de colores de fibra del modo buffer cuentan para las U (8 × 12 → 6U).
        odf_8x12_buffer: d.altoPorDefecto("organizer", { rows: 8, columns: 12, cuadricula: true, buffer12: true }, cfg),
        odf_8x12_buffer_sin_abajo: d.altoPorDefecto("organizer", { rows: 8, columns: 12, cuadricula: true, buffer12: true, fibras_abajo: false }, cfg),
        odf_8x10_buffer: d.altoPorDefecto("organizer", { rows: 8, columns: 10, cuadricula: true, buffer12: true }, cfg),
        switch_2_filas: d.altoPorDefecto("switch", { disposicion: { filas: 2 } }, cfg),
        router_2_filas: d.altoPorDefecto("router", { disposicion: { filas: 2, origen: "der" } }, cfg),
        switch_1_fila: d.altoPorDefecto("switch", { disposicion: { filas: 1 } }, cfg),
    },
    // #1663: motor único de disposición (casos de 24 puertos que pidió Irving).
    motor: {
        izq: d.posicionesPuertos(24, { filas: 1, origen: "izq" }),
        der: d.posicionesPuertos(24, { filas: 1, origen: "der" }),
        impares: d.posicionesPuertos(24, { filas: 2, orden: "impares_arriba" }),
        pares: d.posicionesPuertos(24, { filas: 2, orden: "pares_arriba" }),
        porFilas: d.posicionesPuertos(24, { filas: 2, orden: "por_filas" }),
        sfpDer: d.posicionesPuertos(28, { filas: 1, origen: "der" }),
        etiquetas: [
            d.etiquetaRegla({ filas: 1, origen: "izq" }, 1, 24),
            d.etiquetaRegla({ filas: 1, origen: "der" }, 1, 24),
            d.etiquetaRegla({ filas: 2, orden: "impares_arriba" }, 1, 24),
            d.etiquetaRegla({ filas: 2, orden: "pares_arriba" }, 1, 24),
            d.etiquetaRegla({ filas: 2, orden: "por_filas" }, 1, 24),
            d.etiquetaRegla({ origen: "der" }, 0, 15),
        ],
        normalizar: d.normalizarDisposicion({ filas: "2", origen: "x", orden: "y" }),
        vacio: d.posicionesPuertos(0, {}),
    },
    // #1669: invariante de todas las disposiciones — celdas distintas y cada número una sola vez.
    invariante: (() => {
        const fallas = [];
        for (const filas of [1, 2]) for (const origen of ["izq", "der"]) for (const orden of ["impares_arriba", "pares_arriba", "por_filas"]) for (const n of [1, 2, 3, 12, 24, 25, 28, 48]) {
            const r = d.posicionesPuertos(n, { filas, origen, orden });
            const celdas = new Set(r.posiciones.map((p) => `${p.fila}:${p.columna}`));
            const numeros = new Set(r.posiciones.map((p) => p.numero));
            const dentro = r.posiciones.every((p) => p.columna >= 1 && p.columna <= r.columnas && p.fila >= 1 && p.fila <= r.filas);
            if (celdas.size !== n || numeros.size !== n || !dentro) fallas.push(`${filas}/${origen}/${orden}/${n}`);
        }
        return fallas;
    })(),
    borde_u42_alto2: d.validar([{ id: 1, rack_u: 42, alto_u: 2 }], 42),
    borde_u41_alto2: d.validar([{ id: 1, rack_u: 41, alto_u: 2 }], 42),
    traslape: d.validar(
        [
            { id: 1, nombre: "OLT", rack_u: 3, alto_u: 2 },
            { id: 2, nombre: "Router", rack_u: 4, alto_u: 1 },
            { id: 3, rack_u: 0, alto_u: 1 },
            { id: 4, rack_u: 10, alto_u: 0 },
        ],
        42
    ),
    huecos: [
        d.primerHuecoLibre([], 1, 42),
        d.primerHuecoLibre([[1, 2]], 1, 42),
        d.primerHuecoLibre([[1, 1], [4, 2]], 2, 42),
        d.primerHuecoLibre([[1, 1], [4, 2]], 3, 42),
        d.primerHuecoLibre([[1, 2]], 1, 2),
        d.primerHuecoLibre([], 3, 2),
    ],
    sin_guardar: d.layoutEfectivo(
        [
            { id: 1, type: "organizer", rack_u: null, alto_u: 4 },
            { id: 2, type: "router", rack_u: null, alto_u: 1 },
            { id: 3, type: "olt", rack_u: null, alto_u: 2 },
        ],
        42
    ),
    con_guardado: d.layoutEfectivo(
        [
            { id: 2, type: "router", rack_u: 10, alto_u: 1 },
            { id: 1, type: "organizer", rack_u: null, alto_u: 4 },
            { id: 4, type: "switch", rack_u: null, alto_u: 1 },
        ],
        42
    ),
    lleno: d.layoutEfectivo(
        [
            { id: 1, type: "olt", rack_u: 1, alto_u: 2 },
            { id: 2, type: "router", rack_u: null, alto_u: 1 },
        ],
        2
    ),
    orden_vista: d
        .ordenarPorU(
            [
                { id: 5, type: "olt", rack_u: 1, alto_u: 2 },
                { id: 6, type: "router", rack_u: 7, alto_u: 1 },
                { id: 7, type: "switch", rack_u: null, data: null },
            ],
            { capacidad_u: null },
            cfg
        )
        .map((e) => e.id),
};

process.stdout.write(JSON.stringify(salida));
