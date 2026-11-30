// #2065 — barra del site: interruptor «Ver conexiones», caché y botón de rutas encendidas. Corre el código REAL
// (composables y helpers importados; las funciones de SiteConfiguration.vue extraídas del archivo).
// Uso: node barraSite.harness.mjs <raíz>   (lo llama tests/Unit/MapaRedBarraSiteJsTest.php)
import { registerHooks } from "node:module";
import { existsSync, readFileSync } from "node:fs";
import { fileURLToPath, pathToFileURL } from "node:url";
import path from "node:path";

const raiz = path.resolve(process.argv[2] ?? ".");
const recursos = pathToFileURL(path.join(raiz, "resources")).href;
const falso = (codigo) => ({ url: `data:text/javascript,${encodeURIComponent(codigo)}`, shortCircuit: true });
registerHooks({
    resolve(spec, context, nextResolve) {
        if (spec === "axios") return falso("export default { get: (u) => globalThis.__get(u) }");
        if (spec.endsWith("/useNodeMap")) return falso("export const sincronizeRoutes = () => {};");
        if (spec.endsWith(".json")) {
            return falso(`export default ${readFileSync(fileURLToPath(new URL(spec, context.parentURL)), "utf8")};`);
        }
        if (spec.startsWith(".") && !/\.m?js$/.test(spec) && context.parentURL?.startsWith(recursos)) return nextResolve(spec + ".js", context);
        return nextResolve(spec, context);
    },
    load(url, context, nextLoad) {
        if (url.startsWith(recursos) && url.endsWith(".js") && existsSync(fileURLToPath(url))) {
            return { format: "module", source: readFileSync(fileURLToPath(url), "utf8"), shortCircuit: true };
        }
        return nextLoad(url, context);
    },
});
const modulo = (r) => import(pathToFileURL(path.join(raiz, "resources/js", r)).href);
const K = await modulo("components/module/mapared/helper/cacheConexiones.js");
const H = await modulo("components/module/mapared/helper/rutasFijas.js");
const M = await modulo("composables/useMapConnections.js");
const R = await modulo("composables/useRutasFijas.js");
const { computed, ref } = await import(pathToFileURL(path.join(raiz, "node_modules/vue/index.js")).href).then((m) => m.default ?? m);
const vue = readFileSync(path.join(raiz, "resources/js/components/module/mapared/components/configuration/SiteConfiguration.vue"), "utf8");
/** Desde `inicio` hasta la primera línea «};» sin sangría (o el fin de línea si es de una sola). */
const bloque = (inicio) => {
    const i = vue.indexOf(inicio);
    if (i < 0) throw new Error(`no se encontró «${inicio}»`);
    const linea = vue.slice(i, vue.indexOf("\n", i));
    return linea.endsWith(";") ? linea : vue.slice(i, vue.indexOf("\n};", i) + 3);
};
const s = {};

// ── El site: dos equipos, tres conexiones ligeras ────────────────────────────────────────────────
const puerto = (id, device_id) => ({ id, device_id, model_type: "P" });
const sitio = () => ({
    devices: [{ id: 1, ports: [puerto(11, 1), puerto(12, 1), puerto(13, 1)] }, { id: 2, ports: [puerto(21, 2), puerto(22, 2), puerto(23, 2)] }],
    routes: [],
    conexiones_ligeras: [1, 2, 3].map((n) => ({ id: n, from_type: "P", from_id: 10 + n, to_type: "P", to_id: 20 + n })),
});
let version = "v1";
const pedidos = [];
let soltar = null; // para retener la respuesta del servidor
const responder = async (valor) => { if (soltar) await soltar; return valor; };
const completas = () => [1, 2, 3].map((id) => ({ id, from_type: "P", from_id: 10 + id, to_type: "P", to_id: 20 + id, color: version }));
const pedir = async (site, lote) => { pedidos.push("completas"); return responder({ version, connections: completas() }); };
const pedirVersion = async () => { pedidos.push("version"); return responder(version); };
const datos = new Map();
const almacen = { leer: async (k) => datos.get(k) ?? null, escribir: async (k, v) => void datos.set(k, structuredClone(v)), borrar: async (k) => void datos.delete(k) };
const cache = K.crearCacheConexiones({ almacen, pedir, pedirVersion });

const ctx = {
    props: { object: { id: 7 } }, lineasPedidas: ref(false), cargandoLineas: ref(false), lienzoMontado: ref(true),
    computed, indiceConexiones: M.indiceConexiones, asignarVisibleEnLote: M.asignarVisibleEnLote, aplicarConexiones: M.aplicarConexiones,
    loteDelSite: M.loteDelSite, mostrarTodasLasConexiones: M.mostrarTodasLasConexiones, mostrarConCache: K.mostrarConCache,
    cacheConexiones: cache, cargarEntradasOdf: async () => {}, nextTick: () => {}, redrawConnections: () => {}, workspace: ref(null),
};
const nombres = Object.keys(ctx);
const codigo = ["const lineasVisibles = ", "const textoBotonLineas = ", "const mostrarTodos = async () => {", "const ocultarTodos = () => {", "const alternarLineas = "].map(bloque).join("\n");
const sc = new Function(...nombres, `${codigo}\nreturn { lineasVisibles, textoBotonLineas, alternarLineas };`)(...nombres.map((n) => ctx[n]));
const abrir = () => {
    M.setDefaultConnections(sitio());
    M.connections.value.forEach((c) => (c.visible = false));
    M.versionVisibilidad.value++;
    M.usarCargadorConexiones(async (lote) => (await pedir(7, lote)).connections);
    pedidos.length = 0;
};
const foto = () => [M.connections.value.filter((c) => c.visible).length, sc.textoBotonLineas.value, sc.lineasVisibles.value];
const esperar = () => new Promise((r) => setTimeout(r, 5));

abrir();
s.alAbrir = foto();
let clic = sc.alternarLineas();
s.cargando = sc.textoBotonLineas.value;
await clic;
s.mostrar = foto();
s.primeraVez = [...pedidos];
await sc.alternarLineas();
s.ocultar = foto();
// Con un solo ojo encendido el botón ofrece ocultar, y oculta todo.
M.disableConnections([puerto(11, 1)], true);
s.unOjo = foto();
await sc.alternarLineas();
s.ocultaElOjo = foto();

// Segunda apertura: se muestra lo guardado aunque el servidor no haya contestado.
abrir();
let libre; soltar = new Promise((r) => (libre = r));
await sc.alternarLineas();
await esperar();
s.alInstante = [...foto(), [...pedidos], M.connections.value.map((c) => !!c._ligera)];
libre(); soltar = null; await esperar();
s.sinCambios = [...pedidos];
// Cambió en el servidor (otra persona): se ve lo guardado y luego se refresca.
version = "v2"; abrir();
await sc.alternarLineas();
await esperar();
s.refrescada = [[...pedidos], M.connections.value.map((c) => c.color), (await cache.leer(7)).version, foto()[0]];
// Editar invalida.
await cache.invalidar(7);
s.invalidada = [await cache.leer(7)];
abrir();
await sc.alternarLineas();
s.trasEditar = [...pedidos];
// Editar mientras responde: esa respuesta no se guarda.
await cache.invalidar(7);
soltar = new Promise((r) => (libre = r));
const enVuelo = cache.traer(7, {});
await cache.invalidar(7);
libre(); soltar = null;
s.cruzada = [await enVuelo, await cache.leer(7)];
const roto = K.crearCacheConexiones({ almacen: { leer: () => { throw new Error("x"); }, escribir: () => { throw new Error("x"); }, borrar: () => { throw new Error("x"); } }, pedir, pedirVersion });
s.sinAlmacen = [await roto.leer(7), (await roto.traer(7, {})).length];
s.clave = K.claveCache(7);
const e = (method, url) => K.esEscritura({ method, url });
s.escrituras = [e("post", "/mapa-red/api/connections/9"), e("put", "/mapa-red/api/layers/7/disposicion"), e("delete", "/mapa-red/api/devices/3"), e("get", "/mapa-red/api/layers/7/conexiones"), e("post", "/mapa-red/api/layers/configuration/7"), e("post", "/mapa-red/api/layers/7/conexion-trasera/previsualizar"), e("post", "/otra/cosa")];

// ── Botón de rutas encendidas ────────────────────────────────────────────────────────────────────
const guardado = {};
const mem = { getItem: (k) => (k in guardado ? guardado[k] : null), setItem: (k, v) => { guardado[k] = v; }, key: (i) => Object.keys(guardado)[i] ?? null, get length() { return Object.keys(guardado).length; } };
globalThis.__get = async (url) => ({ data: { tramos: [{}], cajas: [], puertos: [{ id: Number(url.split("/").pop()), extremo: true }] } });
globalThis.window = { localStorage: mem, dispatchEvent() {} };
globalThis.document = { querySelector: () => ({ content: "1" }) };
globalThis.CustomEvent ??= class { constructor(t, o) { this.type = t; this.detail = o?.detail; } };
const boton = () => [R.rutasFijas.value.length, R.tituloRutas.value];
await R.iniciarRutasFijas(7);
s.rojoVacio = boton();
await R.alternarTodasRutas();
s.clicVacio = boton();
await R.alternarRutaFija("odf-port-out-1");
s.una = boton();
await R.alternarRutaFija("odf-port-out-2");
s.dos = boton();
await R.alternarTodasRutas();
s.apagadas = [...boton(), R.puertoEncendido(1)];
await R.iniciarRutasFijas(7); // reabrir: lo apagado sigue guardado y no enciende puntitos
s.reabrir = [...boton(), R.puertoEncendido(1)];
await R.alternarTodasRutas();
s.reencendidas = [...boton(), R.puertoEncendido(1), R.rutasFijas.value];
await R.alternarRutaFija("odf-port-out-2");
await R.alternarRutaFija("odf-port-out-1");
await R.alternarTodasRutas();
s.unaPorUna = [...R.rutasFijas.value].sort();
// #2311 — la cuenta y «Apagar todas» abarcan las listas de otros sites y la del mapa.
const todas = () => [R.todasLasRutas.value.length, R.tituloRutas.value];
guardado["mapared-rutas-fijas:1:8"] = JSON.stringify(["hilo-5"]);
guardado["mapared-rutas-fijas:1:mapa"] = JSON.stringify(["zona-9", "odf-port-out-1"]);
guardado["mapared-rutas-fijas:2:mapa"] = JSON.stringify(["caja-1"]); // otro usuario: no cuenta ni se toca
await R.iniciarRutasFijas(7);
s.todasLasListas = todas();
await R.alternarTodasRutas();
s.todasApagadas = [...todas(), JSON.parse(guardado["mapared-rutas-fijas:1:8"]), JSON.parse(guardado["mapared-rutas-fijas:1:mapa"])];
await R.alternarTodasRutas();
s.todasDeVuelta = [...R.rutasFijas.value].sort();
await R.alternarTodasRutas();
guardado["mapared-rutas-fijas:1:mapa"] = JSON.stringify(["caja-6"]);
await R.iniciarRutasFijas(7);
const antesDeFuera = [R.todasLasRutas.value.length, R.rutasFijas.value.length === 0];
await R.alternarTodasRutas();
s.soloDeFuera = [antesDeFuera, [R.todasLasRutas.value.length, JSON.parse(guardado["mapared-rutas-fijas:1:mapa"])]];
const sinNada = R.todasLasRutas.value.length;
guardado["mapared-rutas-fijas:1:mapa"] = JSON.stringify(["caja-6"]);
R.releerOtras();
s.releida = [sinNada, R.todasLasRutas.value.length];
if (guardado["mapared-rutas-fijas:2:mapa"] !== JSON.stringify(["caja-1"])) throw new Error("se tocó la lista de otro usuario");
s.tope = H.recordarApagadas(Array.from({ length: 12 }, (_, i) => `p${i}`), ["nueva", "p0"]);
console.log(JSON.stringify(s));
