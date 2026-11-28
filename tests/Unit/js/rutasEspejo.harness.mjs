// #2053 — corre el composable y el helper REALES (useRutasFijas.js, helper/rutasFijas.js) con axios simulado
// (MapaRedRutasEspejoJsTest). Uso: node rutasEspejo.harness.mjs <raíz>
import { registerHooks } from "node:module";
import { readFileSync } from "node:fs";
import { fileURLToPath, pathToFileURL } from "node:url";
import path from "node:path";

const raiz = path.resolve(process.argv[2] ?? ".");
const recursos = pathToFileURL(path.join(raiz, "resources")).href;
registerHooks({
    resolve(spec, context, nextResolve) {
        if (spec === "axios") return { url: "data:text/javascript,export default { get: (u) => globalThis.__get(u) }", shortCircuit: true };
        if (spec.startsWith(".") && !/\.m?js$/.test(spec) && context.parentURL?.startsWith(recursos)) return nextResolve(spec + ".js", context);
        return nextResolve(spec, context);
    },
    load(url, context, nextLoad) {
        if (url.startsWith(recursos) && url.endsWith(".js")) {
            return { format: "module", source: readFileSync(fileURLToPath(url), "utf8"), shortCircuit: true };
        }
        return nextLoad(url, context);
    },
});

const datos = {};
const mem = {
    getItem: (k) => (k in datos ? datos[k] : null),
    setItem: (k, v) => { datos[k] = v; },
    key: (i) => Object.keys(datos)[i] ?? null,
    get length() { return Object.keys(datos).length; },
};

// Cadena: PON 1 (extremo) → ODF 2 (intermedio) → ODF 3 (extremo). El 9 es de un switch sin fibra a la OLT.
const cadena = { tramos: [{}], cajas: [], puertos: [{ id: 1, extremo: true }, { id: 2, extremo: false }, { id: 3, extremo: true }] };
const pedidas = [];
globalThis.__get = async (url) => {
    pedidas.push(url);
    if (url.endsWith("/puerto/9")) return { data: { sin_olt: true, tramos: [], cajas: [], puertos: [] } };
    const suelto = /\/puerto\/(1\d\d)$/.exec(url);
    if (suelto) return { data: { tramos: [{}], cajas: [], puertos: [{ id: Number(suelto[1]), extremo: true }] } };
    return { data: cadena };
};

const H = await import(pathToFileURL(path.join(raiz, "resources/js/components/module/mapared/helper/rutasFijas.js")).href);
const C = await import(pathToFileURL(path.join(raiz, "resources/js/composables/useRutasFijas.js")).href);
// Los globales del navegador van DESPUÉS de importar: Vue, al cargarse, usaría el `document` simulado.
globalThis.window = { localStorage: mem, dispatchEvent() {} };
globalThis.document = { querySelector: () => ({ content: "1" }) };
globalThis.CustomEvent ??= class { constructor(t, o) { this.type = t; this.detail = o?.detail; } };

const s = {};
const puntos = () => [1, 2, 3].map((p) => C.puertoEncendido(p));

await C.iniciarRutasFijas(10);
await C.alternarRutaDePuerto("olt-port-out-1");
s.desdeOlt = puntos();
pedidas.length = 0;
for (let i = 0; i < 50; i++) puntos();
s.consultasPorPintar = pedidas.length;
await C.alternarRutaDePuerto("organizer-port-out-3");
s.apagadoDesdeElOtro = [puntos(), C.rutasFijas.value];

await C.alternarRutaDePuerto("organizer-port-out-3");
s.desdeOdf = puntos();
await C.alternarRutaDePuerto("organizer-port-in-2");
s.apagadoDesdeIntermedio = [puntos(), C.rutasFijas.value];

await C.alternarRutaFija("hilo-77");
s.porHilo = puntos();
await C.alternarRutaDePuerto("olt-port-out-1");
s.hiloApagadoDesdePuerto = [puntos(), C.rutasFijas.value];

await C.alternarRutaFija("zona-1");
s.porZona = puntos();
// Reabrir el site: lo guardado vuelve a encender los puntitos, una consulta por ruta.
pedidas.length = 0;
await C.iniciarRutasFijas(10);
s.reabrir = [puntos(), pedidas.length];
// Una ruta guardada en otra lista (la del mapa) también cuenta y se apaga desde el puerto.
C.apagarTodasRutas();
datos["mapared-rutas-fijas:1:mapa"] = JSON.stringify(["caja-6"]);
await C.iniciarRutasFijas(10);
s.deOtraLista = puntos();
await C.alternarRutaDePuerto("organizer-port-out-3");
s.otraListaApagada = [puntos(), JSON.parse(datos["mapared-rutas-fijas:1:mapa"])];

await C.alternarRutaDePuerto("switch-port-in-9");
s.sinRuta = [C.puertoEncendido(9), C.rutasFijas.value, C.avisoRutasFijas.value];

C.apagarTodasRutas();
for (let i = 0; i < 12; i++) await C.alternarRutaDePuerto(`odf-port-out-${100 + i}`);
await C.alternarRutaDePuerto("odf-port-out-150");
s.tope = [C.rutasFijas.value.length, C.puertoEncendido(150), C.avisoRutasFijas.value];

// Bandera de intermedios, en sus dos valores.
const porRuta = { "olt-port-out-1": cadena.puertos, "hilo-77": cadena.puertos };
const lista = ["olt-port-out-1"];
s.bandera = H.INTERMEDIOS_ENCENDIDOS;
s.conIntermedios = [...H.puertosEncendidos(lista, porRuta, true)].sort();
s.soloExtremos = [...H.puertosEncendidos(lista, porRuta, false)].sort();
s.soloExtremosHilo = [...H.puertosEncendidos(["hilo-77"], porRuta, false)].sort();
s.propioAunqueIntermedio = [...H.puertosEncendidos(["organizer-port-in-2"], { "organizer-port-in-2": cadena.puertos }, false)].sort();
s.duenas = [H.rutasDelPuerto(["hilo-77"], porRuta, 2, true), H.rutasDelPuerto(["hilo-77"], porRuta, 2, false), H.rutasDelPuerto(["olt-port-out-1"], {}, 1, false)];

// El puntito: el clic simple no hace nada ni sube; doble clic, Enter y Espacio activan una vez.
let veces = 0, detenidos = 0;
const ev = (extra = {}) => ({ stopPropagation: () => detenidos++, preventDefault() {}, ...extra });
const m = H.eventosDelPunto(() => veces++);
m.click(ev()); m.click(ev()); m.pointerdown(ev()); m.mousedown(ev());
s.clicSimple = [veces, detenidos];
m.dblclick(ev()); s.dobleClic = veces;
m.keydown(ev({ key: "Enter" })); m.keydown(ev({ key: " " })); m.keydown(ev({ key: "Enter", repeat: true })); m.keydown(ev({ key: "Tab" }));
s.teclado = veces;
s.textos = [H.TITULO_PUNTO, H.etiquetaPunto(false), H.etiquetaPunto(true)];
console.log(JSON.stringify(s));
