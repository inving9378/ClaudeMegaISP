// #2048 — corre la capa REAL de rutas encendidas con Leaflet real (sin mapa en pantalla) y mira la leyenda de las
// últimas cajas. Uso: node etiquetaCaja.harness.mjs <raíz del repo>
import { registerHooks, createRequire } from "node:module";
import { readFileSync } from "node:fs";
import { pathToFileURL } from "node:url";
import path from "node:path";

const raiz = path.resolve(process.argv[2] ?? ".");
const recursos = pathToFileURL(path.join(raiz, "resources")).href;
registerHooks({
    resolve(spec, context, nextResolve) {
        if (spec.startsWith(".") && !/\.m?js$/.test(spec) && context.parentURL?.startsWith(recursos)) return nextResolve(spec + ".js", context);
        return nextResolve(spec, context);
    },
    load(url, context, nextLoad) {
        if (url.startsWith(recursos) && url.endsWith(".js")) return { format: "module", source: readFileSync(new URL(url)), shortCircuit: true };
        return nextLoad(url, context);
    },
});

const nada = () => {};
globalThis.window = { devicePixelRatio: 1, addEventListener: nada, removeEventListener: nada };
globalThis.document = { documentElement: { style: {} }, createElement: () => ({ style: {} }), createElementNS: () => ({}), addEventListener: nada };
Object.defineProperty(globalThis, "navigator", { value: { userAgent: "node", platform: "node" }, configurable: true });
const Leaflet = createRequire(import.meta.url)(path.join(raiz, "node_modules/leaflet/dist/leaflet-src.js"));

const halos = [];
const grupo = () => ({ addTo() { return this; }, addLayer: nada, removeLayer: nada });
const L = {
    layerGroup: grupo, svg: grupo, polyline: grupo, point: Leaflet.point, latLngBounds: Leaflet.latLngBounds,
    circleMarker: (pos, o) => { const m = Leaflet.circleMarker(pos, o); if (o.className === "mapared-ultima-caja") halos.push(m); return m; },
    Control: { extend: () => class { addTo() { this.onAdd(); return this; } onAdd() { return null; } } },
};
let zoom = 12;
const manejadores = [];
const map = {
    on: (ev, f) => manejadores.push(f), off: nada, removeLayer: nada, removeControl: nada, addLayer: nada, getZoom: () => zoom,
    getBounds: () => ({ pad: () => ({ getSouth: () => -90, getWest: () => -180, getNorth: () => 90, getEast: () => 180, contains: () => true }) }),
    latLngToLayerPoint: () => Leaflet.point(0, 0), layerPointToLatLng: () => Leaflet.latLng(0, 0),
};
const { crearCapaRutasEncendidas } = await import(`${recursos}/js/components/module/mapared/helper/rutasEncendidasMapa.js`);
const caja = (id) => ({ id, etiqueta: "Caja de servicio", clientes: 2, ultima: true, posicion: { lat: id, lng: id } });
const capa = crearCapaRutasEncendidas(L, map, { axios: { get: async () => ({ data: { cajas: [caja(1), caja(2)], tramos: [] } }) } });
await capa.encender("olt-port-out-1");

const foto = () => halos.map((h) => ({
    permanente: h.getTooltip().options.permanent, direccion: h.getTooltip().options.direction, abierta: h.isTooltipOpen(),
    alPasar: h.listens("mouseover"), alSeleccionar: h.listens("click"), alSalir: h.listens("mouseout"),
}));
const inicial = foto();
const tooltips = halos.map((h) => h.getTooltip());
for (zoom = 12; zoom <= 20; zoom++) manejadores.forEach((f) => f());
const trasZoom = foto();

console.log(JSON.stringify({ halos: halos.length, inicial, trasZoom, mismas: halos.every((h, i) => h.getTooltip() === tooltips[i]), texto: tooltips[0].getContent() }));
