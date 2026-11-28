// #2158 — estado compartido del site: hilo ↔ puerto (lo publica DuctoPuertos con `ducto-lineas`) y qué se resalta.
import { computed, ref, shallowRef } from "vue";
import { mapaHilosPuerto, puertosDeCable } from "../components/module/mapared/helper/hilosPuerto";
import { calidadEmpalme } from "../components/module/mapared/helper/banderasCaja";
import { colorPorNumero } from "../helpers/coloresFibra";

const SIN_HILOS = [];
const mapa = shallowRef(new Map());
const pedidos = shallowRef(new Set());
/** Cable elegido en el ducto y cable del puerto que se tocó. */
export const cableDelDucto = ref(null);
export const cableDelPuerto = ref(null);

let firma = "[]";
/** Solo cambia el mapa si cambió algo: releer lo mismo no repinta las placas del site (que son pesadas). */
export const publicarHilos = (cables, umbrales) => {
    const nuevo = mapaHilosPuerto(cables, (n) => colorPorNumero(n).hex, (db) => calidadEmpalme(db, umbrales));
    const f = JSON.stringify([...nuevo]);
    if (f === firma) return;
    firma = f;
    mapa.value = nuevo;
};
export const hilosDePuerto = (id) => mapa.value.get(Number(id)) ?? SIN_HILOS;

const resaltados = computed(() => {
    const ids = new Set(pedidos.value);
    if (cableDelDucto.value != null) puertosDeCable(mapa.value, cableDelDucto.value).forEach((id) => ids.add(id));
    return ids;
});
export const puertoResaltado = (id) => resaltados.value.has(Number(id));

let reloj = null;
/** Resalta esos puertos un rato («Ver dónde», «Ver en el organizador»). */
export const resaltarPuertos = (ids = [], ms = 12000) => {
    clearTimeout(reloj);
    pedidos.value = new Set(ids.map(Number));
    if (ids.length) reloj = setTimeout(() => (pedidos.value = new Set()), ms);
};

export const olvidarHilos = () => {
    resaltarPuertos([]);
    mapa.value = new Map();
    firma = "[]";
    cableDelDucto.value = cableDelPuerto.value = null;
};
