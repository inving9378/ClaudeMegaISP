// #2058 — corre el helper REAL helper/derivacionCaja.js. Uso: node derivacionCaja.harness.mjs <raíz>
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
const base = path.join(raiz, "resources/js/components/module/mapared");
const D = await import(pathToFileURL(path.join(base, "helper/derivacionCaja.js")).href);
const lee = (f) => readFileSync(path.join(base, f), "utf8");

const F = "App\\MapaRedFiber";
const P = "App\\MapaRedDevicePort";
const hilo = (id, entrada, extra = {}) => ({ id, current_input: entrada, buffer: 1, number: id, current_cut: null, ...extra });
const routes = [
    { id: 9, current_input: 1, fibers: [hilo(1, 1), hilo(2, 1), hilo(3, 1, { current_cut: { state: "open" } }), hilo(4, 1)] },
    { id: 9, current_input: 2, fibers: [hilo(1, 2), hilo(2, 2), hilo(3, 2), hilo(4, 2)] },
];
const devices = [
    { id: 50, type: "charole" },
    { id: 51, type: "splitter", parent_id: 50, name: "Caja A", ports: [{ id: 100, type: "in" }, { id: 101, type: "out", name: "01" }] },
    { id: 52, type: "client", parent_id: 50, ports: [{ id: 200, client_id: 7, client: { client_id: 900001 } }] },
    { id: 53, type: "client", parent_id: 60, ports: [{ id: 201, client_id: 8, client: { client_id: 900002 } }] },
    { id: 54, type: "splitter", parent_id: null, name: "Nuevo", ports: [] },
    { id: 55, type: "drop", ports: [{ id: 300, client_id: 7, client: { client_id: 900001 } }, { id: 301, client_id: null, client: null }, { id: 302, client_id: 8, client: { client_id: 900002 } }] },
];
const connections = [
    { from_type: F, from_id: 1, from_input: 1, to_type: P, to_id: 100, to_input: 0 },
    { from_type: F, from_id: 2, from_input: 1, to_type: F, to_id: 2, to_input: 2 },
    { from_type: P, from_id: 101, from_input: 0, to_type: P, to_id: 200, to_input: 0 },
];
const completa = { entradas: [], splitters: [{ splitter_id: 54 }], empalmes: [] };
const ids = (l) => l.map((d) => d.id);
const drop = lee("components/devices/DropOut.vue");
const caja = (clave, x, y, tipo = "dispositivo") => ({ clave, tipo, x, y, ancho: 300, alto: 40 });

console.log(JSON.stringify({
    derivacion: ids(D.equiposDelLienzo(devices, { derivacion: true, completa })),
    charola: ids(D.equiposDelLienzo(devices, { charolaId: 50 })),
    sinCharola: ids(D.equiposDelLienzo(devices, { charolaId: null })),
    drops: ids(D.dropsOcupados(devices.at(-1))),
    hilos: D.destinosDeHilos(routes[0], { connections, routes, devices }).map((h) => h.texto),
    fusion: [D.fusionDeCliente(7, { connections, devices }).texto, D.fusionDeCliente(8, { connections, devices }).texto, D.fusionDeCliente(99, { connections, devices }).port],
    potencia: [D.textoPotencia(null), D.textoPotencia({ tiene_onu: false, actual_dbm: null }), D.textoPotencia({ actual_dbm: -19.46 })],
    vacia: [D.cajaVacia({ devices: [{ id: 1, type: "charole" }] }), D.cajaVacia({ devices }), D.cajaVacia({ completa })],
    confirma: D.MENSAJE_QUITAR_DROP,
    encimadas: D.sinAcomodar([caja("splitter", 20, 20), caja("cliente", 20, 20), caja("acomodado", 400, 20), caja("entrada", 20, 20, "entrada")]),
    sueltas: D.sinAcomodar([caja("solo", 0, 0), caja("movido", 200, 200), caja("encima", 210, 210)]),
    altos: [D.altoDelLienzo([]), D.altoDelLienzo([caja("a", 20, 500), caja("b", 20, 100)])],
    tiraSoloOcupados: drop.includes('v-for="port in ocupados"') && drop.includes("dropsOcupados(props.device)"),
    tiraConfirma: drop.includes(':message="MENSAJE_QUITAR_DROP"') && /icon="delete"[\s\S]*?showConfirm = true/.test(drop),
    tarjetaConfirma: lee("components/others/FormDisconnectClient.vue").includes("confirmar.value = true") &&
        lee("components/others/FormDisconnectClient.vue").includes(':message="MENSAJE_QUITAR_DROP"'),
}));
