import { ref, computed, shallowRef } from "vue";
import axios from "axios";
import { alternarFija, cargarFijas, claveAlmacen, guardarFijas, motivoSinRuta, claveUltimas, recordarApagadas, tituloBotonRutas, urlDeRuta, puertosEncendidos, refDeRuta, rutasDelPuerto, eventosDelPunto, AVISO_TOPE, TOPE_RUTAS_FIJAS } from "../components/module/mapared/helper/rutasFijas";
import { expandir, grafoDeSite } from "../components/module/mapared/helper/trazoSite";
import { leerListasDelUsuario, quitarDeListas } from "../components/module/mapared/helper/rutasEncendidasMapa";

// #1898 — estado compartido (Site): lo usan SvgConnections (dibuja) y la cabecera (contador y «Apagar todas»).
export const rutasFijas = ref([]);
export const avisoRutasFijas = ref(null);
let clave = null;
// #2065 — las últimas rutas apagadas de este site, para volver a encenderlas desde la barra.
export const ultimasApagadas = ref([]);
const recordar = (lista) => {
    ultimasApagadas.value = lista;
    if (clave) guardarFijas(almacen(), claveUltimas(clave), lista);
};
const recordarUna = (id) => recordar(recordarApagadas(ultimasApagadas.value, [id]));
const almacen = () => { try { return window.localStorage; } catch (e) { return null; } };
// #1947 — el mapa principal escucha este evento para encender/apagar la ruta completa fuera del modal.
const avisarMapa = (id, encendida) => { try { window.dispatchEvent(new CustomEvent("mapared:ruta-fija", { detail: { id, encendida } })); } catch (e) { /* sin window */ } };
const usuario = () => document.querySelector('meta[name="user-id"]')?.content || null;


// #2053 — estado espejo: rutas guardadas en otras listas del usuario (otros sites y el mapa) y puertos de cada ruta.
const otrasRutas = ref([]);
const puertosPorRuta = ref({});
const pidiendo = new Map();
export const releerOtras = () => {
    otrasRutas.value = leerListasDelUsuario(almacen(), usuario()).filter((l) => l.clave !== clave).flatMap((l) => l.ids);
};
export const todasLasRutas = computed(() => [...new Set([...rutasFijas.value, ...otrasRutas.value])]);
// #2311 — la insignia y «Apagar todas» del site cuentan lo mismo que el mapa: todas las listas del usuario.
export const tituloRutas = computed(() => tituloBotonRutas(todasLasRutas.value.length, ultimasApagadas.value.length > 0));
// #2218 — trazo dentro del site abierto (latiguillos y caras del organizador) y tipo de conector de cada puerto.
const trazoSite = shallowRef({ grafo: new Map(), conectores: new Map(), firma: "" });
let tieneHilo = () => false; // lo da la pantalla del site (useHilosPuerto)
export const publicarTrazoSite = (equipos, conexiones, conectores, conHilo) => {
    tieneHilo = conHilo ?? tieneHilo;
    const grafo = grafoDeSite(equipos, conexiones);
    const firma = JSON.stringify([[...grafo].map(([a, v]) => [a, ...v]), [...conectores]]);
    if (firma !== trazoSite.value.firma) trazoSite.value = { grafo, conectores, firma };
};
export const conectorDePuerto = (puertoId) => trazoSite.value.conectores.get(Number(puertoId)) ?? null;
const encendidos = computed(() => expandir(puertosEncendidos(todasLasRutas.value, puertosPorRuta.value), trazoSite.value.grafo));
export const puertoEncendido = (puertoId) => encendidos.value.has(Number(puertoId));
/** Un puerto tiene trazo propio en el site si por sus latiguillos llega a un hilo de un cable. */
const trazoDe = (puertoId) => expandir([puertoId], trazoSite.value.grafo);
const llegaAHilo = (puertoId) => [...trazoDe(puertoId)].some((p) => tieneHilo(p));
const anotarPuertos = (id, datos) => { puertosPorRuta.value = { ...puertosPorRuta.value, [id]: datos?.puertos ?? [] }; };
/** Una consulta por RUTA guardada (nunca por puerto); si falla, se reintenta en la siguiente ocasión. */
const cargarPuertos = (id) => {
    if (puertosPorRuta.value[id]) return Promise.resolve();
    if (pidiendo.has(id)) return pidiendo.get(id);
    const url = urlDeRuta(id);
    if (!url) return Promise.resolve();
    const p = axios.get(url).then((r) => anotarPuertos(id, r.data)).catch(() => {}).finally(() => pidiendo.delete(id));
    pidiendo.set(id, p);
    return p;
};
const cargarTodas = () => Promise.all(todasLasRutas.value.map(cargarPuertos));

export const iniciarRutasFijas = (siteId) => {
    clave = claveAlmacen(usuario(), siteId);
    rutasFijas.value = cargarFijas(almacen(), clave);
    ultimasApagadas.value = cargarFijas(almacen(), claveUltimas(clave));
    avisoRutasFijas.value = null;
    puertosPorRuta.value = {};
    releerOtras();
    rutasFijas.value.forEach((id) => avisarMapa(id, true));
    return cargarTodas();
};
const consultando = new Set();
/** #2047 — enciende o apaga (puerto, hilo, buffer o zona). Antes de encender pregunta si hay ruta; si no, avisa y no la guarda. */
export const alternarRutaFija = async (id) => {
    if (!rutasFijas.value.includes(id)) {
        const url = urlDeRuta(id);
        if (!url || consultando.has(id)) return;
        if (rutasFijas.value.length >= TOPE_RUTAS_FIJAS) { avisoRutasFijas.value = AVISO_TOPE; return; }
        consultando.add(id);
        const claveAlPedir = clave;
        try {
            const datos = (await axios.get(url)).data;
            const ref_ = refDeRuta(id);
            // #2218: sin camino hasta una OLT, un puerto con hilo en el site igual enciende puerto → hilo → ducto.
            const motivo = ref_?.tipo === "puerto" && llegaAHilo(Number(ref_.ref)) ? null : motivoSinRuta(id, datos);
            if (motivo) { avisoRutasFijas.value = motivo; return; }
            anotarPuertos(id, datos);
        } catch (e) {
            avisoRutasFijas.value = "No se pudo consultar la ruta; intenta de nuevo.";
            return;
        } finally {
            consultando.delete(id);
        }
        if (claveAlPedir !== clave || rutasFijas.value.includes(id)) return; // cambió de site mientras respondía
    }
    cambiar(id);
};
const cambiar = (puertoId) => {
    const r = alternarFija(rutasFijas.value, puertoId);
    avisoRutasFijas.value = r.aviso;
    if (r.cambio) { if (!r.lista.includes(puertoId)) recordarUna(puertoId); rutasFijas.value = r.lista; if (clave) guardarFijas(almacen(), clave, r.lista); avisarMapa(puertoId, r.lista.includes(puertoId)); }
};
/** Apaga una ruta guardada esté en la lista que esté (este site, otro o el mapa). */
const apagarRuta = (id) => {
    recordarUna(id);
    quitarDeListas(almacen(), usuario(), id);
    rutasFijas.value = rutasFijas.value.filter((x) => x !== id);
    releerOtras();
    avisarMapa(id, false);
    avisoRutasFijas.value = null;
};
/**
 * #2053 — doble clic en el puntito: si el puerto es parte de rutas encendidas (se hayan encendido desde donde sea),
 * las apaga; si no, enciende la ruta de este puerto.
 */
export const alternarRutaDePuerto = async (elementId) => {
    const ref_ = refDeRuta(elementId);
    if (!ref_) return;
    releerOtras();
    await cargarTodas();
    const n = Number(ref_.ref);
    const duenas = todasLasRutas.value.filter((id) => {
        const r = refDeRuta(id);
        if (rutasDelPuerto([id], puertosPorRuta.value, n).length) return true;
        const semillas = r?.tipo === "puerto" ? [Number(r.ref)] : [];
        semillas.push(...(puertosPorRuta.value[id] ?? []).map((p) => p.id));
        return ref_.tipo === "puerto" && expandir(semillas, trazoSite.value.grafo).has(n);
    });
    if (!duenas.length) return alternarRutaFija(elementId);
    duenas.forEach(apagarRuta);
};
export const eventosPunto = (elementId) => eventosDelPunto(() => alternarRutaDePuerto(elementId));
/** #2311 — apaga las de este site, las de otros sites y las del mapa. */
export const apagarTodasRutas = () => {
    releerOtras();
    const antes = todasLasRutas.value;
    if (antes.length) recordar(recordarApagadas([], antes));
    antes.forEach((id) => quitarDeListas(almacen(), usuario(), id));
    rutasFijas.value = [];
    if (clave) guardarFijas(almacen(), clave, []);
    releerOtras();
    avisoRutasFijas.value = null;
    antes.forEach((id) => avisarMapa(id, false));
};
/** #2065 — enciende otra vez las últimas apagadas (en la lista de este site); con alguna encendida no hace nada. */
export const reencenderUltimas = () => {
    releerOtras();
    if (todasLasRutas.value.length || !ultimasApagadas.value.length) return Promise.resolve();
    rutasFijas.value = [...ultimasApagadas.value];
    if (clave) guardarFijas(almacen(), clave, rutasFijas.value);
    avisoRutasFijas.value = null;
    rutasFijas.value.forEach((id) => avisarMapa(id, true));
    return cargarTodas();
};
export const alternarTodasRutas = () => (todasLasRutas.value.length ? apagarTodasRutas() : reencenderUltimas());
// #1947 — apagar desde el panel del mapa: la lista visible del modal (si está abierta) y la guardada se mantienen iguales.
export const quitarRutaFija = (id) => {
    if (rutasFijas.value.includes(id)) {
        recordarUna(id);
        rutasFijas.value = rutasFijas.value.filter((x) => x !== id);
        if (clave) guardarFijas(almacen(), clave, rutasFijas.value);
    }
    releerOtras();
};
