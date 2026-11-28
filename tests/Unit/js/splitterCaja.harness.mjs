// #1700 — corre helper/splitterCaja.js REAL en Node con la fixture ficticia. Uso: node splitterCaja.harness.mjs <raíz>
import { readFileSync } from "node:fs";
import path from "node:path";
import { pathToFileURL } from "node:url";

const raiz = path.resolve(process.argv[2] ?? ".");
const h = await import(pathToFileURL(path.join(raiz, "resources/js/components/module/mapared/helper/splitterCaja.js")).href);
const v = JSON.parse(readFileSync(path.join(raiz, "tests/Unit/js/cajaServicio.fixture.json"), "utf8"));
v.salidas[0].splitter_hijo_id = 22; // salida 6 del splitter 21 alimenta al hijo 22
v.salidas.push({ id: 33, splitter_id: 22, salida: 1, cascada: [6, 1], cliente_id: 41 });
v.salidas[0].cliente_id = null;
const filas21 = h.filasSplitter(v, v.splitters[0]);
const filas22 = h.filasSplitter(v, v.splitters[1]);
const c = v.clientes[0];
console.log(JSON.stringify({
    n_salidas: [h.salidasDeRelacion("1:8"), h.salidasDeRelacion("raro")],
    filas21: filas21.length, filas22: filas22.length,
    estados21: filas21.map((f) => f.estado).join(","),
    codigo_cascada: filas22[0].codigo, codigo_simple: filas21[2].codigo,
    cadena22: h.cadenaDeSalidas(v, 22),
    acumulada22: h.perdidaAcumulada(v, 22), potencia22: h.potenciaSalida(v, 22), potencia_sin_entrada: h.potenciaSalida({ ...v, caja: {} }, 22),
    verde: h.estadoCliente(c).clave,
    ambar_offline: h.estadoCliente({ ...c, onu: "offline" }).clave,
    ambar_suspendido: h.estadoCliente({ ...c, servicio: "suspendido" }).clave,
    gris_cortado: h.estadoCliente({ ...c, servicio: "cortado" }).clave,
    gris_vacio: h.estadoCliente(null).clave,
    rx: h.comparaRx(-21.4, -19.5), rx_bajo: h.comparaRx(-28, -20).bajo, rx_sin: h.comparaRx(null, -20).texto,
    origen: [h.origenCliente(c), h.origenCliente({ ...c, manual: true })],
    lectura_hora: h.textoHoraLectura(h.ultimaLectura(v, 41)).startsWith("Leída 18/11/2026"),
    sin_lectura: h.textoHoraLectura(null),
    menu_libre: h.accionesSalida("libre").map((a) => a.clave),
    menu_cliente: h.accionesSalida("cliente").map((a) => a.clave),
    menu_sin_permisos: h.accionesSalida("libre", (p) => p === "mapa_red.caja.reserva.crear").map((a) => a.clave),
    url: h.urlsSalida.cascada(9001, 31),
}));
