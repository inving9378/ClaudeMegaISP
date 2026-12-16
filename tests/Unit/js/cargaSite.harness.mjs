// #1434 — corre el `loadData` REAL de SiteConfiguration.vue (se extrae del archivo, no se copia) con sus
// dependencias simuladas y escribe en JSON cuántas capas de «cargando» quedan encima en cada caso.
// Uso: node cargaSite.harness.mjs <raíz del repo>   (lo llama tests/Unit/MapaRedCargaSiteJsTest.php)
import { readFileSync } from "node:fs";
import path from "node:path";

const raiz = path.resolve(process.argv[2] ?? ".");
const fuente = readFileSync(path.join(raiz, "resources/js/components/module/mapared/components/configuration/SiteConfiguration.vue"), "utf8");

const ini = fuente.indexOf("const loadData = async () => {");
if (ini < 0) {
    console.log(JSON.stringify({ error: "no se encontró loadData" }));
    process.exit(0);
}
// Cierre de la función: la primera línea «};» sin sangría después del inicio.
const fin = fuente.indexOf("\n};", ini) + 3;
const codigo = fuente.slice(ini, fin);

async function caso({ resultado, falloUpdate = false, falloRed = false }) {
    let capas = 0;
    let maxCapas = 0;
    const avisos = [];
    const marcas = [];
    const ctx = {
        window: { performance: { mark: (n) => marcas.push(n), measure: () => {} } },
        props: { object: { id: 1 } },
        showLoading: () => { capas++; maxCapas = Math.max(maxCapas, capas); },
        hideLoading: () => { capas = 0; }, // la capa es global: un hide la quita completa
        usarCargadorConexiones: () => {},
        getConexiones: () => {},
        getLayerConfig: async () => { if (falloRed) throw new Error("red"); return resultado; },
        update: async () => { if (falloUpdate) throw new Error("dibujo"); },
        nextTick: async () => {},
        // #3000: el borde del cuarto envuelve la fila de racks (antes: separarEncimados).
        ajustarCuartoADibujo: () => {},
        // #2050: indicador propio del lienzo y líneas bajo demanda.
        cargandoEstructura: { value: false },
        lienzoMontado: { value: true },
        lineasPedidas: { value: false },
        cara: { value: "frente" },
        cargarEntradasOdf: () => {},
        // #2183: al cambiar de site se vacían y se piden las unidades libres de los racks.
        unidadesLibres: { value: [] },
        cargarUnidadesLibres: () => {},
        odfPedidas: null,
        lienzoCargado: false,
        encuadreInicial: () => {},
        avisoLienzo: (m) => avisos.push(m),
    };
    const nombres = Object.keys(ctx);
    const fn = new Function(...nombres, `${codigo}; return loadData;`)(...nombres.map((n) => ctx[n]));
    await fn();
    return { capas_al_terminar: capas, avisos: avisos.length, marcas };
}

console.log(JSON.stringify({
    exito: await caso({ resultado: { devices: [] } }),
    vacio: await caso({ resultado: null }),
    falla_dibujo: await caso({ resultado: { devices: [] }, falloUpdate: true }),
    falla_red: await caso({ resultado: null, falloRed: true }),
}));
