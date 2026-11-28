// #2048 — capas propias, rama y reglas de etiquetas. Uso: node permitidoMapa2.harness.mjs <raíz del repo>
import { readFileSync } from "node:fs";

const raiz = process.argv[2];
const cargar = (n) => import(`data:text/javascript;base64,${readFileSync(`${raiz}/resources/js/components/module/mapared/helper/${n}.js`).toString("base64")}`);
const m = await cargar("permitidoMapa");
const e = await cargar("etiquetasMapa");

const permitidos = new Set(["layer-1", "layer-9"]);
const arbol = { key: "project-1", children: [
    { key: "layer-1", coords: {}, children: [] },
    { key: "project-2", children: [{ key: "layer-2", coords: {} }, { key: "layer-3", coords: [] }] },
    { key: "project-3", children: [] },
] };
const hojas = m.hojasDeRama(arbol).sort();
// layer-1 marcada a mano; layer-2 marcada por una ruta
const on = m.encenderRama({ marcados: ["layer-1", "layer-2"], porRuta: ["layer-2"], hojas });
const rect = (left, top, w = 100, h = 20) => ({ left, top, right: left + w, bottom: top + h });

console.log(JSON.stringify({
    cobertura: m.filtrarCobertura([{ properties: { nap_id: 1 } }, { properties: { nap_id: 2 } }], permitidos).length,
    coberturaVacia: m.filtrarCobertura([{ properties: { nap_id: 1 } }], new Set()).length,
    cortes: m.filtrarCortes([{ caja_id: 1, cable_id: 5 }, { caja_id: 2, cable_id: 9 }, { caja_id: 3, cable_id: 4 }], permitidos).length,
    sectores: m.filtrarSectores([{ geometry: { coordinates: [-99, 19] } }, { geometry: { coordinates: [-98, 19] } }], [[19.0001, -99]]).length,
    sectoresVacio: m.filtrarSectores([{ geometry: { coordinates: [-99, 19] } }], []).length,
    puntos: m.puntosDeRuta({ cajas: [{ id: 4, posicion: { lat: 1, lng: 2 } }, { id: 5 }] }),
    nodos: m.nodosPorMarcar([{ key: "layer-1" }, { key: "layer-7" }], ["layer-1"]).length,
    hojas,
    on,
    off: m.apagarRama({ marcados: on.marcados, agregadas: on.agregadas }),
    cliente: [e.nombreFijo("client"), e.nombreFijo("service_box")],
    dentro: e.ajusteDentro(rect(-30, 590), { left: 0, top: 0, right: 800, bottom: 600 }),
}));
