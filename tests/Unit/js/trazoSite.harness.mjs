// #2218 — corre el cálculo REAL del trazo del site y de las líneas de la bandeja con datos sintéticos.
// Uso: node trazoSite.harness.mjs <raíz del repo>
import { readFileSync } from "node:fs";
import path from "node:path";

const raiz = path.resolve(process.argv[2] ?? ".");
const cargar = (f) => import(`data:text/javascript;base64,${readFileSync(path.join(raiz, "resources/js/components/module/mapared/helper", f)).toString("base64")}`);
const t = await cargar("trazoSite.js");
const b = await cargar("bandejaLlegada.js");

// OLT (1) → latiguillo → organizador: frente 11 / atrás 21 (misma posición). La posición 12/22 no está conectada.
const equipos = [
    { type: "olt", ports: [{ id: 1, name: "1" }, { id: 2, name: "1" }] },
    { type: "organizer", ports: [{ id: 11, name: "1" }, { id: 12, name: "2" }, { id: 21, name: "1" }, { id: 22, name: "2" }] },
];
const conexiones = [
    { from_element: "olt-port-out-1", to_element: "organizer-port-in-11", visible: true },
    { from_element: "olt-port-out-2", to_element: "polyline-port-12-3", visible: true },
    { from_element: "olt-port-out-2", to_element: "organizer-port-in-12", visible: false },
];
const g = t.grafoDeSite(equipos, conexiones);
const orden = (s) => [...s].sort((x, y) => x - y);

const caja = (left, top) => ({ left, right: left + 20, top, bottom: top + 16 });
const buffers = [
    { tubo: 1, hex: "#00f", hilos: [{ hilo_id: 101, puerto_id: 21, hex: "#00f" }, { hilo_id: 102, puerto_id: null, hex: "#f80" }] },
    { tubo: 2, hex: "#f80", hilos: [{ hilo_id: 201, puerto_id: 22, hex: "#00f" }, { hilo_id: 202, puerto_id: 12, hex: "#f80" }] },
];
const lineas = b.lineasDeBandeja({
    buffers, tubo: 1, renglones: { 101: caja(500, 900), 102: caja(500, 920) }, cabeceras: { 2: caja(500, 40) },
    puertos: { 21: caja(100, 100), 22: caja(130, 100), 12: caja(160, 100) }, cuerpo: { top: 50, bottom: 400 }, equipo: caja(380, 80),
});

console.log(JSON.stringify({
    desdeAtras: orden(t.expandir([21], g)), desdeOlt: orden(t.expandir([1], g)), suelto: orden(t.expandir([22], g)), hiloNoEsPuerto: orden(t.expandir([2], g)),
    colores: [t.colorRuta("apc"), t.colorRuta("upc"), t.colorRuta(null), t.textoConector("upc"), t.textoConector(null)],
    lineas,
    // #2263: mezcla por puertos, por el latiguillo, sin mezcla y extremo de hilo (sin puerto).
    mezcla: [
        t.hayMezcla({ from_element: "olt-port-out-1", to_element: "organizer-port-in-11" }, (id) => (id === 11 ? "upc" : "apc")),
        t.hayMezcla({ from_element: "olt-port-out-1", to_element: "organizer-port-in-11", conector_b: "SC/UPC" }, () => "apc"),
        t.hayMezcla({ from_element: "olt-port-out-1", to_element: "organizer-port-in-11", conector_a: "SC/APC" }, () => "apc"),
        t.hayMezcla({ from_element: "olt-port-out-1", to_element: "polyline-port-12-3" }, () => "upc"),
    ],
    medio: [t.puntoMedio([[0, 0, true], [10, 0, false], [10, 30, false]]), t.puntoMedio([])],
}));
